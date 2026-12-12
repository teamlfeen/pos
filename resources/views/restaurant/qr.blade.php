<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <meta charset="utf-8">
    @include('partials.print-fonts')
    <title>{{ __('رموز الطاولات') }} — {{ $branch->name }}</title>
    <style>
        @page { size: A4; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Cairo", Tahoma, Arial, sans-serif; color: #000; background: #fff; }
        .bar { display: flex; gap: 8px; justify-content: center; padding: 12px; border-bottom: 1px solid #ddd; }
        .bar button { font: inherit; padding: 8px 18px; border-radius: 10px; border: 1px solid #000; background: #000; color: #fff; cursor: pointer; }
        .grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8mm; padding: 8mm; }
        .card { border: 1.5px solid #000; border-radius: 6mm; padding: 7mm 6mm; text-align: center; break-inside: avoid; page-break-inside: avoid; height: 128mm; display: flex; flex-direction: column; align-items: center; justify-content: space-between; }
        /* الشعار في وسط الرمز (طلب حسن #119): الرمز بتصحيح أخطاء عالٍ فيبقى مقروءًا */
        .top { display: flex; flex-direction: column; align-items: center; gap: 1mm; }
        .est { font-size: 16pt; font-weight: 800; line-height: 1.2; }
        .area { font-size: 10pt; color: #444; }
        .qrbox { position: relative; padding: 3mm; border: 1.5px solid #000; border-radius: 5mm; line-height: 0; }
        .qr { width: 62mm; height: 62mm; display: block; }
        .mark { position: absolute; inset: 0; margin: auto; width: 15mm; height: 15mm; border-radius: 3mm; background: #fff; border: 1mm solid #fff; box-shadow: 0 0 0 .4mm #000; display: grid; place-items: center; overflow: hidden; }
        .mark img { width: 100%; height: 100%; object-fit: contain; }
        .mark b { font-size: 14pt; line-height: 1; }
        .table { font-size: 26pt; font-weight: 800; line-height: 1.1; }
        .label { font-size: 9pt; color: #444; letter-spacing: .02em; }
        .hint { font-size: 11pt; font-weight: 700; }
        .hint small { display: block; font-weight: 400; font-size: 9pt; color: #444; margin-top: 1mm; }
        @media print { .bar { display: none; } .grid { padding: 0; } }
    </style>
</head>
<body>
    <div class="bar"><button type="button" onclick="print()">{{ __('طباعة') }}</button></div>
    <div class="grid">
        @foreach ($cards as $c)
            <div class="card">
                <div class="top">
                    <div class="est">{{ $est->brand_name ?: $est->name }}</div>
                    @if ($c['area'])<div class="area">{{ $c['area'] }}</div>@endif
                </div>
                <div class="qrbox">
                    <img class="qr" src="{{ $c['qr'] }}" alt="QR">
                    <span class="mark">@if ($logo)<img src="{{ $logo }}" alt="">@else<b>{{ mb_substr($est->brand_name ?: $est->name, 0, 1) }}</b>@endif</span>
                </div>
                <div>
                    @if (! empty($c['table']) && is_numeric($c['name']))<div class="label">{{ __('طاولة') }}</div>@endif
                    <div class="table">{{ $c['name'] }}</div>
                </div>
                <div class="hint">{{ $c['hint'] }}@if ($c['small'])<small>{{ $c['small'] }}</small>@endif</div>
            </div>
        @endforeach
    </div>
</body>
</html>
