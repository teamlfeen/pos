<?php

namespace App\Reports\Sales;

use Illuminate\Database\Query\Builder;

class SalesByCashier extends SalesBreakdown
{
    public static function key(): string { return 'sales-by-cashier'; }

    public static function title(): string { return 'المبيعات حسب الكاشير'; }

    public static function description(): string { return 'أداء كل موظف: عدد الفواتير والمرتجعات ومتوسط الفاتورة.'; }

    protected function dimensionLabel(): string { return 'الكاشير'; }

    public function filters(): array { return ['range', 'branch', 'department', 'register']; }

    protected function dimension(Builder $q): array
    {
        $q->join('users', 'users.id', '=', 'invoices.user_id');

        return ['invoices.user_id', 'users.name'];
    }
}
