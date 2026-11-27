@php
    $w = $width ?? 80;
    $f = fn ($v) => number_format((float) $v, 2);
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $tz = config('app.display_timezone');
    $m = App\Models\CashMovement::METHODS;
    $closed = ! $session->isOpen();
    $diff = $summary['difference'] ?? null;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $closed ? 'تقرير Z' : 'تقرير X' }} — وردية {{ $session->id }}</title>
<style>
    @unless ($forPdf) @page { size: {{ $w }}mm auto; margin: 0; } @endunless
    * { box-sizing: border-box; }
    body { margin: 0; background: {{ $forPdf ? '#fff' : '#e4e4e7' }}; font-family: {!! $forPdf ? 'xbriyaz, dejavusans' : "'IBM Plex Sans Arabic', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #000; }
    .r { width: {{ $forPdf ? 'auto' : $w.'mm' }}; margin: 0 auto; background: #fff; padding: {{ $forPdf ? '0' : '3mm '.($w == 58 ? 2 : 4).'mm' }}; font-size: {{ $w == 58 ? 10 : 11.5 }}px; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    .lg { font-size: 1.35em; }
    .sm { font-size: .88em; }
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1px 0; vertical-align: top; }
    .n { text-align: left; direction: ltr; white-space: nowrap; }
    .box { border: 1.5px solid #000; padding: 3px 5px; margin: 4px 0; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    @media print { body { background: #fff; } .toolbar { display: none; } }
</style>
</head>
<body>
@unless ($forPdf)
    <div class="toolbar">
        <button type="button" onclick="window.print()">طباعة</button>
        <a href="?width=58">58 ملم</a><a href="?width=80">80 ملم</a>
        <a href="{{ $pdfUrl }}?width={{ $w }}">PDF</a>
        <a href="{{ $backUrl }}">رجوع</a>
    </div>
@endunless
<div class="r">
    <div class="c b lg">{{ $est->name }}</div>
    <div class="c">{{ $session->cashRegister->branch->name }} · {{ $session->cashRegister->name }}</div>
    <hr>
    <div class="c b lg">{{ $closed ? 'تقرير إغلاق وردية (Z)' : 'تقرير وردية مفتوحة (X)' }}</div>
    <div class="c sm">رقم الوردية <span dir="ltr">#{{ $session->id }}</span></div>
    <table class="sm" style="margin-top:4px">
        <tr><td>الفتح</td><td class="n">{{ $session->opened_at->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
        <tr><td colspan="2">{{ $session->opener->name }}</td></tr>
        @if ($closed)
            <tr><td>الإغلاق</td><td class="n">{{ $session->closed_at->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
            <tr><td colspan="2">{{ $session->closer?->name }}</td></tr>
        @else
            <tr><td>وقت الطباعة</td><td class="n">{{ now()->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
        @endif
    </table>
    <hr>
    <div class="b">المبيعات</div>
    <table>
        <tr><td>فواتير البيع ({{ $summary['sales']['count'] }})</td><td class="n">{{ $f($summary['sales']['total']) }}</td></tr>
        <tr><td class="sm">منها ضريبة</td><td class="n sm">{{ $f($summary['sales']['vat']) }}</td></tr>
        <tr><td>المرتجعات ({{ $summary['returns']['count'] }})</td><td class="n">{{ $summary['returns']['total'] > 0 ? '-' : '' }}{{ $f($summary['returns']['total']) }}</td></tr>
        <tr class="b"><td>صافي المبيعات</td><td class="n">{{ $f($summary['sales']['total'] - $summary['returns']['total']) }}</td></tr>
        @isset($summary['voids'])<tr class="sm"><td>إلغاءات قبل الإصدار ({{ $summary['voids']['count'] }}@if ($summary['voids']['cleared']) · {{ $summary['voids']['cleared'] }} مسح@endif)</td><td class="n">{{ $f($summary['voids']['amount']) }}</td></tr>@endisset
    </table>
    <hr>
    <div class="b">حسب طريقة الدفع (الصافي)</div>
    <table>
        @foreach ($summary['methods'] as $k => $row)
            <tr class="b"><td>{{ $m[$k] }}</td><td class="n">{{ $f($row['net']) }}</td></tr>
            <tr class="sm"><td colspan="2">داخل {{ $f($row['in']) }} · طالع {{ $f($row['out']) }}</td></tr>
        @endforeach
    </table>
    <hr>
    <div class="b">أجهزة الشبكة</div>
    @php $checks = $summary['terminal_check'] ?? null; @endphp
    @if ($checks)
        @foreach ($checks as $t)
            <table>
                <tr><td class="b">{{ $t['terminal'] }}</td><td class="n sm">TID {{ $t['tid'] }}</td></tr>
                <tr><td>النظام ({{ $t['count'] }} عملية)</td><td class="n">{{ $f($t['expected']) }}</td></tr>
                <tr><td>تقرير الجهاز</td><td class="n">{{ $t['reported'] === null ? 'لم يُدخل' : $f($t['reported']) }}</td></tr>
                @if ($t['difference'] !== null)<tr class="b"><td>الفرق</td><td class="n">{{ abs($t['difference']) < 0.01 ? 'مطابق' : $f($t['difference']) }}</td></tr>@endif
            </table>
        @endforeach
    @else
        <table>
            @forelse ($summary['terminals'] as $t)
                <tr><td>{{ $t['terminal'] }} <span class="sm" dir="ltr">{{ $t['tid'] }}</span> ({{ $t['count'] }})</td><td class="n">{{ $f($t['in'] - $t['out']) }}</td></tr>
            @empty
                <tr><td colspan="2" class="sm">لا توجد عمليات شبكة.</td></tr>
            @endforelse
        </table>
    @endif
    <hr>
    <div class="b">النقد بالدرج</div>
    <table>
        <tr><td>العهدة الافتتاحية</td><td class="n">{{ $f($summary['opening_cash']) }}</td></tr>
        <tr><td>صافي النقد</td><td class="n">{{ $f($summary['methods']['cash']['net']) }}</td></tr>
        <tr class="b"><td>المتوقع</td><td class="n">{{ $f($summary['expected_cash']) }}</td></tr>
        @if ($closed)
            <tr class="b"><td>المعدود</td><td class="n">{{ $f($session->counted_cash) }}</td></tr>
        @endif
    </table>
    @if ($closed && $diff !== null)
        <div class="box c b">{{ abs($diff) < 0.01 ? 'الصندوق مطابق' : ($diff < 0 ? 'عجز' : 'زيادة').' '.$f(abs($diff)) }}</div>
    @endif
    @if (! empty($summary['denominations']))
        <div class="b" style="margin-top:4px">عدّ الفئات</div>
        <table class="sm">
            @foreach ($summary['denominations'] as $d)
                <tr><td>{{ $q($d['value']) }} × {{ $d['count'] }}</td><td class="n">{{ $f($d['total']) }}</td></tr>
            @endforeach
        </table>
    @endif
    @if ($session->notes)<hr><div class="sm">ملاحظات: {{ $session->notes }}</div>@endif
    <hr>
    <table class="sm" style="margin-top:10px">
        <tr><td>توقيع الكاشير</td><td>توقيع المستلم</td></tr>
        <tr><td style="padding-top:16px">..............</td><td style="padding-top:16px">..............</td></tr>
    </table>
</div>
</body>
</html>
