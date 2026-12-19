{{-- البنك بشعاره واسمه (TAS-3357): من الآيبان أولًا ثم من الاسم المحفوظ. الشعار في مربع أبيض ثابت الحجم فيظهر في الوضع الداكن، والبنك بلا شعار بأول حرف --}}
@props(['iban' => null, 'name' => null, 'size' => 'md', 'label' => true, 'fallback' => null])
@php
    $bank = \App\Support\Banks::resolve($iban, $name);
    $text = $bank ? __($bank['name']) : ($name ?: $fallback);
    $box = ['sm' => 'h-5 w-9 rounded', 'md' => 'h-7 w-12 rounded-md', 'lg' => 'h-9 w-16 rounded-lg'][$size] ?? 'h-7 w-12 rounded-md';
@endphp
@if ($text)
    <span {{ $attributes->class('inline-flex min-w-0 max-w-full items-center gap-2 align-middle') }} data-bank="{{ $bank['code'] ?? '' }}">
        @if ($bank || $name)
            <span @class(['inline-flex shrink-0 items-center justify-center overflow-hidden border border-slate-200 dark:border-slate-700', $box, 'bg-white p-0.5' => $bank['logo'] ?? null, 'bg-slate-100 text-xs font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300' => ! ($bank['logo'] ?? null)]) aria-hidden="true">
                @if ($bank['logo'] ?? null)<img src="{{ $bank['logo'] }}" alt="" class="max-h-full max-w-full object-contain" loading="lazy" decoding="async">@else{{ \App\Support\Banks::initial($text) }}@endif
            </span>
        @endif
        @if ($label)<span class="min-w-0 truncate">{{ $text }}</span>@endif
    </span>
@endif
