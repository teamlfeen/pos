{{-- حقول طريقة الدفع ومرفقاتها كما حددها المالك في «طرق الدفع» (TAS-2696): تتبدل مع الطريقة والجهاز والحساب.
     تحتاج $registers و$terminals و$accounts، وحقول النموذج بأسمائها: method وcash_register_id وpayment_terminal_id وfinancial_account_id وreference.
     النموذج multipart لأن المرفقات ملفات (attachments[kind])، والقيم details[key]. --}}
@php
    $prEst = auth()->user()->establishment;
    $prCash = \App\Models\FinancialAccount::whereIn('id', collect($registers)->pluck('cash_account_id')->filter())->get();
    $prMap = \App\Services\PaymentMethods::clientMap($prEst, $terminals, collect($accounts)->concat($prCash));
    $prRegCash = collect($registers)->mapWithKeys(fn ($r) => [$r->id => $r->cash_account_id]);
@endphp
<div class="contents" data-pay-req data-map='@json($prMap)' data-reg-cash='@json($prRegCash)' data-old='@json(['details' => old('details', []), 'reference' => old('reference')])'></div>
@once
<script>
    // يرسم حقول الطريقة المختارة ويضبط حقل المرجع (اسمه وإجباريته وظهوره) حسب إعدادها
    addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-pay-req]').forEach(box => {
        const form = box.closest('form'), map = JSON.parse(box.dataset.map), regCash = JSON.parse(box.dataset.regCash), old = JSON.parse(box.dataset.old || '{}');
        const el = n => form.elements[n];
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
        const uid = Math.random().toString(36).slice(2, 7);
        const rules = () => {
            const m = el('method')?.value;
            if (m === 'cash') return map.cash[regCash[el('cash_register_id')?.value]] || map.cash_default;
            if (m === 'card') return map.card[el('payment_terminal_id')?.value];
            if (m === 'transfer') return map.transfer[el('financial_account_id')?.value];
            if (m === 'cheque') return map.cheque;
            return null;
        };
        const INPUT = {date: 'type="date" dir="ltr"', phone: 'type="tel" dir="ltr" inputmode="tel" maxlength="14" placeholder="05xxxxxxxx"', last4: 'dir="ltr" inputmode="numeric" maxlength="4" pattern="[0-9٠-٩]{4}"', id: 'dir="ltr" inputmode="numeric" maxlength="10"', text: 'dir="auto" maxlength="100"'};
        function sync() {
            const r = rules(), keep = {};
            box.querySelectorAll('[name^="details["]').forEach(i => { if (i.type !== 'radio' || i.checked) keep[i.name] = i.value; });
            // رقم المرجع: يظهر إن طلبته الطريقة (والشيك رقمه هو المرجع)
            const ref = el('reference'), refBox = ref?.closest('div') || ref;
            const rf = el('method')?.value === 'cheque' ? null : r?.fields.find(f => f.key === 'reference');
            if (ref) {
                refBox.hidden = !rf; ref.disabled = !rf; ref.required = !!rf?.required;
                const l = refBox.querySelector?.('label'); if (rf && l) l.textContent = rf.label;
                if (!ref.value && old.reference) ref.value = old.reference;
            }
            box.innerHTML = !r ? '' : r.fields.filter(f => f.key !== 'reference').map(f => f.input === 'card_scheme' ? `<div class="sm:col-span-2" role="radiogroup" aria-label="${esc(f.label)}"><div class="label">${esc(f.label)}</div><div class="flex flex-wrap gap-1.5">${(f.options || []).map(o => `<label class="cursor-pointer"><input type="radio" class="peer sr-only" name="details[${f.key}]" value="${esc(o.value)}" ${f.required ? 'required' : ''} ${(keep['details[' + f.key + ']'] ?? old.details?.[f.key]) === o.value ? 'checked' : ''}><span class="block rounded-lg border border-slate-300 px-3 py-1.5 text-sm peer-checked:border-slate-900 peer-checked:bg-slate-900 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-slate-400 dark:border-slate-600 dark:peer-checked:border-white dark:peer-checked:bg-white dark:peer-checked:text-slate-900">${esc(o.label)}</span></label>`).join('')}</div></div>` : `<div><label class="label" for="pr-${uid}-${f.key}">${esc(f.label)}</label><input id="pr-${uid}-${f.key}" name="details[${f.key}]" class="input" ${INPUT[f.input] || INPUT.text} ${f.required ? 'required' : ''} value="${esc(keep['details[' + f.key + ']'] ?? old.details?.[f.key] ?? '')}"></div>`).join('')
                + r.attachments.map(a => `<div><label class="label" for="pr-${uid}-a-${a.key}">${esc(a.label)}</label><input id="pr-${uid}-a-${a.key}" type="file" name="attachments[${a.key}]" class="input !py-1.5 text-sm" accept="image/*,application/pdf" ${a.required ? 'required' : ''}><p class="mt-1 text-xs text-slate-500">${esc(__('صورة أو PDF حتى 5 ميجابايت'))}</p></div>`).join('');
        }
        ['method', 'cash_register_id', 'payment_terminal_id', 'financial_account_id'].forEach(n => el(n)?.addEventListener('change', () => queueMicrotask(sync)));
        sync();
    }));
</script>
@endonce
