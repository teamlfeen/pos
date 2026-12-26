<x-layouts.app :title="__('إضافات الأصناف')">
    <x-slot:subtitle>{{ __('مجموعات خيارات تُربط بالأصناف: الحجم، والإضافات، و«بدون…». تُختار في نقطة البيع عند إضافة الصنف، ويزيد سعر الخيار سعر الصنف، وتظهر في تذكرة المطبخ والفاتورة.') }}</x-slot:subtitle>
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openMod()">+ {{ __('مجموعة') }}</button>
    </x-slot:actions>

    @if ($groups->isEmpty())
        <div class="card py-12 text-center text-slate-500">
            <p>{{ __('لا توجد مجموعات إضافات بعد.') }}</p>
            <p class="mt-1 text-sm">{{ __('مثال: «الحجم» (إجباري، خيار واحد: صغير، وسط +3، كبير +5)، أو «الإضافات» (اختياري: جبن +4، صوص +2).') }}</p>
        </div>
    @else
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($groups as $g)
                <div @class(['card !p-4', 'opacity-60' => ! $g->is_active])>
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="truncate font-bold">{{ $g->name }}</div>
                            <div class="text-xs text-slate-500">{{ $g->ruleLabel() }}</div>
                        </div>
                        @if (! $g->is_active)<span class="badge shrink-0">{{ __('موقوفة') }}</span>@else<span class="badge shrink-0 tabular-nums">{{ __(':n صنف', ['n' => $g->products_count]) }}</span>@endif
                    </div>
                    <ul class="mt-3 flex flex-wrap gap-1.5 text-sm">
                        @foreach ($g->options as $o)
                            <li @class(['rounded-lg border border-slate-200 px-2 py-0.5 dark:border-slate-700', 'opacity-50 line-through' => ! $o->is_active])>{{ $o->name }}@if ((float) $o->price) <span class="tabular-nums text-slate-500">+{{ number_format((float) $o->price, 2) }}</span>@endif @if ($o->is_default)<span class="text-xs text-slate-500">· {{ __('افتراضي') }}</span>@endif @if ($g->allow_qty && $o->max_qty)<span class="text-xs text-slate-500">· {{ __('حتى :n', ['n' => $o->max_qty]) }}</span>@endif @if ($o->product)<span class="text-xs text-slate-500" title="{{ __('يُخصم من المخزون عن كل وحدة مبيعة') }}">· {{ $o->product->name }} × <bdi class="tabular-nums">{{ rtrim(rtrim(number_format((float) $o->quantity, 4, '.', ''), '0'), '.') }}</bdi></span>@endif</li>
                        @endforeach
                    </ul>
                    @if ($g->products->isNotEmpty())
                        <p class="mt-2 line-clamp-2 text-xs text-slate-500">{{ $g->products->pluck('name')->join(__('، ')) }}</p>
                    @else
                        <p class="mt-2 text-xs text-amber-700 dark:text-amber-400">{{ __('غير مربوطة بأي صنف، فلا تظهر في نقطة البيع.') }}</p>
                    @endif
                    <div class="mt-3 flex items-center gap-3 text-sm">
                        <button type="button" class="text-slate-600 underline-offset-4 hover:underline dark:text-slate-300" onclick='openMod({{ json_encode([
                            'name' => $g->name, 'name_en' => $g->name_en, 'kind' => $g->kind(), 'required' => $g->min_select > 0 ? '1' : '0', 'min_select' => $g->min_select ?: null, 'max_select' => $g->max_select, 'allow_qty' => $g->allow_qty ? '1' : '0', 'is_active' => $g->is_active ? '1' : '0',
                            'options' => $g->options->map(fn ($o) => ['id' => $o->id, 'item_id' => $o->item_id, 'own_image' => (bool) $o->image, 'image_url' => $o->imageUrl(), 'name' => $o->name, 'name_en' => $o->name_en, 'price' => (float) $o->price, 'is_default' => $o->is_default, 'product_id' => $o->product_id, 'quantity' => $o->product_id ? (float) $o->quantity : null, 'replaces_id' => $o->replaces_id, 'max_qty' => $o->max_qty])->values(),
                            'products' => $g->products->pluck('id')->values(),
                        ]) }}, "{{ route('restaurant.modifiers.update', $g) }}")'>{{ __('تعديل') }}</button>
                        <form method="POST" action="{{ route('restaurant.modifiers.destroy', $g) }}" onsubmit="return confirm(@js(__('حذف «:name»؟ لا تتأثر الفواتير السابقة.', ['name' => $g->name])))">@csrf @method('DELETE')<button class="text-rose-600 underline-offset-4 hover:underline">{{ __('حذف') }}</button></form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <x-form-dialog id="dlg-mod" :label="__('مجموعة إضافات')" :action="route('restaurant.modifiers.store')" :wide="true" :tabs="true" :multipart="true">
        <div class="fd-sec">{{ __('المجموعة والخيارات') }}</div>
        <div><label class="label" for="m-name">{{ __('اسم المجموعة') }}</label><input id="m-name" name="name" class="input" required maxlength="80" placeholder="{{ __('الحجم، الإضافات، بدون…') }}"></div>
        <div><label class="label" for="m-name-en">{{ __('الاسم بالإنجليزي') }}</label><input id="m-name-en" name="name_en" class="input" maxlength="80" dir="ltr" placeholder="Size, Extras…"></div>
        <div><label class="label" for="m-kind">{{ __('نوع الاختيار') }}</label><select id="m-kind" name="kind" class="input"><option value="single">{{ __('خيار واحد') }}</option><option value="multiple">{{ __('اختيار متعدد') }}</option></select></div>
        <div><label class="label" for="m-req">{{ __('الاختيار') }}</label><select id="m-req" name="required" class="input"><option value="0">{{ __('اختياري') }}</option><option value="1">{{ __('إجباري (لا يُضاف الصنف قبل الاختيار)') }}</option></select></div>
        {{-- الاختيار المتعدد (TAS-3640): الحدّان، والتكرار بعدد يجعلهما على مجموع الأعداد (بكج 6 حبات: 6 و6) --}}
        <div data-multi class="sm:col-span-2 grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-3 dark:border-slate-700">
            <div data-min><label class="label" for="m-min">{{ __('الحد الأدنى') }}</label><input id="m-min" name="min_select" type="number" min="1" max="100" step="1" class="input tabular-nums" dir="ltr" placeholder="1"></div>
            <div><label class="label" for="m-max">{{ __('الحد الأقصى') }}</label><input id="m-max" name="max_select" type="number" min="1" max="100" step="1" class="input tabular-nums" dir="ltr" placeholder="{{ __('بلا حد') }}"></div>
            <label class="flex items-start gap-2 self-end rounded-lg border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100"><input type="hidden" name="allow_qty" value="0"><input id="m-qty" type="checkbox" name="allow_qty" value="1" class="mt-0.5 rounded"><span><span class="font-semibold">{{ __('يتكرر الخيار بعدد') }}</span><span class="block text-xs text-slate-500">{{ __('أزرار + و− لكل خيار') }}</span></span></label>
            <p id="m-rule" class="text-xs text-slate-500 sm:col-span-3"></p>
        </div>
        <div data-edit-only class="hidden sm:col-span-2"><label class="label" for="m-active">{{ __('الحالة') }}</label><select id="m-active" name="is_active" class="input"><option value="1">{{ __('مفعّلة') }}</option><option value="0">{{ __('موقوفة (لا تظهر في نقطة البيع)') }}</option></select></div>
        <div class="sm:col-span-2">
            <div class="mb-1 flex items-center justify-between gap-2">
                <span class="label !mb-0">{{ __('الخيارات') }} <span class="text-rose-500">*</span></span>
                <span class="text-xs text-slate-500">{{ __('السعر الإضافي 0 = بلا زيادة') }}</span>
            </div>
            <p class="mb-2 text-xs text-slate-500">{{ __('«يخصم من المخزون» اختياري: صنف مخزني (خامة) يُخصم بالكمية المحددة عن كل وحدة مبيعة، ويرجع مع المرتجع، وتدخل تكلفته في تكلفة البيع.') }}</p>
            <div id="m-opts" class="space-y-2"></div>
            <button type="button" id="m-add" class="mt-2 text-sm font-semibold underline-offset-4 hover:underline">+ {{ __('خيار') }}</button>
        </div>

        <div class="fd-sec">{{ __('الأصناف') }}</div>
        <div class="sm:col-span-2">
            <div class="flex flex-wrap items-center gap-2">
                <input id="m-q" type="search" class="input min-w-0 flex-1" placeholder="{{ __('ابحث عن صنف…') }}" aria-label="{{ __('ابحث عن صنف') }}">
                <span id="m-count" class="badge tabular-nums"></span>
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('اختر الأصناف التي تظهر لها هذه المجموعة. «الكل» بجانب التصنيف يختار أصنافه كلها.') }}</p>
            <div id="m-prods" class="mt-3 max-h-80 space-y-3 overflow-y-auto pe-1">
                @forelse ($products->groupBy('category_id') as $cat => $list)
                    <div data-cat>
                        <div class="mb-1 flex items-center justify-between gap-2 text-sm font-semibold text-slate-500">
                            <span>{{ $categories[$cat] ?? __('بدون تصنيف') }}</span>
                            <button type="button" data-all class="text-xs font-semibold text-slate-700 underline-offset-2 hover:underline dark:text-slate-200">{{ __('الكل') }}</button>
                        </div>
                        <div class="grid gap-1.5 sm:grid-cols-2">
                            @foreach ($list as $p)
                                <label data-p="{{ mb_strtolower($p->name) }}" class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100"><input type="checkbox" name="products[]" value="{{ $p->id }}" class="rounded"><span class="min-w-0 truncate">{{ $p->name }}</span></label>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">{{ __('لا توجد أصناف للبيع بعد.') }}</p>
                @endforelse
            </div>
        </div>
    </x-form-dialog>

    <script>
        const mDlg = document.getElementById('dlg-mod'), mOpts = document.getElementById('m-opts');
        // الخامات المخزنية التي يمكن أن يخصمها الخيار
        // أصناف المتجر التي يمكن أن يكون الخيار أحدها (TAS-3647): يأخذ اسميها وصورتها، والسعر الإضافي يحدده التاجر
        const mItems = {{ \Illuminate\Support\Js::from($items->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'name_en' => $p->name_en, 'price' => (float) $p->price, 'img' => $p->imageUrl()])->values()) }};
        // pack: خامة تغليف (TAS-3963) تُختار بديلًا لتغليف في الوصفة فقط (كوب كبير بدل العادي)، ولا تُضاف على الوصفة
        const mParts = {{ \Illuminate\Support\Js::from($parts->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'unit' => \App\Models\Product::unitLabel($p->unit), 'pack' => $p->materialKind() === 'packaging'])->values()) }};
        const mPartOpts = list => list.map(p => `<option value="${p.id}" data-unit="${mEsc(p.unit)}"${p.pack ? ' data-pack="1"' : ''}>${mEsc(p.name)}</option>`).join('');
        const mPartGroups = () => mParts.some(p => p.pack) ? `<optgroup label="${__('مكوّنات')}">${mPartOpts(mParts.filter(p => !p.pack))}</optgroup><optgroup label="${__('تغليف (بديل لتغليف في الوصفة فقط)')}">${mPartOpts(mParts.filter(p => p.pack))}</optgroup>` : mPartOpts(mParts);
        const mEsc = t => String(t).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
        let mRow = 0;
        function mAddRow(o = {}) {
            const n = mRow++, div = document.createElement('div');
            div.className = 'rounded-lg border border-slate-200 p-2 dark:border-slate-700';
            div.innerHTML = `<div class="mb-2 flex flex-wrap items-center gap-2 text-sm">
                    <span class="shrink-0 text-xs text-slate-500">${__('الخيار')}</span>
                    <div class="inline-flex shrink-0 rounded-lg border border-slate-200 p-0.5 text-xs dark:border-slate-700" role="group">
                        <button type="button" data-src="manual" class="rounded-md px-2.5 py-1 aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900">${__('كتابة يدوية')}</button>
                        <button type="button" data-src="item" class="rounded-md px-2.5 py-1 aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900">${__('صنف من المتجر')}</button>
                    </div>
                    <select name="options[${n}][item_id]" class="input hidden min-w-0 flex-1 !py-1 text-sm" aria-label="${__('صنف من المتجر')}">
                        <option value="">${mItems.length ? __('— اختر الصنف —') : __('لا توجد أصناف')}</option>
                        ${mItems.map(p => `<option value="${p.id}">${mEsc(p.name)} — ${(+p.price).toFixed(2)}</option>`).join('')}
                    </select>
                    <button type="button" data-item-price class="hidden shrink-0 text-xs text-slate-600 underline underline-offset-4 dark:text-slate-300"></button>
                </div>
                <div class="flex items-center gap-2"><input type="hidden" name="options[${n}][id]" value="${o.id || ''}">
                <label class="relative grid h-10 w-10 shrink-0 cursor-pointer place-items-center overflow-hidden rounded-lg border border-dashed border-slate-300 text-slate-400 hover:border-slate-500 dark:border-slate-600" title="${__('صورة الخيار (تظهر في المتجر)')}" data-opt-img>
                    ${o.image_url ? `<img src="${mEsc(o.image_url)}" alt="" class="h-full w-full object-cover">` : '<svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M21 17l-5-5-8 7"/></svg>'}
                    <input type="file" name="options[${n}][image]" accept="image/*" class="sr-only" aria-label="${__('صورة الخيار (تظهر في المتجر)')}">
                    <input type="hidden" name="options[${n}][remove_image]" value="0"></label>
                <input name="options[${n}][name]" class="input min-w-0 flex-1" maxlength="80" placeholder="${__('اسم الخيار')}" aria-label="${__('اسم الخيار')}">
                <input name="options[${n}][price]" type="number" min="0" step="0.01" class="input w-24 tabular-nums" placeholder="0.00" aria-label="${__('السعر الإضافي')}" dir="ltr">
                <label class="flex shrink-0 items-center gap-1 text-xs text-slate-600 dark:text-slate-300" title="${__('مختار مسبقًا في نقطة البيع')}"><input type="checkbox" name="options[${n}][is_default]" value="1" class="rounded">${__('افتراضي')}</label>
                <button type="button" data-del class="shrink-0 px-1 text-rose-600" aria-label="${__('حذف الخيار')}">✕</button></div>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                    <input name="options[${n}][name_en]" class="input w-full !py-1 text-sm sm:w-36" maxlength="80" dir="ltr" placeholder="${__('الاسم بالإنجليزي')}" aria-label="${__('الاسم بالإنجليزي')}">
                    <span class="w-full shrink-0 text-xs text-slate-500 sm:w-auto">${__('يخصم من المخزون')}</span>
                    <select name="options[${n}][product_id]" class="input min-w-0 flex-1 !py-1 text-sm" aria-label="${__('يخصم من المخزون')}">
                        <option value="">${mParts.length ? __('— لا يخصم —') : __('لا توجد أصناف مخزنية')}</option>
                        ${mPartGroups()}
                    </select>
                    <input name="options[${n}][quantity]" type="number" min="0" step="0.001" class="input w-24 !py-1 text-sm tabular-nums" placeholder="${__('الكمية')}" aria-label="${__('الكمية لكل وحدة مبيعة')}" dir="ltr">
                    <span data-unit-label class="shrink-0 text-xs text-slate-500"></span>
                    {{-- بديل خامة في الوصفة (TAS-3963): «حليب الشوفان» بدل «حليب طازج»، والكمية الفارغة = كمية الوصفة --}}
                    <label data-swap class="flex min-w-0 shrink-0 items-center gap-1 text-xs text-slate-500">${__('بدل')}<select name="options[${n}][replaces_id]" class="input min-w-0 max-w-44 !py-1 text-sm" aria-label="${__('يحل محل خامة في الوصفة')}">
                        <option value="">${__('— إضافة على الوصفة —')}</option>
                        ${mPartGroups()}
                    </select></label>
                    <label data-qty-only class="flex shrink-0 items-center gap-1 text-xs text-slate-500">${__('أقصى عدد')}<input name="options[${n}][max_qty]" type="number" min="1" max="100" step="1" class="input w-16 !py-1 text-sm tabular-nums" placeholder="—" aria-label="${__('أقصى عدد لهذا الخيار')}" dir="ltr"></label>
                </div>`;
            div.querySelector('[name$="[name]"]').value = o.name || '';
            div.querySelector('[name$="[name_en]"]').value = o.name_en || '';
            div.querySelector('[name$="[price]"]').value = o.price ? (+o.price).toFixed(2) : '';
            div.querySelector('[type=checkbox]').checked = !!o.is_default;
            const part = div.querySelector('[name$="[product_id]"]'), qty = div.querySelector('[name$="[quantity]"]');
            div.querySelector('[name$="[max_qty]"]').value = o.max_qty || '';
            div.querySelector('[data-qty-only]').classList.toggle('hidden', !mQtyOn());
            const swap = div.querySelector('[name$="[replaces_id]"]');
            part.value = o.product_id || ''; qty.value = o.product_id && o.quantity ? +o.quantity : ''; swap.value = o.product_id && o.replaces_id ? o.replaces_id : '';
            const sync = () => {
                qty.disabled = swap.disabled = !part.value; qty.required = !!part.value && !swap.value;
                qty.placeholder = swap.value ? __('كمية الوصفة') : __('الكمية');
                if (part.value && !qty.value && !swap.value) qty.value = 1; if (!part.value) qty.value = swap.value = '';
                div.querySelector('[data-unit-label]').textContent = part.selectedOptions[0]?.dataset.unit || '';
                part.setCustomValidity(part.selectedOptions[0]?.dataset.pack && !swap.selectedOptions[0]?.dataset.pack ? __('التغليف لا يُضاف على الوصفة: اختره بديلًا لتغليف فيها من «بدل».') : '');
            };
            part.addEventListener('change', sync); swap.addEventListener('change', sync); sync();
            // المصدر: كتابة يدوية، أو صنف من المتجر يملأ الاسمين والصورة ويقفل الاسم (يتزامن مع الصنف بعد الحفظ)
            const itemSel = div.querySelector('[name$="[item_id]"]'), nameIn = div.querySelector('[name$="[name]"]'), enIn = div.querySelector('[name$="[name_en]"]'), priceIn = div.querySelector('[name$="[price]"]'), useP = div.querySelector('[data-item-price]');
            const src = on => {
                div.querySelectorAll('[data-src]').forEach(b => b.setAttribute('aria-pressed', String((b.dataset.src === 'item') === on)));
                itemSel.classList.toggle('hidden', !on); itemSel.required = on; if (!on) itemSel.value = '';
                pick();
            };
            const pick = () => {
                const it = mItems.find(p => p.id === +itemSel.value);
                [nameIn, enIn].forEach(i => { i.readOnly = !!it; i.classList.toggle('opacity-60', !!it); });
                if (it) { nameIn.value = it.name; enIn.value = it.name_en || ''; }
                useP.classList.toggle('hidden', !it || !it.price);
                if (it) useP.textContent = __('سعر الصنف :p').replace(':p', (+it.price).toFixed(2));
                const box = div.querySelector('[data-opt-img]');
                if (it && !o.own_image && !box.querySelector('[type=file]').files.length) { box.querySelector('img,svg,span')?.remove(); box.insertAdjacentHTML('afterbegin', it.img ? `<img src="${mEsc(it.img)}" alt="" class="h-full w-full object-cover">` : '<svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M21 17l-5-5-8 7"/></svg>'); }
            };
            div.querySelectorAll('[data-src]').forEach(b => b.addEventListener('click', () => src(b.dataset.src === 'item')));
            itemSel.addEventListener('change', pick);
            useP.addEventListener('click', () => { const it = mItems.find(p => p.id === +itemSel.value); if (it) priceIn.value = (+it.price).toFixed(2); });
            itemSel.value = o.item_id || ''; src(!!o.item_id);
            // معاينة الصورة المختارة، والنقر المزدوج يزيل الحالية
            const img = div.querySelector('[data-opt-img]'), file = img.querySelector('[type=file]');
            file.addEventListener('change', () => { const f = file.files[0]; if (!f) return; img.querySelector('img,svg')?.remove(); img.insertAdjacentHTML('afterbegin', `<img src="${URL.createObjectURL(f)}" alt="" class="h-full w-full object-cover">`); img.querySelector('[name$="[remove_image]"]').value = '0'; });
            img.addEventListener('dblclick', e => { e.preventDefault(); if (!img.querySelector('img')) return; img.querySelector('img').remove(); file.value = ''; img.querySelector('[name$="[remove_image]"]').value = '1'; img.insertAdjacentHTML('afterbegin', '<span class="text-lg">+</span>'); });
            div.querySelector('[data-del]').addEventListener('click', () => { div.remove(); if (!mOpts.children.length) mAddRow(); });
            mOpts.append(div);
        }
        document.getElementById('m-add').addEventListener('click', () => { mAddRow(); mOpts.lastElementChild.querySelector('[name$="[name]"]').focus(); });
        function mCount() { document.getElementById('m-count').textContent = __(':n صنف').replace(':n', mDlg.querySelectorAll('[name="products[]"]:checked').length); }
        // فتح النافذة: الخيارات صفوف تُبنى من القيم، والأصناف مربعات products[]
        function openMod(v = null, url = null) {
            const opts = v?.options?.length ? v.options : [{}, {}];
            openForm('dlg-mod', v ? {name: v.name, name_en: v.name_en || '', kind: v.kind || (+v.max_select === 1 ? 'single' : 'multiple'), required: v.required, min_select: v.min_select || '', max_select: v.max_select ?? '', allow_qty: v.allow_qty ? '1' : '', is_active: v.is_active, products: v.products || []} : {kind: 'single', products: []}, url);
            document.getElementById('m-qty').checked = !!(v && +v.allow_qty);
            mOpts.innerHTML = ''; mRow = 0; opts.forEach(mAddRow); mKind();
            mDlg.querySelectorAll('[data-edit-only]').forEach(el => el.classList.toggle('hidden', !url));
            document.getElementById('m-q').value = ''; mFilter(); mCount();
        }
        // نوع الاختيار: المتعدد يُظهر الحدين والتكرار، والحد الأدنى للإجباري فقط، وحد الخيار مع التكرار فقط
        const mQtyOn = () => document.getElementById('m-kind').value === 'multiple' && document.getElementById('m-qty').checked;
        function mKind() {
            const multi = document.getElementById('m-kind').value === 'multiple', req = document.getElementById('m-req').value === '1', qty = mQtyOn();
            const box = mDlg.querySelector('[data-multi]'), min = document.getElementById('m-min'), max = document.getElementById('m-max');
            box.classList.toggle('hidden', !multi);
            box.querySelectorAll('input').forEach(i => i.disabled = !multi);
            mDlg.querySelector('[data-min]').classList.toggle('hidden', !req);
            min.disabled = !multi || !req;
            mOpts.querySelectorAll('[data-qty-only]').forEach(el => el.classList.toggle('hidden', !qty));
            const lo = req ? (+min.value || 1) : 0, hi = +max.value || 0;
            document.getElementById('m-rule').textContent = !multi ? '' : qty
                ? (lo && lo === hi ? __('يوزّع العميل :n على الخيارات بالعدد، مثل كلاسيك 2 وماربل 3 وسموزر 1.').replace(':n', hi) : __('يختار العميل عددًا من كل خيار، والمجموع بين الحدين.'))
                : __('يختار العميل أكثر من خيار، وكل خيار مرة واحدة.');
        }
        ['m-kind', 'm-req', 'm-qty', 'm-min', 'm-max'].forEach(id => document.getElementById(id).addEventListener(id === 'm-min' || id === 'm-max' ? 'input' : 'change', mKind));
        window.FD_REOPEN = Object.assign(window.FD_REOPEN || {}, {'dlg-mod': (v, url) => openMod({...v, options: Object.values(v.options || {}), products: (v.products || []).map(Number)}, url)});
        function mFilter() {
            const q = document.getElementById('m-q').value.trim().toLowerCase();
            mDlg.querySelectorAll('[data-cat]').forEach(c => {
                let any = false;
                c.querySelectorAll('[data-p]').forEach(l => { const ok = !q || l.dataset.p.includes(q); l.classList.toggle('hidden', !ok); any ||= ok; });
                c.classList.toggle('hidden', !any);
            });
        }
        document.getElementById('m-q').addEventListener('input', mFilter);
        document.getElementById('m-prods').addEventListener('change', mCount);
        document.getElementById('m-prods').addEventListener('click', e => {
            const b = e.target.closest('[data-all]'); if (!b) return;
            const boxes = [...b.closest('[data-cat]').querySelectorAll('[data-p]:not(.hidden) input')], on = boxes.some(x => !x.checked);
            boxes.forEach(x => x.checked = on); mCount();
        });
    </script>
</x-layouts.app>
