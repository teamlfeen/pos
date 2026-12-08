{{-- ملصق صفحة الفروع للطباعة (TAS-3217): الشعار والاسم ورمز QR، يُعلّق في المحل أو على الطاولة فيفتح العميل الفروع بجواله --}}
@php
    $lang = app()->getLocale();
    $host = preg_replace('#^https?://#', '', $url);
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('ملصق فروع :name', ['name' => $title]) }}</title>
    @include('partials.tab-icon', ['est' => $est])
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4; margin: 0; }
        @media print { .no-print { display: none !important; } body { background: #fff !important; } .sheet { box-shadow: none !important; margin: 0 !important; } }
        .sheet { width: 210mm; min-height: 297mm; }
        .qr > svg { width: 100%; height: auto; display: block; }
        @media screen and (max-width: 840px) { .sheet { width: 100%; min-height: 0; } }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 antialiased">
    <div class="no-print mx-auto flex max-w-[210mm] flex-wrap items-center justify-between gap-2 px-4 py-3">
        <p class="text-sm text-slate-600">{{ __('اطبعه على ورق A4 وضعه في المحل، ويمسح العملاء الرمز بكاميرا الجوال.') }}</p>
        <button type="button" class="btn btn-primary" onclick="print()" data-print>{{ __('طباعة') }}</button>
    </div>
    <main class="sheet mx-auto mb-8 flex flex-col items-center justify-between bg-white px-[18mm] py-[20mm] text-center shadow-lg" data-poster>
        <div class="flex flex-col items-center gap-4">
            @if ($logo)<img src="{{ $logo }}" alt="" class="h-28 w-auto max-w-[60mm] object-contain">@endif
            <h1 class="text-4xl font-extrabold leading-tight">{{ $title }}</h1>
        </div>
        <div class="flex flex-col items-center gap-6">
            <p class="text-3xl font-bold">{{ __('امسح الرمز لتصل إلى فروعنا') }}</p>
            <div class="qr w-[110mm] max-w-full rounded-3xl border-4 border-slate-900 p-5">{!! $qr !!}</div>
            <p class="text-lg text-slate-600">{{ __('المواقع والاتجاهات وساعات الدوام والاتصال وواتساب') }}</p>
        </div>
        <p class="text-xl font-semibold" dir="ltr">{{ $host }}</p>
    </main>
</body>
</html>
