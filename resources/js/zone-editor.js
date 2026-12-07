// مناطق التوصيل في صفحة المنيو الإلكتروني (TAS-2965): موقع المحل، ودوائر حوله بنصف قطر، ومضلعات تُرسم بالنقر على الخريطة.
// لكل منطقة اسم ورسوم وحد أدنى، والنتيجة JSON في الحقل [data-zones]، وموقع المحل في [data-shop-lat|lng]. Leaflet يُحمَّل عند فتح الصفحة فقط.
import { mapSearch } from './place-picker.js';

const t = (s) => (window.__ ? window.__(s) : s);
const RIYADH = [24.7136, 46.6753];
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

async function init(box) {
    const [{ default: L }] = await Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]);
    const $ = (s) => box.querySelector(s);
    const latIn = $('[data-shop-lat]'), lngIn = $('[data-shop-lng]'), out = $('[data-zones]'), list = $('[data-zone-list]'), hint = $('[data-zone-hint]');
    let zones = [];
    try { zones = JSON.parse(out.value || '[]') || []; } catch { zones = []; }
    let shop = Number.isFinite(parseFloat(latIn.value)) ? [parseFloat(latIn.value), parseFloat(lngIn.value)] : null;
    let mode = null, draft = [];

    const map = L.map($('[data-zone-map]')).setView(shop || RIYADH, shop ? 12 : 10);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);
    const icon = L.divIcon({ className: '', html: '<span class="absolute left-0 top-0 size-5 -translate-x-1/2 -translate-y-1/2 rounded-full border-[3px] border-white bg-slate-900 shadow-lg dark:border-slate-900 dark:bg-white"></span>', iconSize: [0, 0] });
    const shopMark = L.marker(shop || RIYADH, { draggable: true, icon, title: t('موقع المحل') });
    const layer = L.layerGroup().addTo(map), draftLayer = L.layerGroup().addTo(map);
    if (shop) shopMark.addTo(map);

    const save = () => { out.value = JSON.stringify(zones); };
    const setShop = (ll) => {
        shop = [+ll.lat.toFixed(7), +ll.lng.toFixed(7)];
        latIn.value = shop[0]; lngIn.value = shop[1];
        shopMark.setLatLng(shop).addTo(map);
        draw();
    };
    shopMark.on('dragend', () => setShop(shopMark.getLatLng()));

    // رسم المناطق: الدوائر حول المحل (تتبعه إذا تحرك)، والمضلعات بنقاطها
    function shapes() {
        layer.clearLayers();
        zones.forEach((z, i) => {
            const style = { color: '#0f172a', weight: 2, fillOpacity: 0.08, dashArray: i % 2 ? '6 4' : null };
            const shape = z.shape === 'circle' ? (shop ? L.circle(shop, { radius: z.radius * 1000, ...style }) : null) : L.polygon(z.points, style);
            // معاينة واضحة: اسم المنطقة ورسومها ظاهران دائمًا على الخريطة (TAS-3047)
            const label = `<b>${esc(z.name)}</b> · ${z.fee ? esc(z.fee) + ' ⃁' : t('مجانًا')}`;
            shape?.bindTooltip(label, { permanent: true, direction: 'center', className: 'zone-label' }).addTo(layer);
            if (shape) shape._zi = i;
        });
        save();
    }
    function draw() {
        shapes();
        list.innerHTML = zones.map((z, i) => `
            <div class="grid grid-cols-2 items-end gap-2 rounded-xl border border-slate-200 p-3 sm:grid-cols-[1fr_7rem_7rem_7rem_auto] dark:border-slate-700" data-i="${i}">
                <label class="col-span-2 sm:col-span-1"><span class="label">${t('اسم المنطقة')} <span class="text-xs text-slate-500">(${z.shape === 'circle' ? t('دائرة') : t('مضلع') + ' · ' + z.points.length + ' ' + t('نقاط')})</span></span>
                    <input class="input" maxlength="60" data-k="name" value="${esc(z.name)}"></label>
                ${z.shape === 'circle' ? `<label><span class="label">${t('نصف القطر (كم)')}</span><input class="input" dir="ltr" type="number" step="0.1" min="0.1" max="100" data-k="radius" value="${z.radius}"></label>` : '<span class="hidden sm:block"></span>'}
                <label><span class="label">${t('الرسوم')}</span><input class="input" dir="ltr" type="number" step="0.01" min="0" data-k="fee" value="${z.fee}"></label>
                <label><span class="label">${t('الحد الأدنى')}</span><input class="input" dir="ltr" type="number" step="0.01" min="0" data-k="min" value="${z.min || ''}" placeholder="${t('العام')}"></label>
                <button type="button" class="btn btn-ghost text-red-600" data-del aria-label="${t('حذف المنطقة')}">${t('حذف')}</button>
            </div>`).join('');
        box.querySelector('[data-zone-empty]').classList.toggle('hidden', zones.length > 0);
        save();
    }
    list.addEventListener('input', (e) => {
        const k = e.target.dataset.k, i = +e.target.closest('[data-i]')?.dataset.i;
        if (!k || !zones[i]) return;
        zones[i][k] = k === 'name' ? e.target.value : (parseFloat(e.target.value) || 0);
        shapes();
    });
    const glow = (i) => layer.eachLayer((l) => l.setStyle?.({ fillOpacity: l._zi === i ? 0.25 : 0.08, weight: l._zi === i ? 3 : 2 }));
    list.addEventListener('mouseover', (e) => { const r = e.target.closest('[data-i]'); r && glow(+r.dataset.i); });
    list.addEventListener('mouseleave', () => glow(-1));
    list.addEventListener('focusin', (e) => { const r = e.target.closest('[data-i]'); r && glow(+r.dataset.i); });
    list.addEventListener('click', (e) => {
        if (!e.target.closest('[data-del]')) return;
        zones.splice(+e.target.closest('[data-i]').dataset.i, 1);
        draw();
    });

    const setMode = (m) => {
        mode = m; draft = []; draftLayer.clearLayers();
        hint.textContent = m === 'shop' ? t('انقر موقع المحل على الخريطة.') : m === 'polygon' ? t('انقر نقاط حدود المنطقة، ثم انقر أول نقطة أو «إنهاء الرسم».') : '';
        box.querySelector('[data-zone-act=polygon]').textContent = m === 'polygon' ? t('إنهاء الرسم') : t('+ رسم منطقة');
    };
    const finish = () => {
        if (draft.length >= 3) zones.push({ name: t('منطقة') + ' ' + (zones.length + 1), shape: 'polygon', radius: null, points: draft.map((p) => [+p[0].toFixed(6), +p[1].toFixed(6)]), fee: parseFloat(document.getElementById('dFee')?.value) || 0, min: 0 });
        else if (draft.length) toast(t('المنطقة تحتاج ثلاث نقاط على الأقل.'), 'warning');
        setMode(null); draw();
    };
    box.addEventListener('click', (e) => {
        const act = e.target.closest('[data-zone-act]')?.dataset.zoneAct;
        if (!act) return;
        if (act === 'shop') setMode('shop');
        if (act === 'fit') fit();
        if (act === 'polygon') mode === 'polygon' ? finish() : setMode('polygon');
        if (act === 'circle') {
            if (!shop) { toast(t('حدد موقع المحل أولًا.'), 'warning'); setMode('shop'); return; }
            zones.push({ name: t('منطقة') + ' ' + (zones.length + 1), shape: 'circle', radius: 3, points: [], fee: parseFloat(document.getElementById('dFee')?.value) || 0, min: 0 });
            draw(); map.setView(shop, 12);
        }
    });
    map.on('click', (e) => {
        if (mode === 'shop') { setShop(e.latlng); setMode(null); return; }
        if (mode !== 'polygon') return;
        const p = [e.latlng.lat, e.latlng.lng];
        if (draft.length >= 3 && map.latLngToContainerPoint(draft[0]).distanceTo(e.containerPoint) < 14) { finish(); return; }
        draft.push(p);
        draftLayer.clearLayers();
        L.polyline(draft, { color: '#0f172a', weight: 2, dashArray: '4 4' }).addTo(draftLayer);
        draft.forEach((d) => L.circleMarker(d, { radius: 4, color: '#0f172a', fillOpacity: 1 }).addTo(draftLayer));
    });
    const fit = () => {
        const all = layer.getLayers().filter((l) => l.getBounds);
        if (all.length) map.fitBounds(L.featureGroup(all).getBounds().pad(0.1));
        else if (shop) map.setView(shop, 12);
    };
    // البحث يحرك الخريطة، وفي وضع «حدد موقع المحل» يضع المحل في النتيجة
    mapSearch(box.querySelector('[data-map-search]'), map, (lat, lng) => { if (mode === 'shop') { setShop({ lat, lng }); setMode(null); } });
    draw();
    fit();
}

// الخريطة تُنشأ وهي ظاهرة (مخفية داخل شرط مطوي تكون بلا أبعاد)
document.querySelectorAll('[data-zone-editor]').forEach((box) => {
    const io = new IntersectionObserver((es) => { if (es.some((e) => e.isIntersecting)) { io.disconnect(); init(box); } });
    io.observe(box);
});
