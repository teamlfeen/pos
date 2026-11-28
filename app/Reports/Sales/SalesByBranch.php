<?php

namespace App\Reports\Sales;

use Illuminate\Database\Query\Builder;

class SalesByBranch extends SalesBreakdown
{
    public static function key(): string { return 'sales-by-branch'; }

    public static function title(): string { return __('المبيعات حسب الفرع'); }

    public static function description(): string { return __('مقارنة أداء الفروع: الفواتير والصافي والربح ونصيب كل فرع.'); }

    protected function dimensionLabel(): string { return __('الفرع'); }

    public function filters(): array { return ['range', 'branch', 'department', 'cashier']; }

    protected function dimension(Builder $q): array
    {
        $q->join('branches', 'branches.id', '=', 'invoices.branch_id');

        return ['invoices.branch_id', 'branches.name'];
    }
}
