{{-- صفحة العميل لموعده (TAS-2981): التفاصيل والحالة، والدخول عن بعد، ودفع العربون، والإضافة إلى التقويم، والإلغاء وإعادة الجدولة بسياسة المنشأة --}}
@extends('booking.layout', ['title' => __('موعدك :n', ['n' => $a->number])])
@php
    $tz = config('app.display_timezone');
    $at = $a->starts_at->copy()->timezone($tz);
    $cur = \App\Support\Currency::symbol($est->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $dayNames = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
@endphp
@section('content')
    <section class="card space-y-4" data-appointment="{{ $a->status }}">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-xl font-bold">{{ $a->service->displayName() }}</h1>
                <p class="text-sm text-slate-500">{{ $a->provider->displayName() }}@if ($a->provider->displayTitle()) · {{ $a->provider->displayTitle() }}@endif</p>
            </div>
            <span class="{{ $a->tone() }} shrink-0">{{ $a->statusLabel() }}</span>
        </div>
        <dl class="grid grid-cols-2 gap-3 text-sm">
            <div><dt class="text-slate-500">{{ __('التاريخ') }}</dt><dd class="font-semibold">{{ __($dayNames[$at->dayOfWeek]) }} <span dir="ltr" class="tabular-nums">{{ $at->format('Y-m-d') }}</span></dd></div>
            <div><dt class="text-slate-500">{{ __('الوقت') }}</dt><dd class="font-semibold tabular-nums" dir="ltr">{{ $at->format('H:i') }} – {{ $a->ends_at->copy()->timezone($tz)->format('H:i') }}</dd></div>
            <div><dt class="text-slate-500">{{ __('النوع') }}</dt><dd class="font-semibold">{{ __(\App\Models\Appointment::MODES[$a->mode]) }}</dd></div>
            <div><dt class="text-slate-500">{{ $a->mode === 'remote' ? __('المنشأة') : __('المكان') }}</dt><dd class="font-semibold">{{ $a->branch?->name }}</dd></div>
            <div><dt class="text-slate-500">{{ __('رقم الموعد') }}</dt><dd class="font-semibold tabular-nums" dir="ltr">{{ $a->number }}</dd></div>
            @if ((float) $a->price > 0)<div><dt class="text-slate-500">{{ __('السعر') }}</dt><dd class="font-semibold tabular-nums">{{ $money($a->price) }} {{ $cur }}@if ((float) $a->paid > 0) <span class="text-xs font-normal text-slate-500">({{ __('دفعت :amount', ['amount' => $money($a->paid)]) }})</span>@endif</dd></div>@endif
        </dl>

        @if ($a->vehicles)
            <div class="space-y-1.5" data-vehicles>
                <h2 class="text-sm font-semibold">{{ count($a->vehicles) > 1 ? __('السيارات (:n)', ['n' => count($a->vehicles)]) : __('السيارة') }}</h2>
                @foreach ($a->vehicles as $v)
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700">
                        <div class="min-w-0"><span class="font-semibold">{{ $v['make'] }}</span>@if ($v['plate'] ?? null) <span class="badge" dir="auto">{{ $v['plate'] }}</span>@endif
                            @if ($v['note'] ?? null)<p class="truncate text-xs text-slate-500">{{ $v['note'] }}</p>@endif</div>
                        <span class="shrink-0 text-slate-500">{{ $v['service'] }}</span>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($a->status === 'pending_payment')
            <div class="rounded-xl border border-slate-900 px-4 py-3 text-sm dark:border-white" data-pay-box>
                @if ($payable)
                    <p class="font-semibold">{{ __('أكمل دفع :amount :cur لتأكيد الحجز قبل :time.', ['amount' => $money($a->pay_amount), 'cur' => $cur, 'time' => $a->hold_until->copy()->timezone($tz)->format('H:i')]) }}</p>
                    <form method="POST" action="{{ route('booking.pay', $a->token) }}" class="mt-2">@csrf<button class="btn btn-primary w-full">{{ __('ادفع الآن') }}</button></form>
                @else
                    <p class="font-semibold">{{ __('انتهت مهلة الدفع. احجز الموعد من جديد.') }}</p>
                @endif
            </div>
        @endif

        @if ($a->mode === 'remote' && $a->status === 'booked')
            <div class="space-y-2 rounded-xl bg-slate-50 px-4 py-3 text-sm dark:bg-slate-800/60" data-join>
                @if ($a->meeting_url)
                    @if ($a->canJoin())
                        <a href="{{ $a->meeting_url }}" target="_blank" rel="noopener" class="btn btn-primary w-full">{{ __('ادخل إلى الموعد الآن') }}</a>
                    @else
                        <button type="button" class="btn btn-ghost w-full" disabled>{{ __('ادخل إلى الموعد') }}</button>
                        <p class="text-slate-500">{{ __('يعمل الزر قبل الموعد بعشر دقائق. الرابط يفتح في المتصفح بلا تطبيق؛ اسمح باستخدام الكاميرا والميكروفون.') }}</p>
                    @endif
                @else
                    <p class="text-slate-500">{{ __('يرسل لك مقدم الخدمة رابط الدخول قبل الموعد.') }}</p>
                @endif
            </div>
        @endif

        @if ($a->status === 'booked')
            <a href="{{ route('booking.ics', $a->token) }}" class="btn btn-ghost w-full" data-ics>{{ __('أضف إلى التقويم') }}</a>
        @endif
        @if ($a->status === 'cancelled' && (float) $a->paid > 0)
            <p class="text-sm text-slate-500">{{ __('المبلغ المدفوع رصيد لك يُخصم من زيارتك القادمة، أو تواصل مع المنشأة لرده.') }}</p>
        @endif
    </section>

    @if ($canReschedule && $days)
        <details class="card" data-reschedule>
            <summary class="cursor-pointer font-bold">{{ __('تغيير الموعد') }}</summary>
            <form method="POST" action="{{ route('booking.reschedule', $a->token) }}" class="mt-3 space-y-3">
                @csrf
                <div class="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1">
                    @foreach ($days as $d => $times)
                        @php $c = \Carbon\CarbonImmutable::parse($d, $tz); @endphp
                        <label class="chip relative shrink-0 cursor-pointer flex-col !gap-0 !rounded-xl !px-3 !py-1.5"><input type="radio" name="date" value="{{ $d }}" class="sr-only" @checked($loop->first) onchange="bookDay(this.value)" required>
                            <span class="text-xs">{{ $c->isToday() ? __('اليوم') : ($c->isTomorrow() ? __('غدًا') : __($dayNames[$c->dayOfWeek])) }}</span><span class="font-semibold tabular-nums" dir="ltr">{{ $c->format('d/m') }}</span></label>
                    @endforeach
                </div>
                @foreach ($days as $d => $times)
                    <div class="grid grid-cols-4 gap-1.5 sm:grid-cols-6" data-day="{{ $d }}" @unless ($loop->first) hidden @endunless>
                        @foreach ($times as $t => $ids)<label class="chip relative cursor-pointer justify-center tabular-nums" dir="ltr"><input type="radio" name="time" value="{{ $t }}" class="sr-only" @disabled(! $loop->parent->first) required>{{ $t }}</label>@endforeach
                    </div>
                @endforeach
                <p class="text-xs text-slate-500">{{ __('يمكنك تغيير الموعد :times بحد أقصى.', ['times' => \App\Services\Bookings::timesLabel($settings['max_reschedules'])]) }}</p>
                <button class="btn btn-primary w-full">{{ __('تأكيد الموعد الجديد') }}</button>
            </form>
            <script>
                function bookDay(d) { document.querySelectorAll('[data-day]').forEach((g) => { const on = g.dataset.day === d; g.hidden = !on; g.querySelectorAll('input').forEach((i) => { i.disabled = !on; if (!on) i.checked = false; }); }); }
            </script>
        </details>
    @endif

    @if ($canCancel)
        <form method="POST" action="{{ route('booking.cancel', $a->token) }}" class="text-center" onsubmit="return confirm(@js(__('إلغاء الموعد؟')))" data-cancel>
            @csrf
            <button class="text-sm font-semibold text-rose-600 hover:underline">{{ __('إلغاء الموعد') }}</button>
        </form>
    @elseif ($a->isOpen())
        <p class="text-center text-xs text-slate-500">{{ $canReschedule ? __('مضى وقت الإلغاء المسموح. تواصل مع المنشأة.') : __('مضى وقت الإلغاء أو التغيير المسموح. للتعديل تواصل مع المنشأة.') }}</p>
    @endif

    @if (in_array($a->status, ['cancelled', 'no_show'], true) || $a->starts_at->isPast())
        <a href="{{ \App\Services\Bookings::publicUrl($est) }}" class="btn btn-ghost w-full">{{ __('احجز موعدًا جديدًا') }}</a>
    @endif
@endsection
