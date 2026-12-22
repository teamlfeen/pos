{{-- ملصق الشحنة (100×150 مم) حين لا تُرجع الشركة ملفها: المرسل والمستلم ورقم البوليصة بباركود، والمبلغ المطلوب تحصيله --}}
@php
    $b = $order->branch;
    $from = \App\Models\Branch::addressLine($b->sellerAddress());
    $cod = $order->dueOnDelivery();
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    @include('partials.print-fonts')
    <title>{{ $order->awb }}</title>
    <style>
        @page { size: 100mm 150mm; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #fff; color: #000; font-family: "Cairo", system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif; font-size: 9pt; }
        .l { width: 100mm; height: 150mm; padding: 4mm; display: flex; flex-direction: column; gap: 2mm; overflow: hidden; }
        .box { border: .4mm solid #000; border-radius: 1.5mm; padding: 2mm 3mm; flex-shrink: 0; }
        .h { display: flex; justify-content: space-between; align-items: center; gap: 3mm; }
        .carrier { font-size: 14pt; font-weight: 800; }
        .k { font-size: 7.5pt; color: #333; }
        .v { font-size: 10.5pt; font-weight: 700; }
        .big { font-size: 12pt; font-weight: 800; }
        .bc { text-align: center; }
        .bc svg { width: 100%; height: 15mm; display: block; }
        .awb { font-size: 13pt; font-weight: 800; letter-spacing: .5mm; direction: ltr; }
        @media screen { body { background: #e2e8f0; padding: 12px; } .l { background: #fff; margin: auto; box-shadow: 0 1px 4px rgba(0,0,0,.2); } }
    </style>
</head>
<body @unless ($preview ?? false) onload="window.print()" @endunless>
    <div class="l">
        <div class="h"><span class="carrier">{{ $order->carrier_name }}</span><span class="k" dir="ltr">{{ $order->shipped_at?->timezone(config('app.display_timezone'))->format('Y-m-d') }}</span></div>
        <div class="box bc">
            {!! \App\Support\Barcode::code128Svg($order->awb, 60, 1.6) !!}
            <div class="awb">{{ $order->awb }}</div>
        </div>
        <div class="box">
            <div class="k">{{ __('المستلم') }}</div>
            <div class="big">{{ $order->customer_name }}</div>
            <div class="v" dir="ltr" style="text-align:right">{{ $order->customer_phone }}</div>
            <div class="v">{{ $order->city }}</div>
            <div><x-na-pin :print="true" /> {{ $order->address }}</div>
        </div>
        <div class="box">
            <div class="k">{{ __('المرسل') }}</div>
            <div class="v">{{ $b->establishment->displayName() }} — {{ $b->name }}</div>
            @if ($order->store->phone)<div dir="ltr" style="text-align:right">{{ $order->store->phone }}</div>@endif
            @if ($from)<div>{{ $from }}</div>@endif
        </div>
        <div class="box h" style="align-items:flex-start">
            <div><div class="k">{{ __('رقم الطلب') }}</div><div class="v" dir="ltr">{{ $order->number }}</div>
                <div class="k" style="margin-top:1.5mm">{{ __('القطع والوزن') }}</div><div class="v">{{ rtrim(rtrim(number_format((float) $order->items->sum('quantity'), 3), '0'), '.') }} {{ __('قطعة') }}@if ($order->weight) · {{ rtrim(rtrim(number_format($order->weight, 3), '0'), '.') }} {{ __('كجم') }}@endif</div></div>
            <div style="text-align:left"><div class="k">{{ $cod > 0 ? __('التحصيل عند الاستلام') : __('مدفوع') }}</div><div class="big">{{ $cod > 0 ? number_format($cod, 2).' '.__('ر.س') : '—' }}</div></div>
        </div>
    </div>
</body>
</html>
