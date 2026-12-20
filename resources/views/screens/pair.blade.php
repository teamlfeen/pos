<!DOCTYPE html>
<html class="cs-fluid" lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @php
        $brand = $establishment ? ($establishment->brand_name ?: $establishment->name) : \App\Support\Brand::name();
    @endphp
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @include('screens.app-meta', ['manifest' => route('screens.code.manifest')])
    <meta name="robots" content="noindex">
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <title>{{ __('ربط شاشة العميل') }} — {{ $brand }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
{{-- الجهاز الآخر بعد مسح رمز الربط: يعرض الرقم الذي يختاره الكاشير من ثلاثة أرقام في نقطة البيع --}}
<body class="flex min-h-dvh items-center justify-center bg-slate-50 p-6 font-sans text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
<main class="w-full max-w-md text-center">
    <div class="text-lg font-bold">{{ $brand }}</div>
    <div class="text-sm text-slate-500">{{ __('ربط شاشة العميل') }}</div>

    @if ($p)
        <div id="wait" class="mt-8 rounded-3xl border border-slate-200 bg-white p-8 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-slate-500">{{ __('اختر هذا الرقم على جهاز الكاشير') }}</div>
            <div class="my-4 text-8xl font-black tabular-nums tracking-wider" dir="ltr" data-code>{{ $p->code }}</div>
            <div class="flex items-center justify-center gap-2 text-sm text-slate-500">
                <span class="size-2 animate-pulse rounded-full bg-slate-400"></span>{{ __('بانتظار اختيار الكاشير…') }}
            </div>
        </div>
        <div id="fail" class="mt-8 hidden rounded-3xl border border-slate-200 bg-white p-8 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xl font-bold">{{ __('لم يكتمل الربط') }}</div>
            <p class="mt-2 text-slate-500" data-fail="expired">{{ __('اختير رقم آخر أو انتهت مهلة الطلب. اضغط «ربط من جديد» واكتب الكود مرة أخرى.') }}</p>
            <p class="mt-2 hidden text-slate-500" data-fail="rejected">{{ __('رفض الكاشير طلب الربط. اضغط «ربط من جديد» واكتب الكود، ثم اطلب من الكاشير قبوله.') }}</p>
            <a href="{{ route('screens.code') }}" class="btn btn-primary mt-5">{{ __('ربط من جديد') }}</a>
        </div>
        <script>
        (() => {
            const status = @json(route('screens.pair.status', $p->token)), screen = @json(route('screens.show', $p->secret));
            const poll = async () => {
                try {
                    const r = await fetch(status, {headers: {Accept: 'application/json'}, cache: 'no-store'});
                    const {status: s} = await r.json();
                    if (s === 'paired') return location.replace(screen);
                    if (s !== 'scanned') {
                        if (s === 'rejected') document.querySelectorAll('[data-fail]').forEach(e => e.classList.toggle('hidden', e.dataset.fail !== 'rejected'));
                        document.getElementById('wait').classList.add('hidden');
                        return document.getElementById('fail').classList.remove('hidden');
                    }
                } catch {}
                setTimeout(poll, 1500);
            };
            setTimeout(poll, 1500);
        })();
        </script>
    @else
        <div class="mt-8 rounded-3xl border border-slate-200 bg-white p-8 dark:border-slate-800 dark:bg-slate-900">
            @if (! empty($unlinked))
                <div class="text-xl font-bold">{{ __('أُلغي ربط هذه الشاشة') }}</div>
                <p class="mt-2 text-slate-500">{{ __('لربطها مرة أخرى اضغط «ربط من جديد» واكتب الكود، ثم يقبل الكاشير الطلب في نقطة البيع.') }}</p>
            @else
                <div class="text-xl font-bold">{{ __('رمز الربط غير صالح') }}</div>
                <p class="mt-2 text-slate-500">{{ __('انتهت مهلة طلب الربط أو استُخدم من جهاز آخر. اضغط «ربط من جديد» واكتب الكود مرة أخرى.') }}</p>
            @endif
            <a href="{{ route('screens.code') }}" class="btn btn-primary mt-5">{{ __('ربط من جديد') }}</a>
        </div>
    @endif
</main>
</body>
</html>
