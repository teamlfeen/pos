@php $canStock = auth()->user()->can('stock'); @endphp
<x-layouts.app title="الأصناف والمخزون">
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat label="الأصناف" :value="$summary['products']" :hint="$summary['inactive'].' غير مفعّل · '.$summary['services'].' خدمة'" />
        <x-stat label="قيمة المخزون (بالتكلفة)" :value="$summary['stock_cost']" money />
        <x-stat label="قيمة المخزون (بسعر البيع)" :value="$summary['stock_retail']" money tone="good" :hint="'ربح متوقع '.number_format($summary['stock_retail'] - $summary['stock_cost'], 2)" />
        <a href="{{ route('products', ['low' => 1]) }}"><x-stat label="وصل حد الطلب" :value="$summary['low']" :tone="$summary['low'] ? 'warn' : null" hint="صنف × موقع — اضغط للفلترة" class="h-full hover:border-slate-400" /></a>
        <x-stat label="أصناف مصنّعة" :value="$summary['manufactured']" hint="لها وصفة مكونات" />
    </div>
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <form method="GET" class="flex flex-1 flex-wrap gap-2">
            <input name="q" value="{{ $search }}" class="input max-w-md" placeholder="ابحث بالاسم أو رقم الصنف أو الباركود">
            <select name="category" class="input w-44" onchange="this.form.submit()"><option value="">كل التصنيفات</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ $c->name }}</option>@endforeach</select>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="low" value="1" @checked(request()->boolean('low')) onchange="this.form.submit()"> وصل حد الطلب</label>
            <button class="btn btn-ghost">بحث</button>
        </form>
        @if ($canStock)
            <button type="button" class="btn btn-ghost" onclick="openForm('dlg-category')">+ تصنيف</button>
            <button type="button" class="btn btn-primary" onclick='openForm("dlg-product", {type: "stock", unit: "حبة", is_active: 1})'>+ صنف</button>
        @endif
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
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
                @php $stock = $product->locations->keyBy('id'); @endphp
                <tr @class(['opacity-50' => ! $product->is_active])>
                    <td class="min-w-52"><div class="font-medium">{{ $product->name }}</div><div class="text-xs text-slate-500">#{{ $product->sku }} · {{ $product->unit }}{{ $product->type === 'service' ? ' · خدمة' : '' }}</div>@if ($product->hasWarranty())<span class="badge mt-1 me-1 whitespace-nowrap" title="{{ $product->warrantyAgent?->contactLine() }}">ضمان {{ $product->warranty_months }} شهر · {{ $product->warranty_by === 'agent' ? 'الوكيل' : 'المحل' }}</span>@endif @if ($product->components->isNotEmpty())<span class="badge mt-1 whitespace-nowrap" title="{{ $product->components->map(fn ($c) => (float) $c->pivot->quantity.' '.$c->name)->join(' + ') }}">مصنّع · {{ $product->components->count() }} مكوّن</span>@endif</td>
                    <td>{{ $product->category?->name }}</td>
                    <td class="text-xs text-slate-500 tabular-nums" dir="ltr">{{ $product->barcodes->map(fn ($b) => $b->barcode.((float) $b->quantity > 1 ? '×'.(float) $b->quantity : ''))->join(', ') }}</td>
                    <td class="text-end tabular-nums">{{ number_format($product->price, 2) }}</td>
                    <td class="text-end tabular-nums text-slate-500">{{ number_format((float) $product->cost, 2) }}</td>
                    @foreach ($locations as $location)
                        @php $level = $stock[$location->id]->pivot ?? null; @endphp
                        <td class="text-center">
                            @if ($product->type === 'stock' && $canStock)
                                <button type="button" title="جرد / تعديل الرصيد" onclick='openForm("dlg-adjust", {location_id: {{ $location->id }}, counted: {{ $level ? (float) $level->quantity : 0 }}, reorder_level: {{ $level ? (float) $level->reorder_level : 0 }}}, "{{ route('products.adjust', $product) }}"); document.getElementById("adjName").textContent = {{ json_encode($product->name . ' — ' . $location->branch->code . ' · ' . $location->name) }}' @class(['tabular-nums rounded px-2 hover:bg-slate-100 dark:hover:bg-slate-800', 'font-semibold text-amber-600' => $level && $level->quantity <= $level->reorder_level])>{{ $level ? (float) $level->quantity : '—' }}</button>
                            @else
                                <span class="tabular-nums">{{ $level ? (float) $level->quantity : '—' }}</span>
                            @endif
                        </td>
                    @endforeach
                    <td class="text-center font-bold tabular-nums">{{ (float) $product->locations->sum('pivot.quantity') }}</td>
                    <td class="whitespace-nowrap">@if ($canStock)@if ($product->type === 'stock')<button type="button" class="me-3 text-sm text-slate-500 hover:text-brand-600" onclick='openRecipe({{ json_encode(["id" => $product->id, "name" => $product->name, "url" => route("products.components", $product), "rows" => $product->components->map(fn ($c) => ["component_id" => $c->id, "quantity" => (float) $c->pivot->quantity])->values()]) }})'>الوصفة</button>@endif<button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-product", {{ json_encode($product->only(["name", "name_en", "sku", "category_id", "type", "unit", "price", "cost", "tax_rate_id", "is_active", "warranty_months", "warranty_by", "warranty_agent_id", "warranty_terms"]) + ["barcodes" => $product->barcodes->map(fn ($b) => $b->barcode.((float) $b->quantity > 1 ? "×".(float) $b->quantity : ""))->join("\n")]) }}, "{{ route('products.update', $product) }}")'>تعديل</button>@endif</td>
                </tr>
            @empty
                <tr><td colspan="{{ 7 + $locations->count() }}" class="py-6 text-center text-slate-500">لا توجد أصناف.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $products->links() }}</div>
    </div>

    <x-form-dialog id="dlg-product" label="صنف" :action="route('products.store')" wide>
        <div><label class="label">اسم الصنف</label><input name="name" class="input" required></div>
        <div><label class="label">الاسم بالإنجليزي</label><input name="name_en" class="input" dir="ltr"></div>
        <div><label class="label">رقم الصنف (SKU)</label><input name="sku" class="input" required dir="ltr"></div>
        <div><label class="label">التصنيف</label><select name="category_id" class="input"><option value="">—</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div><label class="label">النوع</label><select name="type" class="input"><option value="stock">صنف مخزني</option><option value="service">خدمة (بدون مخزون)</option></select></div>
        <div><label class="label">الوحدة</label><input name="unit" class="input" required placeholder="حبة / كرتون / كجم"></div>
        <div><label class="label">سعر البيع{{ auth()->user()->establishment->prices_include_vat ? ' (شامل الضريبة)' : '' }}</label><input name="price" type="number" step="0.01" min="0" class="input" required dir="ltr"></div>
        <div><label class="label">التكلفة</label><input name="cost" type="number" step="0.0001" min="0" class="input" dir="ltr"></div>
        <div><label class="label">نوع الضريبة</label><select name="tax_rate_id" class="input"><option value="">الافتراضي للمنشأة</option>@foreach ($taxRates as $t)<option value="{{ $t->id }}">{{ $t->label() }}@if ($t->category !== 'S') — {{ \App\Models\TaxRate::CATEGORIES[$t->category] }}@endif</option>@endforeach</select></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> مفعّل للبيع</label>
        <div class="sm:col-span-2"><label class="label">الباركودات (كل سطر باركود، وللكرتون: 6281234567890×12)</label><textarea name="barcodes" rows="3" class="input" dir="ltr"></textarea></div>
        <fieldset class="sm:col-span-2 grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-3 dark:border-slate-700">
            <legend class="px-1 text-sm font-semibold">الضمان</legend>
            <div><label class="label">مدة الضمان (شهر)</label><input name="warranty_months" type="number" min="0" max="120" class="input" dir="ltr" placeholder="فاضي = بدون ضمان" oninput="syncWarranty(this.form)"></div>
            <div data-w><label class="label">المسؤول عن الضمان</label><select name="warranty_by" class="input" onchange="syncWarranty(this.form)" data-on-open>@foreach (App\Models\Product::WARRANTY_BY as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div data-w data-agent><label class="label">الوكيل</label><select name="warranty_agent_id" class="input"><option value="">اختر…</option>@foreach ($agents as $a)<option value="{{ $a->id }}">{{ $a->name }}{{ $a->brand ? ' — '.$a->brand : '' }}</option>@endforeach</select>@if ($agents->isEmpty())<a href="{{ route('warranty.index') }}" class="mt-1 block text-xs underline">أضف وكيلاً أولاً</a>@endif</div>
            <div data-w class="sm:col-span-3"><label class="label">شروط الضمان (تطبع على الفاتورة)</label><input name="warranty_terms" class="input" maxlength="500" placeholder="مثال: لا يشمل سوء الاستخدام أو الكسر"></div>
        </fieldset>
    </x-form-dialog>
    <script>
        function syncWarranty(f) {
            const on = +f.warranty_months.value > 0;
            f.querySelectorAll('[data-w]').forEach(el => el.hidden = !on);
            f.querySelector('[data-agent]').hidden = !on || f.warranty_by.value !== 'agent';
        }
    </script>

    <x-form-dialog id="dlg-category" label="تصنيف" :action="route('categories.store')">
        <div class="sm:col-span-2"><label class="label">الاسم</label><input name="name" class="input" required></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-adjust" label="جرد" :action="'#'">
        <div class="sm:col-span-2 text-sm text-slate-500" id="adjName"></div>
        <input type="hidden" name="location_id">
        <div><label class="label">الكمية الفعلية</label><input name="counted" type="number" step="any" min="0" class="input text-lg" required dir="ltr"></div>
        <div><label class="label">حد إعادة الطلب</label><input name="reorder_level" type="number" step="any" min="0" class="input" dir="ltr"></div>
        <p class="sm:col-span-2 text-xs text-slate-500">الفرق عن الرصيد الحالي يتسجّل حركة «تسوية جرد» باسمك.</p>
    </x-form-dialog>
    <x-form-dialog id="dlg-recipe" label="وصفة" :action="'#'" wide>
        <div class="sm:col-span-2 text-sm"><span class="font-semibold" id="recipeName"></span><p class="mt-1 text-xs text-slate-500">مكونات وحدة واحدة من الصنف. أمر الإنتاج يخصمها من المخزون ويحسب تكلفة الصنف منها. احذف كل المكونات ليرجع صنفاً عادياً.</p></div>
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
            el.innerHTML = `<select name="components[${i}][component_id]" class="input flex-1" onchange="recipeCost()">${rProducts.filter(p => p.id !== rSelf).map(p => `<option value="${p.id}" ${p.id === row.component_id ? 'selected' : ''}>${p.name.replace(/</g, '&lt;')} (${p.unit.replace(/</g, '&lt;')})</option>`).join('')}</select>`
                + `<input name="components[${i}][quantity]" type="number" min="0" step="any" value="${row.quantity ?? 1}" class="input w-28" dir="ltr" oninput="recipeCost()">`
                + `<button type="button" class="w-6 text-slate-400 hover:text-rose-600" onclick="this.parentElement.remove(); recipeCost()" aria-label="حذف">✕</button>`;
            document.getElementById('recipeRows').append(el);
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
            document.getElementById('recipeRows').innerHTML = '';
            (r.rows.length ? r.rows : [{}]).forEach(addRecipeRow);
        }
    </script>
</x-layouts.app>
