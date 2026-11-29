<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ $title ?? __('إدارة المنصة') }} — {{ __('إدارة :app', ['app' => config('app.name')]) }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <script>window.I18N = {{ Js::from(\App\Support\JsLang::current()) }}; window.__ ??= (s) => (window.I18N && window.I18N[s]) || s;</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
@php
    $links = [
        ['admin.dashboard', 'نظرة عامة'],
        ['admin.stores.index', 'المتاجر'],
        ['admin.plans.index', 'الباقات والأسعار'],
        ['admin.addons.index', 'أسعار الإضافات'],
        ['admin.payments.index', 'المدفوعات الإلكترونية'],
        ['admin.data-requests.index', 'طلبات البيانات'],
    ];
    $admin = auth('platform')->user();
@endphp
<header class="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3">
        <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2 font-bold">
            <x-brand-mark class="grid size-9 place-items-center rounded-xl bg-slate-900 text-white dark:bg-white dark:text-slate-900" />
            <span>{{ __('إدارة المنصة') }}</span>
        </a>
        <nav class="order-last flex w-full gap-1 overflow-x-auto text-sm sm:order-none sm:w-auto">
            @foreach ($links as [$route, $label])
                @php $on = request()->routeIs($route === 'admin.dashboard' ? $route : str_replace('.index', '.*', $route)); @endphp
                <a href="{{ route($route) }}" @class(['whitespace-nowrap rounded-lg px-3 py-1.5', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $on, 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' => ! $on]) @if ($on) aria-current="page" @endif>{{ __($label) }}</a>
            @endforeach
        </nav>
        <div class="ms-auto flex items-center gap-2">
            <a href="{{ route('welcome') }}" class="hidden text-sm text-slate-500 hover:underline sm:inline" target="_blank">{{ __('الصفحة الرئيسية') }}</a>
            <button type="button" onclick="toggleTheme()" class="grid size-9 place-items-center rounded-full border border-slate-200 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" title="{{ __('الوضع الفاتح/الداكن') }}" aria-label="{{ __('الوضع الفاتح/الداكن') }}">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
            </button>
            <span class="hidden text-sm sm:inline">{{ $admin?->name }}</span>
            <form method="POST" action="{{ route('admin.logout') }}">@csrf<button class="btn btn-ghost">{{ __('خروج') }}</button></form>
        </div>
    </div>
</header>
<main class="mx-auto max-w-7xl p-4 sm:p-6">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $title ?? __('إدارة المنصة') }}</h1>
            @isset($subtitle)<p class="mt-1 text-sm text-slate-500">{{ $subtitle }}</p>@endisset
        </div>
        @isset($actions)<div class="flex flex-wrap gap-2">{{ $actions }}</div>@endisset
    </div>
    @if (session('status'))
        <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-300">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif
    {{ $slot }}
</main>
@include('partials.open-form')
</body>
</html>
