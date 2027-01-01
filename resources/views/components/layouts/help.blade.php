{{-- قالب مركز المساعدة العام (TAS-3748): رأس بالشعار والبحث الفوري واللغة والمظهر، ومسار التنقل، وتذييل الصفحات العامة --}}
@props(['title', 'description' => null, 'switch', 'crumbs' => [], 'search' => true, 'q' => ''])
@php
    $en = app()->getLocale() === 'en';
    $H = \App\Support\HelpCenter::class;
    $app = \App\Support\Brand::name();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — {{ __('مركز المساعدة') }} | {{ $app }}</title>
    @if ($description)<meta name="description" content="{{ \Illuminate\Support\Str::limit($description, 160) }}">@endif
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:site_name" content="{{ __('مركز مساعدة :app', ['app' => $app]) }}">
    <link rel="alternate" hreflang="{{ $en ? 'ar' : 'en' }}" href="{{ $switch }}">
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
<header class="sticky top-0 z-30 border-b border-slate-200 bg-white/90 backdrop-blur dark:border-slate-800 dark:bg-slate-950/90 print:hidden">
    <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
        <a href="{{ $H::url('home') }}" class="flex shrink-0 items-center gap-2.5">
            <x-lfeen-logo class="h-7 w-auto text-slate-950 dark:text-white" />
            <span class="hidden border-s border-slate-300 ps-2.5 text-sm font-bold sm:inline dark:border-slate-700">{{ __('مركز المساعدة') }}</span>
        </a>
        @if ($search)
            <form action="{{ $H::url('search') }}" method="GET" role="search" class="relative ms-2 hidden max-w-sm flex-1 md:block" data-help-suggest>
                <label class="sr-only" for="hh-q">{{ __('ابحث في مركز المساعدة') }}</label>
                <svg class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/></svg>
                <input id="hh-q" type="search" name="q" value="{{ $q }}" autocomplete="off" class="input !rounded-full !py-2 !ps-9 text-sm" placeholder="{{ __('ابحث عن سؤالك…') }}">
            </form>
        @endif
        <nav class="ms-auto flex shrink-0 items-center gap-0.5 sm:gap-1" aria-label="{{ __('روابط') }}">
            <a href="{{ $switch }}" hreflang="{{ $en ? 'ar' : 'en' }}" lang="{{ $en ? 'ar' : 'en' }}" class="rounded-full px-2 py-1.5 text-sm text-slate-600 hover:bg-slate-100 sm:px-3 dark:text-slate-300 dark:hover:bg-slate-800" data-help-lang>{{ $en ? 'العربية' : 'English' }}</a>
            <button type="button" class="grid size-9 place-items-center rounded-full text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800" data-help-theme aria-label="{{ __('الوضع الداكن') }}">
                <svg class="size-5 dark:hidden" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 14.5A8 8 0 019.5 4a8 8 0 1010.5 10.5z"/></svg>
                <svg class="hidden size-5 dark:block" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
            </button>
            @auth
                <a href="{{ route('dashboard') }}" class="btn btn-primary whitespace-nowrap !rounded-full !px-3 !py-1.5 text-sm sm:!px-4">{{ __('لوحة التحكم') }}</a>
            @else
                <a href="{{ route('login') }}" class="btn btn-ghost whitespace-nowrap !rounded-full !px-3 !py-1.5 text-sm sm:!px-4">{{ __('تسجيل الدخول') }}</a>
            @endauth
        </nav>
    </div>
</header>

<main id="main">
    @if ($crumbs)
        <nav class="mx-auto max-w-6xl px-4 pt-6 text-sm text-slate-500 dark:text-slate-400 print:hidden" aria-label="{{ __('مسار التنقل') }}">
            <ol class="flex flex-wrap items-center gap-1.5">
                <li><a href="{{ $H::url('home') }}" class="hover:text-slate-900 hover:underline dark:hover:text-white">{{ __('مركز المساعدة') }}</a></li>
                @foreach ($crumbs as [$label, $url])
                    <li aria-hidden="true" class="text-slate-300 dark:text-slate-600">{{ $en ? '›' : '‹' }}</li>
                    <li>@if ($url)<a href="{{ $url }}" class="hover:text-slate-900 hover:underline dark:hover:text-white">{{ $label }}</a>@else<span class="text-slate-700 dark:text-slate-200" aria-current="page">{{ $label }}</span>@endif</li>
                @endforeach
            </ol>
        </nav>
    @endif
    {{ $slot }}

    <section class="mx-auto mt-16 max-w-6xl px-4 print:hidden" data-help-contact>
        <div class="flex flex-col items-start gap-4 rounded-3xl bg-slate-950 p-6 text-white sm:flex-row sm:items-center sm:p-8 dark:bg-white dark:text-slate-950">
            <div class="min-w-0 flex-1">
                <h2 class="text-xl font-extrabold">{{ __('لم تجد جوابك؟') }}</h2>
                <p class="mt-1 text-sm text-white/70 dark:text-slate-600">{{ __('فريق الدعم يرد عليك من داخل النظام، ويتابع طلبك حتى يُحل.') }}</p>
            </div>
<div class="flex shrink-0 flex-wrap gap-2">
                <a href="{{ route('support.index') }}" class="inline-flex shrink-0 items-center gap-2 rounded-full bg-white px-5 py-2.5 text-sm font-bold text-slate-950 hover:bg-slate-100 dark:bg-slate-950 dark:text-white dark:hover:bg-slate-800">{{ __('تواصل مع الدعم') }}</a>
                <a href="{{ route($en ? 'complaints.en.create' : 'complaints.create') }}" class="inline-flex shrink-0 items-center gap-2 rounded-full border border-white/40 px-5 py-2.5 text-sm font-bold hover:bg-white/10 dark:border-slate-950/30 dark:hover:bg-slate-950/5" data-help-complaint>{{ __('تقديم شكوى') }}</a>
            </div>
        </div>
    </section>
</main>
<div class="mt-12">@include('platform.partials.legal-footer')</div>
@include('platform.partials.cookie-notice')
<script>
    (() => {
        document.querySelector('[data-help-theme]')?.addEventListener('click', () => {
            const dark = document.documentElement.classList.toggle('dark');
            localStorage.theme = dark ? 'dark' : 'light';
        });
        // اقتراحات فورية تحت حقول البحث: [data-help-suggest] نموذج فيه حقل q
        const labels = {none: @json(__('لا توجد نتائج. اضغط Enter للبحث الكامل.')), all: @json(__('عرض كل النتائج'))};
        document.querySelectorAll('[data-help-suggest]').forEach(form => {
            const input = form.querySelector('input[name=q]');
            const box = document.createElement('div');
            box.className = 'absolute inset-x-0 top-full z-40 mt-2 hidden overflow-hidden rounded-2xl border border-slate-200 bg-white text-start shadow-xl dark:border-slate-800 dark:bg-slate-900';
            box.setAttribute('role', 'listbox');
            form.append(box);
            let timer, ctrl;
            const close = () => box.classList.add('hidden');
            input.addEventListener('input', () => {
                clearTimeout(timer);
                const q = input.value.trim();
                if (q.length < 2) return close();
                timer = setTimeout(() => {
                    ctrl?.abort(); ctrl = new AbortController();
                    fetch(form.action + '?q=' + encodeURIComponent(q), {headers: {Accept: 'application/json'}, signal: ctrl.signal})
                        .then(r => r.json()).then(({results}) => {
                            box.replaceChildren();
                            results.forEach(r => {
                                const a = document.createElement('a');
                                a.href = r.url; a.setAttribute('role', 'option');
                                a.className = 'block border-b border-slate-100 px-4 py-3 last:border-0 hover:bg-slate-50 focus:bg-slate-50 focus:outline-none dark:border-slate-800 dark:hover:bg-slate-800 dark:focus:bg-slate-800';
                                const t = document.createElement('span'); t.className = 'block text-sm font-bold text-slate-900 dark:text-white'; t.textContent = r.title;
                                const c = document.createElement('span'); c.className = 'mt-0.5 block truncate text-xs text-slate-500'; c.textContent = r.category + (r.summary ? ' · ' + r.summary : '');
                                a.append(t, c); box.append(a);
                            });
                            const more = document.createElement(results.length ? 'button' : 'p');
                            more.className = 'block w-full bg-slate-50 px-4 py-2.5 text-center text-xs font-semibold text-slate-600 dark:bg-slate-950 dark:text-slate-300';
                            more.textContent = results.length ? labels.all : labels.none;
                            if (results.length) more.type = 'submit';
                            box.append(more);
                            box.classList.remove('hidden');
                        }).catch(() => {});
                }, 200);
            });
            input.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
            document.addEventListener('click', e => { if (!form.contains(e.target)) close(); });
        });
    })();
</script>
</body>
</html>
