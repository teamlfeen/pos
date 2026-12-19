@php
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $bal = (float) $party->balance;
    $periods = ['' => 'كل الحركات', now($tz)->startOfYear()->toDateString() => 'هذه السنة', now($tz)->subDays(90)->toDateString() => 'آخر 90 يومًا', now($tz)->startOfMonth()->toDateString() => 'هذا الشهر'];
    $cur = $from?->toDateString() ?? '';
    $pdf = \App\Support\StoreDomain::route('parties.public-statement.pdf', array_filter(['token' => $token, 'from' => $cur]));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ __('كشف حساب :name', ['name' => $party->name]) }} — {{ $est->name }}</title>
<style>
    @unless ($forPdf) @page { size: A4; margin: 12mm; } @endunless
    @unless ($forPdf) * { box-sizing: border-box; } @endunless
    body { font-family: {!! $forPdf ? 'cairo, dejavusans' : "'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #18181b; font-size: 12px; margin: 0; background: {{ $forPdf ? '#fff' : '#f4f4f5' }}; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto; padding: {{ $forPdf ? '0' : '14mm' }}; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: top; }
    .brand { font-size: 20px; font-weight: bold; }
    .muted { color: #71717a; }
    .title { font-size: 18px; font-weight: bold; color: #09090b; }
    .box { border: 1px solid #e4e4e7; border-radius: 6px; padding: 8px 10px; }
    .kpi { font-size: 16px; font-weight: bold; }
    .items th { background: #f4f4f5; color: #52525b; font-weight: bold; padding: 7px 6px; border-bottom: 1px solid #d4d4d8; text-align: right; }
    .items td { padding: 7px 6px; border-bottom: 1px solid #e4e4e7; }
    .items tr.opening td { background: #fafafa; font-weight: bold; }
    .num { text-align: left; direction: ltr; white-space: nowrap; }
    .items th.num { text-align: left; }
    .late { color: #be123c; font-weight: bold; }
    a { color: inherit; }
    .toolbar { max-width: 210mm; margin: 12px auto; display: flex; flex-wrap: wrap; gap: 6px; align-items: center; justify-content: space-between; }
    .toolbar a, .toolbar button, .toolbar select { display: inline-block; padding: 8px 14px; border-radius: 10px; border: 1px solid #d4d4d8; background: #fff; color: #18181b; text-decoration: none; font: inherit; cursor: pointer; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; } }
    @unless ($forPdf)
    @media screen and (max-width: 640px) {
        .page { padding: 16px; }
        .toolbar { padding: 0 12px; }
        .stack > tbody > tr > td { display: block; width: 100% !important; padding: 0 !important; text-align: right !important; margin-bottom: 10px; }
        .kpis > tbody > tr > td { display: inline-block; width: 49% !important; margin-bottom: 6px; }
        .items { display: block; overflow-x: auto; }
        .brand { font-size: 17px; }
    }
    @endunless
</style>
</head>
<body>
@unless ($forPdf)
    <form class="toolbar" method="GET">
        <select name="from" onchange="this.form.submit()" aria-label="{{ __('الفترة') }}">
            @foreach ($periods as $k => $l)<option value="{{ $k }}" @selected($cur === $k)>{{ __($l) }}</option>@endforeach
            @unless (array_key_exists($cur, $periods))<option value="{{ $cur }}" selected>{{ __('من :date', ['date' => $cur]) }}</option>@endunless
        </select>
        <span>
            <button type="button" class="primary" onclick="window.print()">{{ __('طباعة') }}</button>
            <a href="{{ $pdf }}">{{ __('تحميل PDF') }}</a>
        </span>
    </form>
@endunless
<div class="page">
    @include('partials.print-brand', ['doc' => 'statement', 'part' => 'top'])
    <table class="head stack">
        <tr>
            <td style="width:60%">
                <div class="brand">{{ $est->name }}</div>
                @if ($est->name_en)<div class="muted">{{ $est->name_en }}</div>@endif
                <div class="muted">{{ collect($est->address ?? [])->filter()->implode('، ') }}</div>
                @if ($est->vat_number)<div style="margin-top:4px">{{ __('الرقم الضريبي:') }} <b>{{ $est->vat_number }}</b>@if ($est->cr_number) · {{ __('السجل التجاري:') }} {{ $est->cr_number }}@endif</div>@endif
            </td>
            <td style="text-align:left">
                <div class="title">كشف حساب</div>
                <div class="muted">Statement of Account</div>
                <div class="muted" style="margin-top:4px">{{ __('بتاريخ') }} <span dir="ltr">{{ now($tz)->format('Y-m-d H:i') }}</span></div>
            </td>
        </tr>
    </table>

    <div class="box" style="margin-top:12px">
        <table class="stack">
            <tr>
                <td>
                    <div class="muted">{{ $party->is_supplier && ! $party->is_customer ? __('المورد') : __('العميل') }}</div>
                    <div style="font-size:14px;font-weight:bold">{{ $party->name }}</div>
                    <div class="muted">{{ $party->code }}@if ($party->vat_number) · {{ __('الرقم الضريبي') }} {{ $party->vat_number }}@endif</div>
                </td>
                <td style="text-align:left">
                    @if ($party->phone)<div class="muted" dir="ltr">{{ $party->phone }}</div>@endif
                    @if ($party->address)<div class="muted">{{ collect($party->address)->filter()->implode('، ') }}</div>@endif
                </td>
            </tr>
        </table>
    </div>

    <table class="kpis" style="margin-top:10px">
        <tr>
            <td style="width:25%;padding-left:6px"><div class="box"><div class="muted">{{ $bal >= 0 ? __('الرصيد المستحق عليكم') : __('الرصيد المستحق لكم') }}</div><div class="kpi num" style="text-align:right">{{ $f(abs($bal)) }}</div></div></td>
            <td style="width:25%;padding-left:6px"><div class="box"><div class="muted">{{ __('المتأخر عن الاستحقاق') }}</div><div @class(['kpi num', 'late' => ($aging['overdue'] ?? 0) > 0]) style="text-align:right">{{ $f($aging['overdue'] ?? 0) }}</div></div></td>
            <td style="width:25%;padding-left:6px"><div class="box"><div class="muted">{{ __('مدة السداد') }}</div><div class="kpi">{{ $party->payment_terms_days ? __(':days يوم', ['days' => $party->payment_terms_days]) : __('فوري') }}</div></div></td>
            <td style="width:25%"><div class="box"><div class="muted">{{ __('حد الائتمان') }}</div><div class="kpi num" style="text-align:right">{{ (float) $party->credit_limit > 0 ? $f($party->credit_limit) : '—' }}</div></div></td>
        </tr>
    </table>

    @if ($aging && $aging['docs'])
        <div style="margin-top:14px;font-weight:bold">{{ __('الفواتير المفتوحة') }}</div>
        <table class="items" style="margin-top:6px">
            <thead><tr><th>{{ __('المستند') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('الاستحقاق') }}</th><th class="num">{{ __('القائم') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
            <tbody>
            @foreach ($aging['docs'] as $d)
                <tr>
                    <td dir="ltr" style="text-align:right">{{ $d['number'] }}</td>
                    <td class="num" style="text-align:right">{{ $d['date'] }}</td>
                    <td class="num" style="text-align:right">{{ $d['due'] }}</td>
                    <td class="num">{{ $f($d['open']) }}</td>
                    <td>@if ($d['days'] > 0)<span class="late">{{ __('متأخر :days يوم', ['days' => $d['days']]) }}</span>@elseif ($d['days'] === 0){{ __('يستحق اليوم') }}@else<span class="muted">{{ __('يستحق بعد :days يوم', ['days' => -$d['days']]) }}</span>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    <div style="margin-top:14px;font-weight:bold">{{ __('الحركات') }} @if ($from)<span class="muted" style="font-weight:normal">{{ __('من') }} <span dir="ltr">{{ $from->toDateString() }}</span></span>@endif</div>
    <table class="items" style="margin-top:6px">
        <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('المستند') }}</th><th>{{ __('البيان') }}</th><th class="num">{{ __('مدين') }}</th><th class="num">{{ __('دائن') }}</th><th class="num">{{ __('الرصيد') }}</th></tr></thead>
        <tbody>
        @forelse ($rows as $r)
            <tr @class(['opening' => $r['opening'] ?? false])>
                <td class="num" style="text-align:right">{{ $r['date']->copy()->timezone($tz)->format('Y-m-d') }}</td>
                <td dir="ltr" style="text-align:right;white-space:nowrap">@if ($r['url'] && ! $forPdf)<a href="{{ $r['url'] }}">{{ $r['doc'] }}</a>@else{{ $r['doc'] }}@endif</td>
                <td>{{ $r['desc'] }}</td>
                <td class="num">{{ $r['debit'] ? $f($r['debit']) : '' }}</td>
                <td class="num">{{ $r['credit'] ? $f($r['credit']) : '' }}</td>
                <td class="num"><b>{{ $f($r['balance']) }}</b></td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted" style="text-align:center;padding:16px">{{ __('لا توجد حركات في هذه الفترة.') }}</td></tr>
        @endforelse
        </tbody>
        @if ($rows->isNotEmpty())
            <tfoot><tr><td colspan="5" style="padding:8px 6px;font-weight:bold">{{ __('الرصيد الختامي') }}</td><td class="num" style="padding:8px 6px;font-weight:bold;border-top:2px solid #09090b">{{ $f($rows->last()['balance']) }}</td></tr></tfoot>
        @endif
    </table>

    <div class="muted" style="margin-top:14px">{{ __('الرصيد الموجب مستحق لـ :name. لأي استفسار عن الكشف تواصل معنا', ['name' => $est->name]) }}@if ($contact) {{ __('على') }} <span dir="ltr">{{ $contact }}</span>@endif.</div>
    @include('partials.print-brand', ['doc' => 'statement', 'part' => 'bottom'])
</div>
@if (empty($forPdf))<x-made-with-lfeen :est="$est" plain />@endif
</body>
</html>
