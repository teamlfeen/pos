@php $canStock = auth()->user()->can('stock'); @endphp
<x-layouts.app title="الأصناف والمخزون">
    <x-slot:actions><a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null]) }}" class="btn btn-ghost" title="تصدير القائمة الحالية إلى Excel بالتصفية والبحث الحاليين، وبأعمدة قالب الاستيراد">تصدير Excel</a>@if ($canStock)<a href="{{ route('imports.index', ['type' => 'products']) }}" class="btn btn-ghost">استيراد</a><a href="{{ route('labels.index') }}" class="btn btn-ghost">ملصقات</a><button type="button" class="btn btn-ghost" onclick="openForm('dlg-category')">+ تصنيف</button><button type="button" class="btn btn-primary" onclick='openProduct({type: "stock", unit: "حبة", is_active: 1})'>+ صنف</button>@endif</x-slot:actions>
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat label="الأصناف" :value="$summary['products']" :hint="$summary['inactive'].' غير مفعّل · '.$summary['services'].' خدمة'" />
        <x-stat label="قيمة المخزون (بالتكلفة)" :value="$summary['stock_cost']" money />
        <x-stat label="قيمة المخزون (بسعر البيع)" :value="$summary['stock_retail']" money tone="good" :hint="'ربح متوقع '.number_format($summary['stock_retail'] - $summary['stock_cost'], 2)" />
        <a href="{{ route('products', ['low' => 1]) }}"><x-stat label="وصل حد الطلب" :value="$summary['low']" :tone="$summary['low'] ? 'warn' : null" hint="صنف × موقع — اضغط للتصفية" class="h-full hover:border-slate-400" /></a>
        <x-stat label="أصناف مصنّعة" :value="$summary['manufactured']" hint="لها وصفة مكونات" />
    </div>
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <form method="GET" class="flex flex-1 flex-wrap gap-2">
            <input name="q" value="{{ $search }}" class="input max-w-md" placeholder="ابحث بالاسم أو رقم الصنف أو الباركود">
            <select name="category" class="input w-44" onchange="this.form.submit()"><option value="">كل التصنيفات</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ $c->name }}</option>@endforeach</select>
            @if ($brands->isNotEmpty())<select name="brand" class="input w-40" onchange="this.form.submit()"><option value="">كل الماركات</option>@foreach ($brands as $b)<option value="{{ $b->id }}" @selected(request('brand') == $b->id)>{{ $b->name }} ({{ $b->products_count }})</option>@endforeach</select>@endif
            <select name="supplier" class="input w-44" onchange="this.form.submit()"><option value="">كل الموردين</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(request('supplier') == $s->id)>{{ $s->name }}</option>@endforeach</select>
            @if ($agents->isNotEmpty() || request('agent'))<select name="agent" class="input w-44" onchange="this.form.submit()" aria-label="وكيل الضمان"><option value="">كل الوكلاء</option>@foreach ($agents as $a)<option value="{{ $a->id }}" @selected(request('agent') == $a->id)>{{ $a->name }}</option>@endforeach</select>@endif
            @include('partials.custom-filters', ['fields' => $cfFilters, 'selected' => $cf])
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="low" value="1" @checked(request()->boolean('low')) onchange="this.form.submit()"> وصل حد الطلب</label>
            <button class="btn btn-ghost">بحث</button>
        </form>
        <div data-cols-slot="products"></div>
    </div>

    <div class="card overflow-x-auto">
        <table class="table" data-cols="products">
            <thead>
            <tr>
                <th>الصنف</th><th>التصنيف</th><th>الباركود</th><th class="text-end">السعر</th><th class="text-end">التكلفة</th>
                @foreach ($locations as $location)
                    <th class="whitespace-nowrap text-center">{{ $location->branch->code }}<div class="text-xs font-normal">{{ $location->name }}</div></th>
                @endforeach
                <th class="text-center">الإجمالي</th><th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($products as $product)
                @php
                    $stock = $product->locations->keyBy('id');
                    $isParent = $product->has_variants;
                    // الصنف الأب: الرصيد مجموع متغيراته لكل موقع، والسعر من أقل لأعلى
                    $vStock = $isParent ? $product->variants->flatMap(fn ($v) => $v->locations)->groupBy('id')->map(fn ($g) => $g->sum('pivot.quantity')) : collect();
                    $vPrices = $isParent ? $product->variants->where('is_active', true)->pluck('price')->map(fn ($p) => (float) $p) : collect();
                @endphp
                <tr @class(['opacity-50' => ! $product->is_active])>
                    <td class="min-w-52"><div class="flex items-start gap-3">
                        @php $img = $product->imageUrl(); @endphp
                        <button type="button" @can('stock') onclick="openImage({{ json_encode(['id' => $product->id, 'name' => $product->name, 'url' => $img]) }})" @endcan class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50 text-sm font-bold text-slate-400 dark:border-slate-700 dark:bg-slate-800" title="{{ $img ? 'تغيير الصورة' : 'إضافة صورة' }}" aria-label="صورة {{ $product->name }}">
                            @if ($img)<img src="{{ $img }}" alt="" class="h-full w-full object-cover" loading="lazy">@else{{ mb_substr($product->name, 0, 1) }}@endif
                        </button><div class="min-w-0"><div class="font-medium">{{ $product->name }}</div><div class="text-xs text-slate-500">#{{ $product->sku }} · {{ App\Models\Product::unitLabel($product->unit) }}{{ $product->units->isNotEmpty() ? ' + '.$product->units->pluck('name')->join('، ') : '' }}{{ $product->type === 'service' ? ' · خدمة' : '' }}@if ($product->brand) · <span title="الماركة" class="font-medium text-slate-600 dark:text-slate-300">{{ $product->brand->name }}</span>@endif @if ($product->preferredSupplier) · <span title="المورد">{{ $product->preferredSupplier->name }}</span>@endif @foreach (\App\Models\CustomField::shown(\App\Models\CustomField::for($product->establishment_id, 'product'), $product->custom_fields, true) as $cfLabel => $cfValue) · <span title="{{ $cfLabel }}">{{ $cfLabel }}: {{ $cfValue }}</span>@endforeach</div>@if ($isParent)<a href="{{ route('products.variants', $product) }}" class="badge mt-1 me-1 whitespace-nowrap hover:underline">{{ $product->variants->where('is_active', true)->count() }} متغير · {{ collect($product->variant_options)->pluck('name')->join(' × ') }}</a>@endif @if ($product->hasWarranty())<span class="badge mt-1 me-1 whitespace-nowrap" title="{{ $product->warrantyAgent?->contactLine() }}">ضمان {{ $product->warranty_months }} شهر · {{ $product->warranty_by === 'agent' ? 'الوكيل' : 'المحل' }}</span>@endif @if ($product->isBundle())<span class="badge mt-1 whitespace-nowrap" title="{{ $product->components->map(fn ($c) => (float) $c->pivot->quantity.' '.$c->name)->join(' + ') }}">طقم · {{ $product->components->count() }} مكوّن@if ($product->components->isNotEmpty()) · يوفّر {{ number_format(max(0, $product->components->sum(fn ($c) => (float) $c->price * (float) $c->pivot->quantity) - (float) $product->price), 2) }}@endif</span>@elseif ($product->components->isNotEmpty())<span class="badge mt-1 whitespace-nowrap" title="{{ $product->components->map(fn ($c) => (float) $c->pivot->quantity.' '.$c->name)->join(' + ') }}">مصنّع · {{ $product->components->count() }} مكوّن</span>@endif</div></div></td>
                    <td>{{ $product->category?->name }}</td>
                    <td class="text-xs text-slate-500 tabular-nums" dir="ltr">@if ($isParent)<span dir="rtl">على المتغيرات</span>@endif{{ $product->barcodes->map(fn ($b) => $b->barcode.((float) $b->quantity > 1 ? '×'.(float) $b->quantity : ''))->join(', ') }}</td>
                    <td class="text-end tabular-nums whitespace-nowrap">@if ($isParent && $vPrices->isNotEmpty() && $vPrices->min() != $vPrices->max()){{ number_format($vPrices->min(), 2) }} – {{ number_format($vPrices->max(), 2) }}@else{{ number_format($isParent && $vPrices->isNotEmpty() ? $vPrices->min() : $product->price, 2) }}@endif<span class="text-xs text-slate-500"> / {{ App\Models\Product::unitLabel($product->unit) }}</span>
                        @foreach ($product->units as $u)<div class="text-xs text-slate-500" title="{{ $u->barcode }}">{{ number_format($product->salePrice($u), 2) }} / {{ $u->name }} ({{ (float) $u->factor }})</div>@endforeach
                        @if ($product->branch_pricing)<span class="badge mt-1" title="{{ $product->branchPrices->count() }} سعر خاص">يختلف حسب الفرع</span>@endif</td>
                    <td class="text-end tabular-nums text-slate-500">{{ number_format((float) $product->cost, 2) }}</td>
                    @foreach ($locations as $location)
                        @php $level = $stock[$location->id]->pivot ?? null; @endphp
                        <td class="text-center">
                            @if ($isParent)
                                <a href="{{ route('products.variants', [$product, 'location' => $location->id]) }}" class="tabular-nums rounded px-2 hover:bg-slate-100 dark:hover:bg-slate-800">{{ isset($vStock[$location->id]) ? (float) $vStock[$location->id] : '—' }}</a>
                            @elseif ($product->type === 'stock' && $canStock)
                                <button type="button" title="جرد / تعديل الرصيد" onclick='openForm("dlg-adjust", {location_id: {{ $location->id }}, counted: {{ $level ? (float) $level->quantity : 0 }}, reorder_level: {{ $level ? (float) $level->reorder_level : 0 }}}, "{{ route('products.adjust', $product) }}"); document.getElementById("adjName").textContent = {{ json_encode($product->name . ' — ' . $location->branch->code . ' · ' . $location->name) }}' @class(['tabular-nums rounded px-2 hover:bg-slate-100 dark:hover:bg-slate-800', 'font-semibold text-amber-600' => $level && $level->quantity <= $level->reorder_level])>{{ $level ? (float) $level->quantity : '—' }}</button>
                            @else
                                <span class="tabular-nums">{{ $level ? (float) $level->quantity : '—' }}</span>
                            @endif
                        </td>
                    @endforeach
                    <td class="text-center font-bold tabular-nums">{{ (float) ($isParent ? $vStock->sum() : $product->locations->sum('pivot.quantity')) }}</td>
                    <td class="whitespace-nowrap">@if ($isParent)<a href="{{ route('products.variants', $product) }}" class="me-3 text-sm font-medium text-slate-700 hover:text-brand-600 dark:text-slate-200">المتغيرات</a>@endif @if ($canStock)@if (($product->type === 'stock' || $product->isBundle()) && ! $isParent)<button type="button" class="me-3 text-sm text-slate-500 hover:text-brand-600" onclick='openRecipe({{ json_encode(["id" => $product->id, "name" => $product->name, "bundle" => $product->isBundle(), "url" => route("products.components", $product), "rows" => $product->components->map(fn ($c) => ["component_id" => $c->id, "quantity" => (float) $c->pivot->quantity])->values()]) }})'>{{ $product->isBundle() ? 'المكونات' : 'الوصفة' }}</button>@endif<a href="{{ route('labels.index', ['product' => $product->id]) }}" class="me-3 text-sm text-slate-500 hover:text-brand-600">ملصق</a><button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openProduct({{ json_encode($product->formValues()) }}, "{{ route('products.update', $product) }}")'>تعديل</button>@endif</td>
                </tr>
            @empty
                <tr><td colspan="{{ 7 + $locations->count() }}" class="py-6 text-center text-slate-500">لا توجد أصناف.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $products->links() }}</div>
    </div>

    <x-form-dialog id="dlg-product" label="صنف" :action="route('products.store')" hint="الاسم والرمز والوحدة والسعر تكفي للبيع — الباقي اختياري." wide tabs>
        <div class="fd-sec">البيانات الأساسية</div>
        <div><label class="label">اسم الصنف</label><input name="name" class="input" required></div>
        <div><label class="label">الاسم بالإنجليزي</label><input name="name_en" class="input" dir="ltr"></div>
        <div><label class="label">رقم الصنف (SKU)</label><input name="sku" class="input" required dir="ltr"></div>
        <div><label class="label">التصنيف</label><select name="category_id" class="input"><option value="">—</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div><label class="label">الماركة <span class="text-xs font-normal text-slate-400">(اختياري)</span></label><input name="brand" class="input" list="brandList" maxlength="100" autocomplete="off" placeholder="اكتب أو اختر — تُضاف الجديدة تلقائيًا"><datalist id="brandList">@foreach ($brands as $b)<option value="{{ $b->name }}">@endforeach</datalist></div>
        <div><label class="label">المورد <span class="text-xs font-normal text-slate-400">(اختياري)</span></label><select name="preferred_supplier_id" class="input" data-picker="supplier" data-picker-add="0"><option value="">بدون — آخر مورد اشتُري منه</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">تطلب منه الطلبيات الذكية عند نقص الصنف</p></div>
        <div><label class="label">النوع</label><select name="type" class="input"><option value="stock">صنف مخزني</option><option value="service">خدمة (بدون مخزون)</option><option value="bundle">طقم / باقة (يخصم مكوناته عند البيع)</option></select></div>
        <div><label class="label">الوحدة</label><input name="unit" class="input" required placeholder="حبة / كرتون / كجم"></div>
        <div class="fd-sec">السعر والضريبة</div>
        <div><label class="label">سعر البيع{{ auth()->user()->establishment->prices_include_vat ? ' (شامل الضريبة)' : '' }}</label><input name="price" type="number" step="0.01" min="0" class="input" required dir="ltr"></div>
        <div><label class="label">التكلفة</label><input name="cost" type="number" step="0.0001" min="0" class="input" dir="ltr"></div>
        <div><label class="label">نوع الضريبة</label><select name="tax_rate_id" class="input"><option value="">الافتراضي للمنشأة</option>@foreach ($taxRates as $t)<option value="{{ $t->id }}">{{ $t->label() }}@if ($t->category !== 'S') — {{ \App\Models\TaxRate::CATEGORIES[$t->category] }}@endif</option>@endforeach</select></div>
        <div class="fd-sec">البيع والتتبع</div>
        <label class="fd-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked><span><span class="block font-medium">مفعّل للبيع</span><span class="text-xs text-slate-500">يظهر في نقطة البيع والمتجر</span></span></label>
        <label class="fd-check"><input type="hidden" name="track_batches" value="0"><input type="checkbox" name="track_batches" value="1"><span><span class="block font-medium">الدفعات والصلاحية</span><span class="text-xs text-slate-500">يصرف الأقرب انتهاءً أولًا</span></span></label>
        <label class="fd-check"><input type="hidden" name="track_serials" value="0"><input type="checkbox" name="track_serials" value="1"><span><span class="block font-medium">الرقم التسلسلي / IMEI</span><span class="text-xs text-slate-500">لكل قطعة رقم مربوط بالضمان</span></span></label>
        <label class="fd-check"><input type="hidden" name="is_weighed" value="0"><input type="checkbox" name="is_weighed" value="1"><span><span class="block font-medium">منتج موزون</span><span class="text-xs text-slate-500">يباع بالكيلو ويُقرأ وزنه من باركود الميزان</span></span></label>
        <div class="hidden [form:has(input[name=is_weighed]:checked)_&]:block"><label class="label">رقم الصنف في الميزان (PLU)</label><input name="scale_code" class="input" dir="ltr" inputmode="numeric" maxlength="6" placeholder="مثال: 1024"><p class="mt-1 text-xs text-slate-500">الرقم نفسه المبرمج في الميزان</p></div>
        <label class="fd-check" data-new-only><input type="checkbox" name="with_variants" value="1"><span><span class="block font-medium">صنف بمتغيرات</span><span class="text-xs text-slate-500">لون، مقاس، سعة… لكل تركيبة رمز وباركود ومخزون</span></span></label>
        <div class="sm:col-span-2" data-simple-only><label class="label">باركودات الوحدة الأساسية <span class="text-xs font-normal text-slate-400">(كل سطر باركود)</span></label><textarea name="barcodes" rows="2" class="input" dir="ltr"></textarea></div>
        @include('partials.custom-fields', ['entity' => 'product'])
        <div class="fd-sec">الوحدات والفروع والضمان</div>
        <fieldset class="sm:col-span-2 min-w-0 space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
            <legend class="px-1 text-sm font-semibold">الوحدات</legend>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="has_units" value="0"><input type="checkbox" name="has_units" value="1" onchange="syncUnits()"> هل للصنف أكثر من وحدة؟ <span class="text-xs text-slate-500">(مثل علبة أو كرتون — المخزون يبقى بالوحدة الأساسية)</span></label>
            <div data-units hidden>
                <div class="grid grid-cols-12 gap-2 px-1 text-xs text-slate-500"><span class="col-span-2">الوحدة</span><span class="col-span-2">كم <b data-base-name></b> فيها</span><span class="col-span-2">سعر البيع</span><span class="col-span-2">تكلفة الشراء</span><span class="col-span-3">الباركود</span><span title="الوحدة الافتراضية في فاتورة الشراء">شراء</span></div>
                <div id="unitRows" class="mt-1 space-y-2"></div>
                <button type="button" class="btn btn-ghost mt-2" onclick="addUnitRow()">+ وحدة</button>
                <p class="mt-1 text-xs text-slate-500">السعر الفارغ = المعامل × سعر الوحدة الأساسية. مسح باركود الوحدة في نقطة البيع يضيفها مباشرة.</p>
            </div>
        </fieldset>
        <fieldset class="sm:col-span-2 min-w-0 space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
            <legend class="px-1 text-sm font-semibold">الأسعار في الفروع</legend>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="branch_pricing" value="0"><input type="checkbox" name="branch_pricing" value="1" onchange="syncUnits()"> هل يختلف السعر بين الفروع؟</label>
            <div data-branch hidden class="overflow-x-auto">
                <table class="table text-sm"><thead id="bpHead"></thead><tbody id="bpBody"></tbody></table>
                <p class="mt-1 text-xs text-slate-500">اترك الخانة فارغة ليستخدم الفرع السعر العام.</p>
            </div>
        </fieldset>
        <fieldset class="sm:col-span-2 grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-3 dark:border-slate-700">
            <legend class="px-1 text-sm font-semibold">الضمان</legend>
            <div><label class="label">مدة الضمان (شهر)</label><input name="warranty_months" type="number" min="0" max="120" class="input" dir="ltr" placeholder="فارغ = بدون ضمان" oninput="syncWarranty(this.form)"></div>
            <div data-w><label class="label">المسؤول عن الضمان</label><select name="warranty_by" class="input" onchange="syncWarranty(this.form)" data-on-open>@foreach (App\Models\Product::WARRANTY_BY as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div data-w data-agent><label class="label">الوكيل</label><select name="warranty_agent_id" class="input"><option value="">اختر…</option>@foreach ($agents as $a)<option value="{{ $a->id }}">{{ $a->name }}{{ $a->brand ? ' — '.$a->brand : '' }}</option>@endforeach</select>@if ($agents->isEmpty())<a href="{{ route('warranty.index') }}" class="mt-1 block text-xs underline">أضف وكيلًا أولًا</a>@endif</div>
            <div data-w class="sm:col-span-3"><label class="label">شروط الضمان (تطبع على الفاتورة)</label><input name="warranty_terms" class="input" maxlength="500" placeholder="مثال: لا يشمل سوء الاستخدام أو الكسر"></div>
        </fieldset>
    </x-form-dialog>
    <script>
        const BRANCHES = {{ Illuminate\Support\Js::from($branches) }};
        let unitN = 0, bpValues = {};
        const pf = () => document.querySelector('#dlg-product form');
        const escA = v => String(v ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
        function addUnitRow(u = {}) {
            const i = unitN++, row = document.createElement('div');
            row.className = 'grid grid-cols-12 items-center gap-2';
            row.dataset.k = i;
            row.innerHTML = `<input type="hidden" name="units[${i}][id]" value="${u.id ?? ''}">
                <input name="units[${i}][name]" value="${escA(u.name)}" class="input col-span-2" placeholder="كرتون" maxlength="40">
                <input name="units[${i}][factor]" value="${u.factor ?? ''}" type="number" step="any" min="0" class="input col-span-2" placeholder="12" dir="ltr">
                <input name="units[${i}][price]" value="${u.price ?? ''}" type="number" step="0.01" min="0" class="input col-span-2" placeholder="تلقائي" dir="ltr">
                <input name="units[${i}][cost]" value="${u.cost ?? ''}" type="number" step="0.0001" min="0" class="input col-span-2" placeholder="تلقائي" dir="ltr">
                <input name="units[${i}][barcode]" value="${escA(u.barcode)}" class="input col-span-3" dir="ltr">
                <span class="flex items-center gap-1"><input type="checkbox" name="units[${i}][is_default_purchase]" value="1" ${u.is_default_purchase ? 'checked' : ''} title="الوحدة الافتراضية في الشراء"><button type="button" class="text-rose-600" title="حذف" onclick="this.closest('[data-k]').remove(); syncUnits()">✕</button></span>`;
            document.getElementById('unitRows').append(row);
            row.querySelector('[name$="[name]"]').addEventListener('input', renderBranchPrices);
        }
        // جدول سعر الفروع: صف لكل فرع، وعمود للوحدة الأساسية وكل وحدة
        function renderBranchPrices() {
            const f = pf();
            document.querySelectorAll('#bpBody input').forEach(el => bpValues[el.name] = el.value);
            const cols = [{k: 'base', name: f.unit.value || 'الأساسية'}, ...(f.has_units[1].checked ? [...document.querySelectorAll('#unitRows [data-k]')].map(r => ({k: r.dataset.k, name: r.querySelector('[name$="[name]"]').value || '—'})) : [])];
            document.getElementById('bpHead').innerHTML = `<tr><th>الفرع</th>${cols.map(c => `<th>${escA(c.name)}</th>`).join('')}</tr>`;
            document.getElementById('bpBody').innerHTML = BRANCHES.map(b => `<tr><td class="whitespace-nowrap">${escA(b.code)} · ${escA(b.name)}</td>${cols.map(c => { const n = `branch_prices[${b.id}][${c.k}]`; return `<td><input name="${n}" value="${escA(bpValues[n])}" type="number" step="0.01" min="0" class="input !py-1 w-28" placeholder="عام" dir="ltr"></td>`; }).join('')}</tr>`).join('');
        }
        function syncUnits() {
            const f = pf();
            f.querySelector('[data-units]').hidden = !f.has_units[1].checked;
            f.querySelector('[data-branch]').hidden = !f.branch_pricing[1].checked;
            f.querySelector('[data-base-name]').textContent = f.unit.value || 'وحدة';
            if (f.has_units[1].checked && !document.querySelector('#unitRows [data-k]')) addUnitRow();
            renderBranchPrices();
        }
        function openProduct(values, action = null) {
            openForm('dlg-product', values, action);
            const f = pf();
            f.has_units[1].checked = !!values.has_units; f.branch_pricing[1].checked = !!values.branch_pricing;
            document.getElementById('unitRows').innerHTML = ''; unitN = 0; bpValues = {};
            (values.units || []).forEach(u => addUnitRow(u));
            for (const [b, prices] of Object.entries(values.branch_prices || {})) for (const [k, v] of Object.entries(prices)) bpValues[`branch_prices[${b}][${k}]`] = v;
            document.getElementById('bpBody').innerHTML = '';
            syncUnits(); syncWarranty(f);
            // الصنف الأب: الباركود والوحدات والنوع على المتغيرات
            f.querySelector('[data-new-only]').hidden = !!action;
            f.querySelectorAll('[data-simple-only]').forEach(el => el.hidden = !!values.has_variants);
            f.type.closest('div').hidden = !!values.has_variants;
            f.querySelector('[data-units]').closest('fieldset').hidden = !!values.has_variants;
            f.querySelector('[data-branch]').closest('fieldset').hidden = !!values.has_variants;
        }
        addEventListener('DOMContentLoaded', () => pf().unit.addEventListener('input', syncUnits));
        function syncWarranty(f) {
            const on = +f.warranty_months.value > 0;
            f.querySelectorAll('[data-w]').forEach(el => el.hidden = !on);
            f.querySelector('[data-agent]').hidden = !on || f.warranty_by.value !== 'agent';
        }
    </script>

    @can('stock')
        <dialog id="dlg-image" class="m-auto w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" enctype="multipart/form-data" class="space-y-4 p-6" id="img-form">@csrf
                <div class="flex items-center justify-between"><h3 class="text-lg font-bold">صورة <span id="img-name"></span></h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button></div>
                <label class="flex aspect-square cursor-pointer items-center justify-center overflow-hidden rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-800">
                    <img id="img-preview" alt="" class="hidden h-full w-full object-contain">
                    <span id="img-empty">اضغط لاختيار صورة أو تصويرها<br><span class="text-xs">JPG / PNG / WebP — يُصغَّر حجمها تلقائيًا</span></span>
                    <input type="file" name="image" accept="image/*" class="sr-only" required onchange="const f = this.files[0]; if (f) { const p = document.getElementById('img-preview'); p.src = window.URL.createObjectURL(f); p.classList.remove('hidden'); document.getElementById('img-empty').classList.add('hidden'); }">
                </label>
                <div class="flex justify-between gap-2">
                    <button type="submit" form="img-del" id="img-del-btn" class="btn btn-ghost text-rose-600" onclick="return confirm('حذف الصورة؟')">حذف الصورة</button>
                    <span class="flex gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">إلغاء</button><button class="btn btn-primary">حفظ</button></span>
                </div>
            </form>
            <form method="POST" id="img-del">@csrf @method('DELETE')</form>
        </dialog>
        <script>
            function openImage(p) {
                const d = document.getElementById('dlg-image'), f = document.getElementById('img-form'), pv = document.getElementById('img-preview');
                f.reset(); f.action = `{{ url('/products') }}/${p.id}/image`; document.getElementById('img-del').action = f.action;
                document.getElementById('img-name').textContent = p.name;
                pv.src = p.url || ''; pv.classList.toggle('hidden', !p.url); document.getElementById('img-empty').classList.toggle('hidden', !!p.url);
                f.image.required = true; document.getElementById('img-del-btn').classList.toggle('invisible', !p.url);
                d.showModal();
            }
        </script>
    @endcan

    <x-form-dialog id="dlg-category" label="تصنيف" :action="route('categories.store')">
        <div class="sm:col-span-2"><label class="label">الاسم</label><input name="name" class="input" required></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-adjust" label="جرد" :action="'#'">
        <div class="sm:col-span-2 text-sm text-slate-500" id="adjName"></div>
        <input type="hidden" name="location_id">
        <div><label class="label">الكمية الفعلية</label><input name="counted" type="number" step="any" min="0" class="input text-lg" required dir="ltr"></div>
        <div><label class="label">حد إعادة الطلب</label><input name="reorder_level" type="number" step="any" min="0" class="input" dir="ltr"></div>
        <p class="sm:col-span-2 text-xs text-slate-500">يُسجَّل الفرق عن الرصيد الحالي حركةَ «تسوية جرد» باسمك.</p>
    </x-form-dialog>
    <x-form-dialog id="dlg-recipe" label="وصفة" :action="'#'" wide>
        <div class="sm:col-span-2 text-sm"><span class="font-semibold" id="recipeName"></span><p class="mt-1 text-xs text-slate-500" id="recipeHint">مكونات وحدة واحدة من الصنف. أمر الإنتاج يخصمها من المخزون ويحسب تكلفة الصنف منها. احذف كل المكونات ليعود صنفًا عاديًا.</p></div>
        <div class="sm:col-span-2 space-y-2" id="recipeRows"></div>
        <div class="sm:col-span-2 flex items-center justify-between">
            <button type="button" class="btn btn-ghost" onclick="addRecipeRow()">+ مكوّن</button>
            <span class="text-sm text-slate-500">تكلفة الوحدة التقديرية: <b class="tabular-nums" id="recipeCost">0.00</b></span>
        </div>
    </x-form-dialog>
    <script>
        const rProducts = {{ Illuminate\Support\Js::from($stockProducts) }};
        let rN = 0, rSelf = null;
        function addRecipeRow(row = {}) {
            const i = rN++, el = document.createElement('div');
            el.className = 'flex gap-2';
            el.innerHTML = `<select name="components[${i}][component_id]" class="input flex-1" onchange="recipeCost()" data-picker="product" data-picker-add="0">${rProducts.filter(p => p.id !== rSelf).map(p => `<option value="${p.id}" ${p.id === row.component_id ? 'selected' : ''}>${p.name.replace(/</g, '&lt;')} (${p.unit.replace(/</g, '&lt;')})</option>`).join('')}</select>`
                + `<input name="components[${i}][quantity]" type="number" min="0" step="any" value="${row.quantity ?? 1}" class="input w-28" dir="ltr" oninput="recipeCost()">`
                + `<button type="button" class="w-6 text-slate-400 hover:text-rose-600" onclick="this.parentElement.remove(); recipeCost()" aria-label="حذف">✕</button>`;
            document.getElementById('recipeRows').append(el);
            window.picker?.enhance(el.querySelector('select'));
            recipeCost();
        }
        function recipeCost() {
            let t = 0;
            document.querySelectorAll('#recipeRows > div').forEach(r => {
                const p = rProducts.find(p => p.id == r.querySelector('select').value);
                t += (p ? +p.cost : 0) * (+r.querySelector('input').value || 0);
            });
            document.getElementById('recipeCost').textContent = t.toFixed(2);
        }
        function openRecipe(r) {
            rSelf = r.id;
            openForm('dlg-recipe', {}, r.url);
            document.getElementById('recipeName').textContent = r.name;
            document.querySelector('#dlg-recipe [data-title]').textContent = r.bundle ? 'مكونات الطقم' : 'وصفة التصنيع';
            document.getElementById('recipeHint').textContent = r.bundle
                ? 'مكونات طقم واحد. البيع يخصمها من مخزون موقع البيع، والمرتجع يعيدها، والمتاح = أقل عدد من الأطقم تكفيه المكونات. تكلفة الطقم = مجموع تكلفة مكوناته.'
                : 'مكونات وحدة واحدة من الصنف. أمر الإنتاج يخصمها من المخزون ويحسب تكلفة الصنف منها. احذف كل المكونات ليعود صنفًا عاديًا.';
            document.getElementById('recipeRows').innerHTML = '';
            (r.rows.length ? r.rows : [{}]).forEach(addRecipeRow);
        }
    </script>
</x-layouts.app>
