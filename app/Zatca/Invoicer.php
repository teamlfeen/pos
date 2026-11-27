<?php

namespace App\Zatca;

use App\Models\Invoice;
use App\Models\ZatcaEgsUnit;

/**
 * توقيع الفاتورة أو الإشعار عند الإصدار (المرحلة الثانية) داخل نفس transaction البيع/المرتجع:
 * يقفل وحدة EGS للفرع، يأخذ ICV التالي وPIH = هاش آخر فاتورة، يبني XML ويوقّعه ويحرّك السلسلة.
 * لو الفرع ما عنده وحدة مفعّلة يبقى QR المرحلة الأولى والحالة not_applicable.
 */
class Invoicer
{
    public function issue(Invoice $invoice): bool
    {
        $egs = ZatcaEgsUnit::where('branch_id', $invoice->branch_id)->lockForUpdate()->first();
        // المعطّل يصدر إشعارات التصحيح فقط
        $allowed = $egs && $egs->production_token
            && ($egs->status === 'active' || ($egs->status === 'deactivated' && $invoice->isCreditNote()));
        if (! $allowed) {
            return false;
        }

        $icv = $egs->invoice_counter + 1;
        $pih = $egs->previous_hash ?: ZatcaEgsUnit::GENESIS_PIH;
        $ksa = $invoice->issued_at->copy()->timezone('Asia/Riyadh');
        $invoice->load('establishment', 'items', 'party', 'payments', 'originalInvoice', 'depositUses.deposit.invoice');

        $signed = Signer::sign(
            XmlBuilder::build($invoice, $icv, $pih, $ksa),
            $egs->private_key,
            new Certificate($egs->production_token),
            self::qrData($invoice, $ksa),
        );

        $invoice->forceFill([
            'zatca_egs_unit_id' => $egs->id,
            'zatca_icv' => $icv,
            'zatca_pih' => $pih,
            'zatca_hash' => $signed['hash'],
            'zatca_xml' => base64_encode($signed['xml']),
            'zatca_qr' => $signed['qr'],
            'zatca_status' => $invoice->type === 'standard' ? 'pending_clearance' : 'pending_report',
            'zatca_attempts' => 0,
            'zatca_next_attempt_at' => now(),
        ]);
        $egs->forceFill(['invoice_counter' => $icv, 'previous_hash' => $signed['hash']])->save();

        return true;
    }

    /** وسوم QR 1-5: البائع والرقم الضريبي ووقت الإصدار (توقيت السعودية) والإجمالي والضريبة */
    public static function qrData(Invoice $invoice, $ksa): array
    {
        return [
            'seller' => $invoice->establishment->name,
            'vat' => (string) $invoice->establishment->vat_number,
            'timestamp' => $ksa->format('Y-m-d\TH:i:s'),
            'total' => number_format(abs((float) $invoice->total - $invoice->prepaidDeducted()), 2, '.', ''), // BT-115 بعد الدفعات المقدمة
            'tax' => number_format(abs((float) $invoice->vat), 2, '.', ''),
        ];
    }
}
