{{-- أحجام الصنف وإضافاته (TAS-3404): مفتاحان؛ «له أحجام متغيرة» يُظهر جدول الأحجام (الاسم بالعربية والإنجليزية، والسعر، والرمز، والصورة، والترتيب بالسحب)
     وهو متغيرات الصنف بخيار واحد، و«له إضافات» يُظهر مجموعات الإضافات المربوطة بالصنف وكل أحجامه. الإطفاء يخفي القسم ولا يحذف شيئًا إلا بتأكيد --}}
<div class="fd-sec">{{ __('الأحجام والإضافات') }}</div>
<input type="hidden" name="sizes_form" value="1">
<input type="hidden" name="mods_form" value="1">
<input type="hidden" name="size_option" value="">
<label class="fd-check sm:col-span-2" data-sizes-switch><input type="hidden" name="has_sizes" value="0"><input type="checkbox" name="has_sizes" value="1" data-has-sizes><span><span class="block font-medium">{{ __('له أحجام متغيرة') }}</span><span class="text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('عادي، وسط، كبير… لكل حجم سعره ورمزه، ويختار الزبون الحجم في المنيو، ويختاره الكاشير في نقطة البيع وتطبيق الموظف'), __('عادي، وسط، كبير… لكل حجم سعره ورمزه، ويختار الزبون الحجم في المنيو، ويختاره الموظف في تطبيق الموظف')) }}</span></span></label>
<p class="hidden text-xs text-slate-500 sm:col-span-2" data-multi-variants>{{ __('لهذا الصنف أكثر من خيار (مثل اللون والمقاس)، فمتغيراته تُدار من صفحة المتغيرات.') }} <a href="#" class="underline" data-variants-link>{{ __('المتغيرات') }}</a></p>
<div class="hidden min-w-0 sm:col-span-2 [form:has([data-has-sizes]:checked)_&]:block" data-sizes-box>
    <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
        <div class="hidden grid-cols-[1.5rem_1fr_2.5rem_1.5rem] gap-2 bg-slate-50 px-2 py-1.5 text-xs font-medium text-slate-500 sm:grid dark:bg-slate-800/60"><span></span><span class="grid grid-cols-4 gap-2"><span>{{ __('الحجم') }}</span><span>{{ __('الاسم بالإنجليزي') }}</span><span>{{ __('السعر') }}</span><span>{{ __('الرمز (SKU)') }}</span></span><span>{{ __('صورة') }}</span><span></span></div>
        <div id="sizeRows" class="divide-y divide-slate-100 dark:divide-slate-800"></div>
    </div>
    <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
        <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="addSizeRow({}, true)">+ {{ __('حجم') }}</button>
        <a href="#" class="hidden text-sm underline" data-variants-link>{{ __('الرصيد والباركود لكل حجم') }}</a>
    </div>
    <p class="mt-1 text-xs text-slate-500">{{ __('الرمز يتولد تلقائيًا إن تركته فارغًا. الحجم الذي تحذفه يُوقف ولا يُحذف من الفواتير. وصورة الحجم تُضاف بعد الحفظ، وتظهر في المنيو عند اختياره.') }}</p>
</div>
<label class="fd-check sm:col-span-2"><input type="checkbox" data-has-mods><span><span class="block font-medium">{{ __('له إضافات') }}</span><span class="text-xs text-slate-500">{{ __('مجموعات خيارات يختار منها الزبون (صوص، إضافات…) بحد أدنى وأعلى، وتنطبق على كل الأحجام') }}</span></span></label>
<div class="hidden min-w-0 sm:col-span-2 [form:has([data-has-mods]:checked)_&]:block">@include('products._modifier-groups')</div>
<script>
    // صفوف الأحجام: الأسماء تُعاد ترقيمها بعد كل سحب أو حذف فيصل الترتيب كما يظهر
    let sizeImgUrl = null;
    function syncSizeRows() {
        const rows = [...document.querySelectorAll('#sizeRows > [data-size]')];
        rows.forEach((row, i) => row.querySelectorAll('[data-k]').forEach(el => el.name = `sizes[${i}][${el.dataset.k}]`));
    }
    function addSizeRow(r = {}, focus = false) {
        const row = document.createElement('div');
        row.dataset.size = '';
        row.className = 'grid grid-cols-[1.5rem_1fr_2.5rem_1.5rem] items-center gap-2 bg-white px-2 py-2 dark:bg-slate-900';
        const inp = (k, ph, attrs = '') => `<input data-k="${k}" value="${escA(r[k] ?? '')}" class="input !py-1.5 text-sm" placeholder="${ph}" aria-label="${ph}" ${attrs}>`;
        const img = r.id && sizeImgUrl
            ? `<label class="grid size-9 cursor-pointer place-items-center overflow-hidden rounded-lg border border-dashed border-slate-300 text-slate-400 hover:border-slate-500 dark:border-slate-600" title="${__('صورة الحجم')}">${r.img ? `<img src="${escA(r.img)}" alt="" class="size-full object-cover">` : '+'}<input type="file" accept="image/*" class="sr-only" onchange="sizeImage(this)" aria-label="${__('صورة الحجم')}"></label>`
            : `<span class="grid size-9 place-items-center rounded-lg border border-dashed border-slate-200 text-xs text-slate-300 dark:border-slate-700" title="${__('احفظ الصنف أولًا ثم أضف الصورة')}">—</span>`;
        row.innerHTML = `<button type="button" class="cursor-grab touch-none select-none text-center text-slate-400 hover:text-slate-700 dark:hover:text-slate-200" data-drag title="${__('اسحب لتغيير الترتيب، أو استعمل الأسهم')}" aria-label="${__('تغيير الترتيب')}">⋮⋮</button>`
            + `<div class="grid grid-cols-2 gap-2 sm:grid-cols-4"><input type="hidden" data-k="id" value="${escA(r.id ?? '')}">${inp('name', __('مثال: كبير'), 'maxlength="40" dir="auto"')}${inp('name_en', 'Large', 'maxlength="60" dir="ltr"')}${inp('price', __('السعر'), 'type="number" min="0" step="any" dir="ltr"')}${inp('sku', __('تلقائي'), 'maxlength="50" dir="ltr"')}</div>`
            + img
            + `<button type="button" class="text-slate-400 hover:text-rose-600" onclick="this.closest('[data-size]').remove(); syncSizeRows()" aria-label="${__('حذف')}">✕</button>`;
        document.getElementById('sizeRows').append(row);
        syncSizeRows();
        if (focus) row.querySelector('[data-k=name]').focus();
        return row;
    }
    // صورة الحجم ترفع إلى صور خيار «الحجم» في المتغيرات (الحجم المحفوظ فقط)
    async function sizeImage(input) {
        const file = input.files[0], row = input.closest('[data-size]'), name = row.querySelector('[data-k=name]').value.trim();
        if (!file || !sizeImgUrl) return;
        const fd = new FormData(); fd.append('value', name); fd.append('image', file);
        const res = await fetch(sizeImgUrl, {method: 'POST', body: fd, headers: {Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}});
        const data = await res.json().catch(() => ({}));
        if (!res.ok) return window.toast(data.message || __('تعذر رفع الصورة. احفظ اسم الحجم أولًا ثم أعد المحاولة.'), 'error');
        const url = (data.images?.[name] || []).slice(-1)[0]?.url, cell = input.parentElement;
        if (url) { [...cell.childNodes].filter(n => n !== input).forEach(n => n.remove()); input.insertAdjacentHTML('beforebegin', `<img src="${escA(url)}" alt="" class="size-full object-cover">`); }
        window.toast(__('أُضيفت صورة الحجم.'), 'success');
    }
    // عند فتح النافذة: الأحجام من الصنف، والمفتاح مقفل على الصنف القائم بأحجام (تُلغى بإيقاف كل حجم من صفحة المتغيرات)
    function renderSizes(values, action) {
        const f = pf(), sw = f.querySelector('[data-has-sizes]'), multi = !!values.multi_variants;
        sizeImgUrl = action && values.variants_url ? values.variants_url + '/images' : null;
        document.getElementById('sizeRows').innerHTML = '';
        const rows = Array.isArray(values.sizes) ? values.sizes : Object.values(values.sizes || {});
        rows.forEach(r => addSizeRow(r));
        sw.checked = rows.length > 0 && !multi;
        sw.dataset.locked = action && values.has_variants ? '1' : '';
        f.size_option.value = values.size_option || '';
        f.querySelector('[data-sizes-switch]').hidden = multi;
        f.querySelector('[data-multi-variants]').classList.toggle('hidden', !multi);
        f.querySelectorAll('[data-variants-link]').forEach(a => { a.href = values.variants_url || '#'; a.classList.toggle('hidden', !values.variants_url); });
        if (!rows.length) { addSizeRow({name: @js(__('عادي')), name_en: 'Regular'}); addSizeRow({name: @js(__('كبير')), name_en: 'Large'}); }
        f.querySelector('[data-has-mods]').checked = (values.modifier_groups || []).length > 0;
    }
    addEventListener('DOMContentLoaded', () => {
        const f = pf(), box = document.getElementById('sizeRows');
        f.addEventListener('click', (e) => {
            const sw = e.target.closest('[data-has-sizes]');
            if (sw && sw.dataset.locked && !sw.checked) { e.preventDefault(); window.toast(__('لإلغاء الأحجام أوقف كل حجم من صفحة المتغيرات.'), 'warning'); }
        });
        f.addEventListener('change', (e) => {
            if (!e.target.matches('[data-has-mods]') || e.target.checked) return;
            const on = [...f.querySelectorAll('[name="modifier_groups[]"]:checked')];
            if (on.length && !confirm(__('إزالة الإضافات من الصنف وكل أحجامه؟'))) { e.target.checked = true; return; }
            on.forEach(c => (c.checked = false));
        });
        // صنف بأحجام: سعره الأساسي أقل سعر حجم إن تُرك فارغًا
        f.addEventListener('submit', () => {
            if (!f.querySelector('[data-has-sizes]').checked) return;
            const prices = [...box.querySelectorAll('[data-k=price]')].map(i => parseFloat(i.value)).filter(n => !isNaN(n));
            if (prices.length && f.price && !f.price.value) f.price.value = Math.min(...prices);
        }, true);
        box.addEventListener('pointerdown', (e) => {
            const handle = e.target.closest('[data-drag]');
            if (!handle) return;
            const row = handle.closest('[data-size]');
            e.preventDefault(); handle.setPointerCapture(e.pointerId); row.classList.add('opacity-60', 'relative', 'z-10', 'shadow-lg');
            const move = (ev) => {
                const over = document.elementFromPoint(ev.clientX, ev.clientY)?.closest('#sizeRows > [data-size]');
                if (!over || over === row) return;
                const r = over.getBoundingClientRect();
                box.insertBefore(row, ev.clientY > r.top + r.height / 2 ? over.nextSibling : over);
            };
            const up = () => { handle.removeEventListener('pointermove', move); row.classList.remove('opacity-60', 'relative', 'z-10', 'shadow-lg'); syncSizeRows(); };
            handle.addEventListener('pointermove', move);
            handle.addEventListener('pointerup', up, {once: true}); handle.addEventListener('pointercancel', up, {once: true});
        });
        box.addEventListener('keydown', (e) => {
            const handle = e.target.closest('[data-drag]');
            if (!handle || !['ArrowUp', 'ArrowDown'].includes(e.key)) return;
            e.preventDefault();
            const row = handle.closest('[data-size]'), sib = e.key === 'ArrowUp' ? row.previousElementSibling : row.nextElementSibling;
            if (sib) { e.key === 'ArrowUp' ? box.insertBefore(row, sib) : box.insertBefore(sib, row); syncSizeRows(); handle.focus(); }
        });
    });
</script>
