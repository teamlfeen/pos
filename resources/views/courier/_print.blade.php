{{-- غلاف طباعة A4 لكشوف الشحن (TAS-3370): $title و$slot، وشريط «طباعة» يختفي عند الطباعة --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.print-fonts')
    <title>{{ $title }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f4f4f5; color: #000; font-family: "Cairo", system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif; font-size: 11px; }
        .page { background: #fff; max-width: 210mm; margin: 0 auto; padding: 12mm; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; border-bottom: 2px solid #000; padding-bottom: 8px; margin-bottom: 10px; }
        .brand { font-size: 18px; font-weight: 800; }
        .title { font-size: 15px; font-weight: 700; }
        .muted { color: #555; }
        .num { direction: ltr; unicode-bidi: embed; font-variant-numeric: tabular-nums; white-space: nowrap; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: start; border-bottom: 1px solid #000; padding: 5px 4px; font-size: 10px; }
        td { border-bottom: 1px solid #d4d4d8; padding: 6px 4px; vertical-align: top; }
        tr { page-break-inside: avoid; }
        .meta { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px 12px; margin-bottom: 10px; }
        .sign { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-top: 28px; }
        .sign div { border-top: 1px solid #000; padding-top: 4px; }
        .box { display: inline-block; width: 12px; height: 12px; border: 1px solid #000; }
        .toolbar { max-width: 210mm; margin: 12px auto; text-align: end; }
        .toolbar button { padding: 8px 14px; border-radius: 10px; border: 1px solid #000; background: #000; color: #fff; font: inherit; cursor: pointer; }
        @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; } }
        @media screen and (max-width: 640px) { .page { padding: 16px; } .meta { grid-template-columns: 1fr 1fr; } table { font-size: 10px; } }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="print()">{{ __('طباعة') }}</button></div>
    <div class="page">{{ $slot }}</div>
</body>
</html>
