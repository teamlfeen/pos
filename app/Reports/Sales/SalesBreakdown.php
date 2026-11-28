<?php

namespace App\Reports\Sales;

use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** تفصيل المبيعات على بُعد واحد على مستوى الفاتورة (فرع/قسم/كاشير/عميل/صندوق/ساعة/يوم) */
abstract class SalesBreakdown extends Report
{
    public static function group(): string { return 'sales'; }

    /** عنوان عمود البُعد */
    abstract protected function dimensionLabel(): string;

    /** يضيف joins ويرجّع [تعبير المفتاح, تعبير الاسم] */
    abstract protected function dimension(Builder $q): array;

    public function columns(ReportContext $ctx): array
    {
        return [
            'name' => [$this->dimensionLabel(), 'text'], 'count' => [__('الفواتير'), 'int'], 'sales' => [__('المبيعات'), 'money'],
            'returns' => [__('المرتجعات'), 'money'], 'net' => [__('الصافي'), 'money'], 'avg' => [__('متوسط الفاتورة'), 'money'],
            'profit' => [__('مجمل الربح'), 'money'], 'margin' => [__('الهامش'), 'percent'], 'share' => [__('من الصافي'), 'percent'],
        ];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $s = ReportContext::sign();
        $q = $ctx->invoices(DB::table('invoices'));
        [$key, $name] = $this->dimension($q);
        $rows = $q->groupBy(DB::raw($key))
            ->selectRaw("$key k, MAX($name) name, SUM(CASE WHEN invoices.kind = 'sale' THEN 1 ELSE 0 END) count,
                SUM(CASE WHEN invoices.kind = 'sale' THEN invoices.total ELSE 0 END) sales,
                SUM(CASE WHEN invoices.kind = 'sale' THEN 0 ELSE invoices.total END) returns,
                SUM($s * invoices.vat) vat")
            ->get();

        $cq = $ctx->invoices(DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id'));
        [$ckey] = $this->dimension($cq);
        $cogs = $cq->groupBy(DB::raw($ckey))->selectRaw("$ckey k, SUM($s * invoice_items.quantity * invoice_items.unit_cost) c")->pluck('c', 'k');

        $all = max(0.01, (float) $rows->sum(fn ($r) => $r->sales - $r->returns));

        return $rows->map(function ($r) use ($cogs, $all) {
            $net = (float) $r->sales - (float) $r->returns;
            $profit = round($net - (float) $r->vat - (float) ($cogs[$r->k] ?? 0), 2);

            return [
                'name' => $this->label($r->name, $r->k), 'count' => (int) $r->count, 'sales' => (float) $r->sales, 'returns' => (float) $r->returns,
                'net' => $net, 'avg' => $r->count ? round($r->sales / $r->count, 2) : 0, 'profit' => $profit,
                'margin' => self::margin($profit, $net - (float) $r->vat), 'share' => round($net / $all * 100, 1), '_net_ex' => $net - (float) $r->vat, '_k' => $r->k,
            ];
        })->sortByDesc($this->sortKey())->values();
    }

    protected function label($name, $key): string
    {
        return (string) ($name ?? '—');
    }

    protected function sortKey(): string
    {
        return 'net';
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        if ($t) {
            unset($t['avg']);
            $t['avg'] = $t['count'] ? round($t['sales'] / $t['count'], 2) : 0;
            $t['margin'] = self::margin($t['profit'], $rows->sum('_net_ex'));
            $t['share'] = 100;
        }

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        if (! $t) {
            return [];
        }
        $top = $rows->sortByDesc('net')->first();

        return [
            [__('صافي المبيعات'), $t['net'], 'money', null],
            [__('الفواتير'), $t['count'], 'int', null],
            [__('مجمل الربح'), $t['profit'], 'money', 'good'],
            [__('الأعلى'), ($top['name'] ?? '—'), 'text', null],
        ];
    }
}
