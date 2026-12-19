<?php

namespace App\Zatca;

use App\Models\Invoice;
use App\Models\TaxRate;
use App\Rules\ItemName;
use Carbon\CarbonInterface;

/**
 * فاتورة UBL 2.1 غير موقّعة بنفس ترتيب عناصر مشروع لفين (بدون إعلان XML وبدون مسافات).
 * مبسطة 0200000 / ضريبية 0100000، والنوع 388 فاتورة / 381 إشعار دائن / 383 إشعار مدين / 386 دفعة مقدمة.
 * الفاتورة اللي تخصم دفعة مقدمة: سطر صفري لكل فاتورة 386 (DocumentReference + الخاضع وضريبته) وPrepaidAmount.
 */
class XmlBuilder
{
    public const NS = 'xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2" xmlns:ext="urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2"';

    public const PAYMENT_CODES = ['cash' => '10', 'transfer' => '42', 'card' => '48', 'credit' => '30'];

    /**
     * وصف الصنف (BT-153): الهيئة تحذّر من اسم أقل من ثلاثة أحرف أو بلا حروف (رقم أو باركود)،
     * فيُكمَّل الاسم القديم الذي لا يحقق ذلك باسمه الإنجليزي أو تصنيفه (الأسماء الجديدة يمنعها ItemName).
     */
    public static function itemName($item): string
    {
        $name = trim((string) $item->name);
        if (ItemName::ok($name)) {
            return $name;
        }
        $hint = collect([$item->product?->name_en, $item->product?->category?->name])
            ->map(fn ($v) => trim((string) $v))->first(fn ($v) => ItemName::ok($v) && $v !== $name);

        $hint ??= 'صنف';

        return $name === '' ? $hint : $name.' — '.$hint;
    }

    public static function build(Invoice $invoice, int $icv, string $pih, CarbonInterface $issuedKsa): string
    {
        $invoice->loadMissing('establishment', 'branch.establishment', 'items.product.category', 'party', 'payments', 'originalInvoice', 'depositUses.deposit.invoice');
        $est = $invoice->establishment;
        // عنوان البائع = عنوان الفرع الذي أصدر الفاتورة (وإلا عنوان المنشأة)، وهو المطبوع في الفاتورة
        $addr = $invoice->branch ? $invoice->branch->sellerAddress() : (array) ($est->address ?? []);
        $standard = $invoice->type === 'standard';
        $credit = $invoice->isCreditNote();
        $note = $credit || $invoice->kind === 'debit_note';
        $cur = $est->currency ?: 'SAR';
        $m = fn ($v) => '<cbc:%s currencyID="'.$cur.'">'.number_format(abs((float) $v), 2, '.', '').'</cbc:%s>';
        $amt = fn (string $tag, $v) => sprintf($m($v), $tag, $tag);
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $el = fn (string $tag, $v) => $v === null || $v === '' ? '' : "<cbc:$tag>".$e($v)."</cbc:$tag>";

        // الأسطر: الصافي = الإجمالي − الضريبة، والفئة S للخاضع وO لغير الخاضع
        $lines = '';
        $subtotals = [];
        foreach ($invoice->items->values() as $i => $item) {
            $rate = (float) $item->vat_rate;
            $vat = abs((float) $item->vat);
            $total = abs((float) $item->line_total);
            $net = round($total - $vat, 2);
            $qty = abs((float) $item->quantity);
            // الفئة وسبب الإعفاء محفوظين على السطر وقت البيع (الأسطر القديمة: الصفر = خارج النطاق)
            $cat = $item->tax_category ?: ($rate > 0 ? 'S' : 'O');
            $code = $cat === 'S' ? null : ($item->tax_exemption_code ?: ($cat === 'O' ? 'VATEX-SA-OOS' : null));
            $text = $cat === 'S' ? null : ($item->tax_exemption_reason ?: ($code ? (TaxRate::EXEMPTIONS[$cat][$code] ?? null) : null));
            $key = $cat.'|'.$rate.'|'.$code;
            $subtotals[$key] ??= ['cat' => $cat, 'rate' => $rate, 'reason' => $code, 'text' => $text, 'net' => 0.0, 'vat' => 0.0];
            $subtotals[$key]['net'] += $net;
            $subtotals[$key]['vat'] += $vat;
            $price = $qty > 0 ? $net / $qty : $net;
            $lines .= '<cac:InvoiceLine>'.$el('ID', $i + 1)
                .'<cbc:InvoicedQuantity unitCode="PCE">'.self::qty($qty).'</cbc:InvoicedQuantity>'.$amt('LineExtensionAmount', $net)
                .'<cac:TaxTotal>'.$amt('TaxAmount', $vat).$amt('RoundingAmount', $net + $vat).'</cac:TaxTotal>'
                .'<cac:Item>'.$el('Name', self::itemName($item)).'<cac:ClassifiedTaxCategory>'.$el('ID', $cat).'<cbc:Percent>'.number_format($rate, 2, '.', '').'</cbc:Percent><cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:ClassifiedTaxCategory></cac:Item>'
                .'<cac:Price><cbc:PriceAmount currencyID="'.$cur.'">'.self::price($price).'</cbc:PriceAmount></cac:Price></cac:InvoiceLine>';
        }
        // خصم الدفعات المقدمة (الضريبة احتُسبت في فاتورة 386 وقت القبض)
        $prepaid = 0.0;
        $n = $invoice->items->count();
        foreach ($invoice->kind === 'sale' ? $invoice->depositUses : [] as $use) {
            $pre = $use->deposit?->invoice;
            if (! $pre) {
                continue;
            }
            $vat = (float) $use->vat;
            $net = round((float) $use->amount - $vat, 2);
            $rate = number_format((float) $use->deposit->vat_rate, 2, '.', '');
            $preKsa = $pre->issued_at->copy()->timezone('Asia/Riyadh');
            $prepaid += (float) $use->amount;
            $lines .= '<cac:InvoiceLine>'.$el('ID', ++$n).'<cbc:InvoicedQuantity unitCode="PCE">0.000000</cbc:InvoicedQuantity>'.$amt('LineExtensionAmount', 0)
                .'<cac:DocumentReference>'.$el('ID', $pre->number).($pre->uuid ? $el('UUID', $pre->uuid) : '').$el('IssueDate', $preKsa->format('Y-m-d')).$el('IssueTime', $preKsa->format('H:i:s')).'<cbc:DocumentTypeCode>386</cbc:DocumentTypeCode></cac:DocumentReference>'
                .'<cac:TaxTotal>'.$amt('TaxAmount', 0).$amt('RoundingAmount', 0)
                .'<cac:TaxSubtotal>'.$amt('TaxableAmount', $net).$amt('TaxAmount', $vat).'<cac:TaxCategory><cbc:ID>S</cbc:ID><cbc:Percent>'.$rate.'</cbc:Percent><cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal></cac:TaxTotal>'
                .'<cac:Item>'.$el('Name', 'دفعة مقدمة '.$pre->number).'<cac:ClassifiedTaxCategory><cbc:ID>S</cbc:ID><cbc:Percent>'.$rate.'</cbc:Percent><cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:ClassifiedTaxCategory></cac:Item>'
                .'<cac:Price>'.$amt('PriceAmount', 0).'</cac:Price></cac:InvoiceLine>';
        }
        $netTotal = round(array_sum(array_column($subtotals, 'net')), 2);
        $vatTotal = round(array_sum(array_column($subtotals, 'vat')), 2);

        $x = '<Invoice '.self::NS.'>'
            .'<cbc:ProfileID>reporting:1.0</cbc:ProfileID>'.$el('ID', $invoice->number).$el('UUID', $invoice->uuid)
            .$el('IssueDate', $issuedKsa->format('Y-m-d')).$el('IssueTime', $issuedKsa->format('H:i:s'))
            .'<cbc:InvoiceTypeCode name="'.($standard ? '0100000' : '0200000').'">'.($credit ? '381' : ($note ? '383' : ($invoice->kind === 'prepayment' ? '386' : '388'))).'</cbc:InvoiceTypeCode>'
            .'<cbc:DocumentCurrencyCode>'.$cur.'</cbc:DocumentCurrencyCode><cbc:TaxCurrencyCode>'.$cur.'</cbc:TaxCurrencyCode>';
        if ($note) {
            $x .= '<cac:BillingReference><cac:InvoiceDocumentReference>'.$el('ID', $invoice->originalInvoice?->number ?? '-').'</cac:InvoiceDocumentReference></cac:BillingReference>';
        }
        $x .= '<cac:AdditionalDocumentReference><cbc:ID>ICV</cbc:ID><cbc:UUID>'.$icv.'</cbc:UUID></cac:AdditionalDocumentReference>'
            .'<cac:AdditionalDocumentReference><cbc:ID>PIH</cbc:ID><cac:Attachment><cbc:EmbeddedDocumentBinaryObject mimeCode="text/plain">'.$pih.'</cbc:EmbeddedDocumentBinaryObject></cac:Attachment></cac:AdditionalDocumentReference>';

        // البائع
        $x .= '<cac:AccountingSupplierParty><cac:Party>'
            .($est->cr_number ? '<cac:PartyIdentification><cbc:ID schemeID="CRN">'.$e($est->cr_number).'</cbc:ID></cac:PartyIdentification>' : '')
            .'<cac:PostalAddress>'.$el('StreetName', $addr['street'] ?? null).$el('BuildingNumber', $addr['building_number'] ?? null)
            .$el('PlotIdentification', $addr['additional_number'] ?? null).$el('CitySubdivisionName', $addr['district'] ?? null)
            .$el('CityName', $addr['city'] ?? null).$el('PostalZone', $addr['postal_code'] ?? null)
            .'<cac:Country><cbc:IdentificationCode>SA</cbc:IdentificationCode></cac:Country></cac:PostalAddress>'
            .'<cac:PartyTaxScheme>'.$el('CompanyID', $est->vat_number).'<cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:PartyTaxScheme>'
            .'<cac:PartyLegalEntity>'.$el('RegistrationName', $est->name).'</cac:PartyLegalEntity></cac:Party></cac:AccountingSupplierParty>';

        // المشتري: المبسطة الدولة فقط، والضريبية بياناته كاملة
        $x .= '<cac:AccountingCustomerParty><cac:Party>';
        if ($standard && $invoice->party) {
            $p = $invoice->party;
            $pa = (array) ($p->address ?? []);
            $x .= ($p->cr_number ?? null ? '<cac:PartyIdentification><cbc:ID schemeID="CRN">'.$e($p->cr_number).'</cbc:ID></cac:PartyIdentification>' : '')
                .'<cac:PostalAddress>'.$el('StreetName', $pa['street'] ?? null).$el('BuildingNumber', $pa['building'] ?? $pa['building_number'] ?? null).$el('PlotIdentification', $pa['additional_number'] ?? null)
                .$el('CitySubdivisionName', $pa['district'] ?? null).$el('CityName', $pa['city'] ?? null).$el('PostalZone', $pa['postal_code'] ?? null).$el('CountrySubentity', $pa['region'] ?? null)
                .'<cac:Country><cbc:IdentificationCode>SA</cbc:IdentificationCode></cac:Country></cac:PostalAddress>'
                .($p->vat_number ? '<cac:PartyTaxScheme>'.$el('CompanyID', $p->vat_number).'<cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:PartyTaxScheme>' : '')
                .'<cac:PartyLegalEntity>'.$el('RegistrationName', $p->name).'</cac:PartyLegalEntity>';
        } else {
            $x .= '<cac:PostalAddress><cac:Country><cbc:IdentificationCode>SA</cbc:IdentificationCode></cac:Country></cac:PostalAddress>';
        }
        $x .= '</cac:Party></cac:AccountingCustomerParty>';

        if ($standard) {
            $x .= '<cac:Delivery>'.$el('ActualDeliveryDate', $issuedKsa->format('Y-m-d')).'</cac:Delivery>';
        }
        $method = $invoice->payments->sortByDesc('amount')->first()?->method ?? 'cash';
        $x .= '<cac:PaymentMeans>'.$el('PaymentMeansCode', self::PAYMENT_CODES[$method] ?? '1')
            .($note ? $el('InstructionNote', $invoice->notes ?: ($credit ? ($invoice->kind === 'prepayment_refund' ? 'رد دفعة مقدمة' : 'إرجاع بضاعة') : 'تعديل بالزيادة')) : '').'</cac:PaymentMeans>';

        $x .= '<cac:TaxTotal>'.$amt('TaxAmount', $vatTotal).'</cac:TaxTotal><cac:TaxTotal>'.$amt('TaxAmount', $vatTotal);
        foreach ($subtotals as $st) {
            $x .= '<cac:TaxSubtotal>'.$amt('TaxableAmount', $st['net']).$amt('TaxAmount', $st['vat'])
                .'<cac:TaxCategory>'.$el('ID', $st['cat']).'<cbc:Percent>'.number_format($st['rate'], 2, '.', '').'</cbc:Percent>'
                .($st['cat'] !== 'S' ? $el('TaxExemptionReasonCode', $st['reason']).$el('TaxExemptionReason', $st['text'] ?? 'خارج نطاق الضريبة') : '')
                .'<cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal>';
        }
        $x .= '</cac:TaxTotal><cac:LegalMonetaryTotal>'.$amt('LineExtensionAmount', $netTotal).$amt('TaxExclusiveAmount', $netTotal)
            .$amt('TaxInclusiveAmount', $netTotal + $vatTotal).$amt('PrepaidAmount', $prepaid).$amt('PayableAmount', round($netTotal + $vatTotal - $prepaid, 2)).'</cac:LegalMonetaryTotal>'
            .$lines.'</Invoice>';

        return $x;
    }

    private static function qty(float $q): string
    {
        return rtrim(rtrim(number_format($q, 6, '.', ''), '0'), '.') ?: '0';
    }

    /** سعر الوحدة بخانتين إذا كان مضبوط، وإلا حتى 6 خانات عشان الكمية × السعر = الصافي */
    private static function price(float $p): string
    {
        $two = number_format($p, 2, '.', '');

        return abs((float) $two - $p) < 0.0000005 ? $two : rtrim(rtrim(number_format($p, 6, '.', ''), '0'), '.');
    }
}
