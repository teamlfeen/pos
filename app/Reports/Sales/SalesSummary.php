<?php

namespace App\Reports\Sales;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Services\SalesAnalytics;
use Illuminate\Support\Collection;

class SalesSummary extends Report
{
    public static function key(): string { return 'sales-summary'; }

    public static function title(): string { return __('ملخص المبيعات حسب الفترة'); }

    public static function group(): string { return 'sales'; }

    public static function description(): string { return __('المبيعات والمرتجعات والضريبة ومجمل الربح يوميًا أو أسبوعيًا أو شهريًا.'); }

    public function filters(): array { return ['range', 'branch', 'department', 'cashier', 'register', 'invoice_type', 'group_by']; }

    public function columns(ReportContext $ctx): array
    {
        return [
            'label' => [__('الفترة'), 'text'], 'count' => [__('الفواتير'), 'int'], 'sales' => [__('المبيعات'), 'money'],
            'returns' => [__('المرتجعات'), 'money'], 'net' => [__('الصافي'), 'money'], 'vat' => [__('الضريبة'), 'money'],
            'net_ex' => [__('الصافي قبل الضريبة'), 'money'], 'cogs' => [__('التكلفة'), 'money'], 'profit' => [__('مجمل الربح'), 'money'], 'margin' => [__('الهامش'), 'percent'],
        ];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $group = $ctx->str('group_by', array_keys(SalesAnalytics::GROUPS), 'day');

        return app(SalesAnalytics::class)->series($ctx->estId, $ctx->branchIds, $ctx->range->from, $ctx->range->to, $group, fn ($q) => $ctx->invoices($q), $ctx->range->hour)
            ->map(fn ($r) => [
                'label' => $r['from'] === $r['to'] ? $r['from'] : $r['from'].' → '.$r['to'],
                'count' => $r['count'], 'sales' => $r['sales'], 'returns' => $r['returns'], 'net' => $r['net'], 'vat' => $r['vat'],
                'net_ex' => $r['net'] - $r['vat'], 'cogs' => $r['cogs'], 'profit' => $r['profit'],
                'margin' => self::margin($r['profit'], $r['net'] - $r['vat']),
            ]);
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        if ($t) {
            $t['margin'] = self::margin($t['profit'], $t['net_ex']);
        }

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        return $t ? [
            [__('صافي المبيعات'), $t['net'], 'money', null],
            [__('عدد الفواتير'), $t['count'], 'int', null],
            [__('متوسط الفاتورة'), $t['count'] ? $t['sales'] / $t['count'] : 0, 'money', null],
            [__('مجمل الربح'), $t['profit'], 'money', 'good'],
            [__('المرتجعات'), $t['returns'], 'money', 'bad'],
        ] : [];
    }
}
