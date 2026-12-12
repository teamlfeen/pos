@php
    $tz = config('app.display_timezone');
    $a4 = $format === 'a4';
    $w = $width;
    $signed = $receipt->signed_at !== null;
    $customer = $invoice->buyer_name ?: 'عميل نقدي';
    $phone = $invoice->party?->phone;
    $units = $items->sum(fn ($i) => (float) $i->quantity);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>سند استلام {{ $receipt->number }}</title>
{{-- سند استلام العميل (TAS-2757): يقرّ فيه المستلم باستلام الأصناف سليمة، ويوقّعه ويُختم بختم المنشأة --}}
<style>
    * { box-sizing: border-box; }
    body { margin: 0; font-family: 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #000; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .n { text-align: left; direction: ltr; white-space: nowrap; }
    .mono { direction: ltr; unicode-bidi: embed; }
    .b { font-weight: bold; }
    .c { text-align: center; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { display: inline-block; padding: 8px 14px; border-radius: 999px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; font-size: 13px; cursor: pointer; margin: 0 3px; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    .tag { display: inline-block; border: 1.5px solid #000; border-radius: 6px; padding: 1px 8px; font-weight: bold; }
    .sigimg { max-width: 100%; height: auto; }
@if ($a4)
    @page { size: A4; margin: 10mm; }
    body { background: #f4f4f5; font-size: 12px; line-height: 1.45; color: #18181b; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto 14px; padding: 12mm 13mm; }
    .muted { color: #71717a; }
    .en { color: #a1a1aa; font-size: 9px; direction: ltr; }
    .brand { font-size: 17px; font-weight: bold; }
    .title { font-size: 22px; font-weight: bold; line-height: 1.2; }
    .rule { border-top: 2px solid #18181b; margin: 10px 0 12px; }
    .meta td { border: 1px solid #e4e4e7; padding: 6px 9px; background: #fafafa; }
    .meta .k { font-size: 9.5px; color: #71717a; }
    .meta .v { font-size: 12.5px; font-weight: bold; margin-top: 1px; }
    .items { margin-top: 12px; }
    .items th { background: #f4f4f5; font-size: 10.5px; padding: 6px; text-align: right; border-top: 1px solid #d4d4d8; border-bottom: 2px solid #18181b; }
    .items th.n { text-align: left; }
    .items td { padding: 7px 6px; border-bottom: 1px solid #e4e4e7; }
    .items .sub { color: #71717a; font-size: 9.5px; }
    .items .qty { font-size: 15px; font-weight: bold; }
    .ack { margin-top: 14px; border: 2px solid #18181b; border-radius: 10px; padding: 10px 14px; font-size: 12.5px; }
    .who { margin-top: 12px; }
    .who td { border: 1px solid #d4d4d8; padding: 8px 11px; }
    .who .k { font-size: 10px; color: #71717a; }
    .who .v { font-size: 13px; font-weight: bold; min-height: 18px; }
    .sig { margin-top: 12px; }
    .sig td { border: 1px solid #d4d4d8; padding: 8px 11px; height: 110px; width: 50%; }
    .sig .h { font-weight: bold; font-size: 11px; }
    .foot { border-top: 1px solid #e4e4e7; margin-top: 14px; padding-top: 8px; font-size: 10px; color: #71717a; }
    @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; margin: 0; } }
@else
    @page { size: {{ $w == 58 ? 48 : 72 }}mm 297mm; margin: 0; }
    body { background: #e4e4e7; }
    .r { width: {{ $w == 58 ? 48 : 72 }}mm; margin: 0 auto 8px; background: #fff; padding: 3mm {{ $w == 58 ? 2 : 3 }}mm; font-size: {{ $w == 58 ? 10 : 11.5 }}px; }
    .lg { font-size: 1.35em; }
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
    td { padding: 1px 0; }
    .it td { padding: 3px 0; border-bottom: 1px dotted #a1a1aa; }
    .ack { border: 1.5px solid #000; border-radius: 6px; padding: 4px 6px; margin: 5px 0; }
    .line { margin-top: 30px; border-top: 1px solid #000; padding-top: 2px; font-size: .9em; }
    @media print { body { background: #fff; } .toolbar { display: none; } .r { margin: 0; } }
@endif
</style>
</head>
<body>
<div class="toolbar" dir="{{ \App\Support\Locales::dir() }}">
    <button type="button" class="primary" onclick="window.print()">{{ __('طباعة') }}</button>
    @if ($a4)
        <a href="?format=thermal">{{ __('طباعة حرارية') }}</a>
    @else
        <a href="?format=thermal&amp;width=58">{{ __('58 ملم') }}</a>
        <a href="?format=thermal&amp;width=80">{{ __('80 ملم') }}</a>
        <a href="?format=a4">A4</a>
    @endif
    <a href="{{ $backUrl }}">{{ __('رجوع') }}</a>
</div>

@if ($a4)
    <div class="page">
        @include('partials.print-brand', ['doc' => 'delivery_receipt', 'part' => 'top', 'fmt' => 'a4'])
        <table>
            <tr>
                <td style="width:48%">
                    <div class="brand">{{ $est->name }}</div>
                    <div class="muted">{{ $invoice->branch->name }}@if ($invoice->branch->phone) · <span class="mono">{{ $invoice->branch->phone }}</span>@endif</div>
                    @if ($est->vat_number)<div class="muted">الرقم الضريبي <span class="mono">{{ $est->vat_number }}</span></div>@endif
                </td>
                <td style="width:32%">
                    <div class="title">سند استلام بضاعة</div>
                    <div class="en" style="font-size:11px">Goods Receipt Acknowledgement</div>
                    <div style="margin-top:4px"><span class="tag">{{ $signed ? 'مستلم' : 'بانتظار توقيع المستلم' }}</span></div>
                </td>
                <td style="width:20%;text-align:left"><img src="{{ $barcode }}" style="width:150px;height:38px" alt="{{ $receipt->number }}"><div class="mono" style="font-size:10px;text-align:left">{{ $receipt->number }}</div></td>
            </tr>
        </table>
        <div class="rule"></div>
        <table class="meta">
            <tr>
                <td style="width:22%"><div class="k">رقم السند <span class="en">Receipt No.</span></div><div class="v mono" style="text-align:right">{{ $receipt->number }}</div></td>
                <td style="width:22%"><div class="k">رقم الفاتورة <span class="en">Invoice No.</span></div><div class="v mono" style="text-align:right">{{ $invoice->number }}</div></td>
                <td style="width:20%"><div class="k">تاريخ الفاتورة <span class="en">Date</span></div><div class="v mono" style="text-align:right">{{ $invoice->issued_at->timezone($tz)->format('Y-m-d H:i') }}</div></td>
                <td style="width:36%"><div class="k">العميل <span class="en">Customer</span></div><div class="v">{{ $customer }}@if ($phone) · <span class="mono">{{ $phone }}</span>@endif</div></td>
            </tr>
        </table>
        <table class="items">
            <thead><tr>
                <th style="width:28px">#</th>
                <th>الصنف <span class="en">Item</span></th>
                <th style="width:110px">الرمز <span class="en">SKU</span></th>
                <th style="width:70px">الوحدة <span class="en">Unit</span></th>
                <th class="n" style="width:70px">الكمية <span class="en">Qty</span></th>
            </tr></thead>
            <tbody>
            @foreach ($items as $i => $it)
                <tr>
                    <td class="muted">{{ $i + 1 }}</td>
                    <td>
                        <div class="b">{{ $it->name }}</div>
                        @if ($it->serials)<div class="sub mono" style="text-align:right">SN: {{ implode(' · ', $it->serials) }}</div>@endif
                        @if ($it->hasWarranty())<div class="sub">{{ $it->warrantyText() }}</div>@endif
                    </td>
                    <td class="mono" style="text-align:right">{{ $it->product?->sku }}</td>
                    <td>{{ $it->unit_name }}</td>
                    <td class="n qty">{{ $qty($it->quantity) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div style="margin-top:6px" class="muted">عدد الأصناف {{ $items->count() }} · مجموع الكميات {{ $qty($units) }}</div>
        <div class="ack"><span class="b">إقرار بالاستلام:</span> {{ $ack }}</div>
        <table class="who">
            <tr>
                <td style="width:40%"><div class="k">اسم المستلم <span class="en">Received by</span></div><div class="v">{{ $receipt->recipient_name ?: ' ' }}</div></td>
                <td style="width:22%"><div class="k">رقم الهوية <span class="en">ID No.</span></div><div class="v mono" style="text-align:right">{{ $receipt->recipient_id_number ?: ' ' }}</div></td>
                <td style="width:18%"><div class="k">الجوال <span class="en">Mobile</span></div><div class="v mono" style="text-align:right">{{ $receipt->recipient_phone ?: ' ' }}</div></td>
                <td style="width:20%"><div class="k">تاريخ ووقت الاستلام <span class="en">Received on</span></div><div class="v mono" style="text-align:right">{{ $receipt->signed_at?->timezone($tz)->format('Y-m-d H:i') ?: '....../....../........  ....:....' }}</div></td>
            </tr>
        </table>
        <table class="sig">
            <tr>
                <td><div class="h">توقيع المستلم <span class="en">Recipient signature</span></div>@if ($signature)<img src="{{ $signature }}" class="sigimg" style="max-height:80px" alt="">@endif</td>
                <td><div class="h">ختم المنشأة وتوقيع المسلِّم <span class="en">Stamp &amp; issuer</span></div>@if ($signed && $receipt->signer)<div class="muted" style="margin-top:6px">سلّمها {{ $receipt->signer->name }}</div>@endif</td>
            </tr>
        </table>
        <div class="foot">مرتبط بالفاتورة {{ $invoice->number }} · {{ $invoice->branch->name }} · أصدرها {{ $invoice->user->name }}@if ($receipt->last_printed_at) · طُبع {{ $receipt->last_printed_at->timezone($tz)->format('Y-m-d H:i') }}@endif</div>
        @include('partials.print-brand', ['doc' => 'delivery_receipt', 'part' => 'bottom', 'fmt' => 'a4'])
    </div>
@else
    <div class="r">
        @include('partials.print-brand', ['doc' => 'delivery_receipt', 'part' => 'top', 'fmt' => $w])
        <div class="c b lg">{{ $est->name }}</div>
        <div class="c">{{ $invoice->branch->name }}</div>
        <hr>
        <div class="c b lg">سند استلام بضاعة</div>
        <div class="c" style="margin-top:2px"><span class="tag">{{ $signed ? 'مستلم' : 'بانتظار توقيع المستلم' }}</span></div>
        <table style="margin-top:3px">
            <tr><td>رقم السند</td><td class="n">{{ $receipt->number }}</td></tr>
            <tr><td>الفاتورة</td><td class="n b">{{ $invoice->number }}</td></tr>
            <tr><td>التاريخ</td><td class="n">{{ $invoice->issued_at->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
            <tr><td>العميل</td><td style="text-align:left">{{ $customer }}</td></tr>
        </table>
        <hr>
        <table class="it">
            @foreach ($items as $it)
                <tr>
                    <td><span class="b">{{ $it->name }}</span>@if ($it->serials)<div class="mono" style="font-size:.85em;word-break:break-all;text-align:right">SN: {{ implode(' · ', $it->serials) }}</div>@endif @if ($it->hasWarranty())<div style="font-size:.85em">{{ $it->warrantyText() }}</div>@endif</td>
                    <td class="b" style="text-align:left;white-space:nowrap;font-size:1.2em;padding-inline-start:6px"><span class="mono">{{ $qty($it->quantity) }}</span> <span style="font-weight:normal;font-size:.8em">{{ $it->unit_name }}</span></td>
                </tr>
            @endforeach
        </table>
        <div style="margin-top:3px">عدد الأصناف {{ $items->count() }} · مجموع الكميات {{ $qty($units) }}</div>
        <div class="ack">{{ $ack }}</div>
        <table>
            <tr><td>المستلم</td><td style="text-align:left">{{ $receipt->recipient_name ?: '................................' }}</td></tr>
            <tr><td>الهوية</td><td class="n">{{ $receipt->recipient_id_number ?: '................................' }}</td></tr>
            <tr><td>الجوال</td><td class="n">{{ $receipt->recipient_phone ?: '................................' }}</td></tr>
            <tr><td>وقت الاستلام</td><td class="n">{{ $receipt->signed_at?->timezone($tz)->format('Y-m-d H:i') ?: '......../......../........' }}</td></tr>
        </table>
        @if ($signature)<div class="c" style="margin-top:4px"><img src="{{ $signature }}" class="sigimg" style="max-height:22mm" alt=""></div>@endif
        <div class="line">توقيع المستلم</div>
        <div class="line">ختم المنشأة</div>
        <hr>
        <div class="c"><img src="{{ $barcode }}" style="width:{{ $w - 14 }}mm;height:10mm" alt="{{ $receipt->number }}"></div>
        @include('partials.print-brand', ['doc' => 'delivery_receipt', 'part' => 'bottom', 'fmt' => $w])
    </div>
@endif
@unless ($a4)@include('partials.thermal-page', ['mm' => $w == 58 ? 48 : 72])@endunless
@if (request()->boolean('autoprint'))
    <script>addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()));</script>
@endif
</body>
</html>
