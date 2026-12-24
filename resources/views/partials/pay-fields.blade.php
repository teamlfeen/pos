{{-- حقول الدفع داخل نافذة: الصندوق + الطريقة + جهاز الشبكة (لأجهزة فرع الصندوق) أو الحساب المحوَّل منه/إليه + المرجع
     cheque = true (السندات): طريقة «شيك» برقم الشيك والبنك وتاريخ الاستحقاق --}}
@php $px = $prefix ?? 'pf';
    // branch: فرع العملية (عقد إيجار…) ← الافتراضي صندوق مفتوح من فرعها، ثم أي صندوق منه (TAS-2755)
    $defReg = old('cash_register_id') ?? (isset($branch) ? ($registers->first(fn ($r) => $r->branch_id == $branch && $r->openSession) ?? $registers->firstWhere('branch_id', $branch))?->id : null); $methods = ($cheque ?? false) ? \App\Models\CashMovement::VOUCHER_METHODS : \App\Models\CashMovement::METHODS;
    // بلا نقطة بيع (TAS-3922): الصندوق حساب نقد الفرع، فيُعرض الفرع وحده بلا كلمة الصندوق ولا الوردية
    $payPos = \App\Platform\PosControls::sellsPos(auth()->user()?->establishment); @endphp
<div><label class="label" for="{{ $px }}-reg">{{ $payPos ? __('الصندوق') : __('الفرع') }}</label>
    <select id="{{ $px }}-reg" name="cash_register_id" class="input" required data-pay-reg>
        @foreach ($registers as $r)<option value="{{ $r->id }}" data-branch="{{ $r->branch_id }}" @selected($defReg == $r->id)>@if ($payPos){{ $r->branch->code }} · {{ $r->name }}{{ $r->openSession ? '' : ' ('.__('بدون وردية').')' }}@else{{ $r->branch->code }} · {{ $r->branch->name }}@endif</option>@endforeach
    </select></div>
<div><label class="label" for="{{ $px }}-method">{{ __('الطريقة') }}</label>
    <select id="{{ $px }}-method" name="method" class="input" required data-pay-method data-on-open>
        @foreach ($methods as $k => $l)<option value="{{ $k }}" @selected(old('method') === $k)>{{ __($l) }}</option>@endforeach
    </select></div>
<div data-pay-for="card"><label class="label" for="{{ $px }}-tid">{{ __('جهاز الشبكة') }}</label>
    <select id="{{ $px }}-tid" name="payment_terminal_id" class="input">
        @foreach ($terminals as $t)<option value="{{ $t->id }}" data-branch="{{ $t->branch_id }}">{{ $t->name }} · TID {{ $t->terminal_id }}</option>@endforeach
    </select></div>
<div data-pay-for="transfer"><label class="label" for="{{ $px }}-acc">{{ __('الحساب') }}</label>
    <select id="{{ $px }}-acc" name="financial_account_id" class="input">
        @foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
    </select></div>
<div data-pay-for="cash card transfer"><label class="label" for="{{ $px }}-ref">{{ __('رقم العملية / التحويل') }}</label><input id="{{ $px }}-ref" name="reference" class="input" dir="auto" maxlength="100" value="{{ old('reference') }}"></div>
@if ($cheque ?? false)
@if (! empty($chequeBooks) && count($chequeBooks))
<div data-pay-for="cheque" class="sm:col-span-2"><label class="label" for="{{ $px }}-book">{{ __('دفتر الشيكات') }}</label>
    <select id="{{ $px }}-book" name="cheque_book_id" class="input" data-cheque-book>
        @foreach ($chequeBooks as $b)<option value="{{ $b->id }}" @selected(old('cheque_book_id') == $b->id)>{{ $b->account?->name }} — {{ __('الورقة :no (متبقٍ :left)', ['no' => $b->format((int) $b->next_number), 'left' => $b->remaining()]) }}</option>@endforeach
        <option value="" @selected(old('method') === 'cheque' && ! old('cheque_book_id'))>{{ __('إدخال رقم الشيك يدويًا') }}</option>
    </select></div>
@endif
<div data-pay-for="cheque" data-manual-cheque><label class="label" for="{{ $px }}-chq">{{ __('رقم الشيك') }}</label><input id="{{ $px }}-chq" name="cheque_number" class="input" dir="ltr" maxlength="40" required value="{{ old('cheque_number') }}"></div>
<div data-pay-for="cheque" data-manual-cheque><label class="label" for="{{ $px }}-chb">{{ __('البنك المسحوب عليه') }}</label><input id="{{ $px }}-chb" name="cheque_bank" class="input" maxlength="100" required list="{{ $px }}-banks" value="{{ old('cheque_bank') }}">
    <datalist id="{{ $px }}-banks">@foreach (['البنك الأهلي السعودي', 'مصرف الراجحي', 'بنك الرياض', 'البنك السعودي الأول', 'البنك العربي الوطني', 'بنك البلاد', 'بنك الجزيرة', 'مصرف الإنماء', 'البنك السعودي للاستثمار', 'بنك الخليج الدولي'] as $b)<option value="{{ $b }}">@endforeach</datalist></div>
<div data-pay-for="cheque"><label class="label" for="{{ $px }}-due">{{ __('تاريخ الاستحقاق') }}</label><input id="{{ $px }}-due" name="due_date" type="date" class="input" dir="ltr" required value="{{ old('due_date', now(config('app.display_timezone'))->toDateString()) }}"></div>
@endif
@once
<script>
    // إظهار حقل الجهاز للشبكة والحساب للتحويل (والحقل المخفي ما ينرسل)، وأجهزة فرع الصندوق فقط
    addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-pay-method]').forEach(sel => {
        const form = sel.form, reg = form.querySelector('[data-pay-reg]');
        const sync = () => {
            form.querySelectorAll('[data-pay-for]').forEach(el => { el.hidden = !el.dataset.payFor.split(' ').includes(sel.value); el.querySelectorAll('select, input').forEach(i => i.disabled = el.hidden); });
            const b = reg.selectedOptions[0]?.dataset.branch, tid = form.querySelector('[name=payment_terminal_id]');
            [...tid.options].forEach(o => o.hidden = o.dataset.branch !== b);
            if (tid.selectedOptions[0]?.hidden) tid.value = [...tid.options].find(o => !o.hidden)?.value ?? '';
            // شيك من دفتر: الرقم والبنك من الدفتر
            const book = form.querySelector('[data-cheque-book]');
            if (book && !book.disabled && book.value) form.querySelectorAll('[data-manual-cheque]').forEach(el => { el.hidden = true; el.querySelectorAll('input').forEach(i => i.disabled = true); });
        };
        form.querySelector('[data-cheque-book]')?.addEventListener('change', sync);
        sel.addEventListener('change', sync); reg.addEventListener('change', sync); sync();
    }));
</script>
@endonce
