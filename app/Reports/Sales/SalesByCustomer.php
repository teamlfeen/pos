<?php

namespace App\Reports\Sales;

use Illuminate\Database\Query\Builder;

class SalesByCustomer extends SalesBreakdown
{
    public static function key(): string { return 'sales-by-customer'; }

    public static function title(): string { return 'المبيعات حسب العميل'; }

    public static function description(): string { return 'أكثر العملاء والشركات شراءً، والعميل النقدي في سطر واحد.'; }

    protected function dimensionLabel(): string { return 'العميل'; }

    public function filters(): array { return ['range', 'branch', 'department', 'invoice_type']; }

    protected function dimension(Builder $q): array
    {
        $q->leftJoin('parties', 'parties.id', '=', 'invoices.party_id');

        return ['COALESCE(invoices.party_id, 0)', "COALESCE(parties.name, 'عميل نقدي (بدون اسم)')"];
    }
}
