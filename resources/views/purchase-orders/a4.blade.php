@php
    $f = fn ($v) => number_format((float) $v, 2);
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $sup = $po->supplier;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>أمر شراء {{ $po->number }} — {{ $est->name }}</title>
<style>
    @unless ($forPdf) @page { size: A4; margin: 12mm; } @endunless
    * { box-sizing: border-box; }
    body { font-family: {!! $forPdf ? 'cairo, dejavusans' : "'SaudiRiyal', 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #18181b; font-size: 12px; margin: 0; background: {{ $forPdf ? '#fff' : '#f4f4f5' }}; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto; padding: {{ $forPdf ? '0' : '14mm' }}; }
    table { width: 100%; border-collapse: collapse; }
    .head td, .parties td { vertical-align: top; }
    .brand { font-size: 20px; font-weight: bold; }
    .muted { color: #71717a; }
    .title { font-size: 18px; font-weight: bold; }
    .box { border: 1px solid #e4e4e7; border-radius: 6px; padding: 8px 10px; }
    .items th { background: #f4f4f5; color: #52525b; font-weight: bold; padding: 7px 6px; border-bottom: 1px solid #d4d4d8; text-align: right; }
    .items td { padding: 7px 6px; border-bottom: 1px solid #e4e4e7; vertical-align: top; }
    .num { text-align: left; direction: ltr; white-space: nowrap; }
    .items th.num { text-align: left; }
    .totals td { padding: 5px 8px; }
    .grand td { font-size: 15px; font-weight: bold; border-top: 2px solid #09090b; }
    .terms { white-space: pre-line; }
    .sign td { padding-top: 28px; }
    .toolbar { max-width: 210mm; margin: 12px auto; text-align: left; }
    .toolbar a, .toolbar button { display: inline-block; margin-inline-start: 6px; padding: 8px 14px; border-radius: 10px; border: 1px solid #d4d4d8; background: #fff; color: #18181b; text-decoration: none; font: inherit; cursor: pointer; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; } }
    @unless ($forPdf)
    @media screen and (max-width: 640px) {
        .page { padding: 16px; }
        .toolbar { margin-left: 12px; margin-right: 12px; }
        .head > tbody > tr > td, .parties > tbody > tr > td { display: block; width: 100% !important; padding: 0 !important; text-align: right !important; margin-bottom: 10px; }
        .items { display: block; overflow-x: auto; }
        .brand { font-size: 17px; }
    }
    @endunless
</style>
@unless ($forPdf)@include('partials.print-fonts')@endunless
</head>
<body>
@unless ($forPdf)
    <div class="toolbar">
        <button type="button" class="primary" onclick="window.print()">{{ __('طباعة') }}</button>
        <a href="{{ $pdfUrl }}">{{ __('تحميل PDF') }}</a>
        @isset($backUrl)<a href="{{ $backUrl }}">{{ __('رجوع') }}</a>@endisset
    </div>
@endunless
<div class="page">
    @include('partials.print-brand', ['doc' => 'purchase_order', 'part' => 'top'])
    <table class="head">
        <tr>
            <td style="width:65%">
                <div class="brand">{{ $est->name }}</div>
                @if ($est->name_en)<div class="muted">{{ $est->name_en }}</div>@endif
                <div class="muted" style="margin-top:4px">{{ $po->branch->name }}@if ($po->branch->phone) · {{ $po->branch->phone }}@endif</div>
                <div class="muted">{{ collect($est->address ?? [])->filter()->implode('، ') }}</div>
                @if ($est->vat_number)<div style="margin-top:4px">الرقم الضريبي: <b>{{ $est->vat_number }}</b>@if ($est->cr_number) · السجل التجاري: {{ $est->cr_number }}@endif</div>@endif
            </td>
            <td style="text-align:left">
                @if ($linkQr)<img src="{{ $linkQr }}" style="width:88px;height:88px" alt="QR">@endif
            </td>
        </tr>
    </table>

    <table style="margin-top:12px">
        <tr>
            <td><div class="title">أمر شراء</div><div class="muted">Purchase Order</div></td>
            <td style="text-align:left"><div style="font-size:15px;font-weight:bold" dir="ltr">{{ $po->number }}</div><div class="muted">بتاريخ <span dir="ltr">{{ $po->order_date->toDateString() }}</span></div></td>
        </tr>
    </table>

    <table class="parties" style="margin-top:10px">
        <tr>
            <td style="width:50%;padding-left:6px">
                <div class="box">
                    <div class="muted">المورد</div>
                    <div style="font-weight:bold;font-size:13px">{{ $sup->name }}</div>
                    @if ($sup->vat_number)<div>الرقم الضريبي: {{ $sup->vat_number }}</div>@endif
                    @if ($sup->cr_number)<div>السجل التجاري: {{ $sup->cr_number }}</div>@endif
                    @if ($po->supplier_branch)<div>الفرع: {{ $po->supplier_branch }}</div>@endif
                    @if ($sup->phone)<div dir="ltr" style="text-align:right">{{ $sup->phone }}</div>@endif
                </div>
            </td>
            <td style="padding-right:6px">
                <div class="box">
                    <div class="muted">التسليم إلى</div>
                    <div style="font-weight:bold;font-size:13px">{{ $po->location->name }} — {{ $po->branch->name }}</div>
                    <div>التسليم المتوقع: <span dir="ltr">{{ $po->expected_on?->toDateString() ?? 'حسب الاتفاق' }}</span></div>
                    @if ($po->payment_terms)<div>شروط الدفع: {{ $po->payment_terms }}</div>@endif
                    @if ($po->supplier_reference)<div>مرجع عرضكم: <span dir="ltr">{{ $po->supplier_reference }}</span></div>@endif
                </div>
            </td>
        </tr>
    </table>

    <table class="items" style="margin-top:12px">
        <thead><tr><th style="width:5%">#</th><th>الصنف</th><th style="width:12%">الوحدة</th><th class="num" style="width:10%">الكمية</th><th class="num" style="width:13%">سعر الوحدة</th><th class="num" style="width:9%">الضريبة</th><th class="num" style="width:14%">الإجمالي</th></tr></thead>
        <tbody>
            @foreach ($po->items as $i)
                <tr>
                    <td class="muted">{{ $loop->iteration }}</td>
                    <td>{{ $i->name }}@if ($i->description)<div class="muted">{{ $i->description }}</div>@endif</td>
                    <td>{{ $i->unit_name }}</td>
                    <td class="num">{{ $q($i->quantity) }}</td>
                    <td class="num">{{ $f($i->unit_cost) }}</td>
                    <td class="num">{{ $q($i->vat_rate) }}%</td>
                    <td class="num"><b>{{ $f($i->line_total) }}</b></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table style="margin-top:8px">
        <tr>
            <td style="width:55%;vertical-align:top">
                @if ($po->notes)<div class="box" style="margin-bottom:8px"><div class="muted">ملاحظات</div><div class="terms">{{ $po->notes }}</div></div>@endif
                @if ($po->terms)<div class="muted">الشروط</div><div class="terms">{{ $po->terms }}</div>@endif
            </td>
            <td style="vertical-align:top">
                <table class="totals">
                    <tr><td class="muted">الإجمالي قبل الضريبة</td><td class="num">{{ $f($po->subtotal) }}</td></tr>
                    <tr><td class="muted">ضريبة القيمة المضافة</td><td class="num">{{ $f($po->vat) }}</td></tr>
                    <tr class="grand"><td>الإجمالي ({{ $forPdf ? 'ر.س' : "\u{20C1}" }})</td><td class="num">{{ $f($po->total) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="sign" style="margin-top:16px">
        <tr>
            <td style="width:50%">أُعدّ بواسطة: {{ $po->user->name }}<div class="muted" style="margin-top:22px">التوقيع: ....................</div></td>
            <td>اعتماد المورد<div class="muted" style="margin-top:22px">الاسم والتوقيع والختم: ....................</div></td>
        </tr>
    </table>
    <div class="muted" style="margin-top:14px">يرجى ذكر رقم أمر الشراء <b dir="ltr">{{ $po->number }}</b> في الفاتورة ومستند التسليم.</div>
    @include('partials.print-brand', ['doc' => 'purchase_order', 'part' => 'bottom'])
</div>
@if (! empty($public) && ! $forPdf)<x-made-with-lfeen :est="$est" plain />@endif
</body>
</html>
