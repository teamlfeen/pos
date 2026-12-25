<?php

namespace App\Reports\Sales;

use App\Models\CashMovement;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Services\StorePayments;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** المقبوضات حسب طريقة الدفع والجهاز/الحساب (المرتجع بالسالب) */
class SalesByPayment extends Report
{
    public static function key(): string { return 'sales-by-payment'; }

    public static function title(): string { return __('المبيعات حسب طريقة الدفع'); }

    public static function group(): string { return 'sales'; }

    public static function description(): string { return __('نقد، شبكة لكل جهاز، تحويل لكل حساب، وآجل — للمطابقة مع البنك.'); }

    public function filters(): array { return ['range', 'branch', 'department', 'cashier', 'register']; }

    public function columns(ReportContext $ctx): array
    {
        return ['method' => [__('الطريقة'), 'text'], 'detail' => [__('الجهاز / الحساب'), 'text'], 'count' => [__('العمليات'), 'int'],
            'in' => [__('مقبوض'), 'money'], 'out' => [__('مردود'), 'money'], 'net' => [__('الصافي'), 'money'], 'share' => [__('النسبة'), 'percent']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $methods = array_map('__', CashMovement::REPORT_METHODS + ['credit' => 'آجل']);
        // نوع البطاقة في الدفع الإلكتروني (TAS-3933): سطر لكل علامة وشبكة من تفاصيل الدفعة على سطر الفاتورة
        $json = fn (string $k) => DB::connection()->getDriverName() === 'mysql' ? "JSON_UNQUOTE(JSON_EXTRACT(invoice_payments.meta, '$.$k'))" : "json_extract(invoice_payments.meta, '$.$k')";
        $rows = $ctx->invoices(DB::table('invoice_payments')->join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id'))
            ->leftJoin('payment_terminals', 'payment_terminals.id', '=', 'invoice_payments.payment_terminal_id')
            ->leftJoin('financial_accounts', 'financial_accounts.id', '=', 'invoice_payments.financial_account_id')
            ->groupBy('invoice_payments.method', 'invoice_payments.payment_terminal_id', 'invoice_payments.financial_account_id', DB::raw($json('provider')), DB::raw($json('brand')), DB::raw($json('network')))
            ->selectRaw("invoice_payments.method m, {$json('provider')} pv, {$json('brand')} br, {$json('network')} nw, MAX(payment_terminals.name) t, MAX(payment_terminals.terminal_id) tid, MAX(financial_accounts.name) a, MAX(financial_accounts.system_key) k, COUNT(*) c,
                SUM(CASE WHEN invoices.kind = 'sale' THEN invoice_payments.amount ELSE 0 END) i, SUM(CASE WHEN invoices.kind = 'sale' THEN 0 ELSE invoice_payments.amount END) o")
            ->get();
        $all = max(0.01, (float) $rows->sum(fn ($r) => $r->i - $r->o));

        $online = fn ($r) => $r->m === 'transfer' && CashMovement::isOnlineAccount($r->k);

        return $rows->map(fn ($r) => [
            'method' => $methods[$online($r) ? 'online' : $r->m] ?? $r->m, // الدفع الإلكتروني منفصل عن التحويل (BUG-5123)
            'detail' => $r->t ? $r->t.' · TID '.$r->tid : ($online($r) && $r->pv ? StorePayments::labelFor($r->pv, $r->br, $r->nw).' · ' : '').($r->a ?? '—'),
            'count' => (int) $r->c, 'in' => (float) $r->i, 'out' => (float) $r->o, 'net' => (float) $r->i - (float) $r->o,
            'share' => round(((float) $r->i - (float) $r->o) / $all * 100, 1),
        ])->sortByDesc('net')->values();
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        $by = $rows->groupBy('method')->map->sum('net');

        return collect(array_map('__', CashMovement::REPORT_METHODS + ['credit' => 'آجل']))->reject(fn ($l, $m) => $m === 'online' && ! isset($by[$l]))->map(fn ($l) => [$l, (float) ($by[$l] ?? 0), 'money', null])->values()->all();
    }
}
