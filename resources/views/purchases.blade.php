<x-layouts.app :title="__('المشتريات')">
    <x-slot:actions><a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null]) }}" class="btn btn-ghost" title="{{ __('تصدير المشتريات إلى Excel بالفترة والتصفية الحاليتين') }}">{{ __('تصدير Excel') }}</a><button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-new').showModal()">+ {{ __('فاتورة مشتريات') }}</button></x-slot:actions>
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat :label="__('فواتير المشتريات')" :value="$stats['count']" :hint="$range->label()" />
        <x-stat :label="__('إجمالي المشتريات')" :value="$stats['total']" money />
        <x-stat :label="__('مرتجعات المشتريات')" :value="$stats['returns']" money tone="bad" />
        <x-stat :label="__('ضريبة المدخلات')" :value="$stats['vat']" money />
        <x-stat :label="__('غير مدفوع للموردين')" :value="$stats['due']" money :tone="$stats['due'] > 0 ? 'warn' : null" />
    </div>
    <x-filter-bar :range="$range" :search="__('رقم الفاتورة أو رقم فاتورة المورد')">
        <div><label class="label !text-xs">{{ __('المورد') }}</label><select name="supplier" class="input !w-48" data-picker="supplier" data-picker-add="0"><option value="">{{ __('كل الموردين') }}</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" data-phone="{{ $s->phone }}" @selected(request('supplier') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        @if ($branches->count() > 1)<div><label class="label !text-xs">{{ __('الفرع') }}</label><select name="branch" class="input !w-44"><option value="">{{ __('كل الفروع') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(request('branch') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>@endif
        <div><label class="label !text-xs">{{ __('الدفع') }}</label><select name="payment" class="input !w-32"><option value="">{{ __('الكل') }}</option>@foreach (['paid' => 'مدفوعة', 'partial' => 'جزئي', 'unpaid' => 'آجل'] as $k => $l)<option value="{{ $k }}" @selected(request('payment') === $k)>{{ __($l) }}</option>@endforeach</select></div>
    </x-filter-bar>
    <div>
        <div class="card overflow-x-auto">
            <table class="table" data-cols="purchases">
                <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('المورد') }}</th><th>{{ __('المستلم في') }}</th><th>{{ __('الدفع') }}</th><th class="text-end">{{ __('الإجمالي') }}</th></tr></thead>
                <tbody>
                @forelse ($purchases as $p)
                    <tr>
                        <td dir="ltr" class="text-start"><a href="{{ route('purchases.show', $p) }}" class="font-medium hover:underline">{{ $p->number }}</a>@if ($p->supplier_invoice_number)<div class="text-xs text-slate-500">{{ $p->supplier_invoice_number }}</div>@endif</td>
                        <td class="tabular-nums text-slate-500">{{ $p->purchase_date->format('Y-m-d') }}</td>
                        <td>{{ $p->supplier->name }}</td>
                        <td class="text-slate-500">{{ $p->location->branch->name }} · {{ $p->location->name }}</td>
                        <td><span @class(['badge', 'badge-good' => $p->payment_status === 'paid', 'badge-warn' => $p->payment_status !== 'paid'])>{{ __(['paid' => 'مدفوعة', 'partial' => 'جزئي', 'unpaid' => 'آجل', 'credit' => 'خصم من الرصيد'][$p->payment_status] ?? $p->payment_status) }}</span>@if ($p->kind === 'purchase_return') <span class="badge badge-bad">{{ __('مردود') }}</span>@endif</td>
                        <td @class(['text-end font-semibold tabular-nums', 'text-rose-600 dark:text-rose-400' => $p->kind === 'purchase_return'])><bdi dir="ltr">{{ $p->kind === 'purchase_return' ? '-' : '' }}{{ number_format((float) $p->total, 2) }}</bdi></td>
                    </tr>
                @empty
                    <x-empty-row cols="6">{{ __('لا توجد مشتريات بعد') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
            <div class="mt-4">{{ $purchases->links() }}</div>
        </div>

        <dialog id="dlg-new" class="m-auto w-full max-w-xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ route('purchases.store') }}" class="space-y-3 p-6 max-h-[90vh] overflow-y-auto">
            <button type="button" class="float-left text-slate-400 hover:text-slate-900 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            @csrf
            <div class="font-bold">{{ __('فاتورة مشتريات') }}</div>
            <div class="grid grid-cols-2 gap-2">
                <select name="party_id" class="input" required data-picker="supplier"><option value="">{{ __('المورد…') }}</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" data-phone="{{ $s->phone }}" data-vat="{{ $s->vat_number ? 1 : 0 }}" data-iban="{{ $s->iban }}" @selected(old('party_id') == $s->id)>{{ $s->name }}{{ $s->vat_number ? '' : ' ('.__('غير مسجل ضريبيًا').')' }}</option>@endforeach</select>
                <input name="supplier_invoice_number" value="{{ old('supplier_invoice_number') }}" class="input" placeholder="{{ __('رقم فاتورة المورد') }}">
                <select name="location_id" class="input col-span-2" required>@foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select>
                <label class="col-span-2 text-xs text-slate-500">{{ __('تاريخ الفاتورة') }}<input type="date" name="purchase_date" value="{{ old('purchase_date', now()->toDateString()) }}" class="input mt-1"></label>
            </div>
            <div class="hidden grid-cols-8 gap-2 px-1 text-xs text-slate-500 sm:grid"><span class="col-span-3">{{ __('الصنف') }}</span><span class="col-span-2">{{ __('الوحدة') }}</span><span>{{ __('الكمية') }}</span><span class="col-span-2">{{ __('تكلفة الوحدة') }}</span></div>
            <div id="pItems" class="space-y-2"></div>
            <button type="button" class="btn btn-ghost w-full" onclick="addPItem()">+ {{ __('صنف') }}</button>
            <div class="flex justify-between text-sm font-semibold"><span>{{ __('الإجمالي شامل الضريبة') }}</span><span id="pTotal" class="tabular-nums">0.00</span></div>
            {{-- الدفع: نقدًا من أي صندوق، أو تحويل بنكي، أو آجل (اشترِ الآن وادفع لاحقًا). الحقول حسب الاختيار، وأي مبلغ أقل من الإجمالي يبقى آجلًا --}}
            <fieldset id="pPay" class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                <legend class="px-1 text-sm font-medium">{{ __('طريقة الدفع') }}</legend>
                <div class="grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup">
                    @foreach (['cash' => __('نقدًا'), 'transfer' => __('تحويل بنكي'), 'later' => __('ادفع لاحقًا')] as $k => $l)
                        <label class="cursor-pointer"><input type="radio" name="pay_mode" value="{{ $k }}" class="peer sr-only" @checked(old('pay_mode', 'cash') === $k)><span class="block rounded-lg px-2 py-1.5 text-center text-slate-600 peer-checked:bg-white peer-checked:font-semibold peer-checked:text-slate-900 peer-checked:shadow-sm peer-focus-visible:ring-2 peer-focus-visible:ring-slate-400 dark:text-slate-300 dark:peer-checked:bg-slate-950 dark:peer-checked:text-white">{{ $l }}</span></label>
                    @endforeach
                </div>
                <div class="mt-3 grid grid-cols-2 gap-2">
                    <div data-pay="cash" class="col-span-2">
                        <label class="label" for="pReg">{{ __('الصندوق الذي يصرف النقد') }}</label>
                        <select id="pReg" name="cash_register_id" class="input">
                            @foreach ($registers->groupBy(fn ($r) => $r->branch->name) as $bName => $regs)<optgroup label="{{ $bName }}">@foreach ($regs as $r)<option value="{{ $r->id }}" @selected(old('cash_register_id') == $r->id)>{{ $r->name }}</option>@endforeach</optgroup>@endforeach
                        </select>
                        <input type="hidden" name="payments[0][method]" value="cash">
                    </div>
                    <div data-pay="transfer">
                        <label class="label" for="pAcc">{{ __('من حساب') }}</label>
                        <select id="pAcc" name="payments[0][financial_account_id]" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                        <input type="hidden" name="payments[0][method]" value="transfer">
                    </div>
                    <div data-pay="transfer"><label class="label" for="pRef">{{ __('رقم التحويل') }}</label><input id="pRef" name="payments[0][reference]" class="input" dir="ltr" maxlength="100"></div>
                    <div data-pay="transfer" id="pIban" class="col-span-2 hidden rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:bg-slate-800/60 dark:text-slate-300"></div>
                    <div data-pay="cash transfer" class="col-span-2">
                        <label class="label" for="pAmt">{{ __('المبلغ المدفوع الآن') }}</label>
                        <input id="pAmt" name="payments[0][amount]" type="number" step="0.01" min="0" class="input tabular-nums" value="{{ old('payments.0.amount') }}">
                        <div id="pRest" class="mt-1 text-xs text-slate-500"></div>
                    </div>
                    <div data-pay="later" class="col-span-2 text-xs text-slate-500">{{ __('يُسجَّل الإجمالي دينًا للمورد، ويُسدَّد لاحقًا من صفحة الفاتورة أو بسند صرف.') }}</div>
                    <div id="pDue" class="col-span-2">
                        <label class="label" for="pDueIn">{{ __('تاريخ الاستحقاق') }} <span class="font-normal text-slate-400">({{ __('اتركه فارغًا ليُحسب من مدة سداد المورد') }})</span></label>
                        <input id="pDueIn" type="date" name="due_date" value="{{ old('due_date') }}" class="input">
                    </div>
                </div>
            </fieldset>
            <textarea name="notes" class="input" rows="2" placeholder="{{ __('ملاحظات') }}"></textarea>
            <button class="btn btn-primary w-full">{{ __('حفظ واستلام للمخزون') }}</button>
        </form>
        </dialog>
        @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-new').showModal())</script>@endif
    </div>
    <script>
        const pProducts = @json($products);
        // صنف جديد أُضيف من قائمة الاختيار: يدخل قائمة الصفحة قبل اختياره (الوحدات والتكلفة والضريبة)
        document.addEventListener('picker:created', e => { if (!pProducts.some(p => p.id === e.detail.id)) pProducts.push(e.detail); });
        let pN = 0;
        function addPItem() {
            const i = pN++, row = document.createElement('div');
            row.className = 'grid grid-cols-6 gap-2 sm:grid-cols-8';
            row.innerHTML = `<select name="items[${i}][product_id]" class="input col-span-6 sm:col-span-3" data-picker="product" data-picker-add="{{ auth()->user()->can('stock') ? 1 : 0 }}">${pProducts.map(p => `<option value="${p.id}" data-vat="${p.vat}">${p.name.replace(/</g, '&lt;')}${p.sku ? ' · #' + p.sku : ''}</option>`).join('')}</select>
                <select name="items[${i}][unit_id]" class="input col-span-2" title="${__('وحدة الشراء')}"></select>
                <input name="items[${i}][quantity]" type="number" min="0" step="any" value="1" class="input col-span-2 sm:col-span-1" title="${__('الكمية')}" placeholder="${__('الكمية')}" dir="ltr">
                <input name="items[${i}][unit_cost]" type="number" min="0" step="0.0001" class="input col-span-2" title="${__('تكلفة الوحدة قبل الضريبة')}" placeholder="${__('التكلفة')}" dir="ltr">
                <div class="col-span-6 grid min-w-0 sm:col-span-8 grid-cols-1 gap-2 rounded-lg bg-slate-50 p-2 sm:grid-cols-2 dark:bg-slate-800/60" data-batch hidden>
                    <input name="items[${i}][batch_no]" class="input !py-1.5" placeholder="${__('رقم الدفعة')}" maxlength="40" dir="ltr" aria-label="${__('رقم الدفعة')}">
                    <label class="flex min-w-0 items-center gap-2 text-xs text-slate-500"><span class="shrink-0">${__('ينتهي')}</span><input name="items[${i}][expires_on]" type="date" class="input min-w-0 flex-1 !py-1.5" aria-label="${__('تاريخ الانتهاء')}"></label>
                </div>
                <div class="col-span-6 min-w-0 space-y-1 rounded-lg bg-slate-50 p-2 sm:col-span-8 dark:bg-slate-800/60" data-serials hidden>
                    <textarea name="items[${i}][serials]" rows="2" class="input !py-1.5 font-mono text-xs placeholder:font-sans" dir="ltr" placeholder="${__('الأرقام التسلسلية / IMEI — رقم في كل سطر (امسح بالقارئ)')}" aria-label="${__('الأرقام التسلسلية')}"></textarea>
                    <div class="text-xs text-slate-500" data-serial-count></div>
                </div>`;
            const [ps, us] = row.querySelectorAll('select'), cost = row.querySelector('[name$="[unit_cost]"]');
            // وحدات الصنف: الأساسية + علبة/كرتون، وتكلفة الوحدة المختارة
            const fillUnits = () => {
                const p = pProducts.find(x => x.id === +ps.value);
                // لا أصناف مخزنية قابلة للشراء بعد (منشأة جديدة أو مطعم بلا خامات): يبقى السطر فارغًا حتى يُضاف صنف من القائمة
                if (!p) { us.innerHTML = ''; cost.value = ''; return; }
                us.innerHTML = `<option value="" data-cost="${p.cost}">${p.unit}</option>` + p.units.map(u => `<option value="${u.id}" data-cost="${u.cost}" ${u.default ? 'selected' : ''}>${u.name.replace(/</g, '&lt;')} · ${u.factor} ${p.unit}</option>`).join('');
                us.classList.toggle('opacity-60', !p.units.length);
                // الصنف المتتبَّع: رقم الدفعة وتاريخ الانتهاء إلزامي، والمرقم تسلسليًا: الدفعة اختيارية (للاستدعاء بالدفعة)
                const b = row.querySelector('[data-batch]'), lot = b.querySelector('input');
                b.hidden = !p.batches && !p.serials;
                b.querySelectorAll('input').forEach(el => el.required = p.batches);
                b.querySelector('label').hidden = !p.batches;
                lot.placeholder = p.batches ? __('رقم الدفعة') : __('رقم الدفعة من المصنع (اختياري)');
                row.querySelector('[data-serials]').hidden = !p.serials;
                row.querySelector('[data-serials] textarea').required = p.serials;
                countSerials();
                cost.value = (+us.selectedOptions[0].dataset.cost).toFixed(2);
            };
            // عدّاد الأرقام مقابل عدد القطع (الكمية × معامل الوحدة)
            const countSerials = () => {
                const box = row.querySelector('[data-serials]');
                if (box.hidden) return;
                const factor = +(pProducts.find(x => x.id === +ps.value)?.units.find(u => u.id === +us.value)?.factor || 1);
                const need = Math.round((+row.querySelector('[name$="[quantity]"]').value || 0) * factor);
                const list = [...new Set(box.querySelector('textarea').value.split(/[\s,;،]+/).map(s => s.trim().toUpperCase()).filter(Boolean))];
                const out = box.querySelector('[data-serial-count]');
                out.textContent = __(':n من :need قطعة').replace(':need', need).replace(':n', list.length) + (list.length === need ? ' ✓' : '');
                out.className = 'text-xs ' + (list.length === need ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400');
            };
            row.addEventListener('input', countSerials);
            ps.onchange = fillUnits;
            us.onchange = () => { cost.value = (+us.selectedOptions[0].dataset.cost).toFixed(2); countSerials(); };
            fillUnits();
            document.getElementById('pItems').append(row);
            window.picker?.enhance(ps);
        }
        // الإجمالي التقديري: ضريبة كل صنف، والمورد غير المسجل بدون ضريبة
        const pTotal = () => {
            const sup = document.querySelector('#dlg-new [name="party_id"]').selectedOptions[0];
            const taxed = sup?.dataset.vat !== '0';
            let t = 0;
            document.querySelectorAll('#pItems > div').forEach(r => {
                const net = (+r.querySelector('[name$="[quantity]"]').value || 0) * (+r.querySelector('[name$="[unit_cost]"]').value || 0);
                t += net * (1 + (taxed ? +r.querySelector('[name$="[product_id]"]').selectedOptions[0].dataset.vat : 0) / 100);
            });
            document.getElementById('pTotal').textContent = t.toFixed(2);
            pPay(t);
        };
        // الدفع: الحقول حسب الطريقة (المخفية معطّلة فلا تُرسل)، والمبلغ يتبع الإجمالي حتى يعدّله المستخدم، والمتبقي آجل
        const pAmt = document.getElementById('pAmt');
        let pAmtTouched = pAmt.value !== '';
        pAmt.addEventListener('input', () => (pAmtTouched = true));
        const pPay = (total) => {
            const box = document.getElementById('pPay'), mode = box.querySelector('[name="pay_mode"]:checked')?.value || 'cash';
            box.querySelectorAll('[data-pay]').forEach(el => {
                const on = el.dataset.pay.split(' ').includes(mode);
                el.hidden = !on;
                el.querySelectorAll('input,select').forEach(i => (i.disabled = !on));
            });
            if (!pAmtTouched && mode !== 'later') pAmt.value = total ? total.toFixed(2) : '';
            pAmt.max = total ? total.toFixed(2) : '';
            const rest = mode === 'later' ? total : Math.max(0, total - (+pAmt.value || 0));
            document.getElementById('pRest').textContent = rest > 0.005 && mode !== 'later' ? __('المتبقي :amount يصبح آجلًا على المورد').replace(':amount', rest.toFixed(2)) : '';
            document.getElementById('pDue').hidden = !(rest > 0.005 || mode === 'later');
            const iban = document.querySelector('#dlg-new [name="party_id"]').selectedOptions[0]?.dataset.iban, ib = document.getElementById('pIban');
            ib.classList.toggle('hidden', !iban);
            ib.textContent = iban ? __('آيبان المورد:') + ' ' + iban.replace(/(.{4})/g, '$1 ').trim() : '';
        };
        document.addEventListener('input', pTotal);
        document.addEventListener('change', pTotal);
        addPItem();
    </script>
</x-layouts.app>
