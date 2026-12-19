@php
    $tz = config('app.display_timezone');
    $methods = \App\Models\CashMovement::METHODS;
    $f = fn ($v) => number_format((float) $v, 2);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('سند قبض عربون') }} {{ $d->number }}</title>
<style>
    @page { size: A4; margin: 12mm; }
    .amount { margin: 14px 0; border: 2px solid #09090b; border-radius: 8px; padding: 10px 14px; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
    .amount .big { font-size: 22px; font-weight: bold; direction: ltr; }
    .stamp { color: #be123c; border: 2px solid #be123c; border-radius: 6px; padding: 4px 12px; font-weight: bold; display: inline-block; transform: rotate(-6deg); }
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
    <a href="{{ route('deposits.index') }}">{{ __('رجوع للعربون') }}</a>
</div>
<div class="page">
    @include('partials.print-brand', ['doc' => 'deposit', 'part' => 'top'])
    <table class="head">
        <tr>
            <td style="width:38%">
                <div class="brand">{{ $est->name }}</div>
                <div class="muted">{{ $d->branch->name }}@if ($est->vat_number) · {{ __('الرقم الضريبي') }} {{ $est->vat_number }}@endif @if ($est->cr_number) · {{ __('السجل التجاري') }} {{ $est->cr_number }}@endif</div>
            </td>
            <td style="text-align:center;width:28%"><div class="title">{{ __('سند قبض عربون') }}</div>@if ($d->status !== 'open')<div style="margin-top:8px"><span class="stamp">{{ __(\App\Models\CustomerDeposit::STATUSES[$d->status]) }}</span></div>@endif</td>
            <td style="text-align:left">
                <img src="{{ \App\Support\Barcode::code128DataUri($d->number, 40) }}" alt="{{ $d->number }}" style="height:40px">
                <div class="num" style="font-weight:bold">{{ $d->number }}</div>
                <div class="muted">{{ $d->received_on->format('Y-m-d') }}</div>
            </td>
        </tr>
    </table>

    <div class="amount">
        <div><span class="muted">{{ __('استلمنا من السيد/ة :name مبلغ', ['name' => $d->party->name]) }}</span><div>{{ \App\Support\Tafqeet::sar((float) $d->amount) }}</div></div>
        <div class="big">{{ $f($d->amount) }} SAR</div>
    </div>

    <div class="grid">
        <div class="box"><span class="muted">{{ __('العميل') }}</span><b>{{ $d->party->name }}</b>@if ($d->party->phone)<div class="muted num" style="text-align:right">{{ $d->party->phone }}</div>@endif</div>
        <div class="box"><span class="muted">{{ __('طريقة الدفع') }}</span><b>{{ $receipt ? __($methods[$receipt->method] ?? $receipt->method).($receipt->terminal ? ' — '.$receipt->terminal->name.' (TID '.$receipt->terminal->terminal_id.')' : '').($receipt->method === 'transfer' ? ' — '.$receipt->financialAccount?->name : '') : '—' }}</b>@if ($receipt?->reference)<div class="muted">{{ __('المرجع:') }} <span dir="ltr">{{ $receipt->reference }}</span></div>@endif</div>
        <div class="box"><span class="muted">{{ __('الغرض') }}</span><b>{{ $d->purpose ?: __('دفعة مقدمة على مشتريات قادمة') }}</b></div>
        @if ($d->invoice)<div class="box"><span class="muted">{{ __('فاتورة الدفعة المقدمة') }}</span><b dir="ltr">{{ $d->invoice->number }}</b><div class="muted">{{ __('خاضع') }} {{ $f((float) $d->amount - (float) $d->vat) }} · {{ __('ضريبة') }} {{ $f($d->vat) }} ({{ (float) $d->vat_rate }}%)</div></div>@endif
        <div class="box"><span class="muted">{{ __('الصلاحية') }}</span><b>{{ $d->expires_on ? __('حتى :date', ['date' => $d->expires_on->format('Y-m-d')]) : __('بدون تاريخ انتهاء') }}</b></div>
    </div>

    @if ($d->uses->isNotEmpty())
        <table class="items">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الحركة') }}</th><th>{{ __('البيان') }}</th><th>{{ __('بواسطة') }}</th><th class="num">{{ __('المبلغ') }}</th></tr></thead>
            <tbody>
            @foreach ($d->uses as $u)
                <tr>
                    <td class="num" style="text-align:right">{{ $u->created_at->timezone($tz)->format('Y-m-d H:i') }}</td>
                    <td>{{ $u->kind === 'invoice' ? __('خصم من فاتورة') : __('رد للعميل') }}</td>
                    <td>@if ($u->invoice)<span dir="ltr">{{ $u->invoice->number }}</span>@endif @if ($u->creditNote){{ __('إشعار دائن') }} <span dir="ltr">{{ $u->creditNote->number }}</span>@endif {{ $u->kind === 'refund' ? $u->note : '' }}@if ((float) $u->vat > 0)<div class="muted">{{ __('منها ضريبة :amount', ['amount' => $f($u->vat)]) }}</div>@endif</td>
                    <td>{{ $u->user?->name }}</td>
                    <td class="num">{{ $f($u->amount) }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot class="totals"><tr><td colspan="4">{{ __('المتبقي من العربون') }}</td><td class="num">{{ $f($d->remaining()) }}</td></tr></tfoot>
        </table>
    @endif

    <div class="notes muted">{{ __('هذا السند يثبت استلام مبلغ مقدم يُخصم من قيمة الفاتورة عند الشراء، ويُحتفظ به لحين الاستخدام أو الرد وفق سياسة المتجر.') }}</div>

    <div class="sign">
        <div>{{ __('المستلم (الكاشير)') }}<small>{{ $d->user?->name }}</small></div>
        <div>{{ __('العميل') }}<small>{{ $d->party->name }}</small></div>
        <div>{{ __('الختم') }}<small>&nbsp;</small></div>
    </div>
    <div class="foot">{{ __('أُنشئ :created · طُبع :printed بواسطة :user', ['created' => $d->created_at->timezone($tz)->format('Y-m-d H:i'), 'printed' => now()->timezone($tz)->format('Y-m-d H:i'), 'user' => auth()->user()->name]) }}</div>
    @include('partials.print-brand', ['doc' => 'deposit', 'part' => 'bottom'])
</div>
</body>
</html>
