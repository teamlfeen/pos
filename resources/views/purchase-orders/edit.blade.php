@php $editing = $po->exists; @endphp
<x-layouts.app :title="$editing ? __('تعديل أمر الشراء :n', ['n' => $po->number]) : __('أمر شراء جديد')">
    <x-slot:actions>
        <a href="{{ $editing ? route('purchase-orders.show', $po) : route('purchase-orders.index') }}" class="btn btn-ghost">{{ __('رجوع') }}</a>
    </x-slot:actions>
    <form id="poForm" method="POST" action="{{ $editing ? route('purchase-orders.update', $po) : route('purchase-orders.store') }}" class="grid gap-4 xl:grid-cols-3">
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="space-y-4 xl:col-span-2">
            <div class="card grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="po-sup">{{ __('المورد') }}</label>
                    <select id="po-sup" name="party_id" class="input" required data-picker="supplier"><option value="">— {{ __('اختر') }} —</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" data-phone="{{ $s->phone }}" @selected(old('party_id', $po->party_id) == $s->id)>{{ $s->name }}{{ $s->vat_number ? '' : ' ('.__('غير مسجل ضريبيًا').')' }}</option>@endforeach</select></div>
                <div><label class="label" for="po-loc">{{ __('يستلم في') }}</label>
                    <select id="po-loc" name="location_id" class="input" required>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(old('location_id', $po->location_id) == $l->id)>{{ $l->branch->name }} — {{ $l->name }}</option>@endforeach</select>
                    @unless ($editing)<div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs"><button type="button" id="po-low" class="text-brand-600 hover:underline">{{ __('املأ من الأصناف التي وصلت حد الطلب') }}</button><button type="button" id="po-plan" class="text-brand-600 hover:underline" title="{{ __('حسب مبيعات آخر 30 يومًا، ليغطي شهرًا، بعد خصم المطلوب في الأوامر المفتوحة') }}">{{ __('املأ حسب سرعة البيع (يغطي شهرًا)') }}</button></div>@endunless</div>
                <div id="po-sb-box" class="sm:col-span-2" hidden><label class="label" for="po-sb">{{ __('فرع المورد') }}</label>
                    <select id="po-sb" name="supplier_branch_id" class="input"></select>
                    <p class="mt-1 truncate text-xs text-slate-500" id="po-sb-line"></p></div>
            </div>

            <div class="card">
                <div class="mb-3"><label class="label" for="po-search">{{ __('أضف صنفًا') }}</label>
                    <input id="po-search" class="input" list="po-products" placeholder="{{ __('اسم الصنف أو الرمز ثم Enter') }}" autocomplete="off"></div>
                <div class="overflow-x-auto">
                    <table class="table max-sm:[&_td]:px-1.5">
                        <thead><tr><th class="w-8">#</th><th class="min-w-40">{{ __('الصنف') }}</th><th class="w-36">{{ __('الوحدة') }}</th><th class="w-24">{{ __('الكمية') }}</th><th class="w-28">{{ __('التكلفة قبل الضريبة') }}</th><th class="text-end">{{ __('الإجمالي') }}</th><th></th></tr></thead>
                        <tbody id="po-lines"></tbody>
                    </table>
                </div>
                <div id="po-empty" class="py-6 text-center text-sm text-slate-500">{{ __('ابحث عن صنف وأضفه.') }}</div>
                <template id="po-row"><tr>
                    <td data-n class="text-slate-400 tabular-nums"></td>
                    <td><div data-name class="font-medium"></div><div data-hint class="text-xs text-slate-500"></div><div data-last class="text-xs text-slate-500"></div><input type="hidden" data-f="product_id"></td>
                    <td><select data-f="unit_id" class="input !px-2 !py-1 text-sm"></select></td>
                    <td><input data-f="quantity" type="number" step="any" min="0.001" class="input !px-2 !py-1 text-sm" dir="ltr"></td>
                    <td><input data-f="unit_cost" type="number" step="0.0001" min="0" class="input !px-2 !py-1 text-sm" dir="ltr"></td>
                    <td data-total class="text-end tabular-nums"></td>
                    <td><button type="button" data-del class="text-rose-600" aria-label="{{ __('حذف') }}">✕</button></td>
                </tr></template>
            </div>

            <div class="card grid gap-3 sm:grid-cols-2">
                <div><label class="label">{{ __('ملاحظات للمورد') }}</label><textarea name="notes" rows="3" class="input">{{ old('notes', $po->notes) }}</textarea></div>
                <div><label class="label">{{ __('الشروط') }}</label><textarea name="terms" rows="3" class="input">{{ old('terms', $po->terms ?? $defaultTerms) }}</textarea></div>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card grid gap-3">
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="label">{{ __('تاريخ الأمر') }}</label><input name="order_date" type="date" class="input" dir="ltr" value="{{ old('order_date', $po->order_date?->toDateString() ?? now(config('app.display_timezone'))->toDateString()) }}"></div>
                    <div><label class="label">{{ __('التسليم المتوقع') }}</label><input name="expected_on" type="date" class="input" dir="ltr" value="{{ old('expected_on', $po->expected_on?->toDateString()) }}"></div>
                </div>
                <div><label class="label">{{ __('رقم عرض المورد (اختياري)') }}</label><input name="supplier_reference" class="input" dir="ltr" maxlength="60" value="{{ old('supplier_reference', $po->supplier_reference) }}"></div>
                <div><label class="label">{{ __('شروط الدفع') }}</label><input name="payment_terms" class="input" maxlength="120" list="po-terms" value="{{ old('payment_terms', $po->payment_terms) }}" placeholder="{{ __('مثال: آجل 30 يوم') }}">
                    <datalist id="po-terms"><option value="{{ __('نقدًا عند الاستلام') }}"><option value="{{ __('آجل 30 يوم') }}"><option value="{{ __('آجل 60 يوم') }}"><option value="{{ __('50% مقدم و50% عند الاستلام') }}"></datalist></div>
            </div>
            <div class="card space-y-1.5 text-sm">
                @if (request()->attributes->get('plan_note'))<div class="mb-2 rounded-lg bg-slate-100 p-2 text-xs dark:bg-slate-800">{{ request()->attributes->get('plan_note') }}</div>@endif
                @if ($fromRequests->isNotEmpty())
                    <div class="mb-2 rounded-lg bg-slate-100 p-2 text-xs dark:bg-slate-800">{{ __('من طلبات الشراء:') }} @foreach ($fromRequests as $r)<a href="{{ route('purchase-requests.show', $r->id) }}" class="font-medium hover:underline" dir="ltr">{{ $r->number }}</a>@if (! $loop->last){{ __('، ') }}@endif<input type="hidden" name="purchase_request_ids[]" value="{{ $r->id }}">@endforeach — {{ __('تتحول إلى «تم الطلب» عند الحفظ.') }}</div>
                @endif
                <div class="flex justify-between"><span class="text-slate-500">{{ __('قبل الضريبة') }}</span><span id="t-sub" class="tabular-nums">0.00</span></div>
                <div class="flex justify-between"><span class="text-slate-500">{{ __('ضريبة المدخلات') }}</span><span id="t-vat" class="tabular-nums">0.00</span></div>
                <div class="flex justify-between border-t border-slate-200 pt-2 text-lg font-bold dark:border-slate-700"><span>{{ __('الإجمالي') }}</span><span id="t-total" class="tabular-nums">0.00</span></div>
                <p class="pt-1 text-xs text-slate-500">{{ __('الضريبة حسب الصنف؛ المورد غير المسجل بدون ضريبة. التكلفة الافتراضية = آخر سعر من المورد نفسه، وإن لم يوجد فمتوسط التكلفة الحالي.') }}</p>
                @if ($errors->any())<div class="rounded-lg bg-rose-50 p-2 text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif
                <div class="grid gap-2 pt-2">
                    <button name="then" value="send" class="btn btn-primary">{{ __('حفظ وتجهيز للإرسال') }}</button>
                    <button name="then" value="draft" class="btn btn-ghost">{{ __('حفظ كمسودة') }}</button>
                </div>
            </div>
        </div>
    </form>

    <script>
        const poProducts = @json($products), poInitial = @json(array_values($rows));
        const body = document.getElementById('po-lines'), tpl = document.getElementById('po-row');
        const money = v => (+v || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
        const supplierVat = () => !(document.getElementById('po-sup').selectedOptions[0]?.textContent || '').includes(__('غير مسجل ضريبيًا'));

        let lastCosts = {};
        const dmy = d => String(d).slice(5, 10).split('-').reverse().join('/');
        const factorOf = tr => { const p = poProducts.find(x => x.id === +tr.dataset.id), u = p.units.find(x => x.id === +tr.querySelector('[data-f="unit_id"]').value); return u ? u.factor : 1; };
        function lastHint(tr) {
            const el = tr.querySelector('[data-last]'), l = lastCosts[tr.dataset.id], k = factorOf(tr);
            el.innerHTML = '';
            if (!l) return;
            const part = (label, cost, cls) => {
                const b = document.createElement('button');
                b.type = 'button'; b.className = `me-2 block text-start hover:underline ${cls}`; b.title = __('استخدم هذا السعر');
                b.textContent = `${label} ${money(cost * k)}`;
                b.onclick = () => { tr.querySelector('[data-f="unit_cost"]').value = +(cost * k).toFixed(4); calc(); };
                el.append(b);
            };
            if (l.cost !== null) part(__('آخر سعر (:d):').replace(':d', dmy(l.date)), l.cost, 'text-slate-600 dark:text-slate-300');
            if (l.best) part((l.cost !== null ? __('أرخص (:s):') : __('آخر سعر عند :s:')).replace(':s', l.best.supplier), l.best.cost, 'text-emerald-700 dark:text-emerald-400');
            const c = +tr.querySelector('[data-f="unit_cost"]').value, ref = l.cost !== null ? l.cost * k : null;
            if (ref && c && Math.abs(c - ref) / ref >= 0.005) {
                const d = document.createElement('span');
                d.className = c > ref ? 'text-rose-600' : 'text-emerald-700 dark:text-emerald-400';
                d.textContent = `${c > ref ? '▲' : '▼'} ${Math.abs((c - ref) / ref * 100).toFixed(1)}% ${__('عن آخر سعر')}`;
                el.append(d);
            }
        }
        async function loadLastCosts() {
            const sup = document.getElementById('po-sup').value;
            lastCosts = {};
            if (sup) {
                const url = new URL(@js(route('purchase-orders.last-costs')), location.origin);
                url.searchParams.set('supplier', sup);
                try { lastCosts = await (await fetch(url, {headers: {Accept: 'application/json'}})).json(); } catch (e) {}
            }
            [...body.children].forEach(lastHint);
        }

        function addRow(p, v = {}) {
            const tr = tpl.content.firstElementChild.cloneNode(true), f = n => tr.querySelector(`[data-f="${n}"]`);
            tr.dataset.id = p.id;
            tr.querySelector('[data-name]').textContent = p.name;
            tr.querySelector('[data-hint]').textContent = `${__('الرصيد')} ${p.stock} ${p.unit}` + (p.sku ? ` · ${p.sku}` : '');
            f('product_id').value = p.id;
            f('unit_id').innerHTML = `<option value="">${esc(p.unit)}</option>` + p.units.map(u => `<option value="${u.id}">${esc(u.name)} · ${u.factor}</option>`).join('');
            f('unit_id').value = v.unit_id ?? (p.units.find(u => u.default)?.id ?? '');
            f('quantity').value = v.quantity ?? 1;
            const cost = () => { const u = p.units.find(x => x.id === +f('unit_id').value), l = lastCosts[p.id]; return l && l.cost !== null ? l.cost * (u ? u.factor : 1) : (u ? u.cost : p.cost); };
            f('unit_cost').value = v.unit_cost ?? (+cost().toFixed(2));
            f('unit_id').addEventListener('change', () => { f('unit_cost').value = +cost().toFixed(2); calc(); });
            lastHint(tr);
            tr.querySelector('[data-del]').onclick = () => { tr.remove(); renumber(); calc(); };
            body.append(tr);
            renumber();
        }
        function renumber() {
            [...body.children].forEach((tr, i) => {
                tr.querySelector('[data-n]').textContent = i + 1;
                tr.querySelectorAll('[data-f]').forEach(el => el.name = `items[${i}][${el.dataset.f}]`);
            });
            document.getElementById('po-empty').hidden = body.children.length > 0;
        }
        function calc() {
            let sub = 0, vat = 0;
            [...body.children].forEach(tr => {
                const p = poProducts.find(x => x.id === +tr.dataset.id), q = +tr.querySelector('[data-f="quantity"]').value || 0, c = +tr.querySelector('[data-f="unit_cost"]').value || 0;
                const net = Math.round(q * c * 100) / 100, v = supplierVat() ? Math.round(net * p.vat) / 100 : 0;
                sub += net; vat += v;
                tr.querySelector('[data-total]').textContent = money(net + v);
                lastHint(tr);
            });
            document.getElementById('t-sub').textContent = money(sub);
            document.getElementById('t-vat').textContent = money(vat);
            document.getElementById('t-total').textContent = money(sub + vat);
        }
        body.addEventListener('input', calc);
        // فروع المورد المختار: الافتراضي يُختار تلقائيًا، والمورد بدون فروع يخفي الحقل
        const poBranches = @json($branches), sbSel = document.getElementById('po-sb'), sbLine = document.getElementById('po-sb-line');
        let sbPick = @json(old('supplier_branch_id', $po->supplier_branch_id));
        const syncSb = () => {
            const list = poBranches[document.getElementById('po-sup').value] || [];
            document.getElementById('po-sb-box').hidden = !list.length;
            sbSel.innerHTML = `<option value="">— ${__('بدون تحديد فرع')} —</option>` + list.map(a => `<option value="${a.id}">${a.label.replace(/</g, '&lt;')}</option>`).join('');
            sbSel.value = list.some(a => a.id == sbPick) ? sbPick : (list.find(a => a.default)?.id ?? '');
            sbLine.textContent = list.find(a => a.id == sbSel.value)?.line || '';
        };
        sbSel.onchange = () => { sbPick = sbSel.value; sbLine.textContent = (poBranches[document.getElementById('po-sup').value] || []).find(a => a.id == sbSel.value)?.line || ''; };
        syncSb();
        document.getElementById('po-sup').addEventListener('change', () => { sbPick = null; syncSb(); calc(); loadLastCosts(); });

        const pick = p => {
            const same = [...body.children].find(tr => +tr.dataset.id === p.id);
            if (same) { const q = same.querySelector('[data-f="quantity"]'); q.value = +q.value + 1; } else addRow(p);
            calc();
        };
        addEventListener('DOMContentLoaded', () => productFinder.attach(document.getElementById('po-search'), {items: poProducts, onPick: pick, add: @js(auth()->user()->can('stock') ? 'stock' : false),
            supplier: () => document.querySelector('[name=party_id]')?.value, // الصنف الجديد من أمر الشراء ينطلب من نفس المورد
            meta: p => [p.sku && '#' + p.sku, p.unit, __('التكلفة') + ' ' + money(p.cost), __('المتوفر') + ' ' + (+p.stock || 0)].filter(Boolean).join(' · ')}));
        ['low', 'plan'].forEach(k => { const b = document.getElementById('po-' + k); if (b) b.onclick = () => {
            const url = new URL(@js(route('purchase-orders.create')), location.origin);
            url.searchParams.set(k, document.getElementById('po-loc').value);
            const sup = document.getElementById('po-sup').value; if (sup) url.searchParams.set('supplier', sup);
            location.href = url;
        }; });
        poInitial.forEach(v => { const p = poProducts.find(p => p.id === +v.product_id); if (p) addRow(p, v); });
        renumber(); calc(); loadLastCosts();
    </script>
</x-layouts.app>
