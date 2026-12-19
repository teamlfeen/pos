@php
    use App\Models\FinancialAccount;
    $tz = config('app.display_timezone');
    $acc = fn ($a) => $a->name.' ('.__(FinancialAccount::LABELS[$a->type] ?? $a->type).($a->branch ? ' · '.$a->branch->name : '').')';
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('سند تحويل :n', ['n' => $t->number]) }}</title>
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
    <a href="{{ route('account-transfers.index') }}">{{ __('العودة إلى التحويلات') }}</a>
</div>
<div class="page">
    @include('partials.print-brand', ['doc' => 'account_transfer', 'part' => 'top'])
    <table class="head">
        <tr>
            <td style="width:38%">
                <div class="brand">{{ $est->name }}</div>
                <div class="muted">@if ($est->vat_number){{ __('الرقم الضريبي') }} {{ $est->vat_number }}@endif @if ($est->cr_number) · {{ __('السجل التجاري') }} {{ $est->cr_number }}@endif</div>
            </td>
            <td style="text-align:center;width:28%"><div class="title">{{ __('سند تحويل بين الحسابات') }}</div>@if ($t->isCancelled())<div style="margin-top:8px"><span class="stamp">{{ __('ملغي') }}</span></div>@endif</td>
            <td style="text-align:left">
                <img src="{{ \App\Support\Barcode::code128DataUri($t->number, 40) }}" alt="{{ $t->number }}" style="height:40px">
                <div class="num" style="font-weight:bold">{{ $t->number }}</div>
                <div class="muted">{{ $t->transfer_date->format('Y-m-d') }}</div>
            </td>
        </tr>
    </table>

    <div class="amount">
        <div><span class="muted">{{ __('المبلغ') }}</span><div>{{ \App\Support\Tafqeet::sar((float) $t->amount) }}</div></div>
        <div class="big">{{ number_format((float) $t->amount, 2) }} SAR</div>
    </div>

    <div class="grid">
        <div class="box"><span class="muted">{{ __('من حساب (المصدر)') }}</span><b>{{ $acc($t->from) }}</b>@if ($t->from->iban)<div class="muted num" style="text-align:right">{{ $t->from->iban }}</div>@endif</div>
        <div class="box"><span class="muted">{{ __('إلى حساب (المستلم)') }}</span><b>{{ $acc($t->to) }}</b>@if ($t->to->iban)<div class="muted num" style="text-align:right">{{ $t->to->iban }}</div>@endif</div>
        <div class="box"><span class="muted">{{ __('رقم العملية / المرجع') }}</span><b>{{ $t->reference ?: '—' }}</b></div>
        <div class="box"><span class="muted">{{ __('رسوم التحويل') }}</span><b>{{ (float) $t->fee ? number_format((float) $t->fee, 2).' ('.__('مصروف على المصدر').')' : __('بدون') }}</b></div>
    </div>

    @if ($t->notes)<div class="notes"><span class="muted">{{ __('البيان:') }}</span> {{ $t->notes }}</div>@endif
    @if ($t->isCancelled())<div class="notes short">{{ __('أُلغي') }} {{ $t->cancelled_at->timezone($tz)->format('Y-m-d H:i') }} {{ __('بواسطة') }} {{ $t->canceller?->name }} — {{ __('السبب:') }} {{ $t->cancel_reason }}</div>@endif

    <div class="sign">
        <div>{{ __('المُحوِّل') }}<small>{{ $t->user->name }}</small></div>
        <div>{{ __('المستلم') }}<small>&nbsp;</small></div>
        <div>{{ __('المعتمد') }}<small>&nbsp;</small></div>
    </div>
    <div class="foot">{{ __('أُنشئ') }} {{ $t->created_at->timezone($tz)->format('Y-m-d H:i') }} · {{ __('طُبع') }} {{ now()->timezone($tz)->format('Y-m-d H:i') }} {{ __('بواسطة') }} {{ auth()->user()->name }}</div>
    @include('partials.print-brand', ['doc' => 'account_transfer', 'part' => 'bottom'])
</div>
</body>
</html>
