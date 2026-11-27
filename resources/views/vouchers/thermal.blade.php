@php
    use App\Models\CashMovement;
    $tz = config('app.display_timezone');
    $f = fn ($x) => number_format((float) $x, 2);
    $w = $width;
    $in = $v->direction === 'in';
    $allocs = collect($v->allocations ?? []);
    $onAccount = round((float) $v->amount - $allocs->sum('applied'), 2);
    $publicUrl = $v->voucherPublicUrl();
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $v->voucher_number }}</title>
<style>
    @page { size: {{ $w }}mm auto; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #e4e4e7; font-family: 'IBM Plex Sans Arabic', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #000; }
    .r { width: {{ $w }}mm; margin: 0 auto; background: #fff; padding: 3mm {{ $w == 58 ? 2 : 4 }}mm; font-size: {{ $w == 58 ? 10 : 11.5 }}px; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    .lg { font-size: 1.35em; }
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1px 0; vertical-align: top; }
    .n { text-align: left; direction: ltr; white-space: nowrap; }
    .box { border: 2px solid #000; padding: 4px; margin: 5px 0; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    @media print { body { background: #fff; } .toolbar { display: none; } }
</style>
</head>
<body>
<div class="toolbar">
    <button type="button" onclick="window.print()">طباعة</button>
    <a href="?format=thermal&width=58">58 ملم</a><a href="?format=thermal&width=80">80 ملم</a>
    <a href="{{ $links['a4'] }}">A4</a>
</div>
<div class="r">
    <div class="c b lg">{{ $est->name }}</div>
    <div class="c">{{ $v->cashRegister?->branch?->name }}</div>
    @if ($est->vat_number)<div class="c">الرقم الضريبي: {{ $est->vat_number }}</div>@endif
    <hr>
    <div class="c b lg">{{ $v->voucherTitle() }}@if ($v->isCancelled()) — ملغي@endif</div>
    <table>
        <tr><td>الرقم</td><td class="n b">{{ $v->voucher_number }}</td></tr>
        <tr><td>التاريخ</td><td class="n">{{ $v->created_at->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
        <tr><td>{{ $in ? 'العميل' : 'المورد' }}</td><td style="text-align:left">{{ $party->name }}</td></tr>
        @if ($party->phone)<tr><td>الجوال</td><td class="n">{{ $party->phone }}</td></tr>@endif
        <tr><td>الطريقة</td><td style="text-align:left">{{ $v->methodLabel() }}{{ $v->terminal ? ' · TID '.$v->terminal->terminal_id : '' }}{{ $v->method === 'transfer' ? ' · '.$v->financialAccount?->name : '' }}</td></tr>
        @if ($v->cheque)
            <tr><td>رقم الشيك</td><td class="n">{{ $v->cheque->number }}</td></tr>
            <tr><td>البنك</td><td style="text-align:left">{{ $v->cheque->bank_name }}</td></tr>
            <tr><td>الاستحقاق</td><td class="n">{{ $v->cheque->due_date->format('Y-m-d') }}</td></tr>
        @elseif ($v->reference)<tr><td>المرجع</td><td class="n">{{ $v->reference }}</td></tr>@endif
    </table>
    <div class="box c"><div>{{ $in ? 'المبلغ المستلم' : 'المبلغ المصروف' }}</div><div class="b lg n" style="text-align:center">{{ $f($v->amount) }} SAR</div><div style="font-size:.9em">{{ \App\Support\Tafqeet::sar((float) $v->amount) }}</div></div>
    @if ($allocs->isNotEmpty())
        <div class="b">سداد الفواتير:</div>
        <table>
            @foreach ($allocs as $a)
                <tr><td class="n" style="text-align:right">{{ $a['number'] }}</td><td class="n">{{ $f($a['applied']) }}</td></tr>
            @endforeach
            @if ($onAccount > 0.004)<tr><td>على الحساب</td><td class="n">{{ $f($onAccount) }}</td></tr>@endif
        </table>
        <hr>
    @endif
    @if ($v->isCancelled())<div class="c b">أُلغي: {{ $v->cancel_reason }}</div><hr>@endif
    <table><tr><td>{{ $in ? 'المستلم' : 'أمين الصندوق' }}</td><td style="text-align:left">{{ $v->user?->name }}</td></tr></table>
    <div style="margin-top:14px">التوقيع: ....................</div>
    @if ($publicUrl)
        <div class="c" style="margin-top:6px"><img src="{{ \App\Support\Barcode::qrDataUri($publicUrl, 140) }}" style="width:28mm;height:28mm" alt="QR"><div style="font-size:.85em">امسح لعرض السند</div></div>
    @endif
    <div class="c" style="margin-top:4px"><img src="{{ \App\Support\Barcode::code128DataUri($v->voucher_number, 34) }}" style="max-width:100%;height:34px" alt="{{ $v->voucher_number }}"></div>
</div>
</body>
</html>
