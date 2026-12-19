{{-- إعداد ثبّتته المنصة (TAS-3020): يظهر للتاجر بجانب الإعداد المقفل مع السبب --}}
@props(['lock' => null, 'control' => null])
@if ($lock)
    <p {{ $attributes->merge(['class' => 'flex items-start gap-1.5 text-xs text-slate-600 dark:text-slate-300']) }} data-platform-lock="{{ $control }}">
        <svg class="mt-px size-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
        <span>{{ __('ثبّتته إدارة المنصة') }}@if ($lock['reason'] ?? null): {{ $lock['reason'] }}@endif</span>
    </p>
@endif
