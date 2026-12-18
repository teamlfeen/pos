@php
    // $o خيارات القالب (LabelTemplates::normalize)، و$cols أعمدة A4 أو null للرول
    [$w, $h, $cols] = [$o['width'], $o['height'], \App\Support\LabelTemplates::SIZES[$o['size']][3]];
    $small = $h <= 25 || $w <= 40;
    $fs = ($small ? 7.5 : 9) * \App\Support\LabelTemplates::FONT_SCALE[$o['font']]; // حجم الخط الأساسي px
    $perSheet = $cols ? $cols * (int) floor(297 / $h) : 1;
    $cells = array_merge(array_fill(0, $skip, null), $labels);
    $shown = array_values(array_diff($o['order'], $o['hide'], $logo ? [] : ['logo']));
    // العنصران المتجاوران من زوج (الشعار والاسم، والسعر والرمز) يُطبعان في سطر واحد
    $rows = [];
    for ($i = 0; $i < count($shown); $i++) {
        $pair = collect(\App\Support\LabelTemplates::PAIRS)->first(fn ($p) => in_array([$shown[$i], $shown[$i + 1] ?? null], [$p, array_reverse($p)], true));
        $rows[] = $pair ? [$shown[$i], $shown[++$i]] : [$shown[$i]];
    }
    $bcH = max(6, min(14, round($h * 0.28, 1)));
    // محاذاة العنصر المختارة وحده (TAS-3150)، وnull = يتبع المحاذاة العامة كما كان
    $al = fn (string $k) => $o['aligns'][$k] ?? null;
    // سمة style كاملة أو لا شيء، فلا يتغير الملصق بلا اختيار (القيم من قائمة ثابتة)
    $alStyle = fn (string $k) => $al($k) ? ' style="text-align: '.$al($k).';"' : '';
    $logoStyle = fn () => match ($al('logo')) { 'left' => ' style="margin: 0 auto 0 0;"', 'right' => ' style="margin: 0 0 0 auto;"', 'center' => ' style="margin: 0 auto;"', default => '' };
    $rtl = \App\Support\Locales::dir() === 'rtl';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('ملصقات باركود') }} — {{ count($labels) }}</title>
<style>
    @page { size: {{ $cols ? '210mm 297mm' : $w.'mm '.$h.'mm' }}; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #e4e4e7; font-family: 'SaudiRiyal', 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #000; }
    .sheet { background: #fff; margin: 0 auto 8mm; }
    .a4 { width: 210mm; height: 297mm; display: grid; grid-template-columns: repeat({{ $cols ?: 1 }}, {{ $w }}mm); grid-auto-rows: {{ $h }}mm; align-content: start; justify-content: center; }
    .roll { width: {{ $w }}mm; height: {{ $h }}mm; }
    .l { width: {{ $w }}mm; height: {{ $h }}mm; padding: {{ $small ? '1mm 1.5mm' : '1.8mm 2.5mm' }}; overflow: hidden; display: flex; flex-direction: column; justify-content: space-between; gap: .3mm; font-size: {{ $fs }}px; line-height: 1.25; text-align: {{ $o['align'] === 'start' ? 'start' : 'center' }}; }
    .a4 .l { outline: 1px dashed #d4d4d8; outline-offset: -1px; }
    .brand { font-size: .85em; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
    .logo { display: block; height: {{ $o['logo_height'] }}mm; max-width: 100%; object-fit: contain; {{ $o['align'] === 'start' ? '' : 'margin: 0 auto;' }} }
    .head { display: flex; align-items: center; gap: 1.5mm; {{ $o['align'] === 'start' ? '' : 'justify-content: center;' }} min-width: 0; }
    .head .logo { margin: 0; max-width: 45%; flex-shrink: 0; }
    .name { font-weight: 700; display: -webkit-box; -webkit-line-clamp: {{ $small ? 1 : 2 }}; -webkit-box-orient: vertical; overflow: hidden; }
    .meta { font-size: .9em; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    /* لا يُضغط إلا الباركود عند ضيق الملصق، فلا تتداخل الأسطر */
    .l > * { flex-shrink: 0; }
    .l > .bcw { flex-shrink: 1; min-height: 0; display: flex; flex-direction: column; }
    .bc { display: block; margin: 0 auto; width: 100%; height: {{ $bcH }}mm; min-height: 3mm; flex: 0 1 auto; object-fit: fill; }
    .code { direction: ltr; font-size: .9em; letter-spacing: .5px; text-align: center; }
    .row { display: flex; align-items: baseline; justify-content: space-between; gap: 4px; }
    /* سطر الزوج بمحاذاة لكل عنصر: يسار ووسط ويمين فعلية */
    .slots { display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; gap: 4px; direction: ltr; min-width: 0; }
    .slot { display: flex; align-items: baseline; gap: 1.5mm; min-width: 0; }
    .slot-center { justify-content: center; } .slot-right { justify-content: flex-end; }
    .slot .logo { margin: 0; max-width: 100%; }
    .price { font-weight: 800; font-size: {{ $small ? 1.45 : 1.7 }}em; direction: ltr; white-space: nowrap; }
    .cur { font-size: .6em; font-weight: 600; }
    .toolbar { text-align: center; padding: 10px; font-size: 14px; }
    .toolbar button, .toolbar a { display: inline-block; padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    .roll + .roll { margin-top: 3mm; }
    @if ($preview ?? false)
    body { padding: 6mm 0; overflow-x: hidden; }
    .sheet { box-shadow: 0 1px 4px rgba(0,0,0,.18); }
    @endif
    @media print {
        body { background: #fff; }
        .toolbar { display: none; }
        .sheet { margin: 0; }
        .a4 { page-break-after: always; }
        .a4 .l { outline: 0; }
        .roll { page-break-after: always; }
        .roll + .roll { margin-top: 0; }
    }
</style>
</head>
<body>
    @unless ($preview ?? false)
    <div class="toolbar">
        <button type="button" onclick="print()">{{ __('طباعة :n ملصق', ['n' => count($labels)]) }}</button>
        <span style="color:#52525b">{{ $tplName }} · {{ __(\App\Support\LabelTemplates::SIZES[$o['size']][0]) }}@if ($o['size'] === 'custom') <span dir="ltr">{{ $w }}×{{ $h }}</span>@endif — {{ __('اضبط الطابعة على المقاس نفسه وبهوامش صفرية') }}</span>
    </div>
    @endunless
    @foreach (array_chunk($cells, $perSheet) as $chunk)
        <div class="sheet {{ $cols ? 'a4' : 'roll' }}">
            @foreach ($chunk as $l)
                @if (! $l)
                    <div class="l"></div>
                    @continue
                @endif
                <div class="l">
                    @foreach ($rows as $row)
                        {{-- السعر وحده في سطره (رمز الصنف مخفي) يأخذ خانته كذلك، لا بداية السطر --}}
                        @if ((count($row) === 2 || $row === ['price']) && array_filter(array_map($al, $row)))
                            <div class="slots">
                                @foreach (['left', 'center', 'right'] as $slot)
                                    <div class="slot slot-{{ $slot }}">@foreach ($row as $k)@if (\App\Support\LabelTemplates::alignOf($o, $k, $rtl) === $slot)@include('partials.label-element', ['k' => $k])@endif @endforeach</div>
                                @endforeach
                            </div>
                            @if (in_array('price', $row, true))
                                @isset($l['weight'])<div class="row meta"><span>{{ __('الوزن') }} <b dir="ltr">{{ number_format($l['weight'], 3) }}</b> {{ __('كجم') }}</span><span>{{ __('الكيلو') }} <b dir="ltr">{{ number_format($l['per_kg'], 2) }}</b></span></div>@endisset
                                @isset($l['packed'])<div class="meta">{{ __('تعبئة') }} <span dir="ltr">{{ $l['packed'] }}</span>@if ($l['batch'] && $l['batch']['expires']) · {{ __('ينتهي') }} <span dir="ltr">{{ $l['batch']['expires'] }}</span>@endif</div>@endisset
                            @endif
                        @elseif ($row === ['logo', 'brand'] || $row === ['brand', 'logo'])
                            <div class="head">@foreach ($row as $k)@if ($k === 'logo')<img class="logo" src="{{ $logo }}" alt="">@else<span class="brand">{{ $brand }}</span>@endif @endforeach</div>
                        @elseif (in_array('price', $row, true))
                            <div class="row">
                                @foreach ($row as $k)
                                    @if ($k === 'price')<span class="price">{{-- رمز الريال يسار الرقم كبقية النظام (طلب حسن 06/12) --}}<span class="cur">⃁</span> {{ number_format($l['price'], 2) }}@if (isset($l['per_kg']) && ! isset($l['weight']))<span class="cur"> / {{ __('كجم') }}</span>@endif</span>@else<span class="meta" dir="ltr">{{ $l['sku'] }}</span>@endif
                                @endforeach
                            </div>
                            {{-- الصنف الموزون: الوزن وسعر الكيلو وتاريخ التعبئة مع السعر دائمًا --}}
                            @isset($l['weight'])<div class="row meta"><span>{{ __('الوزن') }} <b dir="ltr">{{ number_format($l['weight'], 3) }}</b> {{ __('كجم') }}</span><span>{{ __('الكيلو') }} <b dir="ltr">{{ number_format($l['per_kg'], 2) }}</b></span></div>@endisset
                            @isset($l['packed'])<div class="meta">{{ __('تعبئة') }} <span dir="ltr">{{ $l['packed'] }}</span>@if ($l['batch'] && $l['batch']['expires']) · {{ __('ينتهي') }} <span dir="ltr">{{ $l['batch']['expires'] }}</span>@endif</div>@endisset
                        @else
                            @switch($row[0])
                                @case('logo')<img class="logo" src="{{ $logo }}" alt=""{!! $logoStyle() !!}>@break
                                @case('brand')<div class="brand"{!! $alStyle('brand') !!}>{{ $brand }}</div>@break
                                @case('name')<div class="name"{!! $alStyle('name') !!}>{{ $l['name'] }}</div>@break
                                @case('variant')@if ($l['variant'])<div class="meta"{!! $alStyle('variant') !!}>{{ $l['variant'] }}</div>@endif @break
                                @case('barcode')@if ($l['barcode'])<div class="bcw"><img class="bc" src="{{ $l['barcode'] }}" alt="{{ $l['code'] }}"><div class="code"{!! $alStyle('barcode') !!}>{{ $l['code'] }}</div></div>@endif @break
                                @case('sku')<div class="meta" dir="ltr"{!! $alStyle('sku') !!}>{{ $l['sku'] }}</div>@break
                                @case('batch')@if ($l['batch'] && ! isset($l['packed']))<div class="meta"{!! $alStyle('batch') !!}>{{ __('دفعة') }} <span dir="ltr">{{ $l['batch']['no'] }}</span>@if ($l['batch']['expires']) · {{ __('ينتهي') }} <span dir="ltr">{{ $l['batch']['expires'] }}</span>@endif</div>@endif @break
                            @endswitch
                        @endif
                    @endforeach
                    @unless (in_array('price', $shown, true))
                        @isset($l['weight'])<div class="row meta"><span>{{ __('الوزن') }} <b dir="ltr">{{ number_format($l['weight'], 3) }}</b> {{ __('كجم') }}</span><span>{{ __('السعر') }} <b dir="ltr">{{ number_format($l['price'], 2) }}</b></span></div>@endisset
                    @endunless
                </div>
            @endforeach
        </div>
    @endforeach
    @if ($preview ?? false)
    {{-- المعاينة داخل إطار ضيق: تُصغَّر الورقة لتظهر كاملة --}}
    <script>
        const fit = () => document.querySelectorAll('.sheet').forEach((s) => { s.style.zoom = 1; s.style.zoom = Math.min(1, (innerWidth - 16) / s.offsetWidth); });
        addEventListener('resize', fit); fit();
    </script>
    @endif
</body>
</html>
