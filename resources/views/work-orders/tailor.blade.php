{{-- بطاقة الخياط: رقم الأمر والقطعة والمقاسات بخط كبير، والتفصيلات والقماش والبروفة والتسليم، بلا أسعار ولا جوال العميل (A5/حراري) --}}
@php $in = $order->intake ?? []; $m = $in['measure'] ?? []; $fab = $in['fabric'] ?? []; @endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $order->number }}</title>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    <style>@page { size: auto; margin: 8mm; } body { background: #fff; color: #000; }</style>
</head>
<body class="mx-auto max-w-md p-4 font-sans text-sm" @unless (request()->has('tpl')) onload="window.print()" @endunless>
    <div class="flex items-start justify-between gap-3 border-b-2 border-black pb-2">
        <div><div class="text-xs">بطاقة الخياط · {{ $est->name }}</div><div class="text-2xl font-bold" dir="ltr">{{ $order->number }}</div></div>
        <div class="text-end"><div class="text-lg font-bold">{{ $order->item }}</div>@isset($in['pieces'])<div>عدد القطع: <b class="tabular-nums">{{ $in['pieces'] }}</b></div>@endisset</div>
    </div>
    <div class="mt-2 flex flex-wrap justify-between gap-2">
        <div>العميل: <b>{{ $order->customerLabel() }}</b>@if (! empty($m['person'])) — {{ $m['person'] }}@endif</div>
        @if ($order->technician)<div>الخياط: <b>{{ $order->technician->name }}</b></div>@endif
    </div>
    <div class="mt-3 font-bold">{{ $m['title'] ?? 'المقاس' }} <span class="text-xs font-normal">(سم)</span></div>
    @if (! empty($m['values']))
        <div class="mt-1 grid grid-cols-3 gap-1.5">
            @foreach (\App\Support\Tailoring::ordered($m['values'], $m['template'] ?? null, $est) as $k => $v)
                <div class="rounded border border-black px-1 py-1 text-center"><div class="text-xs">{{ $k }}</div><div class="text-xl font-bold tabular-nums">{{ \App\Support\Tailoring::cm($v) }}</div></div>
            @endforeach
        </div>
    @else
        <p class="mt-1">لم يُسجَّل المقاس.</p>
    @endif
    @if (! empty($m['notes']))<p class="mt-2"><b>ملاحظات المقاس:</b> {{ $m['notes'] }}</p>@endif
    <table class="mt-3 w-full border-collapse [&_td]:border-b [&_td]:border-dashed [&_td]:border-black/40 [&_td]:py-1.5 [&_td:first-child]:w-28 [&_td:first-child]:font-semibold">
        @foreach (\App\Support\Tailoring::ordered($in['style'] ?? [], $m['template'] ?? null, $est, 'styles') as $k => $v)<tr><td>{{ $k }}</td><td class="text-base font-bold">{{ $v }}</td></tr>@endforeach
        @if (! empty($in['style_notes']))<tr><td>تفصيلات أخرى</td><td class="whitespace-pre-line">{{ $in['style_notes'] }}</td></tr>@endif
        @if ($fab)<tr><td>القماش</td><td>{{ \App\Models\WorkOrder::FABRIC_SOURCES[$fab['source'] ?? 'shop'] }}@if (! empty($fab['text'])) · {{ $fab['text'] }}@endif @if (! empty($fab['meters'])) · {{ \App\Support\Tailoring::cm($fab['meters']) }} متر@endif</td></tr>@endif
        @if ($order->problem)<tr><td>الطلب</td><td class="whitespace-pre-line">{{ $order->problem }}</td></tr>@endif
        @isset($in['fitting_on'])<tr><td>البروفة</td><td class="font-bold">{{ $in['fitting_on'] }}</td></tr>@endisset
        @if ($order->promised_on)<tr><td>التسليم</td><td class="font-bold">{{ $order->promised_on->format('Y-m-d') }}</td></tr>@endif
    </table>
    <div class="mt-4 flex justify-center">{!! \App\Support\Barcode::code128Svg($order->number) !!}</div>
</body>
</html>
