{{-- ورقة موافقة أمر الشغل (A4 أو A5): بيانات العميل والجهاز، والبنود، وشروط المركز، وخانة توقيع العميل، بهوية المنشأة --}}
@php
    $tz = config('app.display_timezone');
    $types = \App\Models\WorkOrder::TASK_TYPES;
    $sec = $s['sections'];
    $in = $order->intake ?? [];
    $paper = $s['paper'] === '80' ? 'a4' : $s['paper'];
@endphp
<x-wo-sheet :order="$order" :est="$est" :s="$s" :h="$h" :paper="$paper" :title="__('موافقة على العمل')">
    <div class="wo-sec">
        <table class="wo-t wo-kv">
            <tr><td>{{ __('العميل') }}</td><td>{{ $order->customerLabel() }}</td><td>{{ __('الجوال') }}</td><td dir="ltr" class="text-end">{{ $order->phone() ?? '—' }}</td></tr>
            <tr><td>{{ \App\Support\WorkOrderPrint::itemLabel($order) }}</td><td>{{ $order->item }}</td><td>{{ __($order->identifierLabel()) }}</td><td dir="auto">{{ $order->identifier ?? '—' }}</td></tr>
            @if ($sec['intake'])
                @if ($order->kind === 'vehicle')<tr><td>{{ __('العداد') }}</td><td class="tabular-nums">{{ isset($in['odometer']) ? number_format($in['odometer']).' '.__('كم') : '—' }}</td><td>{{ __('الوقود') }}</td><td>{{ isset($in['fuel']) ? __(\App\Models\WorkOrder::FUEL[$in['fuel']]) : '—' }}</td></tr>@endif
                @if (! empty($in['accessories']))<tr><td>{{ __('الملحقات المستلمة') }}</td><td colspan="3">{{ implode('، ', $in['accessories']) }}</td></tr>@endif
                @if (! empty($in['condition']))<tr><td>{{ __('الحالة عند الاستلام') }}</td><td colspan="3" class="whitespace-pre-line">{{ $in['condition'] }}</td></tr>@endif
            @endif
            <tr><td>{{ __('تاريخ الاستلام') }}</td><td>{{ $order->created_at->timezone($tz)->format('Y-m-d H:i') }}</td><td>{{ __('موعد التسليم') }}</td><td>{{ $order->promised_on?->format('Y-m-d') ?? '—' }}</td></tr>
            <tr><td>{{ __('طلب العميل') }}</td><td colspan="3" class="whitespace-pre-line">{{ $order->problem }}</td></tr>
        </table>
    </div>

    @if ($sec['items'])
        <div class="wo-sec">
            <div class="wo-h">{{ __('البنود المطلوبة') }}</div>
            <table class="wo-t">
                <thead><tr><th class="w-10">#</th><th class="w-28">{{ __('النوع') }}</th><th>{{ __('الشرح') }}</th></tr></thead>
                <tbody>
                    @forelse ($order->tasks ?? [] as $i => $t)
                        <tr><td class="tabular-nums">{{ $i + 1 }}</td><td>{{ __($types[$t['type']] ?? '') }}</td><td class="whitespace-pre-line">{{ $t['text'] }}</td></tr>
                    @empty
                        <tr><td>1</td><td>—</td><td class="whitespace-pre-line">{{ $order->problem }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($order->items)
            @include('work-orders._sheet-items')
        @endif
    @endif
    @if ($sec['diagram'] && in_array($order->kind, ['vehicle', 'device'], true))
        <div class="wo-sec"><div class="wo-h">{{ $order->kind === 'vehicle' ? __('حالة المركبة عند الاستلام') : __('حالة الجهاز عند الاستلام') }}</div>@include('work-orders._car', ['kind' => $order->kind, 'damage' => $in['damage'] ?? []])</div>
        @if (! empty($in['checks']))<div class="wo-sec"><div class="wo-h">{{ __('قائمة الفحص') }}</div>@include('work-orders._checks', ['checks' => $in['checks'], 'kind' => $order->kind])</div>@endif
    @endif
    @if ($order->estimate)<div class="wo-sec">{{ __('التكلفة التقديرية') }}: <b class="tabular-nums">{{ number_format((float) $order->estimate, 2) }}</b> {{ __('ر.س') }} ({{ __('قبل الفحص النهائي') }})</div>@endif
    @if ($order->notes)<div class="mt-2"><b>{{ __('ملاحظات الاستلام') }}:</b> <span class="whitespace-pre-line">{{ $order->notes }}</span></div>@endif

    @if ($sec['terms'] && $h['terms'])
        <div class="wo-sec"><div class="wo-h">{{ __('شروط المركز') }}</div><ol class="list-decimal space-y-1 ps-5">@foreach ($h['terms'] as $t)<li>{{ $t }}</li>@endforeach</ol></div>
    @endif

    @if ($sec['signatures'])
        <p class="wo-sec">{{ __('أقرّ أنا الموقّع أدناه بأني اطلعت على البنود والشروط أعلاه، وأوافق على تنفيذ العمل.') }}</p>
        <div class="mt-10 grid grid-cols-3 gap-8 text-center text-xs">
            <div><div class="h-6 font-semibold">{{ $order->approved_name }}</div><div class="border-t border-black pt-1">{{ __('اسم العميل') }}</div></div>
            @php $sig = $order->approved_signature && \Illuminate\Support\Facades\Storage::disk('local')->exists($order->approved_signature) ? base64_encode(\Illuminate\Support\Facades\Storage::disk('local')->get($order->approved_signature)) : null; @endphp
            <div>@if ($sig)<img src="data:image/png;base64,{{ $sig }}" alt="{{ __('توقيع العميل') }}" class="mx-auto -mb-1 h-12">@else<div class="h-6"></div>@endif<div class="border-t border-black pt-1">{{ __('توقيع العميل') }}</div></div>
            <div><div class="h-6">{{ $order->approved_at?->timezone($tz)->format('Y-m-d') }}</div><div class="border-t border-black pt-1">{{ __('التاريخ') }}</div></div>
        </div>
        <div class="mt-8 w-48 border-t border-black pt-1 text-center text-xs">{{ __('المستلم') }}: {{ $order->user?->name }}</div>
    @endif
</x-wo-sheet>
