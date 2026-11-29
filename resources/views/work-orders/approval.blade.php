{{-- ورقة موافقة أمر الشغل (A4): بيانات العميل والجهاز، والبنود، وشروط المركز، وخانة توقيع العميل --}}
@php $tz = config('app.display_timezone'); $types = \App\Models\WorkOrder::TASK_TYPES; @endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $order->number }} — موافقة العميل</title>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    <style>@page { size: A4; margin: 14mm; } body { background: #fff; color: #000; }</style>
</head>
<body class="mx-auto max-w-3xl p-6 font-sans text-sm leading-relaxed" onload="window.print()">
    <div class="flex items-start justify-between gap-4 border-b-2 border-black pb-3">
        <div><div class="text-lg font-bold">{{ $est->name }}</div><div>{{ $order->branch->name }}</div></div>
        <div class="text-start"><div class="text-xl font-bold">ورقة موافقة على العمل</div><div class="text-xs">Work authorization</div><div class="mt-1 font-bold" dir="ltr">{{ $order->number }}</div></div>
    </div>

    <table class="mt-4 w-full border-collapse [&_td]:border [&_td]:border-black/40 [&_td]:px-2 [&_td]:py-1.5 [&_td:nth-child(odd)]:w-32 [&_td:nth-child(odd)]:bg-black/5 [&_td:nth-child(odd)]:font-semibold">
        <tr><td>العميل</td><td>{{ $order->customerLabel() }}</td><td>الجوال</td><td dir="ltr" class="text-end">{{ $order->phone() ?? '—' }}</td></tr>
        <tr><td>{{ $order->kind === 'vehicle' ? 'المركبة' : ($order->kind === 'device' ? 'الجهاز' : 'الجهاز / المركبة') }}</td><td>{{ $order->item }}</td><td>{{ $order->identifierLabel() }}</td><td dir="auto">{{ $order->identifier ?? '—' }}</td></tr>
        @php $in = $order->intake ?? []; @endphp
        @if ($order->kind === 'vehicle')<tr><td>العداد</td><td class="tabular-nums">{{ isset($in['odometer']) ? number_format($in['odometer']).' كم' : '—' }}</td><td>الوقود</td><td>{{ isset($in['fuel']) ? \App\Models\WorkOrder::FUEL[$in['fuel']] : '—' }}</td></tr>@endif
        @if (! empty($in['accessories']))<tr><td>الملحقات المستلمة</td><td colspan="3">{{ implode('، ', $in['accessories']) }}</td></tr>@endif
        @if (! empty($in['condition']))<tr><td>الحالة عند الاستلام</td><td colspan="3" class="whitespace-pre-line">{{ $in['condition'] }}</td></tr>@endif
        <tr><td>تاريخ الاستلام</td><td>{{ $order->created_at->timezone($tz)->format('Y-m-d H:i') }}</td><td>موعد التسليم</td><td>{{ $order->promised_on?->format('Y-m-d') ?? '—' }}</td></tr>
        <tr><td>طلب العميل</td><td colspan="3" class="whitespace-pre-line">{{ $order->problem }}</td></tr>
    </table>

    <div class="mt-4 font-bold">البنود المطلوبة</div>
    <table class="mt-1 w-full border-collapse [&_td]:border [&_td]:border-black/40 [&_td]:px-2 [&_td]:py-1.5 [&_th]:border [&_th]:border-black/40 [&_th]:bg-black/5 [&_th]:px-2 [&_th]:py-1.5 [&_th]:text-start">
        <thead><tr><th class="w-10">#</th><th class="w-24">النوع</th><th>الشرح</th></tr></thead>
        <tbody>
            @forelse ($order->tasks ?? [] as $i => $t)
                <tr><td class="tabular-nums">{{ $i + 1 }}</td><td>{{ $types[$t['type']] ?? '' }}</td><td class="whitespace-pre-line">{{ $t['text'] }}</td></tr>
            @empty
                <tr><td>1</td><td>—</td><td class="whitespace-pre-line">{{ $order->problem }}</td></tr>
            @endforelse
        </tbody>
    </table>
    @if ($order->kind === 'vehicle')
        <div class="mt-4 font-bold">حالة المركبة عند الاستلام</div>
        <div class="mt-1 [&_figure]:break-inside-avoid">@include('work-orders._car', ['damage' => $in['damage'] ?? []])</div>
    @endif
    @if ($order->items)
        @php $prods = \App\Models\Product::with('units')->whereIn('id', array_column($order->items, 'product_id'))->get()->keyBy('id'); @endphp
        <div class="mt-4 font-bold">القطع والخدمات (تقديرية)</div>
        <table class="mt-1 w-full border-collapse [&_td]:border [&_td]:border-black/40 [&_td]:px-2 [&_td]:py-1 [&_th]:border [&_th]:border-black/40 [&_th]:bg-black/5 [&_th]:px-2 [&_th]:py-1 [&_th]:text-start">
            <thead><tr><th>الصنف أو الخدمة</th><th class="w-20">الكمية</th><th class="w-24">السعر</th><th class="w-28">الإجمالي</th></tr></thead>
            <tbody>
                @foreach ($order->items as $i)
                    @php $pp = $prods[$i['product_id']] ?? null; $price = (float) ($i['price'] ?? ($pp ? $pp->salePrice($pp->units->firstWhere('id', $i['unit_id'] ?? null)) : 0)); @endphp
                    <tr><td>{{ $pp?->name }}</td><td class="tabular-nums">{{ (float) $i['quantity'] }}</td><td class="tabular-nums">{{ number_format($price, 2) }}</td><td class="tabular-nums">{{ number_format(max(0, $price * $i['quantity'] - ($i['discount'] ?? 0)), 2) }}</td></tr>
                @endforeach
                <tr><td colspan="3" class="font-bold">الإجمالي التقريبي</td><td class="font-bold tabular-nums">{{ number_format($order->itemsTotal(), 2) }}</td></tr>
            </tbody>
        </table>
    @endif
    @if ($order->estimate)<div class="mt-2">التكلفة التقديرية: <b class="tabular-nums">{{ number_format((float) $order->estimate, 2) }}</b> ر.س (قبل الفحص النهائي)</div>@endif
    @if ($order->notes)<div class="mt-2"><b>ملاحظات الاستلام:</b> <span class="whitespace-pre-line">{{ $order->notes }}</span></div>@endif

    <div class="mt-5 font-bold">شروط المركز</div>
    <ol class="mt-1 list-decimal space-y-1 ps-5">@foreach ($terms as $t)<li>{{ $t }}</li>@endforeach</ol>

    <p class="mt-5">أقرّ أنا الموقّع أدناه بأني اطلعت على البنود والشروط أعلاه، وأوافق على تنفيذ العمل.</p>
    <div class="mt-10 grid grid-cols-3 gap-8 text-center text-xs">
        <div><div class="h-6 font-semibold">{{ $order->approved_name }}</div><div class="border-t border-black pt-1">اسم العميل</div></div>
        <div><div class="h-6"></div><div class="border-t border-black pt-1">توقيع العميل</div></div>
        <div><div class="h-6">{{ $order->approved_at?->timezone($tz)->format('Y-m-d') }}</div><div class="border-t border-black pt-1">التاريخ</div></div>
    </div>
    <div class="mt-10 flex items-end justify-between gap-4 text-xs">
        <div class="w-48 border-t border-black pt-1 text-center">المستلم: {{ $order->user->name }}</div>
        <div>{!! \App\Support\Barcode::code128Svg($order->number) !!}</div>
    </div>
</body>
</html>
