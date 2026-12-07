<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ isset($title) ? __($title) : __('لوحة المنصة') }} — {{ __('لوحة منصة لفين') }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <script>window.I18N = {{ Js::from(\App\Support\JsLang::current()) }}; window.__ ??= (s) => (window.I18N && window.I18N[s]) || s;</script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
@php
    // لوحة المنصة (TAS-2948): قائمة جانبية بمجموعات وعدادات وبحث، وتصير درجًا على الجوال والتابلت
    $admin = auth('platform')->user();
    $groups = \App\Platform\AdminNav::visible($admin);
    $counts = \App\Platform\AdminNav::counts();
    $active = \App\Platform\AdminNav::active(request()->route()?->getName());
    // صلاحية المشرف في الصفحة الحالية: «عرض فقط» تظهر بجانب العنوان (TAS-3177)
    $pageArea = \App\Platform\AdminAccess::areaOf(request()->route()?->getName());
    $viewOnly = $admin && $pageArea && $admin->levelIn($pageArea) === 'view';
    $badge = fn (?string $key) => ($n = (int) ($key ? $counts[$key] ?? 0 : 0))
        ? '<span class="nav-count" aria-label="'.e(__('بانتظار الإجراء: :n', ['n' => $n])).'">'.($n > 99 ? '99+' : $n).'</span>' : '';
    $other = app()->getLocale() === 'ar' ? 'en' : 'ar';
@endphp
<div class="flex min-h-screen">
    <div id="adminScrim" class="fixed inset-0 z-40 hidden bg-slate-950/50 lg:hidden" onclick="adminNav(false)" aria-hidden="true"></div>
    <aside id="adminSide" class="fixed inset-y-0 start-0 z-50 flex w-72 -translate-x-full flex-col border-e border-slate-200 bg-white transition-transform rtl:translate-x-full lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:translate-x-0 lg:rtl:translate-x-0 dark:border-slate-800 dark:bg-slate-900 print:hidden" aria-label="{{ __('قائمة لوحة المنصة') }}" data-admin-side>
        <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <a href="{{ route('admin.dashboard') }}" class="flex min-w-0 flex-1 items-center gap-3" data-admin-brand>
                <x-lfeen-logo class="h-7 w-auto shrink-0" />
                <span class="rounded-full border border-slate-300 px-2 py-0.5 text-[11px] font-semibold text-slate-500 dark:border-slate-700 dark:text-slate-400">{{ __('المنصة') }}</span>
            </a>
            <button type="button" class="grid size-9 place-items-center rounded-full text-slate-500 hover:bg-slate-100 lg:hidden dark:hover:bg-slate-800" onclick="adminNav(false)" aria-label="{{ __('إغلاق القائمة') }}">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>
        <div class="px-4 pt-4">
            <label class="relative block">
                <span class="sr-only">{{ __('ابحث في القائمة') }}</span>
                <svg class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M21 21l-4.3-4.3M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/></svg>
                <input type="search" id="adminNavSearch" class="input h-10 rounded-full ps-9 pe-9 text-sm" placeholder="{{ __('ابحث في القائمة') }}" autocomplete="off" data-admin-search>
                <kbd class="pointer-events-none absolute end-3 top-1/2 hidden -translate-y-1/2 rounded border border-slate-300 px-1.5 text-[10px] text-slate-400 lg:block dark:border-slate-700">/</kbd>
            </label>
        </div>
        <nav class="flex-1 space-y-4 overflow-y-auto px-3 py-4" aria-label="{{ __('صفحات لوحة المنصة') }}">
            @foreach ($groups as $group => $items)
                <div class="space-y-0.5" data-admin-group>
                    @if ($group)<p class="px-3 pb-1 text-[11px] font-bold uppercase tracking-wide text-slate-400 dark:text-slate-500">{{ __($group) }}</p>@endif
                    @foreach ($items as [$route, $label, $icon, $countKey])
                        <a href="{{ route($route) }}" @class(['nav-link py-2', 'active' => $active === $route]) data-admin-link data-terms="{{ $label }} {{ __($label) }} {{ $group }} {{ __($group) }}" @if ($active === $route) aria-current="page" @endif>
                            <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                            <span class="flex-1 truncate">{{ __($label) }}</span>
                            {!! $badge($countKey) !!}
                        </a>
                    @endforeach
                </div>
            @endforeach
            <p class="hidden px-3 text-sm text-slate-500" data-admin-none>{{ __('لا توجد صفحة بهذا الاسم.') }}</p>
        </nav>
        <div class="border-t border-slate-200 p-3 dark:border-slate-800">
            <div class="flex items-center gap-3 rounded-2xl px-2 py-2">
                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-900 text-sm font-bold text-white dark:bg-white dark:text-slate-900" aria-hidden="true">{{ mb_substr($admin?->name ?? '؟', 0, 1) }}</span>
                <a href="{{ route('admin.security') }}" class="min-w-0 flex-1 hover:opacity-80" title="{{ __('أمان الحساب') }}" data-admin-security>
                    <span class="block truncate text-sm font-semibold">{{ $admin?->name }}</span>
                    <span class="block truncate text-xs text-slate-500" data-admin-role>@if ($admin?->role){{ __($admin->role->name) }}@endif @if ($admin?->department) · {{ __($admin->department->name) }}@endif</span>
                </a>
                <form method="POST" action="{{ route('admin.logout') }}">@csrf
                    <button class="grid size-9 place-items-center rounded-full text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" title="{{ __('خروج') }}" aria-label="{{ __('خروج') }}">
                        <svg class="size-5 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17l5-5-5-5M20 12H9M12 21H5V3h7"/></svg>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-30 flex h-16 items-center gap-2 border-b border-slate-200 bg-white/90 px-3 backdrop-blur sm:px-6 dark:border-slate-800 dark:bg-slate-900/90 print:hidden">
            <button type="button" class="grid size-10 shrink-0 place-items-center rounded-full text-slate-600 hover:bg-slate-100 lg:hidden dark:text-slate-300 dark:hover:bg-slate-800" onclick="adminNav(true)" aria-label="{{ __('القائمة') }}" aria-controls="adminSide" data-admin-open>
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <a href="{{ route('admin.dashboard') }}" class="shrink-0 lg:hidden" aria-label="{{ __('لوحة منصة لفين') }}"><x-lfeen-logo class="h-5 w-auto" /></a>
            <nav class="hidden min-w-0 items-center gap-1.5 text-sm text-slate-500 lg:flex" aria-label="{{ __('موقعك') }}">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-slate-900 dark:hover:text-white">{{ __('لوحة المنصة') }}</a>
                @isset($title)
                    <svg class="size-3.5 shrink-0 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
                    <span class="truncate font-semibold text-slate-900 dark:text-white">{{ __($title) }}</span>
                @endisset
            </nav>
            <div class="ms-auto flex items-center gap-1">
                <a href="{{ route('welcome') }}" class="hidden h-9 items-center gap-1.5 rounded-full px-3 text-sm text-slate-600 hover:bg-slate-100 sm:flex dark:text-slate-300 dark:hover:bg-slate-800" target="_blank" rel="noopener">
                    {{ __('الموقع الإلكتروني') }}
                    <svg class="size-3.5 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M14 4h6v6M20 4l-9 9M18 14v6H4V6h6"/></svg>
                </a>
                <form method="POST" action="{{ route('locale') }}">@csrf<input type="hidden" name="locale" value="{{ $other }}">
                    <button class="grid h-9 min-w-9 place-items-center rounded-full border border-slate-200 px-2 text-xs font-bold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" title="{{ \App\Support\Locales::NAMES[$other] }}" aria-label="{{ \App\Support\Locales::NAMES[$other] }}" lang="{{ $other }}" data-admin-locale>{{ \App\Support\Locales::SHORT[$other] }}</button>
                </form>
                <button type="button" onclick="toggleTheme()" class="grid size-9 place-items-center rounded-full border border-slate-200 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" title="{{ __('الوضع الفاتح/الداكن') }}" aria-label="{{ __('الوضع الفاتح/الداكن') }}">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
                </button>
            </div>
        </header>
        <main class="mx-auto w-full max-w-7xl flex-1 p-4 sm:p-6 lg:p-8">
            <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
                <div class="min-w-0">
                    <h1 class="flex flex-wrap items-center gap-2 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ isset($title) ? __($title) : __('لوحة المنصة') }}@if ($viewOnly)<span class="badge text-xs font-semibold" title="{{ __('تفتح هذه الصفحة ولا تعدّل فيها. اطلب صلاحية الإدارة من مدير المنصة.') }}" data-admin-view-only>{{ __('عرض فقط') }}</span>@endif</h1>
                    @isset($subtitle)<p class="mt-1 max-w-3xl text-sm text-slate-500">{{ __((string) $subtitle) }}</p>@endisset
                </div>
                @isset($actions)<div class="flex flex-wrap gap-2">{{ $actions }}</div>@endisset
            </div>
            @include('partials.toasts', ['withErrors' => true])
            {{ $slot }}
        </main>
        <footer class="border-t border-slate-200 px-4 py-4 text-center text-xs text-slate-400 sm:px-6 dark:border-slate-800 print:hidden">{{ __('لوحة منصة لفين') }} · {{ now()->year }}</footer>
    </div>
</div>
<script>
    // درج القائمة على الجوال والتابلت، والبحث فيها («/» يركّز البحث، وEnter يفتح أول نتيجة)
    window.adminNav = (open) => {
        document.getElementById('adminSide').classList.toggle('!translate-x-0', open);
        document.getElementById('adminScrim').classList.toggle('hidden', !open);
        document.body.classList.toggle('overflow-hidden', open);
        if (open) document.getElementById('adminNavSearch').focus();
    };
    (() => {
        const input = document.getElementById('adminNavSearch');
        const norm = (s) => s.toLowerCase().replace(/[ً-ْ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي');
        input.addEventListener('input', () => {
            const q = norm(input.value.trim());
            let any = false;
            document.querySelectorAll('[data-admin-group]').forEach((g) => {
                let shown = 0;
                g.querySelectorAll('[data-admin-link]').forEach((a) => {
                    const hit = !q || norm(a.dataset.terms).includes(q);
                    a.hidden = !hit;
                    shown += hit;
                });
                g.hidden = !shown;
                any ||= !!shown;
            });
            document.querySelector('[data-admin-none]').classList.toggle('hidden', any);
        });
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') { const a = document.querySelector('[data-admin-link]:not([hidden])'); if (a) { e.preventDefault(); location.href = a.href; } }
            if (e.key === 'Escape') { input.value = ''; input.dispatchEvent(new Event('input')); input.blur(); }
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement?.tagName) && !document.activeElement?.isContentEditable) { e.preventDefault(); if (innerWidth < 1024) adminNav(true); else input.focus(); }
            if (e.key === 'Escape' && !document.getElementById('adminScrim').classList.contains('hidden')) adminNav(false);
        });
    })();
</script>
@include('partials.open-form')
</body>
</html>
