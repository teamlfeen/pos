{{-- «طلب جديد» يدوي في طلبات المتجر (TAS-3924): بمستوى نقطة البيع — الأصناف بالبحث والباركود، والعميل، والخصم على السطر والطلب،
     والاستلام أو التوصيل، والدفع عند التسليم أو الآن بطريقة أو أكثر أو برابط دفع للعميل. ويدخل الطلب مراحل المتجر --}}
@php $m = $manual; $one = count($m['stores']) === 1; $moOld = ['items' => old('items', []), 'payments' => old('payments', [])]; @endphp
<x-form-dialog id="manual-order" :label="__('طلب')" :title="__('طلب جديد')" :action="route('online-orders.store')" size="max-w-6xl" :submit="__('إنشاء الطلب')"
    :hint="__('الأسعار بقواعد نقطة البيع (سعر الفرع، وقائمة العميل، والعروض). ويدخل الطلب مراحل المتجر وتصدر فاتورته عند التسليم.')">
    <div class="grid gap-5 sm:col-span-2 lg:grid-cols-5" data-mo>
        <div class="min-w-0 space-y-3 lg:col-span-3">
            <div class="fd-sec">{{ __('الأصناف') }}</div>
            <input id="mo-search" class="input" placeholder="{{ __('اسم الصنف أو الرمز أو الباركود ثم Enter') }}" autocomplete="off" data-cam-scan="fill">
            <div class="overflow-x-auto">
                <table class="table min-w-[34rem] text-sm">
                    <thead><tr><th>{{ __('الصنف') }}</th><th class="w-24">{{ __('الوحدة') }}</th><th class="w-20">{{ __('الكمية') }}</th>@if ($m['canPrice'])<th class="w-24">{{ __('السعر') }}</th>@endif @if ($m['canDiscount'])<th class="w-20">{{ __('الخصم') }}</th>@endif<th class="w-24 text-end">{{ __('الإجمالي') }}</th><th class="w-8"></th></tr></thead>
                    <tbody id="mo-lines"></tbody>
                </table>
            </div>
            <p id="mo-empty" class="py-6 text-center text-sm text-slate-500">{{ __('ابحث عن صنف أو امسح الباركود لإضافته.') }}</p>
            <p id="mo-err" class="hidden text-sm text-rose-600" role="alert"></p>
            <div class="grid gap-3 sm:grid-cols-2">
                @if ($m['canDiscount'])<div><label class="label" for="mo-odisc">{{ __('خصم على الطلب (مبلغ)') }}</label><input id="mo-odisc" name="order_discount" type="number" min="0" step="0.01" inputmode="decimal" dir="ltr" class="input" value="{{ old('order_discount') }}"></div>@endif
                <div @class(['sm:col-span-2' => ! $m['canDiscount']])><label class="label" for="mo-notes">{{ __('ملاحظات الطلب') }}</label><input id="mo-notes" name="notes" maxlength="500" class="input" value="{{ old('notes') }}"></div>
            </div>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-1 rounded-xl bg-slate-50 p-3 text-sm tabular-nums dark:bg-slate-800/60" data-mo-totals>
                <dt class="text-slate-500">{{ __('قبل الخصم') }}</dt><dd class="text-end" id="mo-t-sub">0.00</dd>
                <dt class="text-slate-500">{{ __('الخصم') }}</dt><dd class="text-end" id="mo-t-disc">0.00</dd>
                <dt class="text-slate-500">{{ __('رسوم التوصيل') }}</dt><dd class="text-end" id="mo-t-fee">0.00</dd>
                <dt class="font-bold">{{ __('الإجمالي') }}</dt><dd class="text-end text-lg font-bold" id="mo-t-total">0.00</dd>
            </dl>
        </div>

        <div class="min-w-0 space-y-3 lg:col-span-2">
            <div class="fd-sec">{{ __('العميل والاستلام') }}</div>
            @if ($one)
                <input type="hidden" name="online_store_id" id="mo-store" value="{{ $m['stores'][0]['id'] }}">
            @else
                <div><label class="label" for="mo-store">{{ __('المتجر') }}</label><select id="mo-store" name="online_store_id" class="input" required>@foreach ($m['stores'] as $s)<option value="{{ $s['id'] }}" @selected(old('online_store_id') == $s['id'])>{{ $s['name'] }}</option>@endforeach</select></div>
            @endif
            <div><label class="label" for="mo-party">{{ __('عميل مسجل') }}</label>
                <select id="mo-party" name="party_id" class="input" data-picker="customer"><option value="">— {{ __('عميل جديد (اكتب الاسم والجوال)') }} —</option>@foreach ($m['parties'] as $p)<option value="{{ $p->id }}" @selected(old('party_id') == $p->id)>{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select></div>
            <div class="grid gap-3 sm:grid-cols-2" data-mo-new>
                <div><label class="label" for="mo-name">{{ __('اسم العميل') }}</label><input id="mo-name" name="name" maxlength="120" class="input" value="{{ old('name') }}"></div>
                <div><label class="label" for="mo-phone">{{ __('الجوال') }}</label><input id="mo-phone" name="phone" maxlength="30" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx" class="input" value="{{ old('phone') }}"></div>
            </div>
            <div class="grid auto-cols-fr grid-flow-col gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="{{ __('طريقة الاستلام') }}">
                <label class="pk-seg" data-mo-ful="pickup"><input type="radio" name="fulfilment" value="pickup" class="sr-only" required @checked(old('fulfilment', 'pickup') === 'pickup')><span>{{ __('استلام من الفرع') }}</span></label>
                <label class="pk-seg" data-mo-ful="delivery"><input type="radio" name="fulfilment" value="delivery" class="sr-only" required @checked(old('fulfilment') === 'delivery')><span>{{ __('توصيل') }}</span></label>
            </div>
            <div class="grid gap-3 sm:grid-cols-2" data-mo-delivery hidden>
                <div class="sm:col-span-2"><label class="label" for="mo-address">{{ __('عنوان التوصيل') }}</label><input id="mo-address" name="address" maxlength="500" class="input" value="{{ old('address') }}"></div>
                <div data-mo-zones hidden><label class="label" for="mo-zone">{{ __('المنطقة') }}</label><select id="mo-zone" name="zone_id" class="input"></select></div>
                <div><label class="label" for="mo-fee">{{ __('رسوم التوصيل') }}</label><input id="mo-fee" name="delivery_fee" type="number" min="0" step="0.01" inputmode="decimal" dir="ltr" class="input" value="{{ old('delivery_fee') }}" placeholder="{{ __('حسب إعداد المتجر') }}"></div>
            </div>

            <div class="fd-sec">{{ __('الدفع') }}</div>
            <div class="grid auto-cols-fr grid-flow-col gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="{{ __('الدفع') }}">
                <label class="pk-seg"><input type="radio" name="payment" value="later" class="sr-only" required @checked(old('payment', 'later') === 'later')><span>{{ __('عند التسليم') }}</span></label>
                <label class="pk-seg"><input type="radio" name="payment" value="now" class="sr-only" required @checked(old('payment') === 'now')><span>{{ __('الآن') }}</span></label>
                <label class="pk-seg" data-mo-link><input type="radio" name="payment" value="link" class="sr-only" required @checked(old('payment') === 'link')><span>{{ __('رابط دفع') }}</span></label>
            </div>
            <div class="space-y-2" data-mo-now hidden>
                <div id="mo-pays" class="space-y-2"></div>
                <div class="flex items-center justify-between gap-2 text-sm">
                    <button type="button" class="btn btn-ghost !py-1 text-sm" data-mo-addpay>+ {{ __('إضافة طريقة دفع أخرى') }}</button>
                    <span class="tabular-nums text-slate-500">{{ __('الباقي عند التسليم') }}: <b id="mo-due">0.00</b></span>
                </div>
                <p class="text-xs text-slate-500">{{ __('يُقبض عربونًا للعميل ويُخصم من فاتورة الطلب عند التسليم. وإن أُلغي الطلب يبقى في رصيد العميل لرده.') }}</p>
            </div>
            <p class="text-xs text-slate-500" data-mo-linkhint hidden>{{ __('ينتظر الطلب الدفع، وتفتح صفحته على رابط LFEEN Pay لترسله للعميل. وبعد الدفع يصل إلى «جديدة».') }}</p>
        </div>
    </div>
</x-form-dialog>

<script>
    (() => {
        const M = @json($m), OLD = @json($moOld);
        const dlg = document.getElementById('manual-order'), form = dlg.querySelector('form'), body = document.getElementById('mo-lines');
        const $ = (s) => dlg.querySelector(s), esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const money = (v) => (+v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const store = () => M.stores.find((s) => s.id == $('#mo-store').value) || M.stores[0];
        let total = 0;

        function addRow(p, v = {}) {
            const tr = document.createElement('tr');
            tr.innerHTML = `<td><div class="font-semibold">${esc(p.name)}</div><div class="text-xs text-slate-500" data-promo></div><input type="hidden" data-f="product_id" value="${p.id}"></td>
                <td><select class="input !py-1" data-f="unit_id"><option value="">${esc(p.unit)}</option>${p.units.map((u) => `<option value="${u.id}">${esc(u.name)}</option>`).join('')}</select></td>
                <td><input class="input !py-1" type="number" min="0.001" step="any" inputmode="decimal" dir="ltr" data-f="quantity" required></td>
                ${M.canPrice ? '<td><input class="input !py-1" type="number" min="0" step="0.01" inputmode="decimal" dir="ltr" data-f="price"></td>' : ''}
                ${M.canDiscount ? `<td><input class="input !py-1 disabled:opacity-40" type="number" min="0" step="0.01" inputmode="decimal" dir="ltr" data-f="discount" ${p.nod ? `disabled title="${esc(__('سعر نهائي لا يقبل الخصم'))}"` : ''}></td>` : ''}
                <td class="text-end tabular-nums font-semibold" data-total>—</td>
                <td><button type="button" class="text-slate-400 hover:text-rose-600" data-del aria-label="${esc(__('حذف'))}">✕</button></td>`;
            const f = (k) => tr.querySelector(`[data-f="${k}"]`);
            f('unit_id').value = v.unit_id ?? '';
            f('quantity').value = v.quantity ?? 1;
            if (f('price')) f('price').value = v.price ?? '';
            if (f('discount')) f('discount').value = v.discount ?? '';
            tr.querySelector('[data-del]').onclick = () => { tr.remove(); renumber(); schedule(); };
            body.append(tr);
            renumber();
        }
        function renumber() {
            [...body.children].forEach((tr, i) => tr.querySelectorAll('[data-f]').forEach((el) => el.name = `items[${i}][${el.dataset.f}]`));
            $('#mo-empty').hidden = body.children.length > 0;
        }
        const pick = (p) => {
            const same = [...body.children].find((tr) => +tr.querySelector('[data-f="product_id"]').value === p.id && !tr.querySelector('[data-f="unit_id"]').value);
            if (same) { const q = same.querySelector('[data-f="quantity"]'); q.value = +q.value + 1; } else addRow(p);
            schedule();
        };

        // الدفع الآن: طريقة أو أكثر (نقد، شبكة بجهاز الفرع، تحويل بنكي برقمه)
        function addPay(v = {}) {
            const terms = M.terminals.filter((t) => t.branch_id == store().branch_id), row = document.createElement('div');
            row.className = 'grid grid-cols-[1fr_7rem_auto] gap-2 rounded-xl border border-slate-200 p-2 dark:border-slate-700';
            row.innerHTML = `<select class="input !py-1" data-p="method"><option value="cash">${esc(__('نقد'))}</option>${terms.length ? `<option value="card">${esc(__('شبكة'))}</option>` : ''}${M.banks.length ? `<option value="transfer">${esc(__('تحويل بنكي'))}</option>` : ''}</select>
                <input class="input !py-1" type="number" min="0.01" step="0.01" inputmode="decimal" dir="ltr" data-p="amount" aria-label="${esc(__('المبلغ'))}" required>
                <button type="button" class="px-1 text-slate-400 hover:text-rose-600" data-pdel aria-label="${esc(__('حذف'))}">✕</button>
                <select class="input col-span-3 !py-1" data-p="payment_terminal_id" hidden>${terms.map((t) => `<option value="${t.id}">${esc(t.name)}</option>`).join('')}</select>
                <div class="col-span-3 grid grid-cols-2 gap-2" data-transfer hidden><select class="input !py-1" data-p="financial_account_id">${M.banks.map((b) => `<option value="${b.id}">${esc(b.name)}</option>`).join('')}</select>
                <input class="input !py-1" maxlength="60" dir="ltr" data-p="reference" placeholder="${esc(__('رقم التحويل'))}"></div>`;
            const p = (k) => row.querySelector(`[data-p="${k}"]`);
            const sync = () => { const m = p('method').value; p('payment_terminal_id').hidden = m !== 'card'; row.querySelector('[data-transfer]').hidden = m !== 'transfer'; p('reference').required = m === 'transfer'; renumberPays(); };
            p('method').value = v.method ?? 'cash';
            p('amount').value = v.amount ?? '';
            if (v.reference) p('reference').value = v.reference;
            p('method').onchange = sync;
            p('amount').oninput = due;
            row.querySelector('[data-pdel]').onclick = () => { row.remove(); renumberPays(); due(); };
            $('#mo-pays').append(row);
            sync();
        }
        function renumberPays() {
            [...$('#mo-pays').children].forEach((row, i) => row.querySelectorAll('[data-p]').forEach((el) => {
                const off = el.hidden || el.closest('[hidden]');
                el.name = off ? '' : `payments[${i}][${el.dataset.p}]`;
            }));
        }
        function due() {
            const paid = [...$('#mo-pays').querySelectorAll('[data-p="amount"]')].reduce((a, el) => a + (+el.value || 0), 0);
            $('#mo-due').textContent = money(Math.max(0, total - paid));
        }

        function sync() {
            const s = store(), ful = form.fulfilment.value, pay = form.payment.value;
            dlg.querySelector('[data-mo-ful="pickup"]').hidden = !s.pickup && s.delivery;
            dlg.querySelector('[data-mo-ful="delivery"]').hidden = !s.delivery;
            if (ful === 'delivery' && !s.delivery) form.fulfilment.value = 'pickup';
            $('[data-mo-delivery]').hidden = form.fulfilment.value !== 'delivery';
            $('#mo-address').required = form.fulfilment.value === 'delivery';
            $('[data-mo-zones]').hidden = !s.zones.length;
            $('#mo-zone').innerHTML = `<option value="">—</option>` + s.zones.map((z) => `<option value="${z.id}">${esc(z.name)}</option>`).join('');
            $('[data-mo-link]').hidden = !s.link;
            if (pay === 'link' && !s.link) form.payment.value = 'later';
            $('[data-mo-now]').hidden = form.payment.value !== 'now';
            $('[data-mo-linkhint]').hidden = form.payment.value !== 'link';
            if (form.payment.value === 'now' && !$('#mo-pays').children.length) addPay({ amount: total ? total.toFixed(2) : '' });
            [...$('#mo-pays').querySelectorAll('input,select')].forEach((el) => el.disabled = form.payment.value !== 'now');
            const party = $('#mo-party').value;
            $('[data-mo-new]').hidden = !!party;
            $('#mo-name').required = $('#mo-phone').required = !party;
        }

        // المعاينة من الخادم بتسعير الطلب نفسه (العروض، وقائمة العميل، وخصم الطلب موزعًا، ورسوم التوصيل)
        let timer, seq = 0;
        function schedule() { clearTimeout(timer); timer = setTimeout(preview, 300); }
        async function preview() {
            const n = ++seq, err = $('#mo-err');
            const items = [...body.children].map((tr) => Object.fromEntries([...tr.querySelectorAll('[data-f]')].map((el) => [el.dataset.f, el.disabled ? '' : el.value])));
            const res = await fetch(@js(route('online-orders.manual.preview', [], false)), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                body: JSON.stringify({ online_store_id: $('#mo-store').value, party_id: $('#mo-party').value || null, items, order_discount: $('#mo-odisc')?.value || null, fulfilment: form.fulfilment.value, delivery_fee: $('#mo-fee').value || null }) });
            if (n !== seq) return;
            const data = await res.json().catch(() => ({}));
            err.classList.toggle('hidden', res.ok);
            if (!res.ok) { err.textContent = data.error || data.message || __('تحقق من الأسطر.'); return; }
            [...body.children].forEach((tr, i) => {
                const l = data.lines[i];
                tr.querySelector('[data-total]').textContent = l ? money(l.line_total) : '—';
                tr.querySelector('[data-promo]').textContent = l?.promotion_name ? `${__('عرض:')} ${l.promotion_name}` : '';
                const price = tr.querySelector('[data-f="price"]');
                if (price && l) price.placeholder = money(l.list_price);
            });
            const t = data.totals;
            $('#mo-t-sub').textContent = money(t.subtotal);
            $('#mo-t-disc').textContent = money(t.discount);
            $('#mo-t-fee').textContent = money(t.fee);
            $('#mo-t-total').textContent = money(t.total);
            total = +t.total || 0;
            due();
        }

        dlg.addEventListener('input', (e) => { if (e.target.closest('#mo-lines') || ['mo-odisc', 'mo-fee'].includes(e.target.id)) schedule(); });
        dlg.addEventListener('change', (e) => { if (e.target.name === 'fulfilment' || e.target.name === 'payment' || ['mo-store', 'mo-party'].includes(e.target.id)) { sync(); schedule(); } else if (e.target.closest('#mo-lines')) schedule(); });
        $('[data-mo-addpay]').onclick = () => { addPay(); due(); };
        form.addEventListener('submit', () => renumberPays());
        addEventListener('DOMContentLoaded', () => {
            productFinder.attach(document.getElementById('mo-search'), { items: M.products, onPick: pick, add: false });
            OLD.items.forEach((v) => { const p = M.products.find((x) => x.id === +v.product_id); if (p) addRow(p, v); });
            OLD.payments.forEach((v) => addPay(v));
            sync();
            if (body.children.length) preview();
        });
    })();
</script>
