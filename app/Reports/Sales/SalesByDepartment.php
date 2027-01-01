<?php

namespace App\Reports\Sales;

use App\Platform\PosControls;
use App\Reports\ReportContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SalesByDepartment extends SalesBreakdown
{
    public static function key(): string { return 'sales-by-department'; }

    public static function title(): string { return __('المبيعات حسب القسم'); }

    public static function description(): string { return PosControls::words(__('مبيعات كل قسم داخل الفروع (حسب قسم الصندوق).'), __('مبيعات كل قسم داخل الفروع.')); }

    protected function dimensionLabel(): string { return __('القسم'); }

    public function filters(): array { return ['range', 'branch', 'cashier']; }

    protected function dimension(Builder $q): array
    {
        $q->leftJoin('departments', 'departments.id', '=', 'invoices.department_id')->leftJoin('branches', 'branches.id', '=', 'invoices.branch_id');

        return ['COALESCE(invoices.department_id, 0)', 'COALESCE('.ReportContext::concat('departments.name', "' — '", 'branches.name').', '.DB::escape(__('بدون قسم')).')'];
    }
}
