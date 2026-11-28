@php
    [$tName, $w, $h, $cols] = $template;
    $small = $h <= 25 || $w <= 40;
    $fs = $small ? 7.5 : 9; // حجم الخط الأساسي px
    $perSheet = $cols ? $cols * (int) floor(297 / $h) : 1;
    $cells = array_merge(array_fill(0, $skip, null), $labels);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('ملصقات باركود') }} — {{ count($labels) }}</title>
<style>
    @page { size: {{ $cols ? '210mm 297mm' : $w.'mm '.$h.'mm' }}; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #e4e4e7; font-family: 'SaudiRiyal', 'IBM Plex Sans Arabic', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #000; }
    .sheet { background: #fff; margin: 0 auto 8mm; }
    .a4 { width: 210mm; height: 297mm; display: grid; grid-template-columns: repeat({{ $cols ?: 1 }}, {{ $w }}mm); grid-auto-rows: {{ $h }}mm; align-content: start; justify-content: center; }
    .roll { width: {{ $w }}mm; height: {{ $h }}mm; }
    .l { width: {{ $w }}mm; height: {{ $h }}mm; padding: {{ $small ? '1mm 1.5mm' : '1.8mm 2.5mm' }}; overflow: hidden; display: flex; flex-direction: column; justify-content: space-between; font-size: {{ $fs }}px; line-height: 1.25; text-align: center; }
    .a4 .l { outline: 1px dashed #d4d4d8; outline-offset: -1px; }
    .store { font-size: .85em; color: #333; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .name { font-weight: 700; display: -webkit-box; -webkit-line-clamp: {{ $small ? 1 : 2 }}; -webkit-box-orient: vertical; overflow: hidden; }
    .meta { font-size: .9em; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bc { display: block; margin: 0 auto; width: 100%; height: {{ $small ? 7 : 10 }}mm; object-fit: fill; }
    .code { direction: ltr; font-size: .9em; letter-spacing: .5px; }
    .row { display: flex; align-items: baseline; justify-content: space-between; gap: 4px; }
    .price { font-weight: 800; font-size: {{ $small ? 1.45 : 1.7 }}em; direction: ltr; white-space: nowrap; }
    .cur { font-size: .6em; font-weight: 600; }
    .toolbar { text-align: center; padding: 10px; font-size: 14px; }
    .toolbar button, .toolbar a { padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    .roll + .roll { margin-top: 3mm; }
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
@include('partials.sar-font')
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="print()">{{ __('طباعة :n ملصق', ['n' => count($labels)]) }}</button>
        <span style="color:#52525b">{{ __($tName) }} — {{ __('اضبط الطابعة على المقاس نفسه وبهوامش صفرية') }}</span>
    </div>
    @foreach (array_chunk($cells, $perSheet) as $chunk)
        <div class="sheet {{ $cols ? 'a4' : 'roll' }}">
            @foreach ($chunk as $l)
                @if (! $l)
                    <div class="l"></div>
                    @continue
                @endif
                <div class="l">
                    @isset($fields['store'])<div class="store">{{ $store }}</div>@endisset
                    @isset($fields['name'])<div class="name">{{ $l['name'] }}</div>@endisset
                    @if (isset($fields['variant']) && $l['variant'])<div class="meta">{{ $l['variant'] }}</div>@endif
                    @if ($l['barcode'])
                        <div><img class="bc" src="{{ $l['barcode'] }}" alt="{{ $l['code'] }}"><div class="code">{{ $l['code'] }}</div></div>
                    @endif
                    @isset($l['weight'])<div class="row meta"><span>{{ __('الوزن') }} <b dir="ltr">{{ number_format($l['weight'], 3) }}</b> {{ __('كجم') }}</span><span>{{ __('الكيلو') }} <b dir="ltr">{{ number_format($l['per_kg'], 2) }}</b></span></div>@endisset
                    <div class="row">
                        @isset($fields['price'])<span class="price">{{ number_format($l['price'], 2) }} <span class="cur">⃁{{ isset($l['per_kg']) && ! isset($l['weight']) ? ' / '.__('كجم') : '' }}</span></span>@endisset
                        @isset($fields['sku'])<span class="meta" dir="ltr">{{ $l['sku'] }}</span>@endisset
                    </div>
                    @isset($l['packed'])<div class="meta">{{ __('تعبئة') }} <span dir="ltr">{{ $l['packed'] }}</span>@if ($l['batch'] && $l['batch']['expires']) · {{ __('ينتهي') }} <span dir="ltr">{{ $l['batch']['expires'] }}</span>@endif</div>@endisset
                    @if (isset($fields['batch']) && $l['batch'] && ! isset($l['packed']))<div class="meta">{{ __('دفعة') }} <span dir="ltr">{{ $l['batch']['no'] }}</span>@if ($l['batch']['expires']) · {{ __('ينتهي') }} <span dir="ltr">{{ $l['batch']['expires'] }}</span>@endif</div>@endif
                </div>
            @endforeach
        </div>
    @endforeach
</body>
</html>
