{{-- صفحة قانونية عامة (الشروط، والخصوصية، والكوكيز): $title و$intro و$sections [المعرّف، العنوان، الفقرات] و$route (اسم مسار العربية، والإنجليزية route.en) و$boxed (قسم بإطار) --}}
@php
    $en = app()->getLocale() === 'en';
    $app = \App\Support\Brand::name();
@endphp
@if (request()->header('X-Peek'))
{{-- داخل النظام وصفحات الدخول: الرابط [data-peek] يفتح النص في نافذة منبثقة بدل صفحة جديدة --}}
<x-peek :title="$title" :subtitle="$intro">
    <nav class="flex flex-wrap gap-2 text-sm" aria-label="{{ __('أقسام الصفحة') }}">
        @foreach ($sections as [$id, $sectionTitle])
            <a href="#{{ $id }}" data-legal-jump class="rounded-full bg-slate-100 px-3 py-1 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700">{{ $sectionTitle }}</a>
        @endforeach
    </nav>
    @foreach ($sections as [$id, $sectionTitle, $paras])
        <section id="{{ $id }}" @class(['scroll-mt-2', 'rounded-2xl border border-slate-900 p-4 dark:border-white' => $id === ($boxed ?? null)])>
            <h2 class="text-lg font-bold">{{ $sectionTitle }}</h2>
            <ol class="mt-2 list-decimal space-y-2 ps-5 text-sm leading-relaxed text-slate-700 dark:text-slate-300">
                @foreach ($paras as $p)<li>{{ $p }}</li>@endforeach
            </ol>
        </section>
    @endforeach
    <x-slot:actions>
        <a href="{{ route($en ? $route.'.en' : $route) }}" target="_blank" rel="noopener" data-newtab class="btn btn-ghost">{{ __('فتح في صفحة مستقلة') }}</a>
        <button type="button" class="btn btn-primary" data-peek-close>{{ __('إغلاق') }}</button>
    </x-slot:actions>
</x-peek>
@else
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — {{ $app }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="alternate" hreflang="ar" href="{{ route($route) }}">
    <link rel="alternate" hreflang="en" href="{{ route($route.'.en') }}">
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:start-2 focus:top-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-3 focus:py-2 focus:text-slate-900">{{ __('تخطَّ إلى المحتوى') }}</a>
<header class="border-b border-slate-200 dark:border-slate-800">
    <div class="mx-auto flex max-w-3xl items-center gap-3 px-4 py-3">
        <a href="{{ route($en ? 'welcome.en' : 'welcome') }}" class="flex items-center gap-2 font-bold">
            <x-lfeen-logo class="h-7 w-auto text-slate-950 dark:text-white" />
            <span class="sr-only">{{ \App\Support\Brand::name() }}</span>
        </a>
        <a href="{{ route($en ? $route : $route.'.en') }}" hreflang="{{ $en ? 'ar' : 'en' }}" lang="{{ $en ? 'ar' : 'en' }}" class="ms-auto rounded-full px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">{{ $en ? 'العربية' : 'English' }}</a>
    </div>
</header>
<main id="main" class="mx-auto max-w-3xl px-4 py-10">
    <h1 class="text-3xl font-extrabold">{{ $title }}</h1>
    <p class="mt-2 text-sm text-slate-500">{{ $intro }}</p>
    @isset($updated)<p class="mt-1 text-xs text-slate-500">{{ __('آخر تحديث: :date', ['date' => $updated]) }}</p>@endisset
    <nav class="mt-6 flex flex-wrap gap-2 text-sm" aria-label="{{ __('أقسام الصفحة') }}">
        @foreach ($sections as [$id, $sectionTitle])
            <a href="#{{ $id }}" class="rounded-full bg-slate-100 px-3 py-1 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700">{{ $sectionTitle }}</a>
        @endforeach
    </nav>
    @foreach ($sections as [$id, $sectionTitle, $paras])
        <section id="{{ $id }}" @class(['mt-8 scroll-mt-6', 'rounded-2xl border border-slate-900 p-5 dark:border-white' => $id === ($boxed ?? null)])>
            <h2 class="text-xl font-bold">{{ $sectionTitle }}</h2>
            <ol class="mt-3 list-decimal space-y-2 ps-5 leading-relaxed text-slate-700 dark:text-slate-300">
                @foreach ($paras as $p)<li>{{ $p }}</li>@endforeach
            </ol>
        </section>
    @endforeach
</main>
@include('platform.partials.legal-footer')
@include('platform.partials.cookie-notice')
</body>
</html>
@endif
