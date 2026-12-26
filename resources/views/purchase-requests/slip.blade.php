@php
    $tz = config('app.display_timezone');
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $store = \App\Support\BranchBrand::name($req->branch, $est);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('إيصال طلب مسبق') }} {{ $req->number }}</title>
{{-- إيصال الطلب المسبق للعميل (TAS-3661): رقم الطلب والصنف، بلا مبالغ (الكاشير لا يقبض شيئًا) --}}
<style>
    @page { size: 80mm auto; margin: 3mm; }
    * { box-sizing: border-box; }
    body { font-family: 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #000; font-size: 12px; margin: 0; background: #f4f4f5; }
    .slip { background: #fff; width: 74mm; margin: 12px auto; padding: 4mm; }
    .c { text-align: center; }
    .brand { font-size: 15px; font-weight: bold; }
    .title { margin: 6px 0; font-size: 13px; font-weight: bold; border-top: 1px dashed #000; border-bottom: 1px dashed #000; padding: 4px 0; }
    .num { font-size: 22px; font-weight: bold; direction: ltr; letter-spacing: 1px; margin: 4px 0 8px; }
    .row { display: flex; justify-content: space-between; gap: 8px; padding: 2px 0; }
    .row span:first-child { color: #444; }
    table { width: 100%; border-collapse: collapse; margin: 6px 0; }
    td { padding: 3px 0; border-bottom: 1px dotted #999; vertical-align: top; }
    td.q { text-align: left; direction: ltr; white-space: nowrap; padding-inline-start: 6px; }
    .note { margin-top: 8px; font-size: 11px; border-top: 1px dashed #000; padding-top: 6px; }
    .toolbar { text-align: center; margin: 10px; }
    .toolbar button { padding: 8px 16px; border-radius: 10px; border: 1px solid #09090b; background: #09090b; color: #fff; font: inherit; cursor: pointer; }
    @media print { body { background: #fff; } .slip { margin: 0; width: auto; padding: 0; } .toolbar { display: none; } }
</style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="print()">{{ __('طباعة') }}</button></div>
    <div class="slip">
        <div class="c brand">{{ $store }}</div>
        <div class="c">{{ $req->branch->name }}</div>
        <div class="c title">{{ __('إيصال طلب مسبق') }}</div>
        <div class="c">{{ __('رقم الطلب') }}</div>
        <div class="c num">{{ $req->number }}</div>
        <div class="row"><span>{{ __('العميل') }}</span><b>{{ $req->customer_name }}</b></div>
        <div class="row"><span>{{ __('الجوال') }}</span><b dir="ltr">{{ $req->customer_phone }}</b></div>
        <div class="row"><span>{{ __('التاريخ') }}</span><b dir="ltr">{{ $req->created_at->timezone($tz)->format('Y-m-d H:i') }}</b></div>
        @if ($req->needed_by)<div class="row"><span>{{ __('مطلوب قبل') }}</span><b dir="ltr">{{ $req->needed_by->toDateString() }}</b></div>@endif
        <table>
            @foreach ($req->items as $i)
                <tr><td>{{ $i->product?->name }}@if ($i->note)<div style="font-size:10px">{{ $i->note }}</div>@endif</td><td class="q">{{ $qty($i->quantity) }} {{ $i->unit_name }}</td></tr>
            @endforeach
        </table>
        @if ($req->notes)<div>{{ $req->notes }}</div>@endif
        <div class="note">{{ __('نبلغك برسالة عند وصول الصنف. احتفظ برقم الطلب، وأبرزه عند الاستلام.') }}</div>
    </div>
</body>
</html>
