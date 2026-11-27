<x-layouts.app title="طلب تحويل مخزون">
    <x-slot:actions><a href="{{ route('transfer-requests.index') }}" class="btn btn-ghost">رجوع</a></x-slot:actions>

    <form method="POST" action="{{ route('transfer-requests.store') }}" class="grid gap-4 lg:grid-cols-3">
        @csrf
        <div class="space-y-4 lg:col-span-2">
            <div class="card">
                <div class="mb-3 grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="tq-to">يستلم في (موقعك)</label>
                        <select id="tq-to" name="to_location_id" class="input" required>@foreach ($mine as $l)<option value="{{ $l->id }}" @selected(old('to_location_id', $to?->id) == $l->id)>{{ $l->branch->name }} — {{ $l->name }}</option>@endforeach</select></div>
                    <div><label class="label" for="tq-from">مطلوب من</label>
                        <select id="tq-from" name="from_location_id" class="input" required>@foreach ($all as $l)<option value="{{ $l->id }}" @selected(old('from_location_id', $from?->id) == $l->id)>{{ $l->branch->name }} — {{ $l->name }}</option>@endforeach</select></div>
                </div>
                <label class="label" for="tq-search">أضف صنفاً</label>
                <input id="tq-search" class="input" list="tq-products" placeholder="اسم الصنف أو الرمز ثم Enter" autocomplete="off">
                <datalist id="tq-products">@foreach ($products as $p)<option value="{{ $p['name'] }}{{ $p['sku'] ? ' · '.$p['sku'] : '' }}"></option>@endforeach</datalist>
                <div class="mt-3 overflow-x-auto">
                    <table class="table max-sm:[&_td]:px-1.5">
                        <thead><tr><th class="w-8 max-sm:hidden">#</th><th class="min-w-32">الصنف</th><th class="text-end">عند المصدر</th><th class="text-end max-sm:hidden">عندك</th><th class="w-24">الكمية</th><th class="min-w-32">ملاحظة</th><th></th></tr></thead>
                        <tbody id="tq-lines"></tbody>
                    </table>
                </div>
                <div id="tq-empty" class="py-6 text-center text-sm text-slate-500">ابحث عن صنف وأضفه — يظهر رصيده عند الموقع المطلوب منه وعندك.</div>
                <template id="tq-row"><tr>
                    <td data-n class="text-slate-400 tabular-nums max-sm:hidden"></td>
                    <td><div data-name class="font-medium"></div><div data-unit class="text-xs text-slate-500"></div><input type="hidden" data-f="product_id"></td>
                    <td data-src class="text-end tabular-nums"></td>
                    <td data-dst class="text-end tabular-nums text-slate-500 max-sm:hidden"></td>
                    <td><input data-f="quantity" type="number" step="any" min="0.001" class="input !px-2 !py-1 text-sm" dir="ltr" required></td>
                    <td><input data-f="note" maxlength="300" class="input !px-2 !py-1 text-sm" placeholder="اختياري"></td>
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
                <div><label class="label" for="tq-need">مطلوب قبل (اختياري)</label><input id="tq-need" name="needed_by" type="date" class="input" dir="ltr" min="{{ now(config('app.display_timezone'))->toDateString() }}" value="{{ old('needed_by') }}"></div>
                <div><label class="label" for="tq-notes">ملاحظات للمرسل</label><textarea id="tq-notes" name="notes" rows="3" class="input" maxlength="1000">{{ old('notes') }}</textarea></div>
                @if ($errors->any())<div class="rounded-lg bg-rose-50 p-2 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif
                <button class="btn btn-primary">إرسال الطلب</button>
                <p class="text-xs text-slate-500">أمين مخزون الموقع المطلوب منه يصرف الطلب (ويقدر يعدّل الكميات) فيتحول لتحويل مخزون، وتستلمه عند الوصول. تتابع حالته من هنا أو من التطبيق.</p>
            </div>
        </div>
    </form>

    <script>
        const tqProducts = @json($products), tqInitial = @json(array_values($rows));
        const body = document.getElementById('tq-lines'), tpl = document.getElementById('tq-row');
        const fmt = v => (+v).toLocaleString('en', {maximumFractionDigits: 3});
        function addRow(p, v = {}) {
            const tr = tpl.content.firstElementChild.cloneNode(true), f = n => tr.querySelector(`[data-f="${n}"]`);
            tr.dataset.id = p.id;
            tr.querySelector('[data-name]').textContent = p.name;
            tr.querySelector('[data-unit]').textContent = p.unit + (p.sku ? ` · ${p.sku}` : '');
            const src = tr.querySelector('[data-src]'); src.textContent = fmt(p.src); if (p.src <= 0) src.classList.add('text-rose-600');
            tr.querySelector('[data-dst]').textContent = fmt(p.dst);
            f('product_id').value = p.id;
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
            document.getElementById('tq-empty').hidden = body.children.length > 0;
        }
        const search = document.getElementById('tq-search');
        const pick = () => {
            const v = search.value.trim().toLowerCase();
            if (!v) return;
            const p = tqProducts.find(p => (p.name + (p.sku ? ' · ' + p.sku : '')).toLowerCase() === v) ?? tqProducts.find(p => p.sku?.toLowerCase() === v) ?? tqProducts.find(p => p.name.toLowerCase().includes(v));
            if (!p) return;
            const same = [...body.children].find(tr => +tr.dataset.id === p.id);
            if (same) { const q = same.querySelector('[data-f="quantity"]'); q.value = +q.value + 1; } else addRow(p);
            search.value = '';
        };
        search.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); pick(); } });
        search.addEventListener('change', pick);
        // تغيير الموقع يعيد تحميل الأرصدة (بدون ما يضيع اللي أضفته)
        ['tq-to', 'tq-from'].forEach(id => document.getElementById(id).addEventListener('change', () => {
            const q = new URLSearchParams({to: document.getElementById('tq-to').value, from: document.getElementById('tq-from').value});
            const rows = [...body.children].map(tr => ({product_id: tr.dataset.id, quantity: tr.querySelector('[data-f="quantity"]').value, note: tr.querySelector('[data-f="note"]').value}));
            sessionStorage.setItem('tq-rows', JSON.stringify(rows));
            location.href = @js(route('transfer-requests.create')) + '?' + q;
        }));
        const saved = JSON.parse(sessionStorage.getItem('tq-rows') || 'null'); sessionStorage.removeItem('tq-rows');
        (tqInitial.length ? tqInitial : saved ?? []).forEach(v => { const p = tqProducts.find(p => p.id === +v.product_id); if (p) addRow(p, v); });
        renumber();
    </script>
</x-layouts.app>
