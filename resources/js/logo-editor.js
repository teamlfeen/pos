// محرر شعار المنشأة: [data-logo-field] في نافذة بيانات المنشأة.
// اختيار الصورة يفتح نافذة لقصّها (سحب المربع ومقابضه، أو «قص الفراغ تلقائيًا») مع معاينة حيّة للفاتورة والإيصال وبطاقة المحفظة،
// و«اعتماد الشعار» يضع الصورة المقصوصة (PNG بحد 1000 بكسل) في input[name=logo] فيحفظها الخادم كما هي.

const t = (s) => (window.__ ? window.__(s) : s);
const MAX_SIDE = 1000;
const MAX_BYTES = 1000 * 1024;
const MIN_CROP = 12;

let dlg, stage, img, box, previews, state;

function build() {
    dlg = document.createElement('dialog');
    dlg.className = 'fd m-auto w-full max-w-3xl overflow-hidden rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/60 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100';
    dlg.innerHTML = `
        <div class="flex max-h-[92vh] flex-col">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-6 py-4 dark:border-slate-800">
                <div><h3 class="text-lg font-bold">${t('ضبط الشعار')}</h3>
                <p class="mt-0.5 text-xs text-slate-500">${t('اسحب المربع أو أطرافه لتحديد الشعار فقط بلا فراغ زائد، وتظهر النتيجة في المعاينة.')}</p></div>
                <button type="button" data-x class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" aria-label="${t('إغلاق')}">✕</button>
            </div>
            <div class="grid flex-1 gap-5 overflow-y-auto px-6 py-5 md:grid-cols-[1fr_15rem]">
                <div class="min-w-0">
                    <div data-stage dir="ltr" class="relative h-72 touch-none select-none overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700 sm:h-80"
                         style="background:repeating-conic-gradient(#e4e4e7 0 25%,#fff 0 50%) 0 0/16px 16px">
                        <img data-img alt="" draggable="false" class="pointer-events-none absolute max-w-none">
                        <div data-box class="absolute cursor-move border-2 border-white outline outline-1 outline-black/60" style="box-shadow:0 0 0 9999px rgba(0,0,0,.55)">
                            ${['nw', 'ne', 'sw', 'se'].map((h) => `<span data-h="${h}" class="absolute size-4 rounded-full border-2 border-black bg-white" style="${h[0] === 'n' ? 'top' : 'bottom'}:-9px;${h[1] === 'w' ? 'left' : 'right'}:-9px;cursor:${h}-resize"></span>`).join('')}
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <button type="button" class="btn btn-ghost" data-trim>${t('قص الفراغ تلقائيًا')}</button>
                        <button type="button" class="btn btn-ghost" data-full>${t('الصورة كاملة')}</button>
                        <label class="ms-auto flex items-center gap-2 text-sm"><input type="checkbox" data-clear> ${t('خلفية شفافة')}</label>
                    </div>
                    <p data-info class="mt-2 text-xs text-slate-500" dir="auto"></p>
                </div>
                <div class="space-y-3">
                    <div class="text-sm font-bold">${t('المعاينة')}</div>
                    <figure>
                        <div class="grid grid-cols-2 overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700">
                            <div class="flex h-14 items-center justify-center bg-white p-2"><img data-pv="light" alt="" class="logo-img max-h-full max-w-full object-contain"></div>
                            <div class="dark flex h-14 items-center justify-center bg-slate-900 p-2"><img data-pv="dark" alt="" class="logo-img max-h-full max-w-full object-contain"></div>
                        </div>
                        <figcaption class="mt-1 text-xs text-slate-500">${t('رأس النظام: الوضع الفاتح والداكن')}</figcaption>
                    </figure>
                    <figure>
                        <div class="flex h-20 items-center rounded-lg border border-slate-200 bg-white px-3 text-black dark:border-slate-700" dir="rtl">
                            <div class="w-[37%] text-[9px] font-bold leading-tight">${t('فاتورة ضريبية مبسطة')}</div>
                            <div class="grid w-[26%] place-items-center"><img data-pv="a4" alt="" class="max-h-12 max-w-full object-contain"></div>
                            <div class="flex w-[37%] justify-end"><span class="size-9 bg-[repeating-linear-gradient(90deg,#000_0_2px,#fff_2px_4px)]"></span></div>
                        </div>
                        <figcaption class="mt-1 text-xs text-slate-500">${t('رأس فاتورة A4')}</figcaption>
                    </figure>
                    <figure>
                        <div class="mx-auto w-32 rounded-lg border border-slate-200 bg-white px-2 py-2 text-center text-black dark:border-slate-700">
                            <img data-pv="thermal" alt="" class="mx-auto max-h-10 max-w-[90%] object-contain grayscale">
                            <div class="mt-1 h-1 rounded bg-slate-200"></div><div class="mx-auto mt-1 h-1 w-2/3 rounded bg-slate-200"></div>
                        </div>
                        <figcaption class="mt-1 text-center text-xs text-slate-500">${t('الإيصال الحراري')}</figcaption>
                    </figure>
                    <figure>
                        <div class="flex h-14 items-center gap-2 rounded-xl bg-black px-3 text-white" dir="rtl">
                            <span data-pv-tile class="grid size-9 shrink-0 place-items-center overflow-hidden rounded-md bg-white p-0.5"><img data-pv="wallet" alt="" class="max-h-full max-w-full object-contain"></span>
                            <span class="truncate text-xs font-bold" data-pv-name></span>
                        </div>
                        <figcaption class="mt-1 text-xs text-slate-500">${t('بطاقة المحفظة')}</figcaption>
                    </figure>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-6 py-3 dark:border-slate-800 dark:bg-slate-900/60">
                <button type="button" class="btn btn-ghost" data-x>${t('إلغاء')}</button>
                <button type="button" class="btn btn-primary min-w-24" data-ok>${t('اعتماد الشعار')}</button>
            </div>
        </div>`;
    document.body.append(dlg);
    stage = dlg.querySelector('[data-stage]');
    img = dlg.querySelector('[data-img]');
    box = dlg.querySelector('[data-box]');
    previews = [...dlg.querySelectorAll('[data-pv]')];
    dlg.querySelectorAll('[data-x]').forEach((b) => b.addEventListener('click', () => dlg.close()));
    dlg.querySelector('[data-trim]').addEventListener('click', () => setCrop(trimBox()));
    dlg.querySelector('[data-full]').addEventListener('click', () => setCrop({ x: 0, y: 0, w: state.W, h: state.H }));
    dlg.querySelector('[data-clear]').addEventListener('change', render);
    dlg.querySelector('[data-ok]').addEventListener('click', apply);
    stage.addEventListener('pointerdown', drag);
    new ResizeObserver(() => state && layout()).observe(stage);
}

/** الصورة داخل المساحة (contain)، والمربع يُرسم بإحداثيات الصورة × المقياس */
function layout() {
    const r = stage.getBoundingClientRect(), pad = 16;
    state.s = Math.min((r.width - pad * 2) / state.W, (r.height - pad * 2) / state.H, 4);
    state.ox = (r.width - state.W * state.s) / 2;
    state.oy = (r.height - state.H * state.s) / 2;
    Object.assign(img.style, { left: `${state.ox}px`, top: `${state.oy}px`, width: `${state.W * state.s}px`, height: `${state.H * state.s}px` });
    place();
}

function place() {
    const c = state.crop, s = state.s;
    Object.assign(box.style, { left: `${state.ox + c.x * s}px`, top: `${state.oy + c.y * s}px`, width: `${c.w * s}px`, height: `${c.h * s}px` });
}

function setCrop(c) {
    const W = state.W, H = state.H;
    const x = Math.max(0, Math.min(Math.round(c.x), W - MIN_CROP)), y = Math.max(0, Math.min(Math.round(c.y), H - MIN_CROP));
    state.crop = { x, y, w: Math.max(MIN_CROP, Math.min(Math.round(c.w), W - x)), h: Math.max(MIN_CROP, Math.min(Math.round(c.h), H - y)) };
    place();
    render();
}

/** السحب: داخل المربع ينقله، والمقبض يغيّر حجمه من زاويته، وخارج المربع يرسم مربعًا جديدًا */
function drag(e) {
    if (e.button !== 0) return;
    e.preventDefault();
    const r = stage.getBoundingClientRect(), s = state.s;
    const at = (ev) => ({ x: (ev.clientX - r.left - state.ox) / s, y: (ev.clientY - r.top - state.oy) / s });
    const p0 = at(e), c0 = { ...state.crop };
    const handle = e.target.dataset.h || null;
    const mode = handle ? 'resize' : e.target === box ? 'move' : 'new';
    const clamp = (v, max) => Math.max(0, Math.min(v, max));
    stage.setPointerCapture(e.pointerId);
    const move = (ev) => {
        const p = at(ev), dx = p.x - p0.x, dy = p.y - p0.y;
        if (mode === 'move') {
            setCrop({ x: clamp(c0.x + dx, state.W - c0.w), y: clamp(c0.y + dy, state.H - c0.h), w: c0.w, h: c0.h });
        } else {
            // الزاوية الثابتة مقابل المقبض، أو نقطة البداية للمربع الجديد
            const fx = mode === 'new' ? clamp(p0.x, state.W) : handle[1] === 'w' ? c0.x + c0.w : c0.x;
            const fy = mode === 'new' ? clamp(p0.y, state.H) : handle[0] === 'n' ? c0.y + c0.h : c0.y;
            const mx = clamp(p.x, state.W), my = clamp(p.y, state.H);
            setCrop({ x: Math.min(fx, mx), y: Math.min(fy, my), w: Math.abs(mx - fx), h: Math.abs(my - fy) });
        }
    };
    const up = () => { stage.removeEventListener('pointermove', move); stage.removeEventListener('pointerup', up); stage.removeEventListener('pointercancel', up); };
    stage.addEventListener('pointermove', move);
    stage.addEventListener('pointerup', up);
    stage.addEventListener('pointercancel', up);
}

/** حدود الشعار: كل بكسل يختلف عن لون الزاوية (أو عن الشفافية) بهامش صغير حوله */
function trimBox() {
    const { W, H } = state, k = Math.min(1, 800 / Math.max(W, H));
    const w = Math.max(1, Math.round(W * k)), h = Math.max(1, Math.round(H * k));
    const cv = Object.assign(document.createElement('canvas'), { width: w, height: h });
    const cx = cv.getContext('2d', { willReadFrequently: true });
    cx.drawImage(state.image, 0, 0, w, h);
    const d = cx.getImageData(0, 0, w, h).data;
    const bg = [d[0], d[1], d[2], d[3]];
    let x0 = w, y0 = h, x1 = -1, y1 = -1;
    for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
            const i = (y * w + x) * 4, a = d[i + 3];
            const differs = bg[3] < 16 ? a > 24 : a > 24 && Math.abs(d[i] - bg[0]) + Math.abs(d[i + 1] - bg[1]) + Math.abs(d[i + 2] - bg[2]) > 48;
            if (differs) { if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y; }
        }
    }
    if (x1 < 0) return { x: 0, y: 0, w: W, h: H };
    const m = Math.round(Math.max(x1 - x0, y1 - y0) * 0.04) + 1;
    x0 = Math.max(0, x0 - m); y0 = Math.max(0, y0 - m); x1 = Math.min(w - 1, x1 + m); y1 = Math.min(h - 1, y1 + m);
    return { x: x0 / k, y: y0 / k, w: (x1 - x0 + 1) / k, h: (y1 - y0 + 1) / k };
}

/** يجعل لون الخلفية شفافًا: المتصل بالحواف، وكذلك الفراغات داخل الشعار بلون الخلفية نفسه (مثل فتحة حرف P) — طلب حسن 30/11 */
export function clearBackground(cv) {
    const w = cv.width, h = cv.height, cx = cv.getContext('2d', { willReadFrequently: true });
    const im = cx.getImageData(0, 0, w, h), d = im.data;
    const corners = [0, w - 1, (h - 1) * w, h * w - 1].map((p) => p * 4).filter((i) => d[i + 3] > 200);
    if (!corners.length) return;
    const bg = [0, 1, 2].map((k) => Math.round(corners.reduce((s, i) => s + d[i + k], 0) / corners.length));
    const diff = (p) => Math.abs(d[p * 4] - bg[0]) + Math.abs(d[p * 4 + 1] - bg[1]) + Math.abs(d[p * 4 + 2] - bg[2]);
    const seen = new Uint8Array(w * h);
    for (let p = 0; p < w * h; p++) if (d[p * 4 + 3] > 0 && diff(p) < 60) seen[p] = 1;
    for (let p = 0; p < w * h; p++) {
        if (seen[p]) d[p * 4 + 3] = 0;
        else if (diff(p) < 120) {
            // حافة ناعمة: البكسل القريب من لون الخلفية بجوار منطقة مُزالة يصير شبه شفاف
            const x = p % w, n = (x > 0 && seen[p - 1]) || (x < w - 1 && seen[p + 1]) || (p >= w && seen[p - w]) || (p < w * (h - 1) && seen[p + w]);
            if (n) d[p * 4 + 3] = Math.round(d[p * 4 + 3] * (diff(p) - 60) / 60);
        }
    }
    cx.putImageData(im, 0, 0);
}

/** الصورة المقصوصة على canvas بحد 1000 بكسل للضلع الأطول؛ clear = خلفية شفافة، وwhite = بيضاء (لـ JPEG) */
function cropped(clear, white = false) {
    const c = state.crop, k = Math.min(1, MAX_SIDE / Math.max(c.w, c.h));
    const cv = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(c.w * k)), height: Math.max(1, Math.round(c.h * k)) });
    const cx = cv.getContext('2d');
    cx.imageSmoothingQuality = 'high';
    cx.drawImage(state.image, c.x, c.y, c.w, c.h, 0, 0, cv.width, cv.height);
    if (clear) clearBackground(cv);
    if (white) { cx.globalCompositeOperation = 'destination-over'; cx.fillStyle = '#fff'; cx.fillRect(0, 0, cv.width, cv.height); }
    return cv;
}

/** أقل من 3% من البكسلات الظاهرة ملوّنة = شعار بلون واحد (LogoBackground::isMonochrome) */
function isMono(cv) {
    const step = Math.max(1, Math.floor(Math.max(cv.width, cv.height) / 120));
    const d = cv.getContext('2d').getImageData(0, 0, cv.width, cv.height).data;
    let visible = 0, colored = 0;
    for (let y = 0; y < cv.height; y += step) {
        for (let x = 0; x < cv.width; x += step) {
            const i = (y * cv.width + x) * 4;
            if (d[i + 3] < 54) continue;
            visible++;
            if (Math.max(d[i], d[i + 1], d[i + 2]) - Math.min(d[i], d[i + 1], d[i + 2]) > 40) colored++;
        }
    }
    return visible > 0 && colored / visible < 0.03;
}

/**
 * حبر الشعار الخطّي على خلفية شفافة (LogoBackground::ink): 'light' أو 'dark'، والمعبّأ (أكثر من 60% من مساحته ظاهرة) null.
 * الفاتح يظهر أسود فوق الخلفيات الفاتحة (الرأس الفاتح والفاتورة والإيصال) ويبقى كما هو على الداكن (طلب حسن 21/12).
 */
function ink(cv) {
    const step = Math.max(1, Math.floor(Math.max(cv.width, cv.height) / 120));
    const d = cv.getContext('2d').getImageData(0, 0, cv.width, cv.height).data;
    let all = 0, n = 0, sum = 0;
    for (let y = 0; y < cv.height; y += step) {
        for (let x = 0; x < cv.width; x += step) {
            const i = (y * cv.width + x) * 4;
            all++;
            if (d[i + 3] < 54) continue;
            n++;
            sum += 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
        }
    }
    if (!n || n / all > 0.6) return null;
    return sum / n < 128 ? 'dark' : 'light';
}

let frame = 0;
function render() {
    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(() => {
        const cv = cropped(dlg.querySelector('[data-clear]').checked);
        const url = cv.toDataURL('image/png');
        previews.forEach((p) => { p.src = url; });
        // الشعار بلون واحد يظهر أبيض على الداكن وعلى البطاقة بلا مربع (مثل Establishment::logoMono وWallet\Images)
        // والفاتح أسود على الخلفيات الفاتحة، وكما هو على الداكن والبطاقة بلا مربع أبيض يخفيه
        const light = ink(cv) === 'light', mono = !light && isMono(cv);
        ['light', 'a4', 'thermal'].forEach((k) => { dlg.querySelector(`[data-pv="${k}"]`).style.filter = light ? 'brightness(0)' : ''; });
        dlg.querySelector('[data-pv="dark"]').classList.toggle('logo-mono', mono);
        dlg.querySelector('[data-pv="wallet"]').classList.toggle('invert', mono);
        dlg.querySelector('[data-pv-tile]').classList.toggle('bg-white', !mono && !light);
        dlg.querySelector('[data-info]').textContent = `${t('المقاس الناتج')}: ${cv.width} × ${cv.height}`;
    });
}

function apply() {
    const clear = dlg.querySelector('[data-clear]').checked;
    const done = (blob, type) => {
        if (!blob || blob.size > MAX_BYTES) {
            // صورة كبيرة جدًا بعد القص: JPEG بخلفية بيضاء
            if (type === 'image/png') return cropped(clear, true).toBlob((b) => done(b, 'image/jpeg'), 'image/jpeg', 0.9);
            return window.toast?.(t('الشعار كبير جدًا بعد القص، صغّر المساحة المحددة.'), 'error');
        }
        const file = new File([blob], type === 'image/png' ? 'logo.png' : 'logo.jpg', { type });
        const dt = new DataTransfer();
        dt.items.add(file);
        state.field.input.files = dt.files;
        state.field.show(URL.createObjectURL(blob), true);
        dlg.close();
    };
    cropped(clear).toBlob((b) => done(b, 'image/png'), 'image/png');
}

function open(file, field) {
    if (!/^image\/(png|jpe?g|webp)$/.test(file.type)) return window.toast?.(t('اختر صورة PNG أو JPG.'), 'error');
    if (file.size > 15 * 1024 * 1024) return window.toast?.(t('الصورة أكبر من 15 ميجابايت.'), 'error');
    if (!dlg) build();
    const url = URL.createObjectURL(file);
    const image = new Image();
    image.onload = () => {
        state = { image, W: image.naturalWidth, H: image.naturalHeight, field };
        state.crop = { x: 0, y: 0, w: state.W, h: state.H };
        img.src = url;
        dlg.querySelector('[data-clear]').checked = true;
        dlg.querySelector('[data-pv-name]').textContent = field.name();
        dlg.showModal();
        layout();
        setCrop(trimBox());
    };
    image.onerror = () => window.toast?.(t('تعذّرت قراءة الصورة.'), 'error');
    image.src = url;
}

/** الحقل: معاينة الشعار الحالي، وزر الرفع، والإعادة عند فتح النافذة من جديد (form.reset) */
// data-logo-field="<اسم>" لحقل باسم آخر (logo_dark في هوية الفرع)، وdata-src على المعاينة يغيّر الأصل قبل فتح النافذة (openForm → reset)
function init(root) {
    const name = root.dataset.logoField || 'logo';
    const input = root.querySelector(`input[name=${name}]`);
    const preview = root.querySelector('[data-logo-preview]');
    const empty = root.querySelector('[data-logo-empty]');
    const remove = root.querySelector(`input[type=checkbox][name=remove_${name}]`);
    const initial = preview.getAttribute('src');
    const original = () => (preview.dataset.src !== undefined ? preview.dataset.src || null : initial);
    const picker = Object.assign(document.createElement('input'), { type: 'file', accept: 'image/png,image/jpeg,image/webp', hidden: true });
    root.append(picker);
    const field = {
        input,
        name: () => root.closest('form')?.elements.brand_name?.value || root.closest('form')?.elements.name?.value || '',
        show(src, fresh) {
            preview.hidden = !src;
            if (src) preview.src = src;
            empty.hidden = !!src;
            if (fresh && remove) remove.checked = false;
        },
    };
    root.querySelector('[data-logo-pick]').addEventListener('click', () => { picker.value = ''; picker.click(); });
    picker.addEventListener('change', () => picker.files[0] && open(picker.files[0], field));
    root.closest('form')?.addEventListener('reset', () => setTimeout(() => field.show(original(), false)));
    remove?.addEventListener('change', () => { if (remove.checked) { input.value = ''; field.show(null); } else field.show(original()); });
}

document.querySelectorAll('[data-logo-field]').forEach(init);
