@php use App\Support\ReportFormat as F; $rtl = app()->getLocale() !== 'en'; @endphp
<html dir="{{ $rtl ? 'rtl' : 'ltr' }}"><head><meta charset="utf-8"><style>
    body { font-family: xbriyaz; font-size: 9pt; color: #111; }
    h1 { font-size: 14pt; margin: 0 0 2pt; }
    .muted { color: #666; font-size: 8pt; }
    table { width: 100%; border-collapse: collapse; margin-top: 8pt; }
    th { background: #111; color: #fff; padding: 4pt; text-align: {{ $rtl ? 'right' : 'left' }}; font-weight: bold; }
    td { padding: 3pt 4pt; border-bottom: 0.5pt solid #ddd; }
    .n { text-align: {{ $rtl ? 'left' : 'right' }}; direction: ltr; }
    .neg { color: #b00; }
    tfoot td { font-weight: bold; border-top: 1pt solid #111; }
    .cards td { border: 0.5pt solid #ccc; padding: 5pt; }
    .bold td { font-weight: bold; background: #f3f3f3; }
</style></head><body>
    <h1>{{ $report::title() }}</h1>
    <div class="muted">{{ $establishment->name }}@if ($report->usesRange()) · {{ __('الفترة:') }} {{ $ctx->range->label() }}@endif · {{ __('طُبع') }} {{ now(config('app.display_timezone'))->format('Y-m-d H:i') }}</div>
    @if ($cards)
        <table class="cards"><tr>
            @foreach ($cards as [$label, $value, $type])<td><div class="muted">{{ __($label) }}</div><b>{{ $type === 'text' ? $value : F::cell($value, $type) }}</b></td>@endforeach
        </tr></table>
    @endif
    <table>
        <thead><tr>@foreach ($columns as [$label])<th>{{ __($label) }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr @class(['bold' => $row['_bold'] ?? false])>@foreach ($columns as $k => [$l, $type])@php $v = $row[$k] ?? null; @endphp<td @class(['n' => F::numeric($type), 'neg' => F::numeric($type) && is_numeric($v) && $v < 0])>{{ F::cell($v, $type) }}</td>@endforeach</tr>
            @endforeach
        </tbody>
        @if ($totals)
            <tfoot><tr>@foreach ($columns as $k => [$l, $type])<td @class(['n' => F::numeric($type)])>{{ $loop->first ? __('الإجمالي') : (array_key_exists($k, $totals) ? F::cell($totals[$k], $type) : '') }}</td>@endforeach</tr></tfoot>
        @endif
    </table>
</body></html>
