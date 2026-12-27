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
    <div class="sm:col-span-2"><label class="label" for="mSup">{{ __('المورد') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><select id="mSup" name="preferred_supplier_id" class="input"><option value="">—</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
    <div><label class="label" for="mPUnit">{{ __('وحدة الشراء') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="mPUnit" name="purchase_unit" class="input" list="mUnitList" maxlength="40" autocomplete="off" placeholder="{{ __('مثال: كرتون') }}" data-m-punit></div>
    <div><label class="label" for="mPFactor">{{ __('تحتوي على') }}</label><div class="flex items-center gap-2"><input id="mPFactor" name="purchase_factor" type="number" min="0" step="any" class="input tabular-nums" dir="ltr" placeholder="12"><span class="shrink-0 text-sm text-slate-500" data-m-unit-name></span></div><p class="mt-1 text-xs text-slate-500" data-m-convert></p></div>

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
        syncMaterial(f);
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
        f.querySelector('[data-m-unit-name]').textContent = unit;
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
    addEventListener('DOMContentLoaded', () => { const f = document.querySelector('#dlg-material form'); f.addEventListener('input', () => syncMaterial(f)); f.addEventListener('change', () => syncMaterial(f)); });
</script>
