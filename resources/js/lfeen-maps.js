// خرائط لفين (TAS-3206): خريطة Google بملء الشاشة لكل فروع المنشآت المنشورة، والعلامات مجمّعة (supercluster)
// فلا يُرسم إلا ما في الإطار مهما كثرت الفروع. البحث والفلاتر في المتصفح، وتُحفظ في الرابط (q، city، type، open، near، p).
import Supercluster from 'supercluster';

const body = document.body;
const $ = s => document.querySelector(s);
const t = s => (window.__ ? window.__(s) : s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const norm = s => String(s ?? '').toLowerCase().normalize('NFKD').replace(/[ً-ٰٟ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').trim();
const lg = () => matchMedia('(min-width: 1024px)').matches;
const isDark = () => document.documentElement.classList.contains('dark');
const PAGE = 40;
// تنبيه عائم صغير (الصفحة لا تحمّل سكربت اللوحة)
const toast = m => {
    const el = Object.assign(document.createElement('div'), { role: 'status', textContent: m, className: 'fixed inset-x-0 top-20 z-50 mx-auto w-fit max-w-[90vw] rounded-full bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white shadow-lg dark:bg-white dark:text-slate-900' });
    document.body.appendChild(el); setTimeout(() => el.remove(), 3500);
};

const ui = {
    q: $('[data-q]'), qClear: $('[data-q-clear]'), city: $('[data-city]'), sector: $('[data-sector]'), open: $('[data-open-now]'), near: $('[data-nearest]'),
    list: $('[data-list]'), scroll: $('[data-scroll]'), more: $('[data-more]'), empty: $('[data-empty]'), count: $('[data-count]'), countPill: $('[data-count-pill]'), listOpen: $('[data-list-open]'), reset: $('[data-reset]'),
    results: $('[data-results-view]'), detail: $('[data-detail]'), panel: $('[data-panel]'), handle: $('[data-sheet-handle]'), card: $('[data-card]'),
};

let D = { brands: [], places: [], tz: 'Asia/Riyadh' };
let shown = [], rendered = 0, me = null, selected = null, mapReady = false;
const state = { q: '', city: '', sector: '', open: false, near: false };

// ===== الوقت في منطقة المنصة: حالة الدوام كما يحسبها الخادم (BranchMenu::openNow) =====
function nowInTz() {
    const p = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: D.tz, weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date()).map(x => [x.type, x.value]));
    return { day: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(p.weekday), time: `${p.hour}:${p.minute}` };
}
function isOpen(pl, now) {
    if (!pl.h) return null;
    const today = pl.h.days.includes(now.day), yesterday = pl.h.days.includes((now.day + 6) % 7);
    return pl.h.periods.some(p => p.from <= p.to ? today && now.time >= p.from && now.time < p.to : (now.time >= p.from ? today : now.time < p.to && yesterday));
}

// ===== المسافة =====
const km = (a, b) => { const r = x => x * Math.PI / 180, d = Math.sin(r(b.lat - a.lat) / 2) ** 2 + Math.cos(r(a.lat)) * Math.cos(r(b.lat)) * Math.sin(r(b.lng - a.lng) / 2) ** 2; return 12742 * Math.asin(Math.sqrt(d)); };
const distText = d => d < 1 ? Math.round(d * 1000) + ' ' + t('م') : d.toFixed(d < 10 ? 1 : 0) + ' ' + t('كم');

// ===== التصفية =====
function apply(fit = true) {
    const now = nowInTz(), words = norm(state.q).split(/\s+/).filter(Boolean);
    shown = D.places.filter(p => {
        p.open = isOpen(p, now);
        if (state.city && p.city !== state.city) return false;
        if (state.sector && p.sector !== state.sector) return false;
        if (state.open && p.open !== true) return false;
        return words.every(w => p.text.includes(w));
    });
    if (me) shown.forEach(p => { p.d = p.lat != null ? km(me, p) : null; });
    shown.sort(me && state.near ? (a, b) => (a.d ?? 1e9) - (b.d ?? 1e9) : (a, b) => a.sort.localeCompare(b.sort, LANG));
    ui.count.textContent = ui.countPill.textContent = `(${shown.length.toLocaleString(LANG === 'ar' ? 'ar-SA-u-nu-latn' : 'en')})`;
    const filtered = state.q || state.city || state.sector || state.open;
    ui.reset.classList.toggle('hidden', !filtered);
    ui.empty.classList.toggle('hidden', shown.length > 0);
    ui.list.innerHTML = ''; rendered = 0; renderMore();
    ui.scroll.scrollTop = 0;
    layer.load(shown);
    if (fit) fitTo(shown);
    syncUrl();
}

function syncUrl() {
    const u = new URL(location.href);
    ['q', 'city', 'type', 'open', 'near', 'p'].forEach(k => u.searchParams.delete(k));
    if (state.q) u.searchParams.set('q', state.q);
    if (state.city) u.searchParams.set('city', state.city);
    if (state.sector) u.searchParams.set('type', state.sector);
    if (state.open) u.searchParams.set('open', '1');
    if (state.near) u.searchParams.set('near', '1');
    if (selected) u.searchParams.set('p', selected.id);
    history.replaceState(null, '', u);
}

// ===== القائمة (تُرسم على دفعات مع التمرير) =====
const logoHtml = (b, size = 'size-11') => `<span class="grid ${size} shrink-0 place-items-center overflow-hidden rounded-xl bg-white text-slate-900 ring-1 ring-slate-200 dark:ring-slate-700">${b.logo ? `<img src="${esc(b.logo)}" alt="" loading="lazy" class="h-full w-full object-contain p-1">` : `<span class="font-bold">${esc(b.name.slice(0, 1))}</span>`}</span>`;
const openHtml = p => p.open === null ? '' : `<span class="inline-flex items-center gap-1 font-semibold ${p.open ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'}"><span class="size-1.5 rounded-full bg-current"></span>${esc(p.open ? t('مفتوح الآن') : t('مغلق الآن'))}</span>`;
const place = p => [p.district, p.city].filter(Boolean).join('، ');

function item(p) {
    const b = D.brands[p.b];
    const li = document.createElement('li');
    li.innerHTML = `<button type="button" class="flex w-full items-start gap-3 rounded-2xl p-2.5 text-start hover:bg-slate-50 aria-selected:bg-slate-100 dark:hover:bg-slate-800 dark:aria-selected:bg-slate-800" data-id="${esc(p.id)}" aria-selected="${selected === p}">
        ${logoHtml(b)}
        <span class="min-w-0 flex-1">
            <span class="block truncate font-bold">${esc(b.name)}</span>
            <span class="block truncate text-sm text-slate-600 dark:text-slate-300">${esc(p.name)}${p.kind ? ` · ${esc(p.kind)}` : ''}</span>
            <span class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-slate-500 dark:text-slate-400">${openHtml(p)}${place(p) ? `<span>${esc(place(p))}</span>` : ''}${p.d != null ? `<span class="font-semibold tabular-nums">${esc(distText(p.d))}</span>` : ''}</span>
        </span>
    </button>`;
    li.firstElementChild.addEventListener('click', () => select(p, { pan: true }));
    li.firstElementChild.addEventListener('mouseenter', () => layer.hover(p, true));
    li.firstElementChild.addEventListener('mouseleave', () => layer.hover(p, false));
    return li;
}
function renderMore() {
    const frag = document.createDocumentFragment();
    shown.slice(rendered, rendered + PAGE).forEach(p => frag.appendChild(item(p)));
    rendered = Math.min(shown.length, rendered + PAGE);
    ui.list.appendChild(frag);
}
new IntersectionObserver(es => es[0].isIntersecting && rendered < shown.length && renderMore(), { root: ui.scroll, rootMargin: '300px' }).observe(ui.more);

// ===== بطاقة الفرع =====
const ICON = {
    dir: '<path d="M21.7 11.3 12.7 2.3a1 1 0 0 0-1.4 0l-9 9a1 1 0 0 0 0 1.4l9 9a1 1 0 0 0 1.4 0l9-9a1 1 0 0 0 0-1.4z"/><path d="M9 14v-3a1 1 0 0 1 1-1h5"/><path d="m13 7 3 3-3 3"/>',
    call: '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
    wa: '<path d="M3 21l1.7-5A9 9 0 1 1 8 19.3z"/><path d="M9 10a.5.5 0 0 0 1 0V9a.5.5 0 0 0-1 0v1a5 5 0 0 0 5 5h1a.5.5 0 0 0 0-1h-1a.5.5 0 0 0 0 1"/>',
    menu: '<path d="M4 4h16v16H4z"/><path d="M8 8h8M8 12h8M8 16h5"/>',
    page: '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
    share: '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/>',
};
const svg = k => `<svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICON[k]}</svg>`;
const action = (href, k, label, ext = false, primary = false) => href ? `<a href="${esc(href)}" ${ext ? 'target="_blank" rel="noopener"' : ''} class="flex flex-col items-center gap-1.5 text-xs font-semibold"><span class="grid size-11 place-items-center rounded-full ${primary ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-100'}">${svg(k)}</span>${esc(label)}</a>` : '';

function showDetail(p) {
    const b = D.brands[p.b];
    const others = D.places.filter(x => x.b === p.b).length;
    ui.detail.innerHTML = `
        <div class="sticky top-0 z-10 flex items-center gap-2 bg-white/95 px-3 py-2 backdrop-blur dark:bg-slate-900/95">
            <button type="button" class="grid size-10 place-items-center rounded-full hover:bg-slate-100 dark:hover:bg-slate-800" data-back aria-label="${esc(t('رجوع إلى النتائج'))}">
                <svg class="h-5 w-5 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            </button>
            <span class="text-sm font-semibold text-slate-500">${esc(t('النتائج'))}</span>
        </div>
        <div class="px-4 pb-5">
            <div class="flex items-start gap-3">
                ${logoHtml(b, 'size-14')}
                <div class="min-w-0">
                    <h2 id="lmName" class="text-xl font-extrabold leading-tight">${esc(b.name)}</h2>
                    <p class="mt-0.5 text-slate-600 dark:text-slate-300">${esc(p.name)}${p.kind ? ` · ${esc(p.kind)}` : ''}</p>
                </div>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">${openHtml(p)}${p.hours ? `<span class="text-slate-500 dark:text-slate-400">${esc(p.hours)}</span>` : ''}${p.d != null ? `<span class="font-semibold tabular-nums text-slate-500">${esc(distText(p.d))}</span>` : ''}</div>
            <div class="mt-4 grid grid-cols-4 gap-2 border-y border-slate-100 py-4 dark:border-slate-800">
                ${action(p.map, 'dir', t('الاتجاهات'), true, true)}${action(p.phone && 'tel:' + p.phone, 'call', t('اتصال'))}${action(p.wa, 'wa', t('واتساب'), true)}${action(p.menu, 'menu', t('المنيو'))}
                <button type="button" class="flex flex-col items-center gap-1.5 text-xs font-semibold" data-share><span class="grid size-11 place-items-center rounded-full bg-slate-100 dark:bg-slate-800">${svg('share')}</span>${esc(t('مشاركة'))}</button>
            </div>
            <ul class="mt-2 divide-y divide-slate-100 text-sm dark:divide-slate-800">
                ${p.address ? `<li class="flex gap-3 py-3"><svg class="mt-0.5 h-5 w-5 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/></svg><span>${esc(p.address)}${p.city && !p.address.includes(p.city) ? '، ' + esc(p.city) : ''}</span></li>` : ''}
                ${p.phone ? `<li class="flex gap-3 py-3"><svg class="mt-0.5 h-5 w-5 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">${ICON.call}</svg><a href="tel:${esc(p.phone)}" dir="ltr" class="hover:underline">${esc(p.phone)}</a></li>` : ''}
                <li class="flex gap-3 py-3"><svg class="mt-0.5 h-5 w-5 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">${ICON.page}</svg><a href="${esc(p.url)}" class="font-semibold hover:underline">${esc(t('صفحة الفرع'))}</a></li>
            </ul>
            ${others > 1 ? `<a href="${esc(b.url)}" class="btn btn-ghost mt-3 w-full">${esc(t('كل فروع :name').replace(':name', b.name))} (${others})</a>` : ''}
        </div>`;
    ui.detail.querySelector('[data-back]').addEventListener('click', () => select(null));
    ui.detail.querySelector('[data-share]').addEventListener('click', async () => {
        const url = new URL(location.href); url.searchParams.set('p', p.id);
        try { if (navigator.share) await navigator.share({ title: `${b.name} — ${p.name}`, url: url.href }); else { await navigator.clipboard.writeText(url.href); toast(t('نُسخ الرابط')); } } catch { /* أُلغيت المشاركة */ }
    });
}

// بطاقة عائمة للمتجر المختار من الخريطة على الجوال، بدل رفع الدرج فوق الخريطة
function showCard(p) {
    const b = D.brands[p.b];
    ui.card.innerHTML = `
        <button type="button" class="absolute end-2 top-2 grid size-9 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-white" data-card-close aria-label="${esc(t('إغلاق'))}">✕</button>
        <div class="flex items-start gap-3 pe-8">
            ${logoHtml(b, 'size-12')}
            <div class="min-w-0">
                <h2 id="lmCardName" class="truncate text-lg font-extrabold leading-tight">${esc(b.name)}</h2>
                <p class="truncate text-sm text-slate-600 dark:text-slate-300">${esc(p.name)}${p.kind ? ` · ${esc(p.kind)}` : ''}</p>
                <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs">${openHtml(p)}${p.d != null ? `<span class="font-semibold tabular-nums text-slate-500">${esc(distText(p.d))}</span>` : ''}</div>
            </div>
        </div>
        <div class="mt-3 grid grid-cols-5 gap-1">
            ${action(p.map, 'dir', t('الاتجاهات'), true, true)}${action(p.phone && 'tel:' + p.phone, 'call', t('اتصال'))}${action(p.wa, 'wa', t('واتساب'), true)}${action(p.menu, 'menu', t('المنيو'))}
            <button type="button" class="flex flex-col items-center gap-1.5 text-xs font-semibold" data-card-more><span class="grid size-11 place-items-center rounded-full bg-slate-100 dark:bg-slate-800">${svg('page')}</span>${esc(t('التفاصيل'))}</button>
        </div>`;
    ui.card.querySelector('[data-card-close]').addEventListener('click', () => select(null));
    ui.card.querySelector('[data-card-more]').addEventListener('click', () => select(p));
    ui.card.classList.remove('hidden');
    document.body.style.setProperty('--card-h', ui.card.offsetHeight + 12 + 'px');
    ui.card.focus({ preventScroll: true });
}
function hideCard() {
    ui.card.classList.add('hidden'); ui.card.innerHTML = '';
    document.body.style.removeProperty('--card-h');
}

function select(p, { pan = false, from = null } = {}) {
    selected = p;
    const card = !!p && from === 'map' && !lg();
    if (!card) hideCard();
    // على الجوال تبقى الخريطة وحدها حتى يبحث الزائر أو يصفّي، فتظهر النتائج في الدرج
    if (!p && ui.panel.dataset.sheet === 'none' && !lg() && filtering()) setSheet('peek');
    ui.list.querySelectorAll('[data-id]').forEach(el => el.setAttribute('aria-selected', p && el.dataset.id === p.id ? 'true' : 'false'));
    layer.setActive(p);
    ui.results.classList.toggle('hidden', !!p); ui.results.classList.toggle('flex', !p);
    ui.detail.classList.toggle('hidden', !p); ui.detail.classList.toggle('flex', !!p);
    if (p) {
        showDetail(p);
        ui.detail.scrollTop = 0;
        if (card) { setSheet('none'); showCard(p); } else {
            if (!lg()) setSheet('half');
            ui.detail.focus({ preventScroll: true });
        }
        if (pan && mapReady && p.lat != null) {
            map.view(p, Math.max(map.zoom(), 16));
            // على الجوال: الفرع فوق الدرج لا خلفه
            if (!lg()) map.panBy(0, innerHeight * 0.22);
        }
    }
    syncUrl();
}

// ===== الدرج السفلي على الجوال =====
const SHEETS = ['peek', 'half', 'full'];
const filtering = () => !!(state.q || state.city || state.sector || state.open);
function setSheet(s) { ui.panel.dataset.sheet = s; ui.handle.setAttribute('aria-expanded', s === 'peek' ? 'false' : 'true'); }
ui.handle.addEventListener('click', () => setSheet(SHEETS[(SHEETS.indexOf(ui.panel.dataset.sheet) + 1) % 3]));
ui.listOpen.addEventListener('click', () => setSheet('half'));
(() => {
    let y0 = null, h0 = 0;
    ui.handle.addEventListener('pointerdown', e => { y0 = e.clientY; h0 = ui.panel.offsetHeight; ui.panel.classList.add('is-dragging'); ui.handle.setPointerCapture(e.pointerId); });
    ui.handle.addEventListener('pointermove', e => { if (y0 !== null) ui.panel.style.height = Math.max(40, h0 + y0 - e.clientY) + 'px'; });
    ui.handle.addEventListener('pointerup', e => {
        if (y0 === null) return;
        const moved = Math.abs(e.clientY - y0), h = ui.panel.offsetHeight, vh = innerHeight;
        ui.panel.classList.remove('is-dragging'); ui.panel.style.height = ''; y0 = null;
        if (moved > 8) { e.preventDefault(); setSheet(h < vh * 0.12 ? 'none' : h < vh * 0.32 ? 'peek' : h < vh * 0.72 ? 'half' : 'full'); ui.handle.dataset.dragged = '1'; setTimeout(() => delete ui.handle.dataset.dragged, 50); }
    });
    ui.handle.addEventListener('click', e => { if (ui.handle.dataset.dragged) e.stopImmediatePropagation(); }, true);
})();
ui.q.addEventListener('focus', () => !lg() && ['none', 'peek'].includes(ui.panel.dataset.sheet) && setSheet('half'));

// ===== الفلاتر =====
let qTimer;
ui.q.addEventListener('input', () => {
    ui.qClear.classList.toggle('hidden', !ui.q.value); ui.qClear.classList.toggle('grid', !!ui.q.value);
    clearTimeout(qTimer); qTimer = setTimeout(() => { state.q = ui.q.value.trim(); select(null); apply(); }, 150);
});
ui.q.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); ui.q.blur(); } });
ui.qClear.addEventListener('click', () => { ui.q.value = ''; ui.q.dispatchEvent(new Event('input')); ui.q.focus(); });
ui.city.addEventListener('change', () => { state.city = ui.city.value; ui.city.setAttribute('aria-pressed', state.city ? 'true' : 'false'); select(null); apply(); });
ui.sector.addEventListener('change', () => { state.sector = ui.sector.value; ui.sector.setAttribute('aria-pressed', state.sector ? 'true' : 'false'); select(null); apply(); });
ui.open.addEventListener('click', () => { state.open = !state.open; ui.open.setAttribute('aria-pressed', String(state.open)); select(null); apply(); });
ui.reset.addEventListener('click', () => {
    Object.assign(state, { q: '', city: '', sector: '', open: false });
    ui.q.value = ''; ui.city.value = ''; ui.sector.value = '';
    [ui.city, ui.sector, ui.open].forEach(el => el.setAttribute('aria-pressed', 'false'));
    ui.qClear.classList.add('hidden'); select(null); apply();
});

// الأقرب إليّ: يطلب الموقع، ويرتب النتائج بالمسافة، ويقرّب الخريطة إلى أقرب الفروع
function locate(then) {
    if (!navigator.geolocation) return toast(t('المتصفح لا يدعم تحديد الموقع'));
    navigator.geolocation.getCurrentPosition(pos => {
        me = { lat: pos.coords.latitude, lng: pos.coords.longitude };
        layer.render();
        then();
    }, () => toast(t('تعذّر تحديد موقعك — اسمح للمتصفح بالوصول إلى الموقع')), { enableHighAccuracy: true, timeout: 10000, maximumAge: 300000 });
}
ui.near.addEventListener('click', () => {
    if (state.near) { state.near = false; ui.near.setAttribute('aria-pressed', 'false'); apply(false); return; }
    locate(() => {
        state.near = true; ui.near.setAttribute('aria-pressed', 'true'); apply(false);
        if (!lg() && ui.panel.dataset.sheet === 'none' && !selected) setSheet('peek');
        fitTo([me, ...shown.filter(p => p.lat != null).slice(0, 5)]);
    });
});
$('[data-locate]').addEventListener('click', () => locate(() => { apply(false); if (mapReady) map.view(me, Math.max(map.zoom(), 14)); }));

// الوضع الداكن: يُحفظ، وتتبعه ألوان الخريطة
document.querySelectorAll('[data-theme-toggle]').forEach(b => b.addEventListener('click', () => {
    const dark = document.documentElement.classList.toggle('dark');
    localStorage.theme = dark ? 'dark' : 'light';
    if (mapReady) map.dark(dark);
}));
document.addEventListener('keydown', e => { if (e.key === 'Escape' && selected) select(null); });

// ===== الخريطة: Google حين يُضبط مفتاح المنصة، وإلا Leaflet مع OpenStreetMap =====
const LIGHT = [{ featureType: 'poi.business', stylers: [{ visibility: 'off' }] }, { featureType: 'poi', elementType: 'labels.icon', stylers: [{ visibility: 'off' }] }];
const DARK = [
    { elementType: 'geometry', stylers: [{ color: '#1e293b' }] }, { elementType: 'labels.text.fill', stylers: [{ color: '#cbd5e1' }] }, { elementType: 'labels.text.stroke', stylers: [{ color: '#0f172a' }] },
    { featureType: 'road', elementType: 'geometry', stylers: [{ color: '#334155' }] }, { featureType: 'road.highway', elementType: 'geometry', stylers: [{ color: '#475569' }] },
    { featureType: 'water', elementType: 'geometry', stylers: [{ color: '#0b1220' }] }, { featureType: 'poi', stylers: [{ visibility: 'off' }] }, { featureType: 'transit', stylers: [{ visibility: 'off' }] },
];

function fitTo(points) {
    const pts = points.filter(p => p && p.lat != null);
    if (!mapReady || !pts.length) return;
    if (pts.length === 1) return map.view(pts[0], 15);
    const side = lg() ? 430 : 50, edge = lg() ? 40 : 50, top = lg() ? 60 : 140, bottom = lg() ? 40 : 180;
    map.fit(pts, LANG === 'ar' ? { top, bottom, left: edge, right: side } : { top, bottom, left: side, right: edge });
}

// المحرّكان بواجهة واحدة: تحميل، ورسم عناصر HTML في مواضعها، والإطار، والتكبير، والتحريك
function googleEngine(key) {
    let m, ov;
    return {
        load: () => new Promise((resolve, reject) => {
            window.lfeenMapsInit = resolve;
            const s = Object.assign(document.createElement('script'), { async: true, onerror: reject, src: 'https://maps.googleapis.com/maps/api/js?' + new URLSearchParams({ key, callback: 'lfeenMapsInit', language: LANG, region: 'SA', loading: 'async' }) });
            document.head.appendChild(s);
        }),
        init(el) {
            const g = google.maps;
            m = new g.Map(el, {
                center: { lat: 24.2, lng: 45.1 }, zoom: 5, minZoom: 3, styles: isDark() ? DARK : LIGHT, keyboardShortcuts: false, clickableIcons: false, gestureHandling: 'greedy',
                mapTypeControl: false, streetViewControl: false, fullscreenControl: false, zoomControl: lg(), zoomControlOptions: { position: g.ControlPosition[LANG === 'ar' ? 'LEFT_BOTTOM' : 'RIGHT_BOTTOM'] },
            });
            class Overlay extends g.OverlayView {
                nodes = [];
                onAdd() { this.root = document.createElement('div'); this.getPanes().overlayMouseTarget.appendChild(this.root); }
                onRemove() { this.root.remove(); }
                draw() {
                    const pr = this.getProjection(); if (!pr) return;
                    this.nodes.forEach(([el, ll]) => { const pt = pr.fromLatLngToDivPixel(ll); el.style.left = pt.x + 'px'; el.style.top = pt.y + 'px'; });
                }
            }
            ov = new Overlay(); ov.setMap(m);
        },
        draw(nodes) {
            if (!ov.root) return;
            ov.root.replaceChildren(...nodes.map(n => n.el));
            ov.nodes = nodes.map(n => [n.el, new google.maps.LatLng(n.lat, n.lng)]); ov.draw();
        },
        bbox() { const b = m.getBounds(); if (!b) return null; const sw = b.getSouthWest(), ne = b.getNorthEast(); return [sw.lng(), sw.lat(), ne.lng(), ne.lat()]; },
        zoom: () => m.getZoom(),
        view(p, z) { m.setZoom(z); m.setCenter({ lat: p.lat, lng: p.lng }); },
        panBy: (x, y) => m.panBy(x, y),
        fit(pts, pad) { const b = new google.maps.LatLngBounds(); pts.forEach(p => b.extend({ lat: p.lat, lng: p.lng })); m.fitBounds(b, pad); },
        onIdle: fn => m.addListener('idle', fn),
        onClick: fn => m.addListener('click', fn),
        dark: on => m.setOptions({ styles: on ? DARK : LIGHT }),
    };
}
function leafletEngine() {
    let L, m, group;
    return {
        async load() { [{ default: L }] = await Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]); },
        init(el) {
            el.replaceChildren();
            m = L.map(el, { zoomControl: false, minZoom: 3, worldCopyJump: true }).setView([24.2, 45.1], 5);
            if (lg()) L.control.zoom({ position: LANG === 'ar' ? 'bottomleft' : 'bottomright' }).addTo(m);
            m.attributionControl.setPrefix(false).setPosition(LANG === 'ar' ? 'bottomleft' : 'bottomright');
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(m);
            group = L.layerGroup().addTo(m);
        },
        draw(nodes) {
            group.clearLayers();
            nodes.forEach(n => L.marker([n.lat, n.lng], { icon: L.divIcon({ html: n.el, className: 'lm-icon', iconSize: null }), keyboard: false, zIndexOffset: n.z || 0 }).addTo(group));
        },
        bbox() { const b = m.getBounds(); return [b.getWest(), b.getSouth(), b.getEast(), b.getNorth()]; },
        zoom: () => m.getZoom(),
        view: (p, z) => m.setView([p.lat, p.lng], z, { animate: false }),
        panBy: (x, y) => m.panBy([x, y], { animate: false }),
        fit: (pts, pad) => m.fitBounds(pts.map(p => [p.lat, p.lng]), { paddingTopLeft: [pad.left, pad.top], paddingBottomRight: [pad.right, pad.bottom], maxZoom: 16 }),
        onIdle: fn => m.on('moveend', fn),
        onClick: fn => m.on('click', fn),
        dark() { /* ألوان البلاط بالـ CSS (.dark .leaflet-tile-pane) */ },
    };
}

// طبقة العلامات: تجميع بـ supercluster، ويُعاد الرسم عند كل توقف للخريطة، فلا يوجد في الصفحة إلا ما يظهر
const layer = {
    index: null, active: null, byId: new Map(), meEl: null,
    load(places) {
        this.index = new Supercluster({ radius: 60, maxZoom: 15 });
        this.index.load(places.filter(p => p.lat != null).map(p => ({ type: 'Feature', geometry: { type: 'Point', coordinates: [p.lng, p.lat] }, properties: { p } })));
        this.render();
    },
    render() {
        const box = this.index && mapReady && map.bbox();
        if (!box) return;
        const z = Math.round(map.zoom()), pad = 0.2;
        const feats = this.index.getClusters([Math.max(-180, box[0] - pad), Math.max(-85, box[1] - pad), Math.min(180, box[2] + pad), Math.min(85, box[3] + pad)], z);
        const label = z >= 13 || feats.length <= 25, nodes = [];
        this.byId.clear();
        feats.forEach(f => {
            const [lng, lat] = f.geometry.coordinates, el = document.createElement('button');
            el.type = 'button';
            if (f.properties.cluster) {
                const n = f.properties.point_count, size = n < 10 ? 36 : n < 100 ? 44 : 54;
                el.className = 'lm-cluster'; el.style.width = el.style.height = size + 'px';
                el.textContent = n >= 1000 ? Math.round(n / 100) / 10 + 'k' : n;
                el.setAttribute('aria-label', t(':count فرعًا هنا — تكبير').replace(':count', n));
                el.addEventListener('click', e => { e.stopPropagation(); map.view({ lat, lng }, Math.min(this.index.getClusterExpansionZoom(f.properties.cluster_id), 18)); });
            } else {
                const p = f.properties.p, br = D.brands[p.b];
                el.className = 'lm-pin' + (label ? ' has-label' : '') + (p.open === false ? ' is-closed' : '') + (this.active === p ? ' is-active' : '');
                el.setAttribute('aria-label', `${br.name} — ${p.name}`);
                el.innerHTML = `<span class="lm-pin__logo">${br.logo ? `<img src="${esc(br.logo)}" alt="">` : esc(br.name.slice(0, 1))}</span><span class="lm-pin__name">${esc(br.name)}</span>`;
                el.addEventListener('click', e => { e.stopPropagation(); select(p, { from: 'map' }); });
                this.byId.set(p.id, el);
            }
            nodes.push({ el, lat, lng, z: this.active === f.properties.p ? 1000 : 0 });
        });
        if (me) { this.meEl ??= Object.assign(document.createElement('div'), { className: 'lm-me' }); nodes.push({ el: this.meEl, lat: me.lat, lng: me.lng, z: 500 }); }
        map.draw(nodes);
    },
    setActive(p) {
        this.active = p;
        this.byId.forEach((el, id) => el.classList.toggle('is-active', !!p && id === p.id));
        if (p && p.lat != null && !this.byId.has(p.id)) this.render();
    },
    hover(p, on) { this.byId.get(p.id)?.classList.toggle('is-active', on || this.active === p); },
};

const map = body.dataset.key ? googleEngine(body.dataset.key) : leafletEngine();
map.load().then(() => {
    map.init($('#lmMap'));
    map.onIdle(() => layer.render());
    map.onClick(() => selected && select(null));
    mapReady = true;
    if (!started) return;
    layer.load(shown);
    if (selected?.lat != null) map.view(selected, 16); else fitTo(state.near && me ? [me, ...shown.filter(p => p.lat != null).slice(0, 5)] : shown);
}).catch(() => { $('#lmMap').innerHTML = `<div class="grid h-full place-items-center p-6 text-center text-sm text-slate-500 lg:ps-[27rem]">${esc(t('الخريطة غير متاحة الآن، والمتاجر في القائمة.'))}</div>`; });

// ===== البداية: البيانات، ثم حالة الرابط، ثم الخريطة =====
let started = false;
function start() {
    started = true;
    const u = new URL(location.href).searchParams;
    state.q = u.get('q') ?? ''; ui.q.value = state.q; if (state.q) { ui.qClear.classList.remove('hidden'); ui.qClear.classList.add('grid'); }
    if (u.get('city') && [...ui.city.options].some(o => o.value === u.get('city'))) { state.city = ui.city.value = u.get('city'); ui.city.setAttribute('aria-pressed', 'true'); }
    if (u.get('type') && [...ui.sector.options].some(o => o.value === u.get('type'))) { state.sector = ui.sector.value = u.get('type'); ui.sector.setAttribute('aria-pressed', 'true'); }
    if (u.get('open') === '1') { state.open = true; ui.open.setAttribute('aria-pressed', 'true'); }
    const pick = u.get('p') && D.places.find(p => p.id === u.get('p'));
    apply(!pick);
    if (pick) select(pick, { pan: true }); else if (!lg() && filtering()) setSheet('peek');
    if (u.get('near') === '1') ui.near.click();
}

fetch(`${body.dataset.places}?l=${LANG}`, { headers: { Accept: 'application/json' } }).then(r => r.json()).then(data => {
    D = data;
    D.places.forEach(p => {
        const b = D.brands[p.b];
        p.text = norm([b.name, b.slug, p.name, p.kind, p.district, p.city, p.address].filter(Boolean).join(' '));
        p.sort = `${b.name} ${p.name}`;
    });
    start();
}).catch(() => toast(t('تعذّر تحميل المتاجر، حدّث الصفحة.')));
