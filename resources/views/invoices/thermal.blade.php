@php use App\Support\InvoiceView as V; $w = $width ?? 80; @endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $invoice->number }}</title>
<style>
    @unless ($forPdf) @page { size: {{ $w }}mm auto; margin: 0; } @endunless
    * { box-sizing: border-box; }
    body { margin: 0; background: {{ $forPdf ? '#fff' : '#e4e4e7' }}; font-family: {!! $forPdf ? 'xbriyaz, dejavusans' : "'IBM Plex Sans Arabic', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #000; }
    .r { width: {{ $w }}mm; margin: 0 auto; background: #fff; padding: 3mm {{ $w == 58 ? 2 : 4 }}mm; font-size: {{ $w == 58 ? 10 : 11.5 }}px; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    .lg { font-size: 1.35em; }
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1px 0; vertical-align: top; }
    .n { text-align: left; direction: ltr; white-space: nowrap; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    @media print { body { background: #fff; } .toolbar { display: none; } }
</style>
</head>
<body>
@unless ($forPdf)
    <div class="toolbar">
        <button type="button" onclick="window.print()">{{ __('طباعة') }}</button>
        <a href="?width=58">{{ __('58 ملم') }}</a><a href="?width=80">{{ __('80 ملم') }}</a>
        @isset($pdfUrl)<a href="{{ $pdfUrl }}">PDF</a>@endisset
        @isset($backUrl)<a href="{{ $backUrl }}">{{ __('رجوع') }}</a>@endisset
    </div>
@endunless
<div class="r">
    <div class="c b lg">{{ $est->name }}</div>
    <div class="c">{{ $invoice->branch->name }}</div>
    @php $sellerAddr = $invoice->branch->sellerAddress(); $addrLine = \App\Models\Branch::addressLine($sellerAddr); @endphp
    @if ($addrLine)<div class="c" style="font-size:90%">{{ $addrLine }}</div>@endif
    @if (! empty($sellerAddr['note']))<div class="c" style="font-size:85%">{{ $sellerAddr['note'] }}</div>@endif
    @if ($est->vat_number)<div class="c">الرقم الضريبي: {{ $est->vat_number }}</div>@endif
    <hr>
    <div class="c b">{{ $title }}</div>
    <table>
        <tr><td>رقم</td><td class="n">{{ $invoice->number }}</td></tr>
        <tr><td>التاريخ</td><td class="n">{{ $invoice->issued_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td></tr>
        @if ($invoice->due_date && (float) $invoice->total - (float) $invoice->paid > 0.004)<tr><td>الاستحقاق</td><td class="n">{{ $invoice->due_date->format('Y-m-d') }}</td></tr>@endif
        @if ($food = $invoice->meta['restaurant'] ?? null)
            <tr><td>الطلب</td><td style="text-align:left"><b>#{{ $food['number'] }}</b> · {{ $food['table'] ?? \App\Models\RestaurantOrder::SERVICES[$food['service']] ?? '' }}@if (! empty($food['guests'])) · {{ $food['guests'] }} أشخاص@endif</td></tr>
        @endif
        <tr><td>الكاشير</td><td style="text-align:left">{{ $invoice->user->name }}</td></tr>
        @if ($invoice->buyer_name)<tr><td>العميل</td><td style="text-align:left">{{ $invoice->buyer_name }}</td></tr>@endif
        @if ($invoice->buyer_vat_number)<tr><td>ض.العميل</td><td class="n">{{ $invoice->buyer_vat_number }}</td></tr>@endif
        @if ($invoice->originalInvoice)<tr><td>{{ $invoice->kind === 'prepayment_refund' ? 'عن دفعة مقدمة' : 'عن فاتورة' }}</td><td class="n">{{ $invoice->originalInvoice->number }}</td></tr>@endif
    </table>
    <hr>
    <table>
        @foreach ($invoice->items as $item)
            <tr><td colspan="2" class="b">{{ $item->name }}@if ($item->description)<div style="font-weight:normal;font-size:11px">{{ \Illuminate\Support\Str::limit($item->description, 120) }}</div>@endif @if ($item->promotion_name)<div style="font-weight:normal;font-size:11px">عرض: {{ $item->promotion_name }}</div>@endif @if ($item->serials)<div dir="ltr" style="font-weight:normal;font-size:11px;word-break:break-all">SN/IMEI: {{ implode(' · ', $item->serials) }}</div>@endif</td></tr>
            <tr>
                <td>{{ V::qty($item->quantity) }}{{ $item->unitSuffix() }} × {{ V::money(((float) $item->line_total + (float) $item->discount) / max((float) $item->quantity, 0.001)) }}@if ((float) $item->discount > 0) <span>(خصم {{ V::money($item->discount) }})</span>@endif</td>
                <td class="n">{{ V::money($item->line_total) }}</td>
            </tr>
            @if ($invoice->kind === 'sale' && $item->hasWarranty())
                <tr><td colspan="2" style="font-size:90%">{{ $item->warrantyText() }}@if ($item->serial_number && ! $item->serials) · <span dir="ltr">S/N {{ $item->serial_number }}</span>@endif
                    @if ($item->warranty_by === 'agent' && $item->warrantyAgent)<br>{{ $item->warrantyAgent->name }}@if ($item->warrantyAgent->phone) <span dir="ltr">{{ $item->warrantyAgent->phone }}</span>@endif @endif</td></tr>
            @endif
        @endforeach
    </table>
    <hr>
    <table>
        <tr><td>قبل الضريبة</td><td class="n">{{ V::money($invoice->subtotal) }}</td></tr>
        <tr><td>ضريبة القيمة المضافة</td><td class="n">{{ V::money($invoice->vat) }}</td></tr>
        <tr class="b lg"><td>الإجمالي</td><td class="n">{{ V::money($invoice->total) }} {!! $est->currency === 'SAR' ? V::sar(13, true) : e($est->currency) !!}</td></tr>
        @foreach ($prepaid as $pp)
            <tr><td>يُخصم دفعة مقدمة {{ $pp['number'] }} (ضريبة {{ V::money($pp['vat']) }})</td><td class="n">({{ V::money($pp['amount']) }})</td></tr>
        @endforeach
        @if ($prepaidTotal > 0)<tr class="b"><td>المستحق</td><td class="n">{{ V::money((float) $invoice->total - $prepaidTotal) }}</td></tr>@endif
    </table>
    @if ($invoice->notes)<div style="margin-top:4px;font-size:11px;white-space:pre-line">ملاحظة: {{ $invoice->notes }}</div>@endif
    @foreach ($invoice->items->filter(fn ($i) => $i->tax_category && $i->tax_category !== 'S')->groupBy('tax_exemption_reason') as $reason => $items)
        <div style="font-size:10px">* {{ $items->pluck('name')->implode('، ') }}: {{ $reason ?: 'بدون ضريبة' }}</div>
    @endforeach
    <hr>
    <table>
        @foreach ($invoice->payments as $p)
            <tr><td>{{ $methods[$p->method] ?? $p->method }}@if ($p->terminal) <span dir="ltr">TID {{ $p->terminal->terminal_id }}</span>@endif @if ($p->giftCard)<br><span dir="ltr" style="font-size:.9em">{{ $p->giftLabel() }}</span>@endif</td><td class="n">{{ V::money($p->amount) }}</td></tr>
        @endforeach
        @if ((float) $invoice->change_due > 0)<tr><td>الباقي</td><td class="n">{{ V::money($invoice->change_due) }}</td></tr>@endif
        @if ($loyalty)
            <tr><td colspan="2" style="padding-top:3px">نقاط الولاء: @if ($loyalty['used']){{ $loyalty['used'] < 0 ? 'مستخدمة' : 'مُرجعة' }} {{ number_format(abs($loyalty['used'])) }} · @endif @if ($loyalty['earned']){{ $loyalty['earned'] > 0 ? 'مكتسبة' : 'ملغاة' }} <bdi dir="ltr">{{ number_format(abs($loyalty['earned'])) }}</bdi> · @endif الرصيد <span dir="ltr">{{ number_format($loyalty['balance']) }}</span></td></tr>
        @endif
    </table>
    <hr>
    <div class="c"><img src="{{ $zatcaQr }}" style="width:{{ $w == 58 ? 30 : 36 }}mm;height:{{ $w == 58 ? 30 : 36 }}mm" alt="QR"></div>
    <div class="c"><img src="{{ $barcode }}" style="width:{{ $w - 14 }}mm;height:10mm" alt="{{ $invoice->number }}"></div>
    <div class="c" dir="ltr">{{ $invoice->number }}</div>
    <div class="c" style="margin-top:4px;font-weight:bold">{{ $terms['closing'] }}</div>
    @if ($terms['thermal'] && $terms['terms'])
        <hr>
        <div style="font-size:0.9em"><b>الشروط والأحكام</b>
            @foreach ($terms['terms'] as $i => $t)<div style="margin-top:2px">{{ $i + 1 }}. @if ($t['title'])<b>{{ $t['title'] }}:</b> @endif{{ $t['text'] }}</div>@endforeach
        </div>
    @endif
</div>
@if (! $forPdf && request()->boolean('autoprint'))
    <script>addEventListener('load', () => setTimeout(() => print(), 200));</script>
@endif
</body>
</html>
