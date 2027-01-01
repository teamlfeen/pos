<?php

namespace App\Reports\Stock;

use App\Models\Category;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** تقييم المخزون الحالي بالتكلفة وبسعر البيع، لكل صنف أو لكل موقع */
class StockValuation extends Report
{
    public static function key(): string
    {
        return 'stock-valuation';
    }

    public static function title(): string
    {
        return __('تقييم المخزون');
    }

    public static function group(): string
    {
        return 'stock';
    }

    public static function description(): string
    {
        return __('الكميات الحالية وقيمتها بالتكلفة وبسعر البيع والربح المتوقع، لكل صنف أو لكل موقع.');
    }

    public function filters(): array
    {
        return ['branch', 'location', 'category', 'stock_view'];
    }

    private function byLocation(ReportContext $ctx): bool
    {
        return $ctx->str('view', ['product', 'location'], 'product') === 'location';
    }

    public function columns(ReportContext $ctx): array
    {
        return ($this->byLocation($ctx)
            ? ['name' => [__('الموقع'), 'text'], 'branch' => [__('الفرع'), 'text'], 'items' => [__('أصناف'), 'int']]
            : ['name' => [__('الصنف'), 'text'], 'sku' => [__('الرمز'), 'text'], 'category' => [__('التصنيف'), 'text'], 'unit_cost' => [__('متوسط التكلفة'), 'money']])
            + ['qty' => [__('الكمية'), 'qty'], 'cost' => [__('القيمة بالتكلفة'), 'money'], 'retail' => [__('القيمة بسعر البيع'), 'money'], 'profit' => [__('الربح المتوقع'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $q = DB::table('stock_levels')->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->join('locations', 'locations.id', '=', 'stock_levels.location_id')->join('branches', 'branches.id', '=', 'locations.branch_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('products.establishment_id', $ctx->estId)->whereNull('products.deleted_at')->where('products.type', 'stock')
            ->whereIn('locations.branch_id', $ctx->branchIds)->where('stock_levels.quantity', '!=', 0)
            ->when($ctx->int('location'), fn ($q, $v) => $q->where('stock_levels.location_id', $v))
            ->when($ctx->int('category'), fn ($q, $v) => $q->whereIn('products.category_id', Category::subtree($v)));
        $agg = 'SUM(stock_levels.quantity) qty, SUM(stock_levels.quantity * products.cost) cost, SUM(stock_levels.quantity * products.price) retail';
        $rows = $this->byLocation($ctx)
            ? $q->groupBy('locations.id')->selectRaw("MAX(locations.name) name, MAX(branches.name) branch, COUNT(*) items, $agg")->get()
            : $q->groupBy('products.id')->selectRaw("MAX(products.name) name, MAX(products.sku) sku, MAX(categories.name) category, MAX(products.cost) unit_cost, $agg")->get();

        return $rows->map(function ($r) {
            $r = (array) $r;
            foreach (['qty', 'cost', 'retail', 'unit_cost'] as $k) {
                if (array_key_exists($k, $r)) {
                    $r[$k] = round((float) $r[$k], $k === 'qty' ? 3 : 2);
                }
            }
            $r['profit'] = round($r['retail'] - $r['cost'], 2);

            return $r;
        })->sortByDesc('cost')->values();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        unset($t['unit_cost']);

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        return $t ? [
            [__('القيمة بالتكلفة'), $t['cost'], 'money', null],
            [__('القيمة بسعر البيع'), $t['retail'], 'money', 'good'],
            [__('الربح المتوقع'), $t['profit'], 'money', null],
            [__('إجمالي الكميات'), $t['qty'], 'qty', null],
        ] : [];
    }
}
