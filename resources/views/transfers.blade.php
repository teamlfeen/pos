<x-layouts.app title="تحويل المخزون">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-new').showModal()">+ تحويل جديد</button></x-slot:actions>
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="التحويلات" :value="$stats['count']" :hint="$range->label()" />
        <x-stat label="الكميات المحوّلة" :value="(float) $stats['units']" :hint="$stats['lines'].' سطر صنف'" />
        <x-stat label="بانتظار الاستلام" :value="$stats['incoming']" :tone="$stats['incoming'] ? 'warn' : null" hint="واردة لمواقعك ولم تُستلم" />
        <x-stat label="عجز ومرفوض" :value="(float) $stats['shortage']" :tone="$stats['shortage'] > 0 ? 'bad' : null" :hint="$stats['inter'].' تحويل بين الفروع'" />
    </div>
    <x-filter-bar :range="$range" search="رقم التحويل">
        <div><label class="label !text-xs">الصنف</label><select name="product" class="input !w-48" data-picker="product" data-picker-add="0"><option value="">كل الأصناف</option>@foreach ($products as $p)<option value="{{ $p->id }}" @selected(request('product') == $p->id)>{{ $p->name }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">من</label><select name="from_location" class="input !w-52"><option value="">أي موقع</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('from_location') == $l->id)>{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">الحالة</label><select name="status" class="input !w-40"><option value="">كل الحالات</option>@foreach (['sent' => 'بانتظار الاستلام', 'received' => 'مستلم', 'cancelled' => 'ملغي'] as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">إلى</label><select name="to_location" class="input !w-52"><option value="">أي موقع</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('to_location') == $l->id)>{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
    </x-filter-bar>
    <div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>سند الصرف</th><th>التاريخ</th><th>من</th><th>إلى</th><th>الأصناف</th><th>الحالة</th><th>سند الاستلام</th><th>بواسطة</th><th></th></tr></thead>
                <tbody>
                @forelse ($transfers as $t)
                    <tr>
                        <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('transfers.show', $t) }}" class="font-medium hover:underline">{{ $t->number }}</a></td>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $t->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                        <td>{{ $t->fromLocation->branch->name }} · {{ $t->fromLocation->name }}</td>
                        <td>{{ $t->toLocation->branch->name }} · {{ $t->toLocation->name }}</td>
                        <td class="text-sm">{{ count($t->items) }} صنف · <span class="tabular-nums">{{ (float) collect($t->items)->sum('quantity') }}</span> وحدة</td>
                        <td><span @class(['badge whitespace-nowrap', 'badge-warn' => $t->status === 'sent', 'badge-good' => $t->status === 'received', 'badge-bad' => $t->status === 'cancelled'])>{{ $t->status === 'sent' ? 'بانتظار الاستلام' : \App\Models\StockTransfer::STATUSES[$t->status] }}</span></td>
                        <td dir="ltr" class="whitespace-nowrap text-start text-slate-500">{{ $t->receipt_number ?? '—' }}</td>
                        <td>{{ $t->creator?->name }}</td>
                        <td class="whitespace-nowrap text-end">
                            <a href="{{ route('transfers.voucher', [$t, 'issue']) }}" target="_blank" class="text-sm text-slate-500 hover:text-brand-600">سند الصرف</a>
                            @if ($t->status === 'received')<a href="{{ route('transfers.voucher', [$t, 'receipt']) }}" target="_blank" class="ms-2 text-sm text-slate-500 hover:text-brand-600">سند الاستلام</a>
                            @elseif ($t->status === 'sent')<a href="{{ route('transfers.show', $t) }}" class="ms-2 text-sm font-medium hover:text-brand-600">استلام</a>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="py-6 text-center text-slate-500">لا توجد تحويلات.</td></tr>
                @endforelse
                </tbody>
            </table>
            <div class="mt-4">{{ $transfers->links() }}</div>
        </div>
        <dialog id="dlg-new" class="m-auto w-full max-w-xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ route('transfers.store') }}" class="space-y-3 p-6 max-h-[90vh] overflow-y-auto">
            <button type="button" class="float-left text-slate-400 hover:text-slate-900 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button>
            @csrf
            <div class="font-bold">تحويل جديد</div>
            <div><label class="label">من</label><select name="from_location_id" class="input">@foreach ($locations as $l)<option value="{{ $l->id }}" @selected($l->type === 'warehouse' && $loop->index < 3)>{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
            <div><label class="label">إلى</label><select name="to_location_id" class="input">@foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
            <div id="tItems" class="space-y-2"></div>
            <button type="button" class="btn btn-ghost w-full" onclick="addTItem()">+ صنف</button>
            <div><label class="label">ملاحظات (تظهر في السند)</label><textarea name="notes" rows="2" class="input" placeholder="مثلًا: تعبئة رفوف المعرض"></textarea></div>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="receive_now" value="1" class="mt-1"> <span>استلام فوري <span class="block text-xs text-slate-500">للتحويل داخل الفرع نفسه. بدونه تخرج الكمية من المصدر الآن وتبقى «بانتظار الاستلام» حتى يستلمها أمين الوجهة ويُصدر سند الاستلام.</span></span></label>
            <button class="btn btn-primary w-full">إصدار سند الصرف</button>
        </form>
        </dialog>
        @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-new').showModal())</script>@endif
    </div>
    <script>
        const tProducts = @json($products), tSerials = @json($serials);
        const tFrom = () => document.querySelector('#dlg-new [name=from_location_id]').value;
        let tN = 0;
        // الصنف المتتبَّع: قائمة القطع المتوفرة في المصدر، والكمية = المختار (بدون اختيار = الأقدم تلقائيًا)
        function tSerialBox(row) {
            const i = row.dataset.i, p = tProducts.find(x => x.id === +row.querySelector('select').value), box = row.querySelector('[data-sn]'), qty = row.querySelector('[data-qty]');
            const list = p?.track_serials ? (tSerials[p.id]?.[tFrom()] ?? []) : [];
            box.hidden = !p?.track_serials;
            if (!p?.track_serials) { qty.readOnly = false; return; }
            box.innerHTML = `<div class="mb-1 flex justify-between text-xs text-slate-500"><span>اختر القطع (${list.length} متوفرة في المصدر)</span><span data-cnt></span></div>`
                + (list.length ? `<div class="flex max-h-32 flex-wrap gap-1 overflow-y-auto">${list.map(s => `<label class="flex cursor-pointer items-center gap-1 rounded-md border border-slate-200 px-1.5 py-0.5 font-mono text-xs has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900" dir="ltr"><input type="checkbox" class="sr-only" name="items[${i}][serials][]" value="${s}">${s}</label>`).join('')}</div>` : '<div class="text-xs text-rose-600">لا توجد قطع بأرقام في هذا الموقع.</div>');
            const sync = () => { const n = box.querySelectorAll(':checked').length; qty.readOnly = n > 0; if (n) qty.value = n; box.querySelector('[data-cnt]').textContent = n ? `المختار: ${n}` : 'بدون اختيار = الأقدم'; };
            box.onchange = sync; sync();
        }
        function addTItem() {
            const i = tN++, row = document.createElement('div');
            row.className = 'space-y-1'; row.dataset.i = i;
            row.innerHTML = `<div class="flex gap-2"><select name="items[${i}][product_id]" class="input" data-picker="product" data-picker-add="0">${tProducts.map(p => `<option value="${p.id}">${p.name.replace(/</g, '&lt;')}${p.sku ? ' · #' + p.sku : ''}${p.track_serials ? ' · أرقام تسلسلية' : ''}</option>`).join('')}</select><input data-qty name="items[${i}][quantity]" type="number" min="0" step="any" value="1" class="input w-24"></div><div data-sn hidden class="rounded-xl border border-dashed border-slate-300 p-2 dark:border-slate-700"></div>`;
            row.querySelector('select').onchange = () => tSerialBox(row);
            document.getElementById('tItems').append(row);
            window.picker?.enhance(row.querySelector('select'));
            tSerialBox(row);
        }
        document.querySelector('#dlg-new [name=from_location_id]').addEventListener('change', () => document.querySelectorAll('#tItems > div').forEach(tSerialBox));
        addTItem();
    </script>
</x-layouts.app>
