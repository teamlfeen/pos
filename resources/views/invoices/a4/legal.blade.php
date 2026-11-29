    <table class="foot stack">
        <tr>
            <td style="width:62%">
                @if (! $taxFree && $on('legal_text'))
                <div>{{ $simplified ? 'صدرت هذه الفاتورة الضريبية المبسطة وفقًا للمادة 53 من اللائحة التنفيذية لنظام ضريبة القيمة المضافة في المملكة العربية السعودية.' : 'صدرت هذه الفاتورة الضريبية وفقًا للمادة 53 من اللائحة التنفيذية لنظام ضريبة القيمة المضافة في المملكة العربية السعودية.' }}</div>
                <div class="en" style="text-align:right">{{ $simplified ? 'This simplified tax invoice' : 'This tax invoice' }} is issued in accordance with Article 53 of the KSA VAT Implementing Regulations. The QR code follows ZATCA e-invoicing requirements.</div>
                @endif
                @if ($tpl['show_barcode'] ?? true)<div style="margin-top:6px"><img src="{{ $barcode }}" style="height:30px;width:190px" alt="{{ $invoice->number }}"></div>@endif
            </td>
            <td style="width:38%;text-align:left">
                @if ($on('link_qr'))
                <table><tr>
                    <td style="text-align:left;padding-left:8px">
                        <div style="font-weight:bold;color:#09090b">النسخة الإلكترونية</div>
                        <div class="en">Scan to view this invoice online</div>
                        <div class="mono" style="font-size:8px;word-break:break-all;margin-top:3px">{{ $publicUrl }}</div>
                    </td>
                    <td style="width:72px"><img src="{{ $linkQr }}" style="width:70px;height:70px" alt="link"></td>
                </tr></table>
                @endif
            </td>
        </tr>
    </table>
