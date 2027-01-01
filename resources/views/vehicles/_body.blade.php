{{-- رسم الهيكل (TAS-2931): منظر علوي والأمام أعلى. $grades = {الجزء: 0 أصلي | 1 تجميلي | 2 جوهري | null لم يُحدد}، و$nums = {الجزء: رقم العيب}، و$edit يجعل الأجزاء أزرارًا --}}
@php
    $en = app()->getLocale() === 'en';
    $edit ??= false;
    $nums ??= [];
@endphp
<svg viewBox="20 -14 180 318" class="{{ $class ?? 'mx-auto h-72' }} stroke-slate-400 dark:stroke-slate-500" stroke-width="1.5" role="img" aria-label="{{ __('رسم الهيكل') }}" data-body-map>
    <text x="110" y="-3" text-anchor="middle" class="fill-slate-500 stroke-none text-[9px]">{{ __('الأمام') }}</text>
    @foreach (\App\Support\Vehicles::PANELS as $k => [$ar, $enL, $d, $cx, $cy])
        @php $g = $grades[$k] ?? null; @endphp
        <path d="{{ $d }}" class="fill-white dark:fill-slate-900 data-[grade=0]:fill-slate-100 data-[grade=1]:fill-slate-300 data-[grade=2]:fill-slate-800 dark:data-[grade=0]:fill-slate-800 dark:data-[grade=1]:fill-slate-500 dark:data-[grade=2]:fill-slate-200 data-[sel]:stroke-slate-900 data-[sel]:stroke-[3] dark:data-[sel]:stroke-white @if ($edit) cursor-pointer outline-none hover:stroke-slate-900 focus-visible:stroke-slate-900 dark:hover:stroke-white dark:focus-visible:stroke-white @endif" data-panel="{{ $k }}" data-grade="{{ $g ?? '' }}"
            @if ($edit) role="button" tabindex="0" @endif><title>{{ $en ? $enL : $ar }}</title></path>
        @if (! empty($nums[$k]))
            <circle cx="{{ $cx }}" cy="{{ $cy }}" r="8" class="pointer-events-none fill-white stroke-slate-900 dark:fill-slate-900 dark:stroke-white" />
            <text x="{{ $cx }}" y="{{ $cy + 3.5 }}" text-anchor="middle" class="pointer-events-none fill-slate-900 stroke-none text-[10px] font-bold dark:fill-white">{{ $nums[$k] }}</text>
        @endif
    @endforeach
</svg>
<div class="mt-2 flex flex-wrap justify-center gap-x-3 gap-y-1 text-xs text-slate-500">
    @foreach ([0 => 'أصلي', 1 => 'تجميلي (خدش، انبعاج، رش)', 2 => 'صبغ كامل أو مبدّل'] as $g => $l)
        <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm border border-slate-400 {{ ['bg-slate-100 dark:bg-slate-800', 'bg-slate-300 dark:bg-slate-500', 'bg-slate-800 dark:bg-slate-200'][$g] }}" aria-hidden="true"></span>{{ __($l) }}</span>
    @endforeach
</div>
