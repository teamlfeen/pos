@php
    use App\Support\InvoiceView as V;
    $w = $width ?? 80;
    // الطابعات الحرارية تطبع 72 ملم من ورق 80 (و48 من 58)، فالمحتوى بعرض المنطقة القابلة للطباعة، مع هامش أوسع جهة المبالغ (اليسار)
    $printable = $w == 58 ? 48 : 72;
    $sar = $est->currency === 'SAR';
    // المبلغ ورمز الريال يساره
    $amt = fn ($v, int $px = 11, bool $bold = false) => ($sar ? V::sar($px, $bold, '#000').' ' : '').V::money($v);
    $taxFree ??= false;
@endphp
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
    .r { width: {{ $forPdf ? $w - 4 : $printable }}mm; margin: 0 auto; background: #fff; padding: 3mm {{ $forPdf ? '1mm 3mm 3mm' : '1.5mm 3mm 3.5mm' }}; font-size: {{ round(($w == 58 ? 10.5 : 12) * ($tpl['scale'] ?? 1), 1) }}px; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    .lg { font-size: 1.35em; }
    @unless ($forPdf) @media print { .coupon { break-before: page; } .cutline { display: none; } } @endunless
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1px 0; vertical-align: top; }
    .n { text-align: left; direction: ltr; white-space: nowrap; padding-right: 2mm; }
    .logo { max-width: 100%; max-height: {{ $terms['logo_size'][(string) $w] ?? 18 }}mm; }
    .tot td { padding: 2px 0; }
    .grand td { font-size: 1.3em; font-weight: bold; border-top: 1px solid #000; padding-top: 4px; }
    .grand.first td { border-top: 0; padding-top: 0; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    .toolbar a.on { border-color: #000; font-weight: bold; }
    @media print { body { background: #fff; } .toolbar { display: none; } }
</style>
</head>
<body>
@unless ($forPdf)
    {{-- نافذة المعاينة (printDialog) تنقل المقاسات وتحميل PDF إلى رأسها وتخفي هذا الشريط --}}
    <div class="toolbar" data-pd-toolbar>
        <button type="button" onclick="window.print()">{{ __('طباعة') }}</button>
        @forelse ($formats ?? [] as $f)<a href="{{ $f['url'] }}" data-pd-format @class(['on' => $f['active']]) @if ($f['active']) data-pd-active @endif>{{ $f['label'] }}</a>@empty<a href="{{ request()->fullUrlWithQuery(['width' => 58]) }}">{{ __('58 ملم') }}</a><a href="{{ request()->fullUrlWithQuery(['width' => 80]) }}">{{ __('80 ملم') }}</a>@endforelse
        @isset($pdfUrl)<a href="{{ $pdfUrl }}" data-pd-pdf download>{{ __('تحميل PDF') }}</a>@endisset
        @isset($backUrl)<a href="{{ $backUrl }}">{{ __('رجوع') }}</a>@endisset
    </div>
@endunless
<div class="r">
    @php $place = ['logo' => $terms['logo_place'][(string) $w] ?? 'top', 'footer' => $terms['footer_place'][(string) $w] ?? 'bottom']; @endphp
    @if ($terms['logo'] && $place['logo'] === 'top')<div class="c" style="margin-bottom:3px"><img class="logo" src="{{ $terms['logo'] }}" alt=""></div>@endif
    <div class="c b lg">{{ $est->name }}</div>
    <div class="c">{{ $invoice->branch->name }}</div>
    @php $sellerAddr = $invoice->branch->sellerAddress(); $addrLine = \App\Models\Branch::addressLine($sellerAddr); @endphp
    @if ($addrLine)<div class="c" style="font-size:90%">{{ $addrLine }}</div>@endif
    @if (! empty($sellerAddr['note']))<div class="c" style="font-size:85%">{{ $sellerAddr['note'] }}</div>@endif
    @if ($est->vat_number)<div class="c">الرقم الضريبي: <span dir="ltr">{{ $est->vat_number }}</span></div>@endif
    @if ($terms['footer'] && $place['footer'] === 'top')<div class="c" style="margin-top:3px;white-space:pre-line">{{ $terms['footer'] }}</div>@endif
    <hr>
    <div class="c b">{{ $title }}</div>
    @isset($copyLabel)<div class="c" style="margin-top:3px"><span style="display:inline-block;border:1.5px solid #000;border-radius:4px;padding:1px 8px;font-weight:bold">{{ $copyLabel }}</span></div>@endisset
    @if ($tpl['show_barcode'] ?? true)<div class="c" style="margin-top:3px"><img src="{{ $barcode }}" style="width:{{ $w == 58 ? 40 : 56 }}mm;height:9mm" alt="{{ $invoice->number }}"></div>@endif
    <table>
        <tr><td>رقم</td><td class="n">{{ $invoice->number }}</td></tr>
        <tr><td>التاريخ</td><td class="n">{{ $invoice->issued_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td></tr>
        @if ($invoice->due_date && (float) $invoice->total - (float) $invoice->paid > 0.004)<tr><td>الاستحقاق</td><td class="n">{{ $invoice->due_date->format('Y-m-d') }}</td></tr>@endif
        @if ($food = $invoice->meta['restaurant'] ?? null)
            <tr><td>الطلب</td><td style="text-align:left"><b>#{{ $food['number'] }}</b> · {{ $food['table'] ?? \App\Models\RestaurantOrder::SERVICES[$food['service']] ?? '' }}@if (! empty($food['guests'])) · {{ $food['guests'] }} أشخاص@endif @if (! empty($food['part'])) · جزء من الحساب @endif</td></tr>
            @if (! empty($food['delivery']['phone']))<tr><td>الجوال</td><td class="n">{{ $food['delivery']['phone'] }}</td></tr>@endif
            @if (! empty($food['delivery']['address']))<tr><td>التوصيل</td><td style="text-align:left">{{ $food['delivery']['address'] }}</td></tr>@endif
            @if (! empty($food['delivery']['time']))<tr><td>الاستلام</td><td class="n">{{ $food['delivery']['time'] }}</td></tr>@endif
        @endif
        <tr><td>الكاشير</td><td style="text-align:left">{{ $invoice->user->name }}</td></tr>
        @if ($invoice->buyer_name)<tr><td>العميل</td><td style="text-align:left">{{ $invoice->buyer_name }}</td></tr>@endif
        @if ($invoice->buyer_vat_number)<tr><td>ض.العميل</td><td class="n">{{ $invoice->buyer_vat_number }}</td></tr>@endif
        @if ($invoice->quotation?->order_number)<tr><td>أمر البيع</td><td class="n">{{ $invoice->quotation->order_number }}</td></tr>@endif
        @if ($invoice->originalInvoice)<tr><td>{{ $invoice->kind === 'prepayment_refund' ? 'عن دفعة مقدمة' : 'عن فاتورة' }}</td><td class="n">{{ $invoice->originalInvoice->number }}</td></tr>@endif
    </table>
    <hr>
    <table>
        @foreach ($invoice->items as $item)
            <tr><td colspan="2" class="b">{{ $item->name }}@if ($item->modifiers)<div style="font-size:11px">+ {{ $item->modifiersText() }}</div>@endif @if ($item->description)<div style="font-weight:normal;font-size:11px">{{ \Illuminate\Support\Str::limit($item->description, 120) }}</div>@endif @if ($item->promotion_name)<div style="font-weight:normal;font-size:11px">عرض: {{ $item->promotion_name }}</div>@endif @if ($item->serials)<div dir="ltr" style="font-weight:normal;font-size:11px;word-break:break-all">SN/IMEI: {{ implode(' · ', $item->serials) }}</div>@endif</td></tr>
            <tr>
                <td>{{ V::qty($item->quantity) }}{{ $item->unitSuffix() }} × <bdi dir="ltr">{{ V::money(((float) $item->line_total + (float) $item->discount) / max((float) $item->quantity, 0.001)) }}</bdi>@if ((float) $item->discount > 0) <span>(خصم <bdi dir="ltr">{{ V::money($item->discount) }}</bdi>)</span>@endif</td>
                <td class="n b">{!! $amt($item->line_total) !!}</td>
            </tr>
            @if ($invoice->kind === 'sale' && $item->hasWarranty())
                <tr><td colspan="2" style="font-size:90%">{{ $item->warrantyText() }}@if ($item->serial_number && ! $item->serials) · <span dir="ltr">S/N {{ $item->serial_number }}</span>@endif
                    @if ($item->warranty_by === 'agent' && $item->warrantyAgent)<br>{{ $item->warrantyAgent->name }}@if ($item->warrantyAgent->phone) <span dir="ltr">{{ $item->warrantyAgent->phone }}</span>@endif @endif</td></tr>
            @endif
        @endforeach
    </table>
    <hr>
    <table class="tot">
        @unless ($taxFree)
            <tr><td>قبل الضريبة</td><td class="n">{!! $amt($invoice->subtotal) !!}</td></tr>
            <tr><td>ضريبة القيمة المضافة</td><td class="n">{!! $amt($invoice->vat) !!}</td></tr>
        @endunless
        <tr @class(['grand', 'first' => $taxFree])><td>الإجمالي</td><td class="n">{!! $amt($invoice->total, 15, true) !!}@unless ($sar) {{ $est->currency }}@endunless</td></tr>
        @foreach ($prepaid as $pp)
            <tr><td>يُخصم دفعة مقدمة {{ $pp['number'] }}@unless ($taxFree) (ضريبة {{ V::money($pp['vat']) }})@endunless</td><td class="n">({!! $amt($pp['amount']) !!})</td></tr>
        @endforeach
        @if ($prepaidTotal > 0)<tr class="b"><td>المستحق</td><td class="n">{!! $amt((float) $invoice->total - $prepaidTotal, 12, true) !!}</td></tr>@endif
    </table>
    @if ($invoice->notes)<div style="margin-top:4px;font-size:11px;white-space:pre-line">ملاحظة: {{ $invoice->notes }}</div>@endif
    @foreach ($taxFree ? [] : $invoice->items->filter(fn ($i) => $i->tax_category && $i->tax_category !== 'S')->groupBy('tax_exemption_reason') as $reason => $items)
        <div style="font-size:10px">* {{ $items->pluck('name')->implode('، ') }}: {{ $reason ?: 'بدون ضريبة' }}</div>
    @endforeach
    <hr>
    <table>
        @foreach ($invoice->payments as $p)
            <tr><td>{{ $methods[$p->method] ?? $p->method }}@if ($p->terminal) <span dir="ltr">TID {{ $p->terminal->terminal_id }}</span>@endif @if ($p->giftCard)<br><span dir="ltr" style="font-size:.9em">{{ $p->giftLabel() }}</span>@endif</td><td class="n">{!! $amt($p->amount) !!}</td></tr>
        @endforeach
        @if ((float) $invoice->change_due > 0)<tr><td>الباقي</td><td class="n">{!! $amt($invoice->change_due) !!}</td></tr>@endif
        @if ($loyalty)
            <tr><td colspan="2" style="padding-top:3px">نقاط الولاء: @if ($loyalty['used']){{ $loyalty['used'] < 0 ? 'مستخدمة' : 'مُرجعة' }} {{ number_format(abs($loyalty['used'])) }} · @endif @if ($loyalty['earned']){{ $loyalty['earned'] > 0 ? 'مكتسبة' : 'ملغاة' }} <bdi dir="ltr">{{ number_format(abs($loyalty['earned'])) }}</bdi> · @endif الرصيد <span dir="ltr">{{ number_format($loyalty['balance']) }}</span></td></tr>
        @endif
    </table>
    <hr>
    {{-- رمز الهيئة للفاتورة الضريبية، ورابط النسخة الإلكترونية لغيرها --}}
    <div class="c"><img src="{{ $taxFree ? $linkQr : $zatcaQr }}" style="width:{{ $w == 58 ? 28 : 32 }}mm;height:{{ $w == 58 ? 28 : 32 }}mm" alt="QR"></div>
    @if ($taxFree)<div class="c" style="font-size:.85em">امسح الرمز لعرض الفاتورة</div>@endif
    <div class="c" style="margin-top:4px;font-weight:bold">{{ $terms['closing'] }}</div>
    @if ($terms['footer'] && $place['footer'] === 'bottom')<div class="c" style="margin-top:3px;white-space:pre-line">{{ $terms['footer'] }}</div>@endif
    @if ($terms['logo'] && $place['logo'] === 'bottom')<div class="c" style="margin-top:4px"><img class="logo" src="{{ $terms['logo'] }}" alt=""></div>@endif
    @if ($terms['thermal'] && $terms['terms'])
        <hr>
        <div style="font-size:0.9em"><b>الشروط والأحكام</b>
            @foreach ($terms['terms'] as $i => $t)<div style="margin-top:2px">{{ $i + 1 }}. @if ($t['title'])<b>{{ $t['title'] }}:</b> @endif{{ $t['text'] }}</div>@endforeach
        </div>
    @endif
    @isset($releaseGroups)@include('invoices.partials.accounting-release', ['thermal' => true])@endisset
    {{-- القسائم الصادرة مع الفاتورة: كل قسيمة في صفحة مستقلة بعد الفاتورة، فتقصّها الطابعة الحرارية تلقائيًا (ضبط القص بعد كل صفحة)، وخط القص للطابعات التي لا تقص --}}
    @foreach ($coupons ?? [] as $cp)
        <div class="c cutline" style="margin:8px 0 4px;letter-spacing:2px;font-size:.85em">✂ - - - - - - - - - - - - - - - -</div>
        <div class="coupon" style="border:1.5px dashed #000;border-radius:3mm;padding:2.5mm">
            <div class="c b">{{ $est->name }}</div>
            <div class="c b" style="font-size:1.1em;margin-top:2px">{{ $cp['title'] }}</div>
            <div class="c b" style="font-size:1.9em;margin:3px 0" dir="ltr">{!! $amt($cp['amount'], 18, true) !!}</div>
            <div class="c"><img src="{{ $cp['barcode'] }}" style="width:{{ $w == 58 ? 40 : 54 }}mm;height:10mm" alt=""></div>
            <div class="c b" dir="ltr" style="font-family:'Courier New',monospace;letter-spacing:1px">{{ $cp['code'] }}</div>
            @if ($cp['pin'])<div class="c">الرمز السري: <b dir="ltr">{{ $cp['pin'] }}</b></div>@endif
            <div class="c" style="font-size:.9em">الصلاحية: <span dir="ltr">{{ $cp['expires'] ?? 'بدون انتهاء' }}</span></div>
            <div class="c" style="font-size:.85em">عن الفاتورة <span dir="ltr">{{ $invoice->number }}</span></div>
            <div class="c" style="margin-top:3px"><img src="{{ $cp['qr'] }}" style="width:22mm;height:22mm" alt=""></div>
            <div class="c" style="font-size:.85em">تُستخدم كطريقة دفع في فروعنا، ولا تُستبدل نقدًا. امسح الرمز لمعرفة الرصيد.</div>
        </div>
    @endforeach
</div>
@if (! $forPdf && request()->boolean('autoprint'))
    <script>addEventListener('load', () => setTimeout(() => print(), 200));</script>
@endif
</body>
</html>
