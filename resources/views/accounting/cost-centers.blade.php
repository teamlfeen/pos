@php
    use App\Support\Money;
    $cols = $report['columns'];
    $ranked = collect($cols)->filter(fn ($c) => $c['key'] !== 'none' && ($report['netSales'][$c['key']] ?? 0) != 0)->sortByDesc(fn ($c) => $report['net'][$c['key']]);
    $best = $ranked->first();
    $worst = $ranked->count() > 1 ? $ranked->last() : null;
@endphp
<x-layouts.app :title="__('مراكز التكلفة')" :subtitle="($by === 'branch' ? __('ربحية كل فرع من القيود — :range', ['range' => $range->label()]) : __('ربحية كل قسم من القيود — :range', ['range' => $range->label()]))">
    <x-slot:actions>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}" class="btn btn-ghost">{{ __('تصدير Excel') }}</a>
        <button type="button" onclick="print()" class="btn btn-ghost">{{ __('طباعة') }}</button>
    </x-slot:actions>
    @include('accounting._tabs')

    <x-filter-bar :range="$range" :keep="['branch' => request('branch')]">
        <div><label class="label !text-xs" for="cc-by">{{ __('التوزيع') }}</label><select id="cc-by" name="by" class="input !w-40">
            <option value="department" @selected($by === 'department')>{{ __('حسب القسم') }}</option>
            <option value="branch" @selected($by === 'branch')>{{ __('حسب الفرع') }}</option>
        </select></div>
    </x-filter-bar>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('صافي المبيعات')" :value="array_sum($report['netSales'])" money />
        <x-stat :label="__('صافي الربح')" :value="$report['netTotal']" money :tone="$report['netTotal'] < 0 ? 'bad' : 'good'" :hint="$report['marginTotal'] !== null ? __('هامش :pct%', ['pct' => $report['marginTotal']]) : null" />
        <x-stat :label="__('الأعلى ربحًا')" :value="$best ? number_format($report['net'][$best['key']], 2) : '—'" :hint="$best['name'] ?? null" :tone="$best && $report['net'][$best['key']] < 0 ? 'bad' : null" />
        <x-stat :label="__('الأقل ربحًا')" :value="$worst ? number_format($report['net'][$worst['key']], 2) : '—'" :hint="$worst['name'] ?? null" :tone="$worst && $report['net'][$worst['key']] < 0 ? 'bad' : null" />
    </div>

    <div class="card overflow-x-auto !p-0">
        <table class="table !text-sm">
            <thead>
                <tr>
                    <th class="sticky start-0 z-10 min-w-48 bg-white dark:bg-slate-900">{{ __('البند') }}</th>
                    @foreach ($cols as $c)<th class="min-w-32 text-end">{{ $c['name'] }}</th>@endforeach
                    <th class="min-w-32 text-end">{{ __('الإجمالي') }}</th>
                </tr>
            </thead>
            <tbody>
            @foreach ($report['rows'] as $r)
                <tr @class(['font-semibold bg-slate-50 dark:bg-slate-800/40' => $r['style'] === 'subtotal', 'font-bold border-t-2 border-slate-900 dark:border-white' => $r['style'] === 'total', 'text-slate-500' => $r['style'] === 'detail'])>
                    <td @class(['sticky start-0 z-10 bg-white dark:bg-slate-900', '!bg-slate-50 dark:!bg-slate-800' => $r['style'] === 'subtotal', '!ps-7' => $r['style'] === 'detail'])>{{ $r['label'] }}</td>
                    @foreach ($cols as $c)<td class="whitespace-nowrap text-end">{{ Money::show($r['values'][$c['key']] ?? 0) }}</td>@endforeach
                    <td class="whitespace-nowrap text-end font-semibold">{{ Money::show($r['total']) }}</td>
                </tr>
            @endforeach
                <tr class="text-slate-500">
                    <td class="sticky start-0 z-10 bg-white dark:bg-slate-900">{{ __('هامش صافي الربح') }}</td>
                    @foreach ($cols as $c)<td class="text-end tabular-nums"><bdi dir="ltr">{{ $report['margin'][$c['key']] !== null ? $report['margin'][$c['key']].'%' : '—' }}</bdi></td>@endforeach
                    <td class="text-end tabular-nums"><bdi dir="ltr">{{ $report['marginTotal'] !== null ? $report['marginTotal'].'%' : '—' }}</bdi></td>
                </tr>
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-slate-500">{{ __('يُؤخذ القسم من الفاتورة وحركة الصندوق ومسير الرواتب (قسم الموظف)، ويمكنك تحديده لكل سطر في القيد اليدوي. «غير موزّع» = قيود بدون قسم (مثل المشتريات غير المخزنية والمصروفات العامة) — ويمكنك توزيعها بقيد يدوي.') }}</p>
</x-layouts.app>
