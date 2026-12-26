@php
    $tz = config('app.display_timezone');
    $editing = $q->exists;
    $rows = old('items', $editing ? $q->items->map(fn ($i) => [
        'product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => (float) $i->quantity,
        'price' => $i->price_locked ? (float) $i->list_price : null, 'discount' => (float) $i->discount ?: null, 'description' => $i->description,
    ])->all() : []);
    $branchId = old('branch_id', $q->branch_id ?? $branches->first()?->id);
    $isOrder = $editing ? $q->status === 'order_draft' : request('as') === 'order';
@endphp
<x-layouts.app :title="$editing ? __('تعديل :number', ['number' => $q->displayNumber()]) : ($isOrder ? __('أمر بيع جديد') : __('عرض سعر جديد'))" :subtitle="__('الأسعار تُحسب بنفس قواعد نقطة البيع (سعر الفرع، الوحدات، العروض الترويجية، الضريبة) وتُثبَّت في العرض حتى الفوترة.')">
    <x-slot:actions><a href="{{ $editing ? route('quotations.show', $q) : route('quotations.index') }}" class="btn btn-ghost">{{ __('رجوع') }}</a></x-slot:actions>

    <form id="qForm" method="POST" action="{{ $editing ? route('quotations.update', $q) : route('quotations.store') }}" class="grid gap-4 xl:grid-cols-3">
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="space-y-4 xl:col-span-2">
            <div class="card grid gap-3 sm:grid-cols-2">
                <div class="font-semibold sm:col-span-2">{{ __('العميل') }}</div>
                <div class="sm:col-span-2"><label class="label" for="q-party">{{ __('عميل مسجل') }}</label>
                    <select id="q-party" name="party_id" class="input" data-picker="customer">
                        <option value="">— {{ __('عميل غير مسجل (اكتب الاسم)') }} —</option>
                        @foreach ($parties as $p)<option value="{{ $p->id }}" data-phone="{{ $p->phone }}" @selected(old('party_id', $q->party_id) == $p->id)>{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}{{ $p->vat_number ? ' · '.__('ضريبي') : '' }}</option>@endforeach
                    </select></div>
                @if ($priceLists->isNotEmpty())
                    <div class="sm:col-span-2"><label class="label" for="q-pl">{{ __('قائمة الأسعار') }}</label>
                        <select id="q-pl" name="price_list_id" class="input" @disabled(! $canPrice)>
                            <option value="">{{ __('تلقائي — حسب العميل أو مجموعته') }}</option>
                            @foreach ($priceLists as $pl)<option value="{{ $pl->id }}" @selected(old('price_list_id', $q->exists && $q->price_list_id && $q->price_list_id != optional($q->party)->priceListId() ? $q->price_list_id : null) == $pl->id)>{{ $pl->name }} · {{ $pl->summary() }}</option>@endforeach
                        </select>
                        <p id="q-plinfo" class="mt-1 text-xs text-slate-500"></p></div>
                @endif
                <div data-walkin><label class="label" for="q-name">{{ __('اسم العميل') }}</label><input id="q-name" name="buyer_name" class="input" maxlength="150" value="{{ old('buyer_name', $q->party_id ? '' : $q->buyer_name) }}"></div>
                <div data-walkin><label class="label" for="q-phone">{{ __('الجوال') }}</label><input id="q-phone" name="buyer_phone" class="input" dir="ltr" maxlength="30" placeholder="05xxxxxxxx" value="{{ old('buyer_phone', $q->party_id ? '' : $q->buyer_phone) }}"></div>
                <p class="text-xs text-slate-500 sm:col-span-2" data-walkin>{{ __('لقبض عربون أو تحويل الأمر إلى فاتورة آجلة يجب أن يكون العميل مسجلًا — أضفه من') }} <a href="{{ route('customers') }}" class="underline">{{ __('العملاء') }}</a>.</p>
            </div>

            <div class="card">
                <div class="mb-3 flex flex-wrap items-end gap-2">
                    <div class="min-w-56 flex-1"><label class="label" for="q-search">{{ __('أضف صنفًا') }}</label>
                        <input id="q-search" class="input" list="q-products" placeholder="{{ __('اسم الصنف أو الرمز أو الباركود ثم Enter') }}" autocomplete="off"></div>
                </div>
                <div class="overflow-x-auto">
                    <table class="table min-w-[40rem]">
                        <thead><tr><th class="w-8">#</th><th>{{ __('الصنف') }}</th><th class="w-28">{{ __('الوحدة') }}</th><th class="w-20">{{ __('الكمية') }}</th><th class="w-24">{{ __('السعر') }}</th><th class="w-20">{{ __('الخصم') }}</th><th class="w-24 text-end">{{ __('الإجمالي') }}</th><th class="w-8"></th></tr></thead>
                        <tbody id="q-lines"></tbody>
                    </table>
                </div>
                <div id="q-empty" class="py-8 text-center text-sm text-slate-500">{{ __('ابحث عن صنف وأضفه للعرض.') }}</div>
                @error('items')<div class="mt-2 text-sm text-rose-600">{{ $message }}</div>@enderror
                <div id="q-err" class="mt-2 hidden text-sm text-rose-600"></div>
                <div id="q-below" class="mt-2 hidden rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950/40 dark:text-amber-200" role="status" data-below-cost></div>
                @unless ($canPrice)<p class="mt-2 text-xs text-slate-500">{{ __('تعديل السعر يحتاج صلاحية «تعديل سعر البيع».') }}</p>@endunless
            </div>

            <div class="card grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="q-notes">{{ __('ملاحظات تظهر للعميل') }}</label><textarea id="q-notes" name="notes" rows="4" class="input" maxlength="2000">{{ old('notes', $q->notes) }}</textarea></div>
                <div><label class="label" for="q-terms">{{ __('الشروط والأحكام') }}</label><textarea id="q-terms" name="terms" rows="4" class="input" maxlength="3000">{{ old('terms', $editing ? $q->terms : $defaults['terms']) }}</textarea></div>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card grid gap-3">
                <div class="font-semibold">{{ __('بيانات العرض') }}</div>
                <div><label class="label" for="q-branch">{{ __('الفرع') }}</label>
                    <select required id="q-branch" name="branch_id" class="input" @disabled($editing)>
                        @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($branchId == $b->id)>{{ $b->name }}</option>@endforeach
                    </select></div>
                <div><label class="label" for="q-loc">{{ __('المستودع (يُحجز منه عند التأكيد)') }}</label>
                    <select id="q-loc" name="location_id" class="input">
                        @foreach ($branches as $b)@foreach ($b->locations as $l)<option value="{{ $l->id }}" data-branch="{{ $b->id }}" @selected(old('location_id', $q->location_id) == $l->id)>{{ $l->name }} ({{ __(\App\Models\Location::TYPES[$l->type] ?? $l->type) }})</option>@endforeach @endforeach
                    </select></div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label" for="q-valid">{{ __('صالح حتى') }}</label><input id="q-valid" name="valid_until" type="date" class="input" min="{{ now($tz)->toDateString() }}" value="{{ old('valid_until', $q->valid_until?->toDateString() ?? now($tz)->addDays($defaults['valid_days'])->toDateString()) }}"></div>
                    <div><label class="label" for="q-deliv">{{ __('التسليم المتوقع') }}</label><input id="q-deliv" name="delivery_on" type="date" class="input" value="{{ old('delivery_on', $q->delivery_on?->toDateString()) }}"></div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label" for="q-ref">{{ __('مرجع العميل') }}</label><input id="q-ref" name="customer_ref" class="input" maxlength="60" dir="auto" placeholder="{{ __('رقم أمر الشراء لديه') }}" value="{{ old('customer_ref', $q->customer_ref) }}"></div>
                    <div><label class="label" for="q-sp">{{ __('المندوب') }}</label>
                        <select id="q-sp" name="salesperson_id" class="input">@foreach ($salespeople as $sp)<option value="{{ $sp->id }}" @selected(old('salesperson_id', $q->salesperson_id ?? auth()->id()) == $sp->id)>{{ $sp->name }}</option>@endforeach</select></div>
                </div>
                <div><label class="label" for="q-pay">{{ __('شروط الدفع') }}</label>
                    <div class="flex gap-2">
                        <select id="q-pay" name="payment_terms" class="input min-w-0 flex-1" onchange="qPay()">
                            <option value="">{{ __('— بلا تحديد —') }}</option>
                            @foreach (\App\Models\Quotation::PAYMENT_TERMS as $k => $l)<option value="{{ $k }}" @selected(old('payment_terms', $q->payment_terms) === $k)>{{ __($l) }}</option>@endforeach
                        </select>
                        <label class="relative w-28 shrink-0" data-pay="credit" hidden><input name="payment_days" type="number" min="1" max="365" class="input pe-12" dir="ltr" placeholder="30" value="{{ old('payment_days', $q->payment_days) }}" aria-label="{{ __('مدة الأجل بالأيام') }}"><span class="pointer-events-none absolute inset-y-0 end-3 flex items-center text-xs text-slate-500">{{ __('يوم') }}</span></label>
                        <label class="relative w-28 shrink-0" data-pay="advance" hidden><input name="advance_percent" type="number" min="1" max="99" step="0.01" class="input pe-8" dir="ltr" placeholder="30" value="{{ old('advance_percent', $q->advance_percent) }}" aria-label="{{ __('نسبة الدفعة المقدمة') }}"><span class="pointer-events-none absolute inset-y-0 end-3 flex items-center text-xs text-slate-500">%</span></label>
                    </div>
                    @error('payment_terms')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    @error('payment_days')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror</div>
                <div id="q-addr-box" hidden><label class="label" for="q-addr">{{ __('عنوان التسليم') }}</label>
                    <select id="q-addr" name="delivery_address_id" class="input"></select>
                    <p class="mt-1 truncate text-xs text-slate-500" id="q-addr-line"></p></div>
            </div>

            <div class="card xl:sticky xl:top-[calc(var(--stick,0px)+7rem)]">
                <table class="w-full text-sm">
                    <tr><td class="py-1 text-slate-500">{{ __('الإجمالي قبل الضريبة') }}</td><td class="py-1 text-end tabular-nums" id="t-sub">0.00</td></tr>
                    <tr><td class="py-1 text-slate-500">{{ __('الخصم والعروض') }}</td><td class="py-1 text-end tabular-nums" id="t-disc">0.00</td></tr>
                    <tr><td class="py-1 text-slate-500">{{ __('ضريبة القيمة المضافة') }}</td><td class="py-1 text-end tabular-nums" id="t-vat">0.00</td></tr>
                    <tr class="border-t border-slate-200 text-lg font-bold dark:border-slate-700"><td class="pt-2">{{ __('الإجمالي') }}</td><td class="pt-2 text-end tabular-nums" id="t-total">0.00</td></tr>
                </table>
                <div class="mt-4 grid gap-2">
                    @if ($isOrder)
                        <button class="btn btn-primary" name="after" value="order">{{ $editing ? __('حفظ أمر البيع') : __('حفظ كأمر بيع مسودة') }}</button>
                        <p class="text-xs text-slate-500">{{ __('يأخذ الأمر المسودة رقم SO ولا يحجز المخزون — تأكيده من صفحته يحجز الكميات.') }}</p>
                    @else
                        <button class="btn btn-primary" name="after" value="send">{{ __('حفظ وتجهيز للإرسال') }}</button>
                        <button class="btn btn-ghost" name="after" value="order">{{ __('حفظ وتحويل لأمر بيع مسودة') }}</button>
                        <button class="btn btn-ghost" name="after" value="draft">{{ __('حفظ كمسودة') }}</button>
                    @endif
                </div>
            </div>
        </div>
    </form>

    <template id="q-row">
        <tr>
            <td class="tabular-nums text-slate-500" data-n></td>
            <td><input type="hidden" data-f="product_id"><div class="font-medium" data-name></div><div class="text-xs text-emerald-600 dark:text-emerald-400" data-promo></div>
                <button type="button" class="text-xs text-slate-500 hover:underline" data-desc>+ {{ __('وصف') }}</button>
                <input data-f="description" class="input mt-1 !py-1 text-xs" maxlength="500" placeholder="{{ __('وصف إضافي (اختياري)') }}"></td>
            <td><select data-f="unit_id" class="input !px-2"></select></td>
            <td><input data-f="quantity" type="number" min="0.001" step="any" class="input !px-2 tabular-nums" required dir="ltr"></td>
            <td><input data-f="price" type="number" min="0" step="0.01" class="input !px-2 tabular-nums" dir="ltr" @disabled(! $canPrice)></td>
            <td><input data-f="discount" type="number" min="0" step="0.01" class="input !px-2 tabular-nums" dir="ltr" placeholder="0" @disabled(! $canDiscount)></td>
            <td class="text-end font-semibold tabular-nums" data-total>—</td>
            <td><button type="button" class="text-slate-400 hover:text-rose-600" data-del aria-label="{{ __('حذف') }}">✕</button></td>
        </tr>
    </template>

    <script>
        // شروط الدفع: مدة الأجل للآجل، ونسبة الدفعة المقدمة للمقدم
        function qPay() {
            const v = document.getElementById('q-pay').value;
            document.querySelectorAll('[data-pay]').forEach(el => { el.hidden = el.dataset.pay !== v; el.querySelector('input').required = el.dataset.pay === 'credit' && v === 'credit'; });
        }
        addEventListener('DOMContentLoaded', qPay);
        const qProducts = @json($products), qInitial = @json(array_values($rows));
        const body = document.getElementById('q-lines'), tpl = document.getElementById('q-row'), form = document.getElementById('qForm');
        const money = v => (+v || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));

        function addRow(p, v = {}) {
            const tr = tpl.content.firstElementChild.cloneNode(true);
            tr.querySelector('[data-name]').textContent = p.name;
            const f = n => tr.querySelector(`[data-f="${n}"]`);
            f('product_id').value = p.id;
            f('unit_id').innerHTML = `<option value="">${esc(p.unit)}</option>` + p.units.map(u => `<option value="${u.id}">${esc(u.name)} · ${u.factor} ${esc(p.unit)}</option>`).join('');
            f('unit_id').value = v.unit_id ?? '';
            f('quantity').value = v.quantity ?? 1;
            f('price').value = v.price ?? '';
            f('discount').value = v.discount ?? '';
            f('description').value = v.description ?? '';
            const desc = tr.querySelector('[data-desc]');
            if (!v.description) f('description').classList.add('hidden'); else desc.hidden = true;
            desc.onclick = () => { f('description').classList.remove('hidden'); f('description').focus(); desc.hidden = true; };
            tr.querySelector('[data-del]').onclick = () => { tr.remove(); renumber(); schedule(); };
            body.append(tr);
            renumber();
        }
        // أسماء الحقول بالترتيب items[0][..]، ورقم السطر
        function renumber() {
            [...body.children].forEach((tr, i) => {
                tr.querySelector('[data-n]').textContent = i + 1;
                tr.querySelectorAll('[data-f]').forEach(el => el.name = `items[${i}][${el.dataset.f}]`);
            });
            document.getElementById('q-empty').hidden = body.children.length > 0;
        }
        function payload() {
            return [...body.children].map(tr => Object.fromEntries([...tr.querySelectorAll('[data-f]')].filter(el => el.dataset.f !== 'description').map(el => [el.dataset.f, el.disabled ? '' : el.value])));
        }

        // معاينة من السيرفر (نفس حساب الفاتورة: العروض والضريبة وسعر الفرع)
        let timer, seq = 0;
        function schedule() { clearTimeout(timer); timer = setTimeout(preview, 300); }
        async function preview() {
            const n = ++seq, items = payload(), err = document.getElementById('q-err');
            const res = await fetch(@js(route('quotations.preview', [], false)), {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token())},
                body: JSON.stringify({branch_id: document.getElementById('q-branch').value, party_id: document.getElementById('q-party').value || null, price_list_id: document.getElementById('q-pl')?.value || null, items})});
            if (n !== seq) return;
            const data = await res.json().catch(() => ({}));
            err.classList.toggle('hidden', res.ok);
            if (!res.ok) { err.textContent = data.error || data.message || __('تحقق من الأسطر.'); return; }
            [...body.children].forEach((tr, i) => {
                const l = data.lines[i];
                tr.querySelector('[data-total]').textContent = l ? money(l.line_total) : '—';
                tr.querySelector('[data-promo]').textContent = [l?.price_list_id && l.base_price != null && Math.abs(l.base_price - l.list_price) > 0.004 ? `${data.price_list?.name ?? __('قائمة الأسعار')}: ${__('بدل')} ${money(l.base_price)}` : '', l?.promotion_name ? `${__('عرض:')} ${l.promotion_name} (−${money(l.promotion_discount)})` : ''].filter(Boolean).join(' · ');
                const price = tr.querySelector('[data-f="price"]');
                if (l) price.placeholder = money(l.list_price);
            });
            const info = document.getElementById('q-plinfo');
            if (info) info.textContent = data.price_list ? __('الأسعار حسب «:name».').replace(':name', data.price_list.name) : __('أسعار التجزئة.');
            const below = document.getElementById('q-below'), bl = data.below_cost || [];
            below.classList.toggle('hidden', !bl.length);
            below.innerHTML = bl.map(m => `<div>${esc(m)}</div>`).join('');
            const t = data.totals;
            document.getElementById('t-sub').textContent = money(t.subtotal);
            document.getElementById('t-disc').textContent = money(t.discount);
            document.getElementById('t-vat').textContent = money(t.vat);
            document.getElementById('t-total').textContent = money(t.total);
        }
        body.addEventListener('input', schedule);
        body.addEventListener('change', schedule);

        const pick = p => {
            const same = [...body.children].find(tr => +tr.querySelector('[data-f="product_id"]').value === p.id && !tr.querySelector('[data-f="unit_id"]').value);
            if (same) { const q = same.querySelector('[data-f="quantity"]'); q.value = +q.value + 1; } else addRow(p);
            schedule();
        };
        addEventListener('DOMContentLoaded', () => productFinder.attach(document.getElementById('q-search'), {items: qProducts, onPick: pick, add: @js(auth()->user()->can('stock') ? 'any' : false)}));

        // العميل المسجل يخفي حقول الاسم والجوال، والمستودع حسب الفرع
        const party = document.getElementById('q-party'), branch = document.getElementById('q-branch'), loc = document.getElementById('q-loc');
        const syncParty = () => document.querySelectorAll('[data-walkin]').forEach(el => el.hidden = !!party.value);
        const syncBranch = () => {
            [...loc.options].forEach(o => o.hidden = o.dataset.branch !== branch.value);
            if (loc.selectedOptions[0]?.hidden) loc.value = [...loc.options].find(o => !o.hidden)?.value ?? '';
        };
        // عناوين العميل المختار: الافتراضي يُختار تلقائيًا، والعميل بدون عناوين يخفي الحقل
        const qAddresses = @json($addresses), addr = document.getElementById('q-addr'), addrLine = document.getElementById('q-addr-line');
        let addrPick = @json(old('delivery_address_id', $q->delivery_address_id));
        const syncAddr = () => {
            const list = qAddresses[party.value] || [];
            document.getElementById('q-addr-box').hidden = !list.length;
            addr.innerHTML = '<option value="">— ' + esc(__('بدون عنوان (استلام من الفرع)')) + ' —</option>' + list.map(a => `<option value="${a.id}">${a.label.replace(/</g, '&lt;')}</option>`).join('');
            addr.value = list.some(a => a.id == addrPick) ? addrPick : (list.find(a => a.default)?.id ?? '');
            addrLine.textContent = list.find(a => a.id == addr.value)?.line || '';
        };
        addr.onchange = () => { addrPick = addr.value; addrLine.textContent = (qAddresses[party.value] || []).find(a => a.id == addr.value)?.line || ''; };
        party.onchange = () => { syncParty(); addrPick = null; syncAddr(); schedule(); };
        document.getElementById('q-pl')?.addEventListener('change', schedule);
        branch.onchange = () => { syncBranch(); schedule(); };
        syncParty(); syncBranch(); syncAddr();
        @if ($editing)
            form.addEventListener('submit', () => branch.disabled = false);
        @endif
        qInitial.forEach(v => { const p = qProducts.find(p => p.id === +v.product_id); if (p) addRow(p, v); });
        renumber();
        if (body.children.length) preview();
    </script>
</x-layouts.app>
