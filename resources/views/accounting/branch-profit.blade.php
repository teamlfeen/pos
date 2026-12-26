@php
    use App\Support\Money;
    $data = $report['branches'];
    $names = $report['names'];
    $real = collect($data)->except('none');
    $ranked = $real->filter(fn ($r) => $r['sales'] != 0)->sortByDesc('net');
    $best = $ranked->keys()->first();
    $worst = $ranked->count() > 1 ? $ranked->keys()->last() : null;
    $losing = $real->filter(fn ($r) => $r['net'] < 0)->count();
    $maxAbs = max(1, $real->max(fn ($r) => abs($r['net'])) ?? 1);
    $ownership = $branches->keyBy('id');
@endphp
<x-layouts.app :title="__('ربح الفروع وخسارتها')" :subtitle="__('المبيعات والتكلفة والإيجار والخدمات والرواتب لكل فرع من القيود — :range', ['range' => $range->label()])">
    <x-slot:actions>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}" class="btn btn-ghost">{{ __('تصدير Excel') }}</a>
        <button type="button" onclick="print()" class="btn btn-ghost">{{ __('طباعة') }}</button>
    </x-slot:actions>
    @include('accounting._tabs', ['branches' => collect()])

    <x-filter-bar :range="$range">
        <label class="flex items-center gap-2 self-center text-sm"><input type="checkbox" name="allocate" value="1" @checked($allocate)> {{ __('توزيع مصروفات المنشأة على الفروع بنسبة المبيعات') }}</label>
    </x-filter-bar>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('صافي الربح')" :value="$report['total']['net']" money :tone="$report['total']['net'] < 0 ? 'bad' : 'good'" :hint="$report['total']['margin'] !== null ? __('هامش :pct%', ['pct' => $report['total']['margin']]) : null" />
        <x-stat :label="__('الأعلى ربحًا')" :value="$best !== null ? number_format($data[$best]['net'], 2) : '—'" :hint="$best !== null ? $names[$best] : null" />
        <x-stat :label="__('الأقل ربحًا')" :value="$worst !== null ? number_format($data[$worst]['net'], 2) : '—'" :hint="$worst !== null ? $names[$worst] : null" :tone="$worst !== null && $data[$worst]['net'] < 0 ? 'bad' : null" />
        <x-stat :label="__('فروع خاسرة')" :value="$losing" :tone="$losing ? 'bad' : null" :hint="__('من :n فرع', ['n' => $real->count()])" />
    </div>

    <div class="card mb-4">
        <h2 class="mb-3 text-sm font-semibold">{{ __('مقارنة صافي الربح') }}</h2>
        <ul class="space-y-2 text-sm" data-branch-bars>
            @foreach ($real->sortByDesc('net') as $k => $r)
                <li class="grid grid-cols-[8rem_1fr_7rem] items-center gap-3">
                    <span class="truncate">{{ $names[$k] }}</span>
                    <span class="relative h-3 rounded-full bg-slate-100 dark:bg-slate-800"><span @class(['absolute inset-y-0 start-0 rounded-full', 'bg-slate-900 dark:bg-white' => $r['net'] >= 0, 'bg-rose-600' => $r['net'] < 0]) style="width: {{ round(abs($r['net']) / $maxAbs * 100, 1) }}%"></span></span>
                    <span @class(['text-end tabular-nums', 'text-rose-600' => $r['net'] < 0])>{{ Money::show($r['net']) }}</span>
                </li>
            @endforeach
        </ul>
    </div>

    <div class="card overflow-x-auto !p-0">
        <table class="table !text-sm">
            <thead>
                <tr>
                    <th class="sticky start-0 z-10 min-w-48 bg-white dark:bg-slate-900">{{ __('البند') }}</th>
                    @foreach ($data as $k => $r)<th class="min-w-32 text-end">{{ $names[$k] }}@if ($k !== 'none' && ($ownership[$k]->ownership ?? null))<span class="block text-xs font-normal text-slate-500">{{ __(\App\Models\Branch::OWNERSHIP[$ownership[$k]->ownership]) }}</span>@endif</th>@endforeach
                    <th class="min-w-32 text-end">{{ __('الإجمالي') }}</th>
                </tr>
            </thead>
            <tbody>
            @foreach ($lines as $f => $label)
                <tr @class(['font-semibold bg-slate-50 dark:bg-slate-800/40' => in_array($f, ['gross', 'fixed'], true), 'font-bold border-t-2 border-slate-900 dark:border-white' => $f === 'net', 'text-slate-500' => in_array($f, ['rent', 'utilities', 'salaries', 'depreciation'], true)])>
                    <td @class(['sticky start-0 z-10 bg-white dark:bg-slate-900', '!bg-slate-50 dark:!bg-slate-800' => in_array($f, ['gross', 'fixed'], true), '!ps-7' => in_array($f, ['rent', 'utilities', 'salaries', 'depreciation'], true)])>{{ __($label) }}</td>
                    @foreach ($data as $r)<td class="whitespace-nowrap text-end">{{ Money::show($r[$f]) }}</td>@endforeach
                    <td class="whitespace-nowrap text-end font-semibold">{{ Money::show($report['total'][$f]) }}</td>
                </tr>
            @endforeach
                <tr class="text-slate-500">
                    <td class="sticky start-0 z-10 bg-white dark:bg-slate-900">{{ __('هامش صافي الربح') }}</td>
                    @foreach ($data as $r)<td class="text-end"><bdi dir="ltr">{{ $r['margin'] !== null ? $r['margin'].'%' : '—' }}</bdi></td>@endforeach
                    <td class="text-end"><bdi dir="ltr">{{ $report['total']['margin'] !== null ? $report['total']['margin'].'%' : '—' }}</bdi></td>
                </tr>
                <tr class="text-slate-500">
                    <td class="sticky start-0 z-10 bg-white dark:bg-slate-900">{{ __('هامش مجمل الربح') }}</td>
                    @foreach ($data as $r)<td class="text-end"><bdi dir="ltr">{{ $r['gross_margin'] !== null ? $r['gross_margin'].'%' : '—' }}</bdi></td>@endforeach
                    <td></td>
                </tr>
                <tr>
                    <td class="sticky start-0 z-10 bg-white dark:bg-slate-900">{{ __('مبيعات التعادل للفترة') }}</td>
                    @foreach ($data as $r)<td @class(['whitespace-nowrap text-end', 'text-rose-600' => $r['break_even'] !== null && $r['sales'] < $r['break_even']])>{{ $r['break_even'] !== null ? Money::show($r['break_even']) : '—' }}</td>@endforeach
                    <td></td>
                </tr>
                <tr class="text-slate-500">
                    <td class="sticky start-0 z-10 bg-white dark:bg-slate-900">{{ __('مبيعات التعادل الشهرية') }}</td>
                    @foreach ($data as $r)<td class="whitespace-nowrap text-end">{{ $r['break_even'] !== null ? Money::show(round($r['break_even'] / $months, 2)) : '—' }}</td>@endforeach
                    <td></td>
                </tr>
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-slate-500">{{ __('الإيجار من إطفاء دفعات العقد شهريًا، والخدمات من فواتيرها، والرواتب من مسير كل موظف بفرعه. مبيعات التعادل = (التكاليف الثابتة + المصروفات الأخرى) ÷ نسبة مجمل الربح؛ إذا قلّت المبيعات عنها خسر الفرع (بالأحمر).') }}</p>
</x-layouts.app>
