{{-- تقويم المواعيد (TAS-2981): الأسبوع وعدد مواعيد كل يوم، ومواعيد اليوم لكل مقدم خدمة بحالاتها، والحجز والحضور وإعادة الجدولة والإلغاء والتذكير --}}
@php
    $tz = config('app.display_timezone');
    $dayNames = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
    $cur = \App\Support\Currency::symbol(auth()->user()->establishment->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $svcData = $services->map(fn ($s) => ['id' => $s->id, 'modes' => $s->modeList(), 'duration' => $s->duration])->values();
    $provData = $providers->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'services' => $p->services->pluck('id'), 'modes' => $p->modeList()])->values();
@endphp
<x-layouts.app :title="__('المواعيد')">
    <x-slot:actions>
        @can('settings')<a href="{{ route('appointments.setup') }}" class="btn btn-ghost">{{ __('الخدمات والإعداد') }}</a>@endcan
        @if ($providers->isNotEmpty())<button type="button" class="btn btn-primary" onclick='openForm("dlg-appt", {date: @json($date->toDateString())})'>+ {{ __('موعد') }}</button>@endif
    </x-slot:actions>

    @if ($providers->isEmpty())
        <div class="card py-12 text-center">
            <div class="text-lg font-bold">{{ __('لا مقدمي خدمة بعد') }}</div>
            <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ __('أضف خدماتك (المدة والسعر والعربون) ثم مقدميها (طبيب أو مصفف أو مستشار) بساعات عمل كل منهم، ليظهر تقويمهم وصفحة الحجز للعملاء.') }}</p>
            @can('settings')<a href="{{ route('appointments.setup') }}" class="btn btn-primary mt-4">{{ __('إعداد الحجز') }}</a>@endcan
        </div>
    @else
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <div class="flex flex-1 gap-1.5 overflow-x-auto pb-1" data-week>
                @foreach ($week as $w)
                    <a href="{{ request()->fullUrlWithQuery(['date' => $w['date']->toDateString()]) }}" data-ws="same" @class(['chip shrink-0 flex-col !gap-0 !rounded-xl !px-3 !py-1.5', 'chip-on' => $w['date']->isSameDay($date)])>
                        <span class="text-xs">{{ __($dayNames[$w['date']->dayOfWeek]) }}</span>
                        <span class="font-semibold tabular-nums" dir="ltr">{{ $w['date']->format('d/m') }}</span>
                        <span class="text-[11px] opacity-70">{{ $w['n'] ? __(':n موعد', ['n' => $w['n']]) : '—' }}</span>
                    </a>
                @endforeach
            </div>
            <div class="flex items-center gap-1.5">
                <a class="btn btn-ghost !px-3" data-ws="same" href="{{ request()->fullUrlWithQuery(['date' => $date->subWeek()->toDateString()]) }}" aria-label="{{ __('الأسبوع السابق') }}">{{ \App\Support\Locales::dir() === 'rtl' ? '›' : '‹' }}</a>
                <form method="GET">@if (request('branch'))<input type="hidden" name="branch" value="{{ request('branch') }}">@endif<input type="date" name="date" value="{{ $date->toDateString() }}" class="input" onchange="this.form.submit()" aria-label="{{ __('التاريخ') }}"></form>
                <a class="btn btn-ghost !px-3" data-ws="same" href="{{ request()->fullUrlWithQuery(['date' => $date->addWeek()->toDateString()]) }}" aria-label="{{ __('الأسبوع التالي') }}">{{ \App\Support\Locales::dir() === 'rtl' ? '‹' : '›' }}</a>
                @unless ($date->isToday())<a class="btn btn-ghost" data-ws="same" href="{{ request()->fullUrlWithQuery(['date' => null]) }}">{{ __('اليوم') }}</a>@endunless
            </div>
        </div>
        @if ($branches->count() > 1)
            <div class="mb-4 flex flex-wrap gap-1.5">
                <a href="{{ request()->fullUrlWithQuery(['branch' => null]) }}" data-ws="same" @class(['chip', 'chip-on' => ! request('branch')])>{{ __('كل الفروع') }}</a>
                @foreach ($branches as $b)<a href="{{ request()->fullUrlWithQuery(['branch' => $b->id]) }}" data-ws="same" @class(['chip', 'chip-on' => (int) request('branch') === $b->id])>{{ $b->name }}</a>@endforeach
            </div>
        @endif

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
            <div class="space-y-4">
                <h2 class="font-bold">{{ __($dayNames[$date->dayOfWeek]) }} <span dir="ltr" class="tabular-nums">{{ $date->format('Y-m-d') }}</span></h2>
                @foreach ($providers as $p)
                    @php $list = $byProvider[$p->id] ?? collect(); $periods = $p->periods($date->dayOfWeek); @endphp
                    <section class="card !p-0" data-provider="{{ $p->public_id }}">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                            <div class="min-w-0">
                                <div class="font-bold">{{ $p->name }}@if ($p->title) <span class="text-sm font-normal text-slate-500">· {{ $p->title }}</span>@endif</div>
                                <div class="text-xs text-slate-500">{{ $p->branch?->name }} · @if ($periods)<span dir="ltr" class="tabular-nums">{{ collect($periods)->map(fn ($x) => $x[0].'–'.$x[1])->join('، ') }}</span>@else{{ __('إجازة أسبوعية') }}@endif</div>
                            </div>
                            <div class="text-sm text-slate-500">{{ __(':n موعد', ['n' => $list->whereIn('status', \App\Models\Appointment::BUSY)->count()]) }}</div>
                        </div>
                        @forelse ($list as $a)
                            @php $at = $a->starts_at->copy()->timezone($tz); @endphp
                            <div @class(['grid grid-cols-[4.5rem_minmax(0,1fr)] gap-3 border-b border-slate-100 px-5 py-3 last:border-0 dark:border-slate-800/70', 'opacity-60' => in_array($a->status, ['cancelled', 'no_show'], true)]) data-appointment="{{ $a->public_id }}">
                                <div class="pt-0.5 font-semibold tabular-nums" dir="ltr">{{ $at->format('H:i') }}<div class="text-xs font-normal text-slate-500">{{ $a->ends_at->copy()->timezone($tz)->format('H:i') }}</div></div>
                                <div class="min-w-0 space-y-1.5">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <span class="font-semibold">{{ $a->party?->name ?? $a->customer_name }}</span>
                                        <a href="tel:{{ $a->customer_phone }}" class="text-sm text-slate-500 hover:underline" dir="ltr">{{ $a->customer_phone }}</a>
                                        <span class="{{ $a->tone() }}">{{ $a->statusLabel() }}</span>
                                        @if ($a->mode === 'remote')<span class="badge">{{ __('عن بعد') }}</span>@endif
                                        @if ($a->source === 'online')<span class="badge">{{ __('حجز إلكتروني') }}</span>@endif
                                    </div>
                                    <div class="text-sm text-slate-500">
                                        {{ $a->service?->name }} · <span dir="ltr">{{ $a->number }}</span>
                                        @if ((float) $a->paid > 0) · {{ __('عربون :amount :cur', ['amount' => $money($a->paid), 'cur' => $cur]) }}@if ($a->deposit) (<span dir="ltr">{{ $a->deposit->number }}</span>)@endif
                                        @elseif ($a->status === 'pending_payment') · {{ __('بانتظار دفع :amount :cur حتى :time', ['amount' => $money($a->pay_amount), 'cur' => $cur, 'time' => $a->hold_until?->timezone($tz)->format('H:i')]) }}@endif
                                        @if ($a->note) · {{ $a->note }}@endif
                                        @if ($a->cancel_reason) · {{ $a->cancel_reason }}@endif
                                    </div>
                                    @if ($a->isOpen() || in_array($a->status, ['arrived', 'no_show'], true))
                                        <div class="flex flex-wrap gap-1.5">
                                            @if ($a->status === 'booked')
                                                <form method="POST" action="{{ route('appointments.status', $a) }}">@csrf<input type="hidden" name="status" value="arrived"><button class="btn btn-primary !py-1.5">{{ __('حضر') }}</button></form>
                                                <form method="POST" action="{{ route('appointments.status', $a) }}">@csrf<input type="hidden" name="status" value="no_show"><button class="btn btn-ghost !py-1.5">{{ __('لم يحضر') }}</button></form>
                                                @if ($a->mode === 'remote' && $a->meeting_url)<a href="{{ $a->meeting_url }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5">{{ __('دخول الاجتماع') }}</a>@endif
                                                <button type="button" class="btn btn-ghost !py-1.5" onclick='reschedule({{ json_encode(route('appointments.reschedule', $a)) }}, {{ json_encode(['public_id' => $a->public_id, 'service' => $a->bookable_service_id, 'provider' => $a->appointment_provider_id, 'date' => $at->toDateString(), 'time' => $at->format('H:i')]) }})'>{{ __('تغيير الموعد') }}</button>
                                                <form method="POST" action="{{ route('appointments.remind', $a) }}">@csrf<button class="btn btn-ghost !py-1.5">{{ __('تذكير الآن') }}</button></form>
                                                <a class="btn btn-ghost !py-1.5" target="_blank" rel="noopener" href="https://wa.me/{{ \App\Support\Countries::intl($a->customer_phone) }}?text={{ rawurlencode(\App\Services\Bookings::text($a, 'reminder')) }}">{{ __('واتساب') }}</a>
                                            @elseif (in_array($a->status, ['arrived', 'no_show'], true))
                                                <form method="POST" action="{{ route('appointments.status', $a) }}">@csrf<input type="hidden" name="status" value="booked"><button class="text-xs text-slate-500 hover:underline">{{ __('إرجاع إلى «محجوز»') }}</button></form>
                                            @endif
                                            @if ($a->isOpen())
                                                <form method="POST" action="{{ route('appointments.cancel', $a) }}" onsubmit="return confirm(@js(__('إلغاء الموعد؟')))">@csrf<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('إلغاء') }}</button></form>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="px-5 py-6 text-center text-sm text-slate-500">{{ $periods ? __('لا مواعيد في هذا اليوم.') : __('لا دوام في هذا اليوم.') }}</p>
                        @endforelse
                    </section>
                @endforeach
            </div>

            <aside class="space-y-4">
                <div class="card space-y-3" data-public-link>
                    <div class="font-bold">{{ __('رابط الحجز للعملاء') }}</div>
                    @if ($publicUrl)
                        <img src="{{ \App\Support\Barcode::qrDataUri($publicUrl, 200) }}" alt="{{ __('رمز الحجز') }}" class="mx-auto size-40 rounded-lg bg-white p-1">
                        <p class="text-sm text-slate-500">{{ __('ضعه في واتساب أو حساباتك أو على باب المنشأة: يختار العميل الخدمة والوقت ويحجز بجواله.') }}</p>
                        <div class="flex gap-2"><button type="button" class="btn btn-ghost flex-1" onclick="navigator.clipboard?.writeText(@js($publicUrl)); toast(@js(__('نُسخ الرابط')), 'success')">{{ __('نسخ الرابط') }}</button><a href="{{ $publicUrl }}" target="_blank" rel="noopener" data-newtab class="btn btn-ghost flex-1">{{ __('فتح') }}</a></div>
                    @else
                        <p class="text-sm text-slate-500">{{ __('صفحة الحجز العامة موقوفة. فعّلها من «الخدمات والإعداد ← السياسة».') }}</p>
                    @endif
                </div>
                <div class="card space-y-1 text-sm">
                    <div class="font-bold">{{ __('السياسة') }}</div>
                    <div>{{ __('الإلغاء قبل :n ساعة', ['n' => $settings['cancel_hours']]) }}</div>
                    <div>{{ __('تغيير الموعد قبل :n ساعة، :times بحد أقصى', ['n' => $settings['reschedule_hours'], 'times' => \App\Services\Bookings::timesLabel($settings['max_reschedules'])]) }}</div>
                    <div class="text-slate-500">{{ __('العربون المدفوع يُسجَّل عربونًا للعميل ويُخصم من فاتورته في نقطة البيع.') }}</div>
                </div>
            </aside>
        </div>

        <x-form-dialog id="dlg-appt" :label="__('موعد')" :action="route('appointments.store')" wide>
            <div><label class="label" for="ap-service">{{ __('الخدمة') }}</label>
                <select id="ap-service" name="service_id" class="input" required data-on-open>@foreach ($services as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ __(':n دقيقة', ['n' => $s->duration]) }})</option>@endforeach</select></div>
            <div><label class="label" for="ap-provider">{{ __('مقدم الخدمة') }}</label><select id="ap-provider" name="provider_id" class="input" required></select></div>
            <div><label class="label" for="ap-mode">{{ __('نوع الموعد') }}</label><select id="ap-mode" name="mode" class="input" required>@foreach (\App\Models\Appointment::MODES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="label" for="ap-date">{{ __('التاريخ') }}</label><input id="ap-date" name="date" type="date" class="input" required min="{{ now($tz)->toDateString() }}"></div>
            <div class="sm:col-span-2"><label class="label" for="ap-time">{{ __('الوقت') }}</label><select id="ap-time" name="time" class="input" required></select><p class="mt-1 text-xs text-slate-500" data-ap-hint></p></div>
            <div class="sm:col-span-2"><label class="label" for="ap-party">{{ __('العميل') }}</label>
                <select id="ap-party" name="party_id" class="input" data-picker="customer"><option value="">{{ __('عميل غير مسجل (اكتب اسمه وجواله)') }}</option>@foreach ($parties as $pt)<option value="{{ $pt->id }}">{{ $pt->name }}{{ $pt->phone ? ' · '.$pt->phone : '' }}</option>@endforeach</select></div>
            <div data-ap-walkin><label class="label" for="ap-name">{{ __('اسم العميل') }}</label><input id="ap-name" name="customer_name" class="input" maxlength="120"></div>
            <div data-ap-walkin><label class="label" for="ap-phone">{{ __('جوال العميل') }}</label><input id="ap-phone" name="customer_phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
            <div class="sm:col-span-2"><label class="label" for="ap-note">{{ __('ملاحظة') }}</label><input id="ap-note" name="note" class="input" maxlength="500"></div>
        </x-form-dialog>

        <x-form-dialog id="dlg-resched" :label="__('تغيير الموعد')" :action="route('appointments.index')" :title="__('تغيير الموعد')" :submit="__('حفظ')">
            <input type="hidden" name="_rs_service"><input type="hidden" name="_rs_provider"><input type="hidden" name="_rs_ignore">
            <div><label class="label" for="rs-date">{{ __('التاريخ') }}</label><input id="rs-date" name="date" type="date" class="input" required min="{{ now($tz)->toDateString() }}"></div>
            <div><label class="label" for="rs-time">{{ __('الوقت') }}</label><select id="rs-time" name="time" class="input" required></select></div>
        </x-form-dialog>

        <script>
            (() => {
                const SVC = @json($svcData), PROV = @json($provData), SLOTS = @json(route('appointments.slots'));
                const $ = (id) => document.getElementById(id);
                const fill = async (sel, service, provider, date, ignore, keep) => {
                    sel.innerHTML = '';
                    if (!service || !provider || !date) return;
                    const r = await fetch(`${SLOTS}?${new URLSearchParams({service, provider, date, ignore: ignore || ''})}`, {headers: {Accept: 'application/json'}});
                    const times = r.ok ? (await r.json()).times : [];
                    times.forEach((t) => sel.add(new Option(t, t, false, t === keep)));
                    if (!times.length) sel.add(new Option(__('لا أوقات متاحة في هذا اليوم'), ''));
                };
                const svc = $('ap-service'), prov = $('ap-provider'), mode = $('ap-mode'), date = $('ap-date'), time = $('ap-time');
                const sync = () => {
                    const s = SVC.find((x) => String(x.id) === svc.value);
                    const keep = prov.value;
                    prov.innerHTML = '';
                    PROV.filter((p) => p.services.includes(Number(svc.value))).forEach((p) => prov.add(new Option(p.name, p.id, false, String(p.id) === keep)));
                    [...mode.options].forEach((o) => o.disabled = !(s?.modes || []).includes(o.value));
                    if (mode.selectedOptions[0]?.disabled) mode.value = [...mode.options].find((o) => !o.disabled)?.value || '';
                    fill(time, svc.value, prov.value, date.value);
                };
                svc.addEventListener('change', sync);
                [prov, date].forEach((el) => el.addEventListener('change', () => fill(time, svc.value, prov.value, date.value)));
                const party = $('ap-party'), walk = () => document.querySelectorAll('[data-ap-walkin]').forEach((d) => d.hidden = !!party.value);
                party.addEventListener('change', walk); walk();

                const rd = $('rs-date'), rt = $('rs-time'), rf = $('dlg-resched').querySelector('form');
                rd.addEventListener('change', () => fill(rt, rf.elements._rs_service.value, rf.elements._rs_provider.value, rd.value, rf.elements._rs_ignore.value));
                window.reschedule = (action, a) => {
                    openForm('dlg-resched', {date: a.date, _rs_service: a.service, _rs_provider: a.provider, _rs_ignore: a.public_id}, action, 'POST');
                    fill(rt, a.service, a.provider, a.date, a.public_id, a.time);
                };
            })();
        </script>
    @endif
</x-layouts.app>
