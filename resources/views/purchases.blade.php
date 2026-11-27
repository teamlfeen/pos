<x-layouts.app title="المشتريات">
    <x-slot:actions><a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null]) }}" class="btn btn-ghost" title="تصدير المشتريات إلى Excel بالفترة والتصفية الحاليتين">تصدير Excel</a><button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-new').showModal()">+ فاتورة مشتريات</button></x-slot:actions>
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat label="فواتير المشتريات" :value="$stats['count']" :hint="$range->label()" />
        <x-stat label="إجمالي المشتريات" :value="$stats['total']" money />
        <x-stat label="مرتجعات المشتريات" :value="$stats['returns']" money tone="bad" />
        <x-stat label="ضريبة المدخلات" :value="$stats['vat']" money />
        <x-stat label="غير مدفوع للموردين" :value="$stats['due']" money :tone="$stats['due'] > 0 ? 'warn' : null" />
    </div>
    <x-filter-bar :range="$range" search="رقم الفاتورة أو رقم فاتورة المورد">
        <div><label class="label !text-xs">المورد</label><select name="supplier" class="input !w-48" data-picker="supplier" data-picker-add="0"><option value="">كل الموردين</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(request('supplier') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        @if ($branches->count() > 1)<div><label class="label !text-xs">الفرع</label><select name="branch" class="input !w-44"><option value="">كل الفروع</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(request('branch') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>@endif
        <div><label class="label !text-xs">الدفع</label><select name="payment" class="input !w-32"><option value="">الكل</option>@foreach (['paid' => 'مدفوعة', 'partial' => 'جزئي', 'unpaid' => 'آجل'] as $k => $l)<option value="{{ $k }}" @selected(request('payment') === $k)>{{ $l }}</option>@endforeach</select></div>
    </x-filter-bar>
    <div>
        <div class="card overflow-x-auto">
            <table class="table" data-cols="purchases">
                <thead><tr><th>الرقم</th><th>التاريخ</th><th>المورد</th><th>المستلم في</th><th>الدفع</th><th class="text-end">الإجمالي</th></tr></thead>
                <tbody>
                @forelse ($purchases as $p)
                    <tr>
                        <td dir="ltr" class="text-start"><a href="{{ route('purchases.show', $p) }}" class="font-medium hover:underline">{{ $p->number }}</a>@if ($p->supplier_invoice_number)<div class="text-xs text-slate-500">{{ $p->supplier_invoice_number }}</div>@endif</td>
                        <td class="tabular-nums text-slate-500">{{ $p->purchase_date->format('Y-m-d') }}</td>
                        <td>{{ $p->supplier->name }}</td>
                        <td class="text-slate-500">{{ $p->location->branch->name }} · {{ $p->location->name }}</td>
                        <td><span @class(['badge', 'badge-good' => $p->payment_status === 'paid', 'badge-warn' => $p->payment_status !== 'paid'])>{{ ['paid' => 'مدفوعة', 'partial' => 'جزئي', 'unpaid' => 'آجل', 'credit' => 'خصم من الرصيد'][$p->payment_status] ?? $p->payment_status }}</span>@if ($p->kind === 'purchase_return') <span class="badge badge-bad">مردود</span>@endif</td>
                        <td @class(['text-end font-semibold tabular-nums', 'text-rose-600 dark:text-rose-400' => $p->kind === 'purchase_return'])><bdi dir="ltr">{{ $p->kind === 'purchase_return' ? '-' : '' }}{{ number_format((float) $p->total, 2) }}</bdi></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-slate-500">لا توجد مشتريات مطابقة للتصفية.</td></tr>
                @endforelse
                </tbody>
            </table>
            <div class="mt-4">{{ $purchases->links() }}</div>
        </div>

        <dialog id="dlg-new" class="m-auto w-full max-w-xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ route('purchases.store') }}" class="space-y-3 p-6 max-h-[90vh] overflow-y-auto">
            <button type="button" class="float-left text-slate-400 hover:text-slate-900 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button>
            @csrf
            <div class="font-bold">فاتورة مشتريات</div>
            <div class="grid grid-cols-2 gap-2">
                <select name="party_id" class="input" required data-picker="supplier"><option value="">المورد…</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" data-vat="{{ $s->vat_number ? 1 : 0 }}" @selected(old('party_id') == $s->id)>{{ $s->name }}{{ $s->vat_number ? '' : ' (غير مسجل ضريبيًا)' }}</option>@endforeach</select>
                <input name="supplier_invoice_number" value="{{ old('supplier_invoice_number') }}" class="input" placeholder="رقم فاتورة المورد">
                <select name="location_id" class="input col-span-2" required>@foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select>
                <label class="text-xs text-slate-500">تاريخ الفاتورة<input type="date" name="purchase_date" value="{{ old('purchase_date', now()->toDateString()) }}" class="input mt-1"></label>
                <label class="text-xs text-slate-500">تاريخ الاستحقاق <span class="text-slate-400">(اتركه فارغًا ليُحسب من مدة سداد المورد)</span><input type="date" name="due_date" value="{{ old('due_date') }}" class="input mt-1"></label>
            </div>
            <div class="hidden grid-cols-8 gap-2 px-1 text-xs text-slate-500 sm:grid"><span class="col-span-3">الصنف</span><span class="col-span-2">الوحدة</span><span>الكمية</span><span class="col-span-2">تكلفة الوحدة</span></div>
            <div id="pItems" class="space-y-2"></div>
            <button type="button" class="btn btn-ghost w-full" onclick="addPItem()">+ صنف</button>
            <div class="flex justify-between text-sm font-semibold"><span>الإجمالي شامل الضريبة</span><span id="pTotal" class="tabular-nums">0.00</span></div>
            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                <div class="mb-2 text-sm font-medium">الدفع (يصبح الباقي آجلًا على المورد)</div>
                <div class="grid grid-cols-2 gap-2">
                    <input type="hidden" name="payments[0][method]" value="cash">
                    <input name="payments[0][amount]" type="number" step="0.01" min="0" class="input" placeholder="نقدًا من الصندوق">
                    <select name="cash_register_id" class="input"><option value="">الصندوق…</option>@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->branch->code }} · {{ $r->name }}</option>@endforeach</select>
                    <input type="hidden" name="payments[1][method]" value="transfer">
                    <input name="payments[1][amount]" type="number" step="0.01" min="0" class="input" placeholder="تحويل بنكي">
                    <select name="payments[1][financial_account_id]" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                    <input name="payments[1][reference]" class="input col-span-2" placeholder="رقم التحويل">
                </div>
            </div>
            <textarea name="notes" class="input" rows="2" placeholder="ملاحظات"></textarea>
            <button class="btn btn-primary w-full">حفظ واستلام للمخزون</button>
        </form>
        </dialog>
        @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-new').showModal())</script>@endif
    </div>
    <script>
        const pProducts = @json($products);
        let pN = 0;
        function addPItem() {
            const i = pN++, row = document.createElement('div');
            row.className = 'grid grid-cols-6 gap-2 sm:grid-cols-8';
            row.innerHTML = `<select name="items[${i}][product_id]" class="input col-span-6 sm:col-span-3" data-picker="product" data-picker-add="0">${pProducts.map(p => `<option value="${p.id}" data-vat="${p.vat}">${p.name.replace(/</g, '&lt;')}${p.sku ? ' · #' + p.sku : ''}</option>`).join('')}</select>
                <select name="items[${i}][unit_id]" class="input col-span-2" title="وحدة الشراء"></select>
                <input name="items[${i}][quantity]" type="number" min="0" step="any" value="1" class="input col-span-2 sm:col-span-1" title="الكمية" placeholder="الكمية" dir="ltr">
                <input name="items[${i}][unit_cost]" type="number" min="0" step="0.0001" class="input col-span-2" title="تكلفة الوحدة قبل الضريبة" placeholder="التكلفة" dir="ltr">
                <div class="col-span-6 grid min-w-0 sm:col-span-8 grid-cols-1 gap-2 rounded-lg bg-slate-50 p-2 sm:grid-cols-2 dark:bg-slate-800/60" data-batch hidden>
                    <input name="items[${i}][batch_no]" class="input !py-1.5" placeholder="رقم الدفعة" maxlength="40" dir="ltr" aria-label="رقم الدفعة">
                    <label class="flex min-w-0 items-center gap-2 text-xs text-slate-500"><span class="shrink-0">ينتهي</span><input name="items[${i}][expires_on]" type="date" class="input min-w-0 flex-1 !py-1.5" aria-label="تاريخ الانتهاء"></label>
                </div>
                <div class="col-span-6 min-w-0 space-y-1 rounded-lg bg-slate-50 p-2 sm:col-span-8 dark:bg-slate-800/60" data-serials hidden>
                    <textarea name="items[${i}][serials]" rows="2" class="input !py-1.5 font-mono text-xs placeholder:font-sans" dir="ltr" placeholder="الأرقام التسلسلية / IMEI — رقم في كل سطر (امسح بالقارئ)" aria-label="الأرقام التسلسلية"></textarea>
                    <div class="text-xs text-slate-500" data-serial-count></div>
                </div>`;
            const [ps, us] = row.querySelectorAll('select'), cost = row.querySelector('[name$="[unit_cost]"]');
            // وحدات الصنف: الأساسية + علبة/كرتون، وتكلفة الوحدة المختارة
            const fillUnits = () => {
                const p = pProducts.find(x => x.id === +ps.value);
                us.innerHTML = `<option value="" data-cost="${p.cost}">${p.unit}</option>` + p.units.map(u => `<option value="${u.id}" data-cost="${u.cost}" ${u.default ? 'selected' : ''}>${u.name.replace(/</g, '&lt;')} · ${u.factor} ${p.unit}</option>`).join('');
                us.classList.toggle('opacity-60', !p.units.length);
                // الصنف المتتبَّع: رقم الدفعة وتاريخ الانتهاء إلزامي، والمرقم تسلسليًا: الدفعة اختيارية (للاستدعاء بالدفعة)
                const b = row.querySelector('[data-batch]'), lot = b.querySelector('input');
                b.hidden = !p.batches && !p.serials;
                b.querySelectorAll('input').forEach(el => el.required = p.batches);
                b.querySelector('label').hidden = !p.batches;
                lot.placeholder = p.batches ? 'رقم الدفعة' : 'رقم الدفعة من المصنع (اختياري)';
                row.querySelector('[data-serials]').hidden = !p.serials;
                row.querySelector('[data-serials] textarea').required = p.serials;
                countSerials();
                cost.value = (+us.selectedOptions[0].dataset.cost).toFixed(2);
            };
            // عدّاد الأرقام مقابل عدد القطع (الكمية × معامل الوحدة)
            const countSerials = () => {
                const box = row.querySelector('[data-serials]');
                if (box.hidden) return;
                const factor = +(pProducts.find(x => x.id === +ps.value).units.find(u => u.id === +us.value)?.factor || 1);
                const need = Math.round((+row.querySelector('[name$="[quantity]"]').value || 0) * factor);
                const list = [...new Set(box.querySelector('textarea').value.split(/[\s,;،]+/).map(s => s.trim().toUpperCase()).filter(Boolean))];
                const out = box.querySelector('[data-serial-count]');
                out.textContent = `${list.length} من ${need} قطعة` + (list.length === need ? ' ✓' : '');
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
        };
        document.addEventListener('input', pTotal);
        document.addEventListener('change', pTotal);
        addPItem();
    </script>
</x-layouts.app>
