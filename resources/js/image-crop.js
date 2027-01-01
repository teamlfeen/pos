// اقتصاص الصور بمقاس ثابت (TAS-2878): <input type="file" data-crop="1600x500"> أو أكثر من مقاس «800x800,1080x1350».
// اختيار الصورة يفتح نافذة: الإطار ثابت بنسبة المقاس والصورة تتحرك تحته (سحب، وعجلة الفأرة أو قرصة الإصبعين للتكبير، وشريط التكبير)،
// و«اعتماد» يضع الصورة المقصوصة بالمقاس نفسه (WebP) في الحقل ويطلق change من جديد، فتعمل المعاينات وسكربتات الصفحة كما هي.
// «إلغاء» يفرّغ الحقل. data-crop-title عنوان النافذة (اختياري).
// TAS-2922: معاينة حيّة بجانب الإطار بالشكل الذي تظهر به في المتجر (data-crop-shape="circle|rounded|square|wide|rect")، فاتحًا وداكنًا،
// وdata-crop-clear يعرض «خلفية شفافة» (لون الزوايا يُزال كما في محرر الشعار، والناتج PNG).
// TAS-3123: data-crop-clear="auto" يجعل الإزالة مختارة من البداية مع معاينة «قبل» للرجوع إلى الأصل،
// وdata-crop-contain يسمح بتصغير الصورة داخل الإطار (شعار عريض في مربع) فتبقى الأطراف شفافة والناتج PNG.
// TAS-3771: data-crop-original يضيف «الصورة كاملة» بنسبتها الأصلية بلا قص (بنر مصمَّم بنصوصه، يُعرض بنسبة الصورة)،
// وهو المختار أولًا لأنه يطابق نسبة الصورة تمامًا.

import { clearBackground } from './logo-editor.js';

const t = (s) => (window.__ ? window.__(s) : s);
const MAX_ZOOM = 5;

let dlg, stage, img, frame, zoom, info, state;

function sizes(input) {
    return (input.dataset.crop || '').split(',').map((s) => s.trim().split('x').map(Number)).filter(([w, h]) => w > 0 && h > 0);
}

function build() {
    dlg = document.createElement('dialog');
    dlg.className = 'fd m-auto w-full max-w-3xl overflow-hidden rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/60 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100';
    dlg.dataset.cropDialog = '';
    dlg.innerHTML = `
        <div class="flex max-h-[92vh] flex-col">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-6 py-4 dark:border-slate-800">
                <div><h3 class="text-lg font-bold" data-title></h3>
                <p class="mt-0.5 text-xs text-slate-500">${t('اسحب الصورة لتحريكها، وكبّرها بالشريط أو بعجلة الفأرة أو بإصبعين، فيظهر داخل الإطار ما سيُحفظ.')}</p></div>
                <button type="button" data-x class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" aria-label="${t('إغلاق')}">✕</button>
            </div>
            <div class="grid flex-1 gap-5 overflow-y-auto px-6 py-5 md:grid-cols-[1fr_13rem]"><div class="min-w-0">
                <div data-sizes class="mb-3 flex flex-wrap gap-2"></div>
                <div data-stage dir="ltr" class="relative h-64 touch-none select-none overflow-hidden rounded-xl bg-slate-900 sm:h-80" style="cursor:grab">
                    <img data-img alt="" draggable="false" class="pointer-events-none absolute max-w-none origin-top-left">
                    <div data-frame class="pointer-events-none absolute border-2 border-white" style="box-shadow:0 0 0 9999px rgba(0,0,0,.55)">
                        <div class="absolute inset-0 grid grid-cols-3 grid-rows-3 opacity-40">${'<span class="border border-white/40"></span>'.repeat(9)}</div>
                    </div>
                </div>
                <div class="mt-3 flex items-center gap-3" dir="ltr">
                    <span class="text-sm text-slate-500" aria-hidden="true">−</span>
                    <input type="range" data-zoom min="1" max="${MAX_ZOOM}" step="0.01" value="1" class="w-full accent-slate-900 dark:accent-white" aria-label="${t('التكبير')}">
                    <span class="text-sm text-slate-500" aria-hidden="true">+</span>
                    <button type="button" class="btn btn-ghost shrink-0 whitespace-nowrap !px-3 !py-1 text-xs" data-fit>${t('ملء الإطار')}</button>
                </div>
                <label class="mt-3 flex items-center gap-2 text-sm" data-clear-wrap hidden><input type="checkbox" data-clear> ${t('إزالة الخلفية (خلفية شفافة)')}</label>
                <p data-info class="mt-2 text-xs text-slate-500" dir="auto"></p>
            </div>
            <div class="space-y-2" data-preview>
                <div class="text-sm font-bold">${t('المعاينة')}</div>
                <div class="grid grid-cols-2 overflow-hidden rounded-lg border border-slate-200 md:grid-cols-1 dark:border-slate-700">
                    <div class="flex h-32 items-center justify-center bg-white p-3"><span data-pv-frame class="block overflow-hidden bg-slate-100"><img data-pv alt="" class="h-full w-full object-cover"></span></div>
                    <div class="flex h-32 items-center justify-center bg-slate-900 p-3"><span data-pv-frame class="block overflow-hidden bg-slate-800"><img data-pv alt="" class="h-full w-full object-cover"></span></div>
                </div>
                <p class="text-xs text-slate-500">${t('كما تظهر في المتجر: الوضع الفاتح والداكن.')}</p>
                <div data-before hidden class="flex items-center gap-2 border-t border-slate-200 pt-2 dark:border-slate-700">
                    <span class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-md border border-slate-200 bg-white dark:border-slate-700"><img data-pv-before alt="" class="max-h-full max-w-full object-contain"></span>
                    <span class="text-xs text-slate-500">${t('قبل إزالة الخلفية. ألغِ الاختيار للرجوع إلى الأصل.')}</span>
                </div>
            </div></div>
            <div class="flex items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-6 py-3 dark:border-slate-800 dark:bg-slate-900/60">
                <button type="button" class="btn btn-ghost" data-x>${t('إلغاء')}</button>
                <button type="button" class="btn btn-primary min-w-24" data-ok>${t('اعتماد')}</button>
            </div>
        </div>`;
    document.body.append(dlg);
    stage = dlg.querySelector('[data-stage]');
    img = dlg.querySelector('[data-img]');
    frame = dlg.querySelector('[data-frame]');
    zoom = dlg.querySelector('[data-zoom]');
    info = dlg.querySelector('[data-info]');
    dlg.querySelectorAll('[data-x]').forEach((b) => b.addEventListener('click', () => dlg.close()));
    dlg.addEventListener('close', () => { if (state && !state.done) { state.input.value = ''; state.input.dispatchEvent(new CustomEvent('crop:cancel', { bubbles: true })); } });
    dlg.querySelector('[data-ok]').addEventListener('click', apply);
    dlg.querySelector('[data-fit]').addEventListener('click', () => { state.z = 1; center(); });
    dlg.querySelector('[data-clear]').addEventListener('change', preview);
    zoom.addEventListener('input', () => zoomAt(+zoom.value));
    stage.addEventListener('pointerdown', down);
    stage.addEventListener('wheel', (e) => { e.preventDefault(); zoomAt(state.z * (e.deltaY < 0 ? 1.08 : 1 / 1.08), e); }, { passive: false });
    new ResizeObserver(() => state && layout()).observe(stage);
}

/** الإطار بأكبر حجم داخل المساحة بنسبة المقاس، وأقل تكبير يغطي الإطار كله */
function layout() {
    const r = stage.getBoundingClientRect(), pad = 20;
    const [W, H] = state.size;
    const fs = Math.min((r.width - pad * 2) / W, (r.height - pad * 2) / H);
    state.f = { w: W * fs, h: H * fs, x: (r.width - W * fs) / 2, y: (r.height - H * fs) / 2 };
    Object.assign(frame.style, { left: `${state.f.x}px`, top: `${state.f.y}px`, width: `${state.f.w}px`, height: `${state.f.h}px` });
    state.base = Math.max(state.f.w / state.iw, state.f.h / state.ih);
    state.min = state.contain ? Math.min(state.f.w / state.iw, state.f.h / state.ih) / state.base : 1;
    zoom.min = String(state.min);
    clamp(); draw();
}

function center() {
    const s = state.base * state.z;
    state.x = state.f.x + (state.f.w - state.iw * s) / 2;
    state.y = state.f.y + (state.f.h - state.ih * s) / 2;
    clamp(); draw();
}

/** الصورة تغطي الإطار (لا فراغ داخله)، وفي وضع الاحتواء تبقى الأصغر منه كلها داخله */
function clamp() {
    const s = state.base * state.z, w = state.iw * s, h = state.ih * s, f = state.f;
    const lim = (v, a, b) => Math.min(Math.max(a, b), Math.max(Math.min(a, b), v));
    state.x = lim(state.x, f.x, f.x + f.w - w);
    state.y = lim(state.y, f.y, f.y + f.h - h);
}

function draw() {
    const s = state.base * state.z;
    Object.assign(img.style, { left: '0', top: '0', width: `${state.iw}px`, height: `${state.ih}px`, transform: `translate(${state.x}px, ${state.y}px) scale(${s})` });
    zoom.value = state.z;
    // الدقة الفعلية: كم بكسلًا من الصورة الأصلية داخل الإطار
    const [W, H] = state.size, srcW = Math.round(state.f.w / s), srcH = Math.round(state.f.h / s);
    const low = srcW < W * 0.75;
    info.textContent = `${t('المقاس')}: \u2066${W}×${H}\u2069` + (low ? ` — ${t('الجزء المختار أصغر من المقاس المقترح (:w×:h)، فقد تظهر الصورة غير حادة.').replace(':w×:h', `\u2066${srcW}×${srcH}\u2069`).replace(':w', srcW).replace(':h', srcH)}` : '');
    info.classList.toggle('text-amber-600', low);
    preview();
}

/** الجزء الظاهر في الإطار على canvas بعرض أقصى، مع إزالة الخلفية إن اختيرت (clear=false للمعاينة «قبل») */
function crop(maxW, clear = clearOn()) {
    const s = state.base * state.z, [W, H] = state.size;
    const sx = (state.f.x - state.x) / s, sy = (state.f.y - state.y) / s, sw = state.f.w / s;
    const k = Math.min(1, sw / W, maxW / W); // لا تكبير لصورة أصغر من المقاس
    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(W * k)); c.height = Math.max(1, Math.round(H * k));
    const g = c.getContext('2d'), r = c.width / sw;
    g.imageSmoothingQuality = 'high';
    // الصورة كلها بموضعها من الإطار: ما خرج عنه يُقص، وما لم يغطّه يبقى شفافًا (وضع الاحتواء)
    const dx = -sx * r, dy = -sy * r;
    g.drawImage(state.el, dx, dy, state.iw * r, state.ih * r);
    if (clear) {
        // لون الخلفية من زوايا الصورة نفسها: في وضع الاحتواء زوايا الإطار شفافة
        const x = Math.max(0, Math.round(dx)), y = Math.max(0, Math.round(dy));
        const w = Math.min(c.width, Math.round(dx + state.iw * r)) - x, h = Math.min(c.height, Math.round(dy + state.ih * r)) - y;
        if (w > 0 && h > 0) {
            const part = Object.assign(document.createElement('canvas'), { width: w, height: h });
            part.getContext('2d').drawImage(c, x, y, w, h, 0, 0, w, h);
            clearBackground(part);
            g.clearRect(x, y, w, h);
            g.drawImage(part, x, y);
        }
    }
    return c;
}

const clearOn = () => !dlg.querySelector('[data-clear-wrap]').hidden && dlg.querySelector('[data-clear]').checked;

let pvFrame = 0;
function preview() {
    cancelAnimationFrame(pvFrame);
    pvFrame = requestAnimationFrame(() => {
        if (!state?.f) return;
        const url = crop(320).toDataURL('image/png'), [W, H] = state.size, side = 96;
        const shape = { circle: 'rounded-full', rounded: 'rounded-2xl', wide: 'rounded-xl', square: 'rounded-none' }[state.input.dataset.cropShape] || 'rounded-md';
        dlg.querySelectorAll('[data-pv]').forEach((p) => { p.src = url; });
        const before = dlg.querySelector('[data-before]');
        before.hidden = !clearOn();
        if (!before.hidden) before.querySelector('img').src = crop(160, false).toDataURL('image/png');
        dlg.querySelectorAll('[data-pv-frame]').forEach((f) => {
            Object.assign(f.style, { width: `${W >= H ? side * (W / H > 2 ? 1.6 : 1) : side * W / H}px`, height: `${W >= H ? side * (W / H > 2 ? 1.6 : 1) * H / W : side}px` });
            f.classList.remove('rounded-full', 'rounded-2xl', 'rounded-xl', 'rounded-none', 'rounded-md');
            f.classList.add(shape);
        });
    });
}

/** التكبير حول نقطة (مؤشر الفأرة أو وسط الإطار) */
function zoomAt(z, e = null) {
    z = Math.min(MAX_ZOOM, Math.max(state.min ?? 1, z));
    const r = stage.getBoundingClientRect();
    const px = e ? e.clientX - r.left : state.f.x + state.f.w / 2, py = e ? e.clientY - r.top : state.f.y + state.f.h / 2;
    const k = z / state.z;
    state.x = px - (px - state.x) * k;
    state.y = py - (py - state.y) * k;
    state.z = z;
    clamp(); draw();
}

const pointers = new Map();
function down(e) {
    if (e.button !== 0 && e.pointerType === 'mouse') return;
    e.preventDefault();
    stage.setPointerCapture(e.pointerId);
    pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    stage.style.cursor = 'grabbing';
    let last = { x: e.clientX, y: e.clientY }, pinch = null;
    const move = (ev) => {
        if (!pointers.has(ev.pointerId)) return;
        pointers.set(ev.pointerId, { x: ev.clientX, y: ev.clientY });
        if (pointers.size === 2) { // قرصة: المسافة بين الإصبعين
            const [a, b] = [...pointers.values()], d = Math.hypot(a.x - b.x, a.y - b.y);
            if (pinch) zoomAt(state.z * d / pinch, { clientX: (a.x + b.x) / 2, clientY: (a.y + b.y) / 2 });
            pinch = d;
            return;
        }
        state.x += ev.clientX - last.x; state.y += ev.clientY - last.y;
        last = { x: ev.clientX, y: ev.clientY };
        clamp(); draw();
    };
    const up = (ev) => {
        pointers.delete(ev.pointerId); pinch = null;
        if (pointers.size) return;
        stage.style.cursor = 'grab';
        stage.removeEventListener('pointermove', move); stage.removeEventListener('pointerup', up); stage.removeEventListener('pointercancel', up);
    };
    if (pointers.size === 1) {
        stage.addEventListener('pointermove', move);
        stage.addEventListener('pointerup', up);
        stage.addEventListener('pointercancel', up);
    }
}

function pickSize(i) {
    state.si = i; state.size = state.sizes[i];
    dlg.querySelectorAll('[data-size]').forEach((b) => b.setAttribute('aria-pressed', String(+b.dataset.size === i)));
    state.z = 1; layout();
    if (state.contain) state.z = state.min; // الشعار كاملًا داخل الإطار أولًا
    center();
}

/** القص بالمقاس المطلوب (أو أصغر إن كانت الصورة أصغر)، ثم يحل محل ملف الحقل */
function apply() {
    const [W, H] = state.size, clear = clearOn() || state.contain, c = crop(W);
    c.toBlob((blob) => {
        if (!blob) return;
        const name = (state.file.name.replace(/\.[^.]+$/, '') || 'image') + '.' + ({ 'image/webp': 'webp', 'image/png': 'png' }[blob.type] || 'jpg');
        const dt = new DataTransfer();
        dt.items.add(new File([blob], name, { type: blob.type }));
        const input = state.input;
        state.done = true;
        input.files = dt.files;
        input._cropped = true;
        input.dataset.cropSize = `${W}x${H}`;
        dlg.close();
        input.dispatchEvent(new Event('change', { bubbles: true }));
        input.dispatchEvent(new CustomEvent('crop:done', { bubbles: true, detail: { width: W, height: H } }));
    }, clear ? 'image/png' : 'image/webp', 0.92);
}

function open(input, file) {
    if (!dlg) build();
    const list = sizes(input);
    const el = new Image();
    el.onload = () => {
        // الصورة كاملة: إطار بنسبتها نفسها (حتى 2400 بكسل عرضًا)، فلا يُقص منها شيء
        const orig = 'cropOriginal' in input.dataset ? list.length : -1;
        if (orig >= 0) { const k = Math.min(1, 2400 / el.naturalWidth); list.push([Math.round(el.naturalWidth * k), Math.round(el.naturalHeight * k)]); }
        state = { input, file, el, iw: el.naturalWidth, ih: el.naturalHeight, sizes: list, z: 1, x: 0, y: 0, done: false, contain: 'cropContain' in input.dataset };
        img.src = el.src;
        dlg.querySelector('[data-title]').textContent = input.dataset.cropTitle || t('اقتصاص الصورة');
        dlg.querySelector('[data-clear-wrap]').hidden = !('cropClear' in input.dataset);
        dlg.querySelector('[data-clear]').checked = input.dataset.cropClear === 'auto';
        const box = dlg.querySelector('[data-sizes]');
        box.innerHTML = list.length > 1 ? list.map(([w, h], i) => `<button type="button" data-size="${i}" ${i === orig ? 'data-size-original' : ''} class="btn btn-ghost !px-3 !py-1 text-xs tabular-nums aria-pressed:!border-slate-900 aria-pressed:!bg-slate-900 aria-pressed:!text-white dark:aria-pressed:!bg-white dark:aria-pressed:!text-slate-900" dir="${i === orig ? 'auto' : 'ltr'}">${i === orig ? t('الصورة كاملة بلا قص') : `${w}×${h}`}</button>`).join('') : '';
        box.querySelectorAll('[data-size]').forEach((b) => b.addEventListener('click', () => pickSize(+b.dataset.size)));
        dlg.showModal();
        // الجوال: الأقرب إلى نسبة الصورة
        const best = orig >= 0 ? orig : list.reduce((bi, [w, h], i) => Math.abs(w / h - el.naturalWidth / el.naturalHeight) < Math.abs(list[bi][0] / list[bi][1] - el.naturalWidth / el.naturalHeight) ? i : bi, 0);
        requestAnimationFrame(() => pickSize(best));
    };
    el.onerror = () => { input.value = ''; (window.toast || alert)(t('تعذّرت قراءة الصورة.'), 'error'); };
    el.src = URL.createObjectURL(file);
}

// قبل سكربتات الصفحة: الملف الأصلي لا يصلها، بل المقصوص بعد «اعتماد»
document.addEventListener('change', (e) => {
    const input = e.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !input.dataset.crop) return;
    if (input._cropped) { input._cropped = false; return; }
    const file = input.files?.[0];
    if (!file || !file.type.startsWith('image/') || !sizes(input).length) return;
    e.stopImmediatePropagation();
    open(input, file);
}, true);
