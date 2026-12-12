<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\Product;
use App\Models\Promotion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * المخزون الراكد (طلب حسن، TAS-3181): لكل صنف مخزني في كل فرع، من الحركة الفعلية: أيام منذ آخر بيع، وسرعة البيع
 * في النافذة، وأيام التغطية، وعمر المخزون من أول استلام، وأقرب انتهاء صلاحية. الدرجة: بطيء (التغطية أطول من الحد)،
 * وراكد (لم يُبع منذ مدة)، وميت (لم يُبع منذ مدة أطول أو لم يُبع إطلاقًا). الصنف الجديد (أحدث من new_days) لا يُحسب.
 *
 * والاقتراح حسب الدرجة والهامش: خصم نسبة لا ينزل بالسعر عن التكلفة + أدنى هامش يحدده التاجر، أو «اشترِ 2 واحصل على الثالث بخصم»
 * حين يضيق الهامش، أو نقل الكمية إلى فرع يبيع الصنف، أو مراجعة السعر وإيقاف الشراء إن لم يبقَ هامش لأي خصم.
 */
class SlowStock
{
    public const GRADES = [
        'dead' => ['ميت', 'لم يُبع منذ مدة طويلة'],
        'stagnant' => ['راكد', 'توقف بيعه'],
        'slow' => ['بطيء', 'يبيع ببطء ويكفي رصيده مدة طويلة'],
    ];

    /** ترتيب العرض: الميت أولًا */
    public const RANK = ['dead' => 3, 'stagnant' => 2, 'slow' => 1];

    /** خصم البداية لكل درجة (%)، والصلاحية القريبة تبدأ بأعلى */
    public const TARGET = ['slow' => 10, 'stagnant' => 20, 'dead' => 30, 'expiry' => 40];

    /** الصلاحية القريبة: تنتهي خلال هذه الأيام */
    public const EXPIRY_DAYS = 60;

    public const DEFAULTS = ['window' => 90, 'slow_cover' => 90, 'stagnant_days' => 45, 'dead_days' => 90, 'new_days' => 30, 'min_margin' => 5, 'promo_days' => 14];

    /** حدود كل إعداد [أدنى، أعلى] */
    public const LIMITS = ['window' => [30, 365], 'slow_cover' => [30, 730], 'stagnant_days' => [14, 365], 'dead_days' => [30, 730], 'new_days' => [0, 180], 'min_margin' => [0, 50], 'promo_days' => [3, 90]];

    public static function settings(Establishment $est): array
    {
        $s = array_intersect_key((array) ($est->settings['slow_stock'] ?? []), self::DEFAULTS) + self::DEFAULTS;
        $s['dead_days'] = max($s['dead_days'], $s['stagnant_days'] + 1);

        return array_map('intval', $s);
    }

    public static function saveSettings(Establishment $est, array $input): void
    {
        $s = [];
        foreach (self::LIMITS as $k => [$min, $max]) {
            $s[$k] = max($min, min($max, (int) ($input[$k] ?? self::DEFAULTS[$k])));
        }
        $settings = (array) $est->settings;
        $settings['slow_stock'] = $s;
        $est->forceFill(['settings' => $settings])->save();
        Cache::forget('slow-stock:'.$est->id);
    }

    /**
     * @param  Collection<int, int>  $branchIds
     * @return Collection<int, array> صف لكل (فرع، صنف) راكد، الأعلى قيمة مجمّدة أولًا
     */
    public static function rows(Establishment $est, Collection $branchIds, ?array $s = null): Collection
    {
        $s ??= self::settings($est);
        $now = now();
        $branches = Branch::whereIn('id', $branchIds)->where('establishment_id', $est->id)->pluck('name', 'id');
        if ($branches->isEmpty()) {
            return collect();
        }
        $key = fn ($r) => $r->branch_id.':'.$r->product_id;
        $moves = fn () => DB::table('stock_movements as m')->join('locations as l', 'l.id', '=', 'm.location_id')->whereIn('l.branch_id', $branches->keys());

        $stock = DB::table('stock_levels as s')->join('locations as l', 'l.id', '=', 's.location_id')->join('products as p', 'p.id', '=', 's.product_id')
            ->where('p.establishment_id', $est->id)->whereNull('p.deleted_at')->where('p.type', 'stock')->where('p.is_active', true)->where('p.has_variants', false)
            ->whereIn('l.branch_id', $branches->keys())
            ->groupBy('l.branch_id', 's.product_id', 'p.name', 'p.sku', 'p.price', 'p.cost', 'p.category_id', 'p.no_discount')
            ->havingRaw('SUM(s.quantity) > 0')
            ->selectRaw('l.branch_id, s.product_id, p.name, p.sku, p.price, p.cost, p.category_id, p.no_discount, SUM(s.quantity) as qty')->get();
        if ($stock->isEmpty()) {
            return collect();
        }
        $ids = $stock->pluck('product_id')->unique()->values();
        $sold = $moves()->whereIn('m.product_id', $ids)->whereIn('m.reason', ['sale', 'sale_return'])->where('m.created_at', '>=', $now->copy()->subDays($s['window']))
            ->groupBy('l.branch_id', 'm.product_id')->selectRaw('l.branch_id, m.product_id, -SUM(m.quantity) as qty')->get()->keyBy($key);
        $lastSale = $moves()->whereIn('m.product_id', $ids)->where('m.reason', 'sale')
            ->groupBy('l.branch_id', 'm.product_id')->selectRaw('l.branch_id, m.product_id, MAX(m.created_at) as at')->get()->keyBy($key);
        $firstIn = $moves()->whereIn('m.product_id', $ids)->where('m.quantity', '>', 0)->whereNotIn('m.reason', ['sale_return'])
            ->groupBy('l.branch_id', 'm.product_id')->selectRaw('l.branch_id, m.product_id, MIN(m.created_at) as at')->get()->keyBy($key);
        $expiry = DB::table('stock_batches as b')->join('locations as l', 'l.id', '=', 'b.location_id')->whereIn('l.branch_id', $branches->keys())
            ->whereIn('b.product_id', $ids)->where('b.quantity', '>', 0)->whereNotNull('b.expires_on')
            ->groupBy('l.branch_id', 'b.product_id')->selectRaw('l.branch_id, b.product_id, MIN(b.expires_on) as at')->get()->keyBy($key);
        $onOrder = DB::table('purchase_order_items as i')->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')->join('locations as l', 'l.id', '=', 'o.location_id')
            ->where('o.establishment_id', $est->id)->whereIn('l.branch_id', $branches->keys())->whereIn('o.status', ['sent', 'partial'])->whereIn('i.product_id', $ids)
            ->whereColumn('i.quantity', '>', 'i.received_quantity')->select('l.branch_id', 'i.product_id')->distinct()->get()->keyBy($key);
        // عرض تلقائي موجّه (أصناف أو تصنيفات): كود الخصم وعرض «كل الأصناف» لا يصرّفان صنفًا بعينه
        $running = Promotion::where('establishment_id', $est->id)->where('is_active', true)->whereNull('code')->where('scope', '!=', 'all')->get()
            ->filter(fn ($p) => in_array($p->state(), ['active', 'scheduled'], true));
        $products = Product::whereIn('id', $ids)->get()->keyBy('id');
        $vat = $est->prices_include_vat ? 1 + (float) $est->vat_rate / 100 : 1;

        // سرعة البيع اليومية للصنف في كل فرع (لاقتراح النقل إلى فرع يبيعه)
        $velocity = $sold->map(fn ($r) => max(0, (float) $r->qty) / $s['window']);

        $levels = $stock->mapWithKeys(fn ($r) => [$key($r) => (float) $r->qty]);

        return $stock->map(function ($r) use ($s, $now, $key, $sold, $lastSale, $firstIn, $expiry, $onOrder, $running, $products, $velocity, $vat, $branches, $levels) {
            $k = $key($r);
            $qty = (float) $r->qty;
            $first = isset($firstIn[$k]) ? Carbon::parse($firstIn[$k]->at) : null;
            $age = $first ? (int) $first->diffInDays($now) : null;
            if ($age !== null && $age < $s['new_days']) {
                return null; // صنف جديد لم يأخذ فرصته في البيع
            }
            $last = isset($lastSale[$k]) ? Carbon::parse($lastSale[$k]->at) : null;
            $idle = $last ? (int) $last->diffInDays($now) : $age;
            $v = (float) ($velocity[$k] ?? 0);
            $cover = $v > 0 ? $qty / $v : null;
            $exp = isset($expiry[$k]) ? Carbon::parse($expiry[$k]->at) : null;
            $expired = $exp && $exp->lt($now->copy()->startOfDay()); // فيه دفعة منتهية: تُتلف أو تُرجع ولا تُصرّف بعرض
            $expiring = $exp && ! $expired && $exp->lte($now->copy()->addDays(self::EXPIRY_DAYS));
            $grade = match (true) {
                ! $last && ($age === null || $age >= $s['stagnant_days']) => 'dead',
                $idle !== null && $idle >= $s['dead_days'] => 'dead',
                $idle !== null && $idle >= $s['stagnant_days'] => 'stagnant',
                $cover !== null && $cover > $s['slow_cover'] => 'slow',
                $expiring && ($cover === null || $exp->lt($now->copy()->addDays((int) ceil($cover)))) => 'slow', // لن يُباع قبل انتهاء صلاحيته
                default => null,
            };
            if (! $grade) {
                return null;
            }
            $price = (float) $r->price;
            $cost = (float) $r->cost;
            $promo = $products[$r->product_id] ?? null;
            $promo = $promo ? $running->first(fn ($p) => $p->appliesTo($promo) && ($p->branch_ids === null || in_array($r->branch_id, $p->branch_ids, true))) : null;

            // فرع آخر يبيع الصنف ورصيده يكفيه أقل من شهر: يُنقل إليه ما يحتاجه
            $to = $velocity->filter(fn ($vel, $kk) => $vel > 0 && str_ends_with($kk, ':'.$r->product_id) && (int) strtok($kk, ':') !== (int) $r->branch_id)->sortDesc();
            $transfer = null;
            foreach ($to as $kk => $vel) {
                $toBranch = (int) strtok($kk, ':');
                $have = (float) ($levels[$kk] ?? 0);
                $need = (int) ceil($vel * 30 - $have);
                if ($need > 0) {
                    $transfer = ['branch_id' => $toBranch, 'branch' => $branches[$toBranch] ?? Branch::whereKey($toBranch)->value('name'), 'qty' => min($qty, $need)];
                    break;
                }
            }

            return [
                'key' => $k, 'branch_id' => (int) $r->branch_id, 'branch' => $branches[$r->branch_id] ?? '', 'product_id' => (int) $r->product_id,
                'public_id' => $products[$r->product_id]?->public_id, 'name' => $r->name, 'sku' => $r->sku, 'category_id' => $r->category_id,
                'qty' => $qty, 'price' => $price, 'cost' => $cost, 'value' => round($qty * $cost, 2), 'retail' => round($qty * $price, 2),
                'sold' => max(0, (float) ($sold[$k]->qty ?? 0)), 'velocity' => round($v, 3), 'cover' => $cover === null ? null : (int) ceil($cover),
                'last_sale' => $last, 'idle' => $idle, 'age' => $age, 'expires_on' => $exp, 'expiring' => (bool) $expiring, 'expired' => (bool) $expired,
                'grade' => $grade, 'on_order' => isset($onOrder[$k]), 'promotion' => $promo,
                'suggestion' => self::suggest($grade, (bool) $expiring, $price / $vat, $cost, (bool) $r->no_discount, $s['min_margin'], $transfer),
            ];
        })->filter()->sortBy([fn ($a, $b) => self::RANK[$b['grade']] <=> self::RANK[$a['grade']], fn ($a, $b) => $b['value'] <=> $a['value']])->values();
    }

    /**
     * الاقتراح: type = percent (value %) | bxgy (اشترِ 2 والثالث بخصم value %) | transfer | review (لا هامش لأي خصم)،
     * وmax = أعلى خصم يبقي السعر فوق التكلفة + أدنى هامش. السعر النهائي (no_discount) لا يُخصم.
     */
    public static function suggest(string $grade, bool $expiring, float $netPrice, float $cost, bool $noDiscount, int $minMargin, ?array $transfer): array
    {
        $target = self::TARGET[$expiring ? 'expiry' : $grade];
        $max = $netPrice <= 0 ? 0 : ($cost > 0 ? (int) (floor((1 - $cost * (1 + $minMargin / 100) / $netPrice) * 100 / 5) * 5) : 50);
        $max = max(0, min(70, $max));
        if ($transfer && ($grade !== 'slow' || $max < 5 || $noDiscount)) {
            return ['type' => 'transfer', 'value' => null, 'max' => $max, 'transfer' => $transfer];
        }
        if ($noDiscount) {
            return ['type' => 'review', 'value' => null, 'max' => 0, 'transfer' => $transfer, 'reason' => 'no_discount'];
        }
        // الهامش أضيق من الخصم المطلوب للدرجة: «اشترِ 2 والثالث بخصم» يصرّف ثلاث قطع ومتوسط خصمها الثلث فقط، فيبقى الهامش
        if ($max >= 10 && $max < $target) {
            return ['type' => 'bxgy', 'value' => (int) min(100, floor($max * 3 / 10) * 10), 'max' => $max, 'transfer' => $transfer];
        }
        if ($max >= 5) {
            return ['type' => 'percent', 'value' => min($target, $max), 'max' => $max, 'transfer' => $transfer];
        }

        return ['type' => 'review', 'value' => null, 'max' => 0, 'transfer' => $transfer, 'reason' => 'margin'];
    }

    /** ملخص للوحة والتنبيه، محفوظ ساعة */
    public static function summary(Establishment $est): array
    {
        return Cache::remember('slow-stock:'.$est->id, 3600, function () use ($est) {
            $rows = self::rows($est, Branch::where('establishment_id', $est->id)->pluck('id'));

            return ['count' => $rows->count(), 'dead' => $rows->where('grade', 'dead')->count(), 'value' => round((float) $rows->sum('value'), 2),
                'open' => $rows->whereNull('promotion')->whereIn('suggestion.type', ['percent', 'bxgy'])->count()];
        });
    }

    /**
     * ينشئ عروض التصريف المقترحة للصفوف المختارة: عرض لكل (نوع، قيمة، فرع) يجمع أصنافه، يبدأ الآن ومدته promo_days.
     *
     * @param  list<array>  $rows
     * @return list<Promotion>
     */
    public static function promote(Establishment $est, array $rows, int $userId, ?array $s = null): array
    {
        $s ??= self::settings($est);
        $branchCount = Branch::where('establishment_id', $est->id)->count();
        $groups = collect($rows)->filter(fn ($r) => in_array($r['suggestion']['type'], ['percent', 'bxgy'], true) && ! $r['promotion'])
            ->groupBy(fn ($r) => $r['suggestion']['type'].':'.$r['suggestion']['value'].':'.$r['branch_id']);
        $out = [];
        DB::transaction(function () use ($est, $groups, $userId, $s, $branchCount, &$out) {
            foreach ($groups as $items) {
                $first = $items->first();
                $sg = $first['suggestion'];
                $name = $sg['type'] === 'percent'
                    ? __('تصريف المخزون الراكد — خصم :v% — :branch', ['v' => $sg['value'], 'branch' => $first['branch']])
                    : __('تصريف المخزون الراكد — اشترِ 2 والثالث بخصم :v% — :branch', ['v' => $sg['value'], 'branch' => $first['branch']]);
                $out[] = Promotion::create([
                    'establishment_id' => $est->id, 'name' => mb_substr($name, 0, 120), 'type' => $sg['type'],
                    'value' => $sg['type'] === 'percent' ? $sg['value'] : 0,
                    'buy_qty' => $sg['type'] === 'bxgy' ? 2 : null, 'get_qty' => $sg['type'] === 'bxgy' ? 1 : null, 'get_percent' => $sg['type'] === 'bxgy' ? $sg['value'] : 100,
                    'scope' => 'products', 'product_ids' => $items->pluck('product_id')->unique()->values()->all(),
                    'branch_ids' => $branchCount > 1 ? [$first['branch_id']] : null,
                    'starts_at' => now(), 'ends_at' => now()->addDays($s['promo_days'])->endOfDay(), 'is_active' => true, 'created_by' => $userId,
                ]);
            }
        });
        Cache::forget('slow-stock:'.$est->id);

        return $out;
    }
}
