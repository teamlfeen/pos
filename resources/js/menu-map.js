// خريطة موقع الزبون في المنيو العام (TAS-2965): المحل ومناطق التوصيل، والزبون ينقر موقعه أو يسحب العلامة أو يستخدم موقع الجوال.
// window.menuMap(box, {shop, zones, start, search}, onPick) — Leaflet بلا صور، والتحقق النهائي من النطاق في الخادم.
// search: شريط البحث (partials/map-search) للبحث بالحي أو المكان أو رابط خرائط Google و«موقعي» (TAS-3122).
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { mapSearch } from './place-picker';

const dot = (cls) => L.divIcon({ className: '', html: `<span class="block -translate-x-1/2 -translate-y-1/2 rounded-full border-[3px] shadow-lg ${cls}"></span>`, iconSize: [0, 0] });

window.menuMap = (box, { shop, zones, start, search }, onPick) => {
    const center = start || (shop ? [shop.lat, shop.lng] : [24.7136, 46.6753]);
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
    return { go: (lat, lng) => { map.setView([lat, lng], 16); pick(L.latLng(lat, lng)); }, resize: () => map.invalidateSize() };
};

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
        map = L.map(box, { zoomControl: false, attributionControl: false, dragging: false, scrollWheelZoom: false, doubleClickZoom: false, touchZoom: false, keyboard: false }).setView(p, 16);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(map);
        L.marker(p, { icon: dot('size-5 border-white bg-slate-900 dark:border-slate-900 dark:bg-white'), interactive: false }).addTo(map);
    }).observe(box);
});
