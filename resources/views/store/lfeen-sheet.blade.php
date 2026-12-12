{{-- الدفع عبر بوابة لفين داخل صفحة المتجر (TAS-3193): ورقة لفين فوق ملخص الدفعة، بدل التحويل إلى صفحتها --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('الدفع') }}@if ($store) — {{ $store->title() }}@endif</title>
    @include('store.theme-init', ['mode' => $store ? $store->designed()['style']['mode'] : 'toggle'])
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @include('partials.surface-theme', ['surface' => 'store'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <div class="mx-auto max-w-sm space-y-4 py-10 text-center">
        @if ($store)
            @php $logo = \App\Support\BranchBrand::logoUrl($store->branch) ?? $store->establishment->logoUrl(); @endphp
            @if ($logo)<img src="{{ $logo }}" alt="" class="mx-auto size-14 rounded-xl object-contain">@endif
            <div class="text-sm font-semibold">{{ $store->title() }}</div>
        @endif
        @include('payments.partials.lfeen-sheet', ['payee' => null])
    </div>
</body>
</html>
