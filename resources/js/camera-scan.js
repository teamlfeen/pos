// مسح الباركود بكاميرا الجوال والتابلت (TAS-2850، وTAS-2868): زر داخل أي حقل عليه data-cam-scan يفتح الكاميرا الخلفية بملء الشاشة.
// كل الصيغ (QR وData Matrix وPDF417 وAztec وEAN/UPC وCode128/39/93 وITF وCodabar): BarcodeDetector حين يتوفر (Chrome على Android)،
// وإلا ZXing C++ المترجمة إلى WebAssembly (Safari على iPhone) — أسرع وأدق بكثير من نسخة JS، وتُحمّل من الموقع نفسه عند الحاجة فقط.
// تُقرأ منطقة الإطار بدقة الكاميرا الكاملة (1080p)، والتكبير (بصري إن دعمته الكاميرا وإلا رقمي) يقرّب الباركود الصغير،
// والتركيز مستمر، واللمس يركّز على نقطته، وعلى iPhone تُختار الكاميرا الخلفية متعددة العدسات لتنتقل إلى الماكرو عند الاقتراب.
// طريقة تسليم الرمز للحقل (قيمة data-cam-scan):
//   enter (الافتراضي) = كأنه قارئ باركود: القيمة ثم Enter (وإن لم يعالجه أحد والحقل في نموذج يُرسل النموذج)
//   fill = تعبئة الحقل فقط · lines = سطر جديد في textarea
// data-cam-scan-end="8rem" يزيح الزر عن زر آخر في طرف الحقل (ويبقيه داخله). الحقل يحتاج أبًا موضعه relative.
// الحقل الذي له label يأخذ زر «مسح الباركود» في سطر العنوان بدل داخله.
const FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'code_93', 'itf', 'codabar', 'qr_code', 'data_matrix', 'pdf417', 'aztec'];
const ZOOMS = [1, 2, 3];
const ICON = '<svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2M7 8v8M10 8v8M13 8v8M17 8v8"/></svg>';

// الزر للأجهزة اللمسية التي يتيح متصفحها الكاميرا (HTTPS)؛ ?cam=1 يظهره دائمًا للتجربة
export const camSupported = () => !!navigator.mediaDevices?.getUserMedia && (matchMedia('(pointer: coarse)').matches || /[?&]cam=1\b/.test(location.search));

let dlg, stream, track, timer, detector, zx, target, busy = false, last = { code: '', at: 0 }, zoom = 1, cams = [], hitTimer;
const $ = (s) => dlg.querySelector(s);
const continuous = () => localStorage.getItem('camScanMulti') === '1';
const caps = () => track?.getCapabilities?.() ?? {};

function build() {
    dlg = document.createElement('dialog');
    dlg.className = 'cam-dlg';
    dlg.setAttribute('aria-labelledby', 'camTitle');
    dlg.innerHTML = `
        <div class="relative h-full w-full select-none" data-cam-view>
            <video class="absolute inset-0 h-full w-full origin-center object-cover transition-transform duration-200" playsinline muted autoplay data-cam-video></video>
            <div class="pointer-events-none absolute start-1/2 top-[44%] aspect-[4/3] w-[min(80%,24rem)] -translate-y-1/2 ltr:-translate-x-1/2 rtl:translate-x-1/2" data-cam-frame aria-hidden="true">
                <div class="cam-frame absolute inset-0"><span class="cam-corner"></span><span class="cam-corner"></span><span class="cam-corner"></span><span class="cam-corner"></span><span class="cam-line"></span></div>
            </div>
            <div class="absolute inset-x-0 top-0 flex items-center gap-2 bg-gradient-to-b from-black/70 to-transparent px-3 pb-8 pt-[max(.75rem,env(safe-area-inset-top))]">
                <button type="button" class="cam-ctl shrink-0" data-cam-close aria-label="${__('إغلاق')}"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
                <h3 id="camTitle" class="min-w-0 flex-1 truncate text-center text-base font-bold">${__('مسح الباركود بالكاميرا')}</h3>
                <div class="flex min-w-11 justify-end gap-2">
                <button type="button" class="cam-ctl hidden" data-cam-switch aria-label="${__('تبديل الكاميرا')}" title="${__('تبديل الكاميرا')}"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 8a2 2 0 012-2h2l2-2h6l2 2h2a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><path d="M9 13a3 3 0 015.2-2M15 13a3 3 0 01-5.2 2M14 9v2h-2M10 17v-2h2"/></svg></button>
                <button type="button" class="cam-ctl hidden" data-cam-torch aria-pressed="false" aria-label="${__('الإضاءة')}" title="${__('الإضاءة')}"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg></button>
                </div>
            </div>
            <div class="absolute inset-x-0 bottom-0 flex flex-col items-center gap-3 bg-gradient-to-t from-black/80 to-transparent px-4 pb-[max(1rem,env(safe-area-inset-bottom))] pt-10">
                <p class="max-w-full rounded-full bg-black/55 px-4 py-2 text-center text-sm font-medium backdrop-blur" data-cam-status aria-live="polite"></p>
                <div class="flex items-center gap-1 rounded-full bg-black/45 p-1 backdrop-blur" role="group" aria-label="${__('تكبير')}" data-cam-zooms>
                    ${ZOOMS.map((z) => `<button type="button" class="cam-zoom" dir="ltr" data-cam-zoom="${z}" aria-pressed="false">${z}×</button>`).join('')}
                </div>
                <label class="flex items-center gap-2 text-sm text-white/90"><input type="checkbox" class="size-4 accent-white" data-cam-multi> ${__('مسح متواصل')}</label>
            </div>
            <div class="absolute inset-0 hidden place-items-center bg-slate-950/95 p-8 text-center text-sm leading-6" data-cam-error role="alert"></div>
        </div>`;
    document.body.append(dlg);
    dlg.querySelectorAll('[data-cam-close]').forEach((b) => { b.onclick = () => dlg.close(); });
    dlg.addEventListener('close', stop);
    dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    $('[data-cam-multi]').onchange = (e) => localStorage.setItem('camScanMulti', e.target.checked ? '1' : '0');
    $('[data-cam-torch]').onclick = async (e) => {
        const b = e.currentTarget, on = b.getAttribute('aria-pressed') !== 'true';
        try { await track.applyConstraints({ advanced: [{ torch: on }] }); b.setAttribute('aria-pressed', String(on)); } catch { /* الجهاز لا يدعم */ }
    };
    $('[data-cam-switch]').onclick = () => {
        const id = track?.getSettings?.().deviceId, next = cams[(cams.findIndex((c) => c.deviceId === id) + 1) % cams.length];
        if (next) { localStorage.setItem('camScanDevice', next.deviceId); start(next.deviceId); }
    };
    dlg.querySelectorAll('[data-cam-zoom]').forEach((b) => { b.onclick = () => setZoom(Number(b.dataset.camZoom)); });
    // اللمس يركّز على نقطته (حيث تدعمه الكاميرا)، وقرصة الإصبعين تكبّر
    const view = $('[data-cam-view]');
    view.addEventListener('click', (e) => { if (!e.target.closest('button, label, [data-cam-error]')) focusAt(e); });
    let pinch = null;
    const dist = (t) => Math.hypot(t[0].clientX - t[1].clientX, t[0].clientY - t[1].clientY);
    view.addEventListener('touchstart', (e) => { if (e.touches.length === 2) pinch = { d: dist(e.touches), z: zoom }; }, { passive: true });
    view.addEventListener('touchmove', (e) => { if (pinch && e.touches.length === 2) setZoom(pinch.z * dist(e.touches) / pinch.d, true); }, { passive: true });
    view.addEventListener('touchend', () => { pinch = null; });
}

function status(text, tone = '') {
    const s = $('[data-cam-status]');
    s.textContent = text;
    s.classList.toggle('hidden', !text);
    s.classList.toggle('text-emerald-300', tone === 'ok');
    s.classList.toggle('text-rose-300', tone === 'bad');
}

function fail(text) {
    const box = $('[data-cam-error]');
    box.textContent = text; box.classList.replace('hidden', 'grid');
    status('');
}

async function decoder() {
    if (detector || zx) return;
    if ('BarcodeDetector' in window) {
        try {
            const ok = await window.BarcodeDetector.getSupportedFormats();
            const formats = FORMATS.filter((f) => ok.includes(f));
            // لا نعتمد على مكتشف بلا QR أو بلا الصيغ الخطية الشائعة
            if (formats.includes('qr_code') && formats.includes('ean_13') && formats.includes('code_128')) { detector = new window.BarcodeDetector({ formats }); return; }
        } catch { /* نكمل بـ ZXing */ }
    }
    const [{ prepareZXingModule, readBarcodes }, { default: wasmUrl }] = await Promise.all([import('zxing-wasm/reader'), import('zxing-wasm/reader/zxing_reader.wasm?url')]);
    await prepareZXingModule({ overrides: { locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasmUrl : prefix + path) }, fireImmediately: true });
    const opts = { formats: [], tryHarder: true, tryRotate: true, tryInvert: true, tryDownscale: true, maxNumberOfSymbols: 1 };
    zx = async (canvas) => (await readBarcodes(canvas.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, canvas.width, canvas.height), opts)).find((r) => r.isValid)?.text ?? null;
}

// الكاميرا الخلفية: المحفوظة، ثم متعددة العدسات على iPhone (تنتقل إلى الماكرو للباركود القريب الصغير)، ثم الافتراضية
async function pickCamera() {
    try {
        cams = (await navigator.mediaDevices.enumerateDevices()).filter((d) => d.kind === 'videoinput' && !/front|user|face|أمام/i.test(d.label));
    } catch { cams = []; }
    $('[data-cam-switch]').classList.toggle('hidden', cams.length < 2);
    $('[data-cam-switch]').classList.toggle('grid', cams.length > 1);
    const saved = localStorage.getItem('camScanDevice');
    if (saved && cams.some((c) => c.deviceId === saved)) return saved;
    return (cams.find((c) => /triple|ثلاثي/i.test(c.label)) ?? cams.find((c) => /dual wide|مزدوجة.*(عريض|واسع)/i.test(c.label)))?.deviceId ?? null;
}

async function start(deviceId = null) {
    stream?.getTracks().forEach((t) => t.stop());
    const video = { width: { ideal: 1920 }, height: { ideal: 1080 }, ...(deviceId ? { deviceId: { exact: deviceId } } : { facingMode: { ideal: 'environment' } }) };
    stream = await navigator.mediaDevices.getUserMedia({ audio: false, video });
    track = stream.getVideoTracks()[0];
    const v = $('[data-cam-video]');
    v.srcObject = stream;
    await v.play().catch(() => {});
    const c = caps();
    if (c.focusMode?.includes('continuous')) track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {});
    $('[data-cam-torch]').classList.toggle('hidden', !c.torch);
    $('[data-cam-torch]').classList.toggle('grid', !!c.torch);
    $('[data-cam-torch]').setAttribute('aria-pressed', 'false');
    setZoom(zoom);
}

// التكبير: بصري من الكاميرا إن دعمته، وإلا رقمي (تكبير الصورة وقراءة الجزء الأوسط بدقته الكاملة)
function setZoom(z, smooth = false) {
    const c = caps(), max = c.zoom ? Math.min(c.zoom.max, ZOOMS.at(-1)) : ZOOMS.at(-1);
    zoom = Math.min(max, Math.max(1, smooth ? z : Math.round(z)));
    const video = $('[data-cam-video]');
    if (c.zoom) { track.applyConstraints({ advanced: [{ zoom: Math.max(c.zoom.min, zoom) }] }).catch(() => {}); video.style.transform = ''; }
    else video.style.transform = zoom > 1 ? `scale(${zoom})` : '';
    dlg.querySelectorAll('[data-cam-zoom]').forEach((b) => b.setAttribute('aria-pressed', String(Number(b.dataset.camZoom) === Math.round(zoom))));
}

async function focusAt(e) {
    const view = $('[data-cam-view]').getBoundingClientRect(), x = (e.clientX - view.left) / view.width, y = (e.clientY - view.top) / view.height;
    const ring = document.createElement('span');
    ring.className = 'cam-focus'; ring.style.left = `${x * 100}%`; ring.style.top = `${y * 100}%`;
    $('[data-cam-view]').append(ring); setTimeout(() => ring.remove(), 750);
    const c = caps();
    if (!track || !(c.focusMode || c.pointsOfInterest)) return;
    try {
        await track.applyConstraints({ advanced: [{ pointsOfInterest: [{ x, y }], ...(c.focusMode?.includes('single-shot') ? { focusMode: 'single-shot' } : {}) }] });
        if (c.focusMode?.includes('continuous')) setTimeout(() => track?.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {}), 1500);
    } catch { /* الجهاز لا يدعم */ }
}

export async function openScanner(input) {
    target = input;
    if (!dlg) build();
    $('[data-cam-error]').classList.replace('grid', 'hidden');
    $('[data-cam-multi]').checked = continuous();
    status(__('وجّه الكاميرا إلى الباركود أو رمز QR داخل الإطار'));
    zoom = 1;
    last = { code: '', at: 0 }; // فتح جديد يقرأ الصنف نفسه مرة أخرى
    dlg.showModal();
    const ready = decoder().catch(() => 'fail'); // يُحمّل القارئ مع تشغيل الكاميرا
    try {
        await start(localStorage.getItem('camScanDevice'));
        if (!dlg.open) return stop();
        const best = await pickCamera(); // الأسماء تظهر بعد إذن الكاميرا
        if (best && best !== track.getSettings?.().deviceId) await start(best);
    } catch (e) {
        if (e?.name === 'OverconstrainedError' || e?.name === 'NotFoundError') { localStorage.removeItem('camScanDevice'); try { await start(); } catch { /* يكمل للخطأ */ } }
        if (!stream?.active) {
            return fail(e?.name === 'NotAllowedError' || e?.name === 'SecurityError'
                ? __('لم يُسمح باستخدام الكاميرا. اسمح بها من إعدادات المتصفح لهذا الموقع ثم أعد المحاولة.')
                : (e?.name === 'NotFoundError' || e?.name === 'OverconstrainedError' ? __('لا توجد كاميرا متاحة في هذا الجهاز.') : __('تعذّر تشغيل الكاميرا. أغلق التطبيقات التي تستخدمها ثم أعد المحاولة.')));
        }
    }
    if (!dlg.open) return stop();
    if (await ready === 'fail') return fail(__('تعذّر تحميل قارئ الباركود. تحقق من الاتصال ثم أعد المحاولة.'));
    loop();
}

function stop() {
    clearTimeout(timer); timer = null;
    stream?.getTracks().forEach((t) => t.stop()); stream = null; track = null;
    if (dlg) $('[data-cam-video]').srcObject = null;
}

// منطقة الإطار (مع هامش) بإحداثيات الصورة الأصلية، مع مراعاة object-cover والتكبير الرقمي
function frameRect(video) {
    // مربع العرض (الحاوية) لا الفيديو: تكبير CSS يغيّر مربع الفيديو المرسوم
    const vw = video.videoWidth, vh = video.videoHeight, v = $('[data-cam-view]').getBoundingClientRect(), f = $('[data-cam-frame]').getBoundingClientRect();
    const z = caps().zoom ? 1 : zoom, s = Math.max(v.width / vw, v.height / vh), pad = 0.15;
    const toVideo = (px, py) => [(vw - v.width / s) / 2 + (v.width / 2 + (px - v.width / 2) / z) / s, (vh - v.height / s) / 2 + (v.height / 2 + (py - v.height / 2) / z) / s];
    const [x1, y1] = toVideo(f.left - v.left - f.width * pad, f.top - v.top - f.height * pad);
    const [x2, y2] = toVideo(f.right - v.left + f.width * pad, f.bottom - v.top + f.height * pad);
    const x = Math.max(0, x1), y = Math.max(0, y1);
    return [x, y, Math.max(16, Math.min(vw, x2) - x), Math.max(16, Math.min(vh, y2) - y)];
}

async function loop() {
    if (!stream || !dlg.open) return;
    const video = $('[data-cam-video]');
    let code = null;
    const t0 = performance.now();
    if (!busy && video.readyState >= 2 && video.videoWidth) {
        busy = true;
        try {
            // منطقة الإطار بدقة الكاميرا الكاملة: الباركود الصغير يبقى بأحرف واضحة (وأسرع من الصورة كلها)
            const [x, y, w, h] = frameRect(video);
            const c = loop.canvas ??= document.createElement('canvas');
            // المنطقة الصغيرة (تكبير أو إطار ضيق) تُكبَّر مرتين قبل القراءة: خطوط الباركود الدقيقة تصير أوضح للقارئ
            const up = w < 900 ? 2 : 1;
            c.width = Math.round(w * up); c.height = Math.round(h * up);
            const g = c.getContext('2d', { willReadFrequently: true });
            g.imageSmoothingQuality = 'high';
            g.drawImage(video, x, y, w, h, 0, 0, c.width, c.height);
            code = detector ? (await detector.detect(c))[0]?.rawValue ?? null : await zx(c);
            // كل ثالثة: الصورة كاملة، لباركود خارج الإطار أو كبير يملؤه
            if (!code && detector && (loop.n = (loop.n ?? 0) + 1) % 3 === 0) code = (await detector.detect(video))[0]?.rawValue ?? null;
        } catch { code = null; }
        busy = false;
    }
    if (code) handle(String(code).trim());
    timer = setTimeout(loop, Math.max(0, 70 - (performance.now() - t0)));
}

// تسليم الرمز للحقل كما يسلّمه قارئ الباركود، ثم تحديد النتيجة من أثره على الصفحة
function handle(code) {
    const now = Date.now();
    if (!code || (code === last.code && now - last.at < 2000)) return;
    last = { code, at: now };
    const mode = target.dataset.camScan || 'enter';
    const dialogsBefore = new Set(document.querySelectorAll('dialog[open]'));
    if (mode === 'lines') target.value = [target.value.trim(), code].filter(Boolean).join('\n');
    else target.value = code;
    target.dispatchEvent(new Event('input', { bubbles: true }));
    let handled = true;
    if (mode === 'enter') {
        const ev = new KeyboardEvent('keydown', { key: 'Enter', code: 'Enter', keyCode: 13, which: 13, bubbles: true, cancelable: true });
        handled = !target.dispatchEvent(ev);
        if (!handled && target.form) { target.form.requestSubmit(); return done(code, true, true); }
    } else target.dispatchEvent(new Event('change', { bubbles: true }));
    // فتحت الصفحة نافذة (صنف جديد، وزن، رقم تسلسلي…): نغلق الكاميرا ليكمل المستخدم فيها
    const opened = [...document.querySelectorAll('dialog[open]')].some((d) => d !== dlg && !dialogsBefore.has(d));
    // بقي الرمز في الحقل بعد Enter = لم يُعثر على صنف به (والحقل محدد ليستبدله المسح التالي)
    const miss = mode === 'enter' && handled && target.value.trim() === code;
    if (miss) target.select?.();
    done(code, !miss, opened || mode !== 'enter');
}

function done(code, ok, close) {
    if (window.PREFS?.pos_sounds !== false) window.prefBeep?.(ok ? 'ok' : 'err');
    if (ok) { const f = $('[data-cam-frame]'); f.classList.add('cam-hit'); clearTimeout(hitTimer); hitTimer = setTimeout(() => f.classList.remove('cam-hit'), 700); }
    navigator.vibrate?.(ok ? 60 : [40, 60, 40]);
    if (!ok) return status(__('لا يوجد صنف بالباركود «:x»').replace(':x', '\u2068' + code + '\u2069'), 'bad');
    if (close || !continuous()) return setTimeout(() => dlg.close(), 250); // يرى الإطار الأخضر لحظة
    status(__('تمت الإضافة: :x — امسح التالي').replace(':x', '\u2068' + code + '\u2069'), 'ok');
}

// الحقل الذي له عنوان (label): زر «مسح الباركود» فوقه بجانب العنوان (طلب حسن 09/12: داخل الحقل كان يغطي الرقم).
// بلا عنوان (خانات البحث): الزر داخل الحقل في طرفه، بجهة الحقل نفسه (الباركود dir="ltr" يبدأ من اليسار فالزر يمينه)
const labelOf = (input) => (input.id && document.querySelector(`label[for="${CSS.escape(input.id)}"]`))
    || input.closest('.relative')?.parentElement?.querySelector(':scope > .label') || null;
function attach(input) {
    if (input.dataset.camReady) return;
    input.dataset.camReady = '1';
    if (!camSupported()) return;
    const b = document.createElement('button');
    b.type = 'button';
    b.title = __('مسح الباركود بالكاميرا');
    b.setAttribute('aria-label', __('مسح الباركود بالكاميرا'));
    b.dataset.camBtn = '';
    b.addEventListener('click', (e) => { e.preventDefault(); openScanner(input); });
    const label = input.dataset.camScanEnd ? null : labelOf(input);
    if (label) {
        b.className = 'cam-chip';
        b.innerHTML = ICON.replace('size-5', 'size-4') + `<span>${__('مسح الباركود')}</span>`;
        label.classList.add('cam-label');
        label.append(b);
        return;
    }
    b.className = 'cam-btn';
    b.dir = getComputedStyle(input).direction; // طرف الزر والفراغ له من جهة واحدة
    b.innerHTML = ICON;
    if (input.dataset.camScanEnd) b.style.insetInlineEnd = input.dataset.camScanEnd;
    if (input.tagName === 'TEXTAREA') b.classList.add('cam-btn-top');
    if (input.dataset.camScanEnd) input.style.setProperty('padding-inline-end', `calc(${input.dataset.camScanEnd} + 2.75rem)`, 'important');
    else input.classList.add('cam-pad');
    input.after(b);
}

const scanAll = (root = document) => root.querySelectorAll?.('[data-cam-scan]').forEach(attach);
const boot = () => {
    scanAll();
    // حقول تُبنى لاحقًا بالسكربت (نافذة اختيار الصنف، وسطور الوحدات)
    new MutationObserver((list) => list.forEach((m) => m.addedNodes.forEach((n) => { if (n.nodeType !== 1) return; if (n.matches('[data-cam-scan]')) attach(n); else scanAll(n); }))).observe(document.body, { childList: true, subtree: true });
};
document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', boot) : boot();

// قراءة باركود أو QR من صورة محفوظة (صورة بطاقة العميل في المتجر، TAS-2974): الرمز أو null
export async function scanImage(file) {
    await decoder();
    const bmp = await createImageBitmap(file);
    const k = Math.min(1, 2000 / Math.max(bmp.width, bmp.height));
    const c = document.createElement('canvas');
    c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
    c.getContext('2d', { willReadFrequently: true }).drawImage(bmp, 0, 0, c.width, c.height);
    bmp.close?.();
    const code = detector ? (await detector.detect(c))[0]?.rawValue ?? null : await zx(c);
    return code ? String(code).trim() : null;
}

window.camScan = { open: openScanner, supported: camSupported, image: scanImage };
