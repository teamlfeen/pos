<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <title>{{ __('معاينة الأسعار') }} — {{ \App\Support\Brand::name() }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
{{-- ربط جهاز معاينة الأسعار (TAS-2902): يكتب الرمز من 6 أرقام الظاهر في «الإعدادات ← معاينة الأسعار»، أو يمسح رمز QR --}}
<body class="flex min-h-dvh items-center justify-center bg-slate-50 p-6 font-sans text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
<main class="w-full max-w-md text-center" data-pc-pair>
    <svg class="mx-auto size-14" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M20 17v2a1 1 0 0 1-1 1h-2M7 20H5a1 1 0 0 1-1-1v-2M7 8v8M10 8v8M13 8v8M16 8v8"/></svg>
    <h1 class="mt-3 text-2xl font-bold">{{ __('معاينة الأسعار') }}</h1>
    @if ($unlinked ?? false)
        <p class="mt-2 text-slate-500" data-pc-unlinked>{{ __('فُك ربط هذا الجهاز. اربطه من جديد برمز من «الإعدادات ← معاينة الأسعار».') }}</p>
    @elseif ($expired ?? false)
        <p class="mt-2 text-slate-500">{{ __('انتهت صلاحية رابط الربط أو استُخدم من قبل. اطلب رمزًا جديدًا.') }}</p>
    @else
        <p class="mt-2 text-slate-500">{{ __('اكتب رمز الربط الظاهر في «الإعدادات ← معاينة الأسعار» على جهاز الإدارة.') }}</p>
    @endif
    <form method="POST" action="{{ route('pc.pair') }}" class="mt-8 rounded-3xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
        @csrf
        <label class="label" for="pc-code">{{ __('رمز الربط') }}</label>
        <input id="pc-code" name="code" class="input text-center font-mono text-4xl tracking-[0.4em] tabular-nums" dir="ltr" inputmode="numeric" maxlength="7" required autofocus autocomplete="one-time-code" value="{{ old('code') }}" placeholder="000000">
        @error('code')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
        <button class="btn btn-primary mt-4 w-full">{{ __('ربط الجهاز') }}</button>
    </form>
</main>
</body>
</html>
