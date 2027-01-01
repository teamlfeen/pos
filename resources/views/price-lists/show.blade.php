@php
    $f = fn ($v) => number_format((float) $v, 2);
    $pc = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $est = auth()->user()->establishment;
    $incl = (bool) $est->prices_include_vat;
    $states = ['active' => ['سارية', 'badge-good'], 'scheduled' => ['مجدولة', 'badge-warn'], 'expired' => ['منتهية', ''], 'paused' => ['موقوفة', 'badge-bad']];
    [$stLabel, $stCls] = $states[$list->state()]; $stLabel = __($stLabel);
    $byId = $products->keyBy('id');
    $productsJs = $products->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'price' => (float) $p->price, 'unit' => \App\Models\Product::unitLabel($p->unit), 'variants' => (bool) $p->has_variants,
        'units' => $p->units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (float) $u->factor])->values()])->values();
@endphp
<x-layouts.app :title="__('قائمة الأسعار: :name', ['name' => $list->name])">
    <x-slot:actions>
        <a href="{{ route('price-lists.index') }}" class="btn btn-ghost">{{ __('كل القوائم') }}</a>
        <button type="button" class="btn btn-ghost" onclick="document.getElementById('dlg-print').showModal()">{{ __('طباعة / PDF') }}</button>
        <button type="button" class="btn btn-ghost" onclick="openForm('dlg-bulk', {basis: 'retail', rounding: '0.5', min_quantity: 1, skip_existing: 1})">{{ __('تسعير جماعي') }}</button>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-item', {target: 'product', mode: 'price', min_quantity: 1}); itemTarget('product'); itemMode('price')">+ {{ __('سعر خاص') }}</button>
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
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('بقية الأصناف') }}</dt><dd>{{ $list->adjust_pct != 0 ? ($list->adjust_pct < 0 ? __('خصم :pct% على التجزئة', ['pct' => $pc(abs($list->adjust_pct))]) : __('زيادة :pct% على التجزئة', ['pct' => $pc(abs($list->adjust_pct))])) : __('بسعر التجزئة') }}</dd></div>
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('التقريب') }}</dt><dd>{{ $list->rounding ? $f($list->rounding) : __('بدون') }}</dd></div>
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('العروض الترويجية') }}</dt><dd>{{ $list->with_promotions ? __('تجتمع معها') : __('لا تجتمع') }}</dd></div>
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('الفروع') }}</dt><dd>{{ $list->branch_ids ? $branches->whereIn('id', $list->branch_ids)->pluck('name')->join(__('، ')) : __('كل الفروع') }}</dd></div>
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('الفترة') }}</dt><dd class="tabular-nums">{{ $list->starts_on?->toDateString() ?? __('من الآن') }} ← {{ $list->ends_on?->toDateString() ?? __('مفتوحة') }}</dd></div>
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('الأسعار') }}</dt><dd>{{ $incl ? __('شاملة الضريبة') : __('قبل الضريبة') }}</dd></div>
            </dl>
        </div>
        <div class="card">
            <div class="mb-2 flex items-center justify-between">
                <div class="font-semibold">{{ __('من يأخذ هذه القائمة') }}</div>
                <button type="button" class="text-sm text-brand-600 hover:underline" onclick="document.getElementById('dlg-assign').showModal()">{{ __('ربط عملاء') }}</button>
            </div>
            <div class="flex flex-wrap gap-1.5 text-sm">
                @foreach ($groups as $g)<a href="{{ route('customers', ['group' => $g->id]) }}" class="badge">{{ __('مجموعة:') }} {{ $g->name }} · {{ $g->parties_count }}</a>@endforeach
                @foreach ($customers as $c)<a href="{{ route('parties.show', $c) }}" class="badge badge-good">{{ $c->name }}</a>@endforeach
                @if ($groups->isEmpty() && $customers->isEmpty())<p class="text-slate-500">{{ __('لا أحد بعد — اربط عملاء هنا، أو حدد القائمة لمجموعة من') }} <a href="{{ route('price-lists.index', ['tab' => 'groups']) }}" class="underline">{{ __('مجموعات العملاء') }}</a>.</p>@endif
            </div>
            @if (\App\Platform\PosControls::sellsPos(auth()->user()->establishment))
            <p class="mt-3 text-xs text-slate-500">{{ __('في نقطة البيع، يمكن لمن لديه صلاحية «تعديل سعر البيع» اختيار القائمة يدويًا لعميل نقدي.') }}</p>
            @endif
        </div>
    </div>

    <div class="card mb-4 !p-0">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 p-4 dark:border-slate-800">
            <div class="font-semibold">{{ __('أسعار خاصة للأصناف') }} <span class="text-sm font-normal text-slate-400 tabular-nums">{{ $rows->count() }}</span></div>
            <form class="flex gap-2"><input name="q" value="{{ $q }}" class="input !py-1.5 text-sm" placeholder="{{ __('بحث بالاسم أو الرمز') }}"></form>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الصنف') }}</th><th>{{ __('الوحدة') }}</th><th class="text-end">{{ __('من كمية') }}</th><th class="text-end">{{ __('التجزئة') }}</th><th class="text-end">{{ __('سعر القائمة') }}</th><th class="text-end">{{ __('الفرق') }}</th><th class="text-end">{{ __('الهامش') }}</th><th></th></tr></thead>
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
                            <td><div class="font-medium">{{ $p->name }}</div><div class="text-xs text-slate-400" dir="ltr">{{ $p->sku }}@if ($p->has_variants) <span dir="rtl">· {{ __('كل المتغيرات') }}</span>@endif</div></td>
                            <td class="whitespace-nowrap">{{ $unit?->name ?? \App\Models\Product::unitLabel($p->unit) }}</td>
                            <td class="text-end tabular-nums">{{ $pc($r->min_quantity) }}</td>
                            <td class="text-end tabular-nums text-slate-500">{{ $f($retail) }}</td>
                            <td class="text-end font-semibold tabular-nums">{{ $f($price) }}@if ($r->price === null)<div class="text-xs font-normal text-slate-400">{{ $r->adjust_pct > 0 ? '+' : '' }}{{ $pc($r->adjust_pct) }}%</div>@endif</td>
                            <td class="text-end tabular-nums {{ $diff < 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-500' }}"><bdi dir="ltr">{{ $diff > 0 ? '+' : '' }}{{ number_format($diff, 1) }}%</bdi></td>
                            <td @class(['text-end tabular-nums', 'font-semibold text-rose-600' => $margin !== null && $margin < 0, 'text-slate-500' => $margin === null || $margin >= 0])>{!! $margin === null ? '—' : '<bdi dir="ltr">'.number_format($margin, 1).'%</bdi>' !!}</td>
                            <td class="whitespace-nowrap text-end">
                                <button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openForm("dlg-item", {{ json_encode($values, JSON_UNESCAPED_UNICODE) }}, "{{ route('price-lists.items.update', [$list, $r]) }}"); itemTarget("product"); itemMode(@json($values['mode'])); fillUnits(@json((string) ($r->product_unit_id ?? '')))'><x-icon name="edit" class="size-4" /></button>
                                <form method="POST" action="{{ route('price-lists.items.destroy', [$list, $r]) }}" class="inline">@csrf @method('DELETE')<button class="act act-danger" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><x-icon name="trash" class="size-4" /></button></form>
                            </td>
                        </tr>
                    @empty
                        <x-empty-row cols="8">{{ $q ? __('لا نتائج.') : __('لا توجد أسعار خاصة. أضف سعرًا لصنف (مع شرائح كمية: 1+ و 12+ و 100+)، أو استخدم «تسعير جماعي» لتصنيف كامل بنسبة على التجزئة أو هامش فوق التكلفة.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card !p-0">
        <div class="flex items-center justify-between border-b border-slate-100 p-4 dark:border-slate-800">
            <div class="font-semibold">{{ __('نسب التصنيفات') }}</div>
            <button type="button" class="text-sm text-brand-600 hover:underline" onclick="openForm('dlg-item', {target: 'category', mode: 'pct', min_quantity: 1}); itemTarget('category'); itemMode('pct')">+ {{ __('نسبة لتصنيف') }}</button>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('التصنيف') }}</th><th class="text-end">{{ __('من كمية') }}</th><th class="text-end">{{ __('النسبة على التجزئة') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($catRows as $r)
                        <tr>
                            <td class="font-medium">{{ $r->category->name }}</td>
                            <td class="text-end tabular-nums">{{ $pc($r->min_quantity) }}</td>
                            <td class="text-end tabular-nums"><bdi dir="ltr">{{ $r->adjust_pct > 0 ? '+' : '' }}{{ $pc($r->adjust_pct) }}%</bdi></td>
                            <td class="whitespace-nowrap text-end">
                                <button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openForm("dlg-item", {{ json_encode(['target' => 'category', 'category_id' => (string) $r->category_id, 'min_quantity' => (float) $r->min_quantity, 'mode' => 'pct', 'adjust_pct' => $r->adjust_pct], JSON_UNESCAPED_UNICODE) }}, "{{ route('price-lists.items.update', [$list, $r]) }}"); itemTarget("category"); itemMode("pct")'><x-icon name="edit" class="size-4" /></button>
                                <form method="POST" action="{{ route('price-lists.items.destroy', [$list, $r]) }}" class="inline">@csrf @method('DELETE')<button class="act act-danger" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><x-icon name="trash" class="size-4" /></button></form>
                            </td>
                        </tr>
                    @empty
                        <x-empty-row cols="4" compact>{{ __('لا توجد. مثال: خصم 15% على تصنيف «المواد الغذائية» من 10 قطع.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4 flex justify-end">
        <form method="POST" action="{{ route('price-lists.destroy', $list) }}" onsubmit="return confirm(@js(__('حذف القائمة نهائيًا؟')))">@csrf @method('DELETE')<button class="text-sm text-rose-600 hover:underline">{{ __('حذف القائمة') }}</button></form>
    </div>

    <x-form-dialog id="dlg-item" :label="__('سعر خاص')" :action="route('price-lists.items.store', $list)">
        <input type="hidden" name="target" value="product">
        <div data-it="product" class="sm:col-span-2"><label class="label">{{ __('الصنف') }}</label>
            <select name="product_id" class="input" onchange="fillUnits()" data-picker="product" data-picker-add="0"><option value="">{{ __('اختر الصنف…') }}</option>@foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->has_variants ? ' ('.__('كل المتغيرات').')' : '' }} · {{ $f($p->price) }}</option>@endforeach</select></div>
        <div data-it="product"><label class="label">{{ __('الوحدة') }}</label><select name="product_unit_id" class="input"></select></div>
        <div data-it="category" class="hidden"><label class="label">{{ __('التصنيف') }}</label><select name="category_id" class="input">@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('من كمية (شريحة)') }}</label><input name="min_quantity" type="number" step="any" min="0.001" class="input" dir="ltr" value="1"></div>
        <div data-it="product"><label class="label">{{ __('طريقة التسعير') }}</label><select name="mode" class="input" required onchange="itemMode(this.value)"><option value="price">{{ __('سعر ثابت') }}</option><option value="pct">{{ __('نسبة على التجزئة') }}</option></select></div>
        <div data-mode="price"><label class="label">{{ __('السعر') }} ({{ $incl ? __('شامل الضريبة') : __('قبل الضريبة') }})</label><input name="price" type="number" step="0.01" min="0" class="input" dir="ltr"></div>
        <div data-mode="pct" class="hidden"><label class="label">{{ __('النسبة %') }}</label><input name="adjust_pct" type="number" step="0.001" min="-100" max="1000" class="input" dir="ltr" placeholder="{{ __('−12.5 = خصم') }}"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('الشريحة بوحدة السطر: سعر الكرتون من 5 كراتين مثلًا. سطر الوحدة الأساسية ينطبق على الكرتون أيضًا (× عدد القطع) إذا لم يوجد سطر للكرتون.') }}</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-bulk" :label="__('تسعير جماعي')" :action="route('price-lists.bulk', $list)">
        <div class="sm:col-span-2"><label class="label">{{ __('الأصناف') }}</label><select name="category_id" class="input"><option value="">{{ __('كل الأصناف') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ __('تصنيف:') }} {{ $c->name }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('على أساس') }}</label><select name="basis" class="input" required><option value="retail">{{ __('سعر التجزئة ± نسبة') }}</option><option value="cost">{{ __('التكلفة + هامش') }}</option></select></div>
        <div><label class="label">{{ __('النسبة %') }}</label><input name="value" type="number" step="0.001" min="-100" max="1000" class="input" dir="ltr" required placeholder="{{ __('−10 أو 25') }}"></div>
        <div><label class="label">{{ __('التقريب') }}</label><select name="rounding" class="input">@foreach (['0.01' => 'بدون', '0.05' => '0.05', '0.25' => '0.25', '0.5' => '0.50', '1' => 'ريال', '5' => '5 ريال'] as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('شريحة الكمية') }}</label><input name="min_quantity" type="number" step="any" min="0.001" class="input" dir="ltr" value="1"></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="units" value="1"> {{ __('وحدات البيع الأخرى (كرتون…)') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="skip_existing" value="1" checked> {{ __('لا تغيّر الأسعار الموجودة') }}</label>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يكتب سعرًا ثابتًا لكل صنف (يمكنك تعديله لاحقًا). «التكلفة + هامش» يتخطى الأصناف بدون تكلفة.') }}{{ $incl ? ' '.__('الأسعار شاملة الضريبة: الهامش فوق التكلفة يُحسب على السعر الشامل.') : '' }}</p>
    </x-form-dialog>

    <dialog id="dlg-assign" class="m-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ route('price-lists.assign', $list) }}" class="space-y-3 p-6">
            @csrf
            <div class="flex items-center justify-between"><h3 class="text-lg font-bold">{{ __('ربط عملاء بـ«:name»', ['name' => $list->name]) }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <input class="input !py-1 text-sm" placeholder="{{ __('بحث…') }}" oninput="this.nextElementSibling.querySelectorAll('label').forEach(l => l.hidden = !l.textContent.toLowerCase().includes(this.value.toLowerCase()))">
            <div class="grid max-h-72 gap-1 overflow-y-auto rounded-xl border border-slate-200 p-2 dark:border-slate-700">
                @foreach ($allCustomers as $c)<label class="flex items-center gap-2 rounded px-1 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><input type="checkbox" name="party_ids[]" value="{{ $c->id }}" @checked($c->price_list_id === $list->id)> <span class="truncate">{{ $c->name }}</span>@if ($c->price_list_id && $c->price_list_id !== $list->id)<span class="badge ms-auto text-[10px]">{{ __('قائمة أخرى') }}</span>@endif</label>@endforeach
            </div>
            <p class="text-xs text-slate-500">{{ __('القائمة الخاصة بالعميل تتقدم على قائمة مجموعته.') }}</p>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-3 dark:border-slate-800"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>
    </dialog>

    <dialog id="dlg-print" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="GET" action="{{ route('price-lists.print', $list) }}" target="_blank" class="space-y-3 p-6">
            <div class="flex items-center justify-between"><h3 class="text-lg font-bold">{{ __('طباعة قائمة الأسعار') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <div><label class="label">{{ __('الأصناف') }}</label><select name="only" class="input"><option value="listed">{{ __('المسعّرة بالقائمة فقط') }}</option><option value="all">{{ __('كل الأصناف (بالتجزئة لغير المسعّر)') }}</option></select></div>
            <div><label class="label">{{ __('التصنيف') }}</label><select name="category" class="input"><option value="">{{ __('الكل') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
            <div><label class="label">{{ __('موجهة إلى (اختياري)') }}</label><select name="party" class="input" data-picker="customer"><option value="">—</option>@foreach ($allCustomers as $c)<option value="{{ $c->id }}" data-phone="{{ $c->phone }}">{{ $c->name }}</option>@endforeach</select></div>
            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                <button formaction="{{ route('price-lists.export', $list) }}" class="btn btn-ghost">{{ __('تصدير Excel') }}</button>
                <button formaction="{{ route('price-lists.pdf', $list) }}" class="btn btn-ghost">PDF</button>
                <button class="btn btn-primary">{{ __('طباعة') }}</button>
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
            sel.innerHTML = p ? `<option value="">${p.unit}</option>` + p.units.map(u => `<option value="${u.id}">${u.name} · ${u.factor} ${p.unit}</option>`).join('') : `<option value="">${__('اختر الصنف أولًا')}</option>`;
            sel.value = selected;
        }
    </script>
    @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => { const t = @js(old('target')); if (t) { dlgItem.showModal(); itemTarget(t); itemMode(@js(old('mode', 'price'))); fillUnits(@js((string) old('product_unit_id', ''))); } else if (@js(old('basis'))) document.getElementById('dlg-bulk').showModal(); })</script>@endif
</x-layouts.app>
