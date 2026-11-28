<?php

namespace App\Reports\Sales;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SalesByWeekday extends SalesBreakdown
{
    public static function key(): string { return 'sales-by-weekday'; }

    public static function title(): string { return __('المبيعات حسب أيام الأسبوع'); }

    public static function description(): string { return __('أي أيام الأسبوع الأعلى مبيعًا.'); }

    protected function dimensionLabel(): string { return __('اليوم'); }

    public function filters(): array { return ['range', 'branch', 'department']; }

    protected function dimension(Builder $q): array
    {
        $d = DB::connection()->getDriverName() === 'sqlite' ? "CAST(strftime('%w', invoices.issued_at) AS INTEGER)" : '(DAYOFWEEK(invoices.issued_at) - 1)';

        return [$d, $d];
    }

    protected function label($name, $key): string
    {
        return [__('الأحد'), __('الاثنين'), __('الثلاثاء'), __('الأربعاء'), __('الخميس'), __('الجمعة'), __('السبت')][(int) $key] ?? (string) $key;
    }

    public function rows(\App\Reports\ReportContext $ctx): \Illuminate\Support\Collection
    {
        $days = [__('الأحد'), __('الاثنين'), __('الثلاثاء'), __('الأربعاء'), __('الخميس'), __('الجمعة'), __('السبت')];

        return parent::rows($ctx)->sortBy(fn ($r) => array_search($r['name'], $days))->values();
    }
}
