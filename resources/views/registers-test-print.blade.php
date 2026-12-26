@php $w = request()->boolean('device') ? (request()->integer('width') === 80 ? '80mm' : '58mm') : (['thermal58' => '58mm', 'thermal80' => '80mm', 'a4' => '210mm'][$register->printer_type] ?? '80mm'); // طابعة الجهاز (TAS-3284) 58، وطابعة الشبكة من التطبيق 80 (TAS-3385) @endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <meta charset="utf-8">
    @include('partials.print-fonts')
    <title>{{ __('اختبار الطباعة') }} — {{ $register->name }}</title>
    <style>
        @page { size: {{ $w }} auto; margin: 3mm; }
        body { font-family: 'Cairo', system-ui, sans-serif; width: calc({{ $w }} - 6mm); margin: 0 auto; font-size: 12px; color: #000; }
        h1 { font-size: 16px; text-align: center; margin: 0 0 4px; }
        .c { text-align: center; } hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; } td { padding: 2px 0; } .n { text-align: end; font-variant-numeric: tabular-nums; }
    </style>
</head>
<body>
    <h1>{{ __('اختبار الطباعة') }}</h1>
    <div class="c">{{ $register->branch->name }} · {{ $register->name }}</div>
    <div class="c" dir="ltr">{{ now(config('app.display_timezone'))->format('Y-m-d H:i:s') }}</div>
    <hr>
    <table>
        <tr><td>{{ __('الطابعة') }}</td><td class="n">{{ $w }}</td></tr>
        @if (request()->boolean('device'))<tr><td>{{ __('الطباعة') }}</td><td class="n">{{ __('مباشرة من طابعة الجهاز') }}</td></tr>@else<tr><td>{{ __('الطباعة') }}</td><td class="n">{{ $register->auto_print ? __('فورية بعد الإصدار') : __('معاينة قبل الطباعة') }}</td></tr>@endif
        <tr><td>ABCDEFGHIJ 0123456789</td><td class="n">١٢٣٤٥٦٧٨٩٠</td></tr>
    </table>
    <hr>
    <div class="c">{{ __('إذا ظهرت هذه الورقة كاملة وواضحة فالطابعة جاهزة.') }}</div>
    <script>addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()));</script>
</body>
</html>
