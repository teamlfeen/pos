// تحديد العنوان الوطني من الخريطة (partials/party-national-address): Leaflet وخرائط OpenStreetMap، والعنوان من Nominatim بلا مفاتيح.
// النقر على الخريطة أو سحب العلامة أو البحث أو «موقعي» يعبّئ المنطقة والمدينة والحي والشارع ورقم المبنى والرمز البريدي والإحداثيات.
// المكتبة تُحمَّل عند أول فتح فقط (حزمة منفصلة)
const RIYADH = [24.7136, 46.6753];
const NOMINATIM = 'https://nominatim.openstreetmap.org';

const field = (form, k) => form.querySelector(`[data-addr="${k}"]`);
const setField = (form, k, v) => { const el = field(form, k); if (el && v != null && v !== '') el.value = v; };

// اسم المنطقة من Nominatim («منطقة الرياض»، «المنطقة الشرقية») إلى خيار القائمة
const pickRegion = (form, state) => {
    const sel = field(form, 'region');
    if (!sel || !state) return;
    const name = state.replace(/^منطقة\s+/, '').trim();
    const opt = [...sel.options].find((o) => o.value && (o.value === name || o.value === state || name.includes(o.value) || o.value.includes(name)));
    if (opt) sel.value = opt.value;
};

async function reverse(form, status, lat, lng) {
    setField(form, 'lat', lat.toFixed(6)); setField(form, 'lng', lng.toFixed(6));
    form.dispatchEvent(new CustomEvent('geo:filled', { detail: { lat, lng }, bubbles: true }));
    status.textContent = __('جارٍ جلب العنوان…');
    try {
        const r = await fetch(`${NOMINATIM}/reverse?format=jsonv2&addressdetails=1&accept-language=ar&lat=${lat}&lon=${lng}`);
        const a = (await r.json()).address || {};
        setField(form, 'city', a.city || a.town || a.village || a.county);
        setField(form, 'district', a.suburb || a.neighbourhood || a.quarter || a.city_district);
        setField(form, 'street', a.road);
        if (/^\d{4}$/.test(a.house_number || '')) setField(form, 'building', a.house_number);
        if (/^\d{5}$/.test(a.postcode || '')) setField(form, 'postal_code', a.postcode);
        pickRegion(form, a.state);
        status.textContent = __('عُبّئت الحقول من الموقع المختار. أكمل ما ينقص (العنوان المختصر، ورقم المبنى، والرقم الإضافي) من شهادة العنوان الوطني.');
    } catch {
        status.textContent = __('تعذّر جلب العنوان. حُفظ الموقع، فأكمل الحقول يدويًا.');
    }
}

window.addressMap = async (btn) => {
    const form = btn.closest('form'), box = form.querySelector('[data-addr-map]');
    box.hidden = !box.hidden;
    if (box.hidden || box._map) { box._map?.invalidateSize(); return; }
    const [{ default: L }] = await Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]);
    const status = box.querySelector('[data-addr-status]');
    const lat = parseFloat(field(form, 'lat')?.value), lng = parseFloat(field(form, 'lng')?.value);
    const start = Number.isFinite(lat) && Number.isFinite(lng) ? [lat, lng] : RIYADH;
    const map = L.map(box.querySelector('[data-addr-canvas]'), { attributionControl: true }).setView(start, Number.isFinite(lat) ? 16 : 11);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);
    // علامة بلا صور (أيقونة Leaflet الافتراضية تحتاج ملفات صور)
    const icon = L.divIcon({ className: '', html: '<span class="absolute left-0 top-0 size-5 -translate-x-1/2 -translate-y-1/2 rounded-full border-[3px] border-white bg-slate-900 shadow-lg ring-2 ring-slate-900/30 dark:bg-white dark:border-slate-900"></span>', iconSize: [0, 0] });
    const marker = L.marker(start, { draggable: true, icon, keyboard: true, title: __('موقع العميل') }).addTo(map);
    const go = (ll, zoom) => { marker.setLatLng(ll); map.setView(ll, zoom ?? Math.max(map.getZoom(), 16)); reverse(form, status, ll.lat ?? ll[0], ll.lng ?? ll[1]); };
    map.on('click', (e) => go(e.latlng, map.getZoom()));
    marker.on('dragend', () => go(marker.getLatLng(), map.getZoom()));

    const q = box.querySelector('[data-addr-q]');
    const search = async () => {
        if (!q.value.trim()) return;
        status.textContent = __('جارٍ البحث…');
        try {
            const r = await (await fetch(`${NOMINATIM}/search?format=jsonv2&limit=1&countrycodes=sa&accept-language=ar&q=${encodeURIComponent(q.value.trim())}`)).json();
            r[0] ? go(L.latLng(+r[0].lat, +r[0].lon), 16) : (status.textContent = __('لم يُعثر على المكان. جرّب اسم الحي أو الشارع مع المدينة.'));
        } catch { status.textContent = __('تعذّر البحث الآن.'); }
    };
    box.querySelector('[data-addr-search]').addEventListener('click', search);
    q.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); search(); } });
    box.querySelector('[data-addr-here]').addEventListener('click', () => {
        if (!navigator.geolocation) return (status.textContent = __('المتصفح لا يدعم تحديد الموقع.'));
        status.textContent = __('جارٍ تحديد موقعك…');
        navigator.geolocation.getCurrentPosition((p) => go(L.latLng(p.coords.latitude, p.coords.longitude), 17), () => (status.textContent = __('لم يُسمح بتحديد الموقع.')), { enableHighAccuracy: true, timeout: 10000 });
    });
    // فتح النافذة لعميل آخر يطوي الخريطة ويعيدها إلى موقعه المحفوظ
    form.addEventListener('reset', () => setTimeout(() => {
        box.hidden = true;
        const a = parseFloat(field(form, 'lat')?.value), b = parseFloat(field(form, 'lng')?.value);
        const ll = Number.isFinite(a) && Number.isFinite(b) ? [a, b] : RIYADH;
        marker.setLatLng(ll); map.setView(ll, Number.isFinite(a) ? 16 : 11);
    }));
    box._map = map;
    setTimeout(() => map.invalidateSize(), 50);
};
