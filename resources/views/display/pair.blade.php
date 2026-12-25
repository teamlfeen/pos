<!DOCTYPE html>
<html lang="ar" dir="rtl" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <title>{{ __('ربط شاشة العرض') }} — {{ \App\Support\Brand::name() }}</title>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
{{-- ربط التلفزيون بشاشة عرض (TAS-3939): رمز من 6 أرقام يكتبه التاجر في «شاشات العرض»، ثم تنتقل الصفحة وحدها إلى رابط الشاشة.
     النص عربي وإنجليزي معًا لأن لغة الشاشة لا تُعرف قبل الربط، وخط كبير يُقرأ من بعيد --}}
<body class="grid min-h-dvh place-items-center bg-zinc-950 p-[4vmin] text-center font-sans text-zinc-100 antialiased">
<main class="w-full max-w-[110vmin]">
    <div class="text-[3.2vmin] font-bold">{{ \App\Support\Brand::name() }}</div>
    <h1 class="mt-[1vmin] text-[4.2vmin] font-black">ربط شاشة العرض <span class="block text-[2.8vmin] font-semibold text-zinc-400" dir="ltr">Pair this display screen</span></h1>
    <div class="mt-[4vmin] rounded-[3vmin] border border-zinc-800 bg-zinc-900 px-[4vmin] py-[5vmin]">
        <div class="text-[16vmin] font-black leading-none tabular-nums tracking-[.08em]" dir="ltr" data-code>{{ substr($p->code, 0, 3) }} {{ substr($p->code, 3) }}</div>
        <p class="mt-[4vmin] text-[3vmin] leading-relaxed text-zinc-300">في لوحة التحكم: «الإعدادات ← شاشات العرض الإعلانية»، ثم «+ شاشة» أو «ربط جهاز»، واكتب هذا الرمز.</p>
        <p class="mt-[1vmin] text-[2.4vmin] leading-relaxed text-zinc-500" dir="ltr">In the dashboard: Settings → Display screens, then “+ Screen” or “Pair a device”, and type this code.</p>
        <div class="mt-[3vmin] flex items-center justify-center gap-[1.5vmin] text-[2.4vmin] text-zinc-400">
            <span class="size-[1.6vmin] animate-pulse rounded-full bg-zinc-400"></span>بانتظار الربط… <span dir="ltr">Waiting…</span>
        </div>
    </div>
    <p class="mt-[3vmin] text-[2vmin] text-zinc-500">يتجدد الرمز وحده كل {{ \App\Models\DisplayScreenPairing::TTL_MINUTES }} دقيقة. <span dir="ltr">The code renews by itself.</span></p>
</main>
<script>
(() => {
    const status = @json(route('display.pair.status', $p->secret));
    const poll = async () => {
        try {
            const r = await fetch(status, {headers: {Accept: 'application/json'}, cache: 'no-store'});
            const d = await r.json();
            if (d.status === 'paired') return location.replace(d.url);
            if (d.status === 'expired') return location.reload();
        } catch (e) {}
        setTimeout(poll, 3000);
    };
    setTimeout(poll, 3000);
})();
</script>
</body>
</html>
