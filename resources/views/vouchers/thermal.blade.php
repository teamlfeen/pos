@php
    use App\Models\CashMovement;
    $tz = config('app.display_timezone');
    $f = fn ($x) => number_format((float) $x, 2);
    $w = $width;
    $in = $v->direction === 'in';
    $allocs = collect($v->allocations ?? []);
    $onAccount = round((float) $v->amount - $allocs->sum('applied'), 2);
    $publicUrl = $v->voucherPublicUrl();
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $v->voucher_number }}</title>
<style>
    @page { size: {{ $w == 58 ? 48 : 72 }}mm 297mm; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #e4e4e7; font-family: 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #000; }
    .r { width: {{ $w == 58 ? 48 : 72 }}mm; margin: 0 auto; background: #fff; padding: 3mm {{ $w == 58 ? 2 : 3 }}mm; font-size: {{ $w == 58 ? 10 : 11.5 }}px; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    .lg { font-size: 1.35em; }
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1px 0; vertical-align: top; }
    .n { text-align: left; direction: ltr; white-space: nowrap; }
    .box { border: 2px solid #000; padding: 4px; margin: 5px 0; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { display: inline-block; padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    @media print { body { background: #fff; } .toolbar { display: none; } }
</style>
</head>
<body>
<div class="toolbar" dir="{{ \App\Support\Locales::dir() }}">
    <button type="button" onclick="window.print()">{{ __('طباعة') }}</button>
    <a href="?format=thermal&width=58">58 {{ __('ملم') }}</a><a href="?format=thermal&width=80">80 {{ __('ملم') }}</a>
    <a href="{{ $links['a4'] }}">A4</a>
</div>
<div class="r">
    @include('partials.print-brand', ['doc' => 'voucher', 'part' => 'top', 'fmt' => $width])
    <div class="c b lg">{{ $est->name }}</div>
    <div class="c">{{ $v->cashRegister?->branch?->name }}</div>
    @if ($est->vat_number)<div class="c">{{ __('الرقم الضريبي:') }} {{ $est->vat_number }}</div>@endif
    <hr>
    <div class="c b lg">{{ __($v->voucherTitle()) }}@if ($v->isCancelled()) — {{ __('ملغي') }}@endif</div>
    <table>
        <tr><td>{{ __('الرقم') }}</td><td class="n b">{{ $v->voucher_number }}</td></tr>
        <tr><td>{{ __('التاريخ') }}</td><td class="n">{{ $v->created_at->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
        <tr><td>{{ $in ? __('العميل') : __('المورد') }}</td><td style="text-align:left">{{ $party->name }}</td></tr>
        @if ($party->phone)<tr><td>{{ __('الجوال') }}</td><td class="n">{{ $party->phone }}</td></tr>@endif
        <tr><td>{{ __('الطريقة') }}</td><td style="text-align:left">{{ __($v->methodLabel()) }}{{ $v->terminal ? ' · TID '.$v->terminal->terminal_id : '' }}{{ $v->method === 'transfer' ? ' · '.$v->financialAccount?->name : '' }}</td></tr>
        @if ($v->cheque)
            <tr><td>{{ __('رقم الشيك') }}</td><td class="n">{{ $v->cheque->number }}</td></tr>
            <tr><td>{{ __('البنك') }}</td><td style="text-align:left">{{ $v->cheque->bank_name }}</td></tr>
            <tr><td>{{ __('الاستحقاق') }}</td><td class="n">{{ $v->cheque->due_date->format('Y-m-d') }}</td></tr>
        @elseif ($v->reference)<tr><td>{{ __('المرجع') }}</td><td class="n">{{ $v->reference }}</td></tr>@endif
    </table>
    <div class="box c"><div>{{ $in ? __('المبلغ المستلم') : __('المبلغ المصروف') }}</div><div class="b lg n" style="text-align:center">{{ $f($v->amount) }} SAR</div><div style="font-size:.9em">{{ \App\Support\Tafqeet::sar((float) $v->amount) }}</div></div>
    @if ($allocs->isNotEmpty())
        <div class="b">{{ __('سداد الفواتير:') }}</div>
        <table>
            @foreach ($allocs as $a)
                <tr><td class="n" style="text-align:right">{{ $a['number'] }}</td><td class="n">{{ $f($a['applied']) }}</td></tr>
            @endforeach
            @if ($onAccount > 0.004)<tr><td>{{ __('على الحساب') }}</td><td class="n">{{ $f($onAccount) }}</td></tr>@endif
        </table>
        <hr>
    @endif
    @if ($v->isCancelled())<div class="c b">{{ __('أُلغي:') }} {{ $v->cancel_reason }}</div><hr>@endif
    <table><tr><td>{{ $in ? __('المستلم') : __('أمين الصندوق') }}</td><td style="text-align:left">{{ $v->user?->name }}</td></tr></table>
    <div style="margin-top:14px">{{ __('التوقيع:') }} ....................</div>
    @if ($publicUrl)
        <div class="c" style="margin-top:6px"><img src="{{ \App\Support\Barcode::qrDataUri($publicUrl, 140) }}" style="width:28mm;height:28mm" alt="QR"><div style="font-size:.85em">{{ __('امسح لعرض السند') }}</div></div>
    @endif
    <div class="c" style="margin-top:4px"><img src="{{ \App\Support\Barcode::code128DataUri($v->voucher_number, 34) }}" style="max-width:100%;height:34px" alt="{{ $v->voucher_number }}"></div>
    @include('partials.print-brand', ['doc' => 'voucher', 'part' => 'bottom', 'fmt' => $width])
</div>
@include('partials.thermal-page', ['mm' => $w == 58 ? 48 : 72])
</body>
</html>
