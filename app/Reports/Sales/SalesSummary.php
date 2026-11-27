<?php

namespace App\Reports\Sales;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Services\SalesAnalytics;
use Illuminate\Support\Collection;

class SalesSummary extends Report
{
    public static function key(): string { return 'sales-summary'; }

    public static function title(): string { return 'ملخص المبيعات حسب الفترة'; }

    public static function group(): string { return 'sales'; }

    public static function description(): string { return 'المبيعات والمرتجعات والضريبة ومجمل الربح يوميًا أو أسبوعيًا أو شهريًا.'; }

    public function filters(): array { return ['range', 'branch', 'department', 'cashier', 'register', 'invoice_type', 'group_by']; }

    public function columns(ReportContext $ctx): array
    {
        return [
            'label' => ['الفترة', 'text'], 'count' => ['الفواتير', 'int'], 'sales' => ['المبيعات', 'money'],
            'returns' => ['المرتجعات', 'money'], 'net' => ['الصافي', 'money'], 'vat' => ['الضريبة', 'money'],
            'net_ex' => ['الصافي قبل الضريبة', 'money'], 'cogs' => ['التكلفة', 'money'], 'profit' => ['مجمل الربح', 'money'], 'margin' => ['الهامش', 'percent'],
        ];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $group = $ctx->str('group_by', array_keys(SalesAnalytics::GROUPS), 'day');

        return app(SalesAnalytics::class)->series($ctx->estId, $ctx->branchIds, $ctx->range->from, $ctx->range->to, $group, fn ($q) => $ctx->invoices($q))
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
            ['صافي المبيعات', $t['net'], 'money', null],
            ['عدد الفواتير', $t['count'], 'int', null],
            ['متوسط الفاتورة', $t['count'] ? $t['sales'] / $t['count'] : 0, 'money', null],
            ['مجمل الربح', $t['profit'], 'money', 'good'],
            ['المرتجعات', $t['returns'], 'money', 'bad'],
        ] : [];
    }
}
