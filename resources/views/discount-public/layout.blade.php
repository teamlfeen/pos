{{-- غلاف صفحات بطاقات الخصم العامة (TAS-2984): اسم الشبكة وشعارها ورابط الدليل، وتبديل اللغة والوضع. $wide للدليل، و$map يحمّل الخريطة --}}
@php $en = app()->getLocale() === 'en'; $network = \App\Services\DiscountCards::title($est); $dirOn = \App\Services\DiscountCards::publicOn($est); @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    @include('partials.auth-head', ['title' => $title])
    @if ($noindex ?? false)<meta name="robots" content="noindex">@endif
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($map ?? false)@vite('resources/js/discount-map.js')@endif
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
@include('partials.toasts', ['withErrors' => false])
<header class="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <div @class(['mx-auto flex items-center justify-between gap-3 px-4 py-3', ($wide ?? false) ? 'max-w-6xl' : 'max-w-2xl'])>
        <a @if ($dirOn) href="{{ route('discount.directory', $est->public_id) }}" @endif class="flex min-w-0 items-center gap-2.5 font-bold">
            @if ($logo = $est->logoUrl())
                <img src="{{ $logo }}" alt="" class="size-10 shrink-0 rounded-xl bg-white object-contain p-0.5">
            @else
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-600 text-lg text-on-brand" aria-hidden="true">{{ mb_substr($network, 0, 1) }}</span>
            @endif
            <span class="truncate">{{ $network }}</span>
        </a>
        <div class="flex shrink-0 items-center gap-2">
            <a href="?{{ http_build_query(['lang' => $en ? 'ar' : 'en'] + request()->query()) }}" class="rounded-full border border-slate-200 px-3 py-1.5 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">{{ $en ? 'العربية' : 'English' }}</a>
            <button type="button" onclick="toggleTheme()" class="grid size-9 place-items-center rounded-full border border-slate-200 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800" title="{{ __('تبديل الوضع الفاتح/الداكن') }}" aria-label="{{ __('تبديل الوضع الفاتح/الداكن') }}">
                <svg class="size-4 dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
                <svg class="hidden size-4 dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
            </button>
        </div>
    </div>
</header>
<main @class(['mx-auto space-y-4 px-4 py-5', ($wide ?? false) ? 'max-w-6xl' : 'max-w-2xl'])>
    @yield('content')
    <x-made-with-lfeen :est="$est" class="text-slate-500" />
</main>
</body>
</html>
