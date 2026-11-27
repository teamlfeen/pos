@php
    $f = fn ($v) => number_format((float) $v, 2);
    $pc = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $est = auth()->user()->establishment;
    $incl = (bool) $est->prices_include_vat;
    $states = ['active' => ['سارية', 'badge-good'], 'scheduled' => ['مجدولة', 'badge-warn'], 'expired' => ['منتهية', ''], 'paused' => ['موقوفة', 'badge-bad']];
    [$stLabel, $stCls] = $states[$list->state()];
    $byId = $products->keyBy('id');
    $productsJs = $products->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'price' => (float) $p->price, 'unit' => \App\Models\Product::unitLabel($p->unit), 'variants' => (bool) $p->has_variants,
        'units' => $p->units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (float) $u->factor])->values()])->values();
@endphp
<x-layouts.app :title="'قائمة الأسعار: '.$list->name">
    <x-slot:actions>
        <a href="{{ route('price-lists.index') }}" class="btn btn-ghost">كل القوائم</a>
        <button type="button" class="btn btn-ghost" onclick="document.getElementById('dlg-print').showModal()">طباعة / PDF</button>
        <button type="button" class="btn btn-ghost" onclick="openForm('dlg-bulk', {basis: 'retail', rounding: '0.5', min_quantity: 1, skip_existing: 1})">تسعير جماعي</button>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-item', {target: 'product', mode: 'price', min_quantity: 1}); itemTarget('product'); itemMode('price')">+ سعر خاص</button>
    </x-slot:actions>

    <div class="mb-4 grid gap-4 lg:grid-cols-3">
        <div class="card lg:col-span-2">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div class="text-lg font-bold">{{ $list->name }}@if ($list->code) <span class="text-sm font-normal text-slate-400" dir="ltr">{{ $list->code }}</span>@endif</div>
                    <div class="mt-0.5 text-sm text-slate-600 dark:text-slate-300">{{ $list->summary() }}</div>
                </div>
                <span class="badge {{ $stCls }}">{{ $stLabel }}</span>
            </div>
            <dl class="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">باقي الأصناف</dt><dd>{{ $list->adjust_pct != 0 ? ($list->adjust_pct < 0 ? 'خصم ' : 'زيادة ').$pc(abs($list->adjust_pct)).'% على التجزئة' : 'بسعر التجزئة' }}</dd></div>
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">التقريب</dt><dd>{{ $list->rounding ? $f($list->rounding) : 'بدون' }}</dd></div>
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">العروض الترويجية</dt><dd>{{ $list->with_promotions ? 'تجتمع معها' : 'لا تجتمع' }}</dd></div>
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">الفروع</dt><dd>{{ $list->branch_ids ? $branches->whereIn('id', $list->branch_ids)->pluck('name')->join('، ') : 'كل الفروع' }}</dd></div>
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">الفترة</dt><dd class="tabular-nums">{{ $list->starts_on?->toDateString() ?? 'من الآن' }} ← {{ $list->ends_on?->toDateString() ?? 'مفتوحة' }}</dd></div>
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">الأسعار</dt><dd>{{ $incl ? 'شاملة الضريبة' : 'قبل الضريبة' }}</dd></div>
            </dl>
        </div>
        <div class="card">
            <div class="mb-2 flex items-center justify-between">
                <div class="font-semibold">من يأخذ هذه القائمة</div>
                <button type="button" class="text-sm text-brand-600 hover:underline" onclick="document.getElementById('dlg-assign').showModal()">ربط عملاء</button>
            </div>
            <div class="flex flex-wrap gap-1.5 text-sm">
                @foreach ($groups as $g)<a href="{{ route('customers', ['group' => $g->id]) }}" class="badge">مجموعة: {{ $g->name }} · {{ $g->parties_count }}</a>@endforeach
                @foreach ($customers as $c)<a href="{{ route('parties.show', $c) }}" class="badge badge-good">{{ $c->name }}</a>@endforeach
                @if ($groups->isEmpty() && $customers->isEmpty())<p class="text-slate-500">لا أحد بعد — اربط عملاء هنا، أو حدد القائمة لمجموعة من <a href="{{ route('price-lists.index', ['tab' => 'groups']) }}" class="underline">مجموعات العملاء</a>.</p>@endif
            </div>
            <p class="mt-3 text-xs text-slate-500">في نقطة البيع، من عنده صلاحية «تعديل سعر البيع» يقدر يختار القائمة يدوياً لعميل نقدي.</p>
        </div>
    </div>

    <div class="card mb-4 !p-0">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 p-4 dark:border-slate-800">
            <div class="font-semibold">أسعار خاصة للأصناف <span class="text-sm font-normal text-slate-400 tabular-nums">{{ $rows->count() }}</span></div>
            <form class="flex gap-2"><input name="q" value="{{ $q }}" class="input !py-1.5 text-sm" placeholder="بحث بالاسم أو الرمز"></form>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>الصنف</th><th>الوحدة</th><th class="text-end">من كمية</th><th class="text-end">التجزئة</th><th class="text-end">سعر القائمة</th><th class="text-end">الفرق</th><th class="text-end">الهامش</th><th></th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        @php
                            $p = $r->product; $unit = $r->unit;
                            $retail = $p->salePrice($unit);
                            $hit = $list->priceFor($p, $unit, (float) $r->min_quantity, $retail);
                            $price = $hit['price'] ?? $retail;
                            $cost = $unit ? ($unit->cost !== null ? (float) $unit->cost : (float) $p->cost * (float) $unit->factor) : (float) $p->cost;
                            $rate = \App\Services\Tax::forSale($p, $est)['vat_rate'];
                            $net = $incl ? $price / (1 + $rate / 100) : $price;
                            $margin = $net > 0 && $cost > 0 ? ($net - $cost) / $net * 100 : null;
                            $diff = $retail > 0 ? ($price - $retail) / $retail * 100 : 0;
                            $values = ['target' => 'product', 'product_id' => (string) $p->id, 'product_unit_id' => (string) ($r->product_unit_id ?? ''), 'min_quantity' => (float) $r->min_quantity,
                                'mode' => $r->price !== null ? 'price' : 'pct', 'price' => $r->price, 'adjust_pct' => $r->adjust_pct];
                        @endphp
                        <tr>
                            <td><div class="font-medium">{{ $p->name }}</div><div class="text-xs text-slate-400" dir="ltr">{{ $p->sku }}@if ($p->has_variants) <span dir="rtl">· كل المتغيرات</span>@endif</div></td>
                            <td class="whitespace-nowrap">{{ $unit?->name ?? \App\Models\Product::unitLabel($p->unit) }}</td>
                            <td class="text-end tabular-nums">{{ $pc($r->min_quantity) }}</td>
                            <td class="text-end tabular-nums text-slate-500">{{ $f($retail) }}</td>
                            <td class="text-end font-semibold tabular-nums">{{ $f($price) }}@if ($r->price === null)<div class="text-xs font-normal text-slate-400">{{ $r->adjust_pct > 0 ? '+' : '' }}{{ $pc($r->adjust_pct) }}%</div>@endif</td>
                            <td class="text-end tabular-nums {{ $diff < 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-500' }}"><bdi dir="ltr">{{ $diff > 0 ? '+' : '' }}{{ number_format($diff, 1) }}%</bdi></td>
                            <td @class(['text-end tabular-nums', 'font-semibold text-rose-600' => $margin !== null && $margin < 0, 'text-slate-500' => $margin === null || $margin >= 0])>{!! $margin === null ? '—' : '<bdi dir="ltr">'.number_format($margin, 1).'%</bdi>' !!}</td>
                            <td class="whitespace-nowrap text-end">
                                <button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-item", {{ json_encode($values, JSON_UNESCAPED_UNICODE) }}, "{{ route('price-lists.items.update', [$list, $r]) }}"); itemTarget("product"); itemMode(@json($values['mode'])); fillUnits(@json((string) ($r->product_unit_id ?? '')))'>تعديل</button>
                                <form method="POST" action="{{ route('price-lists.items.destroy', [$list, $r]) }}" class="inline">@csrf @method('DELETE')<button class="ms-2 text-sm text-rose-600 hover:underline">حذف</button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-10 text-center text-slate-500">{{ $q ? 'لا نتائج.' : 'لا توجد أسعار خاصة. أضف سعراً لصنف (مع شرائح كمية: 1+ و 12+ و 100+)، أو استخدم «تسعير جماعي» لتصنيف كامل بنسبة على التجزئة أو هامش فوق التكلفة.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card !p-0">
        <div class="flex items-center justify-between border-b border-slate-100 p-4 dark:border-slate-800">
            <div class="font-semibold">نسب التصنيفات</div>
            <button type="button" class="text-sm text-brand-600 hover:underline" onclick="openForm('dlg-item', {target: 'category', mode: 'pct', min_quantity: 1}); itemTarget('category'); itemMode('pct')">+ نسبة لتصنيف</button>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>التصنيف</th><th class="text-end">من كمية</th><th class="text-end">النسبة على التجزئة</th><th></th></tr></thead>
                <tbody>
                    @forelse ($catRows as $r)
                        <tr>
                            <td class="font-medium">{{ $r->category->name }}</td>
                            <td class="text-end tabular-nums">{{ $pc($r->min_quantity) }}</td>
                            <td class="text-end tabular-nums"><bdi dir="ltr">{{ $r->adjust_pct > 0 ? '+' : '' }}{{ $pc($r->adjust_pct) }}%</bdi></td>
                            <td class="whitespace-nowrap text-end">
                                <button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-item", {{ json_encode(['target' => 'category', 'category_id' => (string) $r->category_id, 'min_quantity' => (float) $r->min_quantity, 'mode' => 'pct', 'adjust_pct' => $r->adjust_pct], JSON_UNESCAPED_UNICODE) }}, "{{ route('price-lists.items.update', [$list, $r]) }}"); itemTarget("category"); itemMode("pct")'>تعديل</button>
                                <form method="POST" action="{{ route('price-lists.items.destroy', [$list, $r]) }}" class="inline">@csrf @method('DELETE')<button class="ms-2 text-sm text-rose-600 hover:underline">حذف</button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-sm text-slate-500">لا توجد. مثال: خصم 15% على تصنيف «المواد الغذائية» من 10 حبات.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4 flex justify-end">
        <form method="POST" action="{{ route('price-lists.destroy', $list) }}" onsubmit="return confirm('حذف القائمة نهائياً؟')">@csrf @method('DELETE')<button class="text-sm text-rose-600 hover:underline">حذف القائمة</button></form>
    </div>

    <x-form-dialog id="dlg-item" label="سعر خاص" :action="route('price-lists.items.store', $list)">
        <input type="hidden" name="target" value="product">
        <div data-it="product" class="sm:col-span-2"><label class="label">الصنف</label>
            <input class="input mb-1 !py-1 text-sm" placeholder="بحث بالاسم أو الرمز…" oninput="filterProducts(this.value)">
            <select name="product_id" class="input" size="5" onchange="fillUnits()">@foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->has_variants ? ' (كل المتغيرات)' : '' }} · {{ $f($p->price) }}</option>@endforeach</select></div>
        <div data-it="product"><label class="label">الوحدة</label><select name="product_unit_id" class="input"></select></div>
        <div data-it="category" class="hidden"><label class="label">التصنيف</label><select name="category_id" class="input">@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div><label class="label">من كمية (شريحة)</label><input name="min_quantity" type="number" step="any" min="0.001" class="input" dir="ltr" value="1"></div>
        <div data-it="product"><label class="label">طريقة التسعير</label><select name="mode" class="input" onchange="itemMode(this.value)"><option value="price">سعر ثابت</option><option value="pct">نسبة على التجزئة</option></select></div>
        <div data-mode="price"><label class="label">السعر ({{ $incl ? 'شامل الضريبة' : 'قبل الضريبة' }})</label><input name="price" type="number" step="0.01" min="0" class="input" dir="ltr"></div>
        <div data-mode="pct" class="hidden"><label class="label">النسبة %</label><input name="adjust_pct" type="number" step="0.001" min="-100" max="1000" class="input" dir="ltr" placeholder="−12.5 = خصم"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">الشريحة بوحدة السطر: سعر الكرتون من 5 كراتين مثلاً. سطر الوحدة الأساسية ينطبق على الكرتون أيضاً (× عدد الحبات) إذا ما فيه سطر للكرتون.</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-bulk" label="تسعير جماعي" :action="route('price-lists.bulk', $list)">
        <div class="sm:col-span-2"><label class="label">الأصناف</label><select name="category_id" class="input"><option value="">كل الأصناف</option>@foreach ($categories as $c)<option value="{{ $c->id }}">تصنيف: {{ $c->name }}</option>@endforeach</select></div>
        <div><label class="label">على أساس</label><select name="basis" class="input"><option value="retail">سعر التجزئة ± نسبة</option><option value="cost">التكلفة + هامش</option></select></div>
        <div><label class="label">النسبة %</label><input name="value" type="number" step="0.001" min="-100" max="1000" class="input" dir="ltr" required placeholder="−10 أو 25"></div>
        <div><label class="label">التقريب</label><select name="rounding" class="input">@foreach (['0.01' => 'بدون', '0.05' => '0.05', '0.25' => '0.25', '0.5' => '0.50', '1' => 'ريال', '5' => '5 ريال'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <div><label class="label">شريحة الكمية</label><input name="min_quantity" type="number" step="any" min="0.001" class="input" dir="ltr" value="1"></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="units" value="1"> وحدات البيع الأخرى (كرتون…)</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="skip_existing" value="1" checked> لا تغيّر الأسعار الموجودة</label>
        <p class="text-xs text-slate-500 sm:col-span-2">يكتب سعراً ثابتاً لكل صنف (تقدر تعدّله بعدين). «التكلفة + هامش» يتخطى الأصناف بدون تكلفة.{{ $incl ? ' الأسعار شاملة الضريبة: الهامش فوق التكلفة يُحسب على السعر الشامل.' : '' }}</p>
    </x-form-dialog>

    <dialog id="dlg-assign" class="m-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ route('price-lists.assign', $list) }}" class="space-y-3 p-6">
            @csrf
            <div class="flex items-center justify-between"><h3 class="text-lg font-bold">ربط عملاء بـ«{{ $list->name }}»</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button></div>
            <input class="input !py-1 text-sm" placeholder="بحث…" oninput="this.nextElementSibling.querySelectorAll('label').forEach(l => l.hidden = !l.textContent.toLowerCase().includes(this.value.toLowerCase()))">
            <div class="grid max-h-72 gap-1 overflow-y-auto rounded-xl border border-slate-200 p-2 dark:border-slate-700">
                @foreach ($allCustomers as $c)<label class="flex items-center gap-2 rounded px-1 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><input type="checkbox" name="party_ids[]" value="{{ $c->id }}" @checked($c->price_list_id === $list->id)> <span class="truncate">{{ $c->name }}</span>@if ($c->price_list_id && $c->price_list_id !== $list->id)<span class="badge ms-auto text-[10px]">قائمة أخرى</span>@endif</label>@endforeach
            </div>
            <p class="text-xs text-slate-500">القائمة الخاصة بالعميل تتقدم على قائمة مجموعته.</p>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-3 dark:border-slate-800"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">إلغاء</button><button class="btn btn-primary">حفظ</button></div>
        </form>
    </dialog>

    <dialog id="dlg-print" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="GET" action="{{ route('price-lists.print', $list) }}" target="_blank" class="space-y-3 p-6">
            <div class="flex items-center justify-between"><h3 class="text-lg font-bold">طباعة قائمة الأسعار</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button></div>
            <div><label class="label">الأصناف</label><select name="only" class="input"><option value="listed">المسعّرة بالقائمة فقط</option><option value="all">كل الأصناف (بالتجزئة لغير المسعّر)</option></select></div>
            <div><label class="label">التصنيف</label><select name="category" class="input"><option value="">الكل</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
            <div><label class="label">موجهة إلى (اختياري)</label><select name="party" class="input" data-picker="customer"><option value="">—</option>@foreach ($allCustomers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                <button formaction="{{ route('price-lists.export', $list) }}" class="btn btn-ghost">CSV</button>
                <button formaction="{{ route('price-lists.pdf', $list) }}" class="btn btn-ghost">PDF</button>
                <button class="btn btn-primary">طباعة</button>
            </div>
        </form>
    </dialog>

    <script>
        const plProducts = @json($productsJs);
        const dlgItem = document.getElementById('dlg-item');
        function itemTarget(t) {
            if (!dlgItem.querySelector('[name=product_id]').value) fillUnits();
            dlgItem.querySelector('[name=target]').value = t;
            dlgItem.querySelectorAll('[data-it]').forEach(el => el.classList.toggle('hidden', el.dataset.it !== t));
            if (t === 'category') itemMode('pct');
        }
        function itemMode(m) {
            dlgItem.querySelector('[name=mode]').value = m;
            dlgItem.querySelectorAll('[data-mode]').forEach(el => el.classList.toggle('hidden', el.dataset.mode !== m));
        }
        function fillUnits(selected = '') {
            const p = plProducts.find(x => x.id === +dlgItem.querySelector('[name=product_id]').value), sel = dlgItem.querySelector('[name=product_unit_id]');
            sel.innerHTML = p ? `<option value="">${p.unit}</option>` + p.units.map(u => `<option value="${u.id}">${u.name} · ${u.factor} ${p.unit}</option>`).join('') : '<option value="">اختر الصنف أولاً</option>';
            sel.value = selected;
        }
        function filterProducts(v) {
            v = v.trim().toLowerCase();
            const sel = dlgItem.querySelector('[name=product_id]');
            [...sel.options].forEach(o => { const p = plProducts.find(x => x.id === +o.value); o.hidden = !!v && !(p.name.toLowerCase().includes(v) || (p.sku || '').toLowerCase().includes(v)); });
        }
    </script>
    @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => { const t = @js(old('target')); if (t) { dlgItem.showModal(); itemTarget(t); itemMode(@js(old('mode', 'price'))); fillUnits(@js((string) old('product_unit_id', ''))); } else if (@js(old('basis'))) document.getElementById('dlg-bulk').showModal(); })</script>@endif
</x-layouts.app>
