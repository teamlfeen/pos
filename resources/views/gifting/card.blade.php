{{-- بطاقة الإهداء للطباعة (TAS-2934): A6 أو 10×15 بالعرض، بزخرفة القالب ونص الإهداء واسم المرسل أو «مجهول»، بلا سعر --}}
@php
    use App\Support\Gifting;
    $g = $order->gift;
    $en = app()->getLocale() === 'en';
    $from = ! empty($g['anonymous']) ? __('مجهول') : ($g['from'] ?? null);
    $occ = ! empty($g['occasion']) ? Gifting::occasion($est, $g['occasion']) : null;
    [$w, $h] = $size === '10x15' ? ['150mm', '100mm'] : ['148mm', '105mm'];
@endphp
<!DOCTYPE html>
<html lang="{{ $en ? 'en' : 'ar' }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('بطاقة الإهداء') }} — {{ $order->number }}</title>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: {{ $w }} {{ $h }}; margin: 0; }
        html, body { background: #fff; color: #000; margin: 0; }
        .gc { position: relative; width: {{ $w }}; height: {{ $h }}; overflow: hidden; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 14mm 16mm; box-sizing: border-box; }
        .gc-art { position: absolute; inset: 0; width: 100%; height: 100%; }
        @media screen { html, body { background: #e5e7eb; } body { padding: 16px; } .gc { margin: 0 auto 12px; box-shadow: 0 4px 20px rgb(0 0 0 / .15); background: #fff; zoom: var(--fit, 1); } }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body class="font-sans" @unless (request()->has('noprint')) onload="window.print()" @endunless>
    <div class="no-print mx-auto mb-3 flex max-w-xl flex-wrap items-center justify-center gap-2 text-sm" style="width: {{ $w }}; max-width: 100%">
        @foreach (Gifting::settings($est)['cards'] as $k)
            <a href="{{ request()->fullUrlWithQuery(['card' => $k, 'noprint' => 1]) }}" class="rounded-full border px-3 py-1 {{ $k === $card ? 'border-black bg-black text-white' : 'border-slate-400 bg-white' }}">{{ Gifting::cardLabel($k) }}</a>
        @endforeach
        <a href="{{ request()->fullUrlWithQuery(['size' => $size === 'a6' ? '10x15' : 'a6', 'noprint' => 1]) }}" class="rounded-full border border-slate-400 bg-white px-3 py-1">{{ $size === 'a6' ? '10×15' : 'A6' }}</a>
        <button type="button" onclick="window.print()" class="rounded-full bg-black px-4 py-1 font-semibold text-white">{{ __('طباعة') }}</button>
    </div>

    <main class="gc" data-card="{{ $card }}">
        @include('gifting._card-art', ['card' => $card])
        <div class="relative z-10 w-full">
            @if ($occ)<div class="mb-2 text-xs uppercase tracking-widest">{{ Gifting::occasionName($occ) }}</div>@endif
            <div class="text-sm">{{ __('إلى') }}: <b class="text-base">{{ $g['name'] }}</b></div>
            <p class="mx-auto my-4 max-w-[105mm] whitespace-pre-line text-[17px] font-semibold leading-relaxed" data-card-message>{{ $g['message'] ?? __('مع أطيب التمنيات') }}</p>
            @if ($from)<div class="text-sm">{{ __('من') }}: <b>{{ $from }}</b></div>@endif
        </div>
        @if ($est?->logoUrl())
            <img src="{{ $est->logoUrl() }}" alt="" class="absolute bottom-[6mm] left-1/2 h-[7mm] max-w-[30mm] -translate-x-1/2 object-contain opacity-80" style="filter: grayscale(1)">
        @endif
    </main>
    {{-- على الجوال تُصغَّر البطاقة على الشاشة لتتسع لعرضها، والطباعة بمقاسها الحقيقي --}}
    <script>
        (function () {
            var w = document.querySelector('.gc').offsetWidth, fit = function () { document.documentElement.style.setProperty('--fit', Math.min(1, (document.body.clientWidth - 32) / w)); };
            fit(); addEventListener('resize', fit);
        })();
    </script>
</body>
</html>
