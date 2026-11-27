<x-layouts.app title="المشتريات">
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat label="فواتير المشتريات" :value="$stats['count']" :hint="$range->label()" />
        <x-stat label="إجمالي المشتريات" :value="$stats['total']" money />
        <x-stat label="مرتجعات المشتريات" :value="$stats['returns']" money tone="bad" />
        <x-stat label="ضريبة المدخلات" :value="$stats['vat']" money />
        <x-stat label="غير مدفوع للموردين" :value="$stats['due']" money :tone="$stats['due'] > 0 ? 'warn' : null" />
    </div>
    <x-filter-bar :range="$range" search="رقم الفاتورة أو رقم فاتورة المورد">
        <div><label class="label !text-xs">المورد</label><select name="supplier" class="input !w-48"><option value="">كل الموردين</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(request('supplier') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        @if ($branches->count() > 1)<div><label class="label !text-xs">الفرع</label><select name="branch" class="input !w-44"><option value="">كل الفروع</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(request('branch') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>@endif
        <div><label class="label !text-xs">الدفع</label><select name="payment" class="input !w-32"><option value="">الكل</option>@foreach (['paid' => 'مدفوعة', 'partial' => 'جزئي', 'unpaid' => 'آجل'] as $k => $l)<option value="{{ $k }}" @selected(request('payment') === $k)>{{ $l }}</option>@endforeach</select></div>
    </x-filter-bar>
    <div class="grid gap-6 xl:grid-cols-5">
        <div class="card overflow-x-auto xl:col-span-3">
            <table class="table">
                <thead><tr><th>الرقم</th><th>التاريخ</th><th>المورد</th><th>المستلم في</th><th>الدفع</th><th class="text-end">الإجمالي</th></tr></thead>
                <tbody>
                @forelse ($purchases as $p)
                    <tr>
                        <td dir="ltr" class="text-start">{{ $p->number }}@if ($p->supplier_invoice_number)<div class="text-xs text-slate-500">{{ $p->supplier_invoice_number }}</div>@endif</td>
                        <td class="tabular-nums text-slate-500">{{ $p->purchase_date->format('Y-m-d') }}</td>
                        <td>{{ $p->supplier->name }}</td>
                        <td class="text-slate-500">{{ $p->location->branch->name }} · {{ $p->location->name }}</td>
                        <td><span @class(['badge', 'badge-good' => $p->payment_status === 'paid', 'badge-warn' => $p->payment_status !== 'paid'])>{{ ['paid' => 'مدفوعة', 'partial' => 'جزئي', 'unpaid' => 'آجل'][$p->payment_status] ?? $p->payment_status }}</span>@if ($p->kind === 'purchase_return') <span class="badge badge-bad">مرتجع</span>@endif</td>
                        <td class="text-end font-semibold tabular-nums">{{ number_format((float) $p->total, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-slate-500">لا توجد مشتريات بهذه الفلاتر.</td></tr>
                @endforelse
                </tbody>
            </table>
            <div class="mt-4">{{ $purchases->links() }}</div>
        </div>

        <form method="POST" action="{{ route('purchases.store') }}" class="card h-fit space-y-3 xl:col-span-2">
            @csrf
            <div class="font-bold">فاتورة مشتريات</div>
            <div class="grid grid-cols-2 gap-2">
                <select name="party_id" class="input" required><option value="">المورد…</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('party_id') == $s->id)>{{ $s->name }}</option>@endforeach</select>
                <input name="supplier_invoice_number" value="{{ old('supplier_invoice_number') }}" class="input" placeholder="رقم فاتورة المورد">
                <select name="location_id" class="input" required>@foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select>
                <input type="date" name="purchase_date" value="{{ old('purchase_date', now()->toDateString()) }}" class="input">
            </div>
            <div id="pItems" class="space-y-2"></div>
            <button type="button" class="btn btn-ghost w-full" onclick="addPItem()">+ صنف</button>
            <div class="flex justify-between text-sm font-semibold"><span>الإجمالي شامل الضريبة</span><span id="pTotal" class="tabular-nums">0.00</span></div>
            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                <div class="mb-2 text-sm font-medium">الدفع (الباقي يصير آجل على المورد)</div>
                <div class="grid grid-cols-2 gap-2">
                    <input type="hidden" name="payments[0][method]" value="cash">
                    <input name="payments[0][amount]" type="number" step="0.01" min="0" class="input" placeholder="نقد من صندوق">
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
    </div>
    <script>
        const pProducts = @json($products);
        const VAT = {{ (float) auth()->user()->establishment->vat_rate }};
        let pN = 0;
        function addPItem() {
            const i = pN++, row = document.createElement('div');
            row.className = 'grid grid-cols-6 gap-2';
            row.innerHTML = `<select name="items[${i}][product_id]" class="input col-span-3">${pProducts.map(p => `<option value="${p.id}" data-cost="${p.cost}">${p.name.replace(/</g, '&lt;')}</option>`).join('')}</select>
                <input name="items[${i}][quantity]" type="number" min="0" step="any" value="1" class="input" title="الكمية">
                <input name="items[${i}][unit_cost]" type="number" min="0" step="0.0001" value="${(+pProducts[0]?.cost || 0).toFixed(2)}" class="input col-span-2" title="التكلفة قبل الضريبة">`;
            row.querySelector('select').onchange = e => row.querySelector('[name$="[unit_cost]"]').value = (+e.target.selectedOptions[0].dataset.cost).toFixed(2);
            document.getElementById('pItems').append(row);
        }
        document.addEventListener('input', () => {
            let t = 0;
            document.querySelectorAll('#pItems > div').forEach(r => t += (+r.querySelector('[name$="[quantity]"]').value || 0) * (+r.querySelector('[name$="[unit_cost]"]').value || 0));
            document.getElementById('pTotal').textContent = (t * (1 + VAT / 100)).toFixed(2);
        });
        addPItem();
    </script>
</x-layouts.app>
