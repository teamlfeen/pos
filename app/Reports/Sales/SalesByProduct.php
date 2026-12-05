<?php

namespace App\Reports\Sales;

use App\Models\Category;
use App\Models\Product;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** الأصناف (أو التصنيفات) المباعة: الكمية الصافية بعد المرتجع، المبيعات قبل الضريبة، التكلفة والربح */
class SalesByProduct extends Report
{
    public static function key(): string
    {
        return 'sales-by-product';
    }

    public static function title(): string
    {
        return __('المبيعات حسب الصنف');
    }

    public static function group(): string
    {
        return 'sales';
    }

    public static function description(): string
    {
        return __('الكمية المباعة وصافي المبيعات والتكلفة والربح وهامش كل صنف.');
    }

    protected bool $byCategory = false;

    /** المتغيرات (لون/مقاس…) تتجمع تحت الصنف الأب */
    protected bool $byGroup = false;

    protected bool $byBrand = false;

    /** المنتجات الرقمية فقط (TAS-2775) */
    protected bool $digitalOnly = false;

    public function filters(): array
    {
        return ['range', 'branch', 'department', 'cashier', 'category', 'product'];
    }

    public function columns(ReportContext $ctx): array
    {
        return ($this->byBrand ? ['name' => [__('الماركة'), 'text'], 'products' => [__('الأصناف المباعة'), 'int']] : ($this->byCategory ? ['name' => [__('التصنيف'), 'text']] : ['name' => [__('الصنف'), 'text'], 'sku' => [__('الرمز'), 'text'], 'category' => [__('التصنيف'), 'text']]))
            + ($this->byGroup ? ['variants' => [__('المتغيرات المباعة'), 'int'], 'top_variant' => [__('الأكثر مبيعًا'), 'text']] : [])
            + ['qty' => [__('الكمية'), 'qty'], 'net_ex' => [__('المبيعات قبل الضريبة'), 'money'], 'vat' => [__('الضريبة'), 'money'], 'total' => [__('شامل الضريبة'), 'money'],
                'cost' => [__('التكلفة'), 'money'], 'profit' => [__('الربح'), 'money'], 'margin' => [__('الهامش'), 'percent'], 'share' => [__('من المبيعات'), 'percent']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $s = ReportContext::sign();
        $key = $this->byBrand ? 'products.brand_id' : ($this->byCategory ? 'categories.id' : ($this->byGroup ? DB::raw('COALESCE(products.parent_id, invoice_items.product_id)') : 'invoice_items.product_id'));
        $rows = $ctx->invoices(DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id'))
            ->leftJoin('products', 'products.id', '=', 'invoice_items.product_id')
            ->leftJoin('products as parents', 'parents.id', '=', 'products.parent_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->when($ctx->int('category'), fn ($q, $v) => $q->whereIn('products.category_id', Category::subtree($v)))
            ->when($ctx->int('product'), fn ($q, $v) => $q->where('invoice_items.product_id', $v))
            ->when($this->digitalOnly, fn ($q) => $q->where('products.type', 'digital'))
            ->groupBy($key)
            ->selectRaw(match (true) {
                $this->byBrand => 'COALESCE(MAX(brands.name), '.DB::escape(__('بدون ماركة')).') name, COUNT(DISTINCT invoice_items.product_id) products',
                $this->byCategory => 'COALESCE(MAX(categories.name), '.DB::escape(__('بدون تصنيف')).') name',
                $this->byGroup => 'COALESCE(products.parent_id, invoice_items.product_id) group_id, MAX(products.parent_id) parent_id, COALESCE(MAX(parents.name), MAX(invoice_items.name)) name,'
                    .' COALESCE(MAX(parents.sku), MAX(products.sku)) sku, MAX(categories.name) category, COUNT(DISTINCT invoice_items.product_id) variants',
                default => 'MAX(invoice_items.name) name, MAX(products.sku) sku, MAX(categories.name) category',
            }
                ." , SUM($s * invoice_items.quantity * invoice_items.unit_factor) qty, SUM($s * (invoice_items.line_total - invoice_items.vat)) net_ex, SUM($s * invoice_items.vat) vat,"
                ." SUM($s * invoice_items.line_total) total, SUM($s * invoice_items.quantity * invoice_items.unit_cost) cost")
            ->orderByDesc('net_ex')->get();
        $all = max(0.01, (float) $rows->sum('net_ex'));
        $top = $this->byGroup ? $this->topVariants($ctx, $rows->pluck('parent_id')->filter()->all()) : [];

        return $rows->map(function ($r) use ($all, $top) {
            $r = (array) $r;
            if ($this->byGroup) {
                $r['variants'] = $r['parent_id'] ? (int) $r['variants'] : 0;
                $r['top_variant'] = $top[$r['parent_id']] ?? '—';
                unset($r['group_id'], $r['parent_id']);
            }
            foreach (['qty', 'net_ex', 'vat', 'total', 'cost'] as $k) {
                $r[$k] = round((float) $r[$k], $k === 'qty' ? 3 : 2);
            }
            $r['profit'] = round($r['net_ex'] - $r['cost'], 2);
            $r['margin'] = self::margin($r['profit'], $r['net_ex']);
            $r['share'] = round($r['net_ex'] / $all * 100, 1);

            return $r;
        });
    }

    /** لكل صنف أب: المتغير الأعلى مبيعًا (بالقيمة) */
    private function topVariants(ReportContext $ctx, array $parentIds): array
    {
        if (! $parentIds) {
            return [];
        }
        $s = ReportContext::sign();
        $sales = $ctx->invoices(DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id'))
            ->join('products', 'products.id', '=', 'invoice_items.product_id')->whereIn('products.parent_id', $parentIds)
            ->groupBy('invoice_items.product_id')
            ->selectRaw("MAX(products.parent_id) parent_id, invoice_items.product_id, SUM($s * (invoice_items.line_total - invoice_items.vat)) net")
            ->get()->sortByDesc('net')->unique('parent_id');
        $labels = Product::whereIn('id', $sales->pluck('product_id'))->get()->mapWithKeys(fn ($p) => [$p->id => $p->variantLabel()]);

        return $sales->mapWithKeys(fn ($r) => [$r->parent_id => $labels[$r->product_id] ?? '—'])->all();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        if ($t) {
            $t['margin'] = self::margin($t['profit'], $t['net_ex']);
            $t['share'] = 100;
        }

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        if (! $t) {
            return [];
        }

        return [
            [$this->byCategory ? __('تصنيفات مباعة') : __('أصناف مباعة'), $rows->count(), 'int', null],
            [__('الكمية'), $t['qty'], 'qty', null],
            [__('المبيعات قبل الضريبة'), $t['net_ex'], 'money', null],
            [__('الربح'), $t['profit'], 'money', 'good'],
            [__('الأعلى مبيعًا'), $rows->first()['name'] ?? '—', 'text', null],
        ];
    }
}
