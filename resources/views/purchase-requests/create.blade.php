<x-layouts.app title="طلب شراء جديد">
    <x-slot:actions><a href="{{ route('purchase-requests.index') }}" class="btn btn-ghost">رجوع</a></x-slot:actions>

    <form method="POST" action="{{ route('purchase-requests.store') }}" class="grid gap-4 lg:grid-cols-3">
        @csrf
        <div class="space-y-4 lg:col-span-2">
            <div class="card">
                <div class="mb-3 grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="pr-loc">الموقع اللي يحتاج البضاعة</label>
                        <select id="pr-loc" name="location_id" class="input" required>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(old('location_id', $location?->id) == $l->id)>{{ $l->branch->name }} — {{ $l->name }}</option>@endforeach</select></div>
                    <div class="flex items-end"><button type="button" id="pr-low" class="btn btn-ghost w-full">املأ من الأصناف تحت حد الطلب</button></div>
                </div>
                <label class="label" for="pr-search">أضف صنفاً</label>
                <input id="pr-search" class="input" list="pr-products" placeholder="اسم الصنف أو الرمز ثم Enter" autocomplete="off">
                <datalist id="pr-products">@foreach ($products as $p)<option value="{{ $p['name'] }}{{ $p['sku'] ? ' · '.$p['sku'] : '' }}"></option>@endforeach</datalist>
                <div class="mt-3 overflow-x-auto">
                    <table class="table max-sm:[&_td]:px-1.5">
                        <thead><tr><th class="w-8 max-sm:hidden">#</th><th class="min-w-32">الصنف</th><th class="w-28">الوحدة</th><th class="w-20">الكمية</th><th class="min-w-36">ملاحظة</th><th></th></tr></thead>
                        <tbody id="pr-lines"></tbody>
                    </table>
                </div>
                <div id="pr-empty" class="py-6 text-center text-sm text-slate-500">ابحث عن صنف وأضفه، أو املأ من الأصناف اللي وصلت حد الطلب.</div>
                <template id="pr-row"><tr>
                    <td data-n class="text-slate-400 tabular-nums max-sm:hidden"></td>
                    <td><div data-name class="font-medium"></div><div data-hint class="text-xs text-slate-500"></div><input type="hidden" data-f="product_id"></td>
                    <td><select data-f="unit_id" class="input !px-2 !py-1 text-sm"></select></td>
                    <td><input data-f="quantity" type="number" step="any" min="0.001" class="input !px-2 !py-1 text-sm" dir="ltr" required></td>
                    <td><input data-f="note" maxlength="300" class="input !px-2 !py-1 text-sm" placeholder="لون، مقاس، ماركة…"></td>
                    <td><button type="button" data-del class="text-rose-600" aria-label="حذف">✕</button></td>
                </tr></template>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card grid gap-3">
                <div><span class="label">الأولوية</span>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        @foreach (['normal' => 'عادي', 'urgent' => 'عاجل'] as $k => $l)
                            <label class="flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-slate-200 p-2 has-[:checked]:border-slate-900 has-[:checked]:font-semibold dark:border-slate-700 dark:has-[:checked]:border-slate-100"><input type="radio" name="priority" value="{{ $k }}" @checked(old('priority', 'normal') === $k)> {{ $l }}</label>
                        @endforeach
                    </div></div>
                <div><label class="label" for="pr-need">مطلوب قبل (اختياري)</label><input id="pr-need" name="needed_by" type="date" class="input" dir="ltr" min="{{ now(config('app.display_timezone'))->toDateString() }}" value="{{ old('needed_by') }}"></div>
                <div><label class="label" for="pr-notes">ملاحظات لمسؤول المشتريات</label><textarea id="pr-notes" name="notes" rows="3" class="input" maxlength="1000">{{ old('notes') }}</textarea></div>
                @if ($errors->any())<div class="rounded-lg bg-rose-50 p-2 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif
                <button class="btn btn-primary">إرسال الطلب للاعتماد</button>
                <p class="text-xs text-slate-500">مسؤول المشتريات يعتمد الطلب (ويقدر يعدّل الكميات) ثم يطلبه من المورد بأمر شراء، وتتابع حالته من هنا أو من التطبيق.</p>
            </div>
        </div>
    </form>

    <script>
        const prProducts = @json($products), prInitial = @json(array_values($rows));
        const body = document.getElementById('pr-lines'), tpl = document.getElementById('pr-row');
        const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
        function addRow(p, v = {}) {
            const tr = tpl.content.firstElementChild.cloneNode(true), f = n => tr.querySelector(`[data-f="${n}"]`);
            tr.dataset.id = p.id;
            tr.querySelector('[data-name]').textContent = p.name;
            tr.querySelector('[data-hint]').textContent = `الرصيد ${p.stock} ${p.unit}` + (p.reorder ? ` · حد الطلب ${p.reorder}` : '') + (p.sku ? ` · ${p.sku}` : '');
            if (p.reorder && p.stock <= p.reorder) tr.querySelector('[data-hint]').classList.replace('text-slate-500', 'text-amber-600');
            f('product_id').value = p.id;
            f('unit_id').innerHTML = `<option value="">${esc(p.unit)}</option>` + p.units.map(u => `<option value="${u.id}">${esc(u.name)} · ${u.factor}</option>`).join('');
            f('unit_id').value = v.unit_id ?? (p.units.find(u => u.default)?.id ?? '');
            f('quantity').value = v.quantity ?? 1;
            f('note').value = v.note ?? '';
            tr.querySelector('[data-del]').onclick = () => { tr.remove(); renumber(); };
            body.append(tr); renumber();
        }
        function renumber() {
            [...body.children].forEach((tr, i) => {
                tr.querySelector('[data-n]').textContent = i + 1;
                tr.querySelectorAll('[data-f]').forEach(el => el.name = `items[${i}][${el.dataset.f}]`);
            });
            document.getElementById('pr-empty').hidden = body.children.length > 0;
        }
        const search = document.getElementById('pr-search');
        const pick = () => {
            const v = search.value.trim().toLowerCase();
            if (!v) return;
            const p = prProducts.find(p => (p.name + (p.sku ? ' · ' + p.sku : '')).toLowerCase() === v) ?? prProducts.find(p => p.sku?.toLowerCase() === v) ?? prProducts.find(p => p.name.toLowerCase().includes(v));
            if (!p) return;
            const same = [...body.children].find(tr => +tr.dataset.id === p.id);
            if (same) { const q = same.querySelector('[data-f="quantity"]'); q.value = +q.value + 1; } else addRow(p);
            search.value = '';
        };
        search.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); pick(); } });
        search.addEventListener('change', pick);
        document.getElementById('pr-low').onclick = () => { location.href = @js(route('purchase-requests.create')) + '?low=' + document.getElementById('pr-loc').value; };
        document.getElementById('pr-loc').addEventListener('change', e => { if (!body.children.length) location.href = @js(route('purchase-requests.create')) + '?location=' + e.target.value; });
        prInitial.forEach(v => { const p = prProducts.find(p => p.id === +v.product_id); if (p) addRow(p, v); });
        renumber();
    </script>
</x-layouts.app>
