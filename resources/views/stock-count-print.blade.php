@php
    $sheet = $type === 'sheet';
    $tz = config('app.display_timezone');
    $title = $sheet ? 'ورقة جرد مخزون' : 'تقرير فروقات الجرد';
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $f = fn ($v) => number_format((float) $v, 2);
    $groups = $c->items->sortBy(fn ($i) => ($i->product->category?->name ?? 'ي').' '.$i->product->name)->groupBy(fn ($i) => $i->product->category?->name ?? 'بدون تصنيف');
    $rows = $sheet ? null : $c->items->filter(fn ($i) => $i->counted_quantity !== null);
    $cols = $sheet ? ($showSystem ? 6 : 5) : 7;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} {{ $c->number }}</title>
<style>
    @page { size: A4; margin: 12mm; }
    * { box-sizing: border-box; }
    body { font-family: 'IBM Plex Sans Arabic', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #18181b; font-size: 12px; margin: 0; background: #f4f4f5; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto; padding: 14mm; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: top; }
    .brand { font-size: 18px; font-weight: bold; }
    .muted { color: #71717a; }
    .title { font-size: 20px; font-weight: bold; border: 2px solid #09090b; display: inline-block; padding: 4px 18px; border-radius: 6px; white-space: nowrap; }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin: 14px 0; }
    .box { border: 1px solid #e4e4e7; border-radius: 6px; padding: 8px 10px; }
    .box b { display: block; margin-top: 2px; font-size: 13px; }
    .items th { background: #f4f4f5; color: #52525b; padding: 7px 6px; border-bottom: 1px solid #d4d4d8; text-align: right; }
    .items td { padding: 7px 6px; border-bottom: 1px solid #e4e4e7; }
    .num { text-align: left; direction: ltr; white-space: nowrap; }
    .items th.num { text-align: left; }
    .short { color: #be123c; font-weight: bold; }
    .totals td { padding: 6px 6px; font-weight: bold; border-top: 2px solid #09090b; }
    .notes { margin-top: 10px; }
    .blank { border-bottom: 1px dotted #a1a1aa; min-width: 70px; height: 18px; }
    .plus { color: #047857; font-weight: bold; }
    .cat td { background: #fafafa; font-weight: bold; color: #3f3f46; }
    .sign { margin-top: 36px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; text-align: center; }
    .sign div { border-top: 1px solid #a1a1aa; padding-top: 6px; }
    .sign small { display: block; color: #71717a; margin-top: 2px; }
    .foot { margin-top: 18px; font-size: 10px; color: #a1a1aa; text-align: center; }
    .toolbar { max-width: 210mm; margin: 12px auto; text-align: left; }
    .toolbar a, .toolbar button { display: inline-block; margin-inline-start: 6px; padding: 8px 14px; border-radius: 10px; border: 1px solid #d4d4d8; background: #fff; color: #18181b; text-decoration: none; font: inherit; cursor: pointer; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; } }
    @media screen and (max-width: 640px) {
        .page { padding: 16px; }
        .toolbar { padding: 0 12px; }
        .head td { display: block; width: 100% !important; text-align: right !important; margin-bottom: 10px; }
        .grid { grid-template-columns: 1fr; }
        .items { display: block; overflow-x: auto; }
        .amount { flex-direction: column; align-items: flex-start; }
        .sign { grid-template-columns: 1fr 1fr; }
    }
</style>
</head>
<body>
<div class="toolbar">
    <button class="primary" onclick="print()">طباعة</button>
    <a href="{{ route('stock-counts.show', $c) }}">رجوع للجرد</a>
</div>
<div class="page">
    <table class="head">
        <tr>
            <td style="width:38%">
                <div class="brand">{{ $est->name }}</div>
                <div class="muted">{{ $c->location->branch->name }}@if ($est->vat_number) · الرقم الضريبي {{ $est->vat_number }}@endif</div>
            </td>
            <td style="text-align:center;width:28%"><div class="title">{{ $title }}</div></td>
            <td style="text-align:left">
                <img src="{{ \App\Support\Barcode::code128DataUri($c->number, 40) }}" alt="{{ $c->number }}" style="height:40px">
                <div class="num" style="font-weight:bold">{{ $c->number }}</div>
                <div class="muted">{{ $c->created_at->timezone($tz)->format('Y-m-d H:i') }}</div>
            </td>
        </tr>
    </table>

    <div class="grid">
        <div class="box"><span class="muted">الموقع</span><b>{{ $c->location->branch->name }} — {{ $c->location->name }}</b></div>
        <div class="box"><span class="muted">النطاق</span><b>{{ $c->scope === 'category' ? 'تصنيف: '.$c->category?->name : 'جرد كامل للموقع' }}{{ $c->blind ? ' · جرد أعمى' : '' }}</b></div>
        <div class="box"><span class="muted">الحالة</span><b>{{ \App\Models\StockCount::STATUSES[$c->status] }}@if ($c->approved_at) — {{ $c->approved_at->timezone($tz)->format('Y-m-d H:i') }} · {{ $c->approver?->name }}@endif</b></div>
        <div class="box"><span class="muted">{{ $sheet ? 'عدد الأصناف' : 'المعدود / الأصناف' }}</span><b>{{ $sheet ? $summary['lines'] : $summary['counted'].' / '.$summary['lines'] }}</b></div>
    </div>

    <table class="items">
        <thead>
        @if ($sheet)
            <tr><th style="width:28px">#</th><th>الصنف</th><th>الرمز</th><th>الوحدة</th>@if ($showSystem)<th class="num">الدفتري</th>@endif<th style="width:110px">الكمية المعدودة</th></tr>
        @else
            <tr><th style="width:28px">#</th><th>الصنف</th><th class="num">الدفتري</th><th class="num">المعدود</th><th class="num">الفرق</th><th class="num">تكلفة الوحدة</th><th class="num">قيمة الفرق</th></tr>
        @endif
        </thead>
        <tbody>
        @php $n = 0; @endphp
        @foreach ($groups as $cat => $items)
            @php $list = $sheet ? $items : $items->filter(fn ($i) => $i->counted_quantity !== null && abs($i->diff()) >= 0.0005); @endphp
            @continue($list->isEmpty())
            <tr class="cat"><td colspan="{{ $cols }}">{{ $cat }}</td></tr>
            @foreach ($list as $i)
                @php $n++; $d = $i->diff(); @endphp
                <tr>
                    <td class="muted">{{ $n }}</td>
                    <td>{{ $i->product->name }}@if ($i->note)<div class="muted" style="font-size:10px">{{ $i->note }}</div>@endif</td>
                    @if ($sheet)
                        <td class="num" style="text-align:right">{{ $i->product->sku }}</td>
                        <td>{{ \App\Models\Product::unitLabel($i->product->unit) }}</td>
                        @if ($showSystem)<td class="num">{{ $q($i->system_quantity) }}</td>@endif
                        <td><div class="blank">{{ $c->isOpen() || $i->counted_quantity === null ? '' : $q($i->counted_quantity) }}</div></td>
                    @else
                        <td class="num">{{ $q($i->system_quantity) }}</td>
                        <td class="num">{{ $q($i->counted_quantity) }}</td>
                        <td class="num {{ $d < 0 ? 'short' : 'plus' }}">{{ ($d > 0 ? '+' : '').$q($d) }}</td>
                        <td class="num">{{ $f($i->unit_cost) }}</td>
                        <td class="num {{ $d < 0 ? 'short' : 'plus' }}">{{ $f($d * $i->unit_cost) }}</td>
                    @endif
                </tr>
            @endforeach
        @endforeach
        @if (! $sheet && $n === 0)
            <tr><td colspan="7" style="text-align:center;padding:16px" class="muted">كل الأصناف المعدودة مطابقة للدفتري.</td></tr>
        @endif
        </tbody>
        @unless ($sheet)
            <tfoot class="totals">
                <tr><td colspan="6">إجمالي العجز ({{ $summary['short_lines'] }} صنف)</td><td class="num short">{{ $f(-$summary['short_value']) }}</td></tr>
                <tr><td colspan="6" style="border-top:0">إجمالي الزيادة ({{ $summary['plus_lines'] }} صنف)</td><td class="num plus" style="border-top:0">{{ $f($summary['plus_value']) }}</td></tr>
                <tr><td colspan="6" style="border-top:0">صافي الفرق بالتكلفة · مطابق {{ $summary['matched'] }} صنف</td><td class="num" style="border-top:0">{{ $f($summary['plus_value'] - $summary['short_value']) }}</td></tr>
            </tfoot>
        @endunless
    </table>
    @if ($c->notes)<div class="notes"><span class="muted">ملاحظات:</span> {{ $c->notes }}</div>@endif

    <div class="sign">
        <div>{{ $sheet ? 'القائم بالعد' : 'أمين المستودع' }}<small>الاسم والتوقيع</small></div>
        <div>{{ $sheet ? 'المراجع' : 'المحاسب' }}<small>الاسم والتوقيع</small></div>
        <div>المدير المعتمد<small>{{ $c->approver?->name ?? 'الاسم والتوقيع' }}</small></div>
    </div>
    <div class="foot">طُبع {{ now($tz)->format('Y-m-d H:i') }} · {{ $c->number }}</div>
</div>
</body>
</html>
