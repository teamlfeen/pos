<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('تسجيل الدخول') }} — {{ config('app.name') }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="grid min-h-screen place-items-center bg-gradient-to-br from-brand-50 to-slate-100 p-4 font-sans text-slate-800 dark:from-slate-950 dark:to-slate-900 dark:text-slate-100">
    {{-- اللغة: زر يبدّل بين العربية والإنجليزية --}}
    <form method="POST" action="{{ route('locale') }}" class="fixed end-4 top-4">@csrf
        <input type="hidden" name="locale" value="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">
        <button class="rounded-full border border-slate-200 bg-white/70 px-4 py-1.5 text-sm font-medium hover:bg-white dark:border-slate-700 dark:bg-slate-900/70 dark:hover:bg-slate-900" lang="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">{{ app()->getLocale() === 'en' ? 'العربية' : 'English' }}</button>
    </form>
    <div class="w-full max-w-sm">
        <div class="mb-6 text-center">
            <x-brand-mark class="mx-auto mb-3 grid size-14 place-items-center rounded-2xl bg-brand-600 text-2xl font-bold text-on-brand" />
            <h1 class="text-xl font-bold">{{ config('app.name') }}</h1>
            <p class="text-sm text-slate-500">{{ __('نظام نقاط البيع والمخزون') }}</p>
        </div>
        @if (session('status'))
            <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">{{ session('status') }}</div>
        @endif
        <form method="POST" action="/login" class="card space-y-4">
            @csrf
            <div>
                <label class="label" for="email">{{ __('البريد الإلكتروني') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" class="input" required autofocus dir="ltr">
                @error('email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="password">{{ __('كلمة المرور') }}</label>
                <input id="password" name="password" type="password" class="input" required dir="ltr">
            </div>
            <div class="flex items-center justify-between gap-2 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="remember"> {{ __('تذكرني') }}</label>
                <a href="{{ route('password.request') }}" class="text-slate-500 hover:underline">{{ __('نسيت كلمة المرور؟') }}</a>
            </div>
            <button class="btn btn-primary w-full">{{ __('دخول') }}</button>
        </form>
        @if (config('platform.signup_enabled'))
            <p class="mt-4 text-center text-sm text-slate-500">{{ __('ليس لديك متجر؟') }} <a href="{{ route('signup') }}" class="font-medium text-slate-900 underline dark:text-white">{{ __('سجّل متجرك') }}</a></p>
        @endif
        <button type="button" onclick="toggleTheme()" class="mx-auto mt-4 block text-sm text-slate-500 hover:underline">{{ __('تبديل الوضع الفاتح/الداكن') }}</button>
    </div>
</body>
</html>
