<?php

namespace App\Reports\Stock;

use App\Models\Category;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Reorder extends Report
{
    public static function key(): string
    {
        return 'reorder';
    }

    public static function title(): string
    {
        return __('أصناف وصلت حد الطلب');
    }

    public static function group(): string
    {
        return 'stock';
    }

    public static function description(): string
    {
        return __('قائمة الشراء: الأصناف تحت حد إعادة الطلب في كل موقع والكمية المقترحة.');
    }

    public function filters(): array
    {
        return ['branch', 'location', 'category'];
    }

    public function columns(ReportContext $ctx): array
    {
        return ['product' => [__('الصنف'), 'text'], 'sku' => [__('الرمز'), 'text'], 'location' => [__('الموقع'), 'text'], 'qty' => [__('المتوفر'), 'qty'],
            'reorder' => [__('حد الطلب'), 'qty'], 'suggested' => [__('المقترح طلبه'), 'qty'], 'cost' => [__('تكلفة المقترح'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        return DB::table('stock_levels')->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->join('locations', 'locations.id', '=', 'stock_levels.location_id')->join('branches', 'branches.id', '=', 'locations.branch_id')
            ->where('products.establishment_id', $ctx->estId)->whereNull('products.deleted_at')->where('products.type', 'stock')->where('products.is_active', true)
            ->whereIn('locations.branch_id', $ctx->branchIds)->whereColumn('stock_levels.quantity', '<=', 'stock_levels.reorder_level')
            ->when($ctx->int('location'), fn ($q, $v) => $q->where('stock_levels.location_id', $v))
            ->when($ctx->int('category'), fn ($q, $v) => $q->whereIn('products.category_id', Category::subtree($v)))
            ->orderBy('stock_levels.quantity')
            ->get(['products.name as product', 'products.sku', 'branches.code', 'locations.name as loc', 'stock_levels.quantity', 'stock_levels.reorder_level', 'products.cost'])
            ->map(function ($r) {
                // المقترح: يرجّع الرصيد لضعف حد الطلب
                $suggest = max(0, 2 * (float) $r->reorder_level - (float) $r->quantity);

                return ['product' => $r->product, 'sku' => $r->sku, 'location' => $r->code.' · '.$r->loc, 'qty' => (float) $r->quantity,
                    'reorder' => (float) $r->reorder_level, 'suggested' => $suggest, 'cost' => round($suggest * (float) $r->cost, 2)];
            });
    }
}
