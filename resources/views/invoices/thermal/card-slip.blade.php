{{-- إيصال الشبكة بشكل إيصال الجهاز (TAS-3113): $slip من InvoicePayment::cardSlip، و$copyAr/$copyEn للنسخة --}}
<div class="c cutline" style="margin:8px 0 4px;letter-spacing:2px;font-size:.85em">✂ - - - - - - - - - - - - - - - -</div>
<div class="coupon" data-card-slip>
    <style>[data-card-slip] .n, [data-card-slip] .mono { font-family: 'Courier New', ui-monospace, monospace; letter-spacing: .5px; }</style>
    <div class="c b">{{ $est->name }}</div>
    @if ($invoice->branch?->name)<div class="c" style="font-size:.9em">{{ $invoice->branch->name }}</div>@endif
    <hr>
    <table style="font-size:.95em">
        @if ($slip['tid'])<tr><td>رقم الجهاز <span dir="ltr">TID</span></td><td class="n">{{ $slip['tid'] }}</td></tr>@endif
        @if ($slip['mid'])<tr><td>رقم التاجر <span dir="ltr">MID</span></td><td class="n">{{ $slip['mid'] }}</td></tr>@endif
        <tr><td>التاريخ <span dir="ltr">DATE</span></td><td class="n">{{ $slip['at']?->timezone(config('app.display_timezone'))->format('Y-m-d H:i:s') }}</td></tr>
    </table>
    <hr>
    <div class="c b" style="font-size:1.15em">شراء <span dir="ltr">PURCHASE</span></div>
    @if ($slip['pan'])<div class="c mono" dir="ltr">{{ trim($slip['scheme'].' '.$slip['pan']) }}</div>@endif
    <div class="c b" style="font-size:1.6em;margin:4px 0" dir="ltr">{!! $amt($slip['amount'], 16, true) !!}</div>
    <div class="c b" style="border:1.5px solid #000;border-radius:2mm;padding:1mm 0;margin:3px 0">مقبولة <span dir="ltr">APPROVED</span></div>
    <table style="font-size:.95em">
        @if ($slip['approval'])<tr><td>رقم الموافقة <span dir="ltr">AUTH</span></td><td class="n b">{{ $slip['approval'] }}</td></tr>@endif
        @if ($slip['rrn'])<tr><td>رقم المرجع <span dir="ltr">RRN</span></td><td class="n">{{ $slip['rrn'] }}</td></tr>@endif
        <tr><td>الفاتورة <span dir="ltr">INV</span></td><td class="n">{{ $invoice->number }}</td></tr>
    </table>
    <hr>
    <div class="c b" style="font-size:.95em">{{ $copyAr }}</div>
    <div class="c mono" dir="ltr" style="font-size:.85em">{{ $copyEn }}</div>
    <div class="c" style="font-size:.85em;margin-top:2px">احتفظ بهذا الإيصال</div>
    <div class="c mono" dir="ltr" style="font-size:.8em">PLEASE RETAIN THIS RECEIPT</div>
</div>
