// سطح خريطة موحّد لأدوات التاجر (TAS-3234): خرائط Google بمفتاح المنصة (meta maps-key)، وإلا Leaflet + OpenStreetMap.
// المحرّرات (مناطق التوصيل ونقاط الاستلام) تكتب منطقها مرة واحدة فوق هذه الواجهة:
// setView([lat,lng], zoom) وgetCenter() ‏(متوافقة مع mapSearch)، وmarker، وcircle، وpolygon، وline، وgroup، وonClick، وpx، وfit، وresize.
import { KEY, gLoad, RIYADH } from './place-picker.js';

const INK = () => (document.documentElement.classList.contains('dark') ? '#f8fafc' : '#0f172a');
const pinHtml = (cls) => `<span class="absolute left-0 top-0 -translate-x-1/2 -translate-y-1/2 rounded-full border-[3px] shadow-lg ${cls}"></span>`;
const PINS = { pin: ['size-5 border-white bg-slate-900 dark:border-slate-900 dark:bg-white', 9], dot: ['size-3 border-white bg-slate-900', 5], muted: ['size-4 border-white bg-slate-500', 7] };

// دبوس الموقع بشعار المتجر (TAS-3396): قطرة بلون العلامة فيها الشعار على دائرة بيضاء، ورقم النقطة صغيرًا في الزاوية عند تعدد النقاط
const PIN_PATH = 'M24 2a22 22 0 0 1 22 22c0 14.5-22 34-22 34S2 38.5 2 24A22 22 0 0 1 24 2z';
const badgeText = (t) => String(t || '').replace(/[^0-9a-z]/gi, '');
// on: النقطة المختارة أكبر بربع، وتحت رأسها حلقة على الأرض بلون العلامة
export const logoPinHtml = (logo, color, text = '', on = false) => `<span style="position:absolute;left:0;top:0;display:block;width:48px;height:60px;transform-origin:50% 100%;transform:translate(-50%,-100%)${on ? ' scale(1.25)' : ''};filter:drop-shadow(0 3px 4px rgb(0 0 0/.3))">`
    + (on ? `<span style="position:absolute;z-index:0;left:13px;bottom:-5px;width:22px;height:10px;border-radius:50%;border:3px solid ${color};background:rgb(255 255 255/.75)"></span>` : '')
    + `<svg viewBox="0 0 48 60" width="48" height="60" style="position:absolute;inset:0;z-index:0" aria-hidden="true"><path d="${PIN_PATH}" fill="${color}" stroke="#fff" stroke-width="2.5"/></svg>`
    + `<span style="position:absolute;z-index:1;left:7px;top:7px;display:grid;place-items:center;width:34px;height:34px;overflow:hidden;border-radius:999px;background:#fff"><img src="${logo}" alt="" style="width:28px;height:28px;object-fit:contain"></span>`
    + (badgeText(text) ? `<span style="position:absolute;z-index:2;right:-4px;top:-4px;display:grid;place-items:center;min-width:20px;height:20px;padding:0 3px;border:2px solid #fff;border-radius:999px;background:#0f172a;color:#fff;font:700 10px/1 system-ui,sans-serif">${badgeText(text)}</span>` : '')
    + '</span>';
// للخرائط التي لا تقبل HTML في العلامة (Google Marker): الدبوس نفسه صورةً من canvas، وnull إن تعذر تحميل الشعار
export function logoPinUrl(logo, color, text = '', on = false) {
    return new Promise((done) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onerror = () => done(null);
        img.onload = () => {
            const s = 3, c = document.createElement('canvas');
            c.width = 56 * s; c.height = 70 * s;
            const x = c.getContext('2d');
            x.scale(s, s); x.translate(4, 4);
            if (on) { x.beginPath(); x.ellipse(24, 58, 11, 5, 0, 0, Math.PI * 2); x.fillStyle = 'rgba(255,255,255,.75)'; x.fill(); x.lineWidth = 3; x.strokeStyle = color; x.stroke(); }
            x.shadowColor = 'rgba(0,0,0,.3)'; x.shadowBlur = 4; x.shadowOffsetY = 2;
            const p = new Path2D(PIN_PATH);
            x.fillStyle = color; x.fill(p);
            x.shadowColor = 'transparent'; x.lineWidth = 2.5; x.strokeStyle = '#fff'; x.stroke(p);
            x.beginPath(); x.arc(24, 24, 17, 0, Math.PI * 2); x.fillStyle = '#fff'; x.fill();
            const k = Math.min(28 / img.width, 28 / img.height), w = img.width * k, h = img.height * k;
            x.save(); x.beginPath(); x.arc(24, 24, 16, 0, Math.PI * 2); x.clip(); x.drawImage(img, 24 - w / 2, 24 - h / 2, w, h); x.restore();
            const t = badgeText(text);
            if (t) {
                const bw = Math.max(20, 8 + t.length * 7);
                x.beginPath(); x.roundRect(42 - bw / 2, -4, bw, 20, 10); x.fillStyle = '#0f172a'; x.fill(); x.lineWidth = 2; x.strokeStyle = '#fff'; x.stroke();
                x.fillStyle = '#fff'; x.font = 'bold 11px system-ui, sans-serif'; x.textAlign = 'center'; x.textBaseline = 'middle'; x.fillText(t, 42, 6.5);
            }
            try { done(c.toDataURL('image/png')); } catch { done(null); }
        };
        img.src = logo;
    });
}

export async function openMap(el, { center = null, zoom = 11 } = {}) {
    const at = center || RIYADH;
    if (KEY) {
        try {
            await gLoad();
            return googleSurface(el, at, zoom);
        } catch { /* المفتاح مرفوض أو المكتبة لم تُحمَّل: البديل المفتوح */ }
    }
    return leafletSurface(el, at, zoom);
}

function googleSurface(el, at, zoom) {
    const g = google.maps;
    el.classList.add('gm-on');
    const map = new g.Map(el, { center: { lat: at[0], lng: at[1] }, zoom, gestureHandling: 'greedy', keyboardShortcuts: false, clickableIcons: false, mapTypeControl: false, streetViewControl: false, fullscreenControl: false });
    const ll = ([lat, lng]) => ({ lat, lng });
    // الإسقاط لحساب المسافة بالبكسل (إغلاق المضلع بالنقر على أول نقطة)
    const proj = new g.OverlayView();
    proj.onAdd = proj.onRemove = proj.draw = () => {};
    proj.setMap(map);
    const style = (s = {}) => ({ strokeColor: s.color || INK(), strokeWeight: s.weight ?? 2, strokeOpacity: 1, fillColor: s.color || INK(), fillOpacity: s.fill ?? 0.08, clickable: false });
    const label = (pos, text) => text && new g.Marker({ map, position: pos, clickable: false, zIndex: 5, icon: { path: g.SymbolPath.CIRCLE, scale: 0 }, label: { text, className: 'zone-label gm-zone-label', fontSize: '12px', fontWeight: '700', color: INK() } });

    const surface = {
        kind: 'google', map,
        setView: (p, z) => { map.setCenter(ll(p)); if (z) map.setZoom(z); },
        getCenter: () => ({ lat: map.getCenter().lat(), lng: map.getCenter().lng() }),
        onClick: (cb) => map.addListener('click', (e) => cb(e.latLng.lat(), e.latLng.lng())),
        px: (a, b) => {
            const p = proj.getProjection();
            if (!p) return Infinity;
            const x = p.fromLatLngToContainerPixel(new g.LatLng(a[0], a[1])), y = p.fromLatLngToContainerPixel(new g.LatLng(b[0], b[1]));
            return Math.hypot(x.x - y.x, x.y - y.y);
        },
        // text: رقم داخل العلامة (نقاط الاستلام عند الزبون، TAS-3234)
        // logo: دبوس بشعار المتجر بلون color (TAS-3396)، والرقم شارة صغيرة فيه
        marker: ({ at: p = null, kind = 'pin', draggable = false, title = '', text = '', logo = '', color = '' } = {}) => {
            const [, scale] = PINS[kind] || PINS.pin, dark = document.documentElement.classList.contains('dark');
            const m = new g.Marker({ position: p ? ll(p) : map.getCenter(), draggable, title, zIndex: 10,
                icon: { path: g.SymbolPath.CIRCLE, scale: text ? 13 : scale, fillColor: kind === 'muted' ? '#64748b' : INK(), fillOpacity: 1, strokeColor: dark && kind !== 'muted' ? '#0f172a' : '#fff', strokeWeight: 3 },
                label: text ? { text: String(text), color: dark ? '#0f172a' : '#fff', fontSize: '12px', fontWeight: '700' } : null });
            // المختارة (TAS-3396): الدبوس أكبر بربع بحلقته، وفوق غيره
            const paint = (on) => {
                m.setZIndex(on ? 20 : 10);
                if (logo) {
                    logoPinUrl(logo, color || INK(), text, on).then((url) => { if (url) { const k = on ? 1.25 : 1; m.setLabel(null); m.setIcon({ url, scaledSize: new g.Size(56 * k, 70 * k), anchor: new g.Point(28 * k, 62 * k) }); } });
                } else if (text) {
                    m.setIcon({ ...m.getIcon(), scale: on ? 17 : 13, strokeWeight: on ? 5 : 3 });
                }
            };
            if (logo) paint(false);
            if (p) m.setMap(map);
            return {
                select: paint,
                set: (q) => { m.setPosition(ll(q)); m.setMap(map); },
                remove: () => m.setMap(null),
                onDrag: (cb) => m.addListener('dragend', () => cb(m.getPosition().lat(), m.getPosition().lng())),
                onClick: (cb) => m.addListener('click', cb),
            };
        },
        group: () => {
            let items = [];
            const add = (o) => (items.push(...o.filter(Boolean)), o[0]);
            return {
                circle: (c, radiusM, s, text) => add([new g.Circle({ map, center: ll(c), radius: radiusM, ...style(s) }), label(ll(c), text)]),
                polygon: (pts, s, text) => {
                    const b = new g.LatLngBounds();
                    pts.forEach((q) => b.extend(ll(q)));
                    return add([new g.Polygon({ map, paths: pts.map(ll), ...style(s) }), label(b.getCenter(), text)]);
                },
                line: (pts, s) => add([new g.Polyline({ map, path: pts.map(ll), strokeColor: INK(), strokeWeight: 2, strokeOpacity: 0.9, clickable: false, ...(s || {}) })]),
                dot: (p) => add([new g.Marker({ map, position: ll(p), clickable: false, icon: { path: g.SymbolPath.CIRCLE, scale: 4, fillColor: INK(), fillOpacity: 1, strokeColor: INK(), strokeWeight: 1 } })]),
                restyle: (fn) => items.forEach((o) => { if (o instanceof g.Polygon || o instanceof g.Circle) o.setOptions(style(fn(o))); }),
                shapes: () => items.filter((o) => o instanceof g.Polygon || o instanceof g.Circle),
                clear: () => { items.forEach((o) => o.setMap(null)); items = []; },
            };
        },
        // تأطير الأشكال والنقاط معًا؛ بلا شيء يبقى المركز
        // pad.top: مساحة فوق النقاط بالبكسل لعلامة ترتفع فوق موقعها (دبوس الشعار 60px، TAS-3396)
        fit: (groups, points = [], pad = {}) => {
            const b = new g.LatLngBounds();
            groups.flatMap((gr) => gr.shapes()).forEach((o) => (o instanceof g.Circle ? b.union(o.getBounds()) : o.getPath().forEach((q) => b.extend(q))));
            points.filter(Boolean).forEach((q) => b.extend(ll(q)));
            if (b.isEmpty()) return false;
            const one = points.filter(Boolean).length === 1 && !groups.some((gr) => gr.shapes().length);
            const base = groups.length ? 24 : 48;
            one ? (map.setCenter(b.getCenter()), map.setZoom(16)) : map.fitBounds(b, { top: base + (pad.top || 0), right: base, bottom: base, left: base });
            return true;
        },
        resize: () => g.event.trigger(map, 'resize'),
    };
    return surface;
}

async function leafletSurface(el, at, zoom) {
    const [{ default: L }] = await Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]);
    const map = L.map(el).setView(at, zoom);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);
    const style = (s = {}) => ({ color: s.color || INK(), weight: s.weight ?? 2, fillOpacity: s.fill ?? 0.08, dashArray: s.dash || null });
    const icon = (kind) => L.divIcon({ className: '', html: pinHtml((PINS[kind] || PINS.pin)[0]), iconSize: [0, 0] });

    return {
        kind: 'leaflet', map,
        setView: (p, z) => map.setView(p, z ?? map.getZoom()),
        getCenter: () => map.getCenter(),
        onClick: (cb) => map.on('click', (e) => cb(e.latlng.lat, e.latlng.lng)),
        px: (a, b) => map.latLngToContainerPoint(a).distanceTo(map.latLngToContainerPoint(b)),
        marker: ({ at: p = null, kind = 'pin', draggable = false, title = '', text = '', logo = '', color = '' } = {}) => {
            const num = logo ? L.divIcon({ className: '', iconSize: [0, 0], html: logoPinHtml(logo, color || INK(), text) }) : text && L.divIcon({ className: '', iconSize: [0, 0], html: `<span class="absolute left-0 top-0 grid size-7 -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full border-2 border-white bg-slate-900 text-xs font-bold text-white shadow-lg dark:border-slate-900 dark:bg-white dark:text-slate-900">${String(text).replace(/[^0-9a-z]/gi, '')}</span>` });
            const m = L.marker(p || map.getCenter(), { draggable, icon: num || icon(kind), title });
            if (p) m.addTo(map);
            const numHtml = (on) => `<span class="absolute left-0 top-0 grid ${on ? 'size-9 ring-4 ring-slate-900/25 dark:ring-white/30' : 'size-7'} -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full border-2 border-white bg-slate-900 text-xs font-bold text-white shadow-lg dark:border-slate-900 dark:bg-white dark:text-slate-900">${String(text).replace(/[^0-9a-z]/gi, '')}</span>`;
            return {
                select: (on) => {
                    m.setZIndexOffset(on ? 1000 : 0);
                    if (logo) m.setIcon(L.divIcon({ className: '', iconSize: [0, 0], html: logoPinHtml(logo, color || INK(), text, on) }));
                    else if (text) m.setIcon(L.divIcon({ className: '', iconSize: [0, 0], html: numHtml(on) }));
                },
                set: (q) => m.setLatLng(q).addTo(map),
                remove: () => m.remove(),
                onClick: (cb) => m.on('click', cb),
                onDrag: (cb) => m.on('dragend', () => { const q = m.getLatLng(); cb(q.lat, q.lng); }),
            };
        },
        group: () => {
            const layer = L.layerGroup().addTo(map);
            const tip = (sh, text) => (text ? sh.bindTooltip(String(text).replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`), { permanent: true, direction: 'center', className: 'zone-label' }) : sh).addTo(layer);
            return {
                circle: (c, radiusM, s, text) => tip(L.circle(c, { radius: radiusM, ...style(s) }), text),
                polygon: (pts, s, text) => tip(L.polygon(pts, style(s)), text),
                line: (pts) => L.polyline(pts, { color: INK(), weight: 2, dashArray: '4 4' }).addTo(layer),
                dot: (p) => L.circleMarker(p, { radius: 4, color: INK(), fillOpacity: 1 }).addTo(layer),
                restyle: (fn) => layer.eachLayer((o) => o.setStyle?.(style(fn(o)))),
                shapes: () => layer.getLayers().filter((o) => o.getBounds),
                clear: () => layer.clearLayers(),
            };
        },
        fit: (groups, points = [], pad = {}) => {
            const shapes = groups.flatMap((gr) => gr.shapes()), pts = points.filter(Boolean);
            if (!shapes.length && !pts.length) return false;
            if (!shapes.length && pts.length === 1) { map.setView(pts[0], 16); return true; }
            const b = shapes.length ? L.featureGroup(shapes).getBounds() : L.latLngBounds(pts);
            pts.forEach((q) => b.extend(q));
            map.fitBounds(b.pad(shapes.length ? 0.1 : 0.25), { paddingTopLeft: [0, pad.top || 0] });
            return true;
        },
        resize: () => map.invalidateSize(),
    };
}
