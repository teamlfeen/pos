@php
    $issue = $type === 'issue';
    $tz = config('app.display_timezone');
    $title = $issue ? __('سند صرف مخزني') : __('سند استلام مخزني');
    $number = $issue ? $t->number : $t->receipt_number;
    $date = ($issue ? $t->created_at : $t->received_at)->timezone($tz);
    $tot = $t->totals();
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $loc = fn ($l) => $l->branch->name.' — '.$l->name;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} {{ $number }}</title>
<style>
    @page { size: A4; margin: 12mm; }
    * { box-sizing: border-box; }
    body { font-family: 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #18181b; font-size: 12px; margin: 0; background: #f4f4f5; }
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
    <button class="primary" onclick="print()">{{ __('طباعة') }}</button>
    <a href="{{ route('transfers.show', $t) }}">{{ __('رجوع للتحويل') }}</a>
</div>
<div class="page">
    @include('partials.print-brand', ['doc' => 'stock_transfer', 'part' => 'top'])
    <table class="head">
        <tr>
            <td style="width:38%">
                <div class="brand">{{ $est->name }}</div>
                <div class="muted">{{ $issue ? $t->fromLocation->branch->name : $t->toLocation->branch->name }}@if ($est->vat_number) · {{ __('الرقم الضريبي') }} {{ $est->vat_number }}@endif</div>
            </td>
            <td style="text-align:center;width:28%"><div class="title">{{ $title }}</div></td>
            <td style="text-align:left">
                <img src="{{ \App\Support\Barcode::code128DataUri($number, 40) }}" alt="{{ $number }}" style="height:40px">
                <div class="num" style="font-weight:bold">{{ $number }}</div>
                <div class="muted">{{ $date->format('Y-m-d H:i') }}</div>
            </td>
        </tr>
    </table>

    <div class="grid">
        <div class="box"><span class="muted">{{ __('من (الجهة المرسلة)') }}</span><b>{{ $loc($t->fromLocation) }}</b></div>
        <div class="box"><span class="muted">{{ __('إلى (الجهة المستلمة)') }}</span><b>{{ $loc($t->toLocation) }}</b></div>
        <div class="box"><span class="muted">{{ $issue ? __('رقم سند الاستلام') : __('مرجع سند الصرف') }}</span><b class="num" style="text-align:right">{{ $issue ? ($t->receipt_number ?? __('لم يُستلم بعد')) : $t->number.' — '.$t->created_at->timezone($tz)->format('Y-m-d H:i') }}</b></div>
        <div class="box"><span class="muted">{{ __('الحالة') }}</span><b>{{ $t->status === 'sent' ? __('بانتظار الاستلام') : __(\App\Models\StockTransfer::STATUSES[$t->status]) }}</b></div>
    </div>

    <table class="items">
        <thead><tr>
            <th>#</th><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الوحدة') }}</th><th class="num">{{ __('الكمية المرسلة') }}</th>
            @unless ($issue)<th class="num">{{ __('السليمة') }}</th><th class="num">{{ __('المرفوضة') }}</th><th class="num">{{ __('العجز') }}</th>@endunless
            <th class="num">{{ __('التكلفة') }}</th><th class="num">{{ __('القيمة') }}</th>
        </tr></thead>
        <tbody>
        @foreach ($t->items as $n => $i)
            @php $rq = $i['received_quantity'] ?? null; $rej = (float) ($i['rejected_quantity'] ?? 0); $short = \App\Models\StockTransfer::shortage($i); @endphp
            <tr>
                <td>{{ $n + 1 }}</td>
                <td class="num" style="text-align:right">{{ $i['sku'] ?? '' }}</td>
                <td>{{ $i['name'] ?? ('#'.$i['product_id']) }}
                    @if (! empty($i['serials']))<div style="font-size:10px;direction:ltr;text-align:right;font-family:monospace">{{ implode(' · ', $i['serials']) }}</div>@endif
                    @if (! $issue && ($rej > 0 || ! empty($i['note'])))<div class="muted" style="font-size:10px">@if ($rej > 0){{ __(\App\Models\StockTransfer::REJECT_REASONS[$i['reject_reason']] ?? '') }} — {{ __(\App\Models\StockTransfer::REJECT_ACTIONS[$i['reject_action']] ?? '') }}. @endif{{ $i['note'] ?? '' }}</div>@endif
                </td>
                <td>{{ \App\Models\Product::unitLabel($i['unit'] ?? null) }}</td>
                <td class="num">{{ $q($i['quantity']) }}</td>
                @unless ($issue)<td class="num">{{ $q($rq) }}</td><td class="num {{ $rej > 0 ? 'short' : '' }}">{{ $rej > 0 ? $q($rej) : '—' }}</td><td class="num {{ $short > 0 ? 'short' : '' }}">{{ $short > 0 ? $q($short) : '—' }}</td>@endunless
                <td class="num">{{ number_format((float) ($i['cost'] ?? 0), 2) }}</td>
                <td class="num">{{ number_format((float) ($i['cost'] ?? 0) * ($issue ? $i['quantity'] : (float) $rq), 2) }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot class="totals"><tr>
            <td colspan="4">{{ __('الإجمالي') }} — {{ __(':n صنف', ['n' => count($t->items)]) }}</td>
            <td class="num">{{ $q($tot['sent']) }}</td>
            @unless ($issue)<td class="num">{{ $q($tot['received']) }}</td><td class="num {{ $tot['rejected'] > 0 ? 'short' : '' }}">{{ $tot['rejected'] > 0 ? $q($tot['rejected']) : '—' }}</td><td class="num {{ $tot['shortage'] > 0 ? 'short' : '' }}">{{ $tot['shortage'] > 0 ? $q($tot['shortage']) : '—' }}</td>@endunless
            <td></td>
            <td class="num">{{ number_format($issue ? $tot['value'] : collect($t->items)->sum(fn ($i) => ($i['cost'] ?? 0) * ($i['received_quantity'] ?? 0)), 2) }}</td>
        </tr></tfoot>
    </table>

    @if ($t->notes)<div class="notes"><span class="muted">{{ __('ملاحظات الإرسال:') }}</span> {{ $t->notes }}</div>@endif
    @if (! $issue && $t->receive_notes)<div class="notes"><span class="muted">{{ __('ملاحظات الاستلام:') }}</span> {{ $t->receive_notes }}</div>@endif

    <div class="sign">
        @if ($issue)
            <div>{{ __('أمين المستودع المرسل') }}<small>{{ $t->creator?->name }}</small></div>
            <div>{{ __('الناقل / المندوب') }}<small>&nbsp;</small></div>
            <div>{{ __('المعتمد') }}<small>&nbsp;</small></div>
        @else
            <div>{{ __('المسلِّم / الناقل') }}<small>&nbsp;</small></div>
            <div>{{ __('أمين المستودع المستلم') }}<small>{{ $t->receiver?->name }}</small></div>
            <div>{{ __('المعتمد') }}<small>&nbsp;</small></div>
        @endif
    </div>
    <div class="foot">{{ __('طُبع') }} {{ now()->timezone($tz)->format('Y-m-d H:i') }} {{ __('بواسطة') }} {{ auth()->user()->name }}</div>
    @include('partials.print-brand', ['doc' => 'stock_transfer', 'part' => 'bottom'])
</div>
</body>
</html>
