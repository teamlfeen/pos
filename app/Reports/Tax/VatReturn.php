<?php

namespace App\Reports\Tax;

use App\Models\User;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** إقرار ضريبة القيمة المضافة بنفس بنود نموذج هيئة الزكاة والضريبة والجمارك */
class VatReturn extends Report
{
    public static function key(): string { return 'vat-return'; }

    public static function title(): string { return __('إقرار ضريبة القيمة المضافة'); }

    public static function group(): string { return 'tax'; }

    public static function description(): string { return __('المبيعات والمشتريات الخاضعة للنسبة الأساسية والصفرية، والتعديلات (المرتجعات)، وصافي الضريبة المستحقة.'); }

    public function filters(): array { return ['range', 'branch']; }

    public function columns(ReportContext $ctx): array
    {
        return ['no' => [__('البند'), 'text'], 'name' => [__('الوصف'), 'text'], 'amount' => [__('المبلغ (ر.س)'), 'money'], 'adjustment' => [__('التعديلات (ر.س)'), 'money'], 'vat' => [__('مبلغ ضريبة القيمة المضافة (ر.س)'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        // الدفعة المقدمة مبيعات بتاريخ القبض (وردّها تعديل)، وتنخصم من الفاتورة النهائية حتى ما تتكرر ضريبتها
        $sales = $ctx->invoices(DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id'), null)
            ->groupBy('invoices.kind', 'invoice_items.tax_category', 'invoice_items.tax_exemption_code')
            ->selectRaw("CASE WHEN invoices.kind = 'prepayment_refund' THEN 'credit_note' WHEN invoices.kind = 'prepayment' THEN 'sale' ELSE invoices.kind END k, invoice_items.tax_category c, invoice_items.tax_exemption_code x, SUM(invoice_items.line_total - invoice_items.vat) a, SUM(invoice_items.vat) v")->get();
        $prepaid = $ctx->invoices(DB::table('customer_deposit_uses')->join('invoices', 'invoices.id', '=', 'customer_deposit_uses.invoice_id'), ['sale'])
            ->where('customer_deposit_uses.kind', 'invoice')->where('customer_deposit_uses.vat', '>', 0)
            ->selectRaw("'sale' k, 'S' c, NULL x, -SUM(customer_deposit_uses.amount - customer_deposit_uses.vat) a, -SUM(customer_deposit_uses.vat) v")->first();
        if ($prepaid && $prepaid->v) {
            $sales->push($prepaid);
        }
        $purchases = DB::table('purchase_items')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchases.establishment_id', $ctx->estId)->whereIn('purchases.branch_id', $ctx->branchIds)
            ->whereBetween('purchases.purchase_date', $ctx->range->dates())
            ->groupBy('purchases.kind', 'purchase_items.tax_category', 'purchase_items.tax_exemption_code')
            ->selectRaw('purchases.kind k, purchase_items.tax_category c, purchase_items.tax_exemption_code x, SUM(purchase_items.line_total - purchase_items.vat) a, SUM(purchase_items.vat) v')->get();
        // الأصول الثابتة المشتراة بضريبة (مشتريات خاضعة للنسبة الأساسية)
        $assets = DB::table('fixed_assets')->where('establishment_id', $ctx->estId)->where('funding', 'account')->where('vat', '>', 0)
            ->where(fn ($q) => $q->whereIn('branch_id', $ctx->branchIds)->when(! $ctx->int('branch'), fn ($w) => $w->orWhereNull('branch_id')))
            ->whereBetween('acquired_on', $ctx->range->dates())->selectRaw("'purchase' k, 'S' c, NULL x, SUM(cost) a, SUM(vat) v")->first();
        if ($assets && $assets->v) {
            $purchases->push($assets);
        }

        // بنود نموذج الإقرار: الصفرية تنقسم (مواطنين صحة/تعليم، صادرات، محلية)، وخارج النطاق ما يدخل الإقرار
        $box = function ($r): ?string {
            $x = (string) $r->x;

            return match ($r->c) {
                'S' => 'std',
                'Z' => in_array($x, ['VATEX-SA-EDU', 'VATEX-SA-HEA'], true) ? 'citizens' : (preg_match('/^VATEX-SA-3[34]/', $x) || $x === 'VATEX-SA-32' ? 'export' : 'zero'),
                'E' => 'exempt',
                default => null,
            };
        };
        $pick = fn (Collection $c, string $kind, string $b, string $f) => (float) $c->where('k', $kind)->filter(fn ($r) => $box($r) === $b)->sum($f);
        $line = fn ($no, $name, $c, $sale, $ret, $b) => [
            'no' => $no, 'name' => $name,
            'amount' => round($pick($c, $sale, $b, 'a'), 2), 'adjustment' => -round($pick($c, $ret, $b, 'a'), 2),
            'vat' => round($pick($c, $sale, $b, 'v') - $pick($c, $ret, $b, 'v'), 2),
        ];
        $s = fn ($no, $name, $b) => $line($no, $name, $sales, 'sale', 'credit_note', $b);
        $p = fn ($no, $name, $b) => $line($no, $name, $purchases, 'purchase', 'purchase_return', $b);
        $sum = fn ($no, $name, ...$ls) => ['no' => $no, 'name' => $name, 'amount' => array_sum(array_column($ls, 'amount')), 'adjustment' => array_sum(array_column($ls, 'adjustment')), 'vat' => array_sum(array_column($ls, 'vat')), '_bold' => true];

        $sales1 = [$s('1', __('المبيعات الخاضعة للنسبة الأساسية'), 'std'), $s('2', __('المبيعات للمواطنين (الخدمات الصحية والتعليمية الخاصة)'), 'citizens'),
            $s('3', __('المبيعات المحلية الخاضعة للنسبة الصفرية'), 'zero'), $s('4', __('الصادرات'), 'export'), $s('5', __('المبيعات المعفاة'), 'exempt')];
        $s6 = $sum('6', __('إجمالي المبيعات'), ...$sales1);
        $purch = [$p('7', __('المشتريات الخاضعة للنسبة الأساسية'), 'std'), $p('10', __('المشتريات الخاضعة للنسبة الصفرية'), 'zero'), $p('11', __('المشتريات المعفاة'), 'exempt')];
        $p12 = $sum('12', __('إجمالي المشتريات'), ...$purch);

        return collect([...$sales1, $s6, ...$purch, $p12,
            ['no' => '13', 'name' => __('إجمالي ضريبة القيمة المضافة المستحقة عن الفترة الحالية'), 'amount' => null, 'adjustment' => null, 'vat' => round($s6['vat'] - $p12['vat'], 2), '_bold' => true],
        ]);
    }

    /** أرقام الإقرار لفترة (للمنشأة كاملة) */
    public static function figures(User $user, string $from, string $to): array
    {
        $tz = config('app.display_timezone');
        $range = new DateRange(CarbonImmutable::parse($from, $tz)->startOfDay(), CarbonImmutable::parse($to, $tz)->endOfDay());
        $rows = (new self)->rows(new ReportContext(Request::create('/'), $user, $range))->keyBy('no');

        return ['output' => round((float) $rows['6']['vat'], 2), 'input' => round((float) $rows['12']['vat'], 2), 'net' => round((float) $rows['13']['vat'], 2),
            'sales' => round((float) $rows['6']['amount'] + (float) $rows['6']['adjustment'], 2), 'purchases' => round((float) $rows['12']['amount'] + (float) $rows['12']['adjustment'], 2)];
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        return null;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        $r = $rows->keyBy('no');

        return [
            [__('ضريبة المخرجات (المبيعات)'), $r['6']['vat'], 'money', null],
            [__('ضريبة المدخلات (المشتريات)'), $r['12']['vat'], 'money', null],
            [$r['13']['vat'] >= 0 ? __('صافي المستحق للهيئة') : __('صافي المسترد من الهيئة'), abs($r['13']['vat']), 'money', $r['13']['vat'] >= 0 ? 'warn' : 'good'],
        ];
    }
}
