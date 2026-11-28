<?php

namespace App\Reports\Stock;

use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** الإتلاف والإنتاج والتعبئة لكل صنف */
class WasteProduction extends Report
{
    public static function key(): string { return 'stock-orders'; }

    public static function title(): string { return __('الإتلاف والإنتاج والتعبئة'); }

    public static function group(): string { return 'stock'; }

    public static function description(): string { return __('كميات وقيمة الإتلاف (خسارة)، والإنتاج واستهلاك المكونات، والتعبئة اليدوية لكل صنف.'); }

    public function filters(): array { return ['range', 'branch', 'location', 'product']; }

    public function columns(ReportContext $ctx): array
    {
        return ['product' => [__('الصنف'), 'text'], 'fill_qty' => [__('تعبئة'), 'qty'], 'produced_qty' => [__('إنتاج'), 'qty'], 'used_qty' => [__('استهلاك مكونات'), 'qty'],
            'waste_qty' => [__('إتلاف'), 'qty'], 'waste_value' => [__('قيمة الإتلاف'), 'money'], 'produced_value' => [__('تكلفة الإنتاج'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $c = fn ($reason, $f) => "SUM(CASE WHEN stock_movements.reason = '$reason' THEN $f ELSE 0 END)";

        return DB::table('stock_movements')->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->join('locations', 'locations.id', '=', 'stock_movements.location_id')
            ->where('products.establishment_id', $ctx->estId)->whereIn('locations.branch_id', $ctx->branchIds)
            ->whereIn('stock_movements.reason', ['manual_fill', 'production', 'production_use', 'waste'])
            ->whereBetween('stock_movements.created_at', $ctx->range->between())
            ->when($ctx->int('location'), fn ($q, $v) => $q->where('stock_movements.location_id', $v))
            ->when($ctx->int('product'), fn ($q, $v) => $q->where('stock_movements.product_id', $v))
            ->groupBy('products.id')
            ->selectRaw('MAX(products.name) product, '.$c('manual_fill', 'stock_movements.quantity').' fill_qty, '.$c('production', 'stock_movements.quantity').' produced_qty, '
                .$c('production_use', '-stock_movements.quantity').' used_qty, '.$c('waste', '-stock_movements.quantity').' waste_qty, '
                .$c('waste', '-stock_movements.quantity * stock_movements.unit_cost').' waste_value, '.$c('production', 'stock_movements.quantity * stock_movements.unit_cost').' produced_value')
            ->get()->map(fn ($r) => array_map(fn ($v) => is_numeric($v) ? round((float) $v, 3) : $v, (array) $r))
            ->sortByDesc('waste_value')->values();
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        return $t ? [[__('قيمة الإتلاف'), $t['waste_value'], 'money', 'bad'], [__('تكلفة الإنتاج'), $t['produced_value'], 'money', null], [__('كميات منتجة'), $t['produced_qty'], 'qty', 'good']] : [];
    }
}
