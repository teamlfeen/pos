@php
    use App\Payments\Terminals\TerminalManager;
    $printers = ['thermal58' => 'حراري 58mm', 'thermal80' => 'حراري 80mm', 'a4' => 'A4'];
    $cashAccounts = $accounts->where('type', 'cash');
    $canOwner = auth()->user()->isOwner();
@endphp
<x-layouts.app title="الصناديق وأجهزة الشبكة والحسابات">
    {{-- الحسابات المالية: كل حركة داخل/طالع تنزل على حساب --}}
    <section class="mb-8">
        <div class="mb-3 flex items-center justify-between">
            <h2 class="text-lg font-bold">الحسابات المالية</h2>
            @if ($canOwner)<button type="button" class="btn btn-primary" onclick="openForm('dlg-account')">+ حساب</button>@endif
        </div>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($accounts as $a)
                <div class="card">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-bold">{{ $a->name }}</div>
                            <div class="text-xs text-slate-500">{{ \App\Models\FinancialAccount::TYPES[$a->type] }}@if ($a->branch) · {{ $a->branch->name }}@endif @unless ($a->is_active)· موقوف@endunless</div>
                        </div>
                        @if ($canOwner)<button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-account", {{ json_encode($a->only(["type", "name", "bank_name", "iban", "account_number", "branch_id", "is_active"])) }}, "{{ route('manage.update', ['account', $a->id]) }}")'>تعديل</button>@endif
                    </div>
                    <div class="mt-3 text-2xl font-bold tabular-nums">{{ number_format((float) $a->balance, 2) }}</div>
                    @if ($a->iban)<div class="mt-1 text-xs text-slate-500" dir="ltr">{{ $a->iban }}</div>@endif
                </div>
            @endforeach
        </div>
    </section>

    @foreach ($branches as $branch)
        <section class="mb-10">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-bold">{{ $branch->name }}</h2>
                <div class="flex gap-2">
                    <button type="button" class="btn btn-ghost" onclick='openForm("dlg-register", {branch_id: {{ $branch->id }}, printer_type: "thermal80", is_active: 1})'>+ صندوق</button>
                    <button type="button" class="btn btn-ghost" onclick='openForm("dlg-terminal", {branch_id: {{ $branch->id }}, integration: "manual", is_active: 1})'>+ جهاز شبكة</button>
                </div>
            </div>

            <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($branch->cashRegisters as $register)
                    <div class="card">
                        <div class="flex items-center justify-between">
                            <div class="font-bold">{{ $register->name }} <span class="text-xs font-normal text-slate-500">{{ $register->code }}</span></div>
                            <div class="flex items-center gap-2">
                                @if ($register->openSession)
                                    <span class="badge bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">وردية مفتوحة</span>
                                @else
                                    <span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">مغلق</span>
                                @endif
                                <button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-register", {{ json_encode($register->only(["branch_id", "department_id", "location_id", "cash_account_id", "code", "name", "printer_type", "is_active"])) }}, "{{ route('manage.update', ['register', $register->id]) }}")'>تعديل</button>
                            </div>
                        </div>
                        <dl class="mt-3 grid grid-cols-2 gap-y-1 text-sm">
                            <dt class="text-slate-500">يبيع من</dt><dd>{{ $register->location?->name }}</dd>
                            <dt class="text-slate-500">حساب النقدية</dt><dd>{{ $register->cashAccount->name }}</dd>
                            <dt class="text-slate-500">الطابعة</dt><dd>{{ $printers[$register->printer_type] ?? $register->printer_type }}</dd>
                            @if ($register->openSession)
                                <dt class="text-slate-500">فتحها</dt><dd>{{ $register->openSession->opener->name }} · {{ $register->openSession->opened_at->format('H:i') }}</dd>
                                <dt class="text-slate-500">رصيد الفتح</dt><dd class="tabular-nums">{{ number_format($register->openSession->opening_cash, 2) }}</dd>
                            @endif
                        </dl>
                    </div>
                @endforeach
            </div>

            <div class="card overflow-x-auto">
                <h3 class="mb-3 font-bold">أجهزة الشبكة</h3>
                <table class="table">
                    <thead><tr><th>الجهاز</th><th>رقم الجهاز (TID)</th><th>رقم التاجر (MID)</th><th>المزود</th><th>الصندوق</th><th>الحساب التابع له</th><th>العمولة</th><th>الربط</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($branch->paymentTerminals as $terminal)
                        <tr>
                            <td class="font-medium">{{ $terminal->name }}@unless ($terminal->is_active)<div class="text-xs text-rose-600">موقوف</div>@endunless<div class="text-xs text-slate-500" dir="ltr">{{ $terminal->serial_number }}</div></td>
                            <td class="tabular-nums" dir="ltr">{{ $terminal->terminal_id }}</td>
                            <td class="tabular-nums" dir="ltr">{{ $terminal->merchant_id }}</td>
                            <td>{{ $terminal->provider }}</td>
                            <td>{{ $terminal->cashRegister?->name ?? '—' }}</td>
                            <td>{{ $terminal->settlementAccount->name }}<div class="text-xs text-slate-500" dir="ltr">{{ $terminal->settlementAccount->iban }}</div></td>
                            <td class="tabular-nums">{{ (float) $terminal->fee_percent }}%</td>
                            <td class="min-w-56">
                                @if ($terminal->isIntegrated())
                                    <span class="badge bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">مربوط · {{ TerminalManager::DRIVERS[$terminal->driver] ?? $terminal->driver }}</span>
                                    <form method="POST" action="{{ route('terminals.charge', $terminal) }}" class="mt-2 flex gap-1">
                                        @csrf
                                        <input name="amount" type="number" step="0.01" min="0.01" class="input py-1" placeholder="المبلغ" required dir="ltr">
                                        <button class="btn btn-primary shrink-0 py-1">إرسال للجهاز</button>
                                    </form>
                                @else
                                    <span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">يدوي</span>
                                    <div class="mt-1 text-xs text-slate-500">الكاشير يدخل المبلغ في الجهاز ويسجّل رقم الموافقة.</div>
                                @endif
                            </td>
                            <td><button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-terminal", {{ json_encode($terminal->only(["branch_id", "cash_register_id", "settlement_account_id", "name", "terminal_id", "merchant_id", "provider", "serial_number", "fee_percent", "integration", "driver", "is_active"])) }}, "{{ route('manage.update', ['terminal', $terminal->id]) }}")'>تعديل</button></td>
                        </tr>
                        @if ($terminal->transactions->isNotEmpty())
                            <tr>
                                <td colspan="9" class="bg-slate-50 dark:bg-slate-950/40">
                                    <div class="mb-1 text-xs font-semibold text-slate-500">آخر عمليات {{ $terminal->name }}</div>
                                    <div class="flex flex-wrap gap-2 text-xs">
                                        @foreach ($terminal->transactions as $tx)
                                            <span @class(['badge px-2 py-1', 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' => $tx->status === 'approved', 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300' => $tx->status !== 'approved'])>
                                                {{ $tx->created_at->format('H:i') }} · {{ number_format($tx->amount, 2) }} · {{ \App\Models\TerminalTransaction::STATUSES[$tx->status] }}@if ($tx->rrn) · RRN {{ $tx->rrn }}@endif
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="9" class="py-6 text-center text-slate-500">لا توجد أجهزة.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach

    {{-- النوافذ --}}
    <x-form-dialog id="dlg-register" label="صندوق" :action="route('manage.store', 'register')">
        <div><label class="label">الفرع</label><select name="branch_id" class="input" data-on-open onchange="filterByBranch(this)">@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div><label class="label">الرمز</label><input name="code" class="input" required dir="ltr" placeholder="POS3"></div>
        <div class="sm:col-span-2"><label class="label">الاسم</label><input name="name" class="input" required></div>
        <div><label class="label">يبيع من (معرض)</label><select name="location_id" class="input" required>@foreach ($branches as $b)@foreach ($b->locations as $l)<option value="{{ $l->id }}" data-branch="{{ $b->id }}">{{ $l->name }}</option>@endforeach @endforeach</select></div>
        <div><label class="label">القسم</label><select name="department_id" class="input"><option value="">—</option>@foreach ($branches as $b)@foreach ($b->departments as $d)<option value="{{ $d->id }}" data-branch="{{ $b->id }}">{{ $d->name }}</option>@endforeach @endforeach</select></div>
        <div><label class="label">حساب النقدية</label><select name="cash_account_id" class="input" required>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
        <div><label class="label">الطابعة</label><select name="printer_type" class="input">@foreach ($printers as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> مفعّل</label>
    </x-form-dialog>

    <x-form-dialog id="dlg-terminal" label="جهاز شبكة" :action="route('manage.store', 'terminal')" wide>
        <div><label class="label">الفرع</label><select name="branch_id" class="input" data-on-open onchange="filterByBranch(this)">@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div><label class="label">اسم الجهاز</label><input name="name" class="input" required placeholder="جهاز مدى 3"></div>
        <div><label class="label">رقم الجهاز TID</label><input name="terminal_id" class="input" required dir="ltr"></div>
        <div><label class="label">رقم التاجر MID</label><input name="merchant_id" class="input" dir="ltr"></div>
        <div><label class="label">المزود / البنك</label><input name="provider" class="input" placeholder="Geidea / NeoLeap / الراجحي"></div>
        <div><label class="label">الرقم التسلسلي</label><input name="serial_number" class="input" dir="ltr"></div>
        <div><label class="label">الحساب التابع له (التسوية)</label><select name="settlement_account_id" class="input" required>@foreach ($accounts->where('type', '!=', 'cash') as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
        <div><label class="label">مربوط بصندوق</label><select name="cash_register_id" class="input"><option value="">—</option>@foreach ($branches as $b)@foreach ($b->cashRegisters as $r)<option value="{{ $r->id }}" data-branch="{{ $b->id }}">{{ $r->name }}</option>@endforeach @endforeach</select></div>
        <div><label class="label">عمولة البنك %</label><input name="fee_percent" type="number" step="0.001" min="0" max="10" class="input" dir="ltr"></div>
        <div><label class="label">طريقة الربط</label><select name="integration" class="input" data-on-open onchange="this.form.querySelectorAll('[data-integrated]').forEach(e => e.hidden = this.value !== 'integrated')"><option value="manual">يدوي (الكاشير يدخل المبلغ)</option><option value="integrated">مربوط بالصندوق (ECR)</option></select></div>
        <div data-integrated><label class="label">مزود الربط</label><select name="driver" class="input"><option value="">—</option>@foreach (TerminalManager::DRIVERS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div data-integrated><label class="label">IP الجهاز</label><input name="connection[host]" class="input" dir="ltr" placeholder="192.168.1.50"></div>
        <div data-integrated><label class="label">المنفذ</label><input name="connection[port]" type="number" class="input" dir="ltr" placeholder="6000"></div>
        <div data-integrated><label class="label">مفتاح API (لو سحابي)</label><input name="connection[api_key]" type="password" class="input" dir="ltr" autocomplete="off" placeholder="يبقى كما هو لو تركته فاضي"></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> مفعّل</label>
    </x-form-dialog>

    <x-form-dialog id="dlg-account" label="حساب مالي" :action="route('manage.store', 'account')">
        <div><label class="label">النوع</label><select name="type" class="input">@foreach (\App\Models\FinancialAccount::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div><label class="label">الفرع (اختياري)</label><select name="branch_id" class="input"><option value="">كل الفروع</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label">الاسم</label><input name="name" class="input" required placeholder="بنك الرياض - المبيعات"></div>
        <div><label class="label">البنك</label><input name="bank_name" class="input"></div>
        <div><label class="label">رقم الحساب</label><input name="account_number" class="input" dir="ltr"></div>
        <div class="sm:col-span-2"><label class="label">الآيبان</label><input name="iban" class="input" dir="ltr" placeholder="SA0000000000000000000000"></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> مفعّل</label>
    </x-form-dialog>

    <script>
        // يعرض خيارات الفرع المختار فقط في القوائم التابعة
        function filterByBranch(select) {
            select.form.querySelectorAll('option[data-branch]').forEach(o => o.hidden = o.dataset.branch !== select.value);
            select.form.querySelectorAll('select').forEach(s => { if (s.selectedOptions[0]?.hidden) s.value = [...s.options].find(o => !o.hidden)?.value ?? ''; });
        }
    </script>
</x-layouts.app>
