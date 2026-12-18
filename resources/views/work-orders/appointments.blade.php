{{-- مواعيد مركز الصيانة: جدول اليوم بأوقات الدوام وسعة كل وقت، والحضور يفتح أمر شغل برقم الدور، ورابط الحجز للعملاء --}}
@php
    $tz = config('app.display_timezone');
    $st = \App\Models\ServiceAppointment::STATUSES;
    $byTime = $appointments->groupBy(fn ($a) => $a->starts_at->timezone($tz)->format('H:i'));
    $times = collect(array_keys($slots))->merge($byTime->keys())->unique()->sort()->values();
    $day = \Carbon\CarbonImmutable::parse($date, $tz);
    $b = $center?->booking();
    $bset = $b ? ['on' => $b['on'] ? 1 : 0, 'from' => $b['from'], 'to' => $b['to'], 'slot' => $b['slot'], 'capacity' => $b['capacity'], 'days' => $b['days']] : [];
    $dayNames = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
@endphp
<x-layouts.app :title="__('مواعيد الصيانة')">
    <x-slot:actions>
        <a href="{{ route('work-orders.index') }}" class="btn btn-ghost">{{ __('أوامر الشغل') }}</a>
        @if ($center)
            @can('settings')<button type="button" class="btn btn-ghost" onclick='openForm("dlg-book-set", @json($bset), "{{ route('work-orders.appointments.settings', $center) }}")'>{{ __('إعداد الحجز') }}</button>@endcan
            <button type="button" class="btn btn-primary" onclick='openForm("dlg-appt", {date: @json($date)})'>+ {{ __('موعد') }}</button>
        @endif
    </x-slot:actions>

    {{-- الحجز بسيارة أو أكثر وخدمات بمدد وسعة يعمل في «حجز المواعيد» (TAS-3146)، وهذه الصفحة للحجز البسيط بسيارة واحدة --}}
    @php
        $apptOn = \App\Support\Addons::on(auth()->user()->establishment, 'appointments');
    @endphp
    @if ($apptOn || \App\Support\AddonFit::allowed(auth()->user()->establishment, 'appointments'))
        <div class="card mb-4 flex flex-wrap items-center justify-between gap-3 text-sm" data-appointments-upgrade>
            <span>{{ $apptOn ? __('حجز سيارة أو أكثر بخدمات لها مدد وسعة، وتحويل الموعد إلى أوامر شغل، في «حجز المواعيد».') : __('لحجز سيارة أو أكثر بخدمات لها مدد وسعة يومية، وتحويل الموعد إلى أوامر شغل، فعّل إضافة «حجز المواعيد».') }}</span>
            @if ($apptOn)
                <a href="{{ route('appointments.index') }}" class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('فتح حجز المواعيد') }}</a>
            @elsecan('settings')
                <a href="{{ route('addons.index') }}" class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('الإضافات') }}</a>
            @endif
        </div>
    @endif

    @if (! $center)
        <div class="card py-12 text-center">
            <div class="text-lg font-bold">{{ __('لا يوجد مركز صيانة بعد') }}</div>
            <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ __('أضف موقعًا من نوع «مركز صيانة» في الفرع (سيارات أو أجهزة)، ليكون له طابور وحجز مواعيد.') }}</p>
            @can('settings')<a href="{{ route('branches.index') }}" class="btn btn-primary mt-4">{{ __('إضافة مركز صيانة') }}</a>@endcan
        </div>
    @else
        <div class="mb-4 flex flex-wrap items-center gap-2">
            @if ($centers->count() > 1)
                <div class="flex flex-wrap gap-1.5">@foreach ($centers as $c)<a href="{{ request()->fullUrlWithQuery(['center' => $c->id]) }}" data-ws="same" @class(['chip', 'chip-on' => $c->id === $center->id])>{{ $c->name }}</a>@endforeach</div>
            @endif
            <div class="ms-auto flex items-center gap-1.5">
                <a class="btn btn-ghost !px-3" data-ws="same" href="{{ request()->fullUrlWithQuery(['date' => $day->subDay()->toDateString()]) }}" aria-label="{{ __('اليوم السابق') }}">›</a>
                <form method="GET"><input type="hidden" name="center" value="{{ $center->id }}"><input type="date" name="date" value="{{ $date }}" class="input" onchange="this.form.submit()" aria-label="{{ __('التاريخ') }}"></form>
                <a class="btn btn-ghost !px-3" data-ws="same" href="{{ request()->fullUrlWithQuery(['date' => $day->addDay()->toDateString()]) }}" aria-label="{{ __('اليوم التالي') }}">‹</a>
                @unless ($day->isToday())<a class="btn btn-ghost" data-ws="same" href="{{ request()->fullUrlWithQuery(['date' => null]) }}">{{ __('اليوم') }}</a>@endunless
            </div>
        </div>

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
            <div class="card !p-0">
                <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                    <div class="font-bold">{{ __($dayNames[$day->dayOfWeek]) }} {{ $day->format('Y-m-d') }}</div>
                    <div class="text-sm text-slate-500">{{ __(':n موعد', ['n' => $appointments->where('status', '!=', 'cancelled')->count()]) }} · {{ __('السعة :n في الوقت', ['n' => $b['capacity']]) }}</div>
                </div>
                @forelse ($times as $t)
                    @php $list = $byTime[$t] ?? collect(); $left = $slots[$t] ?? null; @endphp
                    <div class="grid grid-cols-[4.5rem_minmax(0,1fr)] gap-3 border-b border-slate-100 px-5 py-2.5 last:border-0 dark:border-slate-800/70">
                        <div class="pt-1 font-semibold tabular-nums" dir="ltr">{{ $t }}</div>
                        <div class="min-w-0 space-y-2">
                            @foreach ($list as $a)
                                <div @class(['flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-xl border px-3 py-2', 'border-slate-300 dark:border-slate-600' => $a->status === 'booked', 'border-slate-200 opacity-60 dark:border-slate-800' => $a->status !== 'booked'])>
                                    <div class="min-w-0 flex-1">
                                        <div class="font-semibold">{{ $a->party?->name ?? $a->customer_name }} <span class="text-sm font-normal text-slate-500" dir="ltr">{{ $a->customer_phone }}</span></div>
                                        <div class="text-sm text-slate-500">{{ $a->item ?: '—' }}@if ($a->note) · {{ $a->note }}@endif @if ($a->source === 'online')<span class="badge ms-1">{{ __('حجز إلكتروني') }}</span>@endif</div>
                                    </div>
                                    @if ($a->status === 'booked')
                                        <div class="flex flex-wrap gap-1.5">
                                            <form method="POST" action="{{ route('work-orders.appointments.status', $a) }}">@csrf<input type="hidden" name="status" value="arrived"><button class="btn btn-primary !py-1.5">{{ __('حضر — افتح أمر شغل') }}</button></form>
                                            <form method="POST" action="{{ route('work-orders.appointments.status', $a) }}">@csrf<input type="hidden" name="status" value="no_show"><button class="btn btn-ghost !py-1.5">{{ __('لم يحضر') }}</button></form>
                                            <form method="POST" action="{{ route('work-orders.appointments.status', $a) }}" onsubmit="return confirm('{{ __('إلغاء الموعد؟') }}')">@csrf<input type="hidden" name="status" value="cancelled"><button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('إلغاء') }}</button></form>
                                        </div>
                                    @elseif ($a->status === 'arrived' && $a->workOrder)
                                        <a href="{{ route('work-orders.show', $a->workOrder) }}" class="badge badge-good hover:underline" dir="ltr">{{ $a->workOrder->number }}</a>
                                    @else
                                        <span class="badge">{{ __($st[$a->status]) }}</span>
                                        <form method="POST" action="{{ route('work-orders.appointments.status', $a) }}">@csrf<input type="hidden" name="status" value="booked"><button class="text-xs text-slate-500 hover:underline">{{ __('إرجاع') }}</button></form>
                                    @endif
                                </div>
                            @endforeach
                            @if ($left !== null && $left > 0)
                                <button type="button" class="w-full rounded-xl border border-dashed border-slate-200 px-3 py-1.5 text-start text-sm text-slate-400 hover:border-slate-400 hover:text-slate-700 dark:border-slate-700 dark:hover:text-slate-200" onclick='openForm("dlg-appt", {date: @json($date), time: @json($t)})'>+ {{ __('متاح') }}@if ($b['capacity'] > 1) ({{ $left }})@endif</button>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="px-5 py-10 text-center text-sm text-slate-500">{{ __('لا مواعيد في هذا اليوم.') }}</p>
                @endforelse
            </div>

            <aside class="space-y-4">
                <div class="card space-y-3">
                    <div class="font-bold">{{ __('رابط الحجز للعملاء') }}</div>
                    @if ($b['on'])
                        <img src="{{ \App\Support\Barcode::qrDataUri($link, 200) }}" alt="{{ __('رمز الحجز') }}" class="mx-auto size-40 rounded-lg bg-white p-1">
                        <p class="text-sm text-slate-500">{{ __('ضعه في واتساب أو على باب المركز: يختار العميل اليوم والوقت المتاح ويحجز بجواله.') }}</p>
                        <div class="flex gap-2"><button type="button" class="btn btn-ghost flex-1" onclick="navigator.clipboard?.writeText(@js($link)); toast(@js(__('نُسخ الرابط')), 'success')">{{ __('نسخ الرابط') }}</button><a href="{{ $link }}" target="_blank" rel="noopener" data-newtab class="btn btn-ghost flex-1">{{ __('فتح') }}</a></div>
                    @else
                        <p class="text-sm text-slate-500">{{ __('الحجز الإلكتروني غير مفعّل لهذا المركز. فعّله من «إعداد الحجز» ليحصل على رابط ورمز QR.') }}</p>
                    @endif
                </div>
                <div class="card space-y-1 text-sm">
                    <div class="font-bold">{{ __('الدوام') }}</div>
                    <div><span class="tabular-nums" dir="ltr">{{ $b['from'] }} – {{ $b['to'] }}</span> · {{ __('كل :n دقيقة', ['n' => $b['slot']]) }}</div>
                    <div class="text-slate-500">{{ collect($b['days'])->sort()->map(fn ($d) => __($dayNames[$d]))->join('، ') ?: __('لا أيام') }}</div>
                </div>
            </aside>
        </div>

        <x-form-dialog id="dlg-appt" :label="__('موعد')" :action="route('work-orders.appointments.store')" :hint="__('موعد في :center. عند حضور العميل يُفتح أمر شغل برقم دوره.', ['center' => $center->name])" wide>
            <input type="hidden" name="location_id" value="{{ $center->id }}">
            <div><label class="label" for="ap-date">{{ __('اليوم') }}</label><input id="ap-date" name="date" type="date" class="input" required min="{{ now($tz)->toDateString() }}"></div>
            <div><label class="label" for="ap-time">{{ __('الوقت') }}</label><input id="ap-time" name="time" type="time" class="input" required step="{{ $b['slot'] * 60 }}" min="{{ $b['from'] }}" max="{{ $b['to'] }}"></div>
            <div class="sm:col-span-2"><label class="label" for="ap-party">{{ __('العميل') }}</label>
                <select id="ap-party" name="party_id" class="input" data-picker="customer"><option value="">{{ __('عميل غير مسجل (اكتب اسمه وجواله)') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select></div>
            <div data-ap-walkin><label class="label" for="ap-name">{{ __('اسم العميل') }}</label><input id="ap-name" name="customer_name" class="input" maxlength="120"></div>
            <div data-ap-walkin><label class="label" for="ap-phone">{{ __('جوال العميل') }}</label><input id="ap-phone" name="customer_phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
            <div class="sm:col-span-2"><label class="label" for="ap-item">{{ match ($center->service_kind) { 'vehicle' => __('المركبة'), 'device' => __('الجهاز'), 'tailoring' => __('القطعة'), default => __('الجهاز / المركبة') } }}</label><input id="ap-item" name="item" class="input" maxlength="150"></div>
            <div class="sm:col-span-2"><label class="label" for="ap-note">{{ __('المطلوب') }}</label><input id="ap-note" name="note" class="input" maxlength="500"></div>
        </x-form-dialog>

        @can('settings')
            <x-form-dialog id="dlg-book-set" :label="__('إعداد الحجز')" :action="route('work-orders.appointments.settings', $center)" :hint="$center->name">
                <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1"> {{ __('تفعيل الحجز الإلكتروني للعملاء') }}</label>
                <div><label class="label" for="bs-from">{{ __('من الساعة') }}</label><input id="bs-from" name="from" type="time" class="input" required></div>
                <div><label class="label" for="bs-to">{{ __('إلى الساعة') }}</label><input id="bs-to" name="to" type="time" class="input" required></div>
                <div><label class="label" for="bs-slot">{{ __('مدة الموعد') }}</label><select id="bs-slot" name="slot" class="input">@foreach ([10, 15, 20, 30, 45, 60, 90, 120] as $m)<option value="{{ $m }}">{{ __(':n دقيقة', ['n' => $m]) }}</option>@endforeach</select></div>
                <div><label class="label" for="bs-cap">{{ __('المواعيد في الوقت نفسه') }}</label><input id="bs-cap" name="capacity" type="number" min="1" max="50" class="input tabular-nums" required><div class="mt-1 text-xs text-slate-500">{{ __('عدد الفنيين أو منافذ الخدمة.') }}</div></div>
                <div class="sm:col-span-2"><div class="label">{{ __('أيام العمل') }}</div><div class="flex flex-wrap gap-1.5">@foreach ($dayNames as $i => $n)<label class="chip cursor-pointer"><input type="checkbox" name="days[]" value="{{ $i }}" class="sr-only">{{ __($n) }}</label>@endforeach</div></div>
            </x-form-dialog>
        @endcan
        <script>
            (() => { const p = document.getElementById('ap-party'), sync = () => document.querySelectorAll('[data-ap-walkin]').forEach((d) => d.hidden = !!p.value); p.addEventListener('change', sync); document.getElementById('dlg-appt').querySelector('form').addEventListener('reset', () => setTimeout(sync)); sync(); })();
        </script>
    @endif
</x-layouts.app>
