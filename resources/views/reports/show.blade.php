@php
    use App\Support\ReportFormat as F;
    $labels = array_map('__', ['branch' => 'الفرع', 'department' => 'القسم', 'cashier' => 'الكاشير', 'register' => 'الصندوق', 'location' => 'الموقع', 'category' => 'التصنيف',
        'product' => 'الصنف', 'supplier' => 'المورد', 'reason' => 'نوع الحركة', 'invoice_type' => 'نوع الفاتورة', 'group_by' => 'التجميع', 'view' => 'العرض', 'pricing_view' => 'العرض', 'party_type' => 'الأرصدة', 'card_type' => 'نوع البطاقة', 'order_status' => 'الحالة', 'collector' => 'المحصّل', 'collection_channel' => 'القناة', 'collection_view' => 'العرض', 'cheque_view' => 'العرض', 'void_action' => 'الحدث', 'void_view' => 'العرض', 'free_view' => 'العرض', 'alloc_basis' => 'توزيع المصروفات', 'forecast_view' => 'العرض', 'forecast_days' => 'الفترة القادمة', 'forecast_weeks' => 'حسب مبيعات', 'plan_view' => 'العرض', 'plan_days' => 'حسب بيع', 'plan_target' => 'يغطي', 'recall_status' => 'الحالة']);
    $noAll = ['group_by', 'view', 'pricing_view', 'collection_view', 'cheque_view', 'void_view', 'free_view', 'alloc_basis', 'forecast_view', 'forecast_days', 'forecast_weeks', 'plan_view', 'plan_days', 'plan_target'];
    $exportQuery = request()->query();
@endphp
<x-layouts.app :title="$report->name()">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
        <div class="flex items-center gap-2 text-sm text-slate-500"><a href="{{ route('reports.index') }}" class="hover:underline">{{ __('التقارير') }}</a><span>/</span><span>{{ $report->groupLabel() }}</span></div>
        <div class="flex flex-wrap gap-2">
            @foreach ($report->actions($ctx) as $a)
                @if (($a[2] ?? 'get') === 'post')
                    <form method="POST" action="{{ $a[1] }}" @if (! empty($a[3])) onsubmit="return confirm({{ json_encode($a[3]) }})" @endif>@csrf<button class="btn btn-ghost">{{ __($a[0]) }}</button></form>
                @else
                    <a href="{{ $a[1] }}" class="btn btn-primary">{{ __($a[0]) }}</a>
                @endif
            @endforeach
            @if ($report instanceof App\Reports\Custom\CustomReport)
                @if ($report->definition->editableBy(auth()->user()))
                    <a href="{{ route('reports.index', ['edit' => $report->definition->public_id]) }}" class="btn btn-ghost">{{ __('تعديل التقرير') }}</a>
                    <form method="POST" action="{{ route('reports.custom.destroy', $report->definition) }}" class="print:hidden" onsubmit="return confirm(@js(__('حذف هذا التقرير؟ لا يمكن التراجع، ويتوقف إرساله بالبريد إن كان مجدولًا.')))">
                        @csrf @method('DELETE')
                        <button class="btn btn-ghost text-rose-600 dark:text-rose-400">{{ __('حذف التقرير') }}</button>
                    </form>
                @endif
            @elseif (isset(App\Reports\Custom\Sources::PRESETS[$report::key()]))
                <a href="{{ route('reports.index', ['copy' => $report::key()]) }}" class="btn btn-ghost" title="{{ __('تقرير جديد في «تقاريري» يبدأ من إعدادات هذا التقرير') }}">{{ __('نسخ وتعديل') }}</a>
            @endif
            <a href="{{ $report->exportUrl('xlsx', $exportQuery) }}" class="btn btn-ghost">{{ __('تصدير Excel') }}</a>
            <a href="{{ $report->exportUrl('pdf', $exportQuery) }}" target="_blank" class="btn btn-ghost">PDF</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">{{ __('طباعة') }}</button>
        </div>
    </div>
    @if ($report->about())<p class="mb-4 text-sm text-slate-500 print:hidden">{{ $report->about() }}</p>@endif
    <div class="mb-4 hidden print:block">
        <div class="text-lg font-bold">{{ $report->name() }}</div>
        <div class="text-sm">{{ auth()->user()->establishment->name }} @if ($report->usesRange()) · {{ $ctx->range->label() }} @endif</div>
    </div>

    <x-filter-bar :range="$report->usesRange() ? $ctx->range : null" class="print:hidden">
        @foreach ($options as $key => $opts)
            @continue($opts === null)
            <div><label class="label !text-xs">{{ $labels[$key] }}</label>
                <select name="{{ $key }}" class="input !w-44">
                    @unless (in_array($key, $noAll, true))<option value="">{{ __('الكل') }}</option>@endunless
                    @foreach ($opts as $v => $l)<option value="{{ $v }}" @selected((string) request($key) === (string) $v)>{{ __($l) }}</option>@endforeach
                </select>
            </div>
        @endforeach
    </x-filter-bar>

    @if ($cards)
        <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-{{ min(5, count($cards)) }}">
            @foreach ($cards as [$label, $value, $type, $tone])
                <x-stat :label="__($label)" :value="$type === 'money' ? $value : ($type === 'text' ? $value : F::cell($value, $type))" :money="$type === 'money'" :tone="$tone" />
            @endforeach
        </div>
    @endif

    @if ($chart ?? null)
        @include('reports.chart', ['chart' => $chart])
    @endif

    <div class="card overflow-x-auto !p-0">
        <table class="table" id="reportTable">
            <thead class="sticky top-0 bg-white dark:bg-slate-900">
                <tr>
                    @foreach ($columns as $k => [$label, $type])
                        <th @class(['whitespace-nowrap cursor-pointer select-none hover:text-slate-900 dark:hover:text-white', 'text-end' => F::numeric($type)]) onclick="sortReport({{ $loop->index }}, {{ F::numeric($type) ? 'true' : 'false' }})">{{ __($label) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr @class(['font-bold bg-slate-50 dark:bg-slate-800/50' => $row['_bold'] ?? false])>
                        @foreach ($columns as $k => [$label, $type])
                            @php $v = $row[$k] ?? null; @endphp
                            <td data-v="{{ is_numeric($v) ? $v : '' }}" @class(['whitespace-nowrap tabular-nums text-end' => F::numeric($type), 'whitespace-nowrap tabular-nums' => in_array($type, ['date', 'datetime', 'code'], true), 'text-rose-600 dark:text-rose-400' => F::numeric($type) && is_numeric($v) && $v < 0])>@if (F::numeric($type) || in_array($type, ['date', 'datetime', 'code'], true))<span dir="ltr">{{ F::cell($v, $type) }}</span>@else{{ F::cell($v, $type) }}@endif</td>
                        @endforeach
                    </tr>
                @empty
                    <x-empty-row :cols="count($columns)">{{ __('لا توجد بيانات مطابقة لخيارات التصفية.') }}</x-empty-row>
                @endforelse
            </tbody>
            @if ($totals)
                <tfoot>
                    <tr class="font-bold">
                        @foreach ($columns as $k => [$label, $type])
                            <td @class(['border-t-2 border-slate-300 dark:border-slate-600 whitespace-nowrap', 'tabular-nums text-end' => F::numeric($type)])>@if ($loop->first){{ __('الإجمالي') }} ({{ $rows->count() }})@elseif (array_key_exists($k, $totals))<span dir="ltr">{{ F::cell($totals[$k], $type) }}</span>@endif</td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
    <script>
        // ترتيب الجدول بالضغط على العنوان (بدون إعادة تحميل)
        let sortState = {};
        function sortReport(i, numeric) {
            const body = document.querySelector('#reportTable tbody'), rows = [...body.rows];
            if (rows.length < 2) return;
            const dir = sortState[i] = -(sortState[i] || -1);
            rows.sort((a, b) => {
                const x = a.cells[i], y = b.cells[i];
                return dir * (numeric ? (+x.dataset.v || 0) - (+y.dataset.v || 0) : x.textContent.localeCompare(y.textContent, document.documentElement.lang || 'ar'));
            });
            body.append(...rows);
        }
    </script>
</x-layouts.app>
