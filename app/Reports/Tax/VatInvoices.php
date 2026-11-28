<?php

namespace App\Reports\Tax;

use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class VatInvoices extends Report
{
    public static function key(): string { return 'vat-invoices'; }

    public static function title(): string { return __('سجل الفواتير الضريبية'); }

    public static function group(): string { return 'tax'; }

    public static function description(): string { return __('كل فاتورة وإشعار دائن: النوع (مبسطة/ضريبية)، الرقم الضريبي للمشتري، الخاضع والضريبة.'); }

    public function filters(): array { return ['range', 'branch', 'invoice_type']; }

    public function columns(ReportContext $ctx): array
    {
        return ['date' => [__('التاريخ'), 'datetime'], 'number' => [__('الرقم'), 'text'], 'doc' => [__('المستند'), 'text'], 'type' => [__('النوع'), 'text'],
            'buyer' => [__('المشتري'), 'text'], 'buyer_vat' => [__('رقمه الضريبي'), 'text'], 'taxable' => [__('الخاضع'), 'money'], 'vat' => [__('الضريبة'), 'money'], 'total' => [__('الإجمالي'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $s = ReportContext::sign();

        return $ctx->invoices(DB::table('invoices'), null)->leftJoin('parties', 'parties.id', '=', 'invoices.party_id')
            ->orderBy('invoices.issued_at')
            ->selectRaw("invoices.issued_at date, invoices.number, invoices.kind, invoices.type, parties.name buyer, parties.vat_number buyer_vat,
                $s * invoices.subtotal taxable, $s * invoices.vat vat, $s * invoices.total total")
            ->get()->map(fn ($r) => [
                'date' => $r->date, 'number' => $r->number, 'doc' => ['sale' => __('فاتورة'), 'credit_note' => __('إشعار دائن'), 'prepayment' => __('فاتورة دفعة مقدمة'), 'prepayment_refund' => __('إشعار دائن (دفعة مقدمة)')][$r->kind] ?? $r->kind,
                'type' => $r->type === 'standard' ? __('ضريبية') : __('مبسطة'), 'buyer' => $r->buyer ?? '—', 'buyer_vat' => $r->buyer_vat ?? '—',
                'taxable' => (float) $r->taxable, 'vat' => (float) $r->vat, 'total' => (float) $r->total,
            ]);
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        return [
            [__('مستندات'), $rows->count(), 'int', null],
            [__('فواتير ضريبية (B2B)'), $rows->where('type', __('ضريبية'))->count(), 'int', null],
            [__('الخاضع'), $t['taxable'] ?? 0, 'money', null],
            [__('الضريبة'), $t['vat'] ?? 0, 'money', null],
        ];
    }
}
