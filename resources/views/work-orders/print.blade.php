{{-- إيصال استلام أمر الشغل: يُسلَّم للعميل عند استلام الجهاز (يناسب A5 والطابعة الحرارية) --}}
@php $tz = config('app.display_timezone'); @endphp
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
    @include('partials.print-brand', ['doc' => 'work_order', 'part' => 'top'])
    <div class="text-center">
        <div class="text-lg font-bold">{{ $est->name }}</div>
        <div>{{ $order->branch->name }}</div>
        <div class="mt-2 inline-block rounded border border-black px-3 py-1 font-bold">إيصال استلام — أمر شغل</div>
        <div class="mt-1 text-xl font-bold" dir="ltr">{{ $order->number }}</div>
    </div>
    <table class="mt-4 w-full border-collapse [&_td]:border-b [&_td]:border-dashed [&_td]:border-black/40 [&_td]:py-1.5 [&_td:first-child]:w-28 [&_td:first-child]:font-semibold">
        <tr><td>التاريخ</td><td>{{ $order->created_at->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
        <tr><td>العميل</td><td>{{ $order->customerLabel() }}@if ($order->phone()) · <span dir="ltr">{{ $order->phone() }}</span>@endif</td></tr>
        @if ($order->queue_no)<tr><td>رقم الدور</td><td class="text-lg font-bold tabular-nums">{{ $order->queue_no }}</td></tr>@endif
        <tr><td>{{ $order->kind === 'vehicle' ? 'المركبة' : ($order->kind === 'device' ? 'الجهاز' : 'الجهاز / المركبة') }}</td><td>{{ $order->item }}@if ($order->identifier) — <span dir="auto">{{ $order->identifier }}</span>@endif</td></tr>
        @php $in = $order->intake ?? []; @endphp
        @if (isset($in['odometer']))<tr><td>العداد</td><td><span class="tabular-nums">{{ number_format($in['odometer']) }}</span> كم@isset($in['fuel']) · الوقود {{ \App\Models\WorkOrder::FUEL[$in['fuel']] }}@endisset</td></tr>@elseif (isset($in['fuel']))<tr><td>الوقود</td><td>{{ \App\Models\WorkOrder::FUEL[$in['fuel']] }}</td></tr>@endif
        @if (! empty($in['accessories']))<tr><td>الملحقات</td><td>{{ implode('، ', $in['accessories']) }}</td></tr>@endif
        @if (! empty($in['condition']))<tr><td>الحالة</td><td class="whitespace-pre-line">{{ $in['condition'] }}</td></tr>@endif
        <tr><td>المطلوب</td><td class="whitespace-pre-line">{{ $order->problem }}</td></tr>
        @foreach ($order->tasks ?? [] as $i => $t)<tr><td>{{ $i === 0 ? 'البنود' : '' }}</td><td><b>{{ \App\Models\WorkOrder::TASK_TYPES[$t['type']] ?? '' }}:</b> {{ $t['text'] }}</td></tr>@endforeach
        @if ($order->notes)<tr><td>ملاحظات الاستلام</td><td class="whitespace-pre-line">{{ $order->notes }}</td></tr>@endif
        @if ($order->estimate)<tr><td>التكلفة التقديرية</td><td>{{ number_format((float) $order->estimate, 2) }} ر.س</td></tr>@endif
        @if ($order->promised_on)<tr><td>موعد التسليم</td><td>{{ $order->promised_on->format('Y-m-d') }}</td></tr>@endif
    </table>
    @if ($order->kind === 'vehicle' && ! empty($in['damage']))<div class="mt-3">@include('work-orders._car', ['damage' => $in['damage']])</div>@endif
    <div class="mt-4 flex justify-center">{!! \App\Support\Barcode::code128Svg($order->number) !!}</div>
    <p class="mt-4 text-xs leading-relaxed">احتفظ بهذا الإيصال للاستلام. التكلفة التقديرية قابلة للتغيير بعد الفحص، وسنبلغك قبل أي إصلاح إضافي.</p>
    <div class="mt-8 grid grid-cols-2 gap-6 text-center text-xs"><div class="border-t border-black pt-1">توقيع العميل</div><div class="border-t border-black pt-1">المستلم</div></div>
    @include('partials.print-brand', ['doc' => 'work_order', 'part' => 'bottom'])
</body>
</html>
