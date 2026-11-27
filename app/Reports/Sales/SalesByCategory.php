<?php

namespace App\Reports\Sales;

class SalesByCategory extends SalesByProduct
{
    protected bool $byCategory = true;

    public static function key(): string { return 'sales-by-category'; }

    public static function title(): string { return 'المبيعات حسب التصنيف'; }

    public static function description(): string { return 'أداء كل تصنيف: الكمية والمبيعات والربح ونسبته من الإجمالي.'; }

    public function filters(): array { return ['range', 'branch', 'department', 'cashier']; }
}
