@props(['range' => null, 'search' => null, 'keep' => []])
{{-- شريط فلاتر موحّد فوق الجداول: فترة سريعة + من/إلى + حقول خاصة بالشاشة (slot) + بحث --}}
@php
    $tz = config('app.display_timezone');
    $now = now($tz);
    $quick = [
        'اليوم' => [$now->toDateString(), $now->toDateString()],
        'هذا الأسبوع' => [$now->copy()->startOfWeek(\Carbon\Carbon::SUNDAY)->toDateString(), $now->toDateString()],
        'هذا الشهر' => [$now->copy()->startOfMonth()->toDateString(), $now->toDateString()],
        'الشهر الماضي' => [$now->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $now->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
        'هذه السنة' => [$now->copy()->startOfYear()->toDateString(), $now->toDateString()],
    ];
@endphp
<form method="GET" {{ $attributes->merge(['class' => 'filters card mb-4 flex flex-wrap items-end gap-2 !p-3']) }}>
    @foreach ($keep as $k => $v)@if ($v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
    @if ($range)
        <div class="w-full flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-xs sm:w-auto dark:bg-slate-800">
            @foreach ($quick as $label => [$a, $b])
                <button type="button" onclick="const f = this.form; f.from.value = '{{ $a }}'; f.to.value = '{{ $b }}'; f.requestSubmit()" @class(['rounded-lg px-3 py-1.5', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $range->dates() === [$a, $b], 'text-slate-500 hover:text-slate-900 dark:hover:text-white' => $range->dates() !== [$a, $b]])>{{ __($label) }}</button>
            @endforeach
        </div>
        <div><label class="label !text-xs">{{ __('من') }}</label><input type="date" name="from" value="{{ $range->from->toDateString() }}" class="input !w-40"></div>
        <div><label class="label !text-xs">{{ __('إلى') }}</label><input type="date" name="to" value="{{ $range->to->toDateString() }}" class="input !w-40"></div>
    @endif
    {{ $slot }}
    @if ($search !== null)
        <div class="min-w-48 flex-1"><label class="label !text-xs">{{ __('بحث') }}</label><input name="q" value="{{ request('q') }}" class="input" placeholder="{{ $search }}"></div>
    @endif
    <button class="btn btn-primary">{{ __('تطبيق') }}</button>
    @if (collect(request()->except('page'))->except(array_keys($keep))->filter()->isNotEmpty())
        <a href="{{ url()->current().($keep ? '?'.http_build_query(array_filter($keep)) : '') }}" class="btn btn-ghost">{{ __('مسح') }}</a>
    @endif
</form>
