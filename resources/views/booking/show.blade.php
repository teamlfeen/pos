{{-- صفحة الحجز العامة (TAS-2981): الفرع ← الخدمة ← حضوري أو عن بعد ← مقدم الخدمة ← اليوم والوقت ← البيانات، ثم الدفع إن طُلب عربون --}}
@extends('booking.layout', ['title' => __('احجز موعدًا')])
@php
    $tz = config('app.display_timezone');
    $cur = \App\Support\Currency::symbol($est->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $dayNames = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
    $q = fn (array $over) => route('booking.show', ['establishment' => $est->public_id] + array_filter(array_merge([
        'branch' => $branch?->public_id, 'service' => $service?->public_id, 'mode' => $mode ?? null, 'provider' => $provider?->public_id ?? null,
        'cars' => ($cars ?? 1) > 1 ? $cars : null, 'v' => request('v'),
    ], $over), fn ($v) => $v !== null && $v !== ''));
    // مشترك النادي داخل بوابته (TAS-3618): بياناته معبأة، والمشمول في عضويته يظهر بلا سعر
    $member = \App\Support\Brand::onFit() ? \App\Services\StoreCustomers::current($est->id) : null;
    $covered = fn ($sv) => $member && $sv->gym_cover ? \App\Services\GymMemberships::coverFor($est, $sv, $member, \Carbon\CarbonImmutable::now()) : null;
    $modeIcon = ['in_person' => 'M12 21s-7-6-7-11a7 7 0 0114 0c0 5-7 11-7 11zM12 12a2 2 0 100-4 2 2 0 000 4z', 'remote' => 'M15 10l5-3v10l-5-3M3 7h12v10H3z'];
@endphp
@section('content')
    <div>
        <h1 class="text-2xl font-bold">{{ __('احجز موعدًا') }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ __('اختر الخدمة والوقت المناسب لك، حضوريًا أو عن بعد.') }}</p>
    </div>

    @if ($branches->count() > 1)
        <section class="card space-y-2" data-step="branch">
            <h2 class="font-bold">{{ __('الفرع') }}</h2>
            <div class="flex flex-wrap gap-1.5">
                <a href="{{ route('booking.show', ['establishment' => $est->public_id]) }}" @class(['chip', 'chip-on' => ! $branch])>{{ __('كل الفروع') }}</a>
                @foreach ($branches as $b)<a href="{{ route('booking.show', ['establishment' => $est->public_id, 'branch' => $b->public_id]) }}" @class(['chip', 'chip-on' => $branch?->id === $b->id])>{{ $b->name }}</a>@endforeach
            </div>
        </section>
    @endif

    <section class="card space-y-2" data-step="service">
        <h2 class="font-bold">{{ __('الخدمة') }}</h2>
        @forelse ($services as $sv)
            <a href="{{ $q(['service' => $sv->public_id, 'mode' => null, 'provider' => null]) }}" data-service="{{ $sv->public_id }}"
               @class(['flex items-start gap-3 rounded-xl border px-4 py-3 transition', 'border-slate-900 ring-1 ring-slate-900 dark:border-white dark:ring-white' => $service?->id === $sv->id, 'border-slate-200 hover:border-slate-400 dark:border-slate-700' => $service?->id !== $sv->id])>
                <div class="min-w-0 flex-1">
                    <div class="font-semibold">{{ $sv->displayName() }}</div>
                    @if ($sv->displayDescription())<p class="mt-0.5 text-sm text-slate-500">{{ $sv->displayDescription() }}</p>@endif
                    <div class="mt-1.5 flex flex-wrap gap-1.5 text-xs">
                        @if ($covered($sv))<span class="badge !bg-slate-900 font-semibold !text-white dark:!bg-white dark:!text-slate-900" data-covered>{{ $sv->gym_cover === 'pt' ? __('من جلسات باقتك') : __('مشمولة في عضويتك') }}</span>@endif
                        @if (($sv->gender ?? 'any') !== 'any')<span class="badge" data-gender>{{ $sv->gender === 'female' ? __('للنساء') : __('للرجال') }}</span>@endif
                        <span class="badge">{{ __(':n دقيقة', ['n' => $sv->duration]) }}</span>
                        @foreach ($sv->modeList() as $m)<span class="badge">{{ __(\App\Models\Appointment::MODES[$m]) }}</span>@endforeach
                        @if ($sv->payNow() > 0 && $payOnline)<span class="badge font-semibold">{{ $sv->prepay === 'full' ? __('الدفع عند الحجز') : __('عربون :amount :cur', ['amount' => $money($sv->payNow()), 'cur' => $cur]) }}</span>@endif
                    </div>
                </div>
                @if (! $covered($sv) && (float) $sv->price > 0)<div class="shrink-0 font-bold tabular-nums">{{ $money($sv->price) }} <span class="text-xs font-normal text-slate-500">{{ $cur }}</span></div>@endif
            </a>
        @empty
            <p class="py-6 text-center text-sm text-slate-500">{{ __('لا خدمات متاحة للحجز حاليًا.') }}</p>
        @endforelse
    </section>

    @if ($service)
        @if (count($modes) > 1)
            <section class="card space-y-2" data-step="mode">
                <h2 class="font-bold">{{ __('نوع الموعد') }}</h2>
                <div class="grid grid-cols-2 gap-2">
                    @foreach ($modes as $m)
                        <a href="{{ $q(['mode' => $m, 'provider' => null]) }}" data-mode="{{ $m }}" @class(['flex items-center justify-center gap-2 rounded-xl border px-3 py-3 font-semibold', 'border-slate-900 ring-1 ring-slate-900 dark:border-white dark:ring-white' => $mode === $m, 'border-slate-200 dark:border-slate-700' => $mode !== $m])>
                            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="{{ $modeIcon[$m] }}"/></svg>{{ __(\App\Models\Appointment::MODES[$m]) }}</a>
                    @endforeach
                </div>
            </section>
        @endif
        @if ($mode === 'remote')<p class="px-1 text-sm text-slate-500" data-remote-hint>{{ __('يصلك رابط الدخول برسالة وفي صفحة موعدك، ويعمل من المتصفح بلا تطبيق.') }}</p>@endif

        <section class="card space-y-2" data-step="provider">
            <h2 class="font-bold">{{ $settings['vehicles'] ? __('الورشة أو الفني') : __('مقدم الخدمة') }}</h2>
            <div class="flex flex-wrap gap-1.5">
                @if ($providers->count() > 1)<a href="{{ $q(['provider' => null]) }}" @class(['chip', 'chip-on' => ! $provider])>{{ __('أي مقدم متاح') }}</a>@endif
                @foreach ($providers as $p)
                    <a href="{{ $q(['provider' => $p->public_id]) }}" data-provider="{{ $p->public_id }}" @class(['chip', 'chip-on' => $provider?->id === $p->id || $providers->count() === 1])>
                        {{ $p->displayName() }}@if ($p->displayTitle())<span class="text-xs opacity-70">· {{ $p->displayTitle() }}</span>@endif
                        @if ($branches->count() > 1 && ! $branch)<span class="text-xs opacity-70">· {{ $p->branch?->name }}</span>@endif
                    </a>
                @endforeach
            </div>
        </section>

        @if ($settings['vehicles'] && $maxCars > 1)
            <section class="card space-y-2" data-step="cars">
                <h2 class="font-bold">{{ __('عدد السيارات') }}</h2>
                <div class="flex flex-wrap gap-1.5">
                    @for ($n = 1; $n <= $maxCars; $n++)
                        <a href="{{ $q(['cars' => $n > 1 ? $n : null, 'date' => null]) }}" data-cars="{{ $n }}" @class(['chip', 'chip-on' => $cars === $n])>{{ \App\Services\Bookings::carsLabel($n) }}</a>
                    @endfor
                </div>
                <p class="text-xs text-slate-500">{{ __('تُستقبل السيارات معًا في الوقت نفسه، وتظهر فقط الأوقات التي تتسع لها.') }}</p>
            </section>
        @endif

        @if (! $days)
            <section class="card py-8 text-center text-sm text-slate-500" data-step="none">{{ __('لا أوقات متاحة في الأيام القادمة. جرّب مقدم خدمة آخر أو تواصل معنا.') }}</section>
        @else
            <form method="POST" action="{{ route('booking.store', $est->public_id) }}" class="card space-y-4" data-step="time">
                @csrf
                <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
                <input type="hidden" name="service" value="{{ $service->public_id }}">
                <input type="hidden" name="mode" value="{{ $mode }}">
                <input type="hidden" name="branch" value="{{ $branch?->public_id }}">
                <input type="hidden" name="provider" value="{{ $provider?->public_id ?? ($providers->count() === 1 ? $providers->first()->public_id : '') }}">
                @if ($settings['vehicles'])
                    <div class="space-y-3" data-step="vehicles">
                        <h2 class="font-bold">{{ $cars > 1 ? __('بيانات السيارات') : __('بيانات السيارة') }}</h2>
                        @for ($i = 0; $i < $cars; $i++)
                            <fieldset class="grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-2 dark:border-slate-700" data-vehicle="{{ $i }}">
                                @if ($cars > 1)<legend class="px-1 text-sm font-semibold">{{ __('السيارة :n', ['n' => $i + 1]) }}</legend>@endif
                                @if ($carServices->count() > 1)
                                    <div class="sm:col-span-2"><label class="label" for="v{{ $i }}-svc">{{ __('الخدمة المطلوبة') }}</label>
                                        <select id="v{{ $i }}-svc" name="vehicles[{{ $i }}][service]" class="input" data-car-service onchange="carService()">@foreach ($carServices as $cs)<option value="{{ $cs->public_id }}" @selected(old("vehicles.$i.service", $chosen[$i]->public_id) === $cs->public_id)>{{ $cs->displayName() }} · {{ __(':n دقيقة', ['n' => $cs->duration]) }}@if ((float) $cs->price > 0) · {{ $money($cs->price) }} {{ $cur }}@endif</option>@endforeach</select></div>
                                @else
                                    <input type="hidden" name="vehicles[{{ $i }}][service]" value="{{ $service->public_id }}">
                                @endif
                                <div><label class="label" for="v{{ $i }}-make">{{ __('نوع السيارة وطرازها') }}</label><input id="v{{ $i }}-make" name="vehicles[{{ $i }}][make]" value="{{ old("vehicles.$i.make") }}" class="input" required maxlength="80" placeholder="{{ __('مثال: تويوتا كامري 2022') }}">@error("vehicles.$i.make")<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
                                <div><label class="label" for="v{{ $i }}-plate">{{ __('رقم اللوحة') }} <span class="text-xs font-normal text-slate-500">({{ __('اختياري') }})</span></label><input id="v{{ $i }}-plate" name="vehicles[{{ $i }}][plate]" value="{{ old("vehicles.$i.plate") }}" class="input" maxlength="20" placeholder="{{ __('مثال: أ ب ج 1234') }}"></div>
                                <div class="sm:col-span-2"><label class="label" for="v{{ $i }}-note">{{ __('وصف المشكلة') }} <span class="text-xs font-normal text-slate-500">({{ __('اختياري') }})</span></label><input id="v{{ $i }}-note" name="vehicles[{{ $i }}][note]" value="{{ old("vehicles.$i.note") }}" class="input" maxlength="200"></div>
                            </fieldset>
                        @endfor
                        @error('vehicles')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                    </div>
                @endif
                <div>
                    <h2 class="mb-2 font-bold">{{ __('التاريخ') }}</h2>
                    <div class="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1">
                        @for ($i = 0; $i < $horizon; $i++)
                            @php $c = \Carbon\CarbonImmutable::now($tz)->addDays($i); $d = $c->toDateString(); $open = isset($days[$d]); @endphp
                            @continue(! $open && $d > array_key_last($days))
                            @if ($open)
                                <label class="chip relative shrink-0 cursor-pointer flex-col !gap-0 !rounded-xl !px-3 !py-1.5"><input type="radio" name="date" value="{{ $d }}" class="sr-only" @checked(old('date', $date) === $d) onchange="bookDay(this.value)" required>
                                    <span class="text-xs">{{ $c->isToday() ? __('اليوم') : ($c->isTomorrow() ? __('غدًا') : __($dayNames[$c->dayOfWeek])) }}</span><span class="font-semibold tabular-nums" dir="ltr">{{ $c->format('d/m') }}</span></label>
                            @else
                                <span class="chip shrink-0 flex-col !gap-0 !rounded-xl !px-3 !py-1.5 cursor-not-allowed opacity-40 line-through" data-full="{{ $d }}" title="{{ __('لا مواعيد متاحة') }}" aria-disabled="true">
                                    <span class="text-xs">{{ $c->isToday() ? __('اليوم') : ($c->isTomorrow() ? __('غدًا') : __($dayNames[$c->dayOfWeek])) }}</span><span class="font-semibold tabular-nums" dir="ltr">{{ $c->format('d/m') }}</span></span>
                            @endif
                        @endfor
                    </div>
                </div>
                <div>
                    <h2 class="mb-2 font-bold">{{ __('الوقت') }}</h2>
                    @foreach ($days as $d => $times)
                        <div class="grid grid-cols-4 gap-1.5 sm:grid-cols-6" data-day="{{ $d }}" @if (old('date', $date) !== $d) hidden @endif>
                            @foreach ($times as $t => $ids)<label class="chip relative cursor-pointer justify-center tabular-nums" dir="ltr"><input type="radio" name="time" value="{{ $t }}" class="sr-only" @checked(old('date') === $d && old('time') === $t) @disabled(old('date', $date) !== $d) required>{{ $t }}</label>@endforeach
                        </div>
                    @endforeach
                    @error('time')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="b-name">{{ __('الاسم') }}</label><input id="b-name" name="customer_name" value="{{ old('customer_name', $member?->name) }}" class="input" required maxlength="120" autocomplete="name">@error('customer_name')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="b-phone">{{ __('الجوال') }}</label><input id="b-phone" name="customer_phone" value="{{ old('customer_phone', $member?->phone) }}" class="input" required dir="ltr" inputmode="tel" placeholder="05xxxxxxxx" autocomplete="tel">@error('customer_phone')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
                    <div class="sm:col-span-2"><label class="label" for="b-email">{{ __('البريد الإلكتروني') }} <span class="text-xs font-normal text-slate-500">({{ __('اختياري') }})</span></label><input id="b-email" name="customer_email" type="email" value="{{ old('customer_email') }}" class="input" dir="ltr" maxlength="150" autocomplete="email">@error('customer_email')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
                    <div class="sm:col-span-2"><label class="label" for="b-note">{{ __('ملاحظة') }} <span class="text-xs font-normal text-slate-500">({{ __('اختياري') }})</span></label><textarea id="b-note" name="note" rows="2" class="input" maxlength="500">{{ old('note') }}</textarea></div>
                </div>
                <div class="space-y-1 rounded-xl bg-slate-50 px-4 py-3 text-sm dark:bg-slate-800/60" data-policy>
                    @if ($covered($service))
                        <p class="font-semibold">{{ $service->gym_cover === 'pt' ? __('تُخصم جلسة من رصيد باقتك، ولا تدفع شيئًا.') : __('مشمولة في عضويتك، ولا تدفع شيئًا.') }}</p>
                    @elseif ($payNow > 0 && $payOnline)
                        <p class="font-semibold">{{ $service->prepay === 'full' ? __('تدفع :amount :cur الآن لتأكيد الحجز.', ['amount' => $money($payNow), 'cur' => $cur]) : __('تدفع عربونًا :amount :cur الآن لتأكيد الحجز، ويُخصم من فاتورتك.', ['amount' => $money($payNow), 'cur' => $cur]) }}</p>
                        <p class="text-slate-500">{{ __('يبقى الوقت محجوزًا لك :n دقيقة حتى يكتمل الدفع.', ['n' => $settings['pay_minutes']]) }}</p>
                    @elseif ((float) $service->price > 0)
                        <p class="font-semibold">{{ __('الدفع عند الموعد.') }}</p>
                    @endif
                    @if ($settings['cancel_hours'] > 0)<p class="text-slate-500">{{ __('يمكنك الإلغاء أو تغيير الموعد قبله بـ :n ساعة على الأقل من صفحة موعدك.', ['n' => $settings['cancel_hours']]) }}</p>@endif
                </div>
                <button class="btn btn-primary w-full">{{ $payNow > 0 && $payOnline ? __('متابعة إلى الدفع') : __('تأكيد الحجز') }}</button>
            </form>
            <script>
                // خدمة السيارة تغيّر المدة، فتُعاد الأوقات بأطول الخدمات المختارة
                function carService() { const u = new URL(location.href); u.searchParams.set('v', [...document.querySelectorAll('[data-car-service]')].map((x) => x.value).join(',')); u.searchParams.delete('date'); location.href = u; }
                function bookDay(d) { document.querySelectorAll('[data-day]').forEach((g) => { const on = g.dataset.day === d; g.hidden = !on; g.querySelectorAll('input').forEach((i) => { i.disabled = !on; if (!on) i.checked = false; }); }); }
            </script>
        @endif
    @endif
@endsection
