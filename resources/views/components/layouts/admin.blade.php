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
        if (localStorage.theme === 'dark') {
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
    // ومساحتان (TAS-3421): القائمة الجانبية لمساحة الصفحة الحالية، والمبدّل بينهما وقائمة الملف في الشريط العلوي
    $admin = auth('platform')->user();
    $routeName = request()->route()?->getName();
    $spaces = \App\Platform\AdminNav::spaces($admin);
    $space = \App\Platform\AdminNav::spaceOf($routeName);
    $groups = \App\Platform\AdminNav::visible($admin, $space ?? 'control');
    $counts = \App\Platform\AdminNav::counts();
    $active = \App\Platform\AdminNav::active($routeName);
    // صلاحية المشرف في الصفحة الحالية: «عرض فقط» تظهر بجانب العنوان (TAS-3177)
    $pageArea = \App\Platform\AdminAccess::areaOf($routeName);
    $viewOnly = $admin && $pageArea && $admin->levelIn($pageArea) === 'view';
    $badge = fn (?string $key, ?int $sum = null) => ($n = $sum ?? (int) ($key ? $counts[$key] ?? 0 : 0))
        ? '<span class="nav-count" aria-label="'.e(__('بانتظار الإجراء: :n', ['n' => $n])).'">'.($n > 99 ? '99+' : $n).'</span>' : '';
    $other = app()->getLocale() === 'ar' ? 'en' : 'ar';
    $storeScope = \App\Platform\StoreScope::current();
@endphp
<div class="flex min-h-screen">
    <div id="adminScrim" class="fixed inset-0 z-40 hidden bg-slate-950/50 lg:hidden" onclick="adminNav(false)" aria-hidden="true"></div>
    <aside id="adminSide" class="fixed inset-y-0 start-0 z-50 flex w-72 -translate-x-full flex-col border-e border-slate-200 bg-white transition-transform rtl:translate-x-full lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:translate-x-0 lg:rtl:translate-x-0 dark:border-slate-800 dark:bg-slate-900 print:hidden" aria-label="{{ __('قائمة لوحة المنصة') }}" data-admin-side>
        <div class="flex items-center gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <a href="{{ route('admin.dashboard') }}" class="flex min-w-0 flex-1 items-center gap-3" data-admin-brand>
                <x-lfeen-logo class="h-7 w-auto shrink-0" />
                <span class="rounded-full border border-slate-300 px-2 py-0.5 text-[11px] font-semibold text-slate-500 dark:border-slate-700 dark:text-slate-400" data-admin-space-label>{{ __($space && isset($spaces[$space]) ? $spaces[$space][0] : 'المنصة') }}</span>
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
        <nav class="flex-1 space-y-4 overflow-y-auto px-3 py-4" aria-label="{{ __('صفحات لوحة المنصة') }}" data-admin-space-nav="{{ $space ?? 'control' }}">
            @foreach ($groups as $group => $items)
                <div class="space-y-0.5" data-admin-group>
                    @if ($group)<p class="px-3 pb-1 text-[11px] font-bold uppercase tracking-wide text-slate-400 dark:text-slate-500">{{ __($group) }}</p>@endif
                    @foreach ($items as [$route, $label, $icon, $countKey])
                        <a href="{{ route($route) }}" @class(['nav-link py-2', 'active' => $active === $route]) data-admin-link data-terms="{{ $label }} {{ __($label) }} {{ $group }} {{ __($group) }}" @if ($active === $route) aria-current="page" @endif>
                            <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                            <span class="flex-1 truncate">{{ __($label) }}</span>
                            @if ($route === 'admin.stores.index' && $storeScope !== 'live')<span class="rounded-full border border-dashed border-current px-1.5 text-[10px] font-bold" data-nav-scope>{{ __(\App\Platform\StoreScope::label($storeScope)) }}</span>@endif
                            {!! $badge($countKey) !!}
                        </a>
                    @endforeach
                </div>
            @endforeach
            <p class="hidden px-3 text-sm text-slate-500" data-admin-none>{{ __('لا توجد صفحة بهذا الاسم.') }}</p>
        </nav>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-30 flex h-16 items-center gap-2 border-b border-slate-200 bg-white/90 px-3 backdrop-blur sm:px-6 dark:border-slate-800 dark:bg-slate-900/90 print:hidden">
            <button type="button" class="grid size-10 shrink-0 place-items-center rounded-full text-slate-600 hover:bg-slate-100 lg:hidden dark:text-slate-300 dark:hover:bg-slate-800" onclick="adminNav(true)" aria-label="{{ __('القائمة') }}" aria-controls="adminSide" data-admin-open>
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <a href="{{ route('admin.dashboard') }}" class="hidden shrink-0 sm:block lg:hidden" aria-label="{{ __('لوحة منصة لفين') }}"><x-lfeen-logo class="h-5 w-auto" /></a>
            <nav class="ms-2 hidden min-w-0 items-center gap-1.5 text-sm text-slate-500 xl:flex" aria-label="{{ __('موقعك') }}">
                @if ($space && isset($spaces[$space]))
                    <a href="{{ route($spaces[$space][2]) }}" class="whitespace-nowrap hover:text-slate-900 dark:hover:text-white">{{ __($spaces[$space][0]) }}</a>
                @else
                    <a href="{{ route('admin.dashboard') }}" class="whitespace-nowrap hover:text-slate-900 dark:hover:text-white">{{ __('لوحة المنصة') }}</a>
                @endif
                @if (isset($title) && ! ($space && isset($spaces[$space]) && $spaces[$space][0] === $title))
                    <svg class="size-3.5 shrink-0 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
                    <span class="truncate font-semibold text-slate-900 dark:text-white">{{ __($title) }}</span>
                @endif
            </nav>
            <div class="ms-auto flex items-center gap-1">
                {{-- زر واحد يعرض المساحة الأخرى (TAS-3867، كما في نظام لفين): من لوحة التحكم إلى الإعدادات، ومن الإعدادات إلى لوحة التحكم --}}
                @if (count($spaces) > 1)
                    <nav class="flex shrink-0 items-center gap-1" aria-label="{{ __('مساحات لوحة المنصة') }}" data-admin-spaces>
                        @foreach ($spaces as $key => [$label, $icon, $home])
                            @continue($key === $space)
                            <a href="{{ route($home) }}" class="flex h-9 items-center gap-1.5 rounded-full border border-slate-200 px-3 text-sm font-semibold text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800" title="{{ __($label) }}" data-admin-space="{{ $key }}">
                                <svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                                <span class="hidden whitespace-nowrap min-[400px]:inline">{{ __($label) }}</span>
                                {!! $badge(null, collect(\App\Platform\AdminNav::visible($admin, $key))->flatten(1)->sum(fn ($i) => $i[3] ? (int) ($counts[$i[3]] ?? 0) : 0)) !!}
                            </a>
                        @endforeach
                    </nav>
                @endif
                <a href="{{ route('welcome') }}" class="hidden h-9 items-center gap-1.5 rounded-full px-3 text-sm text-slate-600 hover:bg-slate-100 md:flex dark:text-slate-300 dark:hover:bg-slate-800" target="_blank" rel="noopener">
                    {{ __('الموقع الإلكتروني') }}
                    <svg class="size-3.5 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M14 4h6v6M20 4l-9 9M18 14v6H4V6h6"/></svg>
                </a>
                <form method="POST" action="{{ route('locale') }}" class="hidden sm:block">@csrf<input type="hidden" name="locale" value="{{ $other }}">
                    <button class="grid h-9 min-w-9 place-items-center rounded-full border border-slate-200 px-2 text-xs font-bold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" title="{{ \App\Support\Locales::NAMES[$other] }}" aria-label="{{ \App\Support\Locales::NAMES[$other] }}" lang="{{ $other }}" data-admin-locale>{{ \App\Support\Locales::SHORT[$other] }}</button>
                </form>
                <button type="button" onclick="toggleTheme()" class="hidden size-9 place-items-center rounded-full border border-slate-200 hover:bg-slate-100 sm:grid dark:border-slate-700 dark:hover:bg-slate-800" title="{{ __('الوضع الفاتح/الداكن') }}" aria-label="{{ __('الوضع الفاتح/الداكن') }}">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
                </button>
                @if ($admin)
                    {{-- قائمة الملف (TAS-3421): في الزاوية اليسرى بالعربية (طرف الشريط)، وعلى الجوال فيها اللغة والوضع أيضًا --}}
                    <details class="relative ms-1" data-admin-profile>
                        <summary class="flex h-10 cursor-pointer list-none items-center gap-2 rounded-full border border-slate-200 p-0.5 pe-2 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden" aria-label="{{ __('قائمة الحساب') }}" title="{{ $admin->name }}">
                            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-slate-900 text-sm font-bold text-white dark:bg-white dark:text-slate-900" aria-hidden="true">{{ mb_substr($admin->name ?? '؟', 0, 1) }}</span>
                            <span class="hidden max-w-36 truncate text-sm font-semibold md:block">{{ $admin->name }}</span>
                            <svg class="size-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                        </summary>
                        <div class="absolute end-0 top-full z-50 mt-2 w-72 max-w-[calc(100vw-1.5rem)] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-900" data-admin-profile-menu>
                            <div class="flex items-center gap-3 border-b border-slate-200 p-4 dark:border-slate-800">
                                <span class="grid size-11 shrink-0 place-items-center rounded-full bg-slate-900 text-base font-bold text-white dark:bg-white dark:text-slate-900" aria-hidden="true">{{ mb_substr($admin->name ?? '؟', 0, 1) }}</span>
                                <span class="min-w-0">
                                    <span class="block truncate font-bold" data-admin-name>{{ $admin->name }}</span>
                                    <span class="block truncate text-xs text-slate-500" data-admin-role>@if ($admin->role){{ __($admin->role->name) }}@endif @if ($admin->department) · {{ __($admin->department->name) }}@endif</span>
                                    <span class="block truncate text-xs text-slate-400" dir="ltr">{{ $admin->email }}</span>
                                </span>
                            </div>
                            <div class="p-1.5 text-sm">
                                <a href="{{ route('admin.security') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800" data-admin-security>
                                    <svg class="size-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3l8 3v6c0 4.5-3.4 8-8 9-4.6-1-8-4.5-8-9V6zM9 12l2 2 4-4"/></svg>
                                    {{ __('أمان الحساب') }}
                                </a>
                                <a href="{{ route('welcome') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-slate-100 md:hidden dark:hover:bg-slate-800" target="_blank" rel="noopener">
                                    <svg class="size-5 shrink-0 text-slate-500 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M14 4h6v6M20 4l-9 9M18 14v6H4V6h6"/></svg>
                                    {{ __('الموقع الإلكتروني') }}
                                </a>
                                <form method="POST" action="{{ route('locale') }}" class="sm:hidden">@csrf<input type="hidden" name="locale" value="{{ $other }}">
                                    <button class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start hover:bg-slate-100 dark:hover:bg-slate-800" lang="{{ $other }}">
                                        <span class="grid size-5 shrink-0 place-items-center text-[11px] font-bold text-slate-500">{{ \App\Support\Locales::SHORT[$other] }}</span>
                                        {{ \App\Support\Locales::NAMES[$other] }}
                                    </button>
                                </form>
                                <button type="button" onclick="toggleTheme()" class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start hover:bg-slate-100 sm:hidden dark:hover:bg-slate-800">
                                    <svg class="size-5 shrink-0 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
                                    {{ __('الوضع الفاتح/الداكن') }}
                                </button>
                            </div>
                            <form method="POST" action="{{ route('admin.logout') }}" class="border-t border-slate-200 p-1.5 dark:border-slate-800" data-admin-logout>@csrf
                                <button class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start text-sm font-semibold hover:bg-slate-100 dark:hover:bg-slate-800">
                                    <svg class="size-5 shrink-0 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17l5-5-5-5M20 12H9M12 21H5V3h7"/></svg>
                                    {{ __('تسجيل الخروج') }}
                                </button>
                            </form>
                        </div>
                    </details>
                @endif
            </div>
        </header>
        @if ($storeScope !== 'live')
            {{-- تنبيه دائم حين لا تعرض اللوحة الإنتاج وحده (TAS-3877) --}}
            <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 border-b border-dashed border-slate-400 bg-slate-100 px-4 py-2 text-center text-xs font-semibold text-slate-700 dark:border-slate-600 dark:bg-slate-800/70 dark:text-slate-200 print:hidden" data-scope-banner>
                <span>{{ $storeScope === 'demo' ? __('تعرض اللوحة الآن متاجر التجربة والمعاينة فقط، لا المتاجر الحقيقية.') : __('تعرض اللوحة الآن متاجر الإنتاج والتجربة معًا.') }}</span>
                <form method="POST" action="{{ route('admin.store-scope') }}">@csrf<input type="hidden" name="scope" value="live"><button class="underline underline-offset-2 hover:no-underline">{{ __('اعرض الإنتاج فقط') }}</button></form>
            </div>
        @endif
        <main class="mx-auto w-full max-w-7xl flex-1 p-4 sm:p-6 lg:p-8">
            <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
                <div class="relative min-w-0 max-sm:w-full">
                    <h1 class="flex flex-wrap items-center gap-2 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ isset($title) ? __($title) : __('لوحة المنصة') }}@isset($beside){{ $beside }}@endisset @if ($viewOnly)<span class="badge text-xs font-semibold" title="{{ __('تفتح هذه الصفحة ولا تعدّل فيها. اطلب صلاحية الإدارة من مدير المنصة.') }}" data-admin-view-only>{{ __('عرض فقط') }}</span>@endif</h1>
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
            if (e.key === 'Escape') document.querySelectorAll('[data-admin-profile][open], [data-admin-pop][open]').forEach((d) => { d.open = false; d.querySelector('summary').focus(); });
        });
        // قائمة الملف والقوائم المنسدلة تُغلق بالنقر خارجها
        document.addEventListener('click', (e) => document.querySelectorAll('[data-admin-profile][open], [data-admin-pop][open]').forEach((d) => d.contains(e.target) || (d.open = false)));
    })();
</script>
@include('partials.open-form')
@include('partials.iban-hint')
</body>
</html>
