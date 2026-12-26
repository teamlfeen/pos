@php
    $tz = config('app.display_timezone');
    $e = $a->employee;
    $statusLabel = \App\Models\EmployeeAdvance::STATUSES[$a->status];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('سند صرف سلفة') }} {{ $a->number }}</title>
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
    <a href="{{ route('hr.advances') }}">{{ __('العودة إلى السلف') }}</a>
</div>
<div class="page">
    @include('partials.print-brand', ['doc' => 'advance', 'part' => 'top'])
    <table class="head">
        <tr>
            <td style="width:38%">
                <div class="brand">{{ $est->name }}</div>
                <div class="muted">@if ($est->vat_number){{ __('الرقم الضريبي') }} {{ $est->vat_number }}@endif @if ($est->cr_number) · {{ __('السجل التجاري') }} {{ $est->cr_number }}@endif</div>
            </td>
            <td style="text-align:center;width:28%"><div class="title">{{ __('سند صرف سلفة موظف') }}</div>@if ($a->status !== 'active')<div style="margin-top:8px"><span class="stamp">{{ __($statusLabel) }}</span></div>@endif</td>
            <td style="text-align:left">
                <img src="{{ \App\Support\Barcode::code128DataUri($a->number, 40) }}" alt="{{ $a->number }}" style="height:40px">
                <div class="num" style="font-weight:bold">{{ $a->number }}</div>
                <div class="muted">{{ $a->issued_on->format('Y-m-d') }}</div>
            </td>
        </tr>
    </table>

    <div class="amount">
        <div><span class="muted">{{ __('المبلغ') }}</span><div>{{ \App\Support\Tafqeet::sar((float) $a->amount) }}</div></div>
        <div class="big">{{ number_format((float) $a->amount, 2) }} SAR</div>
    </div>

    <div class="grid">
        <div class="box"><span class="muted">{{ __('الموظف') }}</span><b>{{ $e->name }} ({{ $e->code }})</b><div class="muted">{{ collect([$e->job_title, $e->branch?->name, $e->department?->name])->filter()->implode(' · ') }}</div></div>
        <div class="box"><span class="muted">{{ __('رقم الهوية / الإقامة') }}</span><b>{{ $e->id_number ?: '—' }}</b></div>
        <div class="box"><span class="muted">{{ __('صُرفت من حساب') }}</span><b>{{ $a->account?->name ?? '—' }}</b></div>
        <div class="box"><span class="muted">{{ __('طريقة الاسترداد') }}</span><b>{{ __(':count قسط شهري × :amount من الراتب، أولها :month', ['count' => $a->installments, 'amount' => number_format((float) $a->installment_amount, 2), 'month' => preg_replace_callback('/^\S+/u', fn ($m) => __($m[0]), $a->startMonthLabel())]) }}</b></div>
    </div>
    @if ($a->reason)<div class="notes"><span class="muted">{{ __('السبب:') }}</span> {{ $a->reason }}</div>@endif

    <table class="items" style="margin-top:12px">
        <thead><tr><th>#</th><th>{{ __('الشهر') }}</th><th class="num">{{ __('القسط') }}</th><th class="num">{{ __('المسترد من الراتب') }}</th></tr></thead>
        <tbody>
        @foreach ($schedule as $r)
            <tr><td>{{ $r['n'] }}</td><td>{{ $r['label'] }}</td><td class="num">{{ number_format($r['amount'], 2) }}</td><td class="num">{{ $r['paid'] > 0 ? number_format($r['paid'], 2) : '—' }}</td></tr>
        @endforeach
        </tbody>
        <tfoot class="totals"><tr><td colspan="2">{{ __('المسترد :amount (يشمل السداد النقدي) — الباقي', ['amount' => number_format($a->recovered(), 2)]) }}</td><td class="num" colspan="2">{{ number_format($a->remaining(), 2) }}</td></tr></tfoot>
    </table>

    <div class="notes">{{ __('أقر أنا الموظف الموضح بياناته أعلاه باستلام مبلغ السلفة، وأوافق على استقطاعه من راتبي حسب الأقساط الموضحة، وفي حال انتهاء خدمتي يُخصم الباقي من مستحقاتي.') }}</div>

    <div class="sign">
        <div>{{ __('المستلم (الموظف)') }}<small>{{ $e->name }}</small></div>
        <div>{{ __('أمين الصندوق / المحاسب') }}<small>{{ $a->user?->name }}</small></div>
        <div>{{ __('المعتمد') }}<small>&nbsp;</small></div>
    </div>
    <div class="foot">{{ __('أُنشئ') }} {{ $a->created_at->timezone($tz)->format('Y-m-d H:i') }} · {{ __('طُبع') }} {{ now()->timezone($tz)->format('Y-m-d H:i') }} {{ __('بواسطة') }} {{ auth()->user()->name }}</div>
    @include('partials.print-brand', ['doc' => 'advance', 'part' => 'bottom'])
</div>
</body>
</html>
