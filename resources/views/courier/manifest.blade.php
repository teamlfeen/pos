{{-- كشف التحميل (TAS-3370، المرحلة 3): مفتوح = مسح للتحميل وإخراج شحنة وإرسال، ومرسَل = مسح للاستلام في الوجهة وإغلاق، والطباعة --}}
@php
    $tz = config('app.display_timezone');
    $received = $m->shipments->whereNotNull('pivot.received_at')->count();
@endphp
<x-layouts.app :title="__('الكشف :number', ['number' => $m->number])">
    <x-slot:actions>
        <a href="{{ route('courier.manifests.print', $m) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة كشف التحميل') }}</a>
        @if ($m->status === 'open' && $m->shipments->isNotEmpty())
            <form method="POST" action="{{ route('courier.manifests.dispatch', $m) }}" onsubmit="return confirm(@js(__('إرسال الكشف؟ تصير شحناته «في الطريق» ولا يمكن تعديله بعدها.')))">@csrf<button class="btn btn-primary">{{ __('إرسال الكشف') }}</button></form>
        @elseif ($m->status === 'dispatched')
            <form method="POST" action="{{ route('courier.manifests.close', $m) }}" onsubmit="return confirm(@js(__('إغلاق الكشف؟ ما لم يُمسح منه يُسجَّل أنه لم يصل.')))">@csrf<button class="btn btn-primary">{{ __('إغلاق الكشف') }}</button></form>
        @endif
    </x-slot:actions>
    @include('courier._nav')

    <div class="space-y-4">
        <div class="card">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="text-2xl font-bold tabular-nums" dir="ltr">{{ $m->number }}</div>
                    <div class="text-sm">{{ $m->from->displayName() }} {{ app()->getLocale() === 'ar' ? '←' : '→' }} {{ $m->to->displayName() }}</div>
                    <div class="text-sm text-slate-500">{{ collect([$m->vehicle, $m->driver_name, $m->note])->filter()->implode(' · ') ?: __('بلا مركبة أو سائق') }}</div>
                </div>
                <span class="badge text-sm">{{ $m->statusLabel() }}</span>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                <div><dt class="text-slate-500">{{ __('الشحنات') }}</dt><dd class="text-lg font-bold tabular-nums" data-scan-count>{{ $m->shipments->count() }}</dd></div>
                @if ($m->status !== 'open')<div><dt class="text-slate-500">{{ __('وصلت') }}</dt><dd class="text-lg font-bold tabular-nums" data-scan-received>{{ $received }}</dd></div>@endif
                <div><dt class="text-slate-500">{{ __('فتحه') }}</dt><dd>{{ $m->creator?->name ?? '—' }} · <span dir="ltr">{{ $m->created_at->timezone($tz)->format('m-d H:i') }}</span></dd></div>
                @if ($m->dispatched_at)<div><dt class="text-slate-500">{{ __('أُرسل') }}</dt><dd><span dir="ltr">{{ $m->dispatched_at->timezone($tz)->format('m-d H:i') }}</span></dd></div>@endif
                @if ($m->received_at)<div><dt class="text-slate-500">{{ __('استُلم') }}</dt><dd><span dir="ltr">{{ $m->received_at->timezone($tz)->format('m-d H:i') }}</span></dd></div>@endif
            </dl>
        </div>

        @if ($m->status === 'open')
            @include('courier._scanner', ['url' => route('courier.manifests.load', $m), 'label' => __('امسح القطع لتحميلها'),
                'hint' => __('تُحمَّل الشحنات الموجودة في «:point» فقط. حدّث الصفحة لترى القائمة.', ['point' => $m->from->displayName()])])
        @elseif ($m->status === 'dispatched')
            @include('courier._scanner', ['url' => route('courier.manifests.receive', $m), 'label' => __('امسح القطع عند وصولها'),
                'hint' => __('كل قطعة تُمسح في «:point» تُعلَّم واصلة، وما لم يُمسح يظهر ناقصًا عند الإغلاق.', ['point' => $m->to->displayName()])])
        @endif

        <div class="card !p-0">
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('البوليصة') }}</th><th>{{ __('المستلِم') }}</th><th>{{ __('الوجهة') }}</th><th>{{ __('القطع') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($m->shipments as $s)
                            <tr>
                                <td class="whitespace-nowrap"><a href="{{ route('courier.shipments.show', $s) }}" class="font-semibold tabular-nums hover:underline" dir="ltr">{{ $s->number }}</a></td>
                                <td>{{ $s->receiver_name }}</td>
                                <td>{{ $s->receiver_city }}<div class="text-xs text-slate-500">{{ $s->methodLabel() }}@if ($s->destination) · {{ $s->destination->displayName() }}@endif</div></td>
                                <td class="tabular-nums">{{ $s->pieces_count }}</td>
                                <td class="whitespace-nowrap"><span class="badge">{{ $s->statusLabel() }}</span>
                                    @if ($m->status !== 'open')<div class="text-xs {{ $s->pivot->received_at ? 'text-slate-500' : 'font-semibold text-amber-700 dark:text-amber-300' }}">{{ $s->pivot->received_at ? __('وصلت') : ($m->status === 'received' ? __('لم تصل') : __('لم تُمسح بعد')) }}</div>@endif</td>
                                <td class="text-end">
                                    @if ($m->status === 'open')
                                        <form method="POST" action="{{ route('courier.manifests.unload', [$m, $s]) }}">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5">{{ __('إخراج') }}</button></form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ __('لا شحنات في الكشف بعد. امسح القطع لتحميلها.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-layouts.app>
