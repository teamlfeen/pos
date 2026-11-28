@php
    use App\Support\Money;
    $pct = fn ($v) => $is['sales']['total'] != 0 ? round($v / $is['sales']['total'] * 100, 1).'%' : '';
    $change = function ($now, $before) {
        if (abs($before) < 0.005) return '';
        $c = round(($now - $before) / abs($before) * 100, 1);
        return '<span class="text-xs '.($c >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400').'" dir="ltr">'.($c > 0 ? '+' : '').$c.'%</span>';
    };
    $prevLine = fn ($section, $id) => collect($prev[$section]['lines'])->firstWhere('account.id', $id)['amount'] ?? 0;
@endphp
<x-layouts.app :title="__('قائمة الدخل')" :subtitle="__('الأرباح والخسائر للفترة :range مقارنة بالفترة السابقة (:prev)', ['range' => $range->label(), 'prev' => $prevLabel])">
    <x-slot:actions><button type="button" onclick="print()" class="btn btn-ghost">{{ __('طباعة') }}</button></x-slot:actions>
    @include('accounting._tabs')
    <x-filter-bar :range="$range" :keep="['branch' => request('branch')]" />

    <div class="card mx-auto max-w-4xl overflow-x-auto">
        <table class="table">
            <thead><tr><th class="min-w-56">{{ __('البند') }}</th><th class="text-end">{{ __('الفترة الحالية') }}</th><th class="text-end">{{ __('% من المبيعات') }}</th><th class="text-end">{{ __('الفترة السابقة') }}</th><th class="text-end">{{ __('التغيّر') }}</th></tr></thead>
            <tbody>
            @foreach ([['sales', 'الإيرادات'], ['cost', 'تكلفة المبيعات والمخزون']] as [$key, $title])
                <tr class="bg-slate-50 font-semibold dark:bg-slate-800/40"><td colspan="5">{{ __($title) }}</td></tr>
                @foreach ($is[$key]['lines'] as $l)
                    <tr><td class="ps-8"><a class="hover:underline" href="{{ route('accounting.statement', ['account' => $l['account']->id] + request()->only('branch', 'from', 'to')) }}">{{ $l['account']->name }}</a></td><td class="text-end">{{ Money::show($key === 'cost' ? -$l['amount'] : $l['amount']) }}</td><td class="text-end text-xs text-slate-500">{{ $pct($l['amount']) }}</td><td class="text-end text-slate-500">{{ Money::show($key === 'cost' ? -$prevLine($key, $l['account']->id) : $prevLine($key, $l['account']->id)) }}</td><td class="text-end">{!! $change($l['amount'], $prevLine($key, $l['account']->id)) !!}</td></tr>
                @endforeach
                <tr class="font-semibold"><td>{{ __('إجمالي') }} {{ __($title) }}</td><td class="text-end">{{ Money::show($key === 'cost' ? -$is[$key]['total'] : $is[$key]['total'], false) }}</td><td class="text-end text-xs text-slate-500">{{ $pct($is[$key]['total']) }}</td><td class="text-end text-slate-500">{{ Money::show($key === 'cost' ? -$prev[$key]['total'] : $prev[$key]['total'], false) }}</td><td class="text-end">{!! $change($is[$key]['total'], $prev[$key]['total']) !!}</td></tr>
            @endforeach
            <tr class="border-y-2 border-slate-900 text-lg font-bold dark:border-white"><td>{{ __('مجمل الربح') }}</td><td class="text-end">{{ Money::show($is['gross'], false) }}</td><td class="text-end text-xs">{{ $is['margin'] !== null ? $is['margin'].'%' : '' }}</td><td class="text-end text-slate-500">{{ Money::show($prev['gross'], false) }}</td><td class="text-end">{!! $change($is['gross'], $prev['gross']) !!}</td></tr>

            @foreach ([['opex', 'المصروفات التشغيلية'], ['bank', 'المصروفات البنكية']] as [$key, $title])
                @if ($is[$key]['lines']->isNotEmpty() || $prev[$key]['lines']->isNotEmpty())
                    <tr class="bg-slate-50 font-semibold dark:bg-slate-800/40"><td colspan="5">{{ __($title) }}</td></tr>
                    @foreach ($is[$key]['lines'] as $l)
                        <tr><td class="ps-8"><a class="hover:underline" href="{{ route('accounting.statement', ['account' => $l['account']->id] + request()->only('branch', 'from', 'to')) }}">{{ $l['account']->name }}</a></td><td class="text-end">{{ Money::show(-$l['amount']) }}</td><td class="text-end text-xs text-slate-500">{{ $pct($l['amount']) }}</td><td class="text-end text-slate-500">{{ Money::show(-$prevLine($key, $l['account']->id)) }}</td><td class="text-end">{!! $change($l['amount'], $prevLine($key, $l['account']->id)) !!}</td></tr>
                    @endforeach
                    <tr class="font-semibold"><td>{{ __('إجمالي') }} {{ __($title) }}</td><td class="text-end">{{ Money::show(-$is[$key]['total'], false) }}</td><td class="text-end text-xs text-slate-500">{{ $pct($is[$key]['total']) }}</td><td class="text-end text-slate-500">{{ Money::show(-$prev[$key]['total'], false) }}</td><td class="text-end">{!! $change($is[$key]['total'], $prev[$key]['total']) !!}</td></tr>
                @endif
            @endforeach
            <tr class="border-t-2 border-slate-900 font-bold dark:border-white"><td>{{ __('الربح التشغيلي') }}</td><td class="text-end">{{ Money::show($is['operating'], false) }}</td><td class="text-end text-xs">{{ $pct($is['operating']) }}</td><td class="text-end text-slate-500">{{ Money::show($prev['operating'], false) }}</td><td class="text-end">{!! $change($is['operating'], $prev['operating']) !!}</td></tr>
            @if ($is['other']['lines']->isNotEmpty())
                <tr class="bg-slate-50 font-semibold dark:bg-slate-800/40"><td colspan="5">{{ __('إيرادات أخرى') }}</td></tr>
                @foreach ($is['other']['lines'] as $l)
                    <tr><td class="ps-8">{{ $l['account']->name }}</td><td class="text-end">{{ Money::show($l['amount']) }}</td><td></td><td class="text-end text-slate-500">{{ Money::show($prevLine('other', $l['account']->id)) }}</td><td></td></tr>
                @endforeach
            @endif
            @if ($is['extraRevenue'] || $is['extraExpense'])
                <tr><td>{{ __('بنود أخرى (حسابات مضافة)') }}</td><td class="text-end">{{ Money::show($is['extraRevenue'] - $is['extraExpense']) }}</td><td colspan="3"></td></tr>
            @endif
            <tr @class(['border-y-4 border-double border-slate-900 text-xl font-bold dark:border-white'])><td>{{ __('صافي الربح') }} {{ $is['netProfit'] < 0 ? __('(خسارة)') : '' }}</td><td class="text-end">{{ Money::show($is['netProfit'], false) }}</td><td class="text-end text-xs">{{ $is['netMargin'] !== null ? $is['netMargin'].'%' : '' }}</td><td class="text-end text-slate-500">{{ Money::show($prev['netProfit'], false) }}</td><td class="text-end">{!! $change($is['netProfit'], $prev['netProfit']) !!}</td></tr>
            </tbody>
        </table>
        <p class="mt-3 text-xs text-slate-500">{{ __('المبيعات صافية بعد الخصم وبدون الضريبة، وتُخصم منها مردودات المبيعات. تكلفة المبيعات بمتوسط التكلفة وقت البيع.') }}</p>
    </div>
</x-layouts.app>
