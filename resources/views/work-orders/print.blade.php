{{-- إيصال استلام أمر الشغل: يُسلَّم للعميل عند الاستلام، بهوية المنشأة وأقسام يختارها التاجر (A4 أو A5 أو حراري 80) --}}
@php
    $tz = config('app.display_timezone');
    $sec = $s['sections'];
    $in = $order->intake ?? [];
    $kindLabel = \App\Support\WorkOrderPrint::itemLabel($order);
@endphp
<x-wo-sheet :order="$order" :est="$est" :s="$s" :h="$h" :paper="$s['paper']" :title="$order->isTailoring() ? __('إيصال أمر تفصيل') : __('إيصال استلام')">
    <div class="wo-sec">
        <table class="wo-t wo-kv">
            <tr><td>{{ __('العميل') }}</td><td>{{ $order->customerLabel() }}@if ($order->phone()) · <span dir="ltr">{{ $order->phone() }}</span>@endif</td></tr>
            @if ($order->queue_no)<tr><td>{{ __('رقم الدور') }}</td><td class="text-lg font-bold tabular-nums">{{ $order->queue_no }}</td></tr>@endif
            <tr><td>{{ $kindLabel }}</td><td>{{ $order->item }}@if ($order->identifier) — <span dir="auto">{{ $order->identifier }}</span>@endif</td></tr>
            @if ($sec['intake'])
                @if (isset($in['odometer']))<tr><td>{{ __('العداد') }}</td><td><span class="tabular-nums">{{ number_format($in['odometer']) }}</span> {{ __('كم') }}@isset($in['fuel']) · {{ __('الوقود') }} {{ __(\App\Models\WorkOrder::FUEL[$in['fuel']]) }}@endisset</td></tr>@elseif (isset($in['fuel']))<tr><td>{{ __('الوقود') }}</td><td>{{ __(\App\Models\WorkOrder::FUEL[$in['fuel']]) }}</td></tr>@endif
                @if (! empty($in['accessories']))<tr><td>{{ __('الملحقات') }}</td><td>{{ implode('، ', $in['accessories']) }}</td></tr>@endif
                @if (! empty($in['condition']))<tr><td>{{ __('الحالة') }}</td><td class="whitespace-pre-line">{{ $in['condition'] }}</td></tr>@endif
                @if ($order->isTailoring())
                    @isset($in['pieces'])<tr><td>{{ __('عدد القطع') }}</td><td class="tabular-nums">{{ $in['pieces'] }}</td></tr>@endisset
                    @if (! empty($in['measure']['values']))<tr><td>{{ __('المقاس') }}</td><td>{{ $in['measure']['title'] ?? '' }}@if (! empty($in['measure']['person'])) — {{ $in['measure']['person'] }}@endif
                        <div class="mt-1 grid grid-cols-3 gap-x-3 text-xs">@foreach (\App\Support\Tailoring::ordered($in['measure']['values'], $in['measure']['template'] ?? null, $est) as $k => $v)<span>{{ $k }}: <b class="tabular-nums">{{ \App\Support\Tailoring::cm($v) }}</b></span>@endforeach</div></td></tr>@endif
                    @foreach (\App\Support\Tailoring::ordered($in['style'] ?? [], $in['measure']['template'] ?? null, $est, 'styles') as $k => $v)<tr><td>{{ $k }}</td><td>{{ $v }}</td></tr>@endforeach
                    @if (! empty($in['fabric']))<tr><td>{{ __('القماش') }}</td><td>{{ __(\App\Models\WorkOrder::FABRIC_SOURCES[$in['fabric']['source'] ?? 'shop']) }}@if (! empty($in['fabric']['text'])) · {{ $in['fabric']['text'] }}@endif @if (! empty($in['fabric']['meters'])) · {{ \App\Support\Tailoring::cm($in['fabric']['meters']) }} {{ __('متر') }}@endif</td></tr>@endif
                    @isset($in['fitting_on'])<tr><td>{{ __('موعد البروفة') }}</td><td>{{ $in['fitting_on'] }}</td></tr>@endisset
                @endif
            @endif
            @if ($order->isTailoring())
                @php $paid = round((float) $order->deposits->sum('amount') - (float) $order->deposits->sum('refunded_amount'), 2); @endphp
                @if ($paid > 0)<tr><td>{{ __('العربون') }}</td><td>{{ number_format($paid, 2) }} {{ __('ر.س') }}</td></tr>@endif
            @endif
            <tr><td>{{ __('المطلوب') }}</td><td class="whitespace-pre-line">{{ $order->problem }}</td></tr>
            @if ($sec['items'])
                @foreach ($order->tasks ?? [] as $i => $t)<tr><td>{{ $i === 0 ? __('البنود') : '' }}</td><td><b>{{ __(\App\Models\WorkOrder::TASK_TYPES[$t['type']] ?? '') }}:</b> {{ $t['text'] }}</td></tr>@endforeach
            @endif
            @if ($order->notes)<tr><td>{{ __('ملاحظات الاستلام') }}</td><td class="whitespace-pre-line">{{ $order->notes }}</td></tr>@endif
            @if ($order->estimate)<tr><td>{{ __('التكلفة التقديرية') }}</td><td>{{ number_format((float) $order->estimate, 2) }} {{ __('ر.س') }}</td></tr>@endif
            @if ($order->promised_on)<tr><td>{{ __('موعد التسليم') }}</td><td>{{ $order->promised_on->format('Y-m-d') }}</td></tr>@endif
        </table>
    </div>
    @if ($sec['diagram'] && in_array($order->kind, ['vehicle', 'device'], true) && ! empty($in['damage']))<div class="wo-sec">@include('work-orders._car', ['kind' => $order->kind, 'damage' => $in['damage']])</div>@endif
    <p class="wo-sec text-xs">@if ($order->isTailoring()){{ __('احتفظ بهذا الإيصال للاستلام والبروفة. تُفصَّل القطع حسب المقاسات المذكورة، وأي تعديل بعد البروفة يُتفق عليه.') }}@else{{ __('احتفظ بهذا الإيصال للاستلام. التكلفة التقديرية قابلة للتغيير بعد الفحص، وسنبلغك قبل أي إصلاح إضافي.') }}@endif</p>
    @if ($sec['terms'] && $h['terms'])
        <div class="wo-sec text-xs"><div class="wo-h">{{ __('الشروط') }}</div><ol class="list-decimal space-y-0.5 ps-5">@foreach ($h['terms'] as $t)<li>{{ $t }}</li>@endforeach</ol></div>
    @endif
    @if ($sec['signatures'])
        <div class="mt-10 grid grid-cols-2 gap-6 text-center text-xs"><div class="border-t border-black pt-1">{{ __('توقيع العميل') }}</div><div class="border-t border-black pt-1">{{ __('المستلم') }}: {{ $order->user?->name }}</div></div>
    @endif
</x-wo-sheet>
