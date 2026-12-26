// خرائط بطاقات الخصم العامة (TAS-2984): [data-dmap]='[{lat,lng,name,branch,badge,url}]' علامة لكل فرع بنافذة تفتح صفحة الشريك،
// و[data-near-me] يطلب موقع الجوال ثم يرتب الدليل بالأقرب (lat وlng في الرابط، والحساب في الخادم).
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const t = (s) => (window.__ ? window.__(s) : s);
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const dot = (cls) => L.divIcon({ className: '', html: `<span class="absolute left-0 top-0 -translate-x-1/2 -translate-y-1/2 rounded-full border-[3px] shadow-lg ${cls}"></span>`, iconSize: [0, 0] });

document.querySelectorAll('[data-dmap]').forEach((box) => {
    const points = JSON.parse(box.dataset.dmap || '[]');
    const map = L.map(box, { scrollWheelZoom: false }).setView([24.7136, 46.6753], 6);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);
    const markers = points.map((p) => {
        const html = `<div style="min-width:10rem"><b>${esc(p.name)}</b>${p.branch ? `<div>${esc(p.branch)}</div>` : ''}${p.badge ? `<div><b>${esc(p.badge)}</b></div>` : ''}`
            + (p.url ? `<a href="${esc(p.url)}">${esc(t('عرض الشريك'))}</a>` : `<a href="https://www.google.com/maps/dir/?api=1&destination=${p.lat},${p.lng}" target="_blank" rel="noopener">${esc(t('الاتجاهات'))}</a>`) + '</div>';
        return L.marker([p.lat, p.lng], { icon: dot('size-5 border-white bg-slate-900 dark:border-slate-900 dark:bg-white') }).bindPopup(html).addTo(map);
    });
    const me = box.dataset.me ? JSON.parse(box.dataset.me) : null;
    if (me) L.marker(me, { icon: dot('size-4 border-white bg-sky-500'), interactive: false }).addTo(map);
    if (markers.length === 1 && !me) map.setView(markers[0].getLatLng(), 15);
    else if (markers.length) map.fitBounds(L.featureGroup([...markers, ...(me ? [L.marker(me)] : [])]).getBounds().pad(0.15), { maxZoom: 15 });
    // الخريطة داخل تفاصيل مطوية أو تبويب: تُعاد أبعادها عند ظهورها
    new IntersectionObserver((es) => es.some((e) => e.isIntersecting) && map.invalidateSize()).observe(box);
});

document.querySelectorAll('[data-near-me]').forEach((btn) => btn.addEventListener('click', () => {
    if (!navigator.geolocation) return window.toast?.(t('المتصفح لا يدعم تحديد الموقع.'), 'error');
    btn.disabled = true;
    navigator.geolocation.getCurrentPosition((pos) => {
        const u = new URL(location.href);
        u.searchParams.set('lat', pos.coords.latitude.toFixed(5));
        u.searchParams.set('lng', pos.coords.longitude.toFixed(5));
        location.href = u.toString();
    }, () => { btn.disabled = false; window.toast?.(t('تعذّر تحديد موقعك. اسمح للمتصفح بالوصول إلى الموقع.'), 'error'); }, { enableHighAccuracy: true, timeout: 10000 });
}));
