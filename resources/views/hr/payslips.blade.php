@php
    use App\Models\Attendance;
    use App\Models\PayrollRun;
    $month = preg_replace_callback('/^\S+/u', fn ($m) => __($m[0]), $run->monthLabel());
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('قسائم رواتب :month', ['month' => $month]) }}</title>
<style>
    @page { size: A4; margin: 10mm; }
    * { box-sizing: border-box; }
    body { font-family: 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #18181b; font-size: 12px; margin: 0; background: #f4f4f5; }
    .slip { background: #fff; max-width: 210mm; margin: 0 auto 12px; padding: 10mm 12mm; break-inside: avoid; border-bottom: 1px dashed #a1a1aa; }
    .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; border-bottom: 2px solid #09090b; padding-bottom: 8px; }
    .brand { font-size: 16px; font-weight: bold; }
    .muted { color: #71717a; }
    .title { font-size: 15px; font-weight: bold; border: 2px solid #09090b; padding: 3px 14px; border-radius: 6px; white-space: nowrap; }
    .info { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; margin: 10px 0; }
    .info div { border: 1px solid #e4e4e7; border-radius: 6px; padding: 5px 8px; }
    .info b { display: block; font-size: 12.5px; margin-top: 1px; }
    .cols { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #f4f4f5; color: #52525b; padding: 5px 6px; text-align: right; }
    td { padding: 5px 6px; border-bottom: 1px solid #e4e4e7; }
    .num { text-align: left; direction: ltr; white-space: nowrap; }
    .total td { font-weight: bold; border-top: 2px solid #09090b; border-bottom: 0; }
    .net { margin-top: 10px; display: flex; justify-content: space-between; align-items: center; border: 2px solid #09090b; border-radius: 8px; padding: 8px 12px; font-size: 14px; font-weight: bold; }
    .net span:last-child { font-size: 18px; direction: ltr; }
    .sign { margin-top: 26px; display: grid; grid-template-columns: 1fr 1fr; gap: 24px; text-align: center; }
    .sign div { border-top: 1px solid #a1a1aa; padding-top: 5px; }
    .toolbar { max-width: 210mm; margin: 12px auto; text-align: left; }
    .toolbar button { padding: 8px 14px; border-radius: 10px; border: 1px solid #09090b; background: #09090b; color: #fff; font: inherit; cursor: pointer; }
    @media print { body { background: #fff; } .toolbar { display: none; } .slip { padding: 0 0 8mm; margin-bottom: 8mm; } .slip:nth-of-type(2n) { break-after: page; } }
    @media screen and (max-width: 640px) { .info { grid-template-columns: 1fr 1fr; } .cols { grid-template-columns: 1fr; } .head { flex-direction: column; } .slip { padding: 16px; } }
</style>
</head>
<body>
<div class="toolbar"><button onclick="print()">{{ __('طباعة') }}</button></div>
@foreach ($items as $i)
    @php $e = $i->employee; @endphp
    <div class="slip">
        @include('partials.print-brand', ['doc' => 'payslip', 'part' => 'top'])
        <div class="head">
            <div><div class="brand">{{ $est->name }}</div><div class="muted">{{ $e->branch->name }}@if ($est->vat_number) · {{ __('الرقم الضريبي') }} {{ $est->vat_number }}@endif</div></div>
            <div class="title">{{ __('قسيمة راتب :month', ['month' => $month]) }}</div>
            <div class="muted" style="text-align:left">{{ $run->number }}<br>{{ __(PayrollRun::STATUSES[$run->status]) }}@if ($run->paid_at) <span dir="ltr">{{ $run->paid_at->timezone(config('app.display_timezone'))->format('Y-m-d') }}</span>@endif</div>
        </div>
        <div class="info">
            <div><span class="muted">{{ __('الموظف') }}</span><b>{{ $e->name }}</b></div>
            <div><span class="muted">{{ __('الرقم الوظيفي') }}</span><b dir="ltr" style="text-align:right">{{ $e->code }}</b></div>
            <div><span class="muted">{{ __('المسمى / القسم') }}</span><b>{{ $e->job_title ?? '—' }}{{ $e->department ? ' / '.$e->department->name : '' }}</b></div>
            <div><span class="muted">{{ __('الهوية / الإقامة') }}</span><b dir="ltr" style="text-align:right">{{ $e->id_number ?? '—' }}</b></div>
            <div><span class="muted">{{ __('أيام العمل') }}</span><b>{{ $i->present_days }} {{ __('من') }} {{ $i->work_days }}</b></div>
            <div><span class="muted">{{ __('الغياب') }}</span><b>{{ $i->absent_days }} {{ __('يوم') }}{{ $i->unpaid_leave_days ? ' + '.__(':count بدون راتب', ['count' => $i->unpaid_leave_days]) : '' }}</b></div>
            <div><span class="muted">{{ __('التأخير / الإضافي') }}</span><b>{{ Attendance::minutesLabel($i->late_minutes) }} / {{ Attendance::minutesLabel($i->overtime_minutes) }}</b></div>
            <div><span class="muted">{{ __('الآيبان') }}</span><b dir="ltr" style="text-align:right;font-size:10.5px">{{ $e->iban ?? '—' }}</b></div>
        </div>
        <div class="cols">
            <table>
                <tr><th colspan="2">{{ __('المستحقات') }}</th></tr>
                <tr><td>{{ __('الراتب الأساسي') }}</td><td class="num">{{ number_format((float) $i->basic, 2) }}</td></tr>
                <tr><td>{{ __('بدل السكن') }}</td><td class="num">{{ number_format((float) $i->housing, 2) }}</td></tr>
                <tr><td>{{ __('بدل النقل') }}</td><td class="num">{{ number_format((float) $i->transport, 2) }}</td></tr>
                @if ((float) $i->other_allowance)<tr><td>{{ __('بدلات أخرى') }}</td><td class="num">{{ number_format((float) $i->other_allowance, 2) }}</td></tr>@endif
                @if ((float) $i->overtime_amount)<tr><td>{{ __('العمل الإضافي') }}</td><td class="num">{{ number_format((float) $i->overtime_amount, 2) }}</td></tr>@endif
                @if ((float) $i->additions)<tr><td>{{ $i->additions_note ?: __('إضافات') }}</td><td class="num">{{ number_format((float) $i->additions, 2) }}</td></tr>@endif
                <tr class="total"><td>{{ __('الإجمالي') }}</td><td class="num">{{ number_format((float) $i->gross, 2) }}</td></tr>
            </table>
            <table>
                <tr><th colspan="2">{{ __('الاستقطاعات') }}</th></tr>
                <tr><td>{{ __('الغياب والإجازة بدون راتب') }}</td><td class="num">{{ number_format((float) $i->absence_deduction, 2) }}</td></tr>
                <tr><td>{{ __('التأخير') }}</td><td class="num">{{ number_format((float) $i->late_deduction, 2) }}</td></tr>
                <tr><td>{{ __('التأمينات الاجتماعية') }}</td><td class="num">{{ number_format((float) $i->gosi_employee, 2) }}</td></tr>
                @if ((float) $i->advance_deduction)<tr><td>{{ __('قسط سلفة') }}</td><td class="num">{{ number_format((float) $i->advance_deduction, 2) }}</td></tr>@endif
                @if ((float) $i->other_deductions)<tr><td>{{ $i->deductions_note ?: __('استقطاعات أخرى') }}</td><td class="num">{{ number_format((float) $i->other_deductions, 2) }}</td></tr>@endif
                <tr class="total"><td>{{ __('الإجمالي') }}</td><td class="num">{{ number_format($i->deductions(), 2) }}</td></tr>
            </table>
        </div>
        <div class="net"><span>{{ __('صافي الراتب') }}</span><span>{{ number_format((float) $i->net, 2) }} SAR</span></div>
        <div class="sign"><div>{{ __('توقيع الموظف') }}</div><div>{{ __('الموارد البشرية') }}</div></div>
        @include('partials.print-brand', ['doc' => 'payslip', 'part' => 'bottom'])
    </div>
@endforeach
</body>
</html>
