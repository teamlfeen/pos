@php
    $w = $width ?? 80;
    $f = fn ($v) => number_format((float) $v, 2);
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $tz = config('app.display_timezone');
    $m = App\Models\CashMovement::REPORT_METHODS;
    $closed = ! $session->isOpen();
    $diff = $summary['difference'] ?? null;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $closed ? __('تقرير Z') : __('تقرير X') }} — {{ __('وردية :name', ['name' => $number]) }}</title>
<style>
    @unless ($forPdf) @page { size: {{ $w == 58 ? 48 : 72 }}mm 297mm; margin: 0; } @endunless
    * { box-sizing: border-box; }
    body { margin: 0; background: {{ $forPdf ? '#fff' : '#e4e4e7' }}; font-family: {!! $forPdf ? 'cairo, dejavusans' : "'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #000; }
    .r { width: {{ $forPdf ? 'auto' : ($w == 58 ? 48 : 72).'mm' }}; margin: 0 auto; background: #fff; padding: {{ $forPdf ? '0' : '3mm '.($w == 58 ? 2 : 3).'mm' }}; font-size: {{ $w == 58 ? 10 : 11.5 }}px; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    .lg { font-size: 1.35em; }
    .sm { font-size: .88em; }
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1px 0; vertical-align: top; }
    .n { text-align: {{ app()->getLocale() === 'ar' ? 'left' : 'right' }}; direction: ltr; white-space: nowrap; }
    .box { border: 1.5px solid #000; padding: 3px 5px; margin: 4px 0; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { display: inline-block; padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    @media print { body { background: #fff; } .toolbar { display: none; } }
</style>
</head>
<body>
@unless ($forPdf)
    <div class="toolbar">
        <button type="button" onclick="window.print()">{{ __('طباعة') }}</button>
        <a href="?width=58">{{ __('58 ملم') }}</a><a href="?width=80">{{ __('80 ملم') }}</a>
        <a href="{{ $pdfUrl }}?width={{ $w }}">PDF</a>
        <a href="{{ $backUrl }}">{{ __('رجوع') }}</a>
    </div>
@endunless
<div class="r">
    @include('partials.print-brand', ['doc' => 'z_report', 'part' => 'top', 'fmt' => $w])
    <div class="c b lg">{{ $est->name }}</div>
    <div class="c">{{ $session->cashRegister->branch->name }} · {{ $session->cashRegister->name }}</div>
    <hr>
    <div class="c b lg">{{ $closed ? __('تقرير إغلاق وردية (Z)') : __('تقرير وردية مفتوحة (X)') }}</div>
    <div class="c b">{{ __('رقم التقرير') }} <span dir="ltr">{{ $number }}</span></div>
    <div class="c" style="margin-top:3px"><img src="{{ $barcode }}" style="width:{{ $w == 58 ? 40 : 56 }}mm;height:9mm" alt="{{ $number }}"></div>
    <table class="sm" style="margin-top:4px">
        <tr><td>{{ __('الفتح') }}</td><td class="n">{{ $session->opened_at->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
        <tr><td colspan="2">{{ $session->opener->name }}</td></tr>
        @if ($closed)
            <tr><td>{{ __('الإغلاق') }}</td><td class="n">{{ $session->closed_at->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
            <tr><td colspan="2">{{ $session->closer?->name }}</td></tr>
        @else
            <tr><td>{{ __('وقت الطباعة') }}</td><td class="n">{{ now()->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
        @endif
    </table>
    <hr>
    <div class="b">{{ __('المبيعات') }}</div>
    <table>
        <tr><td>{{ __('فواتير البيع') }} ({{ $summary['sales']['count'] }})</td><td class="n">{{ $f($summary['sales']['total']) }}</td></tr>
        <tr><td class="sm">{{ __('منها ضريبة') }}</td><td class="n sm">{{ $f($summary['sales']['vat']) }}</td></tr>
        <tr><td>{{ __('المرتجعات') }} ({{ $summary['returns']['count'] }})</td><td class="n">{{ $summary['returns']['total'] > 0 ? '-' : '' }}{{ $f($summary['returns']['total']) }}</td></tr>
        <tr class="b"><td>{{ __('صافي المبيعات') }}</td><td class="n">{{ $f($summary['sales']['total'] - $summary['returns']['total']) }}</td></tr>
        @isset($summary['voids'])<tr class="sm"><td>{{ __('إلغاءات قبل الإصدار') }} ({{ $summary['voids']['count'] }}@if ($summary['voids']['cleared']) · {{ $summary['voids']['cleared'] }} {{ __('مسح') }}@endif)</td><td class="n">{{ $f($summary['voids']['amount']) }}</td></tr>@endisset
    </table>
    <hr>
    <div class="b">{{ __('حسب طريقة الدفع (الصافي)') }}</div>
    <table>
        {{-- طرق الدفع المستخدمة فعلًا بأسماء حساباتها (TAS-3705)؛ والورديات القديمة بالطرق الثلاث --}}
        @isset($summary['payments'])
            @forelse ($summary['payments'] as $p)
                <tr class="b"><td>{{ $p['label'] }} ({{ $p['count'] }})</td><td class="n">{{ $f($p['net']) }}</td></tr>
                @if ($p['method'] === 'card')@foreach ($summary['card_schemes'] ?? [] as $c)<tr class="sm"><td>· {{ $c['label'] }} ({{ $c['count'] }})</td><td class="n">{{ $f($c['net']) }}</td></tr>@endforeach @endif
                @if (str_starts_with($p['label'], __('دفع إلكتروني')))@foreach ($summary['online_cards'] ?? [] as $c)<tr class="sm"><td>· {{ $c['label'] }} ({{ $c['count'] }})</td><td class="n">{{ $f($c['net']) }}</td></tr>@endforeach @endif
                @if ($p['refunds'] > 0)<tr class="sm"><td colspan="2">{{ __('بيع') }} {{ $f($p['sales']) }} · {{ __('مرتجع') }} {{ $f($p['refunds']) }}</td></tr>@endif
            @empty
                <tr><td colspan="2" class="sm">{{ __('لا مدفوعات في هذه الوردية.') }}</td></tr>
            @endforelse
        @else
            @foreach ($summary['methods'] as $k => $row)
                <tr class="b"><td>{{ __($m[$k]) }}</td><td class="n">{{ $f($row['net']) }}</td></tr>
                <tr class="sm"><td colspan="2">{{ __('داخل') }} {{ $f($row['in']) }} · {{ __('خارج') }} {{ $f($row['out']) }}</td></tr>
            @endforeach
        @endisset
    </table>
    @if (! empty($summary['movements']))
        <hr>
        <div class="b">{{ __('حركات الصندوق الأخرى') }}</div>
        <table>
            @foreach ($summary['movements'] as $mv)
                <tr><td>{{ $mv['label'] }} ({{ $mv['count'] }})</td><td class="n">{{ $mv['in'] - $mv['out'] < 0 ? '-' : '' }}{{ $f(abs($mv['in'] - $mv['out'])) }}</td></tr>
            @endforeach
        </table>
    @endif
    <hr>
    <div class="b">{{ __('أجهزة الشبكة') }}</div>
    @php $checks = $summary['terminal_check'] ?? null; @endphp
    @if ($checks)
        @foreach ($checks as $t)
            <table>
                <tr><td class="b">{{ $t['terminal'] }}</td><td class="n sm">TID {{ $t['tid'] }}</td></tr>
                <tr><td>{{ __('النظام (:count عملية)', ['count' => $t['count']]) }}</td><td class="n">{{ $f($t['expected']) }}</td></tr>
                <tr><td>{{ __('تقرير الجهاز') }}</td><td class="n">{{ $t['reported'] === null ? __('لم يُدخل') : $f($t['reported']) }}</td></tr>
                @if ($t['difference'] !== null)<tr class="b"><td>{{ __('الفرق') }}</td><td class="n">{{ abs($t['difference']) < 0.01 ? __('مطابق') : $f($t['difference']) }}</td></tr>@endif
            </table>
        @endforeach
    @else
        <table>
            @forelse ($summary['terminals'] as $t)
                <tr><td>{{ $t['terminal'] }} <span class="sm" dir="ltr">{{ $t['tid'] }}</span> ({{ $t['count'] }})</td><td class="n">{{ $f($t['in'] - $t['out']) }}</td></tr>
            @empty
                <tr><td colspan="2" class="sm">{{ __('لا توجد عمليات شبكة.') }}</td></tr>
            @endforelse
        </table>
    @endif
    <hr>
    <div class="b">{{ __('النقد بالدرج') }}</div>
    <table>
        <tr><td>{{ __('العهدة الافتتاحية') }}</td><td class="n">{{ $f($summary['opening_cash']) }}</td></tr>
        <tr><td>{{ __('صافي النقد') }}</td><td class="n">{{ $f($summary['methods']['cash']['net']) }}</td></tr>
        <tr class="b"><td>{{ __('المتوقع') }}</td><td class="n">{{ $f($summary['expected_cash']) }}</td></tr>
        @if ($closed)
            <tr class="b"><td>{{ __('المعدود') }}</td><td class="n">{{ $f($session->counted_cash) }}</td></tr>
        @endif
    </table>
    @if ($closed && $diff !== null)
        <div class="box c b">{{ abs($diff) < 0.01 ? __('الصندوق مطابق') : ($diff < 0 ? __('عجز') : __('زيادة')).' '.$f(abs($diff)) }}</div>
    @endif
    @if (! empty($summary['denominations']))
        <div class="b" style="margin-top:4px">{{ __('عدّ الفئات') }}</div>
        <table class="sm">
            @foreach ($summary['denominations'] as $d)
                <tr><td>{{ $q($d['value']) }} × {{ $d['count'] }}</td><td class="n">{{ $f($d['total']) }}</td></tr>
            @endforeach
        </table>
    @endif
    @if ($session->notes)<hr><div class="sm">{{ __('ملاحظات:') }} {{ $session->notes }}</div>@endif
    <hr>
    <table class="sm" style="margin-top:10px">
        <tr><td>{{ __('توقيع الكاشير') }}</td><td>{{ __('توقيع المستلم') }}</td></tr>
        <tr><td style="padding-top:16px">..............</td><td style="padding-top:16px">..............</td></tr>
    </table>
    @include('partials.print-brand', ['doc' => 'z_report', 'part' => 'bottom', 'fmt' => $w])
</div>
@include('partials.thermal-page', ['mm' => $w == 58 ? 48 : 72, 'forPdf' => $forPdf])
</body>
</html>
