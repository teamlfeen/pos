{{-- حقول الدفع داخل نافذة: الصندوق + الطريقة + جهاز الشبكة (لأجهزة فرع الصندوق) أو الحساب المحوَّل منه/إليه + المرجع --}}
@php $px = $prefix ?? 'pf'; @endphp
<div><label class="label" for="{{ $px }}-reg">الصندوق</label>
    <select id="{{ $px }}-reg" name="cash_register_id" class="input" required data-pay-reg>
        @foreach ($registers as $r)<option value="{{ $r->id }}" data-branch="{{ $r->branch_id }}" @selected(old('cash_register_id') == $r->id)>{{ $r->branch->code }} · {{ $r->name }}{{ $r->openSession ? '' : ' (بدون وردية)' }}</option>@endforeach
    </select></div>
<div><label class="label" for="{{ $px }}-method">الطريقة</label>
    <select id="{{ $px }}-method" name="method" class="input" data-pay-method data-on-open>
        @foreach (\App\Models\CashMovement::METHODS as $k => $l)<option value="{{ $k }}" @selected(old('method') === $k)>{{ $l }}</option>@endforeach
    </select></div>
<div data-pay-for="card"><label class="label" for="{{ $px }}-tid">جهاز الشبكة</label>
    <select id="{{ $px }}-tid" name="payment_terminal_id" class="input">
        @foreach ($terminals as $t)<option value="{{ $t->id }}" data-branch="{{ $t->branch_id }}">{{ $t->name }} · TID {{ $t->terminal_id }}</option>@endforeach
    </select></div>
<div data-pay-for="transfer"><label class="label" for="{{ $px }}-acc">الحساب</label>
    <select id="{{ $px }}-acc" name="financial_account_id" class="input">
        @foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
    </select></div>
<div><label class="label" for="{{ $px }}-ref">رقم العملية / التحويل</label><input id="{{ $px }}-ref" name="reference" class="input" dir="auto" maxlength="100" value="{{ old('reference') }}"></div>
@once
<script>
    // إظهار حقل الجهاز للشبكة والحساب للتحويل (والحقل المخفي ما ينرسل)، وأجهزة فرع الصندوق فقط
    addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-pay-method]').forEach(sel => {
        const form = sel.form, reg = form.querySelector('[data-pay-reg]');
        const sync = () => {
            form.querySelectorAll('[data-pay-for]').forEach(el => { el.hidden = el.dataset.payFor !== sel.value; el.querySelector('select').disabled = el.hidden; });
            const b = reg.selectedOptions[0]?.dataset.branch, tid = form.querySelector('[name=payment_terminal_id]');
            [...tid.options].forEach(o => o.hidden = o.dataset.branch !== b);
            if (tid.selectedOptions[0]?.hidden) tid.value = [...tid.options].find(o => !o.hidden)?.value ?? '';
        };
        sel.addEventListener('change', sync); reg.addEventListener('change', sync); sync();
    }));
</script>
@endonce
