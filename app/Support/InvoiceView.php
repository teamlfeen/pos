<?php

namespace App\Support;

use App\Models\CashMovement;
use App\Models\Invoice;
use App\Models\LoyaltyTransaction;

/** بيانات العرض المشتركة بين A4 والحراري وPDF والرابط العام */
class InvoiceView
{
    public static function data(Invoice $invoice, bool $forPdf = false): array
    {
        $invoice->loadMissing('establishment', 'branch', 'cashRegister', 'party.addresses', 'user', 'items.warrantyAgent', 'items.product:id,warranty_terms,name_en,sku', 'payments.terminal', 'payments.financialAccount', 'originalInvoice', 'depositUses.deposit.invoice');
        $isCredit = $invoice->isCreditNote();
        $std = $invoice->type === 'standard';
        // الدفعات المقدمة المخصومة (اللي لها فاتورة 386): تظهر تحت الإجمالي بمرجعها
        $prepaid = $invoice->kind === 'sale' ? $invoice->depositUses->filter(fn ($u) => $u->deposit?->invoice)->map(fn ($u) => [
            'number' => $u->deposit->invoice->number, 'date' => $u->deposit->invoice->issued_at,
            'net' => round((float) $u->amount - (float) $u->vat, 2), 'vat' => (float) $u->vat, 'amount' => (float) $u->amount,
        ])->values() : collect();

        return [
            'invoice' => $invoice,
            'est' => $invoice->establishment,
            'title' => match (true) {
                $invoice->kind === 'prepayment' => $std ? 'فاتورة ضريبية — دفعة مقدمة' : 'فاتورة ضريبية مبسطة — دفعة مقدمة',
                $invoice->kind === 'prepayment_refund' => $std ? 'إشعار دائن ضريبي — رد دفعة مقدمة' : 'إشعار دائن مبسط — رد دفعة مقدمة',
                $isCredit => $std ? 'إشعار دائن ضريبي' : 'إشعار دائن مبسط',
                default => $std ? 'فاتورة ضريبية' : 'فاتورة ضريبية مبسطة',
            },
            'titleEn' => $invoice->kind === 'prepayment' ? 'Prepayment Invoice' : ($isCredit ? 'Credit Note' : ($std ? 'Tax Invoice' : 'Simplified Tax Invoice')),
            'originalLabel' => $invoice->kind === 'prepayment_refund' ? 'عن فاتورة الدفعة المقدمة' : 'مرتجع للفاتورة',
            'prepaid' => $prepaid,
            'prepaidTotal' => round((float) $prepaid->sum('amount'), 2),
            'publicUrl' => route('invoices.public', $invoice->public_token),
            'zatcaQr' => Barcode::qrDataUri($invoice->zatca_qr ?? '', 200),
            'linkQr' => Barcode::qrDataUri(route('invoices.public', $invoice->public_token), 160),
            'barcode' => Barcode::code128DataUri($invoice->number, 40),
            'methods' => CashMovement::METHODS + ['credit' => 'آجل', 'deposit' => 'من العربون', 'points' => 'نقاط الولاء', 'gift_card' => 'بطاقة هدية'],
            'loyalty' => self::loyalty($invoice),
            'forPdf' => $forPdf,
        ];
    }

    /** نقاط الفاتورة للطباعة: المكتسبة (أو الملغاة بالمرتجع)، المستخدمة، والرصيد بعدها */
    public static function loyalty(Invoice $invoice): ?array
    {
        $tx = LoyaltyTransaction::where('invoice_id', $invoice->id)->orderBy('id')->get();
        if ($tx->isEmpty()) {
            return null;
        }

        return [
            'earned' => (int) $tx->whereIn('type', ['earn', 'reverse'])->sum('points'),
            'used' => (int) $tx->whereIn('type', ['redeem', 'refund'])->sum('points'),
            'balance' => (int) $tx->last()->balance_after,
        ];
    }

    public static function money($v): string
    {
        return number_format((float) $v, 2);
    }

    public static function qty($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    }
}
