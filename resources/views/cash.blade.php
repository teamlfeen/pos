<x-layouts.app :title="__('حركة الصندوق')" :subtitle="__('كل ما دخل وخرج بالنقد والشبكة والتحويل، والحساب الذي قُيِّد عليه')">
    @php
        $methods = \App\Models\CashMovement::METHODS;
        $categories = \App\Models\CashMovement::CATEGORIES;
        $m = fn ($v) => number_format((float) $v, 2);
    @endphp
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-new').showModal()">{{ __('+ حركة يدوية') }}</button></x-slot:actions>

    {{-- النقد الآن ومعادلة اليوم --}}
    <div class="card mb-6 !p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 text-sm text-slate-500">{{ request('cash_register_id') ? __('النقد في الصندوق الآن') : __('النقد في الصناديق الآن') }} <span class="inline-flex items-center gap-1 rounded-full border border-slate-200 px-2 py-0.5 text-[11px] font-semibold dark:border-slate-700"><span class="size-1.5 rounded-full bg-emerald-500"></span> {{ __('مباشر') }}</span></div>
                <div class="mt-1 text-4xl font-extrabold tabular-nums sm:text-5xl" dir="ltr">{{ $m($cash['now']) }}</div>
                @php $chg = $cash['in'] - $cash['out']; @endphp
                <div @class(['mt-2 inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold', 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' => $chg >= 0, 'bg-rose-50 text-rose-700 dark:bg-rose-950 dark:text-rose-300' => $chg < 0])><span dir="ltr">{{ ($chg >= 0 ? '+' : '').$m($chg) }}</span>&nbsp;{{ __('منذ بداية اليوم') }}</div>
            </div>
        </div>
        <div class="mt-5 flex flex-wrap items-center gap-3 rounded-2xl border border-slate-200 p-4 text-sm dark:border-slate-800">
            <div><div class="text-xs text-slate-500">{{ __('أول اليوم') }}</div><div class="font-bold tabular-nums">{{ $m($cash['open']) }}</div></div>
            <span class="text-slate-400">+</span>
            <div><div class="text-xs text-slate-500">{{ __('الداخل نقدًا') }}</div><div class="font-bold tabular-nums text-emerald-600">{{ $m($cash['in']) }}</div></div>
            <span class="text-slate-400">−</span>
            <div><div class="text-xs text-slate-500">{{ __('الخارج نقدًا') }}</div><div class="font-bold tabular-nums text-rose-600">{{ $m($cash['out']) }}</div></div>
            <span class="text-slate-400">=</span>
            <div class="rounded-xl bg-slate-100 px-3 py-1.5 dark:bg-slate-800"><div class="text-xs text-slate-500">{{ __('الآن') }}</div><div class="font-extrabold tabular-nums">{{ $m($cash['now']) }}</div></div>
        </div>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        @foreach ($methods as $key => $label)
            @php $s = $summary[$key] ?? ['in' => 0, 'out' => 0]; @endphp
            <div class="card">
                <div class="text-sm text-slate-500">{{ __($label) }}</div>
                <div class="mt-2 flex justify-between text-sm"><span>{{ __('داخل') }}</span><span class="font-semibold text-emerald-600 tabular-nums">{{ number_format($s['in'], 2) }}</span></div>
                <div class="flex justify-between text-sm"><span>{{ __('خارج') }}</span><span class="font-semibold text-rose-600 tabular-nums">{{ number_format($s['out'], 2) }}</span></div>
                <div class="mt-1 flex justify-between border-t border-slate-100 pt-1 font-bold dark:border-slate-800"><span>{{ __('الصافي') }}</span><span class="tabular-nums">{{ number_format($s['in'] - $s['out'], 2) }}</span></div>
            </div>
        @endforeach
    </div>

    <div>
        <div>
            <form method="GET" class="card mb-4 grid gap-3 sm:grid-cols-4">
                <select name="cash_register_id" class="input">
                    <option value="">{{ __('كل الصناديق') }}</option>
                    @foreach ($registers as $r)
                        <option value="{{ $r->id }}" @selected(($filters['cash_register_id'] ?? '') == $r->id)>{{ $r->branch->code }} · {{ $r->name }}</option>
                    @endforeach
                </select>
                <select name="method" class="input">
                    <option value="">{{ __('كل الطرق') }}</option>
                    @foreach ($methods as $k => $l)<option value="{{ $k }}" @selected(($filters['method'] ?? '') === $k)>{{ __($l) }}</option>@endforeach
                </select>
                <select name="department_id" class="input">
                    <option value="">{{ __('كل الأقسام') }}</option>
                    @foreach ($departments as $d)<option value="{{ $d->id }}" @selected(($filters['department_id'] ?? '') == $d->id)>{{ $d->branch->code }} · {{ $d->name }}</option>@endforeach
                </select>
                <select name="category" class="input">
                    <option value="">{{ __('كل الأنواع') }}</option>
                    @foreach ($categories as $k => $l)<option value="{{ $k }}" @selected(($filters['category'] ?? '') === $k)>{{ __($l) }}</option>@endforeach
                </select>
                <select name="direction" class="input">
                    <option value="">{{ __('داخل وخارج') }}</option>
                    <option value="in" @selected(($filters['direction'] ?? '') === 'in')>{{ __('داخل') }}</option>
                    <option value="out" @selected(($filters['direction'] ?? '') === 'out')>{{ __('خارج') }}</option>
                </select>
                <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="input" title="{{ __('من') }}">
                <div class="flex gap-2">
                    <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="input" title="{{ __('إلى') }}">
                    <button class="btn btn-primary">{{ __('تصفية') }}</button>
                </div>
            </form>

            <div class="card overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الصندوق') }}</th><th>{{ __('النوع') }}</th><th>{{ __('الطريقة') }}</th><th>{{ __('الحساب') }}</th><th>{{ __('المرجع') }}</th><th>{{ __('المستخدم') }}</th><th class="text-end">{{ __('المبلغ') }}</th></tr></thead>
                    <tbody>
                    @forelse ($movements as $m)
                        <tr>
                            <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $m->created_at->format('Y-m-d H:i') }}</td>
                            <td>{{ $m->cashRegister?->name ?? '—' }}</td>
                            <td>{{ __($categories[$m->category] ?? $m->category) }}@if ($m->expense_type) · {{ __((App\Models\CashMovement::EXPENSE_TYPES + App\Models\CashMovement::INCOME_TYPES)[$m->expense_type] ?? '') }}@endif
                                @if ($m->budget_overrun)<span class="badge badge-warn" title="{{ __('سُجّل رغم تجاوز الموازنة') }}">{{ __('تجاوز الموازنة') }} {{ number_format($m->budget_overrun, 2) }}</span>@endif<div class="text-xs text-slate-500">{{ $m->description }}</div></td>
                            <td>{{ __(\App\Models\CashMovement::VOUCHER_METHODS[$m->method] ?? $m->method) }}@if ($m->terminal)<div class="text-xs text-slate-500" dir="ltr">TID {{ $m->terminal->terminal_id }}</div>@endif</td>
                            <td class="text-slate-500">{{ $m->financialAccount->name }}</td>
                            <td dir="ltr" class="text-slate-500">{{ $m->reference }}</td>
                            <td>{{ $m->user->name }}</td>
                            <td @class(['text-end font-semibold tabular-nums whitespace-nowrap', 'text-emerald-600' => $m->direction === 'in', 'text-rose-600' => $m->direction === 'out'])>
                                {{ $m->direction === 'in' ? '+' : '−' }}{{ number_format($m->amount, 2) }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-6 text-center text-slate-500">{{ __('لا توجد حركات.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
                <div class="mt-4">{{ $movements->links() }}</div>
            </div>
        </div>

        <dialog id="dlg-new" class="m-auto w-full max-w-xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ route('cash.store') }}" class="space-y-3 p-6 max-h-[90vh] overflow-y-auto">
            <button type="button" class="float-left text-slate-400 hover:text-slate-900 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            @csrf
            <h2 class="font-bold">{{ __('تسجيل حركة يدوية') }}</h2>
            @if ($errors->any())
                <div class="rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
            @endif
            <div>
                <label class="label">{{ __('الصندوق') }}</label>
                <select name="cash_register_id" class="input" required>
                    @foreach ($registers as $r)<option value="{{ $r->id }}" data-branch="{{ $r->branch_id }}" data-department="{{ $r->department_id }}" @selected(old('cash_register_id') == $r->id)>{{ $r->branch->name }} · {{ $r->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="label">{{ __('القسم') }}</label>
                <select name="department_id" class="input" id="deptSel">
                    <option value="">{{ __('قسم الصندوق (افتراضي)') }}</option>
                    @foreach ($departments as $d)<option value="{{ $d->id }}" data-branch="{{ $d->branch_id }}" @selected(old('department_id') == $d->id)>{{ $d->name }}</option>@endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="label">{{ __('الاتجاه') }}</label>
                    <select name="direction" class="input"><option value="in">{{ __('داخل') }}</option><option value="out" @selected(old('direction') === 'out')>{{ __('خارج') }}</option></select>
                </div>
                <div>
                    <label class="label">{{ __('النوع') }}</label>
                    <select name="category" class="input" id="catSel">
                        @foreach (['expense', 'income', 'deposit', 'withdrawal'] as $c)<option value="{{ $c }}" @selected(old('category') === $c)>{{ __($categories[$c]) }}</option>@endforeach
                    </select>
                </div>
            </div>
            <div data-cat="expense">
                <label class="label">{{ __('نوع المصروف') }}</label>
                <select name="expense_type" class="input">@foreach (App\Models\CashMovement::EXPENSE_TYPES as $k => $l)<option value="{{ $k }}" @selected(old('expense_type') === $k)>{{ __($l) }}</option>@endforeach</select>
            </div>
            <div data-cat="income">
                <label class="label">{{ __('نوع الدخل') }}</label>
                <select name="expense_type" class="input">@foreach (App\Models\CashMovement::INCOME_TYPES as $k => $l)<option value="{{ $k }}" @selected(old('expense_type') === $k)>{{ __($l) }}</option>@endforeach</select>
            </div>
            <div>
                <label class="label">{{ __('الطريقة') }}</label>
                <select name="method" class="input" id="method">
                    @foreach ($methods as $k => $l)<option value="{{ $k }}" @selected(old('method') === $k)>{{ __($l) }}</option>@endforeach
                </select>
            </div>
            <div data-for="card">
                <label class="label">{{ __('جهاز الشبكة') }}</label>
                <select name="payment_terminal_id" class="input">
                    <option value="">—</option>
                    @foreach ($terminals as $t)<option value="{{ $t->id }}" @selected(old('payment_terminal_id') == $t->id)>{{ $t->name }} · TID {{ $t->terminal_id }}</option>@endforeach
                </select>
            </div>
            <div data-for="transfer">
                <label class="label">{{ __('الحساب') }}</label>
                <select name="financial_account_id" class="input">
                    <option value="">—</option>
                    @foreach ($accounts->whereIn('type', \App\Models\FinancialAccount::TRANSFER_TYPES) as $a)<option value="{{ $a->id }}" @selected(old('financial_account_id') == $a->id)>{{ $a->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="label">{{ __('المبلغ') }}</label>
                <input name="amount" type="number" step="0.01" min="0.01" value="{{ old('amount') }}" class="input" required dir="ltr">
            </div>
            <div>
                <label class="label">{{ __('رقم المرجع / التحويل') }}</label>
                <input name="reference" value="{{ old('reference') }}" class="input" dir="ltr">
            </div>
            <div>
                <label class="label">{{ __('البيان') }}</label>
                <input name="description" value="{{ old('description') }}" class="input">
            </div>
            {{-- رقابة الموازنة: تظهر لو المصروف يتجاوز موازنة الشهر المعتمدة لقسمه/فرعه --}}
            <div id="budgetBox" hidden class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
                <div class="font-semibold" id="budgetTitle"></div>
                <div id="budgetRows" class="mt-2 space-y-2"></div>
                <label id="budgetConfirm" hidden class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="budget_confirm" value="1"> {{ __('أؤكد تسجيل المصروف رغم تجاوز الموازنة') }}</label>
            </div>
            <button class="btn btn-primary w-full">{{ __('حفظ الحركة') }}</button>
        </form>
        </dialog>
        @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-new').showModal())</script>@endif
    </div>

    <script>
        window.__ ??= s => (window.I18N && window.I18N[s]) || s; // app.js (module) يُحمَّل بعد هذا السكربت
        // إظهار حقل الجهاز للشبكة فقط، وحقل الحساب للتحويل فقط
        const method = document.getElementById('method');
        const sync = () => document.querySelectorAll('[data-for]').forEach(el => el.hidden = el.dataset.for !== method.value);
        method.addEventListener('change', sync);
        sync();
        // نوع المصروف/الدخل حسب الفئة (الحقل المخفي يتعطّل عشان ما ينرسل)، والأقسام حسب فرع الصندوق
        const cat = document.getElementById('catSel'), reg = cat.form.querySelector('[name=cash_register_id]'), dept = document.getElementById('deptSel');
        const syncCat = () => document.querySelectorAll('[data-cat]').forEach(el => { el.hidden = el.dataset.cat !== cat.value; el.querySelector('select').disabled = el.hidden; });
        const syncDept = () => {
            const b = reg.selectedOptions[0]?.dataset.branch;
            [...dept.options].forEach(o => { if (o.value) o.hidden = o.dataset.branch !== b; });
            if (dept.selectedOptions[0]?.hidden) dept.value = '';
        };
        cat.addEventListener('change', syncCat); reg.addEventListener('change', syncDept);
        syncCat(); syncDept();

        // فحص الموازنة أثناء الكتابة (للمصروف فقط)
        const form = cat.form, box = document.getElementById('budgetBox'), fmt = v => Number(v).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        let timer, seq = 0;
        const checkBudget = () => {
            clearTimeout(timer);
            timer = setTimeout(async () => {
                const amount = parseFloat(form.amount.value) || 0;
                const type = form.querySelector('[data-cat=expense] select').value;
                if (cat.value !== 'expense' || amount <= 0) { box.hidden = true; return; }
                const q = new URLSearchParams({cash_register_id: reg.value, expense_type: type, department_id: dept.value, amount});
                const my = ++seq;
                const r = await fetch(@js(route('cash.budget-check', [], false)) + '?' + q, {headers: {Accept: 'application/json'}}).then(r => r.ok ? r.json() : null).catch(() => null);
                if (my !== seq || !r) return;
                box.hidden = !r.items.length;
                if (!r.items.length) return;
                const block = r.items.some(i => i.control === 'block');
                document.getElementById('budgetTitle').textContent = block
                    ? (r.can_override ? '⛔ ' + __('المصروف يتجاوز الموازنة والموازنة تمنع التجاوز — يلزم تأكيدك') : '⛔ ' + __('المصروف يتجاوز الموازنة ولن يُحفظ — اطلب من المحاسب تسجيله'))
                    : '⚠️ ' + __('المصروف يتجاوز موازنة هذا الشهر (يُحفظ مع تنبيه)');
                const rows = document.getElementById('budgetRows');
                rows.replaceChildren(...r.items.map(i => {
                    const d = document.createElement('div');
                    d.className = 'rounded-lg bg-white/70 p-2 dark:bg-black/20';
                    d.innerHTML = '<div class="font-medium"></div><div class="mt-1 grid grid-cols-2 gap-x-3 text-xs sm:grid-cols-4"></div>';
                    d.firstChild.textContent = i.account + ' — ' + i.center;
                    [[__('موازنة الشهر'), i.limit], [__('المصروف قبل'), i.spent], [__('بعد التسجيل'), i.after], [__('التجاوز'), i.over]].forEach(([l, v]) => {
                        const c = document.createElement('div');
                        c.innerHTML = '<span class="text-amber-700 dark:text-amber-300"></span> <bdi dir="ltr" class="font-semibold tabular-nums"></bdi>';
                        c.firstChild.textContent = l; c.lastChild.textContent = fmt(v);
                        d.lastChild.append(c);
                    });
                    return d;
                }));
                document.getElementById('budgetConfirm').hidden = !(block && r.can_override);
            }, 300);
        };
        ['input', 'change'].forEach(e => form.addEventListener(e, checkBudget));
        checkBudget();
    </script>
</x-layouts.app>
