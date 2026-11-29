<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('رموز الطاولات') }} — {{ $branch->name }}</title>
    <style>
        @page { size: A4; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "IBM Plex Sans Arabic", Tahoma, Arial, sans-serif; color: #000; background: #fff; }
        .bar { display: flex; gap: 8px; justify-content: center; padding: 12px; border-bottom: 1px solid #ddd; }
        .bar button { font: inherit; padding: 8px 18px; border-radius: 10px; border: 1px solid #000; background: #000; color: #fff; cursor: pointer; }
        .grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8mm; padding: 8mm; }
        .card { border: 1.5px solid #000; border-radius: 6mm; padding: 7mm 6mm; text-align: center; break-inside: avoid; page-break-inside: avoid; height: 128mm; display: flex; flex-direction: column; align-items: center; justify-content: space-between; }
        .logo { height: 16mm; max-width: 50mm; object-fit: contain; }
        .est { font-size: 15pt; font-weight: 700; margin-top: 2mm; }
        .qr { width: 58mm; height: 58mm; }
        .table { font-size: 24pt; font-weight: 800; line-height: 1.1; }
        .area { font-size: 10pt; color: #444; }
        .hint { font-size: 11pt; font-weight: 600; }
        .hint small { display: block; font-weight: 400; font-size: 9pt; color: #444; margin-top: 1mm; }
        @media print { .bar { display: none; } .grid { padding: 0; } }
    </style>
</head>
<body>
    <div class="bar"><button type="button" onclick="print()">{{ __('طباعة') }}</button></div>
    <div class="grid">
        @foreach ($cards as $c)
            <div class="card">
                <div>
                    @if ($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
                    <div class="est">{{ $est->name }}</div>
                </div>
                <img class="qr" src="{{ $c['qr'] }}" alt="QR">
                <div>
                    <div class="table">{{ $c['name'] }}</div>
                    @if ($c['area'])<div class="area">{{ $c['area'] }}</div>@endif
                </div>
                <div class="hint">{{ $ordering ? __('امسح الرمز لتطلب من القائمة') : __('امسح الرمز لعرض القائمة') }}<small>{{ __('وتستدعي النادل أو تطلب الحساب من جوالك') }}</small></div>
            </div>
        @endforeach
    </div>
</body>
</html>
