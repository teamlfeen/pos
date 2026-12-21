{{-- العرض السريع (TAS-2817): نافذة واحدة في الصفحة يفتحها زر «!» في أي بطاقة منتج، وتُحمَّل بياناتها من store.quick عند الضغط فقط.
     فيها الصور بتمرير، والاسم والسعر مع السعر قبل الخصم، والتوفر، والوصف المختصر، والمتغيرات، والخيارات (الإجبارية تُفرض)، والكمية،
     و«أضف للسلة» و«عرض التفاصيل الكاملة». على الجوال لوحة من أسفل الشاشة، وعلى الشاشات الواسعة عمودان --}}
<dialog id="quickDlg" aria-labelledby="qvName" class="qv m-0 mt-auto w-full max-w-none rounded-t-3xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 sm:m-auto sm:w-[min(56rem,calc(100%-2rem))] sm:rounded-3xl dark:bg-slate-900 dark:text-slate-100" data-quick-url="{{ \App\Support\StoreDomain::route('store.quick', [$store->slug, '__P__']) }}">
    <div class="relative max-h-[88dvh] overflow-y-auto">
        <button type="button" class="icon-btn absolute end-3 top-3 z-10 bg-white/90 text-xl dark:bg-slate-900/90" data-qv-close aria-label="{{ __('إغلاق') }}">×</button>
        <div class="grid min-h-60 place-items-center p-10 text-sm text-slate-500" data-qv-loading>{{ __('جارٍ التحميل…') }}</div>
        <div class="hidden gap-5 p-4 sm:grid-cols-2 sm:p-6" data-qv-body>
            <div class="min-w-0">
                <div class="flex snap-x snap-mandatory overflow-x-auto rounded-2xl border border-slate-200 bg-white dark:border-slate-800 [scrollbar-width:none]" data-qv-imgs></div>
                <div class="mt-2 flex justify-center gap-1.5" data-qv-dots></div>
            </div>
            <div class="flex min-w-0 flex-col">
                <div class="text-xs uppercase tracking-wide text-slate-500" data-qv-brand></div>
                <h2 id="qvName" class="pe-10 text-xl font-bold leading-8 sm:pe-8"></h2>
                {{-- التقييم (يفتح قسم التقييمات)، والمشاركة والمفضلة (TAS-2842) --}}
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                    <a href="#" class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700" data-qv-rating hidden>
                        <svg class="h-4 w-4 text-amber-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L10 14.8l-5.2 2.8 1-5.8L1.5 7.7l5.9-.8z"/></svg>
                        <span class="tabular-nums" data-qv-avg></span><span class="font-normal text-slate-500 tabular-nums" data-qv-count></span>
                    </a>
                    <span class="ms-auto flex items-center gap-1.5">
                        <button type="button" class="grid h-9 w-9 place-items-center rounded-full border border-slate-200 text-slate-600 transition hover:border-slate-400 hover:text-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:text-white" data-qv-share aria-label="{{ __('مشاركة') }}" title="{{ __('مشاركة') }}">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg>
                        </button>
                        <button type="button" data-fav="" aria-pressed="false" class="grid h-9 w-9 place-items-center rounded-full border border-slate-200 text-slate-600 transition hover:border-slate-400 hover:text-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:text-white" data-qv-fav aria-label="{{ __('أضف إلى المفضلة') }}">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20s-7-4.4-9.2-8.6C1.2 8.3 3 4.5 6.6 4.5c2.1 0 3.5 1.2 5.4 3.2 1.9-2 3.3-3.2 5.4-3.2 3.6 0 5.4 3.8 3.8 6.9C19 15.6 12 20 12 20z"/></svg>
                        </button>
                    </span>
                </div>
                <div class="mt-2 flex flex-wrap items-baseline gap-x-2">
                    <span class="whitespace-nowrap"><span class="text-2xl font-bold tabular-nums" data-qv-price></span> <span class="text-sm text-slate-500">{{ $cur }}</span></span>
                    <span class="text-base text-slate-400 line-through tabular-nums" data-qv-was></span>
                </div>
                <div class="mt-1 text-sm font-medium" data-qv-stock></div>
                <div class="mt-3 empty:hidden" data-qv-proof></div>
                <p class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300" dir="auto" data-qv-desc></p>
                <fieldset class="mt-4" data-qv-variants-box><legend class="mb-2 text-sm font-bold">{{ __('الخيارات') }}</legend><div class="flex flex-wrap gap-2" role="radiogroup" data-qv-variants></div></fieldset><div class="mt-4 empty:hidden" data-qv-picker></div>
                <div class="mt-4 space-y-4 empty:hidden" data-qv-mods></div>
                <a href="#" class="mt-4 text-center text-sm font-bold underline underline-offset-4 sm:order-last" data-qv-full>{{ __('عرض التفاصيل الكاملة') }}</a>
                <div class="sticky bottom-0 -mx-4 mt-5 flex items-center gap-3 border-t border-slate-200 bg-white px-4 py-3 dark:border-slate-800 dark:bg-slate-900 sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:p-0 sm:dark:bg-transparent">
                    <div class="flex shrink-0 items-center rounded-full border border-slate-300 dark:border-slate-700" dir="ltr" role="group" aria-label="{{ __('الكمية') }}" data-qv-qty-box>
                        <button type="button" class="h-11 w-10 text-xl" data-qv-minus aria-label="{{ __('إنقاص') }}">−</button>
                        <input type="number" min="1" value="1" inputmode="numeric" class="h-11 w-10 border-0 bg-transparent p-0 text-center text-lg font-bold tabular-nums [appearance:textfield] focus:ring-0" data-qv-qty aria-label="{{ __('الكمية') }}">
                        <button type="button" class="h-11 w-10 text-xl" data-qv-plus aria-label="{{ __('زيادة') }}">+</button>
                    </div>
                    <button type="button" class="btn btn-primary min-w-0 flex-1 !py-3 text-base" data-qv-add>{{ __('أضف للسلة') }}</button>
                </div>
            </div>
        </div>
    </div>
</dialog>
<style>
    @media (max-width: 639.98px) { dialog.qv[open] { animation: qv-up .2s ease-out; } }
    @keyframes qv-up { from { transform: translateY(2rem); opacity: .5; } }
    .qv-opt { border-color: rgb(203 213 225); }
    .qv-opt:has(input:checked) { border-color: currentColor; box-shadow: inset 0 0 0 1px currentColor; }
    .qv-opt:has(input:disabled:not(:checked)) { opacity: .45; cursor: not-allowed; }
    .dark .qv-opt { border-color: rgb(51 65 85); }
    .dark .qv-opt:has(input:checked) { border-color: #fff; }
    [data-qv-group].is-invalid { outline: 2px solid rgb(225 29 72); outline-offset: 4px; border-radius: .75rem; }
</style>
<script>
(() => {
    const dlg = document.getElementById('quickDlg'), q = s => dlg.querySelector(s), CUR = @json($cur);
    const money = v => (+v).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
    const cache = {};
    let d = null, cur = null;
    const groups = () => (d.groups[cur.id] || []);
    // الخيارات المختارة في مجموعة: المكرر بعدده (TAS-3640)
    const selIds = g => g.qty
        ? [...q('[data-qv-mods]').querySelectorAll(`[data-qv-group="${g.id}"] [data-mo]`)].flatMap(r => Array(+r.querySelector('output').value).fill(+r.dataset.mo))
        : [...q('[data-qv-mods]').querySelectorAll(`[data-qv-group="${g.id}"] input:checked`)].map(i => +i.value);
    const picked = () => groups().flatMap(g => selIds(g).map(id => ({g, o: g.options.find(o => o.id === id)})));
    const pickedNames = list => Object.values(list.reduce((a, p) => ((a[p.o.id] ??= {name: p.o.name, n: 0}).n++, a), {})).map(x => x.name + (x.n > 1 ? ' ×' + x.n : ''));
    const plus = () => picked().reduce((s, p) => s + p.o.price, 0);
    const qty = () => Math.max(1, parseInt(q('[data-qv-qty]').value, 10) || 1);
    function images() {
        const list = d.images[cur.id] || [];
        q('[data-qv-imgs]').innerHTML = list.length ? list.map((u, i) => `<div class="w-full shrink-0 snap-center overflow-hidden" ${d.zoom ? 'data-zoom' : ''}><img src="${esc(u)}" alt="${esc(d.name)}" class="h-56 w-full object-contain p-4 sm:aspect-square sm:h-auto ${d.lightbox ? 'cursor-zoom-in' : ''}" data-qv-img="${i}" loading="lazy"></div>`).join('')
            : `<div class="grid h-56 w-full place-items-center text-7xl font-bold text-slate-200 sm:aspect-square sm:h-auto">${esc(d.name.trim().charAt(0))}</div>`;
        q('[data-qv-dots]').innerHTML = list.length > 1 ? list.map((_, i) => `<button type="button" class="h-2 w-2 rounded-full ${i ? 'bg-slate-300 dark:bg-slate-600' : 'bg-slate-900 dark:bg-white'}" data-qv-dot="${i}" aria-label="${i + 1}"></button>`).join('') : '';
        q('[data-qv-imgs]').scrollLeft = 0;
    }
    function mods() {
        q('[data-qv-mods]').innerHTML = groups().map(g => {
            if (g.qty) return `<fieldset data-qv-group="${g.id}" class="min-w-0"><legend class="mb-2 flex w-full items-center justify-between gap-2 text-sm font-bold"><span>${esc(g.name)}</span><span class="text-xs font-normal text-slate-500">${g.min > 0 ? __('إجباري') : __('اختياري')}</span></legend>
                <div data-qc class="mb-2 text-xs font-semibold tabular-nums text-slate-600 dark:text-slate-300" aria-live="polite"></div>
                <div class="grid gap-2">${g.options.map(o => `<div data-mo="${o.id}" class="flex items-center gap-2 rounded-xl border px-3 py-1.5 text-sm data-[on]:border-current"><span class="min-w-0 flex-1">${esc(o.name)}${o.price > 0 ? ` <span class="whitespace-nowrap text-xs font-semibold tabular-nums">+${money(o.price)} ${CUR}</span>` : ''}</span>
                    <button type="button" data-step="-1" class="grid size-8 shrink-0 place-items-center rounded-full border text-lg font-bold disabled:opacity-30" aria-label="${__('إنقاص')} ${esc(o.name)}">−</button><output class="w-6 text-center font-bold tabular-nums">${o.default ? 1 : 0}</output><button type="button" data-step="1" class="grid size-8 shrink-0 place-items-center rounded-full border text-lg font-bold disabled:opacity-30" aria-label="${__('زيادة')} ${esc(o.name)}">+</button></div>`).join('')}</div></fieldset>`;
            const one = g.max === 1, rule = [g.min > 0 ? __('إجباري') : __('اختياري'), one ? __('اختر واحدًا') : g.max ? __('حتى :n').replace(':n', g.max) : __('اختر ما يناسبك')].join(' · ');
            return `<fieldset data-qv-group="${g.id}" class="min-w-0"><legend class="mb-2 flex w-full items-center justify-between gap-2 text-sm font-bold"><span>${esc(g.name)}</span><span class="text-xs font-normal text-slate-500">${rule}</span></legend>
                <div class="grid gap-2">${g.options.map(o => `<label class="qv-opt flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-2 text-sm"><input type="${one ? 'radio' : 'checkbox'}" name="qv${g.id}" value="${o.id}" class="h-4 w-4 shrink-0 accent-current" ${o.default ? 'checked' : ''}><span class="min-w-0 flex-1">${esc(o.name)}</span><span class="shrink-0 text-xs font-semibold tabular-nums">${o.price > 0 ? '+' + money(o.price) + ' ' + CUR : __('مجانًا')}</span></label>`).join('')}</div></fieldset>`;
        }).join('');
        limits();
    }
    function limits() {
        groups().forEach(g => {
            if (g.qty) {
                const box = q(`[data-qv-group="${g.id}"]`), n = selIds(g).length;
                box.querySelectorAll('[data-mo]').forEach(r => { const o = g.options.find(x => x.id === +r.dataset.mo), v = +r.querySelector('output').value;
                    r.querySelector('[data-step="-1"]').disabled = !v; r.querySelector('[data-step="1"]').disabled = !!((g.max && n >= g.max) || (o.max && v >= o.max)); r.toggleAttribute('data-on', v > 0); });
                box.querySelector('[data-qc]').textContent = (g.max ? __('اخترت :n من :max').replace(':max', g.max) : __('اخترت :n')).replace(':n', n);
                return;
            }
            if (g.max === 1 || !g.max) return;
            const box = q(`[data-qv-group="${g.id}"]`), n = box.querySelectorAll('input:checked').length;
            box.querySelectorAll('input').forEach(i => i.disabled = !i.checked && n >= g.max);
        });
    }
    function render() {
        const out = cur.stock !== null && cur.stock <= 0, price = cur.offer ? (cur.price + plus()) * cur.offer.price / cur.price : cur.price + plus();
        q('[data-qv-price]').textContent = money(price);
        q('[data-qv-was]').textContent = cur.offer ? money(cur.price + plus()) : cur.was ? money(cur.was + plus()) : '';
        const st = q('[data-qv-stock]');
        st.textContent = cur.pre ? (out ? __('اكتملت الطلبات المسبقة') : __('طلب مسبق') + (cur.pre.eta_label ? ' · ' + __('الوصول المتوقع :date').replace(':date', cur.pre.eta_label) : '')) : out ? __('نفدت الكمية') : d.stock_status === false ? '' : cur.stock === null ? __('متوفر') : cur.stock === 1 ? __('آخر قطعة') : cur.stock <= 5 ? __('بقي :n فقط').replace(':n', cur.stock) : __('متوفر');
        st.className = 'mt-1 text-sm font-medium ' + (out ? 'text-rose-600' : cur.stock !== null && cur.stock <= 5 ? 'text-amber-600' : 'text-emerald-700 dark:text-emerald-400');
        q('[data-qv-add]').disabled = out;
        q('[data-qv-qty-box]').classList.toggle('hidden', out); q('[data-qv-qty-box]').classList.toggle('flex', !out);
        q('[data-qv-add]').textContent = out ? __('نفدت الكمية') : cur.pre ? __('اطلب مسبقًا') : __('أضف للسلة');
        q('[data-qv-variants]').querySelectorAll('[data-qv-variant]').forEach(b => b.setAttribute('aria-checked', +b.dataset.qvVariant === cur.id ? 'true' : 'false'));
        q('[data-qv-full]').href = d.url + (d.variants.length > 1 ? '?v=' + cur.pid : '');
        if (cur.stock !== null && qty() > cur.stock) q('[data-qv-qty]').value = Math.max(1, cur.stock);
        Proof.update(q('[data-qv-proof]'), price, qty());
    }
    function show(data) {
        d = data; cur = d.variants.find(v => v.id === d.selected) || d.variants[0];
        q('#qvName').textContent = d.name;
        q('[data-qv-brand]').textContent = d.brand || ''; q('[data-qv-brand]').hidden = !d.brand;
        q('[data-qv-desc]').textContent = d.desc || ''; q('[data-qv-desc]').hidden = !d.desc;
        q('[data-qv-variants-box]').hidden = d.variants.length < 2 || !!d.picker;
        // صف لكل خيار (TAS-2872) بالقالب نفسه في صفحة المنتج
        q('[data-qv-picker]').innerHTML = d.picker || '';
        const pk = d.picker && VariantPicker.bind(q('[data-qv-picker] [data-opt-picker]'), d.variants, v => { cur = v; images(); mods(); render(); });
        if (pk) pk.paint(cur);
        q('[data-qv-variants]').innerHTML = d.variants.length < 2 ? '' : d.variants.map(v => { const sw = d.swatches && (d.images[v.id] || [])[0]; return `<button type="button" role="radio" data-qv-variant="${v.id}" aria-checked="false" class="${sw ? 'inline-flex items-center gap-2 !py-1 !ps-1 ' : ''}rounded-xl border px-3 py-1.5 text-sm font-medium transition aria-checked:border-slate-900 aria-checked:bg-slate-900 aria-checked:text-white dark:border-slate-700 dark:aria-checked:border-white dark:aria-checked:bg-white dark:aria-checked:text-slate-900 ${v.stock !== null && v.stock <= 0 ? 'text-slate-400 line-through' : 'border-slate-300'}">${sw ? `<img src="${esc(sw)}" alt="" class="h-8 w-8 rounded-lg bg-white object-contain">` : ''}${esc(v.label)}</button>`; }).join('');
        q('[data-qv-qty]').value = 1;
        q('[data-qv-proof]').innerHTML = d.proof_html || '';
        const rt = q('[data-qv-rating]'); rt.hidden = !d.rating;
        if (d.rating) { rt.href = d.rating.url; q('[data-qv-avg]').textContent = d.rating.avg.toFixed(1); q('[data-qv-count]').textContent = `(${d.rating.count})`; rt.setAttribute('aria-label', __('التقييم :avg من 5، :n تقييم').replace(':avg', d.rating.avg.toFixed(1)).replace(':n', d.rating.count)); }
        q('[data-qv-fav]').dataset.fav = d.pid || ''; q('[data-qv-fav]').hidden = !d.pid || !window.Fav; window.Fav?.paint?.();
        images(); mods(); render();
        q('[data-qv-loading]').classList.add('hidden'); q('[data-qv-body]').classList.remove('hidden'); q('[data-qv-body]').classList.add('grid');
    }
    async function open(pid) {
        q('[data-qv-loading]').classList.remove('hidden'); q('[data-qv-body]').classList.add('hidden'); q('[data-qv-body]').classList.remove('grid');
        // شعار المتجر أثناء التحميل (كما في الانتقال بين الصفحات)، والنص إن لم يوجد المؤشر
        const bl = document.getElementById('brandLoader'), box = bl?.querySelector('.bl-box');
        if (box) { q('[data-qv-loading]').replaceChildren(box.cloneNode(true)); q('[data-qv-loading]').style.setProperty('--bl-c', bl.style.getPropertyValue('--bl-c')); }
        else q('[data-qv-loading]').textContent = __('جارٍ التحميل…');
        dlg.showModal();
        try {
            cache[pid] ??= await fetch(dlg.dataset.quickUrl.replace('__P__', encodeURIComponent(pid)), {headers: {Accept: 'application/json'}}).then(r => { if (!r.ok) throw new Error(); return r.json(); });
            show(cache[pid]);
        } catch { delete cache[pid]; q('[data-qv-loading]').textContent = __('تعذّر تحميل المنتج — حاول مرة أخرى'); }
    }
    document.addEventListener('click', e => { const b = e.target.closest('[data-quick]'); if (b) { e.preventDefault(); open(b.dataset.quick); } });
    q('[data-qv-close]').onclick = () => dlg.close();
    dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
    dlg.addEventListener('click', e => {
        const v = e.target.closest('[data-qv-variant]');
        if (v) { cur = d.variants.find(x => x.id === +v.dataset.qvVariant); images(); mods(); render(); }
        const dot = e.target.closest('[data-qv-dot]');
        if (dot) { const box = q('[data-qv-imgs]'); box.scrollTo({left: -Math.abs(box.clientWidth * +dot.dataset.qvDot) * (getComputedStyle(box).direction === 'rtl' ? 1 : -1), behavior: 'smooth'}); }
    });
    q('[data-qv-imgs]').addEventListener('scroll', e => { const i = Math.round(Math.abs(e.target.scrollLeft) / e.target.clientWidth); q('[data-qv-dots]').querySelectorAll('[data-qv-dot]').forEach((b, n) => { b.classList.toggle('bg-slate-900', n === i); b.classList.toggle('dark:bg-white', n === i); b.classList.toggle('bg-slate-300', n !== i); b.classList.toggle('dark:bg-slate-600', n !== i); }); }, {passive: true});
    q('[data-qv-mods]').addEventListener('click', e => {
        const b = e.target.closest('[data-step]'); if (!b || b.disabled) return;
        const out = b.closest('[data-mo]').querySelector('output'); out.value = Math.max(0, +out.value + +b.dataset.step);
        b.closest('[data-qv-group]')?.classList.remove('is-invalid'); limits(); render();
    });
    q('[data-qv-mods]').addEventListener('change', e => { e.target.closest('[data-qv-group]')?.classList.remove('is-invalid'); limits(); render(); });
    q('[data-qv-minus]').onclick = () => { q('[data-qv-qty]').value = Math.max(1, qty() - 1); render(); };
    q('[data-qv-plus]').onclick = () => { q('[data-qv-qty]').value = cur.stock !== null ? Math.min(cur.stock, qty() + 1) : qty() + 1; render(); };
    q('[data-qv-qty]').addEventListener('input', render);
    // الصورة تفتح المعرض بملء الشاشة، والمشاركة برابط المنتج (TAS-2842)
    q('[data-qv-imgs]').addEventListener('click', e => { const im = e.target.closest('[data-qv-img]'); if (im && d.lightbox) Lightbox.open(d.images[cur.id] || [], +im.dataset.qvImg, d.name); });
    q('[data-qv-share]').onclick = async () => {
        const url = d.url + (d.variants.length > 1 ? '?v=' + cur.pid : '');
        if (navigator.share) { try { await navigator.share({title: d.name, url}); } catch {} return; }
        try { await navigator.clipboard.writeText(url); Cart.toast(__('نُسخ رابط المنتج')); } catch { prompt(__('انسخ الرابط'), url); }
    };
    q('[data-qv-add]').onclick = () => {
        // منتج له نموذج طلب (TAS-2924): يُملأ في صفحة المنتج
        if (d.form) { location.href = d.url + (d.variants.length > 1 ? '?v=' + cur.pid : ''); return; }
        // المجموعات الإجبارية قبل الإضافة
        const miss = groups().find(g => selIds(g).length < g.min);
        if (miss) { const box = q(`[data-qv-group="${miss.id}"]`); box.classList.add('is-invalid'); box.scrollIntoView({block: 'center', behavior: 'smooth'}); Cart.toast(__('اختر «:group».').replace(':group', miss.name)); return; }
        const list = picked(), extra = list.length ? {mods: list.map(p => p.o.id), note: '', label: pickedNames(list).join(__('، ')), plus: plus()} : null;
        if (Cart.add(cur.id, qty(), cur.stock, extra)) dlg.close();
    };
})();
</script>
