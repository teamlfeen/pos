<?php

namespace App\Reports\Sales;

use App\Reports\ReportContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SalesByTable extends RestaurantBreakdown
{
    public static function key(): string { return 'sales-by-table'; }

    public static function title(): string { return __('المبيعات حسب الطاولة'); }

    public static function description(): string { return __('مبيعات كل طاولة في الصالة: عدد الطلبات والأشخاص ومتوسط الشخص.'); }

    protected function dimensionLabel(): string { return __('الطاولة'); }

    protected function dimension(Builder $q): array
    {
        $this->joinOrder($q);
        $q->leftJoin('dining_tables as dt', 'dt.id', '=', 'ro.dining_table_id')->leftJoin('branches as tb', 'tb.id', '=', 'dt.branch_id');

        return ['COALESCE(dt.id, 0)', 'COALESCE('.ReportContext::concat('tb.code', "' · '", 'dt.name').', '.DB::escape(__('سفري وتوصيل وبيع مباشر')).')'];
    }
}
