<?php

namespace App\Reports\Sales;

class SalesByBrand extends SalesByProduct
{
    protected bool $byBrand = true;

    public static function key(): string { return 'sales-by-brand'; }

    public static function title(): string { return __('المبيعات حسب الماركة'); }

    public static function description(): string { return __('أداء كل علامة تجارية: الكمية والمبيعات والربح والهامش ونسبتها من الإجمالي.'); }

    public function filters(): array { return ['range', 'branch', 'department', 'cashier', 'category']; }
}
