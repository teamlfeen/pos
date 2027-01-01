@php $w = $width; @endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('رمز التنبيه للطلب رقم :n', ['n' => $order->number]) }}</title>
<style>
    @page { size: {{ $w == 58 ? 48 : 72 }}mm 297mm; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #e4e4e7; font-family: 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #000; }
    .r { width: {{ $w == 58 ? 48 : 72 }}mm; margin: 0 auto; background: #fff; padding: 1.5mm 3mm 3.5mm; font-size: {{ $w == 58 ? 10.5 : 12 }}px; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    .lg { font-size: 1.35em; }
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1px 0; vertical-align: top; }
    .n { text-align: left; direction: ltr; white-space: nowrap; padding-right: 2mm; }
    .sm { font-size: .85em; }
    .logo { max-width: {{ $w == 58 ? 36 : 48 }}mm; max-height: 18mm; }
    .grand td { font-size: 1.3em; font-weight: bold; border-top: 1px solid #000; padding-top: 4px; }
    .tag { display: inline-block; border: 1.5px solid #000; border-radius: 4px; padding: 1px 8px; font-weight: bold; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { display: inline-block; padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    @media print { body { background: #fff; } .toolbar { display: none; } }
</style>
</head>
<body>
<div class="toolbar" dir="{{ \App\Support\Locales::dir() }}">
    <button type="button" onclick="window.print()">{{ __('طباعة') }}</button>
    <a href="{{ request()->fullUrlWithQuery(['width' => 58, 'autoprint' => 0]) }}">{{ __('58 ملم') }}</a><a href="{{ request()->fullUrlWithQuery(['width' => 80, 'autoprint' => 0]) }}">{{ __('80 ملم') }}</a>
</div>
<div class="r">
    @include('partials.print-brand', ['doc' => 'restaurant_bill', 'part' => 'top', 'fmt' => $w])
    <div class="c b lg">{{ $est->brand_name ?: $est->name }}</div>
    <div class="c">{{ $order->branch->name }} · {{ $order->place() }}</div>
    <hr>
    {{-- بطاقة الطلب بدل البيجر (TAS-3936): يمسح الزبون الرمز ويضيف الطلب إلى محفظته فيصله إشعار حين يجهز --}}
    <div class="c" data-order-pager>
        <div class="b">{{ __('طلبك رقم') }}</div>
        <div class="b" style="font-size:2.4em;line-height:1.1" dir="ltr">#{{ $pager['number'] }}</div>
        <img src="{{ $pager['qr'] }}" style="width:{{ $w == 58 ? 26 : 30 }}mm;height:{{ $w == 58 ? 26 : 30 }}mm;margin-top:2px" alt="QR">
        <div class="sm">{{ __('امسح الرمز وأضف الطلب إلى محفظة جوالك، ليصلك تنبيه حين يجهز') }}</div>
    </div>
    <hr>
    <div class="c sm">{{ __('أبقِ هذه القسيمة معك حتى تستلم طلبك.') }}</div>
</div>
@include('partials.thermal-page', ['mm' => $w == 58 ? 48 : 72])
@if (request()->boolean('autoprint'))<script>addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()))</script>@endif
</body>
</html>
