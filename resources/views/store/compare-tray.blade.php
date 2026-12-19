{{-- شريط المقارنة و«شوهدت مؤخرًا» (TAS-2936). المقارنة على جهاز العميل: {g: قسم المقارنة، items: [{pid, name, img}]} حتى 4 من القسم نفسه.
     مربعات [data-cmp=<معرّف المنتج>] في البطاقة وصفحة المنتج تضيف وتزيل، والشريط يظهر أسفل الشاشة فوق شريط التنقل وشريط الشراء --}}
@php $cmpPage = request()->routeIs('store.compare'); @endphp
@if ($compare && ! $cmpPage)
    <div class="h-[var(--cmp-h,0px)]" data-cmp-spacer hidden></div>
    <div class="cmp-tray fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white/95 shadow-[0_-8px_30px_-12px_rgb(15_23_42/.25)] backdrop-blur dark:border-slate-800 dark:bg-slate-900/95" role="region" aria-label="{{ __('المقارنة') }}" data-cmp-tray hidden>
        <div class="mx-auto hidden max-w-7xl flex-wrap items-center gap-x-3 gap-y-1 border-b border-slate-200 px-4 py-2 text-sm dark:border-slate-800" data-cmp-pending role="alert">
            <span class="min-w-0 flex-1">{{ __('المقارنة لمنتجات القسم نفسه. هذا المنتج من قسم آخر.') }}</span>
            <button type="button" class="font-semibold underline" data-cmp-new>{{ __('ابدأ مقارنة جديدة به') }}</button>
            <button type="button" class="text-slate-500 underline" data-cmp-cancel>{{ __('إلغاء') }}</button>
        </div>
        <div class="mx-auto flex max-w-7xl items-center gap-2 px-3 py-2.5 sm:gap-3 sm:px-4">
            <span class="hidden shrink-0 items-center gap-2 text-sm font-bold md:inline-flex">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 4v16M17 4v16M3 8h8M13 16h8"/></svg>{{ __('المقارنة') }}
            </span>
            <ul class="flex min-w-0 flex-1 items-center gap-3 overflow-x-auto px-1 py-1.5 [scrollbar-width:none] lg:gap-2" data-cmp-items></ul>
            <button type="button" class="shrink-0 text-xs text-slate-500 underline hover:text-slate-900 dark:hover:text-white" data-cmp-clear>{{ __('مسح') }}</button>
            <a href="#" class="btn btn-primary shrink-0 !px-3 !py-2 text-sm sm:!px-5" data-cmp-go></a>
        </div>
    </div>
@endif
@if ($recentOn ?? false)
    <template data-viewed-tpl><section class="mt-10" data-viewed>
        <div class="mb-4 flex items-end justify-between gap-3"><h2 class="store-h text-xl font-bold">{{ __('شوهدت مؤخرًا') }}</h2><button type="button" class="text-sm font-medium text-slate-500 hover:underline" data-viewed-clear>{{ __('مسح السجل') }}</button></div>
        <div class="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2 sm:mx-0 sm:grid sm:grid-cols-3 sm:overflow-visible sm:px-0 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6" data-viewed-list></div>
    </section></template>
@endif
<style>
    body.cmp-open :is(#storeToast, .store-wa-float) { translate: 0 calc(-1 * var(--cmp-h, 0px)); }
    body.cmp-open .rate-float.is-on { translate: 0 calc(-1 * var(--cmp-h, 0px)); }
    @media (max-width: 1023.98px) {
        body:has(> [data-bnav]) .cmp-tray { bottom: var(--bnav-h); }
        body:has(main [data-bottom-bar]) .cmp-tray { bottom: calc(var(--bnav-h, 0px) + var(--bb-gap, 0px) + var(--buybar-h, 4.5rem)); }
    }
</style>
<script>
@if ($compare)
    window.Compare = (() => {
        const KEY = 'store.cmp.' + @json($store->slug), MAX = {{ \App\Services\StoreCompare::MAX }}, URL = @json(\App\Support\StoreDomain::route('store.compare', $store->slug));
        const read = () => { try { const v = JSON.parse(localStorage.getItem(KEY) || 'null'); return v && Array.isArray(v.items) ? v : {g: null, items: []}; } catch { return {g: null, items: []}; } };
        const tray = document.querySelector('[data-cmp-tray]'), spacer = document.querySelector('[data-cmp-spacer]');
        let st = read(), pending = null;
        const ids = () => st.items.map(i => i.pid);
        const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; };
        function save() { if (!st.items.length) st.g = null; try { localStorage.setItem(KEY, JSON.stringify(st)); } catch {} paint(); }
        function paint() {
            const on = ids();
            document.querySelectorAll('input[data-cmp]').forEach(c => { c.checked = on.includes(c.dataset.cmp); });
            if (!tray) return;
            const n = st.items.length, list = tray.querySelector('[data-cmp-items]');
            list.replaceChildren(...st.items.map(i => {
                // على الجوال مصغرة بزر إزالة صغير على زاويتها، وعلى الشاشات الواسعة حبة فيها الاسم
                const li = el('li', 'relative flex shrink-0 items-center gap-2 rounded-full text-sm lg:border lg:border-slate-200 lg:py-1 lg:pe-1.5 lg:ps-1 dark:lg:border-slate-700');
                const pic = el('span', 'grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-full bg-white text-xs font-bold text-slate-400 ring-1 ring-slate-200 lg:h-8 lg:w-8 lg:ring-0 dark:bg-slate-800 dark:ring-slate-700');
                if (i.img) { const im = el('img', 'h-full w-full object-contain'); im.src = i.img; im.alt = ''; pic.append(im); } else pic.textContent = (i.name || '?').trim().charAt(0);
                const x = el('button', 'absolute -end-1 -top-1 grid h-5 w-5 place-items-center rounded-full bg-slate-900 text-xs text-white lg:static lg:h-6 lg:w-6 lg:bg-transparent lg:text-sm lg:text-slate-400 lg:hover:bg-slate-100 lg:hover:text-slate-900 dark:bg-white dark:text-slate-900 dark:lg:bg-transparent dark:lg:text-slate-400 dark:lg:hover:bg-slate-800 dark:lg:hover:text-white', '×');
                x.type = 'button'; x.dataset.cmpX = i.pid; x.setAttribute('aria-label', __('إزالة') + ' ' + i.name);
                li.append(pic, el('span', 'hidden max-w-[9rem] truncate lg:inline', i.name), x);
                li.title = i.name;
                return li;
            }), ...(n < MAX ? [el('li', 'shrink-0 rounded-full border border-dashed border-slate-300 px-3 py-1.5 text-xs text-slate-500 max-sm:hidden dark:border-slate-700', n < 2 ? __('أضف منتجًا آخر من القسم نفسه') : __('يمكنك إضافة المزيد حتى 4'))] : []));
            const go = tray.querySelector('[data-cmp-go]');
            go.textContent = __('قارن الآن') + ' (' + n + ')';
            go.href = URL + '?ids=' + on.join(',');
            go.classList.toggle('opacity-40', n < 2); go.classList.toggle('pointer-events-none', n < 2);
            go.setAttribute('aria-disabled', n < 2 ? 'true' : 'false');
            tray.querySelector('[data-cmp-pending]').classList.toggle('hidden', !pending);
            tray.querySelector('[data-cmp-pending]').classList.toggle('flex', !!pending);
            tray.hidden = !n && !pending;
            spacer.hidden = tray.hidden;
            document.body.classList.toggle('cmp-open', !tray.hidden);
            document.documentElement.style.setProperty('--cmp-h', tray.hidden ? '0px' : tray.offsetHeight + 'px');
        }
        function remove(pid) { st.items = st.items.filter(i => i.pid !== pid); save(); }
        function toggle(box) {
            const item = {pid: box.dataset.cmp, name: box.dataset.cmpName || '', img: box.dataset.cmpImg || ''}, g = box.dataset.cmpG;
            if (!box.checked) return remove(item.pid);
            if (st.items.length && st.g !== g) { box.checked = false; pending = {item, g}; return paint(); }
            if (st.items.length >= MAX) { box.checked = false; return Cart.toast(__('يمكنك مقارنة 4 منتجات على الأكثر')); }
            pending = null; st.g = g; st.items.push(item); save();
        }
        document.addEventListener('change', e => { const b = e.target.closest('input[data-cmp]'); if (b) toggle(b); });
        document.addEventListener('click', e => {
            const x = e.target.closest('[data-cmp-x]');
            if (x) return remove(x.dataset.cmpX);
            if (e.target.closest('[data-cmp-clear]')) { st = {g: null, items: []}; pending = null; return save(); }
            if (e.target.closest('[data-cmp-new]') && pending) { st = {g: pending.g, items: [pending.item]}; pending = null; return save(); }
            if (e.target.closest('[data-cmp-cancel]')) { pending = null; return paint(); }
        });
        addEventListener('storage', e => { if (e.key === KEY) { st = read(); paint(); } });
        addEventListener('resize', () => tray && !tray.hidden && document.documentElement.style.setProperty('--cmp-h', tray.offsetHeight + 'px'));
        paint();
        return {ids, remove, paint, clear: () => { st = {g: null, items: []}; save(); }, adopt: (items, g) => { st = {g, items: items.slice(0, MAX)}; save(); }};
    })();
@endif
@if ($recentOn ?? false)
    // «شوهدت مؤخرًا» (TAS-2936): صفحة المنتج تسجّل المنتج أولًا في القائمة (حتى 20)، والصف يظهر في صفحة المنتج والرئيسية حين يكون فيه منتج آخر
    (() => {
        const KEY = 'store.viewed.' + @json($store->slug), URL = @json(\App\Support\StoreDomain::route('store.recent', $store->slug));
        const read = () => { try { const v = JSON.parse(localStorage.getItem(KEY) || '[]'); return Array.isArray(v) ? v : []; } catch { return []; } };
        const at = document.querySelector('[data-viewed-at]');
        const cur = at?.dataset.viewedAt || '';
        let ids = read().filter(x => x !== cur);
        if (cur) { try { localStorage.setItem(KEY, JSON.stringify([cur, ...ids].slice(0, 20))); } catch {} }
        if (!at || !ids.length) return;
        fetch(URL + '?ids=' + ids.join(',') + (cur ? '&skip=' + cur : ''), {headers: {Accept: 'text/html'}}).then(r => r.ok ? r.text() : '').then(html => {
            if (!html.trim()) return;
            const sec = document.querySelector('[data-viewed-tpl]').content.firstElementChild.cloneNode(true);
            sec.querySelector('[data-viewed-list]').innerHTML = html;
            at.replaceWith(sec);
            sec.querySelector('[data-viewed-clear]').addEventListener('click', () => { try { localStorage.setItem(KEY, JSON.stringify(cur ? [cur] : [])); } catch {} sec.remove(); });
            window.Fav?.paint(); window.Notify?.paint?.(); window.Compare?.paint(); document.dispatchEvent(new CustomEvent('store:cards'));
        }).catch(() => {});
    })();
@endif
</script>
