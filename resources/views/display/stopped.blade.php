<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <title>{{ __('شاشة العرض متوقفة') }}</title>
    @vite(['resources/css/app.css'])
</head>
{{-- رابط شاشة عرض محذوفة أو موقوفة أو جُدّد رابطها (TAS-3379): يمسح النسخة المحفوظة في الجهاز --}}
<body class="grid min-h-dvh place-items-center bg-zinc-950 p-8 text-center font-sans text-zinc-100 antialiased">
    <main class="max-w-xl">
        <h1 class="text-3xl font-black">{{ __('توقف رابط هذه الشاشة') }}</h1>
        <p class="mt-3 text-lg text-zinc-400">{{ __('افتح الرابط الجديد من «الإعدادات ← شاشات العرض الإعلانية».') }}</p>
        <p class="mt-6 text-lg text-zinc-500" dir="ltr">This display link has stopped. Open the new link from Settings → Display screens.</p>
    </main>
    <script>
        for (const k of Object.keys(localStorage)) if (k.startsWith('lfeen.display.')) localStorage.removeItem(k);
        if ('caches' in window) caches.delete('lfeen-display-v1');
        navigator.serviceWorker?.getRegistration(location.pathname).then((r) => r?.unregister());
    </script>
</body>
</html>
