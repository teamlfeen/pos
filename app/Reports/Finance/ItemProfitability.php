<?php

namespace App\Reports\Finance;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Services\BranchCosts;
use App\Services\Modifiers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ربحية الأصناف بالتكلفة الكاملة (TAS-3967): تكلفة الخامات والتغليف من الوصفة، والإضافات والمجاني (TAS-3965)،
 * ثم نصيب كل صنف من الرواتب والإيجار وبقية المصروفات في دفاتر فرعه بالأساس الذي يختاره التاجر.
 * التوزيع إداري للتقرير فقط ولا يغيّر القيود. والمجاني على الفاتورة كلها يدخل مع المصروفات الأخرى.
 */
class ItemProfitability extends Report
{
    public const BASES = ['sales' => 'نسبة من المبيعات', 'units' => 'لكل وحدة مبيعة', 'prep' => 'حسب وقت التحضير'];

    /** مجموعات المصروفات غير المباشرة من تقرير ربح الفروع */
    private const POOLS = ['salaries' => ['salaries'], 'rent' => ['rent', 'utilities'], 'other' => ['depreciation', 'other_opex', 'bank']];

    public static function key(): string { return 'item-profitability'; }

    public static function title(): string { return __('ربحية الأصناف'); }

    public static function group(): string { return 'finance'; }

    public static function description(): string
    {
        return __('التكلفة الكاملة لكل صنف: الخامات والتغليف من الوصفة، والإضافات والمجاني، ثم نصيبه من الرواتب والإيجار والمصروفات المسجلة على فرعه في الفترة، بالأساس الذي تختاره. والنتيجة صافي الربح الحقيقي للصنف. التوزيع للتحليل فقط ولا يغيّر القيود.');
    }

    public function filters(): array { return ['range', 'branch', 'category', 'product', 'alloc_basis']; }

    private function basis(ReportContext $ctx): string
    {
        return $ctx->str('alloc_basis', array_keys(self::BASES), 'sales');
    }

    public function columns(ReportContext $ctx): array
    {
        // النتيجة أولًا (السعر والتكلفة وصافي الربح)، ثم تفصيل التكلفة
        return [
            'name' => [__('الصنف'), 'text'], 'qty' => [__('الكمية'), 'qty'], 'price' => [__('متوسط السعر'), 'money'], 'net' => [__('صافي المبيعات'), 'money'],
            'unit_cost' => [__('تكلفة الوحدة'), 'money'], 'food_cost' => [__('نسبة التكلفة'), 'percent'], 'full_unit' => [__('التكلفة الكاملة للوحدة'), 'money'],
            'profit' => [__('صافي الربح'), 'money'], 'margin' => [__('هامش الصافي'), 'percent'],
            'materials' => [__('الخامات'), 'money'], 'packaging' => [__('تغليف'), 'money'], 'extras' => [__('الإضافات والمجاني'), 'money'],
            'salaries' => [__('نصيب الرواتب'), 'money'], 'overhead' => [__('الإيجار والمصروفات الأخرى'), 'money'],
        ];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $s = ReportContext::sign();
        $lines = $ctx->invoices(DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id'))
            ->join('products', 'products.id', '=', 'invoice_items.product_id')
            ->when($ctx->int('category'), fn ($q, $v) => $q->whereIn('products.category_id', Category::subtree($v)))
            ->when($ctx->int('product'), fn ($q, $v) => $q->where('invoice_items.product_id', $v))
            ->get(['invoice_items.id', 'invoice_items.product_id', 'invoices.branch_id', 'invoice_items.name', 'invoice_items.modifiers', 'invoices.kind',
                DB::raw("$s * invoice_items.quantity * invoice_items.unit_factor AS qty"), DB::raw("$s * (invoice_items.line_total - invoice_items.vat) AS net"),
                DB::raw("$s * invoice_items.quantity AS sold"), DB::raw('invoice_items.unit_cost AS unit_cost')]);
        if ($lines->isEmpty()) {
            return collect();
        }
        $products = Product::with('components')->whereIn('id', $lines->pluck('product_id')->unique())->get()->keyBy('id');
        // المجاني على سطر محدد يُحمَّل على صنفه، وعلى الفاتورة كلها يُضاف إلى المصروفات الأخرى
        $free = $ctx->invoices(DB::table('free_items')->join('invoices', 'invoices.id', '=', 'free_items.invoice_id'))
            ->get(['free_items.invoice_item_id', 'invoices.branch_id', DB::raw('free_items.quantity * free_items.unit_cost AS cost')]);
        $freeByLine = $free->whereNotNull('invoice_item_id')->groupBy('invoice_item_id')->map(fn ($g) => (float) $g->sum('cost'));

        $rows = [];
        $basis = []; // [branch][product] => قيمة الأساس
        foreach ($lines as $l) {
            $p = $products[$l->product_id];
            $mods = (float) Modifiers::cost(is_string($l->modifiers) ? json_decode($l->modifiers, true) : $l->modifiers);
            $sold = (float) $l->sold;
            $base = max(0, (float) $l->unit_cost - $mods) * $sold; // تكلفة الصنف نفسه بلا الإضافات
            $pack = $base * $this->packagingShare($p);
            $r = &$rows[$l->product_id];
            $r ??= ['name' => $p->label(), 'qty' => 0.0, 'net' => 0.0, 'materials' => 0.0, 'packaging' => 0.0, 'extras' => 0.0];
            $r['qty'] += (float) $l->qty;
            $r['net'] += (float) $l->net;
            $r['materials'] += $base - $pack;
            $r['packaging'] += $pack;
            $r['extras'] += $mods * $sold + ($l->kind === 'sale' ? ($freeByLine[$l->id] ?? 0) : 0);
            unset($r);
            $basis[$l->branch_id][$l->product_id] = ($basis[$l->branch_id][$l->product_id] ?? 0) + match ($this->basis($ctx)) {
                'units' => (float) $l->qty,
                'prep' => (float) $l->qty * (float) ($p->prep_minutes ?: 1),
                default => max(0, (float) $l->net),
            };
        }

        $shares = $this->allocate($ctx, $basis, $free->whereNull('invoice_item_id')->groupBy('branch_id')->map(fn ($g) => (float) $g->sum('cost')));

        return collect($rows)->map(function ($r, $pid) use ($shares) {
            $direct = $r['materials'] + $r['packaging'] + $r['extras'];
            $sh = $shares[$pid] ?? ['salaries' => 0, 'rent' => 0, 'other' => 0];
            $full = $direct + array_sum($sh);
            $qty = $r['qty'];

            return [
                'name' => $r['name'], 'qty' => round($qty, 3), 'net' => round($r['net'], 2), 'price' => $qty > 0 ? round($r['net'] / $qty, 2) : null,
                'materials' => round($r['materials'], 2), 'packaging' => round($r['packaging'], 2), 'extras' => round($r['extras'], 2),
                'unit_cost' => $qty > 0 ? round($direct / $qty, 2) : null, 'food_cost' => self::margin($direct, $r['net']), 'gross' => round($r['net'] - $direct, 2),
                'salaries' => round($sh['salaries'], 2), 'rent' => round($sh['rent'], 2), 'other' => round($sh['other'], 2), 'overhead' => round($sh['rent'] + $sh['other'], 2),
                'full_cost' => round($full, 2), 'full_unit' => $qty > 0 ? round($full / $qty, 2) : null, 'profit' => round($r['net'] - $full, 2), 'margin' => self::margin($r['net'] - $full, $r['net']),
            ];
        })->sortByDesc('profit')->values();
    }

    /** نسبة التغليف من تكلفة وصفة الصنف الحالية (الأكواب والأغطية)، وغير المحضَّر بلا تغليف */
    private function packagingShare(Product $p): float
    {
        if (! ($p->isMade() || $p->isBundle()) || $p->components->isEmpty()) {
            return 0.0;
        }
        $all = 0.0;
        $pack = 0.0;
        foreach ($p->components as $c) {
            $v = (float) $c->cost * (float) $c->pivot->quantity;
            $all += $v;
            $pack += $c->materialKind() === 'packaging' ? $v : 0;
        }

        return $all > 0 ? $pack / $all : 0.0;
    }

    /**
     * مصروفات كل فرع في الفترة (غير الموزّع على مستوى المنشأة يُوزَّع على الفروع بنسبة مبيعاتها)،
     * ثم على أصناف الفرع بنسبة الأساس. @return array<int, array{salaries: float, rent: float, other: float}>
     */
    private function allocate(ReportContext $ctx, array $basis, Collection $invoiceFree): array
    {
        $names = Branch::whereIn('id', $ctx->user->branchIds())->pluck('name', 'id')->all();
        [$from, $to] = $ctx->range->dates();
        $profit = app(BranchCosts::class)->profit($ctx->estId, $from, $to, $names, true)['branches'];
        $out = [];
        foreach ($basis as $branchId => $products) {
            $b = $profit[(string) $branchId] ?? null;
            $total = array_sum($products);
            if (! $b || $total <= 0) {
                continue;
            }
            foreach (self::POOLS as $pool => $keys) {
                $amount = array_sum(array_map(fn ($k) => max(0, (float) ($b[$k] ?? 0)), $keys)) + ($pool === 'other' ? (float) ($invoiceFree[$branchId] ?? 0) : 0);
                foreach ($products as $pid => $v) {
                    $out[$pid][$pool] = ($out[$pid][$pool] ?? 0) + $amount * $v / $total;
                }
            }
        }

        return array_map(fn ($sh) => $sh + ['salaries' => 0, 'rent' => 0, 'other' => 0], $out);
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        if ($rows->isEmpty()) {
            return null;
        }
        $t = [];
        foreach (['net', 'materials', 'packaging', 'extras', 'gross', 'salaries', 'rent', 'other', 'overhead', 'full_cost', 'profit'] as $k) {
            $t[$k] = round($rows->sum($k), 2);
        }
        $direct = $t['materials'] + $t['packaging'] + $t['extras'];
        $t['food_cost'] = self::margin($direct, $t['net']);
        $t['margin'] = self::margin($t['profit'], $t['net']);

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        if (! $t) {
            return [];
        }
        $loss = $rows->filter(fn ($r) => $r['profit'] < 0)->count();

        return [
            [__('صافي المبيعات'), $t['net'], 'money', null],
            [__('نسبة التكلفة المباشرة'), $t['food_cost'], 'percent', null],
            [__('الرواتب والإيجار والمصروفات'), round($t['salaries'] + $t['rent'] + $t['other'], 2), 'money', null],
            [__('صافي الربح'), $t['profit'], 'money', $t['profit'] >= 0 ? 'good' : 'bad'],
            [__('أصناف خاسرة'), $loss, 'int', $loss ? 'bad' : null],
        ];
    }
}
