// مناطق التوصيل في صفحة المنيو الإلكتروني (TAS-2965): موقع المحل، ودوائر حوله بنصف قطر، ومضلعات تُرسم بالنقر على الخريطة (Google أو OpenStreetMap عبر map-surface).
// لكل منطقة اسم ورسوم وحد أدنى، والنتيجة JSON في الحقل [data-zones]، وموقع المحل في [data-shop-lat|lng]. الخريطة تُحمَّل عند ظهور القسم فقط.
import { mapSearch, RIYADH } from './place-picker.js';
import { openMap } from './map-surface.js';

const t = (s) => (window.__ ? window.__(s) : s);
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

async function init(box) {
    const $ = (s) => box.querySelector(s);
    const latIn = $('[data-shop-lat]'), lngIn = $('[data-shop-lng]'), out = $('[data-zones]'), list = $('[data-zone-list]'), hint = $('[data-zone-hint]');
    let zones = [];
    try { zones = JSON.parse(out.value || '[]') || []; } catch { zones = []; }
    let shop = Number.isFinite(parseFloat(latIn.value)) ? [parseFloat(latIn.value), parseFloat(lngIn.value)] : null;
    let mode = null, draft = [];

    // خرائط Google بمفتاح المنصة، وإلا OpenStreetMap (TAS-3234)
    const map = await openMap($('[data-zone-map]'), { center: shop || RIYADH, zoom: shop ? 12 : 10 });
    const shopMark = map.marker({ at: shop, draggable: true, title: t('موقع المحل') });
    const layer = map.group(), draftLayer = map.group();

    const save = () => { out.value = JSON.stringify(zones); };
    const setShop = (lat, lng) => {
        shop = [+lat.toFixed(7), +lng.toFixed(7)];
        latIn.value = shop[0]; lngIn.value = shop[1];
        shopMark.set(shop);
        draw();
    };
    shopMark.onDrag(setShop);

    // رسم المناطق: الدوائر حول المحل (تتبعه إذا تحرك)، والمضلعات بنقاطها
    function shapes() {
        layer.clear();
        zones.forEach((z, i) => {
            // معاينة واضحة: اسم المنطقة ورسومها ظاهران دائمًا على الخريطة (TAS-3047)
            const label = `${z.name} · ${z.fee ? z.fee + ' ⃁' : t('مجانًا')}`, style = { dash: i % 2 ? '6 4' : null };
            const shape = z.shape === 'circle' ? (shop ? layer.circle(shop, z.radius * 1000, style, label) : null) : layer.polygon(z.points, style, label);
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
    const glow = (i) => layer.restyle((o) => ({ fill: o._zi === i ? 0.25 : 0.08, weight: o._zi === i ? 3 : 2, dash: o._zi % 2 ? '6 4' : null }));
    list.addEventListener('mouseover', (e) => { const r = e.target.closest('[data-i]'); r && glow(+r.dataset.i); });
    list.addEventListener('mouseleave', () => glow(-1));
    list.addEventListener('focusin', (e) => { const r = e.target.closest('[data-i]'); r && glow(+r.dataset.i); });
    list.addEventListener('click', (e) => {
        if (!e.target.closest('[data-del]')) return;
        zones.splice(+e.target.closest('[data-i]').dataset.i, 1);
        draw();
    });

    const setMode = (m) => {
        mode = m; draft = []; draftLayer.clear();
        hint.textContent = m === 'shop' ? t('انقر موقع المحل على الخريطة.') : m === 'polygon' ? t('انقر نقاط حدود المنطقة، ثم انقر أول نقطة أو «إنهاء الرسم».') : '';
        box.querySelector('[data-zone-act=polygon]').textContent = m === 'polygon' ? t('إنهاء الرسم') : t('+ رسم منطقة');
    };
    const finish = () => {
        if (draft.length >= 3) zones.push({ name: t('منطقة') + ' ' + (zones.length + 1), shape: 'polygon', radius: null, points: draft.map((p) => [+p[0].toFixed(6), +p[1].toFixed(6)]), fee: parseFloat(document.getElementById('dFee')?.value) || 0, min: 0 });
        else if (draft.length) toast(t('المنطقة تحتاج ثلاث نقاط على الأقل.'), 'warning');
        setMode(null); draw();
    };
    const fit = () => map.fit([layer], [shop]) || map.setView(RIYADH, 10);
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
    map.onClick((lat, lng) => {
        if (mode === 'shop') { setShop(lat, lng); setMode(null); return; }
        if (mode !== 'polygon') return;
        const p = [lat, lng];
        if (draft.length >= 3 && map.px(draft[0], p) < 14) { finish(); return; }
        draft.push(p);
        draftLayer.clear();
        draftLayer.line(draft, { strokeOpacity: 0.7 });
        draft.forEach((d) => draftLayer.dot(d));
    });
    // البحث يحرك الخريطة، وفي وضع «حدد موقع المحل» يضع المحل في النتيجة
    mapSearch(box.querySelector('[data-map-search]'), map, (lat, lng) => { if (mode === 'shop') { setShop(lat, lng); setMode(null); } });
    draw();
    fit();
}

// الخريطة تُنشأ وهي ظاهرة (مخفية داخل شرط مطوي تكون بلا أبعاد)
document.querySelectorAll('[data-zone-editor]').forEach((box) => {
    const io = new IntersectionObserver((es) => { if (es.some((e) => e.isIntersecting)) { io.disconnect(); init(box); } });
    io.observe(box);
});
