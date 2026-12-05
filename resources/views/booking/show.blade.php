{{-- صفحة الحجز العامة (TAS-2981): الفرع ← الخدمة ← حضوري أو عن بعد ← مقدم الخدمة ← اليوم والوقت ← البيانات، ثم الدفع إن طُلب عربون --}}
@extends('booking.layout', ['title' => __('احجز موعدًا')])
@php
    $tz = config('app.display_timezone');
    $cur = \App\Support\Currency::symbol($est->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $dayNames = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
    $q = fn (array $over) => route('booking.show', ['establishment' => $est->public_id] + array_filter(array_merge([
        'branch' => $branch?->public_id, 'service' => $service?->public_id, 'mode' => $mode ?? null, 'provider' => $provider?->public_id ?? null,
    ], $over), fn ($v) => $v !== null && $v !== ''));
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
                    @if ($sv->description)<p class="mt-0.5 text-sm text-slate-500">{{ $sv->description }}</p>@endif
                    <div class="mt-1.5 flex flex-wrap gap-1.5 text-xs">
                        <span class="badge">{{ __(':n دقيقة', ['n' => $sv->duration]) }}</span>
                        @foreach ($sv->modeList() as $m)<span class="badge">{{ __(\App\Models\Appointment::MODES[$m]) }}</span>@endforeach
                        @if ($sv->payNow() > 0 && $payOnline)<span class="badge font-semibold">{{ $sv->prepay === 'full' ? __('الدفع عند الحجز') : __('عربون :amount :cur', ['amount' => $money($sv->payNow()), 'cur' => $cur]) }}</span>@endif
                    </div>
                </div>
                @if ((float) $sv->price > 0)<div class="shrink-0 font-bold tabular-nums">{{ $money($sv->price) }} <span class="text-xs font-normal text-slate-500">{{ $cur }}</span></div>@endif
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
            <h2 class="font-bold">{{ __('مقدم الخدمة') }}</h2>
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
                <div>
                    <h2 class="mb-2 font-bold">{{ __('التاريخ') }}</h2>
                    <div class="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1">
                        @foreach ($days as $d => $times)
                            @php $c = \Carbon\CarbonImmutable::parse($d, $tz); @endphp
                            <label class="chip relative shrink-0 cursor-pointer flex-col !gap-0 !rounded-xl !px-3 !py-1.5"><input type="radio" name="date" value="{{ $d }}" class="sr-only" @checked(old('date', $date) === $d) onchange="bookDay(this.value)" required>
                                <span class="text-xs">{{ $c->isToday() ? __('اليوم') : ($c->isTomorrow() ? __('غدًا') : __($dayNames[$c->dayOfWeek])) }}</span><span class="font-semibold tabular-nums" dir="ltr">{{ $c->format('d/m') }}</span></label>
                        @endforeach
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
                    <div><label class="label" for="b-name">{{ __('الاسم') }}</label><input id="b-name" name="customer_name" value="{{ old('customer_name') }}" class="input" required maxlength="120" autocomplete="name">@error('customer_name')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="b-phone">{{ __('الجوال') }}</label><input id="b-phone" name="customer_phone" value="{{ old('customer_phone') }}" class="input" required dir="ltr" inputmode="tel" placeholder="05xxxxxxxx" autocomplete="tel">@error('customer_phone')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
                    <div class="sm:col-span-2"><label class="label" for="b-email">{{ __('البريد الإلكتروني') }} <span class="text-xs font-normal text-slate-500">({{ __('اختياري') }})</span></label><input id="b-email" name="customer_email" type="email" value="{{ old('customer_email') }}" class="input" dir="ltr" maxlength="150" autocomplete="email">@error('customer_email')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
                    <div class="sm:col-span-2"><label class="label" for="b-note">{{ __('ملاحظة') }} <span class="text-xs font-normal text-slate-500">({{ __('اختياري') }})</span></label><textarea id="b-note" name="note" rows="2" class="input" maxlength="500">{{ old('note') }}</textarea></div>
                </div>
                <div class="space-y-1 rounded-xl bg-slate-50 px-4 py-3 text-sm dark:bg-slate-800/60" data-policy>
                    @if ($payNow > 0 && $payOnline)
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
                function bookDay(d) { document.querySelectorAll('[data-day]').forEach((g) => { const on = g.dataset.day === d; g.hidden = !on; g.querySelectorAll('input').forEach((i) => { i.disabled = !on; if (!on) i.checked = false; }); }); }
            </script>
        @endif
    @endif
@endsection
