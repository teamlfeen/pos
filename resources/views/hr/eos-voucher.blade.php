@php
    $tz = config('app.display_timezone');
    $n = fn ($v) => number_format((float) $v, 2);
    $years = intdiv($s->service_days, 365); $months = intdiv($s->service_days % 365, 30); $days = $s->service_days - $years * 365 - $months * 30;
    $ratio = __((float) $s->ratio >= 0.999 ? 'كاملة' : ((float) $s->ratio <= 0 ? 'لا شيء' : ((float) $s->ratio < 0.5 ? 'الثلث' : 'الثلثان')));
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('مخالصة نهائية') }} {{ $s->number }}</title>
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
    <a href="{{ route('hr.eos') }}">{{ __('العودة إلى نهاية الخدمة') }}</a>
    @if ($s->status === 'paid')
        <form method="POST" action="{{ route('hr.eos.cancel', $s) }}" style="display:inline" onsubmit="return confirm(@js(__('إلغاء المخالصة :number؟ سيعود المبلغ إلى الحساب نفسه ويعود الموظف إلى رأس العمل.', ['number' => $s->number])))">@csrf<button style="color:#be123c">{{ __('إلغاء المخالصة') }}</button></form>
    @endif
</div>
@if (session('status'))<div class="toolbar" style="color:#047857">{{ session('status') }}</div>@endif
<div class="page">
    @include('partials.print-brand', ['doc' => 'eos', 'part' => 'top'])
    <table class="head">
        <tr>
            <td style="width:38%">
                <div class="brand">{{ $est->name }}</div>
                <div class="muted">@if ($est->vat_number){{ __('الرقم الضريبي') }} {{ $est->vat_number }}@endif @if ($est->cr_number) · {{ __('السجل التجاري') }} {{ $est->cr_number }}@endif</div>
            </td>
            <td style="text-align:center;width:28%"><div class="title">{{ __('مخالصة نهائية') }}</div><div class="muted" style="margin-top:4px">{{ __('مكافأة نهاية الخدمة والمستحقات') }}</div>@if ($s->status !== 'paid')<div style="margin-top:8px"><span class="stamp">{{ __(\App\Models\EosSettlement::STATUSES[$s->status]) }}</span></div>@endif</td>
            <td style="text-align:left">
                <img src="{{ \App\Support\Barcode::code128DataUri($s->number, 40) }}" alt="{{ $s->number }}" style="height:40px">
                <div class="num" style="font-weight:bold">{{ $s->number }}</div>
                <div class="muted">{{ $s->created_at->timezone($tz)->format('Y-m-d') }}</div>
            </td>
        </tr>
    </table>

    <div class="amount">
        <div><span class="muted">{{ __('الصافي المستحق للموظف') }}</span><div>{{ \App\Support\Tafqeet::sar((float) $s->net) }}</div></div>
        <div class="big">{{ $n($s->net) }} SAR</div>
    </div>

    <div class="grid">
        <div class="box"><span class="muted">{{ __('الموظف') }}</span><b>{{ $e->name }} ({{ $e->code }})</b><div class="muted">{{ collect([$e->job_title, $e->branch?->name, $e->department?->name])->filter()->implode(' · ') }}</div></div>
        <div class="box"><span class="muted">{{ __('رقم الهوية / الإقامة') }}</span><b>{{ $e->id_number ?: '—' }}</b><div class="muted">{{ __($e->nationalityLabel()) }}</div></div>
        <div class="box"><span class="muted">{{ __('مدة الخدمة') }}</span><b>{{ __(':years سنة :months شهر :days يوم', ['years' => $years, 'months' => $months, 'days' => $days]) }}</b><div class="muted">{{ __('من') }} <bdi dir="ltr">{{ $e->hire_date->format('Y-m-d') }}</bdi> {{ __('إلى') }} <bdi dir="ltr">{{ $s->end_date->format('Y-m-d') }}</bdi></div></div>
        <div class="box"><span class="muted">{{ __('سبب انتهاء الخدمة') }}</span><b>{{ __($s->reasonLabel()) }}</b><div class="muted">{{ __('الأجر الفعلي الأخير') }} {{ $n($s->wage) }}</div></div>
    </div>

    <table class="items">
        <thead><tr><th>{{ __('البند') }}</th><th>{{ __('الأساس') }}</th><th class="num">{{ __('المبلغ') }}</th></tr></thead>
        <tbody>
            <tr><td>{{ __('مكافأة نهاية الخدمة الكاملة') }}</td><td class="muted">{{ __('نصف شهر عن كل سنة من أول 5 سنوات وشهر عن كل سنة بعدها') }}</td><td class="num">{{ $n($s->full_award) }}</td></tr>
            <tr><td><b>{{ __('المكافأة المستحقة') }}</b></td><td class="muted">{{ $ratio }} ({{ __($s->reasonLabel()) }})</td><td class="num"><b>{{ $n($s->award) }}</b></td></tr>
            <tr><td>{{ __('بدل رصيد الإجازات') }}</td><td class="muted">{{ __(':days يوم × الأجر اليومي :wage (م111)', ['days' => rtrim(rtrim(number_format((float) $s->leave_days, 1), '0'), '.'), 'wage' => $n((float) $s->wage / 30)]) }}</td><td class="num">{{ $n($s->leave_amount) }}</td></tr>
            @if ((float) $s->other_dues)<tr><td>{{ __('مستحقات أخرى') }}</td><td></td><td class="num">{{ $n($s->other_dues) }}</td></tr>@endif
            @if ((float) $s->advance_deduction)<tr><td class="short">{{ __('خصم السلف القائمة') }}</td><td></td><td class="num short">-{{ $n($s->advance_deduction) }}</td></tr>@endif
            @if ((float) $s->other_deductions)<tr><td class="short">{{ __('استقطاعات أخرى') }}</td><td></td><td class="num short">-{{ $n($s->other_deductions) }}</td></tr>@endif
        </tbody>
        <tfoot class="totals"><tr><td colspan="2">{{ __('الصافي') }} @if ($s->account)— {{ __('يُصرف من') }} {{ $s->account->name }}@endif</td><td class="num">{{ $n($s->net) }}</td></tr></tfoot>
    </table>
    @if ($s->notes)<div class="notes"><span class="muted">{{ __('ملاحظات:') }}</span> {{ $s->notes }}</div>@endif

    <div class="notes">{{ __('أقر أنا الموظف الموضح بياناته أعلاه بأنني استلمت كامل مستحقاتي من :business عن مدة خدمتي، من مكافأة نهاية الخدمة وبدل الإجازات وسائر المستحقات، وأنه لا يحق لي المطالبة بأي مبالغ أخرى بعد هذه المخالصة.', ['business' => $est->name]) }}</div>

    <div class="sign">
        <div>{{ __('المستلم (الموظف)') }}<small>{{ $e->name }}</small></div>
        <div>{{ __('الموارد البشرية / المحاسب') }}<small>{{ $s->user?->name }}</small></div>
        <div>{{ __('المعتمد') }}<small>&nbsp;</small></div>
    </div>
    <div class="foot">{{ __('قيد المخالصة في الدفاتر: مدين مخصص نهاية الخدمة (2202)') }} · {{ __('أُنشئ') }} <bdi dir="ltr">{{ $s->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi> · {{ __('طُبع') }} <bdi dir="ltr">{{ now()->timezone($tz)->format('Y-m-d H:i') }}</bdi> {{ __('بواسطة') }} {{ auth()->user()->name }}</div>
    @include('partials.print-brand', ['doc' => 'eos', 'part' => 'bottom'])
</div>
</body>
</html>
