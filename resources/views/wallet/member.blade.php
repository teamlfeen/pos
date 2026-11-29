@php($f = fn ($v) => number_format((float) $v, 2))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $c['title'] }} — {{ $est->name }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <div class="mx-auto max-w-sm space-y-4 py-6">
        <div class="text-center text-sm font-semibold">{{ $est->name }}</div>
        <div class="relative aspect-[1.586] overflow-hidden rounded-2xl bg-slate-900 p-5 text-white shadow-xl dark:bg-white dark:text-slate-900">
            <div class="flex items-start justify-between gap-2">
                <div class="text-lg font-bold">{{ $c['title'] }}</div>
                @if ($c['status'])<span class="rounded-full border border-current px-2 py-0.5 text-xs opacity-80">{{ $c['status'] }}</span>@endif
            </div>
            <div class="mt-1 truncate text-sm opacity-80">{{ $c['holder'] }}</div>
            <div class="absolute inset-x-5 bottom-5">
                @if ($c['points'] !== null)
                    <div class="text-xs opacity-60">{{ __('رصيد النقاط') }}</div>
                    <div class="flex items-baseline justify-between gap-2">
                        <div class="text-4xl font-bold tabular-nums" dir="ltr">{{ number_format($c['points']) }}</div>
                        <div class="text-sm tabular-nums opacity-80" dir="ltr">≈ {{ $f($c['points_value']) }} <span class="text-xs opacity-60">SAR</span></div>
                    </div>
                @endif
                <div class="mt-2 font-mono text-sm tracking-widest" dir="ltr">{{ $c['display_code'] }}</div>
            </div>
        </div>
        <div class="card flex flex-col items-center gap-2 text-center">
            <div class="rounded-xl bg-white p-2">{!! \App\Support\Barcode::qrSvg($c['code'], 160) !!}</div>
            <p class="text-sm text-slate-500">{{ __('اعرض الرمز عند الدفع لتُحتسب لك النقاط أو تستبدلها.') }}</p>
        </div>
        @include('wallet.buttons', ['pass' => $pass])
        <p class="text-center text-xs text-slate-500">{{ __('بطاقتك في أي فرع من فروع :name. يتحدث رصيد النقاط في المحفظة تلقائيًا بعد كل عملية.', ['name' => $est->name]) }}</p>
    </div>
</body>
</html>
