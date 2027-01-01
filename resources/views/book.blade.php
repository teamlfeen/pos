{{-- صفحة الحجز العامة لمركز صيانة (رابط موقّع): يختار العميل اليوم والوقت المتاح ويكتب اسمه وجواله --}}
@php
    $tz = config('app.display_timezone');
    $dayNames = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
    $kindItem = match ($center->service_kind) { 'vehicle' => __('المركبة'), 'device' => __('الجهاز'), 'tailoring' => __('القطعة'), default => __('الجهاز / المركبة') };
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('احجز موعدًا في :center', ['center' => $center->name]) }}</title>
    <script>if ((localStorage.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : '')) === 'dark') document.documentElement.classList.add('dark');</script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
<main class="mx-auto max-w-md p-5">
    <div class="mb-6 flex items-center gap-3">
        <div class="grid size-12 place-items-center rounded-2xl bg-brand-600 text-2xl font-bold text-on-brand">{{ mb_substr($est->displayBrand(), 0, 1) }}</div>
        <div><div class="text-lg font-bold">{{ $est->displayBrand() }}</div><div class="text-sm text-slate-500">{{ $center->name }} · {{ $center->branch->name }}</div></div>
    </div>

    @if (! empty($done))
        <div class="card space-y-3 text-center">
            <div class="mx-auto grid size-14 place-items-center rounded-full bg-emerald-100 text-2xl text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">✓</div>
            <h1 class="text-2xl font-bold">{{ __('حُجز موعدك') }}</h1>
            @php $at = $done->starts_at->timezone($tz); @endphp
            <p class="text-lg"><b>{{ __($dayNames[$at->dayOfWeek]) }} {{ $at->format('Y-m-d') }}</b> · <b class="tabular-nums" dir="ltr">{{ $at->format('H:i') }}</b></p>
            <p class="text-slate-600 dark:text-slate-300">{{ __('ننتظرك في :center. إن تعذّر حضورك فأبلغنا لنتيح الوقت لغيرك.', ['center' => $center->name]) }}</p>
            <p class="text-xs text-slate-500">{{ __('يمكنك إغلاق هذه الصفحة.') }}</p>
        </div>
    @elseif ($days->isEmpty())
        <div class="card text-center text-slate-500">{{ __('لا أوقات متاحة للحجز حاليًا. تواصل مع المركز.') }}</div>
    @else
        <h1 class="mb-3 text-xl font-bold">{{ __('احجز موعدًا') }}</h1>
        <form method="POST" action="{{ $action }}" class="card space-y-4">
            @csrf
            <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off">
            <div>
                <div class="label">{{ __('اليوم') }}</div>
                <div class="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1">
                    @foreach ($days as $d => $s)
                        @php $c = \Carbon\CarbonImmutable::parse($d, $tz); @endphp
                        <label class="chip shrink-0 cursor-pointer flex-col !gap-0 !rounded-xl !px-3 !py-1.5"><input type="radio" name="date" value="{{ $d }}" class="sr-only" @checked(old('date', $date) === $d) onchange="bookDay(this.value)" required>
                            <span class="text-xs">{{ $c->isToday() ? __('اليوم') : ($c->isTomorrow() ? __('غدًا') : __($dayNames[$c->dayOfWeek])) }}</span><span class="font-semibold tabular-nums">{{ $c->format('m/d') }}</span></label>
                    @endforeach
                </div>
            </div>
            <div>
                <div class="label">{{ __('الوقت') }}</div>
                @foreach ($days as $d => $s)
                    <div class="grid grid-cols-4 gap-1.5" data-day="{{ $d }}" @if (old('date', $date) !== $d) hidden @endif>
                        @foreach ($s as $t => $left)<label class="chip cursor-pointer justify-center tabular-nums" dir="ltr"><input type="radio" name="time" value="{{ $t }}" class="sr-only" @checked(old('date') === $d && old('time') === $t) @disabled(old('date', $date) !== $d) required>{{ $t }}</label>@endforeach
                    </div>
                @endforeach
                @error('time')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div><label class="label" for="b-name">{{ __('الاسم') }}</label><input id="b-name" name="customer_name" value="{{ old('customer_name') }}" class="input" required maxlength="120" autocomplete="name">@error('customer_name')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="b-phone">{{ __('الجوال') }}</label><input id="b-phone" name="customer_phone" value="{{ old('customer_phone') }}" class="input" required dir="ltr" inputmode="tel" placeholder="05xxxxxxxx" autocomplete="tel">@error('customer_phone')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="b-item">{{ $kindItem }} <span class="text-xs font-normal text-slate-500">({{ __('اختياري') }})</span></label><input id="b-item" name="item" value="{{ old('item') }}" class="input" maxlength="150"></div>
            <div><label class="label" for="b-note">{{ __('المطلوب') }} <span class="text-xs font-normal text-slate-500">({{ __('اختياري') }})</span></label><textarea id="b-note" name="note" rows="2" class="input" maxlength="500">{{ old('note') }}</textarea></div>
            <button class="btn btn-primary w-full">{{ __('تأكيد الحجز') }}</button>
        </form>
        <script>
            function bookDay(d) { document.querySelectorAll('[data-day]').forEach((g) => { const on = g.dataset.day === d; g.hidden = !on; g.querySelectorAll('input').forEach((i) => { i.disabled = !on; if (!on) i.checked = false; }); }); }
        </script>
    @endif
    <x-made-with-lfeen :est="$est" class="text-slate-500" />
</main>
</body>
</html>
