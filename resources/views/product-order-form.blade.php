@php
    $state = old('form_json') ? json_decode(old('form_json'), true) : $form;
@endphp
<x-layouts.app :title="__('نموذج طلب :name', ['name' => $product->name])">
    <x-slot:actions>
        @if ($storeUrl)<a href="{{ $storeUrl }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('عرض في المتجر') }}</a>@endif
        <a href="{{ route('products', ['q' => $product->sku]) }}" class="btn btn-ghost">{{ __('رجوع للأصناف') }}</a>
    </x-slot:actions>

    <div class="card mb-4 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
        <span><span class="text-slate-500">{{ __('الصنف:') }}</span> <b>{{ $product->name }}</b> <span class="text-slate-500" dir="ltr">#{{ $product->sku }}</span></span>
        <span><span class="text-slate-500">{{ __('السعر:') }}</span> <b class="tabular-nums">{{ number_format((float) $product->price, 2) }}</b></span>
        <span class="text-slate-500">{{ __('ما تضيفه هنا يظهر في صفحة المنتج بالمتجر: الحقول، ثم المرفقات، ثم الخدمات الإضافية، ثم الإجمالي التقديري. والسعر النهائي يحسبه النظام عند الطلب.') }}</span>
    </div>

    <form method="POST" action="{{ route('products.order-form.update', $product) }}" id="ofForm" class="grid gap-4 xl:grid-cols-3">
        @csrf @method('PUT')
        <input type="hidden" name="form_json" id="ofJson">

        <div class="min-w-0 space-y-4 xl:col-span-2">
            <section class="card min-w-0" aria-labelledby="ofFieldsH">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div><h2 id="ofFieldsH" class="font-bold">{{ __('حقول الطلب') }}</h2><p class="text-xs text-slate-500">{{ __('ما يكتبه العميل أو يختاره أو يرفعه. خيارات القوائم يمكن أن يكون لها سعر إضافي، ويمكن إظهار الحقل حسب اختيار في حقل قبله.') }}</p></div>
                    @if ($canEdit)
                        <div class="flex flex-wrap gap-1.5" data-add-field-bar>
                            @foreach (\App\Services\OrderForms::TYPES as $t => $label)
                                <button type="button" class="btn btn-ghost !px-2.5 !py-1 text-xs" data-add-field="{{ $t }}">+ {{ __($label) }}</button>
                            @endforeach
                        </div>
                    @endif
                </div>
                <div id="ofFields" class="space-y-3"></div>
                <p id="ofFieldsEmpty" class="hidden rounded-lg border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا توجد حقول. أضف حقلًا من الأزرار أعلاه.') }}</p>
            </section>

            <section class="card min-w-0" aria-labelledby="ofAddonsH">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div><h2 id="ofAddonsH" class="font-bold">{{ __('الخدمات الإضافية') }}</h2><p class="text-xs text-slate-500">{{ __('تُضاف إلى سعر المنتج حتى لو كان مجانيًا: سعر ثابت، أو سعر لكل وحدة بكمية يحددها العميل، أو نسبة من سعر المنتج.') }}</p></div>
                    @if ($canEdit)<button type="button" class="btn btn-ghost !py-1 text-sm" data-add-addon>+ {{ __('إضافة خدمة') }}</button>@endif
                </div>
                <div id="ofAddons" class="space-y-3"></div>
                <p id="ofAddonsEmpty" class="hidden rounded-lg border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا توجد خدمات إضافية.') }}</p>
            </section>
        </div>

        <aside class="min-w-0 space-y-4 xl:sticky xl:top-4 xl:self-start">
            <section class="card space-y-3" aria-labelledby="ofSetH">
                <h2 id="ofSetH" class="font-bold">{{ __('إعدادات التنفيذ') }}</h2>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label" for="s-lead">{{ __('مدة التنفيذ (أيام)') }}</label><input id="s-lead" type="number" min="0" max="365" class="input" data-s="lead_days" dir="ltr"></div>
                    <div><label class="label" for="s-rev">{{ __('التعديلات المجانية') }}</label><input id="s-rev" type="number" min="0" max="99" class="input" data-s="free_revisions" dir="ltr"></div>
                </div>
                <div><label class="label" for="s-del">{{ __('نوع التسليم') }}</label>
                    <select id="s-del" class="input" data-s="delivery"><option value="">{{ __('— بلا تحديد —') }}</option>@foreach (\App\Services\OrderForms::DELIVERY as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                <fieldset class="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                    <legend class="px-1 text-sm font-medium">{{ __('الطلب المستعجل') }}</legend>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" data-s="rush.on"> {{ __('يتيح للعميل طلب تنفيذ مستعجل') }}</label>
                    <div class="mt-2 grid grid-cols-2 gap-3" data-rush-box>
                        <div><label class="label" for="s-rp">{{ __('الزيادة (٪ من السعر)') }}</label><input id="s-rp" type="number" min="0" max="500" step="any" class="input" data-s="rush.percent" dir="ltr"></div>
                        <div><label class="label" for="s-rd">{{ __('مدة المستعجل (أيام)') }}</label><input id="s-rd" type="number" min="0" max="365" class="input" data-s="rush.days" dir="ltr"></div>
                    </div>
                </fieldset>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label" for="s-btn">{{ __('نص زر الإضافة') }}</label><input id="s-btn" class="input" maxlength="40" data-s="button" placeholder="{{ __('إضافة الطلب إلى السلة') }}"></div>
                    <div><label class="label" for="s-btn-en">{{ __('بالإنجليزية') }}</label><input id="s-btn-en" class="input" maxlength="40" dir="ltr" data-s="button_en" placeholder="Add order to cart"></div>
                </div>
                <div>
                    <label class="label" for="s-rel-q">{{ __('المنتجات المرتبطة') }}</label>
                    <input id="s-rel-q" type="search" class="input" placeholder="{{ __('ابحث باسم المنتج أو رمزه') }}" autocomplete="off">
                    <div id="relList" class="mt-2 max-h-56 space-y-1 overflow-y-auto rounded-lg border border-slate-200 p-2 text-sm dark:border-slate-700">
                        @foreach ($products as $p)
                            <label class="flex items-center gap-2 rounded px-1 py-0.5 hover:bg-slate-50 dark:hover:bg-slate-800" data-rel-row="{{ mb_strtolower($p->name.' '.$p->sku) }}"><input type="checkbox" value="{{ $p->id }}" data-rel> <span class="min-w-0 flex-1 truncate">{{ $p->name }}</span><span class="text-xs text-slate-400" dir="ltr">#{{ $p->sku }}</span></label>
                        @endforeach
                    </div>
                    <p class="mt-1 text-xs text-slate-500">{{ __('تظهر أسفل صفحة المنتج (حتى :n).', ['n' => \App\Services\OrderForms::MAX_RELATED]) }}</p>
                </div>
            </section>
        </aside>
        @if ($canEdit)
            <div class="card sticky bottom-3 z-10 flex items-center justify-between gap-3 shadow-lg xl:col-span-3">
                <span class="text-xs text-slate-500" id="ofCount"></span>
                <button type="submit" class="btn btn-primary">{{ __('حفظ النموذج') }}</button>
            </div>
        @endif
    </form>

    <script>
    (() => {
        const S = {{ Illuminate\Support\Js::from($state) }}, EDIT = @json($canEdit);
        const TYPES = {{ Illuminate\Support\Js::from(collect(\App\Services\OrderForms::TYPES)->map(fn ($l) => __($l))) }}, PRICING = {{ Illuminate\Support\Js::from(collect(\App\Services\OrderForms::PRICING)->map(fn ($l) => __($l))) }};
        S.fields ||= []; S.addons ||= []; S.settings ||= {}; S.settings.rush ||= {on: false};
        const $ = id => document.getElementById(id), esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
        const key = () => Math.random().toString(36).slice(2, 8).padEnd(6, '0');
        const choice = t => t === 'select' || t === 'multi';
        const inp = (path, val, attrs = '', cls = 'input') => `<input class="${cls}" data-p="${path}" value="${esc(val)}" ${attrs} ${EDIT ? '' : 'disabled'}>`;
        const btns = (kind, i, n) => EDIT ? `<div class="flex shrink-0 items-center gap-0.5"><button type="button" class="act" data-move="${kind}:${i}:-1" ${i ? '' : 'disabled'} aria-label="${__('أعلى')}" title="${__('أعلى')}">↑</button><button type="button" class="act" data-move="${kind}:${i}:1" ${i < n - 1 ? '' : 'disabled'} aria-label="${__('أسفل')}" title="${__('أسفل')}">↓</button><button type="button" class="act text-rose-600" data-del="${kind}:${i}" aria-label="${__('حذف')}" title="${__('حذف')}">✕</button></div>` : '';

        function fieldHtml(f, i) {
            const srcs = S.fields.slice(0, i).filter(x => choice(x.type) && (x.options || []).length);
            const src = f.show_if && srcs.find(x => x.key === f.show_if.field);
            return `<div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-field-row="${i}">
                <div class="mb-2 flex items-center gap-2"><span class="badge">${esc(TYPES[f.type] || f.type)}</span><span class="min-w-0 flex-1 truncate text-sm font-medium">${esc(f.label || __('حقل جديد'))}</span>${btns('f', i, S.fields.length)}</div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label">${__('اسم الحقل')}</label>${inp(`fields.${i}.label`, f.label, 'maxlength="120" required')}</div>
                    <div><label class="label">${__('بالإنجليزية')}</label>${inp(`fields.${i}.label_en`, f.label_en, 'maxlength="120" dir="ltr"')}</div>
                    <div><label class="label">${__('النوع')}</label><select class="input" data-p="fields.${i}.type" data-rerender ${EDIT ? '' : 'disabled'}>${Object.entries(TYPES).map(([k, l]) => `<option value="${k}" ${k === f.type ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select></div>
                    <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="checkbox" data-p="fields.${i}.required" ${f.required ? 'checked' : ''} ${EDIT ? '' : 'disabled'}> ${__('إلزامي')}</label>
                    ${['text', 'textarea', 'number'].includes(f.type) ? `<div><label class="label">${__('نص توضيحي داخل الحقل')}</label>${inp(`fields.${i}.placeholder`, f.placeholder, 'maxlength="120"')}</div><div><label class="label">${__('بالإنجليزية')}</label>${inp(`fields.${i}.placeholder_en`, f.placeholder_en, 'maxlength="120" dir="ltr"')}</div>` : ''}
                    ${f.type === 'number' ? `<div><label class="label">${__('أقل قيمة')}</label>${inp(`fields.${i}.min`, f.min, 'type="number" step="any" dir="ltr"')}</div><div><label class="label">${__('أعلى قيمة')}</label>${inp(`fields.${i}.max`, f.max, 'type="number" step="any" dir="ltr"')}</div>` : ''}
                    ${f.type === 'file' ? `<div><label class="label">${__('أقصى عدد للملفات')}</label>${inp(`fields.${i}.max`, f.max ?? 5, 'type="number" min="1" max="10" dir="ltr"')}</div>` : ''}
                    <div class="sm:col-span-2"><label class="label">${__('ملاحظة تحت الحقل')}</label>${inp(`fields.${i}.help`, f.help, 'maxlength="300"')}</div>
                </div>
                ${choice(f.type) ? `<div class="mt-3"><div class="mb-1 text-sm font-medium">${__('الخيارات')}</div><div class="space-y-2">${(f.options || []).map((o, j) => `<div class="grid grid-cols-[1fr_auto] items-center gap-2 sm:grid-cols-[1fr_1fr_6rem_auto]">${inp(`fields.${i}.options.${j}.label`, o.label, `maxlength="120" placeholder="${esc(__('الخيار'))}" aria-label="${esc(__('الخيار'))}"`)}${inp(`fields.${i}.options.${j}.label_en`, o.label_en, `maxlength="120" dir="ltr" placeholder="English" aria-label="${esc(__('بالإنجليزية'))}"`)}${inp(`fields.${i}.options.${j}.price`, o.price || '', `type="number" min="0" step="any" dir="ltr" placeholder="${esc(__('مجانًا'))}" aria-label="${esc(__('السعر الإضافي'))}"`)}${EDIT ? `<button type="button" class="act text-rose-600" data-del="o:${i}:${j}" aria-label="${__('حذف')}">✕</button>` : '<span></span>'}</div>`).join('')}</div>${EDIT ? `<button type="button" class="mt-2 text-sm font-medium underline underline-offset-4" data-add-opt="${i}">+ ${__('إضافة خيار')}</button>` : ''}</div>` : ''}
                ${srcs.length ? `<details class="mt-3" ${f.show_if ? 'open' : ''}><summary class="cursor-pointer text-sm font-medium">${__('إظهار حسب اختيار العميل')}</summary><div class="mt-2 grid gap-3 sm:grid-cols-2">
                    <div><label class="label">${__('يظهر عندما يختار العميل في')}</label><select class="input" data-p="fields.${i}.show_if.field" data-rerender ${EDIT ? '' : 'disabled'}><option value="">${__('— يظهر دائمًا —')}</option>${srcs.map(x => `<option value="${x.key}" ${src && src.key === x.key ? 'selected' : ''}>${esc(x.label)}</option>`).join('')}</select></div>
                    ${src ? `<div><span class="label">${__('أحد الخيارات')}</span><div class="flex flex-wrap gap-x-3 gap-y-1">${src.options.map(o => `<label class="flex items-center gap-1.5 text-sm"><input type="checkbox" data-showif="${i}" value="${o.key}" ${(f.show_if.values || []).includes(o.key) ? 'checked' : ''} ${EDIT ? '' : 'disabled'}> ${esc(o.label)}</label>`).join('')}</div></div>` : ''}
                </div></details>` : ''}
            </div>`;
        }
        function addonHtml(a, i) {
            return `<div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-addon-row="${i}">
                <div class="mb-2 flex items-center gap-2"><span class="badge">${esc(PRICING[a.pricing])}</span><span class="min-w-0 flex-1 truncate text-sm font-medium">${esc(a.name || __('خدمة جديدة'))}</span>${btns('a', i, S.addons.length)}</div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label">${__('اسم الخدمة')}</label>${inp(`addons.${i}.name`, a.name, 'maxlength="120" required')}</div>
                    <div><label class="label">${__('بالإنجليزية')}</label>${inp(`addons.${i}.name_en`, a.name_en, 'maxlength="120" dir="ltr"')}</div>
                    <div><label class="label">${__('طريقة التسعير')}</label><select class="input" data-p="addons.${i}.pricing" data-rerender ${EDIT ? '' : 'disabled'}>${Object.entries(PRICING).map(([k, l]) => `<option value="${k}" ${k === a.pricing ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select></div>
                    <div><label class="label">${a.pricing === 'percent' ? __('النسبة (٪)') : a.pricing === 'unit' ? __('سعر الوحدة') : __('السعر')}</label>${inp(`addons.${i}.price`, a.price, `type="number" min="0" step="any" dir="ltr" ${a.pricing === 'percent' ? 'max="500"' : ''}`)}</div>
                    ${a.pricing === 'unit' ? `<div><label class="label">${__('اسم الوحدة')}</label>${inp(`addons.${i}.unit`, a.unit, `maxlength="30" placeholder="${esc(__('صفحة، ساعة، صورة…'))}"`)}</div><div><label class="label">${__('أقصى كمية')}</label>${inp(`addons.${i}.max_qty`, a.max_qty ?? 10, 'type="number" min="1" max="999" dir="ltr"')}</div>` : ''}
                    <div class="sm:col-span-2"><label class="label">${__('وصف قصير')}</label>${inp(`addons.${i}.description`, a.description, 'maxlength="300"')}</div>
                </div>
            </div>`;
        }
        function render() {
            $('ofFields').innerHTML = S.fields.map(fieldHtml).join(''); $('ofFieldsEmpty').classList.toggle('hidden', S.fields.length > 0);
            $('ofAddons').innerHTML = S.addons.map(addonHtml).join(''); $('ofAddonsEmpty').classList.toggle('hidden', S.addons.length > 0);
            if ($('ofCount')) $('ofCount').textContent = __(':f حقول · :a خدمات').replace(':f', S.fields.length).replace(':a', S.addons.length);
        }
        const get = path => path.split('.').reduce((o, k) => o?.[k], S);
        function set(path, v) {
            const ks = path.split('.'), last = ks.pop();
            const o = ks.reduce((o, k, n) => (o[k] ??= /^\d+$/.test(ks[n + 1] ?? last) ? [] : {}), S);
            o[last] = v;
        }
        // الإعدادات
        document.querySelectorAll('[data-s]').forEach(el => {
            const v = get('settings.' + el.dataset.s);
            if (el.type === 'checkbox') el.checked = !!v; else el.value = v ?? '';
            if (!EDIT) el.disabled = true;
            el.addEventListener('input', () => { set('settings.' + el.dataset.s, el.type === 'checkbox' ? el.checked : el.value); rushBox(); });
        });
        const rushBox = () => document.querySelector('[data-rush-box]').classList.toggle('opacity-50', !S.settings.rush?.on);
        rushBox();
        const rel = new Set((S.settings.related || []).map(Number));
        document.querySelectorAll('[data-rel]').forEach(c => { c.checked = rel.has(+c.value); if (!EDIT) c.disabled = true; });
        $('s-rel-q').addEventListener('input', e => { const q = e.target.value.trim().toLowerCase(); document.querySelectorAll('[data-rel-row]').forEach(r => r.classList.toggle('hidden', !!q && !r.dataset.relRow.includes(q))); });

        const form = $('ofForm');
        form.addEventListener('input', e => {
            const el = e.target;
            if (el.dataset.p) {
                let v = el.type === 'checkbox' ? el.checked : el.value;
                if (el.dataset.p.endsWith('show_if.field')) { const f = get(el.dataset.p.replace('.show_if.field', '')); f.show_if = v ? {field: v, values: []} : null; }
                else set(el.dataset.p, v);
                if (el.dataset.p.endsWith('.type')) { const f = get(el.dataset.p.replace('.type', '')); if (choice(v) && !(f.options || []).length) f.options = [{key: key(), label: '', price: ''}]; }
                if (el.hasAttribute('data-rerender')) render();
                else if (/\.(label|name)$/.test(el.dataset.p)) { const row = el.closest('[data-field-row],[data-addon-row]'); row.querySelector('.truncate').textContent = v || (row.dataset.fieldRow ? __('حقل جديد') : __('خدمة جديدة')); }
            }
            if (el.dataset.showif !== undefined) { const f = S.fields[+el.dataset.showif]; f.show_if.values = [...el.closest('div').querySelectorAll('input:checked')].map(i => i.value); }
        });
        form.addEventListener('click', e => {
            const t = e.target.closest('[data-add-field],[data-add-addon],[data-add-opt],[data-move],[data-del]');
            if (!t) return;
            if (t.dataset.addField) { const type = t.dataset.addField; S.fields.push({key: key(), type, label: '', required: false, ...(choice(type) ? {options: [{key: key(), label: '', price: ''}]} : {}), ...(type === 'file' ? {max: 5} : {})}); render(); $('ofFields').lastElementChild?.querySelector('input')?.focus(); }
            else if (t.hasAttribute('data-add-addon')) { S.addons.push({key: key(), name: '', pricing: 'fixed', price: ''}); render(); $('ofAddons').lastElementChild?.querySelector('input')?.focus(); }
            else if (t.dataset.addOpt !== undefined) { const f = S.fields[+t.dataset.addOpt]; (f.options ||= []).push({key: key(), label: '', price: ''}); render(); }
            else if (t.dataset.move) { const [k, i, d] = t.dataset.move.split(':'), list = k === 'f' ? S.fields : S.addons, j = +i + +d; [list[+i], list[j]] = [list[j], list[+i]]; render(); }
            else if (t.dataset.del) {
                const [k, i, j] = t.dataset.del.split(':');
                if (k === 'o') S.fields[+i].options.splice(+j, 1);
                else if (k === 'f') { const gone = S.fields[+i].key; S.fields.splice(+i, 1); S.fields.forEach(f => { if (f.show_if?.field === gone) f.show_if = null; }); }
                else S.addons.splice(+i, 1);
                render();
            }
        });
        form.addEventListener('submit', () => {
            S.settings.related = [...document.querySelectorAll('[data-rel]:checked')].map(c => +c.value);
            $('ofJson').value = JSON.stringify(S);
        });
        render();
    })();
    </script>
</x-layouts.app>
