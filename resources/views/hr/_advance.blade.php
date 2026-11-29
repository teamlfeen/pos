{{-- نافذتا صرف سلفة وسدادها (تُستخدم في شاشة السلف وملف الموظف) --}}
@php $tzNow = now(config('app.display_timezone')); $advTypes = \App\Models\AdvanceType::availableTo(auth()->user()); $advSpecial = auth()->user()->can('advance-special'); @endphp
<x-form-dialog id="dlg-advance" :label="__('سلفة')" :action="route('hr.advances.store')">
    @if (isset($employee))
        <input type="hidden" name="employee_id" value="{{ $employee->id }}">
        <div class="sm:col-span-2"><label class="label">{{ __('الموظف') }}</label><div class="input bg-slate-50 dark:bg-slate-800">{{ $employee->name }}</div></div>
    @else
        <div class="sm:col-span-2"><label class="label" for="adv-emp">{{ __('الموظف') }}</label><select id="adv-emp" name="employee_id" class="input" required><option value="">{{ __('اختر…') }}</option>@foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->code }} — {{ $e->name }}</option>@endforeach</select></div>
    @endif
    @if ($advTypes->isNotEmpty())
        <div class="sm:col-span-2"><label class="label" for="adv-type">{{ __('نوع السلفة') }}</label><select id="adv-type" name="advance_type_id" class="input" required onchange="advPlan()">@foreach ($advTypes as $t)<option value="{{ $t->id }}" data-type="{{ json_encode($t->forJs()) }}">{{ $t->name }}</option>@endforeach</select><p id="adv-rules" class="mt-1 text-xs text-slate-500"></p></div>
    @endif
    <div><label class="label" for="adv-amount">{{ __('المبلغ') }}</label><input id="adv-amount" name="amount" type="number" step="0.01" min="1" class="input" dir="ltr" required oninput="advPlan()"></div>
    <div><label class="label" for="adv-inst">{{ __('عدد الأقساط') }}</label><input id="adv-inst" name="installments" type="number" min="1" max="{{ \App\Services\AdvanceService::MAX_INSTALLMENTS }}" value="1" class="input" dir="ltr" required oninput="advPlan()"></div>
    <div><label class="label" for="adv-start">{{ __('أول قسط من راتب') }}</label><input id="adv-start" name="start_month" type="month" value="{{ $tzNow->format('Y-m') }}" min="{{ $tzNow->format('Y-m') }}" class="input" required></div>
    <div><label class="label" for="adv-date">{{ __('تاريخ الصرف') }}</label><input id="adv-date" name="issued_on" type="date" value="{{ $tzNow->toDateString() }}" max="{{ $tzNow->toDateString() }}" @unless ($advSpecial) min="{{ $tzNow->toDateString() }}" readonly title="{{ __('الصرف بتاريخ سابق يحتاج صلاحية السلف الاستثنائية') }}" @endunless class="input"></div>
    <div class="sm:col-span-2"><label class="label" for="adv-acc">{{ __('يُصرف من حساب') }}</label><select id="adv-acc" name="financial_account_id" class="input" required>@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }} — {{ __(\App\Models\FinancialAccount::LABELS[$a->type] ?? $a->type) }} ({{ number_format((float) $a->balance, 2) }})</option>@endforeach</select></div>
    <div class="sm:col-span-2"><label class="label" for="adv-reason">{{ __('السبب') }}</label><input id="adv-reason" name="reason" maxlength="255" class="input" placeholder="{{ __('اختياري') }}"></div>
    <p id="adv-plan" class="text-sm text-slate-500 sm:col-span-2"></p>
</x-form-dialog>
<x-form-dialog id="dlg-repay" :label="__('سداد سلفة')" :action="'#'">
    <div><label class="label" for="rep-amount">{{ __('المبلغ') }}</label><input id="rep-amount" name="amount" type="number" step="0.01" min="0.01" class="input" dir="ltr" required></div>
    <div><label class="label" for="rep-acc">{{ __('يُودع في حساب') }}</label><select id="rep-acc" name="financial_account_id" class="input" required>@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }} — {{ __(\App\Models\FinancialAccount::LABELS[$a->type] ?? $a->type) }}</option>@endforeach</select></div>
    <div class="sm:col-span-2"><label class="label" for="rep-note">{{ __('ملاحظة') }}</label><input id="rep-note" name="note" maxlength="120" class="input" placeholder="{{ __('اختياري') }}"></div>
</x-form-dialog>
<script>
    function advPlan() {
        const sel = document.getElementById('adv-type'), inst = document.getElementById('adv-inst');
        const t = sel?.selectedOptions[0] ? JSON.parse(sel.selectedOptions[0].dataset.type) : null;
        if (t) {
            document.getElementById('adv-rules').textContent = t.rules;
            inst.max = t.max_inst; inst.readOnly = t.mode === 'month_end';
            if (t.mode === 'month_end') inst.value = 1;
            else if (+inst.value > t.max_inst && !{{ $advSpecial ? 'true' : 'false' }}) inst.value = t.max_inst;
        }
        const a = +document.getElementById('adv-amount').value || 0, n = Math.max(1, +inst.value || 1);
        document.getElementById('adv-plan').textContent = a > 0 ? __('القسط الشهري :amount × :n — يُستقطع تلقائيًا من مسير الرواتب.').replace(':amount', (Math.round(a / n * 100) / 100).toFixed(2)).replace(':n', n) : '';
    }
</script>
