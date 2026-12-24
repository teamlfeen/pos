<?php

namespace App\Reports\Sales;

use App\Platform\PosControls;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SalesByHour extends SalesBreakdown
{
    public static function key(): string { return 'sales-by-hour'; }

    public static function title(): string { return __('المبيعات حسب الساعة'); }

    public static function description(): string { return PosControls::words(__('أوقات الذروة خلال اليوم لترتيب الورديات والموظفين.'), __('أوقات الذروة خلال اليوم لتنظيم مواعيد الموظفين.')); }

    protected function dimensionLabel(): string { return __('الساعة'); }

    public function filters(): array { return ['range', 'branch', 'department', 'cashier']; }

    protected function dimension(Builder $q): array
    {
        $h = DB::connection()->getDriverName() === 'sqlite' ? "CAST(strftime('%H', invoices.issued_at) AS INTEGER)" : 'HOUR(invoices.issued_at)';

        return [$h, $h];
    }

    protected function label($name, $key): string
    {
        return sprintf('%02d:00 – %02d:59', $key, $key);
    }

    protected function sortKey(): string
    {
        return 'name';
    }

    public function rows(\App\Reports\ReportContext $ctx): \Illuminate\Support\Collection
    {
        return parent::rows($ctx)->sortBy('name')->values();
    }
}
