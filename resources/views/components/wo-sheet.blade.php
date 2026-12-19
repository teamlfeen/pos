{{--
    ورقة أمر الشغل بهوية المنشأة (TAS-3145): شريط لون الهوية، والشعار والاسم والفرع ونص الرأس، وعنوان الورقة ورقمها وتاريخها،
    ورمز QR للتتبع، ثم المحتوى، ثم التذييل. $s من WorkOrderPrint::settings و$h من WorkOrderPrint::head.
    $paper يحدد المقاس (a4 | a5 | 80)، والحراري يرتب الرأس عموديًا.
--}}
@props(['order', 'est', 's', 'h', 'title', 'paper' => 'a4'])
@php
    $tz = config('app.display_timezone');
    $thermal = $paper === '80';
    $page = ['a4' => 'A4', 'a5' => 'A5', '80' => '80mm auto'][$paper];
    $width = ['a4' => 'max-w-3xl', 'a5' => 'max-w-xl', '80' => 'max-w-[72mm]'][$paper];
    $en = $s['lang'] === 'en';
@endphp
<!DOCTYPE html>
<html lang="{{ $s['lang'] }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $order->number }} — {{ $title }}</title>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: {{ $page }}; margin: {{ $thermal ? '3mm' : ($paper === 'a5' ? '9mm' : '12mm') }}; }
        body { background: #fff; color: #000; --wo: {{ $h['color'] }}; --wo-on: {{ $h['on'] }}; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .wo-c { color: var(--wo); } .wo-bg { background: var(--wo); color: var(--wo-on); } .wo-bd { border-color: var(--wo); }
        .wo-soft { background: color-mix(in srgb, var(--wo) 8%, #fff); }
        .wo-sec { margin-top: {{ $thermal ? '10px' : '18px' }}; break-inside: avoid; }
        .wo-h { display: flex; align-items: center; gap: 6px; font-weight: 700; margin-bottom: 6px; }
        .wo-h::before { content: ""; width: 4px; height: 1.1em; border-radius: 2px; background: var(--wo); }
        .wo-t { width: 100%; border-collapse: collapse; }
        .wo-t th { background: color-mix(in srgb, var(--wo) 10%, #fff); text-align: start; font-weight: 600; }
        .wo-t td, .wo-t th { border: 1px solid #d4d4d8; padding: {{ $thermal ? '3px 4px' : '5px 8px' }}; vertical-align: top; }
        .wo-kv td:nth-child(odd) { width: {{ $thermal ? '30%' : '8rem' }}; background: #f4f4f5; font-weight: 600; }
        footer svg { max-width: 100%; }
        @media screen and (max-width: 560px) { .wo-head { flex-wrap: wrap; } .wo-head > :last-child { flex-basis: 100%; text-align: start; } .wo-paper { padding: 12px !important; } .wo-paper > .wo-bg:first-child { margin: -12px -12px 16px !important; } }
        @media screen { body { background: #e4e4e7; } .wo-paper { background: #fff; box-shadow: 0 1px 6px rgba(0,0,0,.15); margin: 16px auto; } }
    </style>
</head>
<body class="font-sans {{ $thermal ? 'text-[11px]' : 'text-sm' }} leading-relaxed" @unless (request()->has('preview') || request()->has('tpl')) onload="window.print()" @endunless>
<div class="wo-paper mx-auto {{ $width }} {{ $thermal ? 'p-2' : 'p-6' }}">
    <div class="wo-bg {{ $thermal ? '-mx-2 -mt-2' : '-mx-6 -mt-6' }} mb-4 h-1.5"></div>
    @if ($thermal)
        <header class="text-center">
            @if ($h['logo'])<img src="{{ $h['logo'] }}" alt="{{ $h['name'] }}" class="mx-auto mb-1 max-h-14 max-w-[60%]">@endif
            <div class="text-base font-bold">{{ $h['name'] }}</div>
            <div>{{ $order->branch->name }}</div>
            @if ($h['header'])<div class="mt-0.5 whitespace-pre-line text-[10px] text-zinc-600">{{ $h['header'] }}</div>@endif
            <div class="wo-bg mt-2 rounded px-2 py-1 font-bold">{{ $title }}</div>
            <div class="mt-1 text-lg font-bold" dir="ltr">{{ $order->number }}</div>
            <div class="text-zinc-600">{{ $order->created_at->timezone($tz)->format('Y-m-d H:i') }}</div>
        </header>
    @else
        <header class="wo-head wo-bd flex items-start gap-4 border-b-2 pb-4">
            @if ($h['logo'])<img src="{{ $h['logo'] }}" alt="{{ $h['name'] }}" class="max-h-20 max-w-[28%] shrink-0 object-contain">@endif
            <div class="min-w-0 flex-1">
                <div class="wo-c text-xl font-extrabold">{{ $h['name'] }}</div>
                <div class="text-zinc-700">{{ $order->branch->name }}@if ($h['legal'] !== $h['name']) · {{ $h['legal'] }}@endif</div>
                @if ($h['header'])<div class="mt-1 whitespace-pre-line text-xs text-zinc-600">{{ $h['header'] }}</div>@endif
            </div>
            <div class="shrink-0 text-end">
                <div class="wo-bg inline-block rounded-md px-3 py-1 text-base font-bold">{{ $title }}</div>
                <div class="mt-1 text-lg font-bold" dir="ltr">{{ $order->number }}</div>
                <div class="text-xs text-zinc-600">{{ $order->created_at->timezone($tz)->format('Y-m-d H:i') }}</div>
            </div>
        </header>
    @endif

    {{ $slot }}

    <footer class="mt-6 flex items-end justify-between gap-4 border-t border-zinc-200 pt-3 {{ $thermal ? 'flex-col items-center text-center' : '' }}">
        <div class="min-w-0 flex-1 text-xs text-zinc-600">
            @if ($h['footer'])<div class="whitespace-pre-line">{{ $h['footer'] }}</div>@endif
            <div class="mt-2">{!! \App\Support\Barcode::code128Svg($order->number, $thermal ? 34 : 40, $thermal ? 1.1 : 1.4) !!}</div>
        </div>
        @if ($h['track'])
            <div class="shrink-0 text-center text-[10px] text-zinc-600">
                <img src="{{ \App\Support\Barcode::qrDataUri($h['track'], $thermal ? 110 : 96) }}" alt="QR" class="mx-auto" width="{{ $thermal ? 110 : 96 }}" height="{{ $thermal ? 110 : 96 }}">
                <div>{{ __('امسح لمتابعة حالة الأمر') }}</div>
            </div>
        @endif
    </footer>
</div>
</body>
</html>
