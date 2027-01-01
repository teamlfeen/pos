@php $tz = config('app.display_timezone'); $lines = $entry->lines->sortByDesc(fn ($l) => (float) $l->debit); @endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('قيد يومية') }} {{ $entry->number }}</title>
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
    <a href="{{ route('accounting.entries.show', $entry) }}">{{ __('العودة إلى القيد') }}</a>
</div>
<div class="page">
    @include('partials.print-brand', ['doc' => 'journal_entry', 'part' => 'top'])
    <table class="head">
        <tr>
            <td style="width:38%">
                <div class="brand">{{ $est->name }}</div>
                <div class="muted">@if ($est->vat_number){{ __('الرقم الضريبي') }} {{ $est->vat_number }}@endif @if ($est->cr_number) · {{ __('السجل التجاري') }} {{ $est->cr_number }}@endif</div>
            </td>
            <td style="text-align:center;width:28%"><div class="title">{{ __('قيد يومية') }}</div><div class="muted" style="margin-top:6px">{{ __($entry->typeLabel()) }}</div>@if ($entry->status === 'reversed')<div style="margin-top:8px"><span class="stamp">{{ __('معكوس') }}</span></div>@endif</td>
            <td style="text-align:left">
                <img src="{{ \App\Support\Barcode::code128DataUri($entry->number, 40) }}" alt="{{ $entry->number }}" style="height:40px">
                <div class="num" style="font-weight:bold">{{ $entry->number }}</div>
                <div class="muted">{{ $entry->entry_date->format('Y-m-d') }}</div>
            </td>
        </tr>
    </table>

    <div class="grid">
        <div class="box"><span class="muted">{{ __('البيان') }}</span><b>{{ $entry->description }}</b></div>
        <div class="box"><span class="muted">{{ __('المرجع / الفرع') }}</span><b>{{ $entry->reference ?: '—' }} · {{ $entry->branch?->name ?? __('المنشأة') }}</b></div>
    </div>

    <table class="items">
        <thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الحساب') }}</th><th>{{ __('البيان / الطرف') }}</th><th class="num">{{ __('مدين') }}</th><th class="num">{{ __('دائن') }}</th></tr></thead>
        <tbody>
        @foreach ($lines as $l)
            <tr>
                <td class="num" style="text-align:right">{{ $l->account->code }}</td>
                <td>{{ $l->account->name }}</td>
                <td class="muted">{{ collect([$l->party?->name, $l->description, $l->branch?->name, $l->department?->name])->filter()->implode(' · ') }}</td>
                <td class="num">{{ (float) $l->debit ? number_format((float) $l->debit, 2) : '' }}</td>
                <td class="num">{{ (float) $l->credit ? number_format((float) $l->credit, 2) : '' }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr class="totals"><td colspan="3">{{ __('الإجمالي') }}</td><td class="num">{{ number_format((float) $lines->sum('debit'), 2) }}</td><td class="num">{{ number_format((float) $lines->sum('credit'), 2) }}</td></tr></tfoot>
    </table>
    <div class="amount">
        <div><span class="muted">{{ __('المبلغ كتابةً') }}</span><div>{{ \App\Support\Tafqeet::sar((float) $entry->total) }}</div></div>
        <div class="big">{{ number_format((float) $entry->total, 2) }} SAR</div>
    </div>

    <div class="sign">
        <div>{{ __('المُعِد') }}<small>{{ $entry->user?->name ?? __('النظام (ترحيل تلقائي)') }}</small></div>
        <div>{{ __('المراجع') }}<small>&nbsp;</small></div>
        <div>{{ __('المعتمد') }}<small>&nbsp;</small></div>
    </div>
    <div class="foot">{{ __('أُنشئ') }} {{ $entry->created_at->timezone($tz)->format('Y-m-d H:i') }} · {{ __('طُبع') }} {{ now()->timezone($tz)->format('Y-m-d H:i') }} {{ __('بواسطة') }} {{ auth()->user()->name }}</div>
    @include('partials.print-brand', ['doc' => 'journal_entry', 'part' => 'bottom'])
</div>
</body>
</html>
