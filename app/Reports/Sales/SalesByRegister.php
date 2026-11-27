<?php

namespace App\Reports\Sales;

use App\Reports\ReportContext;
use Illuminate\Database\Query\Builder;

class SalesByRegister extends SalesBreakdown
{
    public static function key(): string { return 'sales-by-register'; }

    public static function title(): string { return 'المبيعات حسب الصندوق'; }

    public static function description(): string { return 'مبيعات كل صندوق (نقطة بيع).'; }

    protected function dimensionLabel(): string { return 'الصندوق'; }

    public function filters(): array { return ['range', 'branch', 'department', 'cashier']; }

    protected function dimension(Builder $q): array
    {
        $q->leftJoin('cash_registers', 'cash_registers.id', '=', 'invoices.cash_register_id')->leftJoin('branches', 'branches.id', '=', 'invoices.branch_id');

        return ['COALESCE(invoices.cash_register_id, 0)', 'COALESCE('.ReportContext::concat('branches.code', "' · '", 'cash_registers.name').", 'بدون صندوق')"];
    }
}
