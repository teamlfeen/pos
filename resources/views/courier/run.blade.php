{{-- جولة المندوب (TAS-3370، المرحلة 3): قيد التجهيز = مسح الشحنات لإسنادها ثم الخروج، وخرجت = تسجيل التسليم أو التعذّر لكل
     شحنة ثم الإغلاق بالمبلغ النقدي الذي سلّمه المندوب، وكشف للطباعة --}}
@php
    $tz = config('app.display_timezone');
    $money = fn ($v) => number_format((float) $v, 2);
    $pending = $r->shipments->where('status', 'out_for_delivery')->count();
    $collected = number_format($r->cod_collected, 2, '.', '');
@endphp
<x-layouts.app :title="__('الجولة :number', ['number' => $r->number])">
    <x-slot:actions>
        <a href="{{ route('courier.runs.print', $r) }}" target="_blank" class="btn btn-ghost">{{ __('كشف المندوب') }}</a>
        @if ($r->status === 'open' && $r->shipments->isNotEmpty())
            <form method="POST" action="{{ route('courier.runs.start', $r) }}" onsubmit="return confirm(@js(__('خروج الجولة؟ يصل كل مستلم رسالة برمز التسليم.')))">@csrf<button class="btn btn-primary">{{ __('خروج للتوصيل') }}</button></form>
        @elseif ($r->status === 'out' && ! $pending)
            <button type="button" class="btn btn-primary" onclick='openForm("dlg-close", {cod_handed: @json($collected)})'>{{ __('إغلاق الجولة') }}</button>
        @endif
    </x-slot:actions>
    @include('courier._nav')

    <div class="space-y-4">
        <div class="card">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="text-2xl font-bold tabular-nums" dir="ltr">{{ $r->number }}</div>
                    <div class="text-sm">{{ $r->driver->name }} · {{ $r->point->displayName() }}</div>
                </div>
                <span class="badge text-sm">{{ $r->statusLabel() }}</span>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-5">
                <div><dt class="text-slate-500">{{ __('الشحنات') }}</dt><dd class="text-lg font-bold tabular-nums" data-scan-count>{{ $r->shipments->count() }}</dd></div>
                <div><dt class="text-slate-500">{{ __('سُلِّمت') }}</dt><dd class="text-lg font-bold tabular-nums">{{ $r->shipments->where('status', 'delivered')->count() }}</dd></div>
                <div><dt class="text-slate-500">{{ __('التحصيل المتوقع') }}</dt><dd class="text-lg font-bold tabular-nums">{{ $money($r->status === 'open' ? $r->shipments->sum('cod_amount') : $r->cod_expected) }}</dd></div>
                <div><dt class="text-slate-500">{{ __('المحصّل نقدًا') }}</dt><dd class="text-lg font-bold tabular-nums">{{ $money($r->cod_collected) }}</dd></div>
                @if ($r->status === 'closed')<div><dt class="text-slate-500">{{ __('سلّمه المندوب') }}</dt><dd @class(['text-lg font-bold tabular-nums', 'text-rose-600' => $r->shortage() != 0])>{{ $money($r->cod_handed) }}</dd></div>@endif
            </dl>
            @if ($r->status === 'out' && $pending)<p class="mt-3 text-sm text-slate-500">{{ __('سجّل نتيجة :n شحنة قبل إغلاق الجولة.', ['n' => $pending]) }}</p>@endif
        </div>

        @if ($r->status === 'open')
            @include('courier._scanner', ['url' => route('courier.runs.assign', $r), 'label' => __('امسح الشحنات لإسنادها إلى المندوب'),
                'hint' => __('شحنات التوصيل للباب الموجودة في «:point». حدّث الصفحة لترى القائمة.', ['point' => $r->point->displayName()])])
        @endif

        <div class="card !p-0">
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('البوليصة') }}</th><th>{{ __('المستلِم') }}</th><th>{{ __('العنوان') }}</th><th>{{ __('التحصيل') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($r->shipments as $s)
                            <tr>
                                <td class="whitespace-nowrap"><a href="{{ route('courier.shipments.show', $s) }}" class="font-semibold tabular-nums hover:underline" dir="ltr">{{ $s->number }}</a>
                                    <div class="text-xs text-slate-500">{{ __(':n قطعة', ['n' => $s->pieces_count]) }}</div></td>
                                <td>{{ $s->receiver_name }}<div class="text-xs text-slate-500"><bdi dir="ltr">{{ $s->receiver_phone }}</bdi></div></td>
                                <td>{{ $s->receiver_city }}{{ $s->receiver_district ? '، '.$s->receiver_district : '' }}<div class="text-xs text-slate-500"><span dir="ltr">{{ $s->receiver_national_address }}</span></div></td>
                                <td class="whitespace-nowrap tabular-nums">{{ $s->cod_amount > 0 ? $money($s->cod_amount).' '.$cur : '—' }}
                                    @if ($s->cod_method)<div class="text-xs text-slate-500">{{ __(\App\Courier\Operations::COD_METHODS[$s->cod_method]) }}</div>@endif</td>
                                <td class="whitespace-nowrap"><span @class(['badge', '!bg-slate-900 !text-white dark:!bg-white dark:!text-slate-900' => $s->status === 'delivered'])>{{ $s->statusLabel() }}</span></td>
                                <td class="whitespace-nowrap text-end">
                                    @if ($r->status === 'open')
                                        <form method="POST" action="{{ route('courier.runs.unassign', [$r, $s]) }}">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5">{{ __('إخراج') }}</button></form>
                                    @elseif ($s->status === 'out_for_delivery')
                                        <div class="flex justify-end gap-1.5">
                                            <button type="button" class="btn btn-primary !py-1.5" onclick='deliverShipment({{ json_encode(\App\Courier\Operations::dialog($s, $cur)) }})'>{{ __('تسليم') }}</button>
                                            <button type="button" class="btn btn-ghost !py-1.5" onclick='failShipment({{ json_encode(route('courier.shipments.fail', $s)) }})'>{{ __('تعذّر') }}</button>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ __('لا شحنات في الجولة بعد. امسح الشحنات لإسنادها.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($r->status === 'out')
        @include('courier._deliver')
        <x-form-dialog id="dlg-close" :label="__('إغلاق الجولة')" :title="__('إغلاق الجولة')" :action="route('courier.runs.close', $r)" :submit="__('إغلاق')">
            <div class="sm:col-span-2"><label class="label" for="cl-handed">{{ __('المبلغ النقدي الذي سلّمه المندوب') }}</label>
                <input id="cl-handed" name="cod_handed" type="number" step="0.01" min="0" class="input tabular-nums" dir="ltr" required>
                <p class="mt-1 text-xs text-slate-500">{{ __('حصّل نقدًا :amount :cur. ما تعذّر تسليمه يعود إلى «:point».', ['amount' => $money($r->cod_collected), 'cur' => $cur, 'point' => $r->point->displayName()]) }}</p></div>
        </x-form-dialog>
    @endif
</x-layouts.app>
