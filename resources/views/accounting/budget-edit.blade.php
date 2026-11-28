@php
    use App\Models\Budget;
    $locked = $budget->isApproved();
    $short = [1 => 'ينا', 2 => 'فبر', 3 => 'مار', 4 => 'أبر', 5 => 'ماي', 6 => 'يون', 7 => 'يول', 8 => 'أغس', 9 => 'سبت', 10 => 'أكت', 11 => 'نوف', 12 => 'ديس'];
@endphp
<x-layouts.app :title="$budget->name" :subtitle="__('بنود الموازنة — :center', ['center' => __($centers[$center])])">
    <x-slot:actions>
        <a href="{{ route('accounting.budgets.show', $budget) }}" class="btn btn-ghost">{{ __('المقارنة بالفعلي') }}</a>
        <form method="POST" action="{{ route('accounting.budgets.status', $budget) }}" onsubmit="return confirm(@js($locked ? __('إرجاع الموازنة مسودة للتعديل؟') : __('اعتماد الموازنة؟ ستُقفل البنود ولن يمكن تعديلها.')))">
            @csrf<input type="hidden" name="status" value="{{ $locked ? 'draft' : 'approved' }}">
            <button class="btn {{ $locked ? 'btn-ghost' : 'btn-primary' }}">{{ $locked ? __('إرجاع مسودة') : __('اعتماد الموازنة') }}</button>
        </form>
    </x-slot:actions>
    @include('accounting._tabs')

    <div class="mb-4 flex gap-2 overflow-x-auto pb-1">
        @foreach ($centers as $k => $n)
            <a href="{{ route('accounting.budgets.edit', [$budget, 'center' => $k]) }}" @class(['shrink-0 rounded-xl border px-3 py-2 text-sm', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $center === (string) $k, 'border-slate-200 hover:border-slate-400 dark:border-slate-700' => $center !== (string) $k])>
                <div class="font-medium">{{ __($n) }}</div>
                <div @class(['text-xs tabular-nums', 'opacity-70' => true])>{{ isset($filled[$k]) ? number_format($filled[$k], 0) : __('فارغ') }}</div>
            </a>
        @endforeach
    </div>

    <form method="POST" action="{{ route('accounting.budgets.save', $budget) }}" id="budget-form">
        @csrf @method('PUT')
        <input type="hidden" name="center" value="{{ $center }}">
        <div class="card overflow-x-auto !p-0">
            <table class="table !text-sm" id="budget-grid">
                <thead>
                    <tr>
                        <th class="sticky start-0 z-10 min-w-48 bg-white dark:bg-slate-900">{{ __('الحساب') }}</th>
                        @foreach ($short as $m => $l)<th class="text-center">{{ __($l) }}</th>@endforeach
                        <th class="min-w-28 text-center">{{ __('السنة') }}</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($sections as $section => $title)
                    @php $rows = $accounts->where('section', $section); @endphp
                    @continue($rows->isEmpty())
                    <tr><td colspan="14" class="sticky start-0 !pt-4 text-xs font-semibold text-slate-500">{{ __($title) }}</td></tr>
                    @foreach ($rows as $a)
                        <tr data-kind="{{ $a->kind }}">
                            <td class="sticky start-0 z-10 bg-white dark:bg-slate-900"><span class="text-xs text-slate-400" dir="ltr">{{ $a->code }}</span> {{ $a->name }}</td>
                            @foreach ($short as $m => $l)
                                <td class="!px-1"><input name="cells[{{ $a->id }}][{{ $m }}]" value="{{ isset($grid[$a->id][$m]) ? rtrim(rtrim(number_format($grid[$a->id][$m], 2, '.', ''), '0'), '.') : '' }}" inputmode="decimal" class="input !w-20 !px-2 !py-1 text-end tabular-nums" dir="ltr" data-m="{{ $m }}" @disabled($locked) aria-label="{{ $a->name }} — {{ __(Budget::MONTHS[$m]) }}"></td>
                            @endforeach
                            <td class="!px-1"><input class="input !w-28 !px-2 !py-1 text-end font-semibold tabular-nums" dir="ltr" data-total inputmode="decimal" @disabled($locked) title="{{ __('اكتب المبلغ السنوي ليُوزَّع بالتساوي على 12 شهرًا') }}" aria-label="{{ $a->name }} — {{ __('السنة') }}"></td>
                        </tr>
                    @endforeach
                @endforeach
                </tbody>
                <tfoot class="text-sm">
                    @foreach (['income' => 'الإيرادات', 'cost' => 'التكاليف والمصروفات', 'net' => 'صافي الربح'] as $k => $l)
                        <tr @class(['font-semibold', 'border-t-2 border-slate-900 dark:border-white' => $k === 'net'])>
                            <td class="sticky start-0 z-10 bg-white dark:bg-slate-900">{{ __($l) }}</td>
                            @foreach ($short as $m => $x)<td class="text-end tabular-nums" dir="ltr" data-sum="{{ $k }}-{{ $m }}"></td>@endforeach
                            <td class="text-end tabular-nums" dir="ltr" data-sum="{{ $k }}-y"></td>
                        </tr>
                    @endforeach
                </tfoot>
            </table>
        </div>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-slate-500">{{ __('المبالغ موجبة للإيراد والمصروف. خانة «السنة» توزّع المبلغ بالتساوي على الأشهر.') }} {{ $locked ? __('الموازنة معتمدة — أعدها إلى مسودة للتعديل.') : '' }}</p>
            @unless ($locked)<button class="btn btn-primary">{{ __('حفظ «:center»', ['center' => __($centers[$center])]) }}</button>@endunless
        </div>
    </form>

    <script>
        (() => {
            const grid = document.getElementById('budget-grid');
            const num = v => +String(v).replace(/,/g, '') || 0;
            const fmt = v => Math.round(v).toLocaleString('en-US');
            function sums() {
                const s = {income: Array(13).fill(0), cost: Array(13).fill(0)};
                grid.querySelectorAll('tbody tr[data-kind]').forEach(tr => {
                    let y = 0;
                    tr.querySelectorAll('input[data-m]').forEach(i => { const v = num(i.value); y += v; s[tr.dataset.kind][+i.dataset.m] += v; });
                    const t = tr.querySelector('[data-total]');
                    if (document.activeElement !== t) t.value = y ? fmt(y) : '';
                });
                for (let m = 1; m <= 12; m++) {
                    const n = s.income[m] - s.cost[m];
                    grid.querySelector(`[data-sum="income-${m}"]`).textContent = fmt(s.income[m]);
                    grid.querySelector(`[data-sum="cost-${m}"]`).textContent = fmt(s.cost[m]);
                    grid.querySelector(`[data-sum="net-${m}"]`).textContent = fmt(n);
                }
                const tot = k => s[k].reduce((a, b) => a + b, 0);
                grid.querySelector('[data-sum="income-y"]').textContent = fmt(tot('income'));
                grid.querySelector('[data-sum="cost-y"]').textContent = fmt(tot('cost'));
                grid.querySelector('[data-sum="net-y"]').textContent = fmt(tot('income') - tot('cost'));
            }
            grid.addEventListener('input', e => {
                if (e.target.matches('[data-total]')) {
                    // توزيع السنوي: 11 شهر بالتساوي (مقرب) والأخير ياخذ الفرق
                    const total = num(e.target.value), part = Math.floor(total / 12 * 100) / 100;
                    const cells = e.target.closest('tr').querySelectorAll('input[data-m]');
                    cells.forEach((c, i) => c.value = total ? (i < 11 ? part : Math.round((total - part * 11) * 100) / 100) : '');
                }
                sums();
            });
            grid.addEventListener('focusout', sums);
            sums();
        })();
    </script>
</x-layouts.app>
