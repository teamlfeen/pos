<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * دوران المخزون للسلع سريعة الدوران (FMCG، طلب حسن، TAS-3968): لكل صنف وخامة في كل موقع من الحركة الفعلية
 * (البيع وخصم الوصفات والمجاني والإنتاج، من StockPlanning):
 * - السرعة: سريع (يُباع في أغلب الأسابيع ورصيده لا يكفي أكثر من fast_days)، وبطيء (نادر البيع أو يكفي أكثر من slow_days)،
 *   وراكد (لم يُستهلك في النافذة وله رصيد)، والباقي متوسط. الصنف الأحدث من 30 يومًا بلا بيع «جديد» لا يُحسب راكدًا.
 * - ABC بقيمة الاستهلاك (80% ثم 15% ثم 5%)، وXYZ بمعامل تذبذب الطلب الأسبوعي (≤ 0.5 منتظم، ≤ 1 متذبذب، والباقي متقطع).
 * - حد الطلب الديناميكي = البيع اليومي × مدة التوريد + مخزون الأمان (z × الانحراف اليومي × √مدة التوريد)،
 *   ومدة التوريد مقيسة من أوامر الشراء السابقة للمورد (من تاريخ الأمر إلى أول استلام)، وإلا الافتراضية في الإعداد.
 * - أقرب انتهاء صلاحية من الدفعات (الصرف بالأقرب انتهاءً مفعّل في BatchService).
 */
class StockTurnover
{
    public const SPEEDS = [
        'fast' => ['سريع الدوران', 'يُباع في أغلب الأسابيع ورصيده يكفي أيامًا قليلة'],
        'medium' => ['متوسط الدوران', 'بيع منتظم بمعدل متوسط'],
        'slow' => ['بطيء الدوران', 'بيع نادر أو رصيد يكفي مدة طويلة'],
        'dead' => ['راكد', 'لم يُستهلك في الفترة وله رصيد'],
        'new' => ['جديد', 'أُضيف حديثًا ولم يُبع بعد'],
    ];

    public const ABC = ['A' => 'أعلى قيمة استهلاك (80%)', 'B' => 'قيمة متوسطة (15%)', 'C' => 'قيمة منخفضة (5%)'];

    public const XYZ = ['X' => 'طلب منتظم', 'Y' => 'طلب متذبذب', 'Z' => 'طلب متقطع'];

    /** مستوى الخدمة (%) ← معامل z لمخزون الأمان */
    public const SERVICE = [90 => 1.28, 95 => 1.65, 98 => 2.05, 99 => 2.33];

    public const DEFAULTS = ['window' => 90, 'fast_days' => 14, 'slow_days' => 45, 'lead_days' => 7, 'service' => 95, 'expiry_days' => 30, 'auto_levels' => false];

    public const LIMITS = ['window' => [28, 365], 'fast_days' => [3, 60], 'slow_days' => [15, 365], 'lead_days' => [1, 60], 'expiry_days' => [7, 180]];

    public static function settings(Establishment $est): array
    {
        $s = array_intersect_key((array) ($est->settings['turnover'] ?? []), self::DEFAULTS) + self::DEFAULTS;
        foreach (self::LIMITS as $k => [$min, $max]) {
            $s[$k] = max($min, min($max, (int) $s[$k]));
        }
        $s['slow_days'] = max($s['slow_days'], $s['fast_days'] + 1);
        $s['service'] = isset(self::SERVICE[(int) $s['service']]) ? (int) $s['service'] : 95;
        $s['auto_levels'] = (bool) $s['auto_levels'];

        return $s;
    }

    public static function saveSettings(Establishment $est, array $input): void
    {
        $settings = (array) $est->settings;
        $settings['turnover'] = self::settings((new Establishment)->forceFill(['settings' => ['turnover' => $input]]));
        $est->forceFill(['settings' => $settings])->save();
    }

    /** @return Collection<int, array> صف لكل (موقع، صنف) له رصيد أو استهلاك، مرتب: يحتاج طلبًا ثم الأعلى قيمة */
    public static function rows(Establishment $est, Collection $locationIds, ?array $s = null): Collection
    {
        $s ??= self::settings($est);
        $days = $s['window'];
        $weeks = max(1, intdiv($days, 7));
        $since = now()->subDays($weeks * 7)->startOfDay();
        $plan = StockPlanning::plan($est->id, $locationIds, $weeks * 7)->filter(fn ($r) => $r->stock > 0 || $r->used > 0);
        if ($plan->isEmpty()) {
            return collect();
        }

        // الطلب الأسبوعي لكل (موقع، صنف): لمعامل التذبذب وعدد أسابيع البيع
        $weekly = [];
        DB::table('stock_movements')->whereIn('location_id', $locationIds)->where('created_at', '>=', $since)
            ->whereIn('reason', ['sale', 'sale_return', 'production_use', 'free_item'])
            ->groupBy('location_id', 'product_id', DB::raw('DATE(created_at)'))
            ->selectRaw('location_id, product_id, DATE(created_at) as d, -SUM(quantity) as qty')->get()
            ->each(function ($r) use (&$weekly, $since, $weeks) {
                $w = min($weeks - 1, max(0, intdiv((int) $since->diffInDays(Carbon::parse($r->d)), 7)));
                $weekly[$r->location_id.':'.$r->product_id][$w] = ($weekly[$r->location_id.':'.$r->product_id][$w] ?? 0) + (float) $r->qty;
            });

        $products = Product::where('establishment_id', $est->id)->whereIn('id', $plan->pluck('product_id')->unique())
            ->get(['id', 'public_id', 'name', 'name_en', 'is_sellable', 'preferred_supplier_id', 'created_at'])->keyBy('id');
        $last = app(SmartReorder::class)->lastSuppliers($est->id, $products->keys());
        $supplierOf = $products->map(fn ($p) => $p->preferred_supplier_id ?: ($last[$p->id] ?? null));
        $suppliers = Party::where('establishment_id', $est->id)->whereIn('id', $supplierOf->filter()->unique())->pluck('name', 'id');
        $leads = self::leadDays($est->id);
        $expiry = DB::table('stock_batches')->whereIn('location_id', $locationIds)->where('quantity', '>', 0)->whereNotNull('expires_on')
            ->groupBy('location_id', 'product_id')->selectRaw('location_id, product_id, MIN(expires_on) as at')->get()
            ->keyBy(fn ($r) => $r->location_id.':'.$r->product_id);
        // أصناف في مسودة أمر شراء للموقع: طُلبت ولم تُرسل بعد، فلا تُطلب مرة ثانية
        $drafts = DB::table('purchase_order_items as i')->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
            ->where('o.establishment_id', $est->id)->whereIn('o.location_id', $locationIds)->where('o.status', 'draft')
            ->get(['o.location_id', 'i.product_id'])->mapWithKeys(fn ($r) => [$r->location_id.':'.$r->product_id => true]);
        $z = self::SERVICE[$s['service']];
        $today = now(config('app.display_timezone'))->startOfDay();

        $rows = $plan->map(function ($r) use ($weekly, $weeks, $products, $supplierOf, $suppliers, $leads, $expiry, $drafts, $z, $s, $today) {
            $k = $r->location_id.':'.$r->product_id;
            $p = $products[$r->product_id] ?? null;
            $series = array_map(fn ($w) => max(0, $weekly[$k][$w] ?? 0), range(0, $weeks - 1));
            $mean = array_sum($series) / $weeks;
            $sd = sqrt(array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $series)) / $weeks);
            $cv = $mean > 0 ? $sd / $mean : null;
            $active = count(array_filter($series, fn ($v) => $v > 0)) / $weeks;
            $sid = $supplierOf[$r->product_id] ?? null;
            $lead = $sid && isset($leads[$sid]) ? $leads[$sid] : $s['lead_days'];
            $safety = $z * ($sd / sqrt(7)) * sqrt($lead);
            $rop = $r->velocity > 0 ? (float) ceil(round($r->velocity * $lead + $safety, 3)) : 0.0;
            $fresh = $p && $p->created_at && $p->created_at->gt(now()->subDays(30));
            $speed = match (true) {
                $r->used <= 0 => $fresh ? 'new' : 'dead',
                $active >= 0.75 && ($r->cover === null || $r->cover <= $s['fast_days']) => 'fast',
                $active < 0.25 || ($r->cover !== null && $r->cover > $s['slow_days']) => 'slow',
                default => 'medium',
            };
            $exp = isset($expiry[$k]) ? Carbon::parse($expiry[$k]->at)->startOfDay() : null;

            return [
                'key' => $k, 'location_id' => $r->location_id, 'product_id' => $r->product_id, 'public_id' => $p?->public_id,
                'name' => $p ? $p->label() : $r->name, 'sku' => $r->sku, 'unit' => Product::unitLabel($r->unit), 'branch' => $r->code, 'location' => $r->loc,
                'material' => $p && ! $p->is_sellable, 'stock' => $r->stock, 'cost' => (float) $r->cost, 'value' => round(max(0, $r->stock) * (float) $r->cost, 2),
                'used' => $r->used, 'used_value' => round($r->used * (float) $r->cost, 2), 'velocity' => $r->velocity, 'cover' => $r->cover,
                'turnover' => $r->stock > 0 && $r->used > 0 ? round($r->velocity * 365 / $r->stock, 1) : null,
                'speed' => $speed, 'xyz' => $cv === null ? 'Z' : ($cv <= 0.5 ? 'X' : ($cv <= 1 ? 'Y' : 'Z')), 'cv' => $cv === null ? null : round($cv, 2),
                'weeks_active' => (int) round($active * $weeks), 'weeks' => $weeks,
                'supplier' => $sid ? ($suppliers[$sid] ?? null) : null, 'lead' => $lead, 'lead_measured' => $sid && isset($leads[$sid]),
                'safety' => round($safety, 1), 'rop' => $rop, 'reorder_level' => (float) $r->reorder_level, 'on_order' => $r->on_order, 'draft' => isset($drafts[$k]),
                'below' => $rop > 0 && $r->stock + $r->on_order <= $rop, 'last_sale' => $r->last_sale,
                'expires_on' => $exp, 'expires_in' => $exp ? (int) $today->diffInDays($exp, false) : null,
                'expiring' => $exp && $today->diffInDays($exp, false) <= $s['expiry_days'],
            ];
        })->values();

        // ABC بقيمة الاستهلاك على كل الصفوف المختارة
        $total = $rows->sum('used_value');
        $cum = 0;
        $abc = [];
        foreach ($rows->where('used_value', '>', 0)->sortByDesc('used_value') as $i => $r) {
            $abc[$i] = $cum < 0.8 * $total ? 'A' : ($cum < 0.95 * $total ? 'B' : 'C');
            $cum += $r['used_value'];
        }

        return $rows->map(fn ($r, $i) => $r + ['abc' => $abc[$i] ?? 'C'])
            ->sortBy(fn ($r) => [$r['below'] && $r['speed'] === 'fast' ? 0 : 1, $r['below'] ? 0 : 1, -$r['used_value'], -$r['value']])->values();
    }

    /**
     * مدة التوريد الفعلية لكل مورد: متوسط الأيام من تاريخ أمر الشراء إلى أول فاتورة شراء مرتبطة به في آخر سنة.
     *
     * @return array<int, int> party_id => أيام
     */
    public static function leadDays(int $estId): array
    {
        $rows = DB::table('purchase_orders as o')->join('purchases as p', 'p.purchase_order_id', '=', 'o.id')
            ->where('o.establishment_id', $estId)->where('o.order_date', '>=', now()->subYear()->toDateString())->where('p.status', '!=', 'cancelled')
            ->groupBy('o.id', 'o.party_id', 'o.order_date')->selectRaw('o.party_id, o.order_date, MIN(p.purchase_date) as received')->get();

        return $rows->groupBy('party_id')->map(fn ($g) => max(1, min(60, (int) round($g->avg(fn ($r) => max(0, Carbon::parse($r->order_date)->diffInDays(Carbon::parse($r->received))))))))
            ->mapWithKeys(fn ($v, $k) => [(int) $k => $v])->all();
    }

    /**
     * يكتب حد الطلب الديناميكي في stock_levels للصفوف المعطاة (أو لكل ما له استهلاك).
     *
     * @return int عدد الأصناف التي تغيّر حدها
     */
    public static function applyLevels(Collection $rows): int
    {
        $n = 0;
        foreach ($rows->where('rop', '>', 0) as $r) {
            if (abs($r['rop'] - $r['reorder_level']) > 0.0005) {
                DB::table('stock_levels')->where(['location_id' => $r['location_id'], 'product_id' => $r['product_id']])->update(['reorder_level' => $r['rop'], 'updated_at' => now()]);
                $n++;
            }
        }

        return $n;
    }

    /**
     * أمر شراء للأصناف السريعة التي بلغت حدها الديناميكي: يضبط حدها ثم يطلبها من موردها المفضل (أو آخر مورد) عبر الطلبيات الذكية.
     *
     * @return array{orders: Collection, skipped: int, items: int}
     */
    public static function orderFast(User $user, Collection $rows): array
    {
        $fast = $rows->where('speed', 'fast')->where('below', true)->where('draft', false);
        if ($fast->isEmpty()) {
            throw ValidationException::withMessages(['turnover' => __('لا يوجد صنف سريع بلغ حد الطلب الآن.')]);
        }
        self::applyLevels($fast);
        $smart = app(SmartReorder::class);
        $keys = $fast->pluck('key')->all();
        $lines = [];
        foreach ($smart->proposals($user->establishment_id, $fast->pluck('location_id')->unique()->values())['groups'] as $g) {
            foreach ($g['lines'] as $l) {
                $k = $g['location']->id.':'.$l['product_id'];
                if (in_array($k, $keys, true) && $g['supplier']) {
                    $lines[$k] = ['qty' => $l['quantity'], 'supplier_id' => $g['supplier']->id];
                }
            }
        }
        if (! $lines) {
            throw ValidationException::withMessages(['turnover' => __('الأصناف السريعة التي بلغت حدها بلا مورد أو عليها أمر شراء مفتوح. حدّد المورد من الطلبيات الذكية.')]);
        }
        $out = $smart->createDrafts($user, $lines);

        return $out + ['items' => count($lines)];
    }

    /** المهمة اليومية: تحديث حدود الطلب الديناميكية قبل الطلبيات الذكية، للمنشأة التي فعّلت ذلك */
    public static function runDaily(Establishment $est): int
    {
        $s = self::settings($est);
        if (! $s['auto_levels'] || ! \App\Support\Addons::on($est, 'smart_purchasing')) {
            return 0;
        }
        $locs = Location::whereIn('branch_id', $est->branches()->pluck('id'))->where('is_active', true)->pluck('id');

        return self::applyLevels(self::rows($est, $locs, $s));
    }
}
