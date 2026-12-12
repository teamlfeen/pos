@php $f = fn ($v) => number_format((float) $v, 2); $rtl = \App\Support\Locales::dir() === 'rtl'; $end = $rtl ? 'left' : 'right'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<style>
    body { font-family: cairo, dejavusans; font-size: 9pt; color: #000; direction: {{ $rtl ? 'rtl' : 'ltr' }}; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1px 0; vertical-align: top; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    .lg { font-size: 13pt; }
    .m { color: #444; font-size: 8pt; }
    .n { text-align: {{ $end }}; white-space: nowrap; }
    .hr { border-top: 1px dashed #000; margin: 4px 0; }
</style>
</head>
<body>
    <div class="c b lg">{{ $brand }}</div>
    <div class="c">{{ $branchName }}</div>
    @if ($address)<div class="c m">{{ $address }}</div>@endif
    @if ($vatNumber)<div class="c m">{{ __('الرقم الضريبي') }}: {{ $vatNumber }}</div>@endif
    <div class="hr"></div>
    <div class="c b">{{ __('إيصال طلب') }}</div>
    <table>
        <tr><td>{{ __('رقم الطلب') }}</td><td class="n b">{{ $number ? '#'.$number : '—' }}</td></tr>
        <tr><td>{{ __('مرجع الطلب') }}</td><td class="n"><span dir="ltr">{{ $ref }}</span></td></tr>
        <tr><td>{{ __('الحالة') }}</td><td class="n">{{ $stateLabel }}</td></tr>
        <tr><td>{{ __('طريقة الاستلام') }}</td><td class="n">{{ $method }}</td></tr>
        <tr><td>{{ __('الموعد') }}</td><td class="n">{{ $at ?: __('في أقرب وقت') }}</td></tr>
        <tr><td>{{ __('وقت الطلب') }}</td><td class="n"><span dir="ltr">{{ $placed->format('Y-m-d H:i') }}</span></td></tr>
        @if ($table)<tr><td>{{ __('الطاولة') }}</td><td class="n">{{ $table }}</td></tr>@endif
        @if ($guests)<tr><td>{{ __('عدد الأشخاص') }}</td><td class="n">{{ $guests }}</td></tr>@endif
        @foreach ($details as $label => $value)<tr><td>{{ $label }}</td><td class="n" style="white-space:normal">{{ $value }}</td></tr>@endforeach
    </table>
    <div class="hr"></div>
    <table>
        @foreach ($lines as $l)
            <tr><td><span class="b">{{ +$l['quantity'] }} × {{ $l['name'] }}</span>
                @if ($l['mods'])<br><span class="m">{{ $l['mods'] }}</span>@endif
                @if ($l['note'])<br><span class="m">{{ __('ملاحظة') }}: {{ $l['note'] }}</span>@endif</td>
                <td class="n">{{ $f($l['total']) }}</td></tr>
        @endforeach
    </table>
    <div class="hr"></div>
    <table>
        <tr><td>{{ __('مجموع الأصناف') }}</td><td class="n">{{ $f($subtotal) }}</td></tr>
        @if ($fee > 0)<tr><td>{{ __('رسوم التوصيل') }}</td><td class="n">{{ $f($fee) }}</td></tr>@endif
        @if ($vat > 0)<tr><td class="m">{{ __('ضريبة القيمة المضافة (مشمولة)') }}</td><td class="n m">{{ $f($vat) }}</td></tr>@endif
        <tr><td class="b lg">{{ __('الإجمالي') }}</td><td class="n b lg">{{ $f($total) }} {{ __('ر.س') }}</td></tr>
    </table>
    @if ($gift || $notes)
        <div class="hr"></div>
        @if ($gift)<div>{{ $gift }}</div>@endif
        @if ($notes)<div>{{ __('ملاحظة الطلب') }}: {{ $notes }}</div>@endif
    @endif
    <div class="hr"></div>
    <div class="c"><img src="{{ $qr }}" width="110" height="110" alt=""></div>
    <div class="c m">{{ __('امسح الرمز لمتابعة الطلب.') }}</div>
    <div class="c m">{{ $brand }}</div>
    @if ($phone)<div class="c m">{{ $phone }}</div>@endif
    <div class="c m">{{ ($paidLabel ?? null) ? __('هذا إيصال طلب وليس فاتورة ضريبية. تصدر الفاتورة الضريبية عند تأكيد المطعم للطلب.') : __('هذا إيصال طلب وليس فاتورة ضريبية. تصدر الفاتورة الضريبية عند الدفع.') }}</div>
</body>
</html>
