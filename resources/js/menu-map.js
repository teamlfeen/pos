// خريطة موقع الزبون في المنيو العام (TAS-2965): المحل ومناطق التوصيل، والزبون ينقر موقعه أو يسحب العلامة أو يستخدم موقع الجوال.
// window.menuMap(box, {shop, zones, start, search}, onPick) — Google بمفتاح المنصة أو Leaflet، والتحقق النهائي من النطاق في الخادم.
// search: شريط البحث (partials/map-search) للبحث بالحي أو المكان أو رابط خرائط Google و«موقعي» (TAS-3122).
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { mapSearch, KEY, gLoad, RIYADH } from './place-picker';
import { logoPinHtml, logoPinUrl } from './map-surface';

// لون دبوس الشعار (TAS-3396): لون علامة المنيو، وإلا الحبر
const pinColor = (el) => getComputedStyle(el).getPropertyValue('--md-accent').trim() || (document.documentElement.classList.contains('dark') ? '#f8fafc' : '#0f172a');

const dot = (cls) => L.divIcon({ className: '', html: `<span class="absolute left-0 top-0 -translate-x-1/2 -translate-y-1/2 rounded-full border-[3px] shadow-lg ${cls}"></span>`, iconSize: [0, 0] });

// خريطة Google حين يكون للمنصة مفتاح خرائط (TAS-3151): الطبقة نفسها التي يعرفها الزبون، والبحث بأماكن Google.
// الواجهة نفسها {go, resize}، وبلا مفتاح أو حين يُرفض المفتاح (gm_authFailure) تبقى Leaflet.
window.menuMap = (box, opts, onPick) => {
    let ui = null;
    const queue = [], api = { go: (lat, lng) => (ui ? ui.go(lat, lng) : queue.push([lat, lng])), resize: () => ui?.resize() };
    const ready = (m) => { ui = m; queue.splice(0).forEach(([a, b]) => m.go(a, b)); m.resize(); };
    const fallback = () => { if (ui?.osm) return; box.innerHTML = ''; box.classList.remove('gm-on'); ready(leafletMap(box, opts, onPick)); };
    if (!KEY) { ready(leafletMap(box, opts, onPick)); return api; }
    window.gm_authFailure = fallback;
    gLoad().then(() => { if (!ui) ready(googleMap(box, opts, onPick)); }).catch(fallback);
    return api;
};

function googleMap(box, { shop, zones, start, search }, onPick) {
    const g = google.maps, dark = document.documentElement.classList.contains('dark');
    const center = start ? { lat: start[0], lng: start[1] } : shop ? { lat: shop.lat, lng: shop.lng } : { lat: RIYADH[0], lng: RIYADH[1] };
    box.classList.add('gm-on');
    const map = new g.Map(box, { center, zoom: start ? 15 : 12, gestureHandling: 'greedy', keyboardShortcuts: false, clickableIcons: false, mapTypeControl: false, streetViewControl: false, fullscreenControl: false });
    const ink = dark ? '#f8fafc' : '#0f172a', bounds = new g.LatLngBounds();
    (zones || []).forEach((z) => {
        const style = { map, strokeColor: '#0f172a', strokeWeight: 2, fillColor: '#0f172a', fillOpacity: 0.08, clickable: false };
        if (z.shape === 'circle') {
            if (!shop) return;
            const c = new g.Circle({ ...style, center: { lat: shop.lat, lng: shop.lng }, radius: z.radius * 1000 });
            bounds.union(c.getBounds());
        } else {
            z.points.forEach(([lat, lng]) => bounds.extend({ lat, lng }));
            new g.Polygon({ ...style, paths: z.points.map(([lat, lng]) => ({ lat, lng })) });
        }
    });
    if (shop && !shop.hidden) new g.Marker({ map, position: { lat: shop.lat, lng: shop.lng }, clickable: false, icon: { path: g.SymbolPath.CIRCLE, scale: 7, fillColor: '#64748b', fillOpacity: 1, strokeColor: '#fff', strokeWeight: 3 } });
    if (!bounds.isEmpty() && !start) map.fitBounds(bounds, 8);
    const me = new g.Marker({ position: center, draggable: true, icon: { path: g.SymbolPath.CIRCLE, scale: 10, fillColor: ink, fillOpacity: 1, strokeColor: dark ? '#0f172a' : '#fff', strokeWeight: 3 } });
    const pick = (lat, lng) => { me.setPosition({ lat, lng }); me.setMap(map); onPick(lat, lng); };
    if (start) pick(start[0], start[1]);
    map.addListener('click', (e) => pick(e.latLng.lat(), e.latLng.lng()));
    me.addListener('dragend', () => { const p = me.getPosition(); pick(p.lat(), p.lng()); });
    // شريط البحث (place-picker) يتعامل مع واجهة Leaflet: setView وgetCenter
    if (search) mapSearch(search, { setView: ([lat, lng], zoom) => { map.setCenter({ lat, lng }); map.setZoom(zoom); }, getCenter: () => ({ lat: map.getCenter().lat(), lng: map.getCenter().lng() }) }, (lat, lng) => box.classList.contains('gm-on') && pick(lat, lng));
    return { go: (lat, lng) => { map.setCenter({ lat, lng }); map.setZoom(16); pick(lat, lng); }, resize: () => g.event.trigger(map, 'resize') };
}

function leafletMap(box, { shop, zones, start, search }, onPick) {
    const center = start || (shop ? [shop.lat, shop.lng] : RIYADH);
    const map = L.map(box, { attributionControl: true }).setView(center, start ? 15 : 12);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);
    const shapes = [];
    (zones || []).forEach((z) => {
        const style = { color: document.documentElement.classList.contains('dark') ? '#f8fafc' : '#0f172a', weight: 2, fillOpacity: 0.08 };
        const s = z.shape === 'circle' ? (shop ? L.circle([shop.lat, shop.lng], { radius: z.radius * 1000, ...style }) : null) : L.polygon(z.points, style);
        if (s) { s.bindTooltip(z.name).addTo(map); shapes.push(s); }
    });
    if (shop && !shop.hidden) L.marker([shop.lat, shop.lng], { icon: dot('size-4 border-white bg-slate-500'), interactive: false }).addTo(map);
    if (shapes.length && !start) map.fitBounds(L.featureGroup(shapes).getBounds().pad(0.05));
    const me = L.marker(center, { draggable: true, icon: dot('size-6 border-white bg-slate-900 dark:border-slate-900 dark:bg-white') });
    const pick = (ll) => { me.setLatLng(ll).addTo(map); onPick(ll.lat, ll.lng); };
    if (start) pick(L.latLng(start));
    map.on('click', (e) => pick(e.latlng));
    me.on('dragend', () => pick(me.getLatLng()));
    if (search) mapSearch(search, map, (lat, lng) => pick(L.latLng(lat, lng)));
    return { osm: true, go: (lat, lng) => { map.setView([lat, lng], 16); pick(L.latLng(lat, lng)); }, resize: () => map.invalidateSize() };
}

// المنطقة التي فيها الموقع (الأقل رسومًا) — نفس حساب الخادم
const km = (a, b, c, d) => { const r = (x) => x * Math.PI / 180, h = Math.sin(r(c - a) / 2) ** 2 + Math.cos(r(a)) * Math.cos(r(c)) * Math.sin(r(d - b) / 2) ** 2; return 12742 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h)); };
const inside = (pts, lat, lng) => { let o = false; for (let i = 0, j = pts.length - 1; i < pts.length; j = i++) { const [yi, xi] = pts[i], [yj, xj] = pts[j]; if ((yi > lat) !== (yj > lat) && lng < (xj - xi) * (lat - yi) / ((yj - yi) || 1e-12) + xi) o = !o; } return o; };
window.menuZone = (shop, zones, lat, lng) => (zones || []).filter((z) => z.shape === 'circle' ? shop && km(shop.lat, shop.lng, lat, lng) <= z.radius : inside(z.points, lat, lng)).sort((a, b) => a.fee - b.fee)[0] || null;

// خريطة صغيرة لنقطة الاستلام (TAS-3047): [data-point-map]='[lat,lng]'، تُنشأ عند ظهورها (قسم الاستلام مخفي حتى تُختار الطريقة)
document.querySelectorAll('[data-point-map]').forEach((box) => {
    let map;
    new IntersectionObserver((es) => {
        if (!es.some((e) => e.isIntersecting)) return;
        if (map) return map.invalidateSize();
        const p = JSON.parse(box.dataset.pointMap);
        // Google بمفتاح المنصة (TAS-3234)، وإلا OpenStreetMap
        if (KEY) {
            map = { invalidateSize: () => {} };
            gLoad().then(() => {
                const g = google.maps, dark = document.documentElement.classList.contains('dark');
                box.classList.add('gm-on');
                const m = new g.Map(box, { center: { lat: p[0], lng: p[1] }, zoom: 16, disableDefaultUI: true, gestureHandling: 'none', keyboardShortcuts: false, clickableIcons: false });
                const mk = new g.Marker({ map: m, position: { lat: p[0], lng: p[1] }, clickable: false, icon: { path: g.SymbolPath.CIRCLE, scale: 9, fillColor: dark ? '#f8fafc' : '#0f172a', fillOpacity: 1, strokeColor: dark ? '#0f172a' : '#fff', strokeWeight: 3 } });
                if (box.dataset.pinLogo) logoPinUrl(box.dataset.pinLogo, pinColor(box)).then((url) => url && mk.setIcon({ url, scaledSize: new g.Size(56, 70), anchor: new g.Point(28, 62) }));
                map.invalidateSize = () => g.event.trigger(m, 'resize');
            }).catch(() => { map = null; });
            return;
        }
        map = L.map(box, { zoomControl: false, attributionControl: false, dragging: false, scrollWheelZoom: false, doubleClickZoom: false, touchZoom: false, keyboard: false }).setView(p, 16);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(map);
        L.marker(p, { icon: box.dataset.pinLogo ? L.divIcon({ className: '', iconSize: [0, 0], html: logoPinHtml(box.dataset.pinLogo, pinColor(box)) }) : dot('size-5 border-white bg-slate-900 dark:border-slate-900 dark:bg-white'), interactive: false }).addTo(map);
    }).observe(box);
});

// كل نقاط الاستلام على خريطة واحدة (TAS-3234): [data-points-map]='[{id,n,name,lat,lng}]'، والنقر على العلامة يرسل الحدث point بمعرّفها
document.querySelectorAll('[data-points-map]').forEach((box) => {
    let map, busy = false;
    new IntersectionObserver(async (es) => {
        if (!es.some((e) => e.isIntersecting) || busy) return;
        if (map) return map.resize();
        busy = true;
        const pts = JSON.parse(box.dataset.pointsMap);
        const { openMap } = await import('./map-surface.js');
        map = await openMap(box, { center: [pts[0].lat, pts[0].lng], zoom: 14 });
        // دبوس بشعار المطعم، ورقم النقطة شارة فيه عند تعدد النقاط فقط (TAS-3396)
        const marks = new Map();
        pts.forEach((p) => {
            const m = map.marker({ at: [p.lat, p.lng], text: pts.length > 1 ? p.n : '', title: p.name, logo: box.dataset.pinLogo || '', color: pinColor(box) });
            m.onClick(() => box.dispatchEvent(new CustomEvent('point', { detail: p.id, bubbles: true })));
            marks.set(String(p.id), m);
        });
        // النقطة المختارة أبرز (data-selected، ويحدّثها المنيو بالحدث points-select) عند تعدد النقاط
        let on = null;
        const select = (id) => { if (pts.length < 2 || on === String(id)) return; marks.get(on)?.select(false); on = String(id ?? ''); marks.get(on)?.select(true); };
        select(box.dataset.selected);
        box.addEventListener('points-select', (e) => select(e.detail));
        // مساحة فوق النقاط بارتفاع الدبوس حتى لا يُقص دبوس النقطة العليا عند حافة الخريطة
        map.fit([], pts.map((p) => [p.lat, p.lng]), { top: box.dataset.pinLogo ? 72 : 16 });
        busy = false;
    }).observe(box);
});
