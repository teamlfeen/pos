@php
    use App\Support\InvoiceView as V;
    $w = $width; $tz = config('app.display_timezone');
    $sar = $est->currency === 'SAR';
    $amt = fn ($v, int $px = 11, bool $bold = false) => ($sar ? V::sar($px, $bold, '#000').' ' : '').V::money($v);
    $paid = (float) $order->paid;
    $due = max(0, round($total, 2));
    $guests = $order->service === 'dine_in' ? (int) $order->guests : 0;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('حساب الطلب رقم :n', ['n' => $order->number]) }}</title>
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
    <div class="c b lg">{{ $est->name }}</div>
    <div class="c">{{ $order->branch->name }}</div>
    <hr>
    <div class="c b lg">{{ __('الحساب') }}</div>
    <div class="c" style="margin-top:3px"><span class="tag">{{ __('ليست فاتورة') }}</span></div>
    <table style="margin-top:4px">
        <tr><td>{{ __('الطلب') }}</td><td class="n"><b>#{{ $order->number }}</b></td></tr>
        <tr><td>{{ __('المكان') }}</td><td style="text-align:left">{{ $order->place() }}@if ($guests) · {{ __(':n أشخاص', ['n' => $guests]) }}@endif</td></tr>
        <tr><td>{{ __('الوقت') }}</td><td class="n">{{ now($tz)->format('Y-m-d H:i') }}</td></tr>
        @php $dl = $order->contact() ?? []; @endphp
        @if ($order->party || ! empty($dl['name']))<tr><td>{{ __('العميل') }}</td><td style="text-align:left">{{ $dl['name'] ?? $order->party->name }}</td></tr>@endif
        @if (! empty($dl['phone']))<tr><td>{{ __('الجوال') }}</td><td class="n">{{ $dl['phone'] }}</td></tr>@endif
        @if (! empty($dl['gift']))<tr><td>{{ __('هدية إلى') }}</td><td style="text-align:left">{{ $dl['gift']['name'] }}@if (! empty($dl['gift']['phone'])) <span dir="ltr">{{ $dl['gift']['phone'] }}</span>@endif</td></tr>@endif
        @if (! empty($dl['address']))<tr><td>{{ __('العنوان') }}</td><td style="text-align:left"><x-na-pin :print="true" /> {{ $dl['address'] }}@if (! empty($dl['landmark'])) — {{ $dl['landmark'] }}@endif</td></tr>@endif
        @if (! empty($dl['time']))<tr><td>{{ __('وقت الاستلام') }}</td><td class="n">{{ $dl['time'] }}</td></tr>@endif
    </table>
    <hr>
    <table>
        @foreach ($lines as $l)
            <tr><td colspan="2" class="b">{{ $l['name'] }}@if ($l['unit_name'] && ! in_array($l['unit_name'], ['حبة', 'pcs'], true)) <span class="sm">({{ $l['unit_name'] }})</span>@endif</td></tr>
            @if ($l['modifiers'])<tr><td colspan="2" class="sm">{{ \App\Services\Modifiers::text($l['modifiers']) }}</td></tr>@endif
            <tr><td>{{ V::qty($l['quantity']) }} × {{ V::money($l['list_price']) }}@if ((float) $l['discount'] > 0) <span class="sm">({{ $l['promotion_name'] ?: __('خصم') }} −{{ V::money($l['discount']) }})</span>@endif</td><td class="n">{!! $amt($l['line_total']) !!}</td></tr>
        @endforeach
    </table>
    <hr>
    <table>
        @if ($vat > 0.004)
            <tr><td>{{ __('قبل الضريبة') }}</td><td class="n">{!! $amt($net) !!}</td></tr>
            <tr><td>{{ __('ضريبة القيمة المضافة') }}</td><td class="n">{!! $amt($vat) !!}</td></tr>
        @endif
        @if ($saving > 0.004)<tr><td>{{ __('وفّرت') }}</td><td class="n">{!! $amt($saving) !!}</td></tr>@endif
        <tr class="grand"><td>{{ $paid > 0.004 ? __('المتبقي') : __('الإجمالي') }}</td><td class="n">{!! $amt($due, 14, true) !!}</td></tr>
        @if ($paid > 0.004)<tr><td class="sm">{{ __('دُفع من الطلب سابقًا') }}</td><td class="n sm">{!! $amt($paid) !!}</td></tr>@endif
        @if ($guests > 1)<tr><td>{{ __('نصيب الشخص (:n)', ['n' => $guests]) }}</td><td class="n">{!! $amt(ceil($due / $guests * 100) / 100) !!}</td></tr>@endif
    </table>
    @if ($pager ?? null)
        <hr>
        {{-- بطاقة الطلب بدل البيجر (TAS-3936): يمسح الزبون الرمز ويضيف الطلب إلى محفظته فيصله إشعار حين يجهز --}}
        <div class="c" data-order-pager>
            <div class="b">{{ __('طلبك رقم') }}</div>
            <div class="b" style="font-size:2.4em;line-height:1.1" dir="ltr">#{{ $pager['number'] }}</div>
            <img src="{{ $pager['qr'] }}" style="width:{{ $w == 58 ? 26 : 30 }}mm;height:{{ $w == 58 ? 26 : 30 }}mm;margin-top:2px" alt="QR">
            <div class="sm">{{ __('امسح الرمز وأضف الطلب إلى محفظة جوالك، ليصلك تنبيه حين يجهز') }}</div>
        </div>
    @endif
    <hr>
    <div class="c sm">{{ $est->vat_number ? __('تُصدر الفاتورة الضريبية عند الدفع.') : __('تُصدر الفاتورة عند الدفع.') }}</div>
    <div class="c b" style="margin-top:4px">{{ $terms['closing'] }}</div>
    @include('partials.print-brand', ['doc' => 'restaurant_bill', 'part' => 'bottom', 'fmt' => $w])
</div>
@include('partials.thermal-page', ['mm' => $w == 58 ? 48 : 72])
@if (request()->boolean('autoprint'))<script>addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()))</script>@endif
</body>
</html>
