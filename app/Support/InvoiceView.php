<?php

namespace App\Support;

use App\Models\CashMovement;
use App\Models\Invoice;

/** بيانات العرض المشتركة بين A4 والحراري وPDF والرابط العام */
class InvoiceView
{
    public static function data(Invoice $invoice, bool $forPdf = false): array
    {
        $invoice->loadMissing('establishment', 'branch', 'cashRegister', 'party', 'user', 'items.warrantyAgent', 'items.product:id,warranty_terms', 'payments.terminal', 'payments.financialAccount', 'originalInvoice');
        $isCredit = $invoice->kind === 'credit_note';

        return [
            'invoice' => $invoice,
            'est' => $invoice->establishment,
            'title' => $isCredit
                ? ($invoice->type === 'standard' ? 'إشعار دائن ضريبي' : 'إشعار دائن مبسط')
                : ($invoice->type === 'standard' ? 'فاتورة ضريبية' : 'فاتورة ضريبية مبسطة'),
            'titleEn' => $isCredit ? 'Credit Note' : ($invoice->type === 'standard' ? 'Tax Invoice' : 'Simplified Tax Invoice'),
            'publicUrl' => route('invoices.public', $invoice->public_token),
            'zatcaQr' => Barcode::qrDataUri($invoice->zatca_qr ?? '', 200),
            'linkQr' => Barcode::qrDataUri(route('invoices.public', $invoice->public_token), 160),
            'barcode' => Barcode::code128DataUri($invoice->number, 40),
            'methods' => CashMovement::METHODS + ['credit' => 'آجل', 'deposit' => 'من العربون'],
            'forPdf' => $forPdf,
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
