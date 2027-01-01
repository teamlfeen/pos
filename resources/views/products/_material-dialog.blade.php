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
    <div><label class="label" for="mUnit" data-m-unit-label>{{ __('وحدة المخزون') }}</label><input id="mUnit" name="unit" class="input" required list="mUnitList" maxlength="20" autocomplete="off" data-m-unit><datalist id="mUnitList">@foreach (['جرام', 'كجم', 'مل', 'لتر', 'حبة', 'علبة', 'كرتون'] as $mu)<option value="{{ __($mu) }}">@endforeach</datalist><p class="mt-1 text-xs text-slate-500" data-m-unit-hint>{{ __('أصغر وحدة تُكتب بها الوصفة ويُجرد بها الرصيد') }}</p></div>
    {{-- وحدات الخامة (TAS-4024): الوحدة الأساسية للرصيد والوصفة، ووحدات أكبر بمعاملها (علبة = 500 جرام، كرتون = 6000 جرام)، ومنها تُختار وحدة الشراء --}}
    <div class="min-w-0 sm:col-span-2 [form:has([name=costing][value=components]:checked)_&]:hidden" data-m-units>
        <input type="hidden" name="units_sent" value="1">
        <div class="rounded-xl border border-slate-200 dark:border-slate-700">
            <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-3 py-2 text-sm dark:border-slate-700"><b>{{ __('وحدات أخرى') }}</b><span class="text-xs text-slate-500">{{ __('كم وحدة أساسية في كل وحدة') }}</span></div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800" id="mUnitRows"></div>
            <div class="px-3 py-2"><button type="button" class="text-sm font-medium underline underline-offset-4" onclick="addMaterialUnit()" data-m-add-unit>+ {{ __('وحدة') }}</button></div>
        </div>
        <p class="mt-1 text-xs text-slate-500">{{ __('مثال: العلبة 500 جرام والكرتون 6000 جرام، أو الكرتون 12 حبة. تُكتب الوصفة وأوامر الشراء بأي منها، والرصيد بالوحدة الأساسية.') }}</p>
    </div>
    @if ($canCost)<div class="[form:has([name=costing][value=components]:checked)_&]:hidden"><label class="label" for="mCost">{{ __('التكلفة لكل وحدة') }}</label><input id="mCost" name="cost" type="number" min="0" step="any" class="input tabular-nums" dir="ltr" placeholder="0.00"><p class="mt-1 text-xs text-slate-500" data-m-cost-hint>{{ __('تتحدث تلقائيًا بمتوسط التكلفة عند استلام المشتريات') }}</p></div>@endif
    {{-- التقسيم إلى حصص (TAS-4024): الكيكة الكبيرة تُقطَّع 8 قطع والعجينة 20 كرة، فالرصيد بالحصة وتكلفتها تكلفة الوصفة ÷ العدد --}}
    <div class="hidden min-w-0 sm:col-span-2 [form:has([name=costing][value=components]:checked)_&]:block" data-m-split>
        <div class="grid gap-3 sm:grid-cols-2">
            <div><label class="label" for="mPortions">{{ __('يُقسَّم إلى') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="mPortions" name="portions" type="number" min="2" step="any" class="input tabular-nums" dir="ltr" placeholder="8"></div>
            <div><label class="label" for="mPortionUnit">{{ __('اسم الحصة') }}</label><input id="mPortionUnit" name="portion_unit" class="input" list="mPortionList" maxlength="20" autocomplete="off" placeholder="{{ __('قطعة') }}"><datalist id="mPortionList">@foreach (['قطعة', 'شريحة', 'كرة', 'كوب', 'حصة'] as $pu)<option value="{{ __($pu) }}">@endforeach</datalist></div>
        </div>
        <p class="mt-1 text-xs text-slate-500" data-m-split-note></p>
    </div>
    <div class="hidden min-w-0 sm:col-span-2 [form:has([name=costing][value=components]:checked)_&]:block" data-m-components>
        <div class="rounded-xl border border-slate-200 dark:border-slate-700">
            <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-3 py-2 text-sm dark:border-slate-700"><b data-m-per></b>@if ($canCost)<span class="text-slate-500">{{ __('التكلفة') }}: <b class="tabular-nums text-slate-900 dark:text-white" data-m-total>0.00</b></span>@endif</div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800" id="mCompRows"></div>
            <div class="px-3 py-2"><button type="button" class="text-sm font-medium underline underline-offset-4" onclick="addMaterialComponent()" data-m-add-comp>+ {{ __('مكوّن') }}</button>@if ($componentOptions->isEmpty())<span class="ms-2 text-xs text-slate-500">{{ __('أضف الخامات التي تدخل فيها أولًا.') }}</span>@endif</div>
        </div>
        <p class="mt-1 text-xs text-slate-500">{{ __('الإنتاج من «التعبئة والإنتاج» يخصم هذه المكونات ويضيف الخامة بتكلفتها.') }}</p>
    </div>
    {{-- المُحضَّر للتحضير فقط أو للبيع أيضًا (TAS-4024) --}}
    <fieldset class="hidden min-w-0 sm:col-span-2 [form:has([name=costing][value=components]:checked)_&]:block" data-m-sale>
        <legend class="label">{{ __('البيع') }}</legend>
        <div class="grid gap-2 sm:grid-cols-2">
            <label class="pick-card"><input type="radio" name="sale" value="prep" class="sr-only" checked><span class="block text-sm font-semibold">{{ __('للتحضير فقط') }}</span><span class="mt-0.5 block text-xs leading-5 text-slate-500">{{ __('لا يظهر في نقطة البيع ولا المنيو، وتأخذ منه الأصناف في وصفاتها') }}</span></label>
            <label class="pick-card"><input type="radio" name="sale" value="sell" class="sr-only"><span class="block text-sm font-semibold">{{ __('للبيع أيضًا') }}</span><span class="mt-0.5 block text-xs leading-5 text-slate-500">{{ __('يُباع بسعره كاملًا أو بالحصة، وتأخذ منه الأصناف أيضًا') }}</span></label>
        </div>
        <div class="mt-3 hidden gap-3 sm:grid-cols-2 [form:has([name=sale][value=sell]:checked)_&]:grid" data-m-prices>
            <div><label class="label" for="mPrice" data-m-price-label>{{ __('سعر البيع') }}</label><input id="mPrice" name="price" type="number" min="0" step="any" class="input tabular-nums" dir="ltr" placeholder="0.00"><p class="mt-1 text-xs text-slate-500" data-m-margin></p></div>
            <div data-m-whole-price><label class="label" for="mBatchPrice" data-m-batch-label>{{ __('سعر الوحدة الكاملة') }}</label><input id="mBatchPrice" name="batch_price" type="number" min="0" step="any" class="input tabular-nums" dir="ltr" placeholder="{{ __('سعر الحصة × العدد') }}"></div>
        </div>
    </fieldset>

    {{-- الشراء للخامة التي تُشترى فقط: يختفي تابه وتتعطل حقوله مع «حسب المكونات» --}}
    <div class="fd-sec" data-when="costing!=components">{{ __('الشراء') }}</div>
    <div class="sm:col-span-2"><label class="label" for="mSup">{{ __('المورد') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label>{{-- نافذة بحث مثل العميل، والإضافة منها إن لم يوجد (طلب حسن 27/12) --}}<select id="mSup" name="preferred_supplier_id" class="input" data-picker="supplier"><option value="">—</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" data-phone="{{ $s->phone }}">{{ $s->name }}</option>@endforeach</select></div>
    {{-- وحدة الشراء تُختار من وحدات الخامة في «الوحدة والتكلفة» (طلب حسن 27/12: لا تتكرر وحدة المخزون في تابين) --}}
    <div><label class="label" for="mPUnit">{{ __('وحدة الشراء') }}</label><select id="mPUnit" name="purchase_unit" class="input" data-m-punit></select><p class="mt-1 text-xs text-slate-500" data-m-convert></p></div>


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
        openForm('dlg-material', action ? values : {unit: @js(__('جرام')), material_kind: @js($kind ?? 'ingredient'), costing: 'manual', sale: 'prep', storage: 'ambient', is_active: 1, ...values}, action);
        const f = document.querySelector('#dlg-material form');
        f.querySelectorAll('[data-new-only]').forEach(el => el.hidden = !!action);
        // تاب «الرصيد الأول» للإضافة فقط (الترقيم يُعاد عند فتح النافذة)
        const secs = [...f.querySelectorAll('[data-fd-body] > .fd-sec')], tab = document.querySelector(`#dlg-material [role=tab][data-i="${secs.findIndex(s => s.hasAttribute('data-new-only'))}"]`);
        if (tab) tab.hidden = !!action;
        mSelf = action ? values.id : null; mN = 0;
        document.getElementById('mCompRows').innerHTML = '';
        (values.components || []).forEach(r => addMaterialComponent(r));
        document.getElementById('mUnitRows').innerHTML = ''; mU = 0;
        (values.units || []).forEach(u => addMaterialUnit(u));
        mPurchase = values.purchase_unit || '';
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
        // على الجوال: اسم المكوّن في سطر، والكمية والوحدة تحته
        row.className = 'grid grid-cols-[1fr_1fr_auto] items-center gap-2 px-3 py-2 sm:grid-cols-[1fr_6rem_7rem_6rem_auto]';
        row.innerHTML = `<select name="components[${i}][component_id]" class="input col-span-3 min-w-0 sm:col-span-1" aria-label="${@js(__('المكوّن'))}" data-m-comp><option value="">${@js(__('اختر الخامة'))}</option>${M_COMPONENTS.filter(o => o.id !== mSelf).map(o => `<option value="${o.id}">${o.name.replace(/</g, '&lt;')}</option>`).join('')}</select>`
            + `<input name="components[${i}][quantity]" type="number" min="0" step="any" class="input tabular-nums" dir="ltr" placeholder="${@js(__('الكمية'))}" aria-label="${@js(__('الكمية'))}">`
            + `<select name="components[${i}][unit]" class="input min-w-0" aria-label="${@js(__('الوحدة'))}" data-m-cunit></select>`
            + (@js($canCost) ? `<span class="hidden text-end text-sm tabular-nums text-slate-500 sm:block" data-line></span>` : '')
            + `<button type="button" class="act" aria-label="${@js(__('حذف'))}" onclick="this.parentElement.remove(); syncMaterial(this.form || document.querySelector('#dlg-material form'))">✕</button>`;
        document.getElementById('mCompRows').append(row);
        if (r.component_id) row.querySelector('select').value = r.component_id;
        if (r.quantity) row.querySelector('input').value = r.quantity;
        mUnits(row, r.unit);
    }
    // وحدات المكوّن (TAS-4024): وحدة مخزونه ووحداته (كرتون، كيكة كاملة) والتحويل القياسي، والخادم يحوّلها بمعاملها
    function mUnits(row, cur = null) {
        const o = M_COMPONENTS.find(c => c.id == row.querySelector('[data-m-comp]').value), sel = row.querySelector('[data-m-cunit]');
        const list = o ? o.units : [], esc = v => String(v).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
        sel.innerHTML = list.map(([n, f, l]) => `<option value="${esc(n)}" data-f="${f}">${esc(l)}</option>`).join('');
        if (cur && list.some(([n]) => n === cur)) sel.value = cur;
        sel.disabled = !o;
    }
    // سطر وحدة: الاسم = المعامل × الوحدة الأساسية، ويُرسل رقمه ليبقى سعره وباركوده من «كل الإعدادات»
    let mU = 0, mPurchase = '';
    function addMaterialUnit(u = {}) {
        const i = mU++, row = document.createElement('div'), esc = v => String(v ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
        row.className = 'grid grid-cols-[1fr_auto_6rem_auto_auto] items-center gap-2 px-3 py-2';
        row.innerHTML = `<input type="hidden" name="units[${i}][id]" value="${esc(u.id)}"><input name="units[${i}][name]" class="input min-w-0" list="mUnitList" maxlength="40" autocomplete="off" required value="${esc(u.name)}" placeholder="${@js(__('مثال: كرتون'))}" aria-label="${@js(__('اسم الوحدة'))}">`
            + `<span class="text-slate-500">=</span><input name="units[${i}][factor]" type="number" min="0" step="any" class="input tabular-nums" dir="ltr" required value="${esc(u.factor)}" placeholder="12" aria-label="${@js(__('المعامل'))}">`
            + `<span class="min-w-12 text-sm text-slate-500" data-m-base></span>`
            + `<button type="button" class="act" aria-label="${@js(__('حذف'))}" onclick="const f = this.form; this.parentElement.remove(); syncMaterial(f)">✕</button>`;
        document.getElementById('mUnitRows').append(row);
        if (!u.name) row.querySelector('input:not([type=hidden])').focus?.();
        syncMaterial(document.querySelector('#dlg-material form'));
    }
    // اسم وحدة المخزون بجوار المعامل وسطر التحويل، والتكلفة من المكونات، والكمية الافتتاحية تختفي مع الدفعات (تُستلم بتاريخ انتهائها)
    function syncMaterial(f) {
        const unit = f.unit.value.trim(), made = f.costing.value === 'components';
        f.querySelectorAll('[data-m-unit-name], [data-m-base]').forEach(el => el.textContent = unit);
        // وحدة الشراء من الوحدة الأساسية ووحداتها، والاختيار يبقى مع تعديل الأسماء
        const urows = [...document.querySelectorAll('#mUnitRows > div')].map(r => [r.querySelector('[name$="[name]"]').value.trim(), +r.querySelector('[name$="[factor]"]').value || 0]).filter(([n]) => n);
        const ps = f.purchase_unit, cur = mPurchase, esc = v => String(v).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
        ps.innerHTML = [[unit, 1], ...urows].map(([n]) => `<option value="${esc(n === unit ? '' : n)}">${esc(n || '—')}</option>`).join('');
        ps.value = urows.some(([n]) => n === cur) ? cur : '';
        const pf = urows.find(([n]) => n === ps.value)?.[1];
        // أسماء الوحدات معزولة اتجاهيًا (عربية داخل الواجهة الإنجليزية)
        const bdu = v => `<bdi>${esc(v)}</bdi>`;
        f.querySelector('[data-m-convert]').innerHTML = pf ? `<bdi>1 ${bdu(ps.value)} = ${pf} ${bdu(unit)}</bdi>` : esc(@js(__('أضف الكرتون أو الكيس في «وحدات أخرى» لتختاره هنا.')));
        const ch = f.querySelector('[data-m-cost-hint]'), cost = +f.cost?.value || 0;
        if (ch) ch.innerHTML = urows.length && cost ? urows.filter(([, k]) => k > 0).map(([n, k]) => `<bdi>1 ${bdu(n)} = ${(cost * k).toFixed(2)}</bdi>`).join(' · ') : esc(@js(__('تتحدث تلقائيًا بمتوسط التكلفة عند استلام المشتريات')));
        f.querySelector('[data-m-per]').innerHTML = @js(__('المكونات لكل 1 :unit')).replace(':unit', `<bdi>${(unit || '—').replace(/</g, '&lt;')}</bdi>`);
        let total = 0;
        document.querySelectorAll('#mCompRows > div').forEach(row => {
            const o = M_COMPONENTS.find(c => c.id == row.querySelector('[data-m-comp]').value), q = +row.querySelector('input').value || 0;
            const line = o ? o.cost * q * (+row.querySelector('[data-m-cunit]').selectedOptions[0]?.dataset.f || 1) : 0;
            total += line; const el = row.querySelector('[data-line]'); if (el) el.textContent = o ? line.toFixed(2) : '';
        });
        // الحصة: 1 كيكة = 8 قطع وتكلفة القطعة = تكلفة الوصفة ÷ 8، والسعر والربح لكل حصة (أو لكل وحدة إن لم تُقسَّم)
        const parts = +f.portions.value, pName = f.portion_unit.value.trim(), split = made && parts > 1 && pName, each = split ? total / parts : total;
        f.portion_unit.required = made && parts > 1;
        // المُحضَّر: الوحدة ما تُنتجه الوصفة الواحدة (كيكة، قدر)، والرصيد بها أو بالحصة إن قُسِّم
        f.querySelector('[data-m-unit-label]').textContent = made ? @js(__('وحدة الإنتاج')) : @js(__('وحدة المخزون'));
        f.querySelector('[data-m-unit-hint]').textContent = made ? @js(__('ما تُنتجه الوصفة الواحدة: كيكة، قدر، عجينة، لتر')) : @js(__('أصغر وحدة تُكتب بها الوصفة ويُجرد بها الرصيد'));
        // أسماء الوحدات يكتبها التاجر بالعربية فتُعزل اتجاهيًا داخل النص الإنجليزي
        const bd = v => `<bdi>${String(v).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c])}</bdi>`;
        f.querySelector('[data-m-split-note]').innerHTML = split
            ? @js(__('1 :whole = :n × :portion، وتكلفة الحصة :cost. الرصيد يُحفظ بالحصة، والأصناف تأخذ منه بالحصة أو بالوحدة الكاملة.')).replace(':whole', bd(unit)).replace(':n', parts).replace(':portion', bd(pName)).replace(':cost', each.toFixed(2))
            : @js(__('اتركه فارغًا إن كان لا يُقسَّم. مثال: الكيكة الكبيرة 8 قطع، والعجينة 20 كرة.'));
        const t = f.querySelector('[data-m-total]'); if (t) t.innerHTML = total.toFixed(2) + (split ? ` · ${bd(pName)}: ${each.toFixed(2)}` : '');
        if (!made && f.sale.value === 'sell') f.querySelector('[name=sale][value=prep]').checked = true;
        f.price.required = made && f.sale.value === 'sell';
        f.querySelector('[data-m-price-label]').textContent = @js(__('سعر بيع :unit')).replace(':unit', split ? pName : (unit || '—'));
        f.querySelector('[data-m-batch-label]').textContent = @js(__('سعر :unit كاملًا')).replace(':unit', unit || '—');
        f.querySelector('[data-m-whole-price]').hidden = !split;
        const price = +f.price.value, margin = f.querySelector('[data-m-margin]');
        // وربح الوحدة الكاملة (الكيكة بسعرها 45 من تكلفتها كاملة) إن كان لها سعر
        const whole = split ? +f.batch_price.value : 0;
        if (margin) margin.textContent = price > 0 && @js($canCost) ? @js(__('الربح :p (:r٪) من تكلفة :cost')).replace(':p', (price - each).toFixed(2)).replace(':r', Math.round((price - each) / price * 100)).replace(':cost', each.toFixed(2))
            + (whole > 0 ? ' · ' + @js(__('ربح :unit كاملًا :p (:r٪) من تكلفة :cost')).replace(':unit', unit).replace(':p', (whole - total).toFixed(2)).replace(':r', Math.round((whole - total) / whole * 100)).replace(':cost', total.toFixed(2)) : '') : '';
        if (made && !document.querySelector('#mCompRows > div')) addMaterialComponent();
        const op = f.querySelector('[data-m-opening]'); op.hidden = f.track_batches[1].checked; if (op.hidden) f.opening_qty.value = '';
    }
    addEventListener('DOMContentLoaded', () => {
        const f = document.querySelector('#dlg-material form');
        f.addEventListener('input', e => { if (e.target.matches('[data-m-used-q]')) return filterUsed(f); if (e.target === f.purchase_unit) mPurchase = e.target.value; syncMaterial(f); });
        // كمية ناقصة لصنف مؤشر في تصنيف مطوي: يُفتح التصنيف ليصل التحقق إلى الحقل
        f.addEventListener('invalid', e => { const g = e.target.closest?.('[data-used-group]'); if (g) usedShow(g, true); }, true);
        f.addEventListener('click', e => { const t = e.target.closest('[data-used-toggle]'); if (t) { const g = t.closest('[data-used-group]'); usedOpen(g, t.getAttribute('aria-expanded') !== 'true'); } });
        f.addEventListener('change', e => {
            // تأشير الفئة يؤشر أصنافها الظاهرة كلها (أو يلغيها) ويفتحها لكتابة الكميات
            if (e.target.matches('[data-used-all]')) { const g = e.target.closest('[data-used-group]'); g.querySelectorAll('[data-used-row]:not([hidden])').forEach(row => pickUsed(row, e.target.checked)); if (e.target.checked) usedOpen(g, true); }
            if (e.target.matches('[data-used-pick]')) { const row = e.target.closest('[data-used-row]'); pickUsed(row, e.target.checked); if (e.target.checked) row.querySelector('[data-used-qty]').focus(); }
            if (e.target.matches('[data-used-pick], [data-used-all], [data-m-used-only]')) filterUsed(f);
            if (e.target.matches('[data-m-comp]')) mUnits(e.target.closest('#mCompRows > div'));
            if (e.target === f.purchase_unit) mPurchase = e.target.value;
            syncMaterial(f);
        });
    });
</script>
