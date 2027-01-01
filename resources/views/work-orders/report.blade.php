{{-- تقرير التسليم: ما تم في الأمر، والقطع والخدمات، والصور، وتوقيع العميل بالاستلام، بهوية المنشأة --}}
@php
    $tz = config('app.display_timezone');
    $sec = $s['sections'];
    $in = $order->intake ?? [];
    $thermal = $s['paper'] === '80';
    $photos = $sec['photos'] ? $order->photos->sortBy(fn ($p) => array_search($p->stage, array_keys(\App\Models\WorkOrder::PHOTO_STAGES)))->take(12) : collect();
@endphp
<x-wo-sheet :order="$order" :est="$est" :s="$s" :h="$h" :paper="$s['paper']" :title="__('تقرير التسليم')">
    <div class="wo-sec">
        <table class="wo-t wo-kv">
            <tr><td>{{ __('العميل') }}</td><td>{{ $order->customerLabel() }}@if ($order->phone()) · <span dir="ltr">{{ $order->phone() }}</span>@endif</td></tr>
            <tr><td>{{ \App\Support\WorkOrderPrint::itemLabel($order) }}</td><td>{{ $order->item }}@if ($order->identifier) — <span dir="auto">{{ $order->identifier }}</span>@endif</td></tr>
            @if ($sec['intake'] && isset($in['odometer']))<tr><td>{{ __('العداد عند الاستلام') }}</td><td class="tabular-nums">{{ number_format($in['odometer']) }} {{ __('كم') }}</td></tr>@endif
            @if ($order->technician)<tr><td>{{ $order->isTailoring() ? __('الخياط') : __('الفني') }}</td><td>{{ $order->technician->name }}</td></tr>@endif
            <tr><td>{{ __('الحالة') }}</td><td>{{ \App\Models\WorkOrder::statusLabel($order->status, $order->kind) }}@if ($order->delivered_at) · {{ $order->delivered_at->timezone($tz)->format('Y-m-d H:i') }}@elseif ($order->ready_at) · {{ __('جاهز منذ') }} {{ $order->ready_at->timezone($tz)->format('Y-m-d H:i') }}@endif</td></tr>
            <tr><td>{{ __('طلب العميل') }}</td><td class="whitespace-pre-line">{{ $order->problem }}</td></tr>
        </table>
    </div>
    <div class="wo-sec">
        <div class="wo-h">{{ $order->isTailoring() ? __('ما تم (القص، والبروفة، والتعديلات)') : __('الفحص وما تم إصلاحه') }}</div>
        <div class="wo-soft whitespace-pre-line rounded p-3">{{ $order->report ?: '—' }}</div>
    </div>
    @if ($sec['items'] && $order->items)
        @include('work-orders._sheet-items', ['final' => true])
    @endif
    @if ($photos->isNotEmpty())
        <div class="wo-sec">
            <div class="wo-h">{{ __('الصور') }}</div>
            <div class="grid {{ $thermal ? 'grid-cols-2' : 'grid-cols-4' }} gap-2">
                @foreach ($photos as $ph)
                    <figure class="break-inside-avoid"><img src="{{ route('work-orders.photos.show', [$order, $ph]) }}" alt="{{ $ph->caption ?? __('صورة') }}" class="aspect-square w-full rounded object-cover"><figcaption class="mt-0.5 text-[10px] text-zinc-600">{{ __(\App\Models\WorkOrder::PHOTO_STAGES[$ph->stage] ?? $ph->stage) }}{{ $ph->caption ? ' · '.$ph->caption : '' }}</figcaption></figure>
                @endforeach
            </div>
        </div>
    @endif
    @if ($sec['terms'] && $h['terms'])
        <div class="wo-sec text-xs"><div class="wo-h">{{ __('الشروط') }}</div><ol class="list-decimal space-y-0.5 ps-5">@foreach ($h['terms'] as $t)<li>{{ $t }}</li>@endforeach</ol></div>
    @endif
    @if ($sec['signatures'])
        <p class="wo-sec">{{ __('استلمت :item بحالة جيدة بعد تنفيذ العمل المذكور أعلاه.', ['item' => $order->item]) }}</p>
        <div class="mt-10 grid {{ $thermal ? 'grid-cols-2' : 'grid-cols-3' }} gap-6 text-center text-xs">
            <div class="border-t border-black pt-1">{{ __('توقيع العميل') }}</div>
            <div class="border-t border-black pt-1">{{ __('المسلِّم') }}</div>
            @unless ($thermal)<div class="border-t border-black pt-1">{{ __('التاريخ') }}</div>@endunless
        </div>
    @endif
</x-wo-sheet>
