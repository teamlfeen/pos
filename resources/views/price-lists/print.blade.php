@php
    $forPdf ??= false;
    $f = fn ($v) => number_format((float) $v, 2);
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $today = now(config('app.display_timezone'))->toDateString();
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>قائمة أسعار {{ $list->name }} — {{ $est->name }}</title>
<style>
    @unless ($forPdf) @page { size: A4; margin: 12mm; } @endunless
    * { box-sizing: border-box; }
    body { font-family: {!! $forPdf ? 'xbriyaz, dejavusans' : "'IBM Plex Sans Arabic', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #18181b; font-size: 12px; margin: 0; background: {{ $forPdf ? '#fff' : '#f4f4f5' }}; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto; padding: {{ $forPdf ? '0' : '14mm' }}; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: top; }
    .brand { font-size: 20px; font-weight: bold; }
    .muted { color: #71717a; }
    .title { font-size: 18px; font-weight: bold; }
    .box { border: 1px solid #e4e4e7; border-radius: 6px; padding: 8px 10px; }
    .items th { background: #f4f4f5; color: #52525b; font-weight: bold; padding: 7px 6px; border-bottom: 1px solid #d4d4d8; text-align: right; }
    .items td { padding: 6px; border-bottom: 1px solid #e4e4e7; vertical-align: top; }
    .items .cat td { background: #fafafa; font-weight: bold; padding-top: 10px; }
    .num { text-align: left; direction: ltr; white-space: nowrap; }
    .items th.num { text-align: left; }
    .save { color: #047857; }
    .toolbar { max-width: 210mm; margin: 12px auto; text-align: left; }
    .toolbar a, .toolbar button { display: inline-block; margin-inline-start: 6px; padding: 8px 14px; border-radius: 10px; border: 1px solid #d4d4d8; background: #fff; color: #18181b; text-decoration: none; font: inherit; cursor: pointer; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; } }
    @unless ($forPdf)
    @media screen and (max-width: 640px) {
        .page { padding: 16px; }
        .toolbar { margin-left: 12px; margin-right: 12px; }
        .head > tbody > tr > td { display: block; width: 100% !important; text-align: right !important; margin-bottom: 10px; }
        .items { display: block; overflow-x: auto; }
    }
    @endunless
</style>
</head>
<body>
@unless ($forPdf)
    <div class="toolbar">
        <button type="button" class="primary" onclick="window.print()">طباعة</button>
        <a href="{{ $pdfUrl }}">تحميل PDF</a>
        <a href="{{ $backUrl }}">رجوع</a>
    </div>
@endunless
<div class="page">
    <table class="head">
        <tr>
            <td style="width:60%">
                <div class="brand">{{ $est->name }}</div>
                @if ($est->name_en)<div class="muted">{{ $est->name_en }}</div>@endif
                <div class="muted">{{ collect($est->address ?? [])->filter()->implode('، ') }}</div>
                @if ($est->vat_number)<div style="margin-top:4px">الرقم الضريبي: <b>{{ $est->vat_number }}</b>@if ($est->cr_number) · السجل التجاري: {{ $est->cr_number }}@endif</div>@endif
            </td>
            <td style="text-align:left">
                <div class="title">قائمة أسعار</div>
                <div style="font-size:14px;font-weight:bold;margin-top:2px">{{ $list->name }}</div>
                <div class="muted" style="margin-top:4px">بتاريخ <span dir="ltr">{{ $today }}</span>@if ($list->ends_on) · سارية حتى <span dir="ltr">{{ $list->ends_on->toDateString() }}</span>@endif</div>
            </td>
        </tr>
    </table>

    @if ($party)
        <div class="box" style="margin-top:12px">
            <span class="muted">إلى:</span> <b>{{ $party->name }}</b>
            @if ($party->vat_number) · الرقم الضريبي: {{ $party->vat_number }}@endif
            @if ($party->phone) · <span dir="ltr">{{ $party->phone }}</span>@endif
        </div>
    @endif

    <table class="items" style="margin-top:12px">
        <thead><tr><th style="width:14%">الرمز</th><th>الصنف</th><th style="width:12%">الوحدة</th><th class="num" style="width:9%">من كمية</th><th class="num" style="width:12%">سعر التجزئة</th><th class="num" style="width:12%">سعرك</th><th class="num" style="width:8%">الفرق</th></tr></thead>
        <tbody>
            @php $cat = null; @endphp
            @forelse ($lines as $l)
                @if ($l['category'] !== $cat)
                    @php $cat = $l['category']; @endphp
                    <tr class="cat"><td colspan="7">{{ $cat }}</td></tr>
                @endif
                <tr>
                    <td class="num" style="text-align:right">{{ $l['sku'] }}</td>
                    <td>{{ $l['name'] }}</td>
                    <td>{{ $l['unit'] }}</td>
                    <td class="num">{{ $q($l['min']) }}</td>
                    <td class="num muted">{{ $f($l['retail']) }}</td>
                    <td class="num"><b>{{ $f($l['price']) }}</b></td>
                    <td class="num {{ $l['pct'] < 0 ? 'save' : 'muted' }}">{{ $l['pct'] ? ($l['pct'] > 0 ? '+' : '').number_format($l['pct'], 1).'%' : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted" style="text-align:center;padding:20px">لا توجد أصناف مسعّرة في هذه القائمة.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="muted" style="margin-top:12px;line-height:1.7">
        الأسعار بالريال السعودي وشاملة ضريبة القيمة المضافة.
        @if (! $list->with_promotions) لا تجتمع مع العروض الترويجية.@endif
        «من كمية» = سعر الوحدة عند شراء هذه الكمية أو أكثر في الفاتورة.
        @if ($list->notes)<div>{{ $list->notes }}</div>@endif
    </div>
</div>
</body>
</html>
