{{-- صفحة الشحنة (TAS-3370): البيانات والقطع والسعر، وسجل الحالات، وتغيير الحالة بالمحطة، والإلغاء قبل الاستلام، والملصقات ورابط التتبع --}}
@php
    $money = fn ($v) => number_format((float) $v, 2);
    $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $tz = config('app.display_timezone');
    $b = $s->price_breakdown ?? [];
    $moves = array_values(array_diff($next, ['cancelled']));
@endphp
<x-layouts.app :title="__('الشحنة :number', ['number' => $s->number])">
    <x-slot:actions>
        <a href="{{ route('courier.shipments.label', $s) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة الملصقات') }}</a>
        @if ($moves)<button type="button" class="btn btn-primary" onclick='openForm("dlg-status", {status: @json($moves[0])})'>{{ __('تغيير الحالة') }}</button>@endif
    </x-slot:actions>
    @include('courier._nav')

    <div class="grid items-start gap-4 lg:grid-cols-[1fr_22rem]">
        <div class="space-y-4">
            <div class="card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="text-2xl font-bold tabular-nums" dir="ltr">{{ $s->number }}</div>
                        <div class="text-sm text-slate-500">{{ $s->type?->displayName() }} · {{ $s->methodLabel() }}@if ($s->reference) · {{ __('مرجع التاجر') }} <bdi>{{ $s->reference }}</bdi>@endif</div>
                    </div>
                    <span class="badge text-sm">{{ $s->statusLabel() }}</span>
                </div>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <div class="text-xs text-slate-500">{{ __('المرسِل') }}</div>
                        <div class="font-semibold">{{ $s->sender_name }}</div>
                        <div class="text-sm"><bdi dir="ltr">{{ $s->sender_phone }}</bdi></div>
                        <div class="text-sm">{{ $s->sender_city }}@if ($s->sender_national_address) · <span dir="ltr">{{ $s->sender_national_address }}</span>@endif</div>
                        @if ($s->sender_address)<div class="text-sm text-slate-500">{{ $s->sender_address }}</div>@endif
                        @if ($s->party)<div class="mt-1 text-xs text-slate-500">{{ __('عقد: :name', ['name' => $s->party->name]) }}</div>@endif
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">{{ __('المستلِم') }}</div>
                        <div class="font-semibold">{{ $s->receiver_name }}</div>
                        <div class="text-sm"><bdi dir="ltr">{{ $s->receiver_phone }}</bdi></div>
                        <div class="text-sm">{{ $s->receiver_city }}{{ $s->receiver_district ? '، '.$s->receiver_district : '' }}@if ($s->receiver_national_address) · <span dir="ltr">{{ $s->receiver_national_address }}</span>@endif</div>
                        @if ($s->receiver_address)<div class="text-sm text-slate-500">{{ $s->receiver_address }}</div>@endif
                        @if ($s->destination)<div class="mt-1 text-sm">{{ __('التسليم من: :point', ['point' => $s->destination->displayName()]) }}</div>@endif
                    </div>
                </div>
                @if ($s->extra)
                    <div class="mt-4 flex flex-wrap gap-1.5 text-xs">
                        @if (isset($s->extra['temp_min']))<span class="badge">{{ __('الحرارة من :min إلى :max درجة', ['min' => $s->extra['temp_min'], 'max' => $s->extra['temp_max']]) }}</span>@endif
                        @if (! empty($s->extra['max_hours']))<span class="badge">{{ __('التسليم خلال :n ساعة', ['n' => $s->extra['max_hours']]) }}</span>@endif
                        @if (! empty($s->extra['vet_certificate']))<span class="badge">{{ __('شهادة بيطرية') }}</span>@endif
                        @if (! empty($s->extra['cage']))<span class="badge">{{ __('في قفص') }}</span>@endif
                        @if (! empty($s->extra['signature']))<span class="badge">{{ __('توقيع المستلم') }}</span>@endif
                        @if (! empty($s->extra['id_check']))<span class="badge">{{ __('التحقق من الهوية') }}</span>@endif
                        @if (! empty($s->extra['photo']))<span class="badge">{{ __('صورة عند التسليم') }}</span>@endif
                    </div>
                @endif
            </div>

            <div class="card !p-0">
                <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('القطع') }} <span class="tab-count">{{ $s->pieces_count }}</span></div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>{{ __('الباركود') }}</th><th>{{ __('الوزن') }}</th><th>{{ __('الأبعاد (سم)') }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($s->pieces as $p)
                                <tr>
                                    <td class="whitespace-nowrap tabular-nums"><bdi dir="ltr">{{ $p->barcode }}</bdi></td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $kg($p->weight) }} {{ __('كجم') }}</td>
                                    <td class="tabular-nums"><bdi dir="ltr">{{ $p->dims() ?? '—' }}</bdi></td>
                                    <td class="text-end"><a href="{{ route('courier.shipments.label', [$s, 'piece' => $p->seq]) }}" target="_blank" class="btn btn-ghost !py-1.5">{{ __('الملصق') }}</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="border-t border-slate-200 px-5 py-3 text-xs text-slate-500 dark:border-slate-800">{{ __('الوزن الفعلي :a كجم، والحجمي :v كجم، والمحتسب :c كجم.', ['a' => $kg($s->actual_weight), 'v' => $kg($s->volumetric_weight), 'c' => $kg($s->chargeable_weight)]) }}</p>
            </div>

            <div class="card">
                <div class="mb-3 font-bold">{{ __('سجل الشحنة') }}</div>
                <ol class="relative space-y-4 border-s border-slate-200 ps-5 dark:border-slate-700">
                    @foreach ($s->events->reverse() as $e)
                        <li>
                            <span @class(['absolute -start-1.5 mt-1.5 size-3 rounded-full border-2 border-white dark:border-slate-900', 'bg-slate-900 dark:bg-white' => $loop->first, 'bg-slate-300 dark:bg-slate-600' => ! $loop->first])></span>
                            <div class="font-semibold">{{ __(\App\Models\Shipment::STATUSES[$e->status] ?? $e->status) }}</div>
                            <div class="text-sm text-slate-500"><span dir="ltr">{{ $e->created_at?->timezone($tz)->format('Y-m-d H:i') }}</span>@if ($e->point) · {{ $e->point->displayName() }}@endif @if ($e->user) · {{ $e->user->name }}@endif @if ($e->notified) · {{ __('أُبلغ المستلم') }}@endif</div>
                            @if ($e->note)<div class="text-sm">{{ $e->note }}</div>@endif
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card">
                <div class="mb-2 font-bold">{{ __('السعر') }}</div>
                <dl class="grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 text-sm tabular-nums">
                    @if ($s->rateCard)<dt class="text-slate-500">{{ __('قائمة الأسعار') }}</dt><dd>{{ $s->rateCard->name }}</dd>@endif
                    <dt class="text-slate-500">{{ __('السعر الأساسي') }}</dt><dd>{{ $money($b['base'] ?? 0) }}</dd>
                    @if (! empty($b['extra']))<dt class="text-slate-500">{{ __('الوزن الزائد') }}</dt><dd>{{ $money($b['extra']) }}</dd>@endif
                    @if (! empty($b['method']))<dt class="text-slate-500">{{ __('طريقة التسليم') }}</dt><dd><bdi dir="ltr">{{ $b['method'] > 0 ? '+' : '' }}{{ $money($b['method']) }}</bdi></dd>@endif
                    @if (! empty($b['cod']))<dt class="text-slate-500">{{ __('الدفع عند الاستلام') }}</dt><dd>{{ $money($b['cod']) }}</dd>@endif
                    @if (! empty($b['surcharge']))<dt class="text-slate-500">{{ __('رسوم النوع') }}</dt><dd>{{ $money($b['surcharge']) }}</dd>@endif
                    <dt class="font-bold">{{ __('الإجمالي') }}</dt><dd class="font-bold">{{ $money($s->price) }} {{ $cur }}</dd>
                    <dt class="text-slate-500">{{ __('يدفعها') }}</dt><dd>{{ __(\App\Models\Shipment::PAYERS[$s->payer] ?? $s->payer) }}</dd>
                    @if ($s->cod_amount > 0)<dt class="font-semibold">{{ __('التحصيل من المستلم') }}</dt><dd class="font-semibold">{{ $money($s->cod_amount) }} {{ $cur }}</dd>@endif
                    @if ($s->declared_value > 0)<dt class="text-slate-500">{{ __('القيمة المصرّح بها') }}</dt><dd>{{ $money($s->declared_value) }}</dd>@endif
                </dl>
            </div>
            <div class="card space-y-2 text-sm">
                <div class="font-bold">{{ __('رابط التتبع') }}</div>
                <input class="input text-xs" dir="ltr" readonly value="{{ $s->trackUrl() }}" onclick="this.select()" aria-label="{{ __('رابط التتبع') }}">
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-ghost !py-1.5" onclick="navigator.clipboard.writeText(@js($s->trackUrl())).then(() => toast(@js(__('نُسخ الرابط.')), 'success'))">{{ __('نسخ') }}</button>
                    <a href="{{ $s->trackUrl() }}" target="_blank" class="btn btn-ghost !py-1.5">{{ __('فتح') }}</a>
                </div>
                @if ($s->current)<div class="text-slate-500">{{ __('مكانها الآن: :point', ['point' => $s->current->displayName()]) }}</div>@endif
                @if ($s->attempts)<div class="text-slate-500">{{ __('محاولات التسليم: :n', ['n' => $s->attempts]) }}</div>@endif
                <div class="text-slate-500">{{ __('أنشأها :name', ['name' => $s->creator?->name ?? '—']) }} · <span dir="ltr">{{ $s->created_at->timezone($tz)->format('Y-m-d H:i') }}</span></div>
            </div>
            @if (in_array('cancelled', $next, true))
                <form method="POST" action="{{ route('courier.shipments.cancel', $s) }}" onsubmit="return confirm(@js(__('إلغاء الشحنة :number؟', ['number' => $s->number])))">@csrf
                    <button class="btn btn-ghost w-full !text-rose-600">{{ __('إلغاء الشحنة') }}</button>
                </form>
            @endif
        </div>
    </div>

    @if ($moves)
        <x-form-dialog id="dlg-status" :label="__('حالة الشحنة')" :action="route('courier.shipments.status', $s)">
            <div class="sm:col-span-2"><label class="label" for="st-status">{{ __('الحالة الجديدة') }}</label>
                <select id="st-status" name="status" class="input" required>@foreach ($moves as $m)<option value="{{ $m }}">{{ __(\App\Models\Shipment::STATUSES[$m]) }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label" for="st-point">{{ __('المحطة') }}</label>
                <select id="st-point" name="service_point_id" class="input"><option value="">{{ __('بلا محطة') }}</option>@foreach ($points as $p)<option value="{{ $p->id }}">{{ $p->displayName() }} · {{ $p->typeLabel() }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label" for="st-note">{{ __('ملاحظة') }}</label><input id="st-note" name="note" class="input" maxlength="250" placeholder="{{ __('إلزامية عند تعذّر التسليم') }}"></div>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('تصل المستلمَ رسالة عند الخروج للتوصيل، والجاهزية للاستلام، والتسليم، وتعذّر التسليم.') }}</p>
        </x-form-dialog>
    @endif
</x-layouts.app>
