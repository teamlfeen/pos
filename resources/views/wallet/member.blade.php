@php $f = fn ($v) => number_format((float) $v, 2); @endphp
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
        @php
            $on = fn (string $f) => in_array($f, $c['fields'] ?? [], true);
            $col = $pass->colors();
            $d = $pass->design();
        @endphp
        <div class="relative aspect-[1.586] overflow-hidden rounded-2xl p-5 shadow-xl ring-1 ring-black/10" style="background: {{ $col['bg'] }}; color: {{ $col['fg'] }}">
            @if ($d['strip'] !== 'none')
                <img src="{{ route('wallet.strip', [$pass->serial, 'v' => substr(md5(json_encode([$d, $col])), 0, 8)]) }}" alt="" class="pointer-events-none absolute inset-0 h-full w-full object-cover opacity-40">
            @endif
            <div class="relative flex items-start justify-between gap-2">
                <div class="text-lg font-bold" dir="auto">{{ $c['title'] }}</div>
                @if ($c['status'])<span class="rounded-full border border-current px-2 py-0.5 text-xs opacity-80">{{ $c['status'] }}</span>@endif
            </div>
            @if ($on('name'))<div class="relative mt-1 truncate text-sm opacity-80">{{ $c['holder'] }}</div>@endif
            <div class="absolute inset-x-5 bottom-5">
                @if ($c['points'] !== null && $on('points'))
                    <div class="text-xs" style="color: {{ $col['label'] }}">{{ __('رصيد النقاط') }}</div>
                    <div class="flex items-baseline justify-between gap-2">
                        <div class="text-4xl font-bold tabular-nums" dir="ltr">{{ number_format($c['points']) }}</div>
                        @if ($on('value'))<div class="text-sm tabular-nums opacity-80" dir="ltr">≈ {{ $f($c['points_value']) }} <span class="text-xs opacity-60">SAR</span></div>@endif
                    </div>
                @endif
                <div class="mt-2 flex items-center justify-between gap-2 text-sm">
                    @if ($on('code'))<span class="font-mono tracking-widest" dir="ltr">{{ $c['display_code'] }}</span>@else<span></span>@endif
                    @if ($c['tier'] && $on('tier'))<span class="rounded-full border border-current px-2 py-0.5 text-xs">{{ $c['tier'] }}</span>@endif
                </div>
            </div>
        </div>
        @if ($c['credit'] !== null && $on('balance'))
            <div class="card !p-3 text-center text-sm">{{ __('رصيدك') }}: <b class="tabular-nums">{{ $f($c['credit']) }}</b> {{ __('ر.س') }}</div>
        @endif
        <div class="card flex flex-col items-center gap-2 text-center">
            <div class="rounded-xl bg-white p-2">{!! \App\Support\Barcode::qrSvg($c['code'], 160) !!}</div>
            <p class="text-sm text-slate-500">{{ __('اعرض الرمز عند الدفع لتُحتسب لك النقاط أو تستبدلها.') }}</p>
        </div>
        @include('wallet.buttons', ['pass' => $pass])
        @if ($c['footer'])<p class="text-center text-sm" dir="auto">{{ $c['footer'] }}</p>@endif
        <p class="text-center text-xs text-slate-500">{{ __('بطاقتك في أي فرع من فروع :name. يتحدث رصيد النقاط في المحفظة تلقائيًا بعد كل عملية.', ['name' => $est->name]) }}</p>
    </div>
</body>
</html>
