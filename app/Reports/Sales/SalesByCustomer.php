<?php

namespace App\Reports\Sales;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SalesByCustomer extends SalesBreakdown
{
    public static function key(): string { return 'sales-by-customer'; }

    public static function title(): string { return __('المبيعات حسب العميل'); }

    public static function description(): string { return __('أكثر العملاء والشركات شراءً، والعميل النقدي في سطر واحد.'); }

    protected function dimensionLabel(): string { return __('العميل'); }

    public function filters(): array { return ['range', 'branch', 'department', 'invoice_type']; }

    protected function dimension(Builder $q): array
    {
        $q->leftJoin('parties', 'parties.id', '=', 'invoices.party_id');

        return ['COALESCE(invoices.party_id, 0)', 'COALESCE(parties.name, '.DB::escape(__('عميل نقدي (بدون اسم)')).')'];
    }
}
