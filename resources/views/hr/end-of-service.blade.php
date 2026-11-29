@php
    use App\Models\Employee;
    use App\Models\EosSettlement;
    $fmt = fn ($v) => number_format((float) $v, 2);
    $ltr = fn ($d) => "\u{2066}".$d->format('Y-m-d')."\u{2069}";
    $tzNow = now(config('app.display_timezone'));
    $thisMonth = $tzNow->format('Y-m');
    $unaccrued = round($stats['liability'] - $stats['provision'], 2);
    $canDelete = $runs->first();
    $ml = fn ($l) => preg_replace_callback('/^\S+/u', fn ($m) => __($m[0]), (string) $l);
@endphp
<x-layouts.app :title="__('مكافأة نهاية الخدمة')" :subtitle="__('مخصص شهري لكل موظف حسب نظام العمل (م84-85)، ومخالصة نهائية تُصرف من الصندوق أو البنك')">
    <x-slot:actions>
        <form method="POST" action="{{ route('hr.eos.accrue') }}" class="flex items-end gap-2" onsubmit="return confirm(__('ترحيل مخصص نهاية الخدمة حتى :month؟').replace(':month', this.month.value))">
            @csrf
            <div><label class="label !text-xs" for="eos-month">{{ __('ترحيل المخصص حتى') }}</label><input id="eos-month" name="month" type="month" value="{{ $thisMonth }}" max="{{ $thisMonth }}" @if ($nextMonth) min="{{ $nextMonth }}" @endif class="input !w-40" required></div>
            <button class="btn btn-primary" @disabled($nextMonth && $nextMonth > $thisMonth)>{{ __('ترحيل') }}</button>
        </form>
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('رصيد المخصص (2202)')" :value="$stats['provision']" money :hint="__(':count موظف على رأس العمل', ['count' => $stats['count']])" />
        <x-stat :label="__('الالتزام الفعلي اليوم')" :value="$stats['liability']" money :hint="abs($unaccrued) >= 0.01 ? __('غير مرحّل :amount', ['amount' => $fmt($unaccrued)]) : __('مطابق للمخصص')" :tone="abs($unaccrued) >= 0.01 ? 'warn' : 'good'" />
        <x-stat :label="__('آخر ترحيل')" :value="$stats['last'] ? $ml($stats['last']->monthLabel()) : __('لم يُرحّل')" :hint="$stats['last'] ? __('مصروف :amount · التالي :month', ['amount' => $fmt($stats['last_total']), 'month' => $ml(\App\Models\PayrollRun::monthName($nextMonth))]) : __('أول ترحيل: تُسجَّل الخدمة السابقة أرصدةً افتتاحية')" />
        <x-stat :label="__('مخالصات مصروفة')" :value="$stats['paid']" money :hint="__(':count مخالصة', ['count' => $settlements->where('status', 'paid')->count()])" />
    </div>

    <div class="card mb-6 overflow-x-auto !p-0">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 p-4 dark:border-slate-800">
            <h2 class="font-bold">{{ __('الموظفين') }}</h2>
            <p class="text-xs text-slate-500">{{ __('نصف أجر شهر عن كل سنة من أول 5 سنوات، وأجر شهر عن كل سنة بعدها، على الأجر الفعلي (الأساسي + البدلات).') }}</p>
        </div>
        <table class="table">
            <thead><tr><th>{{ __('الموظف') }}</th><th>{{ __('الخدمة') }}</th><th class="text-end">{{ __('الأجر الفعلي') }}</th><th class="text-end">{{ __('المكافأة اليوم') }}</th><th class="text-end">{{ __('بالاستقالة') }}</th><th class="text-end">{{ __('رصيد المخصص') }}</th><th class="text-end">{{ __('إجراء') }}</th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                @php $e = $r['e']; $days = $e->serviceDays(); @endphp
                <tr>
                    <td class="min-w-44"><a href="{{ route('hr.employees.show', $e) }}" data-peek="{{ route('hr.employees.show', $e) }}" class="font-medium hover:underline">{{ $e->name }}</a><div class="text-xs text-slate-500">{{ $e->code }} · {{ $e->branch?->name }}@if ($e->department) / {{ $e->department->name }}@endif</div></td>
                    <td class="whitespace-nowrap text-sm">{{ __(':years سنة :months شهر', ['years' => intdiv($days, 365), 'months' => intdiv($days % 365, 30)]) }}<div class="text-xs text-slate-500">{{ __('من') }} {{ $ltr($e->hire_date) }}</div></td>
                    <td class="whitespace-nowrap text-end tabular-nums">{{ $fmt($e->gross()) }}</td>
                    @if ($r['settled'])
                        <td colspan="3" class="text-sm text-slate-500">{{ __('انتهت خدمته') }} {{ $ltr($r['settled']->end_date) }} — {{ __($r['settled']->reasonLabel()) }}</td>
                        <td class="whitespace-nowrap text-end text-sm"><a href="{{ route('hr.eos.voucher', $r['settled']) }}" class="hover:underline" dir="ltr">{{ $r['settled']->number }}</a></td>
                    @elseif ($r['excluded'])
                        <td colspan="3" class="text-sm text-slate-500">{{ __(Employee::EMPLOYMENT_TYPES[$e->employment_type]) }} — {{ __('بدون مكافأة') }}</td>
                        <td></td>
                    @else
                        <td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ $fmt($r['now']['full']) }}</td>
                        <td class="whitespace-nowrap text-end tabular-nums text-slate-500">{{ $fmt($r['resign']) }}</td>
                        <td class="whitespace-nowrap text-end tabular-nums">{{ $fmt($r['balance']) }}</td>
                        <td class="whitespace-nowrap text-end text-sm">
                            <button type="button" class="text-slate-700 hover:underline dark:text-slate-200" onclick='eosOpen({{ $e->id }}, @json($e->name), "{{ route('hr.eos.settle', $e->public_id) }}", "{{ route('hr.eos.quote', $e->public_id) }}")'>{{ __('مخالصة') }}</button>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="7" class="py-10 text-center text-slate-500">{{ __('لا يوجد موظفون.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <div class="card overflow-x-auto !p-0">
            <h2 class="border-b border-slate-200 p-4 font-bold dark:border-slate-800">{{ __('المخالصات النهائية') }}</h2>
            <table class="table">
                <thead><tr><th>{{ __('المخالصة') }}</th><th>{{ __('الموظف') }}</th><th class="text-end">{{ __('المكافأة') }}</th><th class="text-end">{{ __('الصافي') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @forelse ($settlements as $s)
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ route('hr.eos.voucher', $s) }}" class="font-semibold hover:underline" dir="ltr">{{ $s->number }}</a><div class="text-xs text-slate-500">{{ $ltr($s->end_date) }}</div></td>
                        <td class="min-w-36">{{ $s->employee->name }}<div class="text-xs text-slate-500">{{ __($s->reasonLabel()) }}</div></td>
                        <td class="whitespace-nowrap text-end tabular-nums">{{ $fmt($s->award) }}</td>
                        <td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ $fmt($s->net) }}<div class="text-xs font-normal text-slate-500">{{ $s->account?->name ?? '—' }}</div></td>
                        <td><span class="{{ $s->statusBadge() }}">{{ __(EosSettlement::STATUSES[$s->status]) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-slate-500">{{ __('لا توجد مخالصات.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="card overflow-x-auto !p-0">
            <h2 class="border-b border-slate-200 p-4 font-bold dark:border-slate-800">{{ __('ترحيلات المخصص الشهرية') }}</h2>
            <table class="table">
                <thead><tr><th>{{ __('الشهر') }}</th><th class="text-end">{{ __('مصروف الشهر') }}</th><th class="text-end">{{ __('افتتاحي') }}</th><th>{{ __('بواسطة') }}</th><th class="text-end"></th></tr></thead>
                <tbody>
                @forelse ($runs as $run)
                    <tr>
                        <td class="whitespace-nowrap"><div class="font-medium">{{ $ml($run->monthLabel()) }}</div>@if ($run->entry)@can('accounting')<a href="{{ route('accounting.entries.show', $run->entry) }}" class="text-xs text-slate-500 hover:underline" dir="ltr">{{ $run->entry->number }}</a>@else<bdi class="text-xs text-slate-500" dir="ltr">{{ $run->entry->number }}</bdi>@endcan @endif</td>
                        <td class="whitespace-nowrap text-end tabular-nums">{!! \App\Support\Money::show($run->total) !!}</td>
                        <td class="whitespace-nowrap text-end tabular-nums text-slate-500">{{ (float) $run->opening ? $fmt($run->opening) : '—' }}</td>
                        <td class="text-sm text-slate-500">{{ $run->user?->name }}</td>
                        <td class="whitespace-nowrap text-end text-sm">
                            @if ($canDelete && $canDelete->is($run))
                                <form method="POST" action="{{ route('hr.eos.runs.destroy', $run) }}" onsubmit="return confirm(@js(__('حذف ترحيل :month وقيده؟', ['month' => $ml($run->monthLabel())])))">@csrf @method('DELETE')<button class="act act-danger" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><x-icon name="trash" class="size-4" /></button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-slate-500">{{ __('لم يُرحّل المخصص بعد. اختر الشهر من الأعلى واضغط «ترحيل».') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <x-form-dialog id="dlg-eos" :label="__('مخالصة نهائية')" :action="'#'" wide>
        <div class="sm:col-span-2"><label class="label">{{ __('الموظف') }}</label><div id="eos-name" class="input bg-slate-50 dark:bg-slate-800"></div></div>
        <div><label class="label" for="eos-end">{{ __('آخر يوم عمل') }}</label><input id="eos-end" name="end_date" type="date" value="{{ $tzNow->toDateString() }}" class="input" required onchange="eosQuote()"></div>
        <div><label class="label" for="eos-reason">{{ __('سبب انتهاء الخدمة') }}</label><select id="eos-reason" name="reason" class="input" required onchange="eosQuote()">@foreach (EosSettlement::REASONS as $k => [$l])<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="eos-leave">{{ __('أيام إجازة غير مستخدمة') }}</label><input id="eos-leave" name="leave_days" type="number" step="0.5" min="0" max="365" class="input" dir="ltr" oninput="eosQuote()"></div>
        <div><label class="label" for="eos-dues">{{ __('مستحقات أخرى') }}</label><input id="eos-dues" name="other_dues" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('راتب أيام، عمولات…') }}" oninput="eosQuote()"></div>
        <div><label class="label" for="eos-ded">{{ __('استقطاعات أخرى') }}</label><input id="eos-ded" name="other_deductions" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('عهد، أضرار…') }}" oninput="eosQuote()"></div>
        <div><label class="label" for="eos-acc">{{ __('تُصرف من حساب') }}</label><select id="eos-acc" name="financial_account_id" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }} — {{ __(\App\Models\FinancialAccount::LABELS[$a->type] ?? $a->type) }} ({{ $fmt($a->balance) }})</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label" for="eos-notes">{{ __('ملاحظات') }}</label><input id="eos-notes" name="notes" maxlength="255" class="input" placeholder="{{ __('اختياري') }}"></div>
        <div id="eos-preview" class="rounded-xl border border-slate-200 p-3 text-sm sm:col-span-2 dark:border-slate-700"><span class="text-slate-500">…</span></div>
    </x-form-dialog>

    <script>
        let eosUrl = null, eosTimer = null;
        function eosOpen(id, name, action, quote) {
            openForm('dlg-eos');
            const f = document.querySelector('#dlg-eos form');
            f.action = action;
            document.querySelector('#dlg-eos [data-title]').textContent = __('مخالصة نهائية');
            document.getElementById('eos-name').textContent = name;
            eosUrl = quote;
            document.getElementById('eos-leave').value = '';
            eosQuote();
        }
        function eosQuote() {
            clearTimeout(eosTimer);
            eosTimer = setTimeout(async () => {
                const f = document.querySelector('#dlg-eos form'), p = new URLSearchParams();
                ['end_date', 'reason', 'leave_days', 'other_dues', 'other_deductions'].forEach(k => f.elements[k].value !== '' && p.set(k, f.elements[k].value));
                const box = document.getElementById('eos-preview');
                const res = await fetch(eosUrl + '?' + p, {headers: {Accept: 'application/json'}});
                if (!res.ok) { const j = await res.json().catch(() => ({})); box.innerHTML = '<span class="text-rose-600">' + (Object.values(j.errors || {})[0] || __('تعذّر الحساب')) + '</span>'; return; }
                const q = await res.json(), n = v => (+v).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                if (f.elements.leave_days.value === '') f.elements.leave_days.placeholder = q.leave_balance + ' ' + __('(الرصيد)');
                const ratio = q.ratio >= 0.999 ? __('كاملة') : q.ratio <= 0 ? __('لا شيء') : (q.ratio < 0.5 ? __('الثلث') : __('الثلثان'));
                const row = (l, v, cls = '') => '<div class="flex justify-between gap-3 py-0.5 ' + cls + '"><span>' + l + '</span><span class="tabular-nums">' + v.split(' · ').map(x => '<bdi dir="ltr">' + x + '</bdi>').join(' · ') + '</span></div>';
                box.innerHTML = '<div class="flex justify-between gap-3 py-0.5 text-slate-500"><span>' + __('مدة الخدمة') + '</span><span class="tabular-nums">' + __(':years سنة (:days يوم)').replace(':years', q.years).replace(':days', q.service_days) + '</span></div>'
                    + row(__('المكافأة الكاملة على أجر :wage').replace(':wage', n(q.wage)), n(q.full_award), 'text-slate-500')
                    + row(__('المكافأة المستحقة (:ratio)').replace(':ratio', ratio), n(q.award))
                    + row(__('بدل :days يوم إجازة').replace(':days', q.leave_days), n(q.leave_amount))
                    + (+q.other_dues ? row(__('مستحقات أخرى'), n(q.other_dues)) : '')
                    + (+q.advance_deduction ? row(__('سلف قائمة تُخصم'), '-' + n(q.advance_deduction), 'text-rose-600') : '')
                    + (+q.other_deductions ? row(__('استقطاعات أخرى'), '-' + n(q.other_deductions), 'text-rose-600') : '')
                    + row(__('الصافي المستحق للموظف'), n(q.net), 'mt-1 border-t border-slate-200 pt-1 text-base font-bold dark:border-slate-700')
                    + row(__('رصيد المخصص (يُقفل) · فرقه على المصروف'), n(q.provision) + (Math.abs(q.award - q.provision) >= 0.01 ? ' · ' + n(q.award - q.provision) : ''), 'text-xs text-slate-500');
                f.elements.financial_account_id.required = q.net > 0;
            }, 200);
        }
    </script>
</x-layouts.app>
