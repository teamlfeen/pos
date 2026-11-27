<?php

namespace App\Reports\Tax;

use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** إقرار ضريبة القيمة المضافة بنفس بنود نموذج هيئة الزكاة والضريبة والجمارك */
class VatReturn extends Report
{
    public static function key(): string { return 'vat-return'; }

    public static function title(): string { return 'إقرار ضريبة القيمة المضافة'; }

    public static function group(): string { return 'tax'; }

    public static function description(): string { return 'المبيعات والمشتريات الخاضعة للنسبة الأساسية والصفرية، والتعديلات (المرتجعات)، وصافي الضريبة المستحقة.'; }

    public function filters(): array { return ['range', 'branch']; }

    public function columns(ReportContext $ctx): array
    {
        return ['no' => ['البند', 'text'], 'name' => ['الوصف', 'text'], 'amount' => ['المبلغ (ر.س)', 'money'], 'adjustment' => ['التعديلات (ر.س)', 'money'], 'vat' => ['مبلغ ضريبة القيمة المضافة (ر.س)', 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $sales = $ctx->invoices(DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id'))
            ->groupBy('invoices.kind', DB::raw('invoice_items.vat_rate > 0'))
            ->selectRaw('invoices.kind k, (invoice_items.vat_rate > 0) std, SUM(invoice_items.line_total - invoice_items.vat) a, SUM(invoice_items.vat) v')->get();
        $purchases = DB::table('purchase_items')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchases.establishment_id', $ctx->estId)->whereIn('purchases.branch_id', $ctx->branchIds)
            ->whereBetween('purchases.purchase_date', $ctx->range->dates())
            ->groupBy('purchases.kind', DB::raw('purchase_items.vat_rate > 0'))
            ->selectRaw('purchases.kind k, (purchase_items.vat_rate > 0) std, SUM(purchase_items.line_total - purchase_items.vat) a, SUM(purchase_items.vat) v')->get();

        $pick = fn (Collection $c, string $kind, bool $std, string $f) => (float) $c->where('k', $kind)->filter(fn ($r) => (bool) $r->std === $std)->sum($f);
        $line = fn ($no, $name, $c, $sale, $ret, $std) => [
            'no' => $no, 'name' => $name,
            'amount' => round($pick($c, $sale, $std, 'a'), 2), 'adjustment' => -round($pick($c, $ret, $std, 'a'), 2),
            'vat' => round($pick($c, $sale, $std, 'v') - $pick($c, $ret, $std, 'v'), 2),
        ];
        $s1 = $line('1', 'المبيعات الخاضعة للنسبة الأساسية (15%)', $sales, 'sale', 'credit_note', true);
        $s4 = $line('4', 'المبيعات الخاضعة للنسبة الصفرية / المعفاة', $sales, 'sale', 'credit_note', false);
        $p7 = $line('7', 'المشتريات الخاضعة للنسبة الأساسية (15%)', $purchases, 'purchase', 'purchase_return', true);
        $p10 = $line('10', 'المشتريات الخاضعة للنسبة الصفرية / المعفاة', $purchases, 'purchase', 'purchase_return', false);
        $sum = fn ($no, $name, ...$ls) => ['no' => $no, 'name' => $name, 'amount' => array_sum(array_column($ls, 'amount')), 'adjustment' => array_sum(array_column($ls, 'adjustment')), 'vat' => array_sum(array_column($ls, 'vat')), '_bold' => true];
        $s6 = $sum('6', 'إجمالي المبيعات', $s1, $s4);
        $p11 = $sum('11', 'إجمالي المشتريات', $p7, $p10);

        return collect([$s1, $s4, $s6, $p7, $p10, $p11,
            ['no' => '12', 'name' => 'إجمالي ضريبة القيمة المضافة المستحقة عن الفترة الحالية', 'amount' => null, 'adjustment' => null, 'vat' => $s6['vat'], '_bold' => true],
            ['no' => '15', 'name' => 'صافي الضريبة المستحقة (أو المستردة)', 'amount' => null, 'adjustment' => null, 'vat' => round($s6['vat'] - $p11['vat'], 2), '_bold' => true],
        ]);
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        return null;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        $r = $rows->keyBy('no');

        return [
            ['ضريبة المخرجات (المبيعات)', $r['6']['vat'], 'money', null],
            ['ضريبة المدخلات (المشتريات)', $r['11']['vat'], 'money', null],
            [$r['15']['vat'] >= 0 ? 'صافي المستحق للهيئة' : 'صافي المسترد من الهيئة', abs($r['15']['vat']), 'money', $r['15']['vat'] >= 0 ? 'warn' : 'good'],
        ];
    }
}
