// البحث في الخريطة و«موقعي» (TAS-3047)، ومحدد موقع بدبوس: [data-place-picker] فيه [data-pp-map] و[data-pp-lat|lng] وشريط البحث (partials/map-search).
// يُستخدم لنقطة الاستلام في المنيو ونافذة الفرع، وشريط البحث نفسه في محرر مناطق التوصيل. Leaflet يُحمَّل عند ظهور الخريطة فقط.
import { parseNational } from './national-address.js';

const t = (s) => (window.__ ? window.__(s) : s);
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
export const RIYADH = [24.7136, 46.6753];

// رابط Google Maps الكامل يُقرأ هنا (!3d!4d ثم @ ثم q=)، والمختصر (maps.app.goo.gl) يفتحه الخادم (BUG-3296)
const LINK = /^https?:\/\/(maps\.app\.goo\.gl|goo\.gl|g\.co|(www\.|maps\.)?google\.[a-z.]+)\//i;
function linkCoords(u) {
    const s = decodeURIComponent(u);
    for (const re of [/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/, /@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/, /[?&](?:q|ll|query|destination|center)=(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/]) {
        const m = s.match(re);
        if (m) return { lat: +m[1], lng: +m[2] };
    }
    return null;
}
async function fromLink(u) {
    const c = linkCoords(u);
    if (c) return [{ name: t('الموقع من الرابط'), ...c }];
    const r = await fetch('/maps/link?' + new URLSearchParams({ u }), { headers: { Accept: 'application/json' } });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(j.message || 'link');
    return j.lat !== undefined ? [{ name: t('الموقع من الرابط'), lat: +j.lat, lng: +j.lng }] : geoSearch(j.name);
}

// أماكن Google حين يكون للمنصة مفتاح خرائط (meta maps-key)، وتُحمَّل المكتبة عند أول بحث فقط
export const KEY = document.querySelector('meta[name=maps-key]')?.content || null;
let gReady = null, gOff = !KEY;
export const gLoad = () => gReady ??= new Promise((resolve, reject) => {
    window.mapSearchInit = resolve;
    const s = document.createElement('script');
    s.src = 'https://maps.googleapis.com/maps/api/js?' + new URLSearchParams({ key: KEY, callback: 'mapSearchInit', language: document.documentElement.lang || 'ar', region: 'SA', loading: 'async', libraries: 'places' });
    s.async = true; s.onerror = () => { gReady = null; reject(new Error('maps')); };
    document.head.appendChild(s);
});
async function places(q, near) {
    await gLoad();
    const P = google.maps.places?.AutocompleteSuggestion;
    if (!P) throw new Error('places');
    const { suggestions } = await P.fetchAutocompleteSuggestions({ input: q, includedRegionCodes: ['sa'], language: document.documentElement.lang || 'ar', region: 'sa',
        ...(near ? { locationBias: { lat: near.lat, lng: near.lng } } : {}) });
    return suggestions.filter((x) => x.placePrediction).slice(0, 6).map(({ placePrediction: pp }) => ({
        name: [pp.mainText?.text || pp.text.text, pp.secondaryText?.text].filter(Boolean).join('، '),
        loc: async () => { const pl = pp.toPlace(); await pl.fetchFields({ fields: ['location'] }); return { lat: pl.location.lat(), lng: pl.location.lng() }; },
    }));
}

// «24.71, 46.67» ورابط Google Maps يُقبلان مباشرة، ثم أماكن Google إن توفّر المفتاح، وإلا OpenStreetMap (Nominatim) داخل السعودية أولًا
export async function geoSearch(q, near = null) {
    if (LINK.test(q)) return fromLink(q);
    const m = q.match(/(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/);
    if (m) return [{ name: `${m[1]}, ${m[2]}`, lat: +m[1], lng: +m[2] }];
    if (!gOff) {
        try {
            const hits = await places(q, near);
            if (hits.length) return hits;
        } catch { gOff = true; } // Places غير مفعّلة للمفتاح أو مرفوضة: البديل المفتوح
    }
    const lang = document.documentElement.lang || 'ar';
    const url = (cc, v) => `https://nominatim.openstreetmap.org/search?format=jsonv2&limit=5&accept-language=${lang}${cc}&q=${encodeURIComponent(v)}`;
    // «حي الملقا» لا تطابق في OpenStreetMap: تُحذف كلمة «حي»، ثم يُجرَّب بلا آخر كلمة، ثم خارج السعودية
    const clean = q.replace(/(^|\s)(حي|district)(?=\s)/gi, ' ').replace(/\s+/g, ' ').trim();
    const tries = [[clean, '&countrycodes=sa'], [clean.split(' ').slice(0, -1).join(' '), '&countrycodes=sa'], [clean, '']].filter(([v]) => v.length > 1);
    let hits = [];
    for (const [v, cc] of tries) {
        hits = await (await fetch(url(cc, v))).json();
        if (hits.length) break;
    }
    return hits.map((h) => ({ name: h.display_name, lat: +h.lat, lng: +h.lon }));
}

// حقول العنوان الوطني لموقع على الخريطة (نافذة العنوان في «طلب جديد»، TAS-3956): Google إن توفّر المفتاح وإلا OpenStreetMap،
// (بالعربية كما في الكاشير، لأن العنوان يُطبع في الفاتورة وبوليصة الشحن)، ثم سُبل على الخادم للعنوان المختصر والرقم الإضافي ورقم المبنى والرمز البريدي (أدق من الخرائط)
export async function reverseAddress(lat, lng) {
    let v = {};
    if (KEY) {
        try { await gLoad(); const r = await new google.maps.Geocoder().geocode({ location: { lat, lng } }); v = parseNational(r.results || []); } catch {}
    }
    if (!v.city) {
        try {
            const a = (await (await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&accept-language=ar&lat=${lat}&lon=${lng}`)).json()).address || {};
            v = { region: (a.state || '').replace(/^منطقة\s+/, '').replace(/\s+(Province|Region)$/i, ''), city: a.city || a.town || a.village || a.county || '',
                district: (a.suburb || a.neighbourhood || a.quarter || a.city_district || '').replace(/^حي\s+/, ''), street: a.road || '',
                building: /^\d{4}$/.test(a.house_number || '') ? a.house_number : '', postal_code: /^\d{5}$/.test(a.postcode || '') ? a.postcode : '', ...v };
        } catch {}
    }
    try {
        const r = await fetch('/parties/address-lookup?' + new URLSearchParams({ lat, lng }), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const a = r.ok ? (await r.json()).address : null;
        if (a) Object.entries(a).forEach(([k, x]) => { if (x && (['short_address', 'additional_number', 'postal_code', 'building'].includes(k) || !v[k])) v[k] = x; });
    } catch {}
    return v;
}
window.reverseAddress = reverseAddress;

// يربط شريط البحث وزر «موقعي» بخريطة: onPick(lat, lng, fromUser) بعد نقل الخريطة
export function mapSearch(bar, map, onPick = () => {}) {
    // «موقعي» داخل الشريط، أو زر عائم على الخريطة يشير إليه data-me (نافذة عنوان التوصيل في المنيو)
    const q = bar.querySelector('[data-ms-q]'), hits = bar.querySelector('[data-ms-hits]'), go = bar.querySelector('[data-ms-go]'),
        me = bar.querySelector('[data-ms-me]') ?? (bar.dataset.me ? document.querySelector(bar.dataset.me) : null);
    const close = () => { hits.hidden = true; hits.innerHTML = ''; };
    const jump = (lat, lng, zoom = 16) => { map.setView([lat, lng], zoom); onPick(lat, lng); close(); };
    // نتيجة Google تُحضر إحداثياتها عند اختيارها فقط
    const choose = async (h) => { try { const p = h.loc ? await h.loc() : h; jump(p.lat, p.lng); } catch { hits.innerHTML = `<li class="px-3 py-2 text-sm text-red-600">${esc(t('تعذر تحديد هذا المكان. اختر غيره أو حرّك الخريطة.'))}</li>`; } };
    let seq = 0, timer = null;
    const run = async () => {
        clearTimeout(timer);
        const v = q.value.trim();
        if (v.length < 2) return close();
        const my = ++seq; // نتيجة طلب أقدم تصل بعد الأحدث لا تُعرض
        hits.hidden = false;
        hits.innerHTML = `<li class="px-3 py-2 text-sm text-slate-500">${esc(t('جارٍ البحث…'))}</li>`;
        try {
            const c = map.getCenter(), list = await geoSearch(v, { lat: c.lat, lng: c.lng });
            if (my !== seq) return;
            if (list.length === 1 && (/^-?\d/.test(v) || LINK.test(v))) return choose(list[0]);
            hits.innerHTML = list.length
                ? list.map((h, i) => `<li><button type="button" class="block w-full px-3 py-2 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800" data-i="${i}">${esc(h.name)}</button></li>`).join('')
                : `<li class="px-3 py-2 text-sm text-slate-500">${esc(t('لا نتائج. جرّب اسم الحي مع المدينة.'))}</li>`;
            hits.onclick = (e) => { const b = e.target.closest('[data-i]'); if (b) choose(list[+b.dataset.i]); };
        } catch (e) {
            if (my !== seq) return;
            hits.innerHTML = `<li class="px-3 py-2 text-sm text-red-600">${esc(e?.message && e.message.length > 12 ? e.message : t('تعذر البحث الآن. حرّك الخريطة يدويًا.'))}</li>`;
        }
    };
    // Enter يبحث ولا يرسل النموذج
    q.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); run(); } if (e.key === 'Escape') close(); });
    go.addEventListener('click', run);
    // البحث أثناء الكتابة بعد توقف قصير (الرابط يُفتح بالإدراج أو Enter)
    q.addEventListener('input', () => { clearTimeout(timer); if (!LINK.test(q.value.trim())) timer = setTimeout(run, 450); });
    q.addEventListener('paste', () => setTimeout(() => LINK.test(q.value.trim()) && run()));
    me?.addEventListener('click', () => {
        if (!navigator.geolocation) return toast(t('المتصفح لا يدعم تحديد الموقع.'), 'warning');
        me.disabled = true;
        navigator.geolocation.getCurrentPosition(
            (p) => { me.disabled = false; jump(p.coords.latitude, p.coords.longitude); },
            () => { me.disabled = false; toast(t('تعذر تحديد موقعك. اسمح للمتصفح بالوصول إلى الموقع، أو ابحث بالعنوان.'), 'warning'); },
            { enableHighAccuracy: true, timeout: 10000 },
        );
    });
    document.addEventListener('click', (e) => { if (!bar.contains(e.target)) close(); });
}


async function picker(box) {
    const $ = (s) => box.querySelector(s);
    const lat = $('[data-pp-lat]'), lng = $('[data-pp-lng]'), state = $('[data-pp-state]');
    const read = () => (Number.isFinite(parseFloat(lat.value)) && Number.isFinite(parseFloat(lng.value)) ? [parseFloat(lat.value), parseFloat(lng.value)] : null);
    const center = () => read() || JSON.parse(box.dataset.center || 'null') || RIYADH;
    // خرائط Google بمفتاح المنصة، وإلا OpenStreetMap (TAS-3234)
    const { openMap } = await import('./map-surface.js');
    const map = await openMap($('[data-pp-map]'), { center: center(), zoom: read() ? 16 : 11 });
    const mark = map.marker({ at: read(), draggable: true, title: t('اسحب الدبوس إلى المكان الدقيق') });
    const show = () => {
        const p = read();
        p ? mark.set(p) : mark.remove();
        state.textContent = p ? `${p[0].toFixed(5)}, ${p[1].toFixed(5)}` : t('لم يُحدَّد بعد: انقر المكان على الخريطة.');
        state.dir = p ? 'ltr' : 'auto';
        $('[data-pp-clear]').hidden = !p;
    };
    const set = (la, ln) => { lat.value = (+la).toFixed(7); lng.value = (+ln).toFixed(7); lat.dispatchEvent(new Event('change', { bubbles: true })); show(); };
    map.onClick(set);
    mark.onDrag(set);
    $('[data-pp-clear]').addEventListener('click', () => { lat.value = lng.value = ''; show(); });
    mapSearch($('[data-map-search]'), map, set);
    show();
    // في نافذة: القيم تتغير عند كل فتح (openForm)، والخريطة كانت بلا أبعاد وهي مخفية
    const refresh = () => setTimeout(() => { map.resize(); show(); map.setView(center(), read() ? 16 : 11); });
    new IntersectionObserver((es) => es.some((e) => e.isIntersecting) && refresh()).observe(box);
    const dlg = box.closest('dialog');
    dlg && new MutationObserver(() => dlg.open && refresh()).observe(dlg, { attributes: true, attributeFilter: ['open'] });
}

// تُنشأ الخريطة عند ظهورها. placePickers(root) للمحددات المضافة لاحقًا (بطاقات نقاط الاستلام، TAS-3234)
const scan = (root = document) => root.querySelectorAll('[data-place-picker]:not([data-pp-on])').forEach((box) => {
    box.dataset.ppOn = '1';
    const io = new IntersectionObserver((es) => { if (es.some((e) => e.isIntersecting)) { io.disconnect(); picker(box); } });
    io.observe(box);
});
window.placePickers = scan;
scan();
