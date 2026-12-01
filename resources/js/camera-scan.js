// مسح الباركود بكاميرا الجوال والتابلت (TAS-2850): زر داخل أي حقل عليه data-cam-scan يفتح الكاميرا الخلفية في نافذة بإطار مسح.
// القراءة بـ BarcodeDetector حين يتوفر (Chrome على Android)، وإلا ZXing المضمّنة في البناء (Safari على iPhone) — تُحمّل عند الحاجة فقط.
// طريقة تسليم الرمز للحقل (قيمة data-cam-scan):
//   enter (الافتراضي) = كأنه قارئ باركود: القيمة ثم Enter (وإن لم يعالجه أحد والحقل في نموذج يُرسل النموذج)
//   fill = تعبئة الحقل فقط · lines = سطر جديد في textarea
// data-cam-scan-end="8rem" يزيح الزر عن زر آخر في طرف الحقل. الحقل يحتاج أبًا موضعه relative.
const FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'code_93', 'itf', 'codabar', 'qr_code', 'data_matrix'];
const ICON = '<svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2M7 8v8M10 8v8M13 8v8M17 8v8"/></svg>';

// الزر للأجهزة اللمسية التي يتيح متصفحها الكاميرا (HTTPS)؛ ?cam=1 يظهره دائمًا للتجربة
export const camSupported = () => !!navigator.mediaDevices?.getUserMedia && (matchMedia('(pointer: coarse)').matches || /[?&]cam=1\b/.test(location.search));

let dlg, stream, timer, detector, zx, target, busy = false, last = { code: '', at: 0 };
const $ = (s) => dlg.querySelector(s);
const continuous = () => localStorage.getItem('camScanMulti') === '1';

function build() {
    dlg = document.createElement('dialog');
    dlg.className = 'pk-dlg cam-dlg';
    dlg.setAttribute('aria-labelledby', 'camTitle');
    dlg.innerHTML = `
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <h3 id="camTitle" class="text-lg font-bold">${__('مسح الباركود بالكاميرا')}</h3>
            <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" data-cam-close aria-label="${__('إغلاق')}">✕</button>
        </div>
        <div class="p-4">
            <div class="cam-view relative overflow-hidden rounded-2xl bg-black" data-cam-view>
                <video class="block aspect-[4/3] w-full object-cover" playsinline muted autoplay data-cam-video></video>
                <div class="cam-frame pointer-events-none absolute inset-x-[10%] top-1/2 h-[42%] -translate-y-1/2 rounded-xl" aria-hidden="true"><span class="cam-line"></span></div>
                <button type="button" class="absolute bottom-3 end-3 hidden size-10 place-items-center rounded-full bg-black/50 text-white" data-cam-torch aria-pressed="false" aria-label="${__('الإضاءة')}" title="${__('الإضاءة')}">
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg>
                </button>
                <div class="absolute inset-0 hidden place-items-center bg-slate-900/90 p-6 text-center text-sm text-white" data-cam-error role="alert"></div>
            </div>
            <p class="mt-3 min-h-5 text-center text-sm text-slate-500" data-cam-status aria-live="polite">${__('وجّه الكاميرا إلى الباركود داخل الإطار')}</p>
        </div>
        <div class="flex items-center justify-between gap-3 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="size-4" data-cam-multi> ${__('مسح متواصل')}</label>
            <button type="button" class="btn btn-ghost" data-cam-close>${__('إغلاق')}</button>
        </div>`;
    document.body.append(dlg);
    dlg.querySelectorAll('[data-cam-close]').forEach((b) => { b.onclick = () => dlg.close(); });
    dlg.addEventListener('close', stop);
    dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    $('[data-cam-multi]').onchange = (e) => localStorage.setItem('camScanMulti', e.target.checked ? '1' : '0');
    $('[data-cam-torch]').onclick = async (e) => {
        const t = stream?.getVideoTracks()[0], on = e.currentTarget.getAttribute('aria-pressed') !== 'true';
        try { await t.applyConstraints({ advanced: [{ torch: on }] }); e.currentTarget.setAttribute('aria-pressed', on); } catch { /* الجهاز لا يدعم */ }
    };
}

function status(text, tone = '') {
    const s = $('[data-cam-status]');
    s.textContent = text;
    s.className = 'mt-3 min-h-5 text-center text-sm ' + ({ ok: 'font-semibold text-emerald-700 dark:text-emerald-400', bad: 'font-semibold text-rose-600 dark:text-rose-400' }[tone] ?? 'text-slate-500');
}

function fail(text) {
    const box = $('[data-cam-error]');
    box.textContent = text; box.classList.replace('hidden', 'grid');
    status('');
}

async function decoder() {
    if ('BarcodeDetector' in window) {
        try {
            const ok = await window.BarcodeDetector.getSupportedFormats();
            const formats = FORMATS.filter((f) => ok.includes(f));
            if (formats.length) { detector = new window.BarcodeDetector({ formats }); return; }
        } catch { /* نكمل بـ ZXing */ }
    }
    if (!zx) {
        const Z = await import('@zxing/library');
        const hints = new Map([[Z.DecodeHintType.TRY_HARDER, true]]);
        const reader = new Z.MultiFormatReader(); reader.setHints(hints);
        zx = (canvas) => { try { return reader.decode(new Z.BinaryBitmap(new Z.HybridBinarizer(new Z.HTMLCanvasElementLuminanceSource(canvas)))).getText(); } catch { return null; } finally { reader.reset(); } };
    }
}

export async function openScanner(input) {
    target = input;
    if (!dlg) build();
    $('[data-cam-error]').classList.replace('grid', 'hidden');
    $('[data-cam-multi]').checked = continuous();
    $('[data-cam-torch]').classList.replace('grid', 'hidden');
    status(__('وجّه الكاميرا إلى الباركود داخل الإطار'));
    dlg.showModal();
    try {
        stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } } });
    } catch (e) {
        return fail(e?.name === 'NotAllowedError' || e?.name === 'SecurityError'
            ? __('لم يُسمح باستخدام الكاميرا. اسمح بها من إعدادات المتصفح لهذا الموقع ثم أعد المحاولة.')
            : (e?.name === 'NotFoundError' || e?.name === 'OverconstrainedError' ? __('لا توجد كاميرا متاحة في هذا الجهاز.') : __('تعذّر تشغيل الكاميرا. أغلق التطبيقات التي تستخدمها ثم أعد المحاولة.')));
    }
    if (!dlg.open) return stop();
    const video = $('[data-cam-video]');
    video.srcObject = stream;
    await video.play().catch(() => {});
    if (stream.getVideoTracks()[0]?.getCapabilities?.().torch) $('[data-cam-torch]').classList.replace('hidden', 'grid');
    try { await decoder(); } catch { return fail(__('تعذّر تحميل قارئ الباركود. تحقق من الاتصال ثم أعد المحاولة.')); }
    loop();
}

function stop() {
    clearTimeout(timer); timer = null;
    stream?.getTracks().forEach((t) => t.stop()); stream = null;
    if (dlg) $('[data-cam-video]').srcObject = null;
}

async function loop() {
    if (!stream || !dlg.open) return;
    const video = $('[data-cam-video]');
    let code = null;
    if (!busy && video.readyState >= 2 && video.videoWidth) {
        busy = true;
        try {
            if (detector) code = (await detector.detect(video))[0]?.rawValue ?? null;
            else {
                // ZXing على منطقة الإطار فقط: أسرع وأدق
                const w = video.videoWidth, h = video.videoHeight, cw = Math.round(w * 0.8), ch = Math.round(h * 0.5);
                const c = loop.canvas ??= document.createElement('canvas');
                c.width = cw; c.height = ch;
                c.getContext('2d', { willReadFrequently: true }).drawImage(video, (w - cw) / 2, (h - ch) / 2, cw, ch, 0, 0, cw, ch);
                code = zx(c);
            }
        } catch { code = null; }
        busy = false;
    }
    if (code) handle(String(code).trim());
    timer = setTimeout(loop, detector ? 120 : 180);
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
    navigator.vibrate?.(ok ? 60 : [40, 60, 40]);
    if (!ok) return status(__('لا يوجد صنف بالباركود «:x»').replace(':x', '\u2068' + code + '\u2069'), 'bad');
    if (close || !continuous()) return dlg.close();
    status(__('تمت الإضافة: :x — امسح التالي').replace(':x', '\u2068' + code + '\u2069'), 'ok');
}

// الزر داخل الحقل في طرفه (يسار العربية ويمين الإنجليزية)
function attach(input) {
    if (input.dataset.camReady) return;
    input.dataset.camReady = '1';
    if (!camSupported()) return;
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'cam-btn';
    b.title = __('مسح الباركود بالكاميرا');
    b.setAttribute('aria-label', __('مسح الباركود بالكاميرا'));
    b.dataset.camBtn = '';
    b.innerHTML = ICON;
    if (input.dataset.camScanEnd) b.style.insetInlineEnd = input.dataset.camScanEnd;
    if (input.tagName === 'TEXTAREA') b.classList.add('cam-btn-top');
    if (input.dataset.camScanEnd) input.style.setProperty('padding-inline-end', `calc(${input.dataset.camScanEnd} + 2.75rem)`, 'important');
    else input.classList.add('cam-pad');
    input.after(b);
    b.addEventListener('click', () => openScanner(input));
}

const scanAll = (root = document) => root.querySelectorAll?.('[data-cam-scan]').forEach(attach);
const boot = () => {
    scanAll();
    // حقول تُبنى لاحقًا بالسكربت (نافذة اختيار الصنف، وسطور الوحدات)
    new MutationObserver((list) => list.forEach((m) => m.addedNodes.forEach((n) => { if (n.nodeType !== 1) return; if (n.matches('[data-cam-scan]')) attach(n); else scanAll(n); }))).observe(document.body, { childList: true, subtree: true });
};
document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', boot) : boot();

window.camScan = { open: openScanner, supported: camSupported };
