{{-- محاكي صفحة مزود التقسيط: تابي وتمارا وMISpay وNEO (بلا مفاتيح، في local وtesting فقط) --}}
@php($provider ??= $tabby ? 'tabby' : 'tamara')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __(\App\Payments\Bnpl::NAMES[$provider] ?? $provider) }} — {{ __('محاكاة') }}</title>
    @include('store.theme-init', ['mode' => 'toggle'])
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <div class="mx-auto max-w-sm space-y-4 py-10 text-center">
        <div>@include('store.pay-icons', ['only' => [$provider]])</div>
        <div class="card">
            <p class="text-sm font-bold">{{ __('وضع المحاكاة: لا يُخصم أي مبلغ.') }}</p>
            <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ number_format($amount, 2) }} SAR</p>
            @if ($n = ['tabby' => 4, 'tamara' => 3][$provider] ?? null)<p class="mt-1 text-xs text-slate-500">{{ __(':n دفعات', ['n' => $n]) }}</p>@endif
            <form method="POST" action="{{ route('store.pay.decide', $id) }}" class="mt-4 grid gap-2">@csrf
                <button name="approve" value="1" class="btn btn-primary w-full" data-sim-approve>{{ __('موافقة') }}</button>
                <button name="approve" value="0" class="btn btn-ghost w-full border border-slate-300 dark:border-slate-700" data-sim-decline>{{ __('رفض') }}</button>
            </form>
        </div>
    </div>
</body>
</html>
