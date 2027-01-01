@php $w = ['thermal58' => '58mm', 'thermal80' => '80mm', 'a4' => '210mm', 'label' => '50mm'][$printer->paper] ?? '80mm'; @endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <meta charset="utf-8">
    @include('partials.print-fonts')
    <title>{{ __('اختبار الطابعة') }} — {{ $printer->name }}</title>
    <style>
        @page { size: {{ $w }} auto; margin: 3mm; }
        body { font-family: 'Cairo', system-ui, sans-serif; width: calc({{ $w }} - 6mm); margin: 0 auto; font-size: 12px; color: #000; background: #fff; }
        h1 { font-size: 16px; text-align: center; margin: 0 0 4px; }
        .c { text-align: center; } hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; } td { padding: 2px 0; vertical-align: top; } .n { text-align: end; font-variant-numeric: tabular-nums; }
        .bar { display: flex; height: 10px; margin: 6px 0; } .bar span { flex: 1; background: #000; } .bar span:nth-child(even) { background: #fff; }
        .big { font-size: 20px; font-weight: 700; text-align: center; margin: 6px 0; }
    </style>
</head>
<body>
    <h1>{{ __('اختبار الطابعة') }}</h1>
    <div class="c">{{ $est->name }}</div>
    <div class="c" dir="ltr">{{ now(config('app.display_timezone'))->format('Y-m-d H:i:s') }}</div>
    <hr>
    <table>
        <tr><td>{{ __('الطابعة') }}</td><td class="n">{{ $printer->name }}</td></tr>
        <tr><td>{{ __('الاتصال') }}</td><td class="n">{{ __(\App\Models\Printer::CONNECTIONS[$printer->connection] ?? $printer->connection) }}</td></tr>
        @if ($printer->connection === 'network')<tr><td>{{ __('العنوان') }}</td><td class="n" dir="ltr">{{ $printer->host }}:{{ $printer->port ?: 9100 }}</td></tr>@endif
        @if ($printer->connection === 'local')<tr><td>{{ __('اسمها في الجهاز') }}</td><td class="n" dir="ltr">{{ $printer->device_name }}</td></tr>@endif
        <tr><td>{{ __('الورق') }}</td><td class="n">{{ __(\App\Models\Printer::PAPERS[$printer->paper] ?? $printer->paper) }}</td></tr>
        @if ($printer->branch)<tr><td>{{ __('الفرع') }}</td><td class="n">{{ $printer->branch->name }}</td></tr>@endif
    </table>
    <hr>
    <div class="big">{{ __('مرحبًا') }} · Hello · 123</div>
    <div class="c">ABCDEFGHIJKLMNOPQRSTUVWXYZ 0123456789</div>
    <div class="c">أبجد هوز حطي كلمن سعفص قرشت ثخذ ضظغ ١٢٣٤٥٦٧٨٩٠</div>
    <div class="bar">@for ($i = 0; $i < 16; $i++)<span></span>@endfor</div>
    <hr>
    <div class="c">{{ __('إذا ظهرت هذه الورقة كاملة وواضحة فالطابعة جاهزة.') }}</div>
    @if (request()->boolean('autoprint'))<script>addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()));</script>@endif
</body>
</html>
