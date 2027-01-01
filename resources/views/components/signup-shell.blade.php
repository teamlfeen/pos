@props(['step', 'heading', 'subheading' => null, 'req' => null])
{{-- التسجيل على مراحل (TAS-2919): شريط تقدم بأسماء الخطوات، وتبديل اللغة يبقى في الخطوة ويحفظ اللغة في الطلب --}}
@php
    $en = app()->getLocale() === 'en';
    $steps = \App\Models\SignupRequest::STEPS;
    $at = array_search($step, $steps, true);
    $langUrl = $step === 'details' && ! $req
        ? route($en ? 'signup' : 'signup.en', request()->only('plan', 'cycle', 'type'))
        : request()->fullUrlWithQuery(['lang' => $en ? 'ar' : 'en']);
@endphp
<x-auth-shell :title="\App\Support\Brand::onMed() ? __('تسجيل منشأة طبية') : __('تسجيل متجر جديد')" :heading="$heading" :subheading="$subheading" :wide="$step === 'details' || $step === 'setup'">
    <x-slot:langSwitch>
        <a href="{{ $langUrl }}" hreflang="{{ $en ? 'ar' : 'en' }}" lang="{{ $en ? 'ar' : 'en' }}" class="rounded-full border border-slate-200 px-4 py-1.5 text-sm font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">{{ $en ? 'العربية' : 'English' }}</a>
    </x-slot:langSwitch>

    <nav class="mb-6" aria-label="{{ __('خطوات التسجيل') }}" data-signup-steps>
        <p class="mb-2 flex items-center justify-between text-xs text-slate-500">
            <span>{{ __('الخطوة :n من :total', ['n' => $at + 1, 'total' => count($steps)]) }}</span>
            <span class="font-semibold text-slate-900 dark:text-white">{{ __(\App\Models\SignupRequest::LABELS[$step]) }}</span>
        </p>
        <ol class="grid gap-1" style="grid-template-columns:repeat({{ count($steps) }},minmax(0,1fr))">
            @foreach ($steps as $i => $s)
                <li @class(['h-1.5 rounded-full', 'bg-slate-900 dark:bg-white' => $i <= $at, 'bg-slate-200 dark:bg-slate-800' => $i > $at])
                    title="{{ __(\App\Models\SignupRequest::LABELS[$s]) }}" @if ($i === $at) aria-current="step" @endif>
                    <span class="sr-only">{{ __(\App\Models\SignupRequest::LABELS[$s]) }}</span>
                </li>
            @endforeach
        </ol>
        <ol class="mt-2 hidden text-[11px] text-slate-500 sm:grid" style="grid-template-columns:repeat({{ count($steps) }},minmax(0,1fr))" aria-hidden="true">
            @foreach ($steps as $i => $s)
                <li @class(['truncate px-0.5 text-center', 'font-semibold text-slate-900 dark:text-white' => $i === $at])>{{ __(\App\Models\SignupRequest::LABELS[$s]) }}</li>
            @endforeach
        </ol>
    </nav>

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm dark:border-slate-700 dark:bg-slate-900" role="status">{{ session('status') }}</div>
    @endif
    @if (session('warning'))
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200" role="status">{{ session('warning') }}</div>
    @endif

    {{ $slot }}
</x-auth-shell>
