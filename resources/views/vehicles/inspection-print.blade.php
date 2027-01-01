{{-- تقرير فحص السيارة المستعملة (TAS-2931): A4 للطباعة أو الحفظ PDF، من اللوحة أو من صفحة السيارة في المتجر --}}
@php
    $en = app()->getLocale() === 'en';
    $top = \App\Support\Vehicles::sheet($est, $car)['top'];
    $name = $en && $car->name_en ? $car->name_en : $car->name;
    $tones = ['ok' => '', 'note' => 'font-semibold', 'fault' => 'font-bold underline'];
@endphp
<!DOCTYPE html>
<html lang="{{ $en ? 'en' : 'ar' }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('تقرير الفحص') }} — {{ $name }}</title>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    <style>@page { size: A4; margin: 12mm; } body { background: #fff; color: #000; } .avoid { break-inside: avoid; }</style>
</head>
<body class="mx-auto max-w-3xl p-4 font-sans text-sm sm:p-6" @unless (request()->has('noprint')) onload="window.print()" @endunless>
    <header class="flex flex-wrap items-start justify-between gap-3 border-b-2 border-black pb-3">
        <div>
            <div class="text-lg font-bold">{{ isset($store) ? $store->name : $est->name }}</div>
            <div class="text-xl font-bold">{{ __('تقرير فحص السيارة') }}</div>
            <div class="mt-1 text-base">{{ $name }}</div>
        </div>
        <div class="flex items-center gap-3">
            <div class="text-end text-xs">
                <div class="text-base font-bold">{{ $report['label'] }}</div>
                <div>{{ __(':n نقطة فحص', ['n' => $report['points']]) }}</div>
                @if ($report['date'])<div>{{ __('تاريخ الفحص') }}: <bdi dir="ltr">{{ $report['date'] }}</bdi></div>@endif
                @if ($report['by'])<div>{{ __('جهة الفحص') }}: {{ $report['by'] }}</div>@endif
            </div>
            <div class="grid h-20 w-20 place-items-center rounded-full border-4 border-black text-2xl font-bold tabular-nums">{{ $report['score'] }}%</div>
        </div>
    </header>

    @if ($top)
        <dl class="mt-3 grid grid-cols-2 gap-x-6 sm:grid-cols-4">
            @foreach ($top as $r)<div class="border-b border-black/20 py-1"><dt class="text-xs text-slate-600">{{ $r['label'] }}</dt><dd class="font-semibold">{{ $r['value'] }}</dd></div>@endforeach
        </dl>
    @endif
    @if ($report['note'])<p dir="auto" class="mt-3 whitespace-pre-line rounded border border-black/30 p-2">{{ $report['note'] }}</p>@endif

    <section class="avoid mt-4 grid gap-4 sm:grid-cols-5">
        <div class="sm:col-span-2">
            <h2 class="mb-1 font-bold">{{ __('رسم الهيكل') }}</h2>
            @include('vehicles._body', ['grades' => array_map(fn ($b) => $b['grade'], $report['body']), 'nums' => array_map(fn ($b) => $b['n'], $report['body']), 'class' => 'mx-auto h-64'])
        </div>
        <div class="sm:col-span-3">
            <h2 class="mb-1 font-bold">{{ __('العيوب والملاحظات') }}</h2>
            @forelse ($report['defects'] as $i => $d)
                <div class="avoid flex items-start gap-2 border-b border-black/20 py-1.5">
                    <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full border border-black text-xs font-bold">{{ $i + 1 }}</span>
                    <div class="min-w-0 flex-1"><b>{{ $d['label'] }}</b> — {{ $d['state'] }}@if ($d['note'])<div dir="auto" class="text-xs">{{ $d['note'] }}</div>@endif</div>
                    @if ($d['photo'])<img src="{{ $d['photo'] }}" alt="" class="h-12 w-16 rounded object-cover">@endif
                </div>
            @empty
                <p>{{ __('لا عيوب مسجلة.') }}</p>
            @endforelse
        </div>
    </section>

    <section class="mt-4 grid gap-4 sm:grid-cols-2">
        @foreach ($report['sections'] as $s)
            <table class="avoid w-full border-collapse">
                <caption class="mb-1 text-start font-bold">{{ $s['label'] }} <span class="text-xs font-normal">({{ $s['ok'] }}/{{ count($s['rows']) }} {{ __('سليم') }})</span></caption>
                @foreach ($s['rows'] as $r)
                    <tr class="border-b border-black/20"><td class="py-1">{{ $r['label'] }}@if ($r['note'])<div dir="auto" class="text-xs">{{ $r['note'] }}</div>@endif</td><td class="py-1 text-end {{ $tones[$r['s']] }}">{{ $r['state'] }}</td></tr>
                @endforeach
            </table>
        @endforeach
    </section>
    <p class="mt-6 text-xs text-slate-600">{{ __('يصف هذا التقرير حالة السيارة وقت الفحص، والنسبة محسوبة من البنود وأجزاء الهيكل المفحوصة.') }}</p>
</body>
</html>
