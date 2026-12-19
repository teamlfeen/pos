{{-- طريقة الطلب في الرأس بين الاسم والسلة (TAS-3442): طريقة واحدة اسمها فقط، وأكثر من طريقة قائمة منسدلة، والشرح تحت الرأس --}}
@php
    $wayIcon = $d['ways_icon'] ?? 'side';
    $wayOne = count($wayList) === 1;
@endphp
<div class="relative flex h-10 min-w-0 max-w-[45%] shrink items-center max-sm:order-last max-sm:max-w-none max-sm:basis-full gap-1.5 rounded-full border border-current/25 ps-3 {{ $wayOne ? 'pe-3' : 'pe-8' }} text-xs font-bold sm:max-w-[16rem] sm:text-sm" data-menu-ways data-way-pick="{{ $wayOne ? 'one' : 'list' }}" data-way-icon="{{ $wayIcon }}">
    @if ($wayIcon !== 'none')
        {{-- قبل الاختيار أيقونة عامة، ثم أيقونة الطريقة المختارة --}}
        @if (! $wayOne)<svg class="size-4 shrink-0" data-way-ico="" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10"/></svg>@endif
        @foreach ($wayList as $k => $w)
            <svg @class(['size-4 shrink-0', 'hidden' => ! $wayOne]) data-way-ico="{{ $k }}" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $wayIcons[$k] ?? '' }}"/></svg>
        @endforeach
    @endif
    @if ($wayOne)
        <span class="truncate" data-way-one="{{ array_key_first($wayList) }}">{{ reset($wayList)['label'] }}</span>
    @else
        <label for="mWaySel" class="sr-only">{{ __('طريقة الطلب') }}</label>
        {{-- القائمة الأصلية للمتصفح: تفتح منتقي النظام على الجوال، والنص المختار يُقتطع بلا التفاف --}}
        <select id="mWaySel" @disabled(! $ways) class="absolute inset-0 size-full cursor-pointer appearance-none truncate rounded-full border-0 bg-transparent py-0 pe-8 {{ $wayIcon !== 'none' ? 'ps-8' : 'ps-3' }} text-xs font-bold text-current focus:ring-2 focus:ring-current/40 disabled:cursor-default sm:text-sm [&>option]:bg-white [&>option]:text-slate-900 dark:[&>option]:bg-slate-900 dark:[&>option]:text-slate-100" data-way-select>
            <option value="" disabled selected>{{ __('طريقة الطلب') }}</option>
            @foreach ($wayList as $k => $w)<option value="{{ $k }}">{{ $w['label'] }}</option>@endforeach
        </select>
        {{-- يحجز عرض الطريقة المختارة فتتسع الحبة لها على سطح المكتب، وعلى الجوال سطر كامل تحت الاسم --}}
        <span class="invisible truncate" aria-hidden="true" data-way-name data-way-empty="{{ __('طريقة الطلب') }}">{{ __('طريقة الطلب') }}</span>
        <svg class="pointer-events-none absolute end-3 size-3.5 opacity-70" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
    @endif
</div>
