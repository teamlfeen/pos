<?php

namespace App\Reports\Sales;

/** مبيعات المنتجات الرقمية (TAS-2775): الكمية والمبيعات والضريبة وتكلفة الرموز والربح لكل منتج */
class SalesByDigital extends SalesByProduct
{
    protected bool $digitalOnly = true;

    public static function key(): string { return 'sales-digital'; }

    public static function title(): string { return __('مبيعات المنتجات الرقمية'); }

    public static function description(): string { return __('الرموز والقسائم والملفات والتراخيص المباعة: الكمية الصافية بعد المرتجع، والمبيعات، وتكلفة الرموز، والربح.'); }
}
