@php
    use App\Models\Purchase;
    $isReturn = $p->isReturn();
    $tz = config('app.display_timezone');
    $title = $isReturn ? __('إشعار مردود مشتريات') : __('فاتورة مشتريات');
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $f = fn ($v) => number_format((float) $v, 2);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} {{ $p->number }}</title>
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
    .items th { background: #f4f4f5; color: #52525b; padding: 7px 6px; border-bottom: 1px solid #d4d4d8; text-align: start; }
    .items td { padding: 7px 6px; border-bottom: 1px solid #e4e4e7; }
    .num { text-align: end; direction: ltr; white-space: nowrap; }
    .items th.num { text-align: end; }
    .short { color: #be123c; font-weight: bold; }
    .totals td { padding: 6px 6px; font-weight: bold; border-top: 2px solid #09090b; }
    .notes { margin-top: 10px; }
    .sign { margin-top: 36px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; text-align: center; }
    .sign div { border-top: 1px solid #a1a1aa; padding-top: 6px; }
    .sign small { display: block; color: #71717a; margin-top: 2px; }
    .foot { margin-top: 18px; font-size: 10px; color: #a1a1aa; text-align: center; }
    .toolbar { max-width: 210mm; margin: 12px auto; text-align: end; }
    .toolbar a, .toolbar button { display: inline-block; margin-inline-start: 6px; padding: 8px 14px; border-radius: 10px; border: 1px solid #d4d4d8; background: #fff; color: #18181b; text-decoration: none; font: inherit; cursor: pointer; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; } }
    @media screen and (max-width: 640px) {
        .page { padding: 16px; }
        .toolbar { padding: 0 12px; }
        .head td { display: block; width: 100% !important; text-align: start !important; margin-bottom: 10px; }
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
    <a href="{{ route('purchases.show', $p) }}">{{ __('رجوع') }}</a>
</div>
<div class="page">
    @include('partials.print-brand', ['doc' => 'purchase_voucher', 'part' => 'top'])
    <table class="head">
        <tr>
            <td style="width:38%">
                <div class="brand">{{ $est->name }}</div>
                <div class="muted">{{ $p->location->branch->name }}@if ($est->vat_number) · {{ __('الرقم الضريبي') }} {{ $est->vat_number }}@endif</div>
            </td>
            <td style="text-align:center;width:28%"><div class="title">{{ $title }}</div></td>
            <td style="text-align:end">
                <img src="{{ \App\Support\Barcode::code128DataUri($p->number, 40) }}" alt="{{ $p->number }}" style="height:40px">
                <div class="num" style="font-weight:bold">{{ $p->number }}</div>
                <div class="muted">{{ $p->purchase_date->format('Y-m-d') }}</div>
            </td>
        </tr>
    </table>

    <div class="grid">
        <div class="box"><span class="muted">{{ __('المورد') }}</span><b>{{ $p->supplier->name }}</b>@if ($p->supplier->vat_number)<span class="muted">{{ __('الرقم الضريبي') }} {{ $p->supplier->vat_number }}</span>@endif</div>
        <div class="box"><span class="muted">{{ $isReturn ? __('خرج من') : __('استلم في') }}</span><b>{{ $p->location->branch->name }} — {{ $p->location->name }}</b></div>
        @if ($isReturn)
            <div class="box"><span class="muted">{{ __('مرجع فاتورة الشراء') }}</span><b class="num" style="text-align:start">{{ $p->original->number }} — {{ $p->original->purchase_date->format('Y-m-d') }}@if ($p->original->supplier_invoice_number) · {{ $p->original->supplier_invoice_number }}@endif</b></div>
            <div class="box"><span class="muted">{{ __('السبب · التسوية') }}</span><b>{{ __(Purchase::RETURN_REASONS[$p->return_reason] ?? '') }} · {{ __(Purchase::REFUND_METHODS[$p->refund_method] ?? '') }}</b>@if ($p->supplier_invoice_number)<span class="muted">{{ __('إشعار المورد الدائن') }} {{ $p->supplier_invoice_number }}</span>@endif</div>
        @else
            <div class="box"><span class="muted">{{ __('رقم فاتورة المورد') }}</span><b class="num" style="text-align:start">{{ $p->supplier_invoice_number ?? '—' }}</b></div>
            <div class="box"><span class="muted">{{ __('الدفع') }}</span><b>{{ __('مدفوع') }} {{ $f($p->paid) }} · {{ __('متبقي') }} {{ $f($p->total - $p->paid) }}</b></div>
        @endif
    </div>

    <table class="items">
        <thead><tr><th style="width:28px">#</th><th>{{ __('الصنف') }}</th><th>{{ __('الوحدة') }}</th><th class="num">{{ __('الكمية') }}</th><th class="num">{{ __('التكلفة') }}</th><th class="num">{{ __('قبل الضريبة') }}</th><th class="num">{{ __('الضريبة') }}</th><th class="num">{{ __('الإجمالي') }}</th></tr></thead>
        <tbody>
        @foreach ($p->items as $n => $i)
            <tr>
                <td class="muted">{{ $n + 1 }}</td>
                <td>{{ $i->product->name }}<div class="muted" style="font-size:10px">{{ $i->product->sku }}@if ($i->batch_no) · {{ __('دفعة') }} <span dir="ltr">{{ $i->batch_no }}</span> · {{ __('ينتهي') }} <span dir="ltr">{{ $i->expires_on?->format('Y-m-d') }}</span>@endif</div></td>
                <td>{{ $i->unit_name }}</td>
                <td class="num">{{ $q($i->quantity) }}</td>
                <td class="num">{{ number_format((float) $i->unit_cost, 2) }}</td>
                <td class="num">{{ $f($i->line_total - $i->vat) }}</td>
                <td class="num">{{ $f($i->vat) }} <span class="muted">({{ (float) $i->vat_rate }}%)</span></td>
                <td class="num">{{ $f($i->line_total) }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot class="totals">
            <tr><td colspan="7">{{ __('الإجمالي قبل الضريبة') }}</td><td class="num">{{ $f($p->subtotal) }}</td></tr>
            <tr><td colspan="7" style="border-top:0">{{ __('ضريبة القيمة المضافة') }}</td><td class="num" style="border-top:0">{{ $f($p->vat) }}</td></tr>
            <tr><td colspan="7" style="border-top:0">{{ $isReturn ? __('قيمة المردود شامل الضريبة') : __('الإجمالي شامل الضريبة') }}</td><td class="num" style="border-top:0">{{ $f($p->total) }}</td></tr>
        </tfoot>
    </table>
    <div class="notes"><span class="muted">{{ __('المبلغ كتابة:') }}</span> {{ \App\Support\Tafqeet::sar((float) $p->total) }}</div>
    @foreach ($p->movements as $m)
        <div class="notes"><span class="muted">{{ $isReturn ? __('استرداد:') : __('دفعة:') }}</span> {{ __(\App\Models\CashMovement::VOUCHER_METHODS[$m->method]) }} · {{ $m->financialAccount->name }} · {{ $f($m->amount) }}@if ($m->reference) · {{ $m->reference }}@endif</div>
    @endforeach
    @if ($p->notes)<div class="notes"><span class="muted">{{ __('ملاحظات:') }}</span> {{ $p->notes }}</div>@endif

    <div class="sign">
        <div>{{ $isReturn ? __('أمين المستودع (المُسلِّم)') : __('أمين المستودع (المستلم)') }}<small>{{ $p->user->name }}</small></div>
        <div>{{ __('مندوب المورد') }}<small>{{ __('الاسم والتوقيع') }}</small></div>
        <div>{{ __('المحاسب') }}<small>{{ __('الاسم والتوقيع') }}</small></div>
    </div>
    <div class="foot">{{ __('طُبع') }} {{ now($tz)->format('Y-m-d H:i') }} · {{ $p->number }}</div>
    @include('partials.print-brand', ['doc' => 'purchase_voucher', 'part' => 'bottom'])
</div>
</body>
</html>
