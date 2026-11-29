<?php

namespace App\Reports\Sales;

use App\Models\RestaurantOrder;
use Illuminate\Database\Query\Builder;

class SalesByService extends RestaurantBreakdown
{
    public static function key(): string { return 'sales-by-service'; }

    public static function title(): string { return __('المبيعات حسب نوع الطلب'); }

    public static function description(): string { return __('مبيعات المطعم: محلي وسفري وتوصيل، مع عدد الأشخاص ومتوسط الشخص.'); }

    protected function dimensionLabel(): string { return __('نوع الطلب'); }

    protected function dimension(Builder $q): array
    {
        $this->joinOrder($q);

        return ["COALESCE(ro.service, '-')", "COALESCE(ro.service, '-')"];
    }

    protected function label($name, $key): string
    {
        return isset(RestaurantOrder::SERVICES[$key]) ? __(RestaurantOrder::SERVICES[$key]) : __('بيع مباشر بلا طلب');
    }
}
