{{-- قالب مجتمع تجار لفين (TAS-3768): رأس مركز المساعدة نفسه (الشعار والبحث واللغة والمظهر)، ووسوم الفهرسة (canonical وhreflang وJSON-LD)، وتذييل الصفحات العامة --}}
@props(['title', 'description' => null, 'canonical' => null, 'switch', 'crumbs' => [], 'q' => '', 'jsonld' => null, 'noindex' => false])
@php
    $en = app()->getLocale() === 'en';
    $C = \App\Services\Community::class;
    $app = \App\Support\Brand::name();
    $canonical ??= url()->current();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title === __('مجتمع تجار لفين') ? $title : $title.' — '.__('مجتمع تجار لفين') }}</title>
    @if ($description)<meta name="description" content="{{ \Illuminate\Support\Str::limit($description, 160) }}">@endif
    @if ($noindex)<meta name="robots" content="noindex, follow">@endif
    <link rel="canonical" href="{{ $canonical }}">
    <link rel="alternate" hreflang="{{ $en ? 'en' : 'ar' }}" href="{{ $canonical }}">
    <link rel="alternate" hreflang="{{ $en ? 'ar' : 'en' }}" href="{{ $switch }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:url" content="{{ $canonical }}">
    @if ($description)<meta property="og:description" content="{{ \Illuminate\Support\Str::limit($description, 200) }}">@endif
    <meta property="og:site_name" content="{{ __('مجتمع تجار لفين') }}">
    @if ($jsonld)<script type="application/ld+json">{!! json_encode($jsonld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>@endif
    <script>
        if (localStorage.theme === 'dark') {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:start-2 focus:top-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-3 focus:py-2 focus:text-slate-900">{{ __('تخطَّ إلى المحتوى') }}</a>
@include('partials.toasts', ['withErrors' => true])
<header class="sticky top-0 z-30 border-b border-slate-200 bg-white/90 backdrop-blur dark:border-slate-800 dark:bg-slate-950/90 print:hidden">
    <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
        <a href="{{ $C::url('home') }}" class="flex shrink-0 items-center gap-2.5">
            <x-lfeen-logo class="h-7 w-auto text-slate-950 dark:text-white" />
            <span class="hidden border-s border-slate-300 ps-2.5 text-sm font-bold sm:inline dark:border-slate-700">{{ __('مجتمع التجار') }}</span>
        </a>
        <form action="{{ $C::url('home') }}" method="GET" role="search" class="relative ms-2 hidden max-w-sm flex-1 md:block">
            <label class="sr-only" for="ch-q">{{ __('ابحث في المجتمع') }}</label>
            <svg class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/></svg>
            <input id="ch-q" type="search" name="q" value="{{ $q }}" autocomplete="off" class="input !rounded-full !py-2 !ps-9 text-sm" placeholder="{{ __('ابحث في أسئلة التجار…') }}">
        </form>
        <nav class="ms-auto flex shrink-0 items-center gap-0.5 sm:gap-1" aria-label="{{ __('روابط') }}">
            <a href="{{ \App\Support\HelpCenter::url('home') }}" class="hidden rounded-full px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-100 sm:inline dark:text-slate-300 dark:hover:bg-slate-800">{{ __('مركز المساعدة') }}</a>
            <a href="{{ $switch }}" hreflang="{{ $en ? 'ar' : 'en' }}" lang="{{ $en ? 'ar' : 'en' }}" class="rounded-full px-2 py-1.5 text-sm text-slate-600 hover:bg-slate-100 sm:px-3 dark:text-slate-300 dark:hover:bg-slate-800">{{ $en ? 'العربية' : 'English' }}</a>
            <button type="button" class="grid size-9 place-items-center rounded-full text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800" data-community-theme aria-label="{{ __('الوضع الداكن') }}">
                <svg class="size-5 dark:hidden" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 14.5A8 8 0 019.5 4a8 8 0 1010.5 10.5z"/></svg>
                <svg class="hidden size-5 dark:block" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
            </button>
            @auth
                <a href="{{ route('dashboard') }}" class="btn btn-ghost hidden whitespace-nowrap !rounded-full !px-3 !py-1.5 text-sm sm:!px-4 sm:inline-flex">{{ __('لوحة التحكم') }}</a>
            @else
                <a href="{{ route('login') }}" class="btn btn-ghost whitespace-nowrap !rounded-full !px-3 !py-1.5 text-sm sm:!px-4">{{ __('تسجيل الدخول') }}</a>
            @endauth
        </nav>
    </div>
</header>

<main id="main">
    @if ($crumbs)
        <nav class="mx-auto max-w-6xl px-4 pt-6 text-sm text-slate-500 dark:text-slate-400" aria-label="{{ __('مسار التنقل') }}">
            <ol class="flex flex-wrap items-center gap-1.5">
                <li><a href="{{ $C::url('home') }}" class="hover:text-slate-900 hover:underline dark:hover:text-white">{{ __('مجتمع التجار') }}</a></li>
                @foreach ($crumbs as [$label, $url])
                    <li aria-hidden="true" class="text-slate-300 dark:text-slate-600">{{ $en ? '›' : '‹' }}</li>
                    <li class="min-w-0">@if ($url)<a href="{{ $url }}" class="hover:text-slate-900 hover:underline dark:hover:text-white">{{ $label }}</a>@else<span class="line-clamp-1 text-slate-700 dark:text-slate-200" aria-current="page">{{ $label }}</span>@endif</li>
                @endforeach
            </ol>
        </nav>
    @endif
    {{ $slot }}
</main>
<div class="mt-16">@include('platform.partials.legal-footer')</div>
@include('platform.partials.cookie-notice')
@include('partials.open-form')
<script>
    document.querySelector('[data-community-theme]')?.addEventListener('click', () => {
        const dark = document.documentElement.classList.toggle('dark');
        localStorage.theme = dark ? 'dark' : 'light';
    });
</script>
</body>
</html>
