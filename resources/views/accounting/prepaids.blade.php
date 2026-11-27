@php
    use App\Models\CashMovement;
    use App\Models\PrepaidExpense;
    $fmt = fn ($v) => number_format((float) $v, 2);
    $thisMonth = now(config('app.display_timezone'))->format('Y-m');
@endphp
<x-layouts.app title="المصروفات المدفوعة مقدماً" subtitle="إيجار سنوي، تأمين، اشتراكات وتراخيص: تُدفع مرة وتُوزّع على أشهرها بالتساوي — كل شهر قيد إطفاء تلقائي على حساب المصروف وقسمه">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-prepaid', {start_month: '{{ $thisMonth }}', months: 12}); ppPlan()">+ مصروف مقدم</button>
    </x-slot:actions>
    @include('accounting._tabs')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="رصيد المصروفات المقدمة (1150)" :value="$summary['balance']" money hint="الجزء اللي ما استُهلك بعد" />
        <x-stat label="إطفاء هذا الشهر" :value="$summary['month']" money />
        <x-stat label="قيد الإطفاء" :value="$summary['active']" />
        <x-stat label="تنتهي خلال شهرين" :value="$summary['ending']" :tone="$summary['ending'] ? 'warn' : null" hint="جهّز التجديد (إيجار، تأمين…)" />
    </div>

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
        <div><label class="label !text-xs" for="pp-st">الحالة</label><select id="pp-st" name="status" class="input !w-40">@foreach (['active' => 'قيد الإطفاء', 'completed' => 'مكتملة', 'closed' => 'منتهية مبكراً', 'all' => 'الكل'] as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach</select></div>
        <button class="btn btn-primary">عرض</button>
    </form>

    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th>المصروف</th><th>النوع</th><th>مركز التكلفة</th><th>الفترة</th><th class="text-end">المبلغ</th><th class="text-end">شهرياً</th><th class="text-end">المُطفأ</th><th class="text-end">المتبقي</th><th class="min-w-32">التقدم</th><th>الحالة</th></tr></thead>
            <tbody>
            @forelse ($list as $p)
                @php $pct = (float) $p->amount > 0 ? min(100, round((float) $p->amortized_amount / (float) $p->amount * 100)) : 0; @endphp
                <tr>
                    <td class="min-w-48"><a href="{{ route('accounting.prepaids.show', $p) }}" class="font-semibold hover:underline">{{ $p->description }}</a><div class="text-xs text-slate-500"><bdi dir="ltr">{{ $p->number }}</bdi>@if ($p->party) · {{ $p->party->name }}@endif</div></td>
                    <td class="whitespace-nowrap text-sm">{{ $p->typeLabel() }}</td>
                    <td class="text-sm">{{ $p->department?->name ?? '—' }}<div class="text-xs text-slate-500">{{ $p->branch->name }}</div></td>
                    <td class="whitespace-nowrap text-sm"><bdi dir="ltr">{{ $p->start_month }}</bdi> إلى <bdi dir="ltr">{{ $p->endMonth() }}</bdi><div class="text-xs text-slate-500">{{ $p->months }} شهر</div></td>
                    <td class="text-end font-semibold tabular-nums">{{ $fmt($p->amount) }}</td>
                    <td class="text-end tabular-nums text-slate-500">{{ $fmt($p->installment(0)) }}</td>
                    <td class="text-end tabular-nums">{{ $fmt($p->amortized_amount) }}</td>
                    <td class="text-end font-bold tabular-nums">{{ $fmt($p->remaining()) }}</td>
                    <td><div class="flex items-center gap-2"><div class="h-1.5 flex-1 rounded-full bg-slate-200 dark:bg-slate-700"><div class="h-1.5 rounded-full bg-slate-900 dark:bg-white" style="width: {{ $pct }}%"></div></div><span class="text-xs tabular-nums text-slate-500">{{ $pct }}%</span></div></td>
                    <td><span class="{{ PrepaidExpense::TONES[$p->status] }}">{{ PrepaidExpense::STATUSES[$p->status] }}</span></td>
                </tr>
            @empty
                <tr><td colspan="10" class="py-8 text-center text-slate-500">لا توجد مصروفات مقدمة.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $list->links() }}</div>
    </div>

    <x-form-dialog id="dlg-prepaid" label="مصروف مدفوع مقدماً" :action="route('accounting.prepaids.store')" wide>
        <div class="sm:col-span-2"><label class="label" for="pp-desc">البيان</label><input id="pp-desc" name="description" class="input" maxlength="255" required placeholder="مثال: إيجار معرض العليا — عقد 2027" value="{{ old('description') }}"></div>
        <div><label class="label" for="pp-type">نوع المصروف</label><select id="pp-type" name="expense_type" class="input">@foreach (CashMovement::EXPENSE_TYPES as $k => $l)<option value="{{ $k }}" @selected(old('expense_type', 'rent') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="label" for="pp-dept">القسم</label><select id="pp-dept" name="department_id" class="input"><option value="">قسم الصندوق (افتراضي)</option>@foreach ($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id') == $d->id)>{{ $d->branch->code }} · {{ $d->name }}</option>@endforeach</select></div>
        <div><label class="label" for="pp-amount">المبلغ المدفوع</label><input id="pp-amount" name="amount" type="number" step="0.01" min="0.01" class="input text-lg" required dir="ltr" oninput="ppPlan()" value="{{ old('amount') }}"></div>
        <div><label class="label" for="pp-party">المستفيد (مؤجر/مورد)</label><select id="pp-party" name="party_id" class="input" data-picker="supplier"><option value="">—</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('party_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        <div><label class="label" for="pp-start">يبدأ من شهر</label><input id="pp-start" name="start_month" type="month" class="input" required dir="ltr" oninput="ppPlan()" value="{{ old('start_month') }}"></div>
        <div><label class="label" for="pp-months">عدد الأشهر</label><input id="pp-months" name="months" type="number" min="2" max="120" class="input" required dir="ltr" oninput="ppPlan()" value="{{ old('months') }}"></div>
        @include('partials.pay-fields', ['prefix' => 'pp'])
        <div id="ppPlan" class="rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800 sm:col-span-2"></div>
    </x-form-dialog>
    <script>
        function ppPlan() {
            const f = document.querySelector('#dlg-prepaid form'), a = +f.amount.value || 0, n = +f.months.value || 0, s = f.start_month.value;
            const box = document.getElementById('ppPlan');
            if (!a || n < 2 || !s) { box.textContent = 'اكتب المبلغ وعدد الأشهر وشهر البداية لعرض خطة الإطفاء.'; return; }
            const [y, m] = s.split('-').map(Number), end = new Date(y, m - 1 + n - 1, 1);
            const per = Math.floor(a / n * 100) / 100, last = (a - per * (n - 1)).toFixed(2);
            const due = Math.max(0, Math.min(n, (new Date().getFullYear() - y) * 12 + new Date().getMonth() - (m - 1) + 1));
            box.innerHTML = '';
            [['القسط الشهري', per.toFixed(2) + (last !== per.toFixed(2) ? ' (الأخير ' + last + ')' : '')], ['آخر شهر', end.getFullYear() + '-' + String(end.getMonth() + 1).padStart(2, '0')], ['يُطفأ الآن (أشهر مستحقة)', due + ' شهر']].forEach(([l, v]) => {
                const d = document.createElement('div'); d.className = 'flex justify-between gap-3';
                d.innerHTML = '<span class="text-slate-500"></span><bdi dir="ltr" class="font-semibold tabular-nums"></bdi>';
                d.firstChild.textContent = l; d.lastChild.textContent = v; box.append(d);
            });
        }
        @if ($errors->any() && old('amount') !== null) addEventListener('DOMContentLoaded', () => { document.getElementById('dlg-prepaid').showModal(); ppPlan(); }); @endif
    </script>
</x-layouts.app>
