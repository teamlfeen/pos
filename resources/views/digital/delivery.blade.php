<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('مشترياتك الرقمية') }} — {{ $from }}</title>
    <script>window.I18N = {{ Js::from(\App\Support\JsLang::current()) }}; window.__ ??= (s) => (window.I18N && window.I18N[s]) || s;</script>
    <script>if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');</script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-md space-y-4 py-6">
        <div class="text-center">
            <div class="text-sm font-semibold text-slate-500">{{ $from }}</div>
            <h1 class="mt-1 text-2xl font-bold">{{ __('مشترياتك الرقمية') }}</h1>
            <p class="mt-1 text-sm text-slate-500">
                @if ($current->invoice){{ __('فاتورة :n', ['n' => $current->invoice->number]) }}@elseif ($current->order){{ __('طلب :n', ['n' => $current->order->number]) }}@endif
            </p>
        </div>
        @if (session('error'))<div class="rounded-xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ session('error') }}</div>@endif
        @include('digital._items', ['rows' => $rows])
        <p class="text-center text-xs leading-relaxed text-slate-500">{{ __('لا تشارك الرمز مع أحد. المنتج الرقمي لا يُسترد بعد إظهار رمزه أو تحميله، وروابط التحميل مؤقتة ولها عدد مرات محدد.') }}</p>
    </main>
    <x-made-with-lfeen :est="$est" class="text-slate-500" />
</body>
</html>
