{{-- ملصق أمر الشغل (58×40 مم): يُلصق على الجهاز أو يُعلَّق بمفتاح السيارة؛ مسح الباركود في البحث يفتح الأمر --}}
@php $tz = config('app.display_timezone'); @endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.print-fonts')
    <meta charset="utf-8">
    <title>{{ $order->number }}</title>
    <style>
        @page { size: 58mm 40mm; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #fff; color: #000; font-family: "Cairo", system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif; }
        .l { width: 58mm; height: 40mm; padding: 1.8mm 2.2mm; display: flex; flex-direction: column; justify-content: space-between; overflow: hidden; }
        .top { display: flex; justify-content: space-between; align-items: baseline; gap: 2mm; font-size: 7.5pt; }
        .num { font-size: 9.5pt; font-weight: 800; direction: ltr; white-space: nowrap; }
        .top > :first-child { min-width: 0; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
        .bc svg { width: 100%; height: 11mm; display: block; }
        .row { font-size: 7.5pt; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .b { font-weight: 700; }
        @media screen { body { background: #e2e8f0; padding: 12px; } .l { background: #fff; margin: auto; box-shadow: 0 1px 4px rgba(0,0,0,.2); } }
    </style>
</head>
<body onload="window.print()">
    <div class="l">
        <div class="top"><span class="b">{{ $est->name }}</span><span class="num">{{ $order->number }}</span></div>
        <div class="bc">{!! \App\Support\Barcode::code128Svg($order->number, 40, 1.2) !!}</div>
        <div class="row"><span class="b">{{ $order->customerLabel() }}</span>@if ($order->phone()) · <span dir="ltr">{{ $order->phone() }}</span>@endif</div>
        <div class="row">{{ $order->item }}@if ($order->identifier) · <span dir="auto">{{ $order->identifier }}</span>@endif</div>
        <div class="top"><span>{{ $order->created_at->timezone($tz)->format('Y-m-d') }}@if ($order->queue_no) · {{ __('الدور') }} {{ $order->queue_no }}@endif</span>@if ($order->promised_on)<span>{{ __('التسليم') }} {{ $order->promised_on->format('m-d') }}</span>@endif</div>
    </div>
</body>
</html>
