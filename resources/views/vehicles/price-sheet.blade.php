{{-- ورقة سعر السيارة للمعرض (TAS-2942): صفحة A4 لكل سيارة، أبيض وأسود، للطباعة أو الحفظ PDF --}}
@php
    $en = app()->getLocale() === 'en';
    $estName = $en && $est->name_en ? $est->name_en : $est->name;
    $logo = $est->logoUrl();
    $money = fn ($n) => number_format((float) $n, floor((float) $n) == (float) $n ? 0 : 2);
    $printed = now(config('app.display_timezone'))->format('Y-m-d');
@endphp
<!DOCTYPE html>
<html lang="{{ $en ? 'en' : 'ar' }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('ورقة السعر') }} — {{ $sheets->count() === 1 ? $sheets[0]['name'] : $estName }}</title>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4; margin: 0; }
        html, body { background: #e5e5e5; color: #000; }
        .sheet { position: relative; width: 210mm; min-height: 297mm; margin: 6mm auto; padding: 10mm 11mm 9mm; background: #fff; box-shadow: 0 1px 6px rgba(0,0,0,.2); display: flex; flex-direction: column; overflow: hidden; }
        .bar { background: #000; color: #fff; padding: 2.2mm 4mm; font-weight: 700; font-size: 15px; }
        .sub { display: grid; background: #3a3a3a; color: #fff; font-size: 11px; font-weight: 600; }
        .sub > div, .cols > div { padding: 1.6mm 3mm; }
        .cols { display: grid; border: 1px solid #000; border-top: 0; font-size: 11px; line-height: 1.55; }
        .cols > div + div { border-inline-start: 1px solid #000; }
        .avoid { break-inside: avoid; }
        .off { color: #555; }
        .banner { position: absolute; z-index: 5; display: flex; align-items: center; justify-content: center; pointer-events: none; }
        .banner span { display: block; background: rgba(255,255,255,.88); border: 1.6mm solid #000; color: #000; font-weight: 900; line-height: 1.1; padding: 1mm 9mm 3mm; white-space: nowrap; letter-spacing: .02em; }
        .banner-diagonal { inset: 0; } .banner-diagonal span { transform: rotate(-28deg); }
        .banner-middle { inset: 0; } .banner-middle span { width: 100%; text-align: center; border-inline: 0; }
        .banner-top { inset: 0 0 auto; padding-top: 8mm; } .banner-top span { width: 100%; text-align: center; border-inline: 0; }
        .size-m span { font-size: 64px; } .size-l span { font-size: 112px; } .size-xl span { font-size: 168px; }
        .banner-top.size-xl span, .banner-middle.size-xl span { font-size: 150px; }
        @media print {
            html, body { background: #fff; }
            .sheet { margin: 0; box-shadow: none; height: 297mm; break-after: page; }
            .sheet:last-child { break-after: auto; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body class="font-sans" @unless (request()->has('noprint')) onload="window.print()" @endunless>
    <div class="no-print sticky top-0 z-10 flex flex-wrap items-center justify-center gap-2 bg-white/90 p-2 text-sm shadow">
        <button type="button" class="btn btn-primary" onclick="window.print()">{{ __('طباعة') }}</button>
        <a class="btn btn-ghost" href="{{ request()->fullUrlWithQuery(['lang' => $en ? 'ar' : 'en', 'noprint' => 1]) }}">{{ $en ? 'العربية' : 'English' }}</a>
        <span class="text-xs text-slate-500">{{ __('اختر في نافذة الطباعة: الورق A4، والهوامش «بلا»، وألغِ الرأس والتذييل.') }}</span>
    </div>

    @foreach ($sheets as $s)
        <section class="sheet" data-sheet>
            @if ($s['banner'])
                <div class="banner banner-{{ $s['place'] }} size-{{ $s['size'] }}" data-banner="{{ $s['status'] }}"><span>{{ $s['banner'] }}</span></div>
            @endif

            {{-- الشعار والمنشأة --}}
            <header class="flex items-start justify-between gap-4">
                <div class="flex items-center gap-3">
                    @if ($logo)<img src="{{ $logo }}" alt="" class="h-14 max-w-[55mm] object-contain">@endif
                    @unless ($logo)<div class="text-xl font-bold">{{ $estName }}</div>@endunless
                </div>
                <div class="text-end text-[10px] leading-4">
                    @if ($logo)<div class="font-semibold">{{ $estName }}</div>@endif
                    @if ($est->vat_number)<div>{{ __('الرقم الضريبي') }}: <bdi dir="ltr">{{ $est->vat_number }}</bdi></div>@endif
                    @if ($est->cr_number)<div>{{ __('السجل التجاري') }}: <bdi dir="ltr">{{ $est->cr_number }}</bdi></div>@endif
                </div>
            </header>

            {{-- الصورة والاسم والسعر ورمز الصفحة --}}
            <div class="mt-4 grid grid-cols-[62mm_1fr_36mm] items-center gap-5">
                <div class="grid h-[42mm] place-items-center overflow-hidden border border-black bg-neutral-100">
                    @if ($s['photo'])<img src="{{ $s['photo'] }}" alt="" class="h-full w-full object-cover grayscale">@endif
                </div>
                <div class="min-w-0 text-center">
                    <h1 class="text-[25px] font-extrabold leading-tight" dir="auto">{{ $s['name'] }}@if ($s['year'] && ! str_contains($s['name'], $s['year'])) {{ $s['year'] }}@endif</h1>
                    @if ($s['variant'])<div class="mt-0.5 text-sm font-semibold">{{ $s['variant'] }}</div>@endif
                    @if ($s['badges'])<div class="mt-1 text-[11px]">{{ implode(' · ', $s['badges']) }}</div>@endif
                    @if ($s['show_price'])
                        <div class="mt-2 text-base" data-net>{{ __('السعر') }} <b class="tabular-nums">{{ $money($s['net']) }}</b> <x-sar /></div>
                        @if ($s['vat_rate'] > 0)
                            <div class="text-[19px] font-bold" data-total>{{ __('السعر بعد الضريبة') }} <span class="tabular-nums">{{ $money($s['total']) }}</span> <x-sar /></div>
                            <div class="text-[10px]">{!! str_replace('@@%', '<bdi dir="ltr">'.e($money($s['vat_rate'])).'%</bdi>', e(__('شامل ضريبة القيمة المضافة :n%', ['n' => '@@']))) !!}</div>
                        @endif
                    @endif
                </div>
                <div class="text-center">
                    @if ($s['qr'])
                        <img src="{{ $s['qr'] }}" alt="" class="mx-auto h-[32mm] w-[32mm]" data-qr>
                        <div class="mt-1 text-[11px] font-semibold">{{ __('للتفاصيل امسح هنا') }}</div>
                    @endif
                </div>
            </div>

            {{-- المواصفات بمجموعات القالب، ثلاث مجموعات في كل صف --}}
            @if ($s['groups'])
                <div class="bar mt-4">{{ __('المواصفات') }}</div>
                @foreach (array_chunk($s['groups'], 3) as $row)
                    <div class="avoid">
                        <div class="sub" style="grid-template-columns: repeat(3, 1fr)">@foreach ($row as $g)<div>{{ $g['label'] }}</div>@endforeach</div>
                        <div class="cols" style="grid-template-columns: repeat(3, 1fr)">
                            @foreach ($row as $g)
                                <div>@foreach ($g['rows'] as $r)<div class="flex justify-between gap-2"><span class="font-semibold">{{ $r['label'] }}</span><span dir="auto" class="text-end">{{ $r['value'] }}</span></div>@endforeach</div>
                            @endforeach
                            @for ($i = count($row); $i < 3; $i++)<div></div>@endfor
                        </div>
                    </div>
                @endforeach
            @endif

            {{-- المزايا بحالة توفرها في هذه الفئة --}}
            @if ($s['features'])
                <div class="bar mt-4">{{ __('المزايا') }}</div>
                @foreach (array_chunk($s['features'], 3) as $row)
                    <div class="avoid">
                        <div class="sub" style="grid-template-columns: repeat(3, 1fr)">@foreach ($row as $g)<div>{{ $g['label'] }}</div>@endforeach</div>
                        <div class="cols" style="grid-template-columns: repeat(3, 1fr)">
                            @foreach ($row as $g)
                                <div>@foreach ($g['items'] as $f)<div @class(['off' => ! $f['on']]) data-feature="{{ $f['on'] ? 'on' : 'off' }}">{{ $f['label'] }}: <b>{{ $f['on'] ? ucfirst(__('متاح')) : __('غير متاح') }}</b></div>@endforeach</div>
                            @endforeach
                            @for ($i = count($row); $i < 3; $i++)<div></div>@endfor
                        </div>
                    </div>
                @endforeach
            @endif

            {{-- «حسب الأصول»: رقم الهيكل والممشى للمستعملة، وتاريخ الطباعة --}}
            <footer class="mt-auto flex flex-wrap items-end justify-between gap-x-6 gap-y-1 border-t-2 border-black pt-2 text-[10px]">
                <div class="flex flex-wrap gap-x-5 gap-y-1">
                    <span>{{ __('الحالة') }}: <b>{{ __(\App\Support\Vehicles::CONDITIONS[$s['condition']]) }}</b></span>
                    @if ($s['serial'])<span>{{ __('رقم الهيكل') }}: <b><bdi dir="ltr">{{ $s['serial'] }}</bdi></b></span>@endif
                    @if ($s['mileage'])<span>{{ __('الممشى') }}: <b>{{ $s['mileage'] }}</b></span>@endif
                    <span>{{ __('تاريخ الطباعة') }}: <bdi dir="ltr">{{ $printed }}</bdi></span>
                </div>
                <div>{{ __('الأسعار والمواصفات قابلة للتغيير، والمعتمد ما في الفاتورة.') }}</div>
            </footer>
        </section>
    @endforeach
</body>
</html>
