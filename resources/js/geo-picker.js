// عنوان العميل والمورد بالخريطة في الكاشير (TAS-2791)، بفكرة نافذة العنوان في المتجر (store/address-dialog):
// زر «جلب الموقع» [data-geo-fetch] بجوار العنوان المختصر يحدد الموقع منه، وزر «من الخريطة» [data-geo-map] يفتح خريطة Google
// بدبوس ثابت في المنتصف وبحث بقائمة نتائج و«موقعي الحالي» و«تأكيد الموقع». النتيجة تعبّئ حقول العنوان الوطني في النموذج نفسه.
// data-geo="<البادئة>": الحقول primary[city] أو address[city]، وبلا بادئة city. بلا مفتاح خرائط (meta maps-key) لا تُعرض الأزرار.
const KEY = document.querySelector('meta[name=maps-key]')?.content || null;
const LOOKUP = '/parties/address-lookup';
const SHORT = /^[A-Za-z]{4}\d{4}$/, HOME = { lat: 24.7136, lng: 46.6753 };
// ما يخص المبنى: موقع جديد يستبدله أو يفرّغه، فلا يبقى من الموقع السابق (كما في المتجر #99)
const PLACE = ['short_address', 'additional_number', 'building', 'street', 'postal_code', 'district'];
const toLatin = (t) => String(t || '').replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d));
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

let ready = null, geocoder = null;
// مكتبة Google تُحمَّل عند أول استخدام فقط، وبالعربية لأن العنوان الوطني يُطبع في الفاتورة بالعربية
const load = () => ready ??= new Promise((resolve, reject) => {
    window.geoPickInit = () => { geocoder = new google.maps.Geocoder(); resolve(); };
    const s = document.createElement('script');
    s.src = 'https://maps.googleapis.com/maps/api/js?' + new URLSearchParams({ key: KEY, callback: 'geoPickInit', language: 'ar', region: 'SA', loading: 'async', libraries: 'places' });
    s.async = true; s.onerror = () => { ready = null; reject(new Error('maps')); };
    document.head.appendChild(s);
});

// نتائج Google إلى حقول العنوان الوطني. العنوان المختصر والرقم الإضافي يأتيان في النص المنسّق فقط:
// «GAUA2384، 2384 فراس ابن نضر، 6805 حي الاراك، جيزان 82635، السعودية»
function parse(results) {
    const get = (...types) => { for (const r of results) for (const c of r.address_components || []) if (types.some((t) => c.types.includes(t))) return c.long_name; return ''; };
    const v = { region: get('administrative_area_level_1').replace(/^منطقة\s+/, '').replace(/\s+(Province|Region)$/i, ''), city: get('locality', 'administrative_area_level_2'),
        district: get('sublocality_level_1', 'sublocality', 'neighborhood').replace(/^حي\s+/, ''), street: get('route'), building: toLatin(get('street_number')), postal_code: toLatin(get('postal_code')) };
    const texts = results.map((r) => r.formatted_address || '').filter(Boolean);
    const text = texts.find((t) => /(^|[،,]\s*)[A-Za-z]{4}\s?\d{4}\s*([،,]|$)/.test(toLatin(t))) || texts[0] || '';
    const segs = toLatin(text).split(/[،,]/).map((x) => x.trim());
    const short = segs.map((x) => x.match(/^([A-Za-z]{4})\s?(\d{4})$/)).find(Boolean);
    v.short_address = short ? (short[1] + short[2]).toUpperCase() : '';
    v.additional_number = segs.map((x) => x.match(/^(\d{4})\s+\D/)?.[1]).find((n) => n && n !== v.building && n !== v.postal_code) || '';
    return v;
}
// العنوان الوطني من سُبل على الخادم: ما يعرفه أدق من Google في المختصر والإضافي والمبنى والبريدي، والباقي يملأ الفارغ
async function national(v) {
    try {
        const r = await fetch(LOOKUP + '?' + new URLSearchParams({ lat: v.lat, lng: v.lng }), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const a = r.ok ? (await r.json()).address : null;
        if (a) Object.entries(a).forEach(([k, x]) => { if (x && (['short_address', 'additional_number', 'postal_code', 'building'].includes(k) || !v[k])) v[k] = x; });
    } catch {}
    return v;
}

// عنوان الفرع (TAS-3390) يسمي رقم المبنى building_number، وإحداثياته حقلان بلا بادئة (lat وlng)
const input = (form, p, k) => form.elements[p ? `${p}[${k}]` : k]
    ?? (k === 'building' ? form.elements[p ? `${p}[building_number]` : 'building_number'] : null)
    ?? (p && (k === 'lat' || k === 'lng') ? form.elements[k] : null);
// المنطقة قائمة في العنوان الوطني (NationalAddress::REGIONS) وحقل نص في العناوين: تُطابق بالاسم
const put = (el, val) => {
    if (!el) return;
    if (el.tagName === 'SELECT') {
        const name = String(val || '').trim();
        const o = name && [...el.options].find((x) => x.value && (x.value === name || name.includes(x.value) || x.value.includes(name)));
        if (o) el.value = o.value; else if (!name) el.value = '';
    } else el.value = val ?? '';
    el.dispatchEvent(new Event('input', { bubbles: true }));
};
function fill(form, p, v) {
    PLACE.forEach((k) => put(input(form, p, k), v[k] || ''));
    ['region', 'city'].forEach((k) => { if (v[k]) put(input(form, p, k), v[k]); });
    put(input(form, p, 'lat'), (+v.lat).toFixed(7)); put(input(form, p, 'lng'), (+v.lng).toFixed(7));
    // الخريطة القديمة (address-map.js) تقرأ الإحداثيات من الحقول نفسها
    form.dispatchEvent(new CustomEvent('geo:filled', { detail: v, bubbles: true }));
}
const busy = (b, on, label) => { b.disabled = on; if (on) { b.dataset.label = b.innerHTML; b.textContent = label; } else if (b.dataset.label) { b.innerHTML = b.dataset.label; delete b.dataset.label; } };

// «جلب الموقع»: Geocoder يعرف العنوان المختصر السعودي (مثل RRRD2929)، ثم سُبل للرقم الإضافي
async function fetchShort(btn) {
    const form = btn.closest('form'), p = btn.dataset.geo || '', field = input(form, p, 'short_address');
    const code = toLatin(field.value).replace(/\s+/g, '').toUpperCase();
    if (!SHORT.test(code)) { window.toast?.(__('اكتب العنوان المختصر: 4 أحرف ثم 4 أرقام، مثل ABCD1234.'), 'warning'); field.focus(); return; }
    field.value = code;
    busy(btn, true, __('جارٍ الجلب…'));
    try {
        await load();
        const { results = [] } = await geocoder.geocode({ address: code, region: 'SA', componentRestrictions: { country: 'SA' } });
        // نتيجة بمستوى الدولة أو المنطقة فقط = لم يُعرف العنوان
        const hit = results.find((r) => !(r.types || []).length || !r.types.every((t) => ['country', 'political', 'administrative_area_level_1'].includes(t)));
        if (!hit) { window.toast?.(__('لم نجد هذا العنوان المختصر — حدّد الموقع من الخريطة.'), 'warning'); open(btn, code); return; }
        const v = parse([hit]);
        v.short_address ||= code; v.lat = hit.geometry.location.lat(); v.lng = hit.geometry.location.lng();
        await national(v);
        v.short_address = code; // ما كتبه المستخدم هو المرجع
        fill(form, p, v);
        window.toast?.(__('حُدّد الموقع من العنوان المختصر — راجع الحقول.'), 'success');
    } catch { window.toast?.(__('تعذّر الاتصال بخرائط Google — حاول مرة أخرى أو اكتب العنوان يدويًا.'), 'error'); }
    finally { busy(btn, false); }
}

// نافذة الخريطة: تُبنى مرة واحدة وتُستخدم لأي نموذج
let dlg, map, target = null, chosen = null, picks = [], hi = -1, seq = 0, typing = null, token = null, placesOff = false;
const $ = (s) => dlg.querySelector(s);
const status = (t) => { const s = $('[data-gp-status]'); s.textContent = t || ''; s.hidden = !t; };
function build() {
    dlg = document.createElement('dialog');
    dlg.className = 'pk-dlg !max-w-2xl';
    dlg.setAttribute('aria-labelledby', 'gpTitle');
    dlg.innerHTML = `
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <h3 id="gpTitle" class="text-lg font-bold">${__('تحديد الموقع على الخريطة')}</h3>
            <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" data-gp-close aria-label="${__('إغلاق')}">✕</button>
        </div>
        <div class="space-y-3 p-4">
            <div class="relative overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                <div data-gp-map class="h-72 w-full bg-slate-100 sm:h-96 dark:bg-slate-800"></div>
                <svg class="pointer-events-none absolute start-1/2 top-1/2 h-10 w-10 -translate-y-full text-slate-900 drop-shadow-md ltr:-translate-x-1/2 rtl:translate-x-1/2 dark:text-white" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7Z"/><circle cx="12" cy="9" r="2.6" class="fill-white dark:fill-slate-900"/></svg>
                <div class="absolute inset-x-3 top-3 rounded-xl bg-white/90 p-2 shadow backdrop-blur dark:bg-slate-900/90">
                    <input data-gp-q type="search" class="input !py-2" placeholder="${__('ابحث عن عنوان')}" autocomplete="off" aria-label="${__('ابحث عن عنوان')}" enterkeyhint="search">
                    <p class="mt-1 text-xs text-slate-500" data-gp-hint>${__('الحي أو الشارع، أو العنوان المختصر: 4 أحرف متبوعة بـ 4 أرقام، مثل ABCD1234.')}</p>
                    <ul class="mt-1 max-h-44 overflow-y-auto border-t border-slate-200 pt-1 sm:max-h-56 dark:border-slate-700" role="listbox" aria-label="${__('نتائج البحث')}" data-gp-results hidden></ul>
                </div>
                <button type="button" class="absolute bottom-3 end-3 flex items-center gap-1.5 rounded-lg bg-white px-3 py-2 text-sm font-medium shadow dark:bg-slate-800" data-gp-locate>
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="7"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>
                    ${__('موقعي الحالي')}
                </button>
                <button type="button" class="btn btn-primary absolute bottom-3 start-3 !py-2 text-sm shadow" data-gp-confirm>${__('تأكيد الموقع')}</button>
            </div>
            <p class="text-xs text-slate-500" data-gp-status role="status" aria-live="polite" hidden></p>
        </div>`;
    document.body.append(dlg);
    $('[data-gp-close]').addEventListener('click', () => dlg.close());
    $('[data-gp-locate]').addEventListener('click', locate);
    $('[data-gp-confirm]').addEventListener('click', confirm);
    const q = $('[data-gp-q]');
    q.addEventListener('input', () => { clearTimeout(typing); typing = setTimeout(find, 250); });
    q.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { if (!picks.length) return; e.preventDefault(); mark((hi + (e.key === 'ArrowDown' ? 1 : picks.length - 1)) % picks.length); }
        else if (e.key === 'Enter') { e.preventDefault(); clearTimeout(typing); hi >= 0 ? choose(hi) : find(); }
        else if (e.key === 'Escape' && picks.length) { e.preventDefault(); e.stopPropagation(); closeList(); }
    });
}
function mapReady() {
    if (map) return;
    const dark = document.documentElement.classList.contains('dark');
    map = new google.maps.Map($('[data-gp-map]'), { center: HOME, zoom: 11, mapTypeControl: false, streetViewControl: false, fullscreenControl: false, clickableIcons: false, gestureHandling: 'greedy',
        styles: dark ? [{ elementType: 'geometry', stylers: [{ color: '#1f2937' }] }, { elementType: 'labels.text.fill', stylers: [{ color: '#cbd5e1' }] }, { elementType: 'labels.text.stroke', stylers: [{ color: '#0f172a' }] }, { featureType: 'road', elementType: 'geometry', stylers: [{ color: '#334155' }] }, { featureType: 'water', elementType: 'geometry', stylers: [{ color: '#0f172a' }] }] : null });
    // تحريك الخريطة يلغي نتيجة البحث المختارة، فيُقرأ العنوان من موقع الدبوس الجديد
    map.addListener('dragstart', () => { chosen = null; });
}
async function open(btn, query = '') {
    const form = btn.closest('form'), p = btn.dataset.geo || '';
    if (!dlg) build();
    target = { form, p }; chosen = null;
    const q = $('[data-gp-q]'); q.value = query; closeList();
    status(__('حرّك الخريطة حتى يقع الدبوس على الموقع، ثم «تأكيد الموقع».'));
    dlg.showModal();
    try {
        await load(); mapReady();
        const lat = parseFloat(input(form, p, 'lat')?.value), lng = parseFloat(input(form, p, 'lng')?.value), has = Number.isFinite(lat) && Number.isFinite(lng);
        google.maps.event.trigger(map, 'resize');
        map.setCenter(has ? { lat, lng } : HOME); map.setZoom(has ? 17 : 11);
        if (query) find();
    } catch { status(__('تعذّر تحميل الخريطة — اكتب العنوان في الحقول.')); }
}
async function confirm() {
    const c = map?.getCenter(); if (!c || !target) return;
    const b = $('[data-gp-confirm]'); busy(b, true, __('جارٍ قراءة العنوان…'));
    try {
        let v;
        if (chosen) v = parse([{ address_components: chosen.parts, formatted_address: chosen.text }]);
        else {
            try { v = parse((await geocoder.geocode({ location: c })).results || []); } catch { v = {}; }
        }
        v.lat = c.lat(); v.lng = c.lng();
        const typed = toLatin($('[data-gp-q]').value).replace(/\s+/g, '').toUpperCase();
        await national(v);
        if (!v.short_address && SHORT.test(typed)) v.short_address = typed;
        fill(target.form, target.p, v);
        dlg.close();
        window.toast?.(__('عُبّئ العنوان من الخريطة — راجعه وعدّل ما يلزم.'), 'success');
    } finally { busy(b, false); }
}
function locate() {
    if (!window.isSecureContext || !navigator.geolocation) return status(__('المتصفح لا يسمح بتحديد الموقع هنا — حرّك الخريطة أو ابحث عن العنوان.'));
    status(__('جارٍ تحديد موقعك…'));
    navigator.geolocation.getCurrentPosition((pos) => { chosen = null; map?.setCenter({ lat: pos.coords.latitude, lng: pos.coords.longitude }); map?.setZoom(17); status(__('حرّك الخريطة حتى يقع الدبوس على الموقع، ثم «تأكيد الموقع».')); },
        (e) => status(e.code === 1 ? __('رُفض إذن الموقع — فعّله من إعدادات المتصفح أو حرّك الخريطة.') : __('تعذّر تحديد الموقع — حاول مرة أخرى.')), { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
}

// اقتراحات أثناء الكتابة: Google Places (الإصدار الجديد) ثم Geocoder إن لم تكن Places مفعّلة في المفتاح
const list = () => $('[data-gp-results]');
const listing = (on) => dlg.querySelectorAll('[data-gp-locate], [data-gp-confirm], [data-gp-hint]').forEach((b) => { b.hidden = on; });
function closeList() { list().hidden = true; list().innerHTML = ''; picks = []; hi = -1; listing(false); }
function render(items) {
    picks = items; hi = -1;
    const ul = list(); ul.innerHTML = '';
    if (!items.length) { ul.hidden = true; listing(false); return; }
    items.forEach((it, i) => {
        const li = document.createElement('li');
        li.innerHTML = `<button type="button" role="option" class="flex w-full items-start gap-2 rounded-lg px-2 py-2 text-start hover:bg-slate-100 aria-selected:bg-slate-100 dark:hover:bg-slate-800 dark:aria-selected:bg-slate-800"><svg class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg><span class="min-w-0"><span class="block truncate text-sm font-medium">${esc(it.main)}</span><span class="block truncate text-xs text-slate-500">${esc(it.sub)}</span></span></button>`;
        li.firstChild.addEventListener('click', () => choose(i));
        ul.append(li);
    });
    ul.hidden = false; listing(true);
}
function mark(i) { hi = i; list().querySelectorAll('[role=option]').forEach((b, j) => { b.setAttribute('aria-selected', j === i ? 'true' : 'false'); if (j === i) b.scrollIntoView({ block: 'nearest' }); }); }
async function choose(i) {
    const it = picks[i]; if (!it) return;
    $('[data-gp-q]').value = it.main; closeList(); status(__('جارٍ تحديد الموقع…'));
    try {
        const r = await it.loc();
        map.setCenter({ lat: r.lat, lng: r.lng }); map.setZoom(17);
        chosen = r.parts?.length ? r : null; // مكوّنات النتيجة نفسها أدق من القراءة العكسية (رقم المبنى والشارع)
        status(__('راجع موقع الدبوس، ثم «تأكيد الموقع».'));
    } catch { status(__('تعذّر تحديد هذا الموقع — اختر غيره أو حرّك الخريطة.')); }
}
async function find() {
    const text = $('[data-gp-q]').value.trim(), my = ++seq, short = SHORT.test(toLatin(text).replace(/\s+/g, ''));
    if (text.length < 3 || !geocoder) return closeList();
    let items = [];
    try {
        const P = google.maps.places?.AutocompleteSuggestion;
        if (!P || placesOff || short) throw 0;
        token ??= new google.maps.places.AutocompleteSessionToken();
        const { suggestions } = await P.fetchAutocompleteSuggestions({ input: text, includedRegionCodes: ['sa'], language: 'ar', region: 'sa', sessionToken: token, locationBias: map.getCenter() });
        items = suggestions.filter((s) => s.placePrediction).slice(0, 6).map(({ placePrediction: pp }) => ({ main: pp.mainText?.text || pp.text.text, sub: pp.secondaryText?.text,
            loc: async () => { const pl = pp.toPlace(); await pl.fetchFields({ fields: ['location', 'addressComponents', 'formattedAddress'] }); token = null;
                return { lat: pl.location.lat(), lng: pl.location.lng(), text: pl.formattedAddress, parts: (pl.addressComponents || []).map((c) => ({ long_name: c.longText, types: c.types })) }; } }));
    } catch (e) {
        if (e) placesOff = true; // خطأ من Places نفسها (غير مفعّلة أو مرفوضة)، لا التخطي المقصود
        try {
            const r = await geocoder.geocode({ address: text, region: 'SA', componentRestrictions: { country: 'SA' } });
            items = (r.results || []).slice(0, 6).map((g) => { const [main, ...rest] = (g.formatted_address || text).split(/[،,]\s*/); return { main, sub: rest.join('، '), loc: async () => ({ lat: g.geometry.location.lat(), lng: g.geometry.location.lng(), text: g.formatted_address, parts: g.address_components }) }; });
        } catch {}
    }
    if (my !== seq) return; // نتيجة بحث أقدم
    render(items);
    status(items.length ? __('اختر الموقع من النتائج.') : __('لم نجد هذا العنوان — جرّب اسم الحي أو حرّك الخريطة.'));
}

if (KEY) {
    document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-geo-fetch], [data-geo-map]');
        if (!b) return;
        e.preventDefault();
        b.matches('[data-geo-fetch]') ? fetchShort(b) : open(b);
    });
    // Enter في حقل العنوان المختصر = «جلب الموقع» بدل حفظ النموذج
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' || !e.target.matches?.('input[name$="short_address"]')) return;
        const b = e.target.closest('[data-geo-row]')?.querySelector('[data-geo-fetch]');
        if (b) { e.preventDefault(); fetchShort(b); }
    });
}
// الموقع المختار من أي خريطة يُكتب في حقل الرابط [data-geo-url] إحداثياتٍ (عنوان الفرع، TAS-3390)، فيحسب منه الخادم lat/lng
document.addEventListener('geo:filled', (e) => {
    const url = e.target.querySelector?.('[data-geo-url]'), { lat, lng } = e.detail || {};
    if (url && Number.isFinite(+lat) && Number.isFinite(+lng) && lat !== '' && lng !== '') url.value = `${(+lat).toFixed(6)}, ${(+lng).toFixed(6)}`;
});
// form.reset() لا يفرّغ الحقل المخفي الذي غيّره السكربت: الإحداثيات تُفرَّغ مع كل فتح للنافذة، فلا ينتقل موقع عميل إلى آخر
document.addEventListener('reset', (e) => e.target.querySelectorAll?.('input[type=hidden]').forEach((h) => { if (/(^|\[)(lat|lng)\]?$/.test(h.name)) h.value = ''; }), true);
window.GeoPick = { enabled: !!KEY };
