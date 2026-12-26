<?php

namespace App\Reports\Stock;

use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Support\HijriSeasons;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * توقع المبيعات للأيام القادمة (TAS-3967): لكل صنف ويوم = متوسط مرجّح لمبيعات اليوم نفسه من الأسبوع في الأسابيع السابقة
 * (الأقرب أثقل)، مضروبًا في معامل المناسبة من السنة الماضية: رمضان والعيد والأضحى بتاريخها الهجري، وغيرها باليوم المقابل (−364 يومًا).
 * ومنه احتياج الخامات من الوصفات مقابل الرصيد والمطلوب في أوامر مفتوحة، والكمية المقترح شراؤها بوحدة الشراء.
 */
class SalesForecast extends Report
{
    public const VIEWS = ['items' => 'الأصناف حسب اليوم', 'days' => 'المبيعات المتوقعة لكل يوم', 'materials' => 'الخامات المطلوبة'];

    public const DAYS = ['7' => 'أسبوع', '14' => 'أسبوعان'];

    public const WEEKS = ['8' => 'آخر 8 أسابيع', '4' => 'آخر 4 أسابيع', '12' => 'آخر 12 أسبوعًا'];

    /** نتيجة الحساب لكل طلب (الأعمدة والأسطر من الحساب نفسه) */
    private ?array $memo = null;

    public static function key(): string { return 'sales-forecast'; }

    public static function title(): string { return __('توقع المبيعات'); }

    public static function group(): string { return 'stock'; }

    public static function description(): string
    {
        return __('مبيعات كل صنف المتوقعة في الأيام القادمة من مبيعات اليوم نفسه في الأسابيع السابقة، مع أثر المناسبات من السنة الماضية (رمضان والعيد والأضحى بتاريخها الهجري). ومنها الخامات التي تحتاجها حسب الوصفات، والرصيد الحالي، والكمية المقترح شراؤها.');
    }

    public function filters(): array { return ['branch', 'category', 'forecast_view', 'forecast_days', 'forecast_weeks']; }

    private function view(ReportContext $ctx): string
    {
        return $ctx->str('forecast_view', array_keys(self::VIEWS), 'items');
    }

    private function dates(ReportContext $ctx): array
    {
        $today = CarbonImmutable::now(config('app.display_timezone'))->startOfDay();
        $n = (int) $ctx->str('forecast_days', array_map('strval', array_keys(self::DAYS)), '7');

        return array_map(fn ($i) => $today->addDays($i), range(1, $n));
    }

    public function columns(ReportContext $ctx): array
    {
        return match ($this->view($ctx)) {
            'days' => ['date' => [__('اليوم'), 'text'], 'occasion' => [__('المناسبة'), 'text'], 'factor' => [__('معامل المناسبة'), 'qty'], 'qty' => [__('الكمية المتوقعة'), 'qty'], 'net' => [__('المبيعات المتوقعة'), 'money']],
            'materials' => ['name' => [__('الخامة'), 'text'], 'unit' => [__('الوحدة'), 'text'], 'need' => [__('الاحتياج المتوقع'), 'qty'], 'stock' => [__('الرصيد'), 'qty'],
                'on_order' => [__('في أوامر مفتوحة'), 'qty'], 'reorder' => [__('حد الطلب'), 'qty'], 'shortfall' => [__('النقص'), 'qty'], 'buy' => [__('المقترح شراؤه'), 'text'],
                'cost' => [__('التكلفة التقديرية'), 'money'], 'supplier' => [__('المورد'), 'text']],
            default => ['name' => [__('الصنف'), 'text']]
                + collect($this->dates($ctx))->mapWithKeys(fn ($d) => ['d'.$d->format('md') => [$d->locale(app()->getLocale())->isoFormat('dddd').' '.$d->format('d/m'), 'qty']])->all()
                + ['qty' => [__('الإجمالي'), 'qty'], 'net' => [__('المبيعات المتوقعة'), 'money']],
        };
    }

    /**
     * التوقع: [product_id => [Y-m-d => الكمية]]، ومعامل كل يوم ومناسبته، ومتوسط سعر الوحدة.
     *
     * @return array{qty: array<int, array<string, float>>, days: array<string, array{factor: float, occasion: ?string}>, price: array<int, float>, names: array<int, string>}
     */
    public function forecast(ReportContext $ctx): array
    {
        if ($this->memo) {
            return $this->memo;
        }
        $dates = $this->dates($ctx);
        $weeks = (int) $ctx->str('forecast_weeks', array_map('strval', array_keys(self::WEEKS)), '8');
        $today = $dates[0]->subDay();
        $from = $today->subDays($weeks * 7 - 1);

        $daily = $this->daily($ctx, $from, $today->endOfDay());
        $qty = [];
        foreach ($daily['by'] as $pid => $byDay) {
            foreach ($dates as $d) {
                $sum = 0.0;
                $w = 0;
                for ($k = 1; $k <= $weeks; $k++) {
                    $weight = $weeks - $k + 1;
                    $sum += ($byDay[$d->subDays(7 * $k)->toDateString()] ?? 0) * $weight;
                    $w += $weight;
                }
                $qty[$pid][$d->toDateString()] = $w ? $sum / $w : 0.0;
            }
        }
        // معامل المناسبة من السنة الماضية على مستوى الفرع كله (أثبت من الصنف الواحد)
        $days = [];
        $history = $this->daily($ctx, $dates[0]->subDays(400), $dates[count($dates) - 1]->subDays(330)->endOfDay(), true)['total'];
        foreach ($dates as $d) {
            [$ref, $occasion] = $this->reference($d);
            $win = fn (CarbonImmutable $c, int $from, int $to) => array_sum(array_map(fn ($i) => $history[$c->addDays($i)->toDateString()] ?? 0, range($from, $to)));
            $near = $win($ref, -1, 1) / 3;
            $base = $win($ref, -35, -8) / 28;
            $factor = $base > 0 && $near > 0 ? max(0.5, min(2.5, $near / $base)) : 1.0;
            $days[$d->toDateString()] = ['factor' => round($factor, 2), 'occasion' => $occasion];
            foreach ($qty as $pid => $_) {
                $qty[$pid][$d->toDateString()] *= $factor;
            }
        }

        return $this->memo = ['qty' => array_filter($qty, fn ($r) => array_sum($r) > 0.005), 'days' => $days, 'price' => $daily['price'], 'names' => $daily['names']];
    }

    /** اليوم المقابل في السنة الماضية: داخل رمضان والعيد أو موسم الأضحى = اليوم نفسه من الموسم السابق، وإلا قبل 364 يومًا (اليوم نفسه من الأسبوع) */
    private function reference(CarbonImmutable $d): array
    {
        foreach (HijriSeasons::EVENTS as $event => $label) {
            $periods = HijriSeasons::periods($event);
            foreach ($periods as $i => [$start, $end]) {
                if ($i > 0 && $d->toDateString() >= $start->toDateString() && $d->toDateString() <= $end->toDateString()) {
                    return [$periods[$i - 1][0]->addDays((int) $start->diffInDays($d)), __($label)];
                }
            }
        }

        return [$d->subDays(364), null];
    }

    /** صافي الكمية المباعة لكل صنف ويوم (بتوقيت العرض)، أو مجموع كل الأصناف لكل يوم */
    private function daily(ReportContext $ctx, CarbonImmutable $from, CarbonImmutable $to, bool $totalOnly = false): array
    {
        $tz = config('app.display_timezone');
        $s = ReportContext::sign();
        $rows = DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->join('products', 'products.id', '=', 'invoice_items.product_id')
            ->where('invoices.establishment_id', $ctx->estId)->whereIn('invoices.branch_id', $ctx->branchIds)->where('invoices.status', 'issued')
            ->whereIn('invoices.kind', ['sale', 'return'])
            ->whereBetween('invoices.issued_at', [$from->setTimezone(config('app.timezone')), $to->setTimezone(config('app.timezone'))])
            ->when(! $totalOnly && $ctx->int('category'), fn ($q) => $q->whereIn('products.category_id', Category::subtree($ctx->int('category'))))
            ->get(['invoice_items.product_id', 'invoice_items.name', 'invoices.issued_at', DB::raw("$s * invoice_items.quantity * invoice_items.unit_factor AS qty"), DB::raw("$s * (invoice_items.line_total - invoice_items.vat) AS net")]);
        $by = [];
        $total = [];
        $net = [];
        $names = [];
        foreach ($rows as $r) {
            $day = CarbonImmutable::parse($r->issued_at, config('app.timezone'))->setTimezone($tz)->toDateString();
            $total[$day] = ($total[$day] ?? 0) + (float) $r->qty;
            if (! $totalOnly) {
                $by[$r->product_id][$day] = ($by[$r->product_id][$day] ?? 0) + (float) $r->qty;
                $net[$r->product_id] = ($net[$r->product_id] ?? [0, 0]);
                $net[$r->product_id][0] += (float) $r->net;
                $net[$r->product_id][1] += (float) $r->qty;
                $names[$r->product_id] ??= $r->name;
            }
        }

        return ['by' => $by, 'total' => $total, 'price' => array_map(fn ($n) => $n[1] > 0 ? $n[0] / $n[1] : 0.0, $net), 'names' => $names];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $f = $this->forecast($ctx);
        $f['names'] = Product::whereIn('id', array_keys($f['qty']))->get()->mapWithKeys(fn ($p) => [$p->id => $p->label()])->all() + $f['names'];

        return match ($this->view($ctx)) {
            'days' => collect($f['days'])->map(function ($d, $date) use ($f) {
                $q = array_sum(array_map(fn ($r) => $r[$date] ?? 0, $f['qty']));
                $n = array_sum(array_map(fn ($pid) => ($f['qty'][$pid][$date] ?? 0) * ($f['price'][$pid] ?? 0), array_keys($f['qty'])));
                $day = CarbonImmutable::parse($date);

                return ['date' => $day->locale(app()->getLocale())->isoFormat('dddd').' '.$day->format('Y-m-d'), 'occasion' => $d['occasion'] ?? '—', 'factor' => $d['factor'], 'qty' => round($q, 1), 'net' => round($n, 2)];
            })->values(),
            'materials' => $this->materials($ctx, $f),
            default => collect($f['qty'])->map(function ($days, $pid) use ($f) {
                $row = ['name' => $f['names'][$pid] ?? '—'];
                foreach ($days as $date => $q) {
                    $row['d'.CarbonImmutable::parse($date)->format('md')] = round($q, 1);
                }
                $total = array_sum($days);

                return $row + ['qty' => round($total, 1), 'net' => round($total * ($f['price'][$pid] ?? 0), 2)];
            })->sortByDesc('net')->values(),
        };
    }

    /** الخامات: الكمية المتوقعة × الوصفة، مقابل رصيد مواقع الفروع والمطلوب في أوامر شراء مفتوحة، والمقترح = الاحتياج + حد الطلب − الرصيد − المطلوب */
    private function materials(ReportContext $ctx, array $f): Collection
    {
        $products = Product::with('components')->whereIn('id', array_keys($f['qty']))->get();
        $need = [];
        foreach ($products as $p) {
            if (! $p->deductsComponents()) {
                if ($p->type === 'stock' && ! $p->in_house) {
                    $need[$p->id] = ($need[$p->id] ?? 0) + array_sum($f['qty'][$p->id]); // صنف جاهز يُشترى كما هو
                }

                continue;
            }
            foreach ($p->components as $c) {
                $need[$c->id] = ($need[$c->id] ?? 0) + array_sum($f['qty'][$p->id]) * (float) $c->pivot->quantity;
            }
        }
        if (! $need) {
            return collect();
        }
        $locations = Location::whereIn('branch_id', $ctx->branchIds)->pluck('id');
        $stock = DB::table('stock_levels')->whereIn('location_id', $locations)->whereIn('product_id', array_keys($need))
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity) qty, SUM(reorder_level) reorder')->get()->keyBy('product_id');
        $onOrder = DB::table('purchase_order_items as i')->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
            ->where('o.establishment_id', $ctx->estId)->whereIn('o.location_id', $locations)->whereIn('o.status', ['sent', 'partial'])->whereIn('i.product_id', array_keys($need))
            ->groupBy('i.product_id')->selectRaw('i.product_id, SUM(CASE WHEN i.quantity > i.received_quantity THEN (i.quantity - i.received_quantity) * COALESCE(i.unit_factor, 1) ELSE 0 END) qty')
            ->pluck('qty', 'i.product_id');
        $materials = Product::with(['units', 'preferredSupplier:id,name'])->whereIn('id', array_keys($need))->get()->keyBy('id');

        return collect($need)->map(function ($q, $id) use ($materials, $stock, $onOrder) {
            $m = $materials[$id] ?? null;
            if (! $m) {
                return null;
            }
            $have = (float) ($stock[$id]->qty ?? 0);
            $reorder = (float) ($stock[$id]->reorder ?? 0);
            $ordered = (float) ($onOrder[$id] ?? 0);
            $short = max(0, $q - $have - $ordered);
            $buyBase = max(0, $q + $reorder - $have - $ordered);
            $unit = $m->units->firstWhere('is_default_purchase', true);
            $factor = $unit ? (float) $unit->factor : 1.0;
            $buy = $buyBase > 0 ? ceil(round($buyBase / $factor, 3)) : 0;

            return [
                'name' => $m->label(), 'unit' => __((string) $m->unit), 'need' => round($q, 2), 'stock' => round($have, 2), 'on_order' => round($ordered, 2), 'reorder' => round($reorder, 2),
                'shortfall' => round($short, 2), 'buy' => $buy > 0 ? rtrim(rtrim(number_format($buy, 2, '.', ''), '0'), '.').' '.($unit ? $unit->name : __((string) $m->unit)) : '—',
                'cost' => round($buy * $factor * (float) $m->cost, 2), 'supplier' => $m->preferredSupplier?->name ?? '—',
            ];
        })->filter()->sortByDesc('shortfall')->values();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        if ($rows->isEmpty()) {
            return null;
        }

        return match ($this->view($ctx)) {
            'materials' => ['cost' => round($rows->sum('cost'), 2)],
            default => ['qty' => round($rows->sum('qty'), 1), 'net' => round($rows->sum('net'), 2)],
        };
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        $f = $this->forecast($ctx);
        $net = 0.0;
        foreach ($f['qty'] as $pid => $days) {
            $net += array_sum($days) * ($f['price'][$pid] ?? 0);
        }
        $occasions = collect($f['days'])->pluck('occasion')->filter()->unique()->implode('، ');

        return array_values(array_filter([
            [__('المبيعات المتوقعة'), round($net, 2), 'money', null],
            [__('أصناف متوقع بيعها'), count($f['qty']), 'int', null],
            $this->view($ctx) === 'materials' && $t ? [__('تكلفة الشراء المقترح'), $t['cost'], 'money', null] : null,
            $occasions ? [__('مناسبة في الفترة'), $occasions, 'text', 'good'] : null,
        ]));
    }
}
