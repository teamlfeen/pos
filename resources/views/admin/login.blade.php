<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('دخول لوحة المنصة') }} — {{ __('لفين') }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php $other = app()->getLocale() === 'ar' ? 'en' : 'ar'; @endphp
{{-- دخول لوحة المنصة بهوية لفين (TAS-2948) --}}
<body class="grid min-h-screen bg-slate-50 font-sans text-slate-800 antialiased lg:grid-cols-2 dark:bg-slate-950 dark:text-slate-100">
    <aside class="relative hidden flex-col justify-between overflow-hidden bg-slate-950 p-12 text-white lg:flex">
        <x-lfeen-logo class="h-9 w-auto self-start" />
        <x-lfeen-logo mark class="pointer-events-none absolute -bottom-16 -end-16 h-96 w-auto opacity-[0.06]" aria-hidden="true" />
        <div class="relative max-w-md">
            <p class="text-3xl font-extrabold leading-tight">{{ __('لوحة منصة لفين') }}</p>
            <p class="mt-3 text-slate-400">{{ __('المتاجر والاشتراكات والمدفوعات والتكاملات في مكان واحد.') }}</p>
        </div>
        <p class="relative text-xs text-slate-500">© {{ now()->year }} {{ __('لفين') }}</p>
    </aside>
    <main class="flex flex-col p-4 sm:p-8">
        <div class="flex items-center justify-end gap-2">
            <form method="POST" action="{{ route('locale') }}">@csrf<input type="hidden" name="locale" value="{{ $other }}">
                <button class="h-9 rounded-full border border-slate-200 px-3 text-sm hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" lang="{{ $other }}">{{ \App\Support\Locales::NAMES[$other] }}</button>
            </form>
            <button type="button" onclick="toggleTheme()" class="grid size-9 place-items-center rounded-full border border-slate-200 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" title="{{ __('الوضع الفاتح/الداكن') }}" aria-label="{{ __('الوضع الفاتح/الداكن') }}">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
            </button>
        </div>
        <div class="m-auto w-full max-w-sm py-10">
            <x-lfeen-logo class="mb-8 h-8 w-auto lg:hidden" />
            <h1 class="text-2xl font-extrabold">{{ __('دخول مشرفي المنصة') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('سجّل الدخول بحساب المشرف لإدارة المنصة.') }}</p>
            <form method="POST" action="{{ route('admin.login') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label class="label" for="email">{{ __('البريد الإلكتروني') }}</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" class="input" required autofocus dir="ltr" autocomplete="username">
                    @error('email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="password">{{ __('كلمة المرور') }}</label>
                    <input id="password" name="password" type="password" class="input" required dir="ltr" autocomplete="current-password">
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember"> {{ __('تذكرني') }}</label>
                <button class="btn btn-primary w-full">{{ __('دخول') }}</button>
            </form>
        </div>
    </main>
</body>
</html>
