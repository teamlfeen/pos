{{-- «جارٍ التأكيد» بعد الرجوع من بوابة دفع لفين (TAS-2851): الرجوع لا يعني الدفع، فتُسأل الحالة من لفين كل ثانيتين
     حتى تُحسم، ثم صفحة النتيجة المعتادة. لا يصدر الطلب ولا الفاتورة إلا بعد succeeded --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('جارٍ تأكيد الدفع') }}@if ($store) — {{ $store->title() }}@endif</title>
    @include('store.theme-init', ['mode' => $store ? $store->designed()['style']['mode'] : 'toggle'])
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @include('partials.surface-theme', ['surface' => 'store'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    @if ($store)
        @include('partials.brand-loader', ['est' => $store->establishment, 'logo' => \App\Support\BranchBrand::logoUrl($store->branch) ?? $store->establishment->logoUrl(), 'name' => $store->title()])
    @endif
    <div class="mx-auto max-w-sm space-y-4 py-10 text-center">
        @if ($store)<div class="text-sm font-semibold">{{ $store->title() }}</div>@endif
        <div class="card space-y-3" data-lfp-confirming data-status-url="{{ $statusUrl }}" data-next="{{ $next }}">
            <svg class="mx-auto size-10 animate-spin text-slate-400 motion-reduce:animate-none" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
            <h1 class="text-lg font-bold" aria-live="polite">{{ __('جارٍ تأكيد الدفع') }}</h1>
            <p class="text-2xl font-extrabold tabular-nums"><bdi>{{ number_format((float) $p->amount, 2) }}</bdi> {{ __('ر.س') }}</p>
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('وصلت عملية الدفع إلى بوابة لفين، وننتظر تأكيدها من البنك. لا تُغلق الصفحة ولا تدفع مرة أخرى.') }}</p>
            <p class="text-xs text-slate-500" data-lfp-slow hidden>{{ __('يستغرق التأكيد وقتًا أطول من المعتاد. يمكنك إغلاق الصفحة، ويصلك الطلب أو الفاتورة فور تأكيد الدفع.') }}</p>
            <a href="{{ $next }}" class="btn btn-ghost w-full border border-slate-300 dark:border-slate-700" data-lfp-check>{{ __('تحديث الحالة') }}</a>
        </div>
    </div>
    <script>
        (() => {
            const box = document.querySelector('[data-lfp-confirming]');
            const started = Date.now();
            let wait = 2000;
            async function tick() {
                try {
                    const r = await fetch(box.dataset.statusUrl, {headers: {Accept: 'application/json'}, cache: 'no-store'});
                    if (r.ok) {
                        const d = await r.json();
                        if (d.final) return location.replace(d.next);
                    }
                } catch {}
                if (Date.now() - started > 30000) { box.querySelector('[data-lfp-slow]').hidden = false; wait = 5000; }
                if (Date.now() - started < 10 * 60000) setTimeout(tick, wait);
            }
            setTimeout(tick, wait);
        })();
    </script>
</body>
</html>
