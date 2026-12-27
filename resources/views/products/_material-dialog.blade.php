{{-- نافذة «خامة» (طلب حسن 27/12): حقول الخامة وحدها، لا سعر بيع ولا قنوات ولا متجر. الحفظ في RawMaterialController،
     و«كل الإعدادات» في قائمة الصف تفتح نافذة الصنف الكاملة لما ندر (وحدات إضافية، حقول مخصصة).
     الأقسام تابات جانبية مثل نافذة الصنف، فلا تمرير طويل: «الشراء» للتكلفة اليدوية فقط، و«الرصيد الأول» للإضافة فقط --}}
<x-form-dialog id="dlg-material" :label="__('خامة')" :action="route('products.materials.store')" :hint="__('الاسم والنوع والوحدة تكفي — الباقي اختياري.')" wide tabs side>
    <div class="fd-sec">{{ __('التعريف') }}</div>
    <fieldset class="min-w-0 sm:col-span-2">
        <legend class="label">{{ __('نوع الخامة') }}</legend>
        <div class="grid gap-2 sm:grid-cols-3">
            @foreach (App\Models\Product::MATERIAL_KINDS as $k => [$mLabel, $mHint])
                <label class="pick-card"><input type="radio" name="material_kind" value="{{ $k }}" class="sr-only" required @checked($k === 'ingredient')><span class="block text-sm font-semibold">{{ __($mLabel) }}</span><span class="mt-0.5 block text-xs leading-5 text-slate-500" dir="auto">{{ __($mHint) }}</span></label>
            @endforeach
        </div>
    </fieldset>
    <div><label class="label" for="mName">{{ __('اسم الخامة') }}</label><input id="mName" name="name" class="input" required maxlength="255" placeholder="{{ __('مثال: حليب كامل الدسم') }}"></div>
    <div><label class="label" for="mNameEn">{{ __('الاسم بالإنجليزي') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="mNameEn" name="name_en" class="input" dir="ltr" maxlength="255"></div>
    <div><label class="label" for="mSku">{{ __('رمز الخامة') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="mSku" name="sku" class="input" dir="ltr" maxlength="50" placeholder="{{ __('يُولَّد تلقائيًا') }}"></div>
    <div><label class="label" for="mCat">{{ __('التصنيف') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><select id="mCat" name="category_id" class="input"><option value="">—</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ str_repeat('— ', $c->depth) }}{{ $c->name }}</option>@endforeach</select></div>
    <div class="sm:col-span-2"><label class="label" for="mBarcode">{{ __('الباركود') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="mBarcode" name="barcodes" class="input" dir="ltr" maxlength="1000" data-cam-scan placeholder="{{ __('باركود عبوة المورد') }}"></div>

    <div class="fd-sec">{{ __('الوحدة والتكلفة') }}</div>
    {{-- طريقة حساب التكلفة (طلب حسن 27/12، مثل الصنف): يدوية لما يُشترى، أو حسب المكونات لما يُحضَّر عندنا من خامات أخرى --}}
    <fieldset class="min-w-0 sm:col-span-2" data-cost-mode>
        <legend class="label">{{ __('طريقة حساب التكلفة') }}</legend>
        <div class="grid gap-2 sm:grid-cols-2">
            <label class="pick-card"><input type="radio" name="costing" value="manual" class="sr-only" required checked><span class="block text-sm font-semibold">{{ __('يدوية') }}</span><span class="mt-0.5 block text-xs leading-5 text-slate-500">{{ __('خامة تُشترى من مورّد: تكتب تكلفتها، وتتحدث بمتوسط تكلفة المشتريات') }}</span></label>
            <label class="pick-card"><input type="radio" name="costing" value="components" class="sr-only"><span class="block text-sm font-semibold">{{ __('حسب المكونات') }}</span><span class="mt-0.5 block text-xs leading-5 text-slate-500">{{ __('خامة تُحضَّر عندنا من خامات أخرى (صلصة، عجينة): تكلفتها مجموع تكلفة مكوناتها') }}</span></label>
        </div>
    </fieldset>
    <div><label class="label" for="mUnit">{{ __('وحدة المخزون') }}</label><input id="mUnit" name="unit" class="input" required list="mUnitList" maxlength="20" autocomplete="off" data-m-unit><datalist id="mUnitList">@foreach (['جرام', 'كجم', 'مل', 'لتر', 'حبة', 'علبة', 'كرتون'] as $mu)<option value="{{ __($mu) }}">@endforeach</datalist><p class="mt-1 text-xs text-slate-500">{{ __('أصغر وحدة تُكتب بها الوصفة ويُجرد بها الرصيد') }}</p></div>
    @if ($canCost)<div class="[form:has([name=costing][value=components]:checked)_&]:hidden"><label class="label" for="mCost">{{ __('التكلفة لكل وحدة') }}</label><input id="mCost" name="cost" type="number" min="0" step="any" class="input tabular-nums" dir="ltr" placeholder="0.00"><p class="mt-1 text-xs text-slate-500">{{ __('تتحدث تلقائيًا بمتوسط التكلفة عند استلام المشتريات') }}</p></div>@endif
    <div class="hidden min-w-0 sm:col-span-2 [form:has([name=costing][value=components]:checked)_&]:block" data-m-components>
        <div class="rounded-xl border border-slate-200 dark:border-slate-700">
            <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-3 py-2 text-sm dark:border-slate-700"><b data-m-per></b>@if ($canCost)<span class="text-slate-500">{{ __('التكلفة') }}: <b class="tabular-nums text-slate-900 dark:text-white" data-m-total>0.00</b></span>@endif</div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800" id="mCompRows"></div>
            <div class="px-3 py-2"><button type="button" class="text-sm font-medium underline underline-offset-4" onclick="addMaterialComponent()" data-m-add-comp>+ {{ __('مكوّن') }}</button>@if ($componentOptions->isEmpty())<span class="ms-2 text-xs text-slate-500">{{ __('أضف الخامات التي تدخل فيها أولًا.') }}</span>@endif</div>
        </div>
        <p class="mt-1 text-xs text-slate-500">{{ __('الإنتاج من «التعبئة والإنتاج» يخصم هذه المكونات ويضيف الخامة بتكلفتها.') }}</p>
    </div>

    {{-- الشراء للخامة التي تُشترى فقط: يختفي تابه وتتعطل حقوله مع «حسب المكونات» --}}
    <div class="fd-sec" data-when="costing!=components">{{ __('الشراء') }}</div>
    <div class="sm:col-span-2"><label class="label" for="mSup">{{ __('المورد') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label>{{-- نافذة بحث مثل العميل، والإضافة منها إن لم يوجد (طلب حسن 27/12) --}}<select id="mSup" name="preferred_supplier_id" class="input" data-picker="supplier"><option value="">—</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" data-phone="{{ $s->phone }}">{{ $s->name }}</option>@endforeach</select></div>
    <div><label class="label" for="mPUnit">{{ __('وحدة الشراء') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="mPUnit" name="purchase_unit" class="input" list="mUnitList" maxlength="40" autocomplete="off" placeholder="{{ __('مثال: كرتون') }}" data-m-punit></div>
    <div><label class="label" for="mPFactor">{{ __('تحتوي على') }}</label><div class="flex items-center gap-2"><input id="mPFactor" name="purchase_factor" type="number" min="0" step="any" class="input tabular-nums" dir="ltr" placeholder="12">{{-- وحدة المخزون نفسها تُختار هنا أيضًا (طلب حسن 27/12): الكرتون فيه 12 حبة أو 5 كجم، وتغييرها يغيّر وحدة المخزون --}}<input class="input w-32 shrink-0" list="mUnitList" maxlength="20" autocomplete="off" aria-label="{{ __('وحدة المخزون') }}" title="{{ __('وحدة المخزون') }}" data-m-unit-mirror></div><p class="mt-1 text-xs text-slate-500" data-m-convert></p></div>

    <div class="fd-sec">{{ __('التخزين والصلاحية') }}</div>
    <fieldset class="min-w-0 sm:col-span-2">
        <legend class="label">{{ __('ظروف التخزين') }}</legend>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
            @foreach (App\Models\Product::STORAGE as $k => [$sLabel, $sHint])
                <label class="pick-card"><input type="radio" name="storage" value="{{ $k }}" class="sr-only" @checked($k === 'ambient')><span class="block text-sm font-semibold">{{ __($sLabel) }}</span><span class="mt-0.5 block text-xs text-slate-500" dir="auto">{{ __($sHint) }}</span></label>
            @endforeach
        </div>
    </fieldset>
    <label class="fd-check"><input type="hidden" name="track_batches" value="0"><input type="checkbox" name="track_batches" value="1" data-m-batches><span><span class="block font-medium">{{ __('الدفعات والصلاحية') }}</span><span class="text-xs text-slate-500">{{ __('يُصرف الأقرب انتهاءً أولًا، ويُنبَّه قبل انتهاء الدفعة') }}</span></span></label>
    <label class="fd-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked><span><span class="block font-medium">{{ __('مفعّلة') }}</span><span class="text-xs text-slate-500">{{ __('تظهر في الوصفات وأوامر الشراء والجرد') }}</span></span></label>

    {{-- «تدخل في» (TAS-4019): التاجر يؤشر بنفسه الأصناف التي تدخل فيها الخامة وكميتها في وصفة كل صنف، ولا يُضاف شيء تلقائيًا.
         الكمية تُكتب لمن أُشّر فقط (غير المؤشر بلا قيمة فلا يُرسل)، ومستهلكات التشغيل لا تدخل الوصفة فيختفي التاب --}}
    <div class="fd-sec" data-when="material_kind!=supplies">{{ __('تدخل في') }}</div>
    <div class="min-w-0 sm:col-span-2" data-m-used>
        <input type="hidden" name="used_in_sent" value="1">
        <p class="mb-2 text-xs leading-5 text-slate-500">{{ __('أشّر الأصناف التي تدخل فيها هذه الخامة واكتب كميتها في الوحدة الواحدة من الصنف. تُضاف إلى مكونات الصنف المؤشر وحده، وإلغاء التأشير يزيلها منه، ولا يتأثر صنف لم تؤشره.') }}</p>
        @if ($recipeTargets->isEmpty())
            <div class="rounded-xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا توجد أصناف تُحضَّر عندنا بعد. اجعل طريقة الصنف «يُحضَّر عندنا» من نافذته، ثم أضف الخامة من هنا أو من مكوناته.') }}</div>
        @else
            <div class="flex items-center gap-2">
                <input type="search" class="input" placeholder="{{ __('ابحث باسم الصنف أو رمزه') }}" aria-label="{{ __('ابحث باسم الصنف أو رمزه') }}" data-m-used-q>
                <label class="flex shrink-0 items-center gap-1.5 text-sm"><input type="checkbox" data-m-used-only>{{ __('المؤشرة فقط') }}</label>
            </div>
            <div class="mt-2 flex items-center justify-between text-xs text-slate-500"><span data-m-used-count></span><span>{{ __('الكمية بوحدة المخزون') }} (<span data-m-unit-name></span>)</span></div>
            {{-- الأصناف مجمّعة في تصنيفاتها (طلب حسن 27/12): الفئة تُفتح لتظهر أصنافها، وتأشيرها يؤشر أصنافها كلها، والتصنيفات بترتيب اسمها و«بلا تصنيف» أخيرًا --}}
            <div class="mt-1 {{ $recipeTargets->count() > 5 ? 'h-72' : 'max-h-72' }} divide-y divide-slate-200 overflow-y-auto rounded-xl border border-slate-200 dark:divide-slate-700 dark:border-slate-700" id="mUsedRows">
                @foreach ($recipeTargets->groupBy(fn ($t) => $t->category?->name ?? '')->sortKeys()->sortBy(fn ($g, $k) => $k === '') as $catName => $group)
                    <div data-used-group>
                        <div class="sticky top-0 z-[1] flex items-center gap-3 bg-slate-50 px-3 py-2 dark:bg-slate-800">
                            <input type="checkbox" class="shrink-0" data-used-all aria-label="{{ __('تأشير كل أصناف :name', ['name' => $catName ?: __('بلا تصنيف')]) }}">
                            <button type="button" class="flex min-w-0 flex-1 items-center justify-between gap-2 text-start" aria-expanded="false" data-used-toggle>
                                <span class="truncate text-sm font-semibold"><bdi>{{ $catName ?: __('بلا تصنيف') }}</bdi></span>
                                <span class="flex shrink-0 items-center gap-2 text-xs tabular-nums text-slate-500"><span data-used-gcount></span><svg class="size-4 transition [[aria-expanded=true]_&]:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></span>
                            </button>
                        </div>
                        <div class="divide-y divide-slate-100 dark:divide-slate-800" hidden data-used-body>
                            @foreach ($group as $t)
                                <label class="flex items-center gap-3 py-2 pe-3 ps-6 has-[:checked]:bg-slate-50 dark:has-[:checked]:bg-slate-800/60" data-used-row="{{ $t->id }}" data-q="{{ mb_strtolower($t->name.' '.$t->sku) }}">
                                    <input type="checkbox" class="shrink-0" data-used-pick>
                                    <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium"><bdi>{{ $t->name }}</bdi></span><span class="block truncate text-xs text-slate-500">{{ $t->is_sellable ? __('صنف بيع') : __('خامة تُحضَّر عندنا') }}@if ($t->sku) · <bdi>{{ $t->sku }}</bdi>@endif</span></span>
                                    <input name="used_in[{{ $t->id }}]" type="number" min="0" step="any" class="input w-24 shrink-0 tabular-nums" dir="ltr" placeholder="{{ __('الكمية') }}" aria-label="{{ __('الكمية في :name', ['name' => $t->name]) }}" data-used-qty>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                <p class="hidden px-3 py-4 text-center text-sm text-slate-500" data-m-used-none>{{ __('لا نتائج') }}</p>
            </div>
        @endif
    </div>

    <div class="fd-sec" data-new-only>{{ __('الرصيد الأول') }}</div>
    <div class="grid gap-3 sm:col-span-2 sm:grid-cols-3" data-new-only>
        <div><label class="label" for="mLoc">{{ __('الموقع') }}</label><select id="mLoc" name="opening_location_id" class="input">@foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
        <div data-m-opening><label class="label" for="mQty">{{ __('الكمية الحالية') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="mQty" name="opening_qty" type="number" min="0" step="any" class="input tabular-nums" dir="ltr" placeholder="0"></div>
        <div><label class="label" for="mReorder">{{ __('حد الطلب') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="mReorder" name="reorder_level" type="number" min="0" step="any" class="input tabular-nums" dir="ltr" placeholder="0"></div>
        <p class="text-xs text-slate-500 sm:col-span-3">{{ __('بوحدة المخزون. الكمية تُسجَّل رصيدًا أول بالتكلفة أعلاه، وحين يصل الرصيد إلى حد الطلب تظهر الخامة في «وصل حد الطلب» واقتراحات الشراء.') }}</p>
    </div>
</x-form-dialog>
<script>
    const M_COMPONENTS = @js($componentOptions);
    let mSelf = null;
    function openMaterial(values = {}, action = null) {
        openForm('dlg-material', action ? values : {unit: @js(__('جرام')), material_kind: @js($kind ?? 'ingredient'), costing: 'manual', storage: 'ambient', is_active: 1, ...values}, action);
        const f = document.querySelector('#dlg-material form');
        f.querySelectorAll('[data-new-only]').forEach(el => el.hidden = !!action);
        // تاب «الرصيد الأول» للإضافة فقط (الترقيم يُعاد عند فتح النافذة)
        const secs = [...f.querySelectorAll('[data-fd-body] > .fd-sec')], tab = document.querySelector(`#dlg-material [role=tab][data-i="${secs.findIndex(s => s.hasAttribute('data-new-only'))}"]`);
        if (tab) tab.hidden = !!action;
        mSelf = action ? values.id : null; mN = 0;
        document.getElementById('mCompRows').innerHTML = '';
        (values.components || []).forEach(r => addMaterialComponent(r));
        // «تدخل في»: المرتبط فعلًا مؤشر بكميته ومرتب أولًا، والخامة نفسها لا تظهر
        const used = values.used_in || {}, box = document.getElementById('mUsedRows');
        if (box) {
            f.querySelector('[data-m-used-q]').value = ''; f.querySelector('[data-m-used-only]').checked = false;
            box.querySelectorAll('[data-used-row]').forEach(row => { const id = row.dataset.usedRow, q = used[id]; row.dataset.self = id == mSelf ? 1 : ''; pickUsed(row, q != null, q ?? ''); });
            // داخل كل فئة: المؤشر أولًا ثم بالاسم، والفئة التي فيها مؤشر مفتوحة (وكذلك الفئة الوحيدة)
            const groups = [...box.querySelectorAll('[data-used-group]')];
            groups.forEach(g => {
                const body = g.querySelector('[data-used-body]'), rows = [...body.children];
                rows.sort((a, b) => (b.querySelector('[data-used-pick]').checked - a.querySelector('[data-used-pick]').checked) || a.dataset.q.localeCompare(b.dataset.q)).forEach(r => body.append(r));
                usedOpen(g, groups.length === 1 || rows.some(r => !r.dataset.self && r.querySelector('[data-used-pick]').checked));
            });
            box.scrollTop = 0; filterUsed(f);
        }
        syncMaterial(f);
    }
    // تأشير صنف: الكمية تظهر وتُطلب، وإلغاؤه يفرغها فلا تُرسل (ويحفظ آخر قيمة إن أعاد التأشير)
    function pickUsed(row, on, q = null) {
        const cb = row.querySelector('[data-used-pick]'), qty = row.querySelector('[data-used-qty]');
        cb.checked = on;
        if (q !== null) qty.dataset.last = q;
        if (on) { qty.value = qty.value || qty.dataset.last || ''; } else { if (qty.value) qty.dataset.last = qty.value; qty.value = ''; }
        qty.required = on; qty.classList.toggle('invisible', !on);
    }
    // فتح الفئة وطيّها: الحالة يختارها التاجر وتُحفظ، والبحث أو «المؤشرة فقط» يفتح مؤقتًا كل فئة فيها نتيجة
    function usedOpen(g, open) { g.dataset.open = open ? 1 : ''; usedShow(g, open); }
    function usedShow(g, open) { g.querySelector('[data-used-body]').hidden = !open; g.querySelector('[data-used-toggle]').setAttribute('aria-expanded', open); }
    function filterUsed(f) {
        const box = document.getElementById('mUsedRows'); if (!box) return;
        const q = f.querySelector('[data-m-used-q]').value.trim().toLowerCase(), only = f.querySelector('[data-m-used-only]').checked;
        let shown = 0, picked = 0;
        box.querySelectorAll('[data-used-group]').forEach(g => {
            let gShown = 0, gPicked = 0, gAll = 0;
            g.querySelectorAll('[data-used-row]').forEach(row => {
                if (row.dataset.self) { row.hidden = true; return; }
                const on = row.querySelector('[data-used-pick]').checked; gPicked += on; gAll++;
                row.hidden = (q && !row.dataset.q.includes(q)) || (only && !on); gShown += !row.hidden;
            });
            picked += gPicked; shown += gShown;
            g.hidden = !gShown;
            usedShow(g, q || only ? gShown > 0 : !!g.dataset.open);
            const all = g.querySelector('[data-used-all]'); all.checked = gAll > 0 && gPicked === gAll; all.indeterminate = gPicked > 0 && gPicked < gAll;
            g.querySelector('[data-used-gcount]').textContent = gPicked ? `${gPicked} / ${gAll}` : gAll;
        });
        box.querySelector('[data-m-used-none]').classList.toggle('hidden', shown > 0);
        f.querySelector('[data-m-used-count]').textContent = !picked ? @js(__('لم تؤشر أي صنف')) : picked === 1 ? @js(__('تدخل في صنف واحد')) : picked === 2 ? @js(__('تدخل في صنفين')) : (picked <= 10 ? @js(__('تدخل في :n أصناف')) : @js(__('تدخل في :n صنفًا'))).replace(':n', picked);
    }
    // سطر مكوّن: الخامة والكمية لكل وحدة واحدة، وتكلفة السطر من تكلفة الخامة
    let mN = 0;
    function addMaterialComponent(r = {}) {
        const i = mN++, row = document.createElement('div');
        row.className = 'grid grid-cols-[1fr_6rem_auto] items-center gap-2 px-3 py-2 sm:grid-cols-[1fr_7rem_6rem_auto]';
        row.innerHTML = `<select name="components[${i}][component_id]" class="input" aria-label="${@js(__('المكوّن'))}"><option value="">${@js(__('اختر الخامة'))}</option>${M_COMPONENTS.filter(o => o.id !== mSelf).map(o => `<option value="${o.id}">${o.name.replace(/</g, '&lt;')} (${o.unit})</option>`).join('')}</select>`
            + `<input name="components[${i}][quantity]" type="number" min="0" step="any" class="input tabular-nums" dir="ltr" placeholder="${@js(__('الكمية'))}" aria-label="${@js(__('الكمية'))}">`
            + (@js($canCost) ? `<span class="hidden text-end text-sm tabular-nums text-slate-500 sm:block" data-line></span>` : '')
            + `<button type="button" class="act" aria-label="${@js(__('حذف'))}" onclick="this.parentElement.remove(); syncMaterial(this.form || document.querySelector('#dlg-material form'))">✕</button>`;
        document.getElementById('mCompRows').append(row);
        if (r.component_id) row.querySelector('select').value = r.component_id;
        if (r.quantity) row.querySelector('input').value = r.quantity;
    }
    // اسم وحدة المخزون بجوار المعامل وسطر التحويل، والتكلفة من المكونات، والكمية الافتتاحية تختفي مع الدفعات (تُستلم بتاريخ انتهائها)
    function syncMaterial(f) {
        const unit = f.unit.value.trim(), pu = f.purchase_unit.value.trim(), n = +f.purchase_factor.value, made = f.costing.value === 'components';
        f.querySelectorAll('[data-m-unit-name]').forEach(el => el.textContent = unit);
        const mirror = f.querySelector('[data-m-unit-mirror]'); if (mirror !== document.activeElement) mirror.value = unit;
        f.querySelector('[data-m-convert]').textContent = pu && n > 0 && unit ? `1 ${pu} = ${n} ${unit}` : @js(__('مثال: الكرتون فيه 12 حبة، أو الكيس فيه 1000 جرام'));
        f.purchase_factor.required = !!pu && !made;
        f.querySelector('[data-m-per]').textContent = @js(__('المكونات لكل 1 :unit')).replace(':unit', unit || '—');
        let total = 0;
        document.querySelectorAll('#mCompRows > div').forEach(row => {
            const o = M_COMPONENTS.find(c => c.id == row.querySelector('select').value), q = +row.querySelector('input').value || 0, line = o ? o.cost * q : 0;
            total += line; const el = row.querySelector('[data-line]'); if (el) el.textContent = o ? line.toFixed(2) : '';
            row.querySelector('input').placeholder = o ? `${@js(__('الكمية'))} (${o.unit})` : @js(__('الكمية'));
        });
        const t = f.querySelector('[data-m-total]'); if (t) t.textContent = total.toFixed(2);
        if (made && !document.querySelector('#mCompRows > div')) addMaterialComponent();
        const op = f.querySelector('[data-m-opening]'); op.hidden = f.track_batches[1].checked; if (op.hidden) f.opening_qty.value = '';
    }
    addEventListener('DOMContentLoaded', () => {
        const f = document.querySelector('#dlg-material form');
        f.addEventListener('input', e => { if (e.target.matches('[data-m-used-q]')) return filterUsed(f); if (e.target.matches('[data-m-unit-mirror]')) f.unit.value = e.target.value; syncMaterial(f); });
        // كمية ناقصة لصنف مؤشر في تصنيف مطوي: يُفتح التصنيف ليصل التحقق إلى الحقل
        f.addEventListener('invalid', e => { const g = e.target.closest?.('[data-used-group]'); if (g) usedShow(g, true); }, true);
        f.addEventListener('click', e => { const t = e.target.closest('[data-used-toggle]'); if (t) { const g = t.closest('[data-used-group]'); usedOpen(g, t.getAttribute('aria-expanded') !== 'true'); } });
        f.addEventListener('change', e => {
            // تأشير الفئة يؤشر أصنافها الظاهرة كلها (أو يلغيها) ويفتحها لكتابة الكميات
            if (e.target.matches('[data-used-all]')) { const g = e.target.closest('[data-used-group]'); g.querySelectorAll('[data-used-row]:not([hidden])').forEach(row => pickUsed(row, e.target.checked)); if (e.target.checked) usedOpen(g, true); }
            if (e.target.matches('[data-used-pick]')) { const row = e.target.closest('[data-used-row]'); pickUsed(row, e.target.checked); if (e.target.checked) row.querySelector('[data-used-qty]').focus(); }
            if (e.target.matches('[data-used-pick], [data-used-all], [data-m-used-only]')) filterUsed(f);
            syncMaterial(f);
        });
    });
</script>
