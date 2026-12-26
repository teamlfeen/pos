{{-- بطاقة الطلب بدل البيجر (TAS-3936): يفتحها الزبون من رمز الفاتورة، فيرى رقم طلبه وحالته ويضيفه إلى محفظة جواله ليصله إشعار حين يجهز --}}
@php
    $live = ! $c['voided'];
    $ready = $c['state'] === 'ready';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.tab-icon', ['est' => $est])
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('طلبك') }} {{ $c['display_code'] }} — {{ $c['store'] }}</title>
    <script>
        if ((localStorage.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : '')) === 'dark') {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-sm space-y-4 py-6" data-order-pass>
        <div class="text-center text-sm font-semibold">{{ $c['store'] }}</div>
        <section class="rounded-2xl bg-white p-6 text-center shadow-sm ring-1 ring-black/5 dark:bg-slate-900 dark:ring-white/10">
            <div class="text-sm text-slate-500 dark:text-slate-400">{{ __('رقم الطلب') }}</div>
            <div class="mt-1 text-6xl font-bold tabular-nums" dir="ltr">{{ $c['display_code'] }}</div>
            <div class="mt-4 inline-flex items-center gap-2 rounded-full px-4 py-1.5 text-sm font-semibold {{ $ready ? 'bg-black text-white dark:bg-white dark:text-black' : 'bg-slate-100 dark:bg-slate-800' }}" data-state="{{ $c['state'] }}">
                @if ($live && ! $ready)<span class="size-2 animate-pulse rounded-full bg-current"></span>@endif{{ $c['status'] }}
            </div>
            <div class="mt-3 text-sm text-slate-500 dark:text-slate-400">{{ collect([$c['place'] ?: $c['service'], $c['branch']])->filter()->implode(' · ') }}</div>
        </section>
        @if ($live && ! $ready)
            <section class="space-y-3 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-black/5 dark:bg-slate-900 dark:ring-white/10">
                <div class="font-semibold">{{ __('لا تنتظر عند الكاشير') }}</div>
                <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('أضف الطلب إلى محفظة جوالك، وسيصلك إشعار على شاشة القفل حين يجهز طلبك.') }}</p>
                @include('wallet.buttons', ['pass' => $pass])
                <p class="text-xs text-slate-500 dark:text-slate-400">{{ __('وتتحدث هذه الصفحة تلقائيًا إن أبقيتها مفتوحة.') }}</p>
            </section>
        @endif
        @if ($live && ! $ready)<script>setTimeout(() => location.reload(), 15000);</script>@endif
    </main>
</body>
</html>
