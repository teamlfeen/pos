// الطباعة المباشرة من المتصفح على طابعة موصولة بالجهاز (TAS-3377)، بلا نافذة طباعة وبلا أي برنامج:
// تُرسم صفحة المستند صورة نقطية بعرض رأس الطابعة (576 نقطة لورق 80 و384 لورق 58)، وتُرسل بأوامر ESC/POS
// عبر Web Serial (منفذ COM: كيبل USB بتعريف المنفذ التسلسلي، أو بلوتوث) أو WebUSB (ماك وأندرويد ولينكس وكروم بوك،
// وفي ويندوز مع تعريف WinUSB). الربط مرة واحدة في كل جهاز من صفحة الطابعات (يتطلب ضغطة من المستخدم)، ثم يتذكره المتصفح.
const PAIR_KEY = 'lfeen.print.device.';
const DOTS = { thermal80: 576, thermal58: 384 };
const MM = { thermal80: 72, thermal58: 48 };
const PX_PER_MM = 96 / 25.4;
const abs = (u) => new URL(u, location.href).href;

export const supported = () => ({ serial: 'serial' in navigator, usb: 'usb' in navigator });

// ===== الربط: ما اختاره المستخدم لهذه الطابعة على هذا الجهاز =====
export const pairing = (printerId) => JSON.parse(localStorage.getItem(PAIR_KEY + printerId) || 'null');
export const pairedIds = () => Object.keys(localStorage).filter((k) => k.startsWith(PAIR_KEY)).map((k) => +k.slice(PAIR_KEY.length)).filter(Boolean);
export const unpair = (printerId) => { localStorage.removeItem(PAIR_KEY + printerId); delete open[printerId]; };

/** يُستدعى من ضغطة زر: kind = serial (منفذ COM أو بلوتوث) أو usb */
export const pair = async (printerId, kind, baudRate = 9600) => {
    if (kind === 'usb') {
        if (!navigator.usb) throw new Error(__('هذا المتصفح لا يدعم الاتصال بطابعات USB. استخدم Chrome أو Edge.'));
        const d = await navigator.usb.requestDevice({ filters: [] });
        localStorage.setItem(PAIR_KEY + printerId, JSON.stringify({ kind, vendor: d.vendorId, product: d.productId, serial: d.serialNumber || null, name: d.productName || '' }));
    } else {
        if (!navigator.serial) throw new Error(__('هذا المتصفح لا يدعم الاتصال بالمنفذ التسلسلي. استخدم Chrome أو Edge على الحاسب.'));
        const p = await navigator.serial.requestPort({ allowedBluetoothServiceClassIds: ['00001101-0000-1000-8000-00805f9b34fb'] });
        const i = p.getInfo();
        localStorage.setItem(PAIR_KEY + printerId, JSON.stringify({ kind: 'serial', vendor: i.usbVendorId ?? null, product: i.usbProductId ?? null, bt: i.bluetoothServiceClassId ?? null, baud: +baudRate || 9600 }));
    }
    delete open[printerId];
    return pairing(printerId);
};

// ===== الاتصال: يبقى مفتوحًا بين الطباعات فلا يتأخر الإيصال التالي =====
const open = {};
const NOT_PAIRED = () => new Error(__('الطابعة غير مربوطة بهذا الجهاز. اربطها من صفحة الطابعات.'));
const connect = async (printerId) => {
    if (open[printerId]) return open[printerId];
    const p = pairing(printerId);
    if (!p) throw NOT_PAIRED();
    if (p.kind === 'usb') {
        if (!navigator.usb) throw NOT_PAIRED();
        const list = await navigator.usb.getDevices();
        const d = list.find((x) => x.vendorId === p.vendor && x.productId === p.product && (!p.serial || x.serialNumber === p.serial));
        if (!d) throw new Error(__('الطابعة غير موصولة بالجهاز أو لم يُسمح بها. أعد ربطها من صفحة الطابعات.'));
        try {
            if (!d.opened) await d.open();
            if (!d.configuration) await d.selectConfiguration(1);
            // واجهة الطابعة (الفئة 7) وإلا أول واجهة لها مخرج bulk
            const ifaces = d.configuration.interfaces.map((i) => ({ i, alt: i.alternate || i.alternates[0] }));
            const pick = ifaces.find(({ alt }) => alt.interfaceClass === 7 && alt.endpoints.some((e) => e.direction === 'out'))
                || ifaces.find(({ alt }) => alt.endpoints.some((e) => e.direction === 'out' && e.type === 'bulk'));
            if (!pick) throw new Error(__('لم يُعثر على منفذ الطباعة في هذا الجهاز.'));
            if (!pick.i.claimed) await d.claimInterface(pick.i.interfaceNumber);
            const ep = pick.alt.endpoints.find((e) => e.direction === 'out').endpointNumber;
            open[printerId] = { write: (bytes) => d.transferOut(ep, bytes), drop: () => d.close().catch(() => {}) };
        } catch (e) {
            // ويندوز يحجز طابعة USB لتعريفها، فلا يصل إليها المتصفح إلا بمنفذ تسلسلي أو تعريف WinUSB
            if (/access|denied|claim|SecurityError|NetworkError/i.test(String(e.name) + ' ' + String(e.message))) {
                throw new Error(__('تعريف الطابعة في الجهاز يمنع المتصفح من الوصول إليها. اربطها بنوع «منفذ تسلسلي أو بلوتوث»، أو ثبّت لها تعريف WinUSB.'));
            }
            throw e;
        }
    } else {
        if (!navigator.serial) throw NOT_PAIRED();
        const ports = await navigator.serial.getPorts();
        const port = ports.find((x) => { const i = x.getInfo(); return p.bt ? i.bluetoothServiceClassId === p.bt : i.usbVendorId === (p.vendor ?? undefined) && i.usbProductId === (p.product ?? undefined); }) || (ports.length === 1 ? ports[0] : null);
        if (!port) throw new Error(__('الطابعة غير موصولة بالجهاز أو لم يُسمح بها. أعد ربطها من صفحة الطابعات.'));
        if (!port.writable) await port.open({ baudRate: p.baud || 9600 });
        const w = port.writable.getWriter();
        open[printerId] = { write: (bytes) => w.write(bytes), drop: () => { try { w.releaseLock(); } catch { /* */ } return port.close().catch(() => {}); } };
    }
    return open[printerId];
};

// ===== رسم الصفحة صورة: الصفحة في إطار مخفي بعرض الورق، ثم SVG ‏foreignObject بخطوطها وصورها مضمّنة =====
const dataCache = new Map();
const dataUrl = (u) => {
    if (u.startsWith('data:')) return Promise.resolve(u);
    if (!dataCache.has(u)) {
        dataCache.set(u, fetch(u, { credentials: 'same-origin' }).then((r) => (r.ok ? r.blob() : null)).then((b) => (b ? new Promise((res) => { const f = new FileReader(); f.onload = () => res(f.result); f.readAsDataURL(b); }) : u)).catch(() => u));
    }
    return dataCache.get(u);
};
const inlineUrls = async (css, base) => {
    const urls = [...new Set([...css.matchAll(/url\((['"]?)([^'")]+)\1\)/g)].map((m) => m[2]).filter((u) => !u.startsWith('data:')))];
    const map = Object.fromEntries(await Promise.all(urls.map(async (u) => [u, await dataUrl(new URL(u, base).href)])));
    return css.replace(/url\((['"]?)([^'")]+)\1\)/g, (m, q, u) => (map[u] ? `url("${map[u]}")` : m));
};

const loadFrame = (url, widthPx, pre) => new Promise((resolve, reject) => {
    const f = document.createElement('iframe');
    f.setAttribute('aria-hidden', 'true');
    f.style.cssText = `position:fixed;left:-10000px;top:0;width:${widthPx}px;height:200px;border:0;visibility:hidden`;
    const u = new URL(abs(url)); u.searchParams.delete('autoprint');
    const t = setTimeout(() => { f.remove(); reject(new Error(__('تعذر تحميل المستند (:s).').replace(':s', 'timeout'))); }, 15000);
    f.onload = async () => {
        clearTimeout(t);
        try { await f.contentDocument.fonts?.ready; await Promise.all([...f.contentDocument.images].map((i) => (i.complete ? null : new Promise((r) => { i.onload = i.onerror = r; })))); } catch { /* */ }
        resolve(f);
    };
    if (pre) f.srcdoc = pre; // الإيصال جاهز مع رد الإصدار (TAS-3643): لا طلب للخادم
    else f.src = u.href;
    document.body.appendChild(f);
});

/** صفحة المستند → أجزاء (كل جزء يُقص بعده) من الصور النقطية بعرض dots */
export const rasterize = async (url, paper, pre) => {
    const dots = DOTS[paper] || 576, mm = MM[paper] || 72;
    const frame = await loadFrame(url, Math.ceil((mm + 12) * PX_PER_MM), pre);
    try {
        const doc = frame.contentDocument;
        if (!doc?.body) throw new Error(__('تعذر تحميل المستند (:s).').replace(':s', '—'));
        // الصفحة كما تُطبع: أنماط الطباعة على الشاشة (إخفاء شريط الأدوات وخط القص، وحاشية الإيصال)، ثم القياس
        for (const s of doc.querySelectorAll('style')) s.textContent = s.textContent.replace(/@media\s+print/g, '@media all').replace(/@page\s*\{[^}]*\}/g, '');
        const fix = doc.createElement('style');
        fix.textContent = 'html,body{background:#fff !important;margin:0}.toolbar,[data-pd-toolbar],.cutline{display:none !important}';
        doc.head.appendChild(fix);
        await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
        const roots = [...doc.querySelectorAll('.r, .paper')];
        if (!roots.length) roots.push(doc.body);
        const win = frame.contentWindow, top = (el) => el.getBoundingClientRect().top + win.scrollY;
        const box = roots[0].getBoundingClientRect();
        const x = box.left - doc.documentElement.getBoundingClientRect().left, y0 = top(roots[0]), w = box.width; // نسبةً إلى html: داخل foreignObject يبدأ من اليسار وإن كانت الصفحة من اليمين
        const y1 = Math.max(...roots.map((el) => top(el) + el.offsetHeight));
        // القص بين الأجزاء التي تبدأ صفحة جديدة عند الطباعة (القسيمة، وإيصال الشبكة)
        const cuts = [...doc.querySelectorAll('.coupon, .r + .r')].map(top).filter((v) => v > y0 && v < y1).sort((a, b) => a - b);
        const W = Math.ceil(win.innerWidth), H = Math.ceil(Math.max(doc.documentElement.scrollHeight, y1));
        const mark = doc.querySelector('[data-print-head]'), headY = mark ? top(mark) : 0; // نهاية رأس الإيصال الثابت (TAS-3643)

        // نسخة الصفحة بلا سكربتات وشريط أدوات، وبأنماط الطباعة، وخطوطها وصورها مضمّنة
        const clone = doc.documentElement.cloneNode(true);
        clone.querySelectorAll('script, link, .toolbar, [data-pd-toolbar], noscript').forEach((n) => n.remove());
        for (const s of clone.querySelectorAll('style')) s.textContent = await inlineUrls(s.textContent, doc.baseURI);
        await Promise.all([...clone.querySelectorAll('img')].map(async (i) => { const src = i.getAttribute('src'); if (src) i.setAttribute('src', await dataUrl(new URL(src, doc.baseURI).href)); i.removeAttribute('srcset'); i.removeAttribute('loading'); }));
        const xhtml = new XMLSerializer().serializeToString(clone);

        const scale = dots / w;
        const cw = dots, ch = Math.ceil((y1 - y0) * scale);
        const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${cw}" height="${ch}" viewBox="${x} ${y0} ${w} ${y1 - y0}"><foreignObject x="0" y="0" width="${W}" height="${H}">${xhtml}</foreignObject></svg>`;
        const img = new Image();
        img.decoding = 'sync';
        await new Promise((res, rej) => { img.onload = res; img.onerror = () => rej(new Error(__('تعذر تجهيز المستند للطباعة.'))); img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg); });
        const canvas = document.createElement('canvas');
        canvas.width = cw; canvas.height = ch;
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, cw, ch);
        ctx.drawImage(img, 0, 0, cw, ch);
        const bounds = [0, ...cuts.map((c) => Math.round((c - y0) * scale)), ch];
        const parts = [];
        for (let i = 0; i < bounds.length - 1; i++) {
            const h = bounds[i + 1] - bounds[i];
            if (h > 4) parts.push({ width: cw, height: h, data: ctx.getImageData(0, bounds[i], cw, h).data });
        }
        const head = Math.round((headY - y0) * scale);
        if (parts[0] && head > 8 && head < parts[0].height) parts.head = head;
        return parts;
    } finally {
        frame.remove();
    }
};

// ===== ESC/POS: صورة نقطية (GS v 0) على شرائح، ثم تغذية وقص =====
const mono = ({ width, height, data }) => {
    const bpr = width >> 3, out = new Uint8Array(bpr * height);
    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            const o = (y * width + x) * 4;
            const lum = (data[o] * 299 + data[o + 1] * 587 + data[o + 2] * 114) / 1000;
            if (data[o + 3] > 64 && lum < 150) out[y * bpr + (x >> 3)] |= 0x80 >> (x & 7);
        }
    }
    // حذف الأسطر البيضاء في الآخر
    let last = height;
    while (last > 0 && out.subarray((last - 1) * bpr, last * bpr).every((b) => !b)) last--;
    return { bpr, height: Math.max(1, last), bits: out };
};
const join = (chunks) => {
    const out = new Uint8Array(chunks.reduce((n, c) => n + c.length, 0));
    let o = 0;
    for (const c of chunks) { out.set(c, o); o += c.length; }
    return out;
};
const band = (chunks, bpr, bits, from, to) => {
    for (let y = from; y < to; y += 256) {
        const h = Math.min(256, to - y);
        chunks.push(Uint8Array.of(0x1d, 0x76, 0x30, 0, bpr & 255, bpr >> 8, h & 255, h >> 8), bits.subarray(y * bpr, (y + h) * bpr));
    }
};
const CUT = () => Uint8Array.of(0x1d, 0x56, 0x41, 0x10); // تغذية ثم قص جزئي
/** skip: أسطر من أول جزء طُبعت مسبقًا (رأس الإيصال، TAS-3643)، فيُكمل بعدها بلا تهيئة تمسح ما في ذاكرة الطابعة */
export const escpos = (parts, skip = 0) => {
    const chunks = skip ? [] : [Uint8Array.of(0x1b, 0x40)]; // تهيئة
    parts.forEach((part, i) => {
        const { bpr, height, bits } = mono(part);
        band(chunks, bpr, bits, i === 0 ? Math.min(skip, height) : 0, height);
        chunks.push(CUT());
    });
    return join(chunks);
};

// ===== رأس الإيصال أولًا (TAS-3643): رأس الفاتورة الثابت (الشعار واسم المتجر ورقمه الضريبي) يُحفظ من آخر فاتورة طُبعت،
// ويُرسل للطابعة لحظة الضغط على «إصدار» فتبدأ الطباعة فورًا، ويُكمل الباقي (الرقم والأصناف ورمز QR) حين يرد الخادم.
// وإن تغيّر الرأس (عُدّل الشعار أو البيانات) يُقص الرأس القديم ويُطبع الإيصال كاملًا. وإن لم تصدر الفاتورة يبقى الرأس لما بعدها.
const HEAD_KEY = 'lfeen.print.head.';
const primed = {};
const sigOf = (bits) => { let h = 2166136261; for (let i = 0; i < bits.length; i++) h = Math.imul(h ^ bits[i], 16777619); return (h >>> 0).toString(36) + ':' + bits.length; };
const headOf = (printer) => {
    try {
        const c = JSON.parse(localStorage.getItem(HEAD_KEY + printer.id) || 'null');
        if (!c || c.paper !== printer.paper) return null;
        return { ...c, bits: Uint8Array.from(atob(c.b64), (ch) => ch.charCodeAt(0)) };
    } catch { return null; }
};
const saveHead = (printer, bpr, rows, bits) => {
    const slice = bits.subarray(0, rows * bpr), sig = sigOf(slice);
    const old = headOf(printer);
    if (old?.sig === sig) return sig;
    let b = ''; for (let i = 0; i < slice.length; i += 8192) b += String.fromCharCode(...slice.subarray(i, i + 8192));
    try { localStorage.setItem(HEAD_KEY + printer.id, JSON.stringify({ paper: printer.paper, bpr, rows, sig, b64: btoa(b) })); } catch { /* */ }
    return sig;
};
/** يُستدعى لحظة «إصدار»: يرسل الرأس المحفوظ للطابعة (مرة واحدة حتى يُكمل إيصال بعده). true = أُرسل أو ينتظر */
export const prime = async (printer) => {
    if (primed[printer.id]) return true;
    const h = headOf(printer);
    if (!h || !pairing(printer.id)) return false;
    const conn = await connect(printer.id);
    const chunks = []; // بلا تهيئة (ESC @): تمسح ذاكرة الطابعة وقد يكون فيها ذيل الإيصال السابق
    band(chunks, h.bpr, h.bits, 0, h.rows);
    primed[printer.id] = h.sig; // قبل الكتابة: طباعة تصل أثناءها تُكمل عليه
    try { await conn.write(join(chunks)); } catch (e) { delete primed[printer.id]; await conn.drop?.(); delete open[printer.id]; throw e; }
    return true;
};

/** طباعة المستند على الطابعة المربوطة: يُرجع 'serial' أو 'usb' للسجل */
export const print = async (printer, url, copies = 1, pre = null, head = false) => {
    const kind = pairing(printer.id)?.kind;
    const [conn, parts] = await Promise.all([connect(printer.id), rasterize(url, printer.paper, pre)]);
    const bytes = escpos(parts);
    // رأس أُرسل لحظة «إصدار»: يُكمل الإيصال بعده إن طابق، وإلا يُقص قبل الطباعة (ومستند آخر على الطابعة يقصّه أيضًا)
    const sent = primed[printer.id];
    delete primed[printer.id];
    let first = bytes;
    if (head && parts.head) {
        const m = mono(parts[0]);
        const sig = m.height >= parts.head ? saveHead(printer, m.bpr, parts.head, m.bits) : null;
        if (sent && sig === sent) first = escpos(parts, parts.head);
        else if (sent) first = join([CUT(), bytes]);
    } else if (sent) first = join([CUT(), bytes]);
    try {
        for (let c = 0; c < copies; c++) {
            const b = c ? bytes : first;
            for (let o = 0; o < b.length; o += 16384) await conn.write(b.subarray(o, o + 16384));
        }
    } catch (e) {
        // انقطع الاتصال (فُصل الكيبل أو أُطفئت الطابعة): يُعاد فتحه في الطباعة التالية
        await conn.drop?.(); delete open[printer.id];
        throw e;
    }
    return kind === 'usb' ? 'usb' : 'serial';
};

/** أوامر خام على الطابعة المربوطة، مثل فتح درج النقود الموصول بمنفذها (TAS-3383) */
export const raw = async (printerId, bytes) => {
    const conn = await connect(printerId);
    try {
        await conn.write(bytes);
    } catch (e) {
        await conn.drop?.(); delete open[printerId];
        throw e;
    }
};

/** الطابعة المربوطة موصولة بالجهاز الآن (بلا طلب إذن): لحالة الطابعة في شاشة إعداد الأجهزة */
export const present = async (printerId) => {
    const p = pairing(printerId);
    if (!p) return false;
    if (p.kind === 'usb') {
        const list = (await navigator.usb?.getDevices?.()) || [];
        return list.some((x) => x.vendorId === p.vendor && x.productId === p.product && (!p.serial || x.serialNumber === p.serial));
    }
    const ports = (await navigator.serial?.getPorts?.()) || [];
    return ports.some((x) => { const i = x.getInfo(); return p.bt ? i.bluetoothServiceClassId === p.bt : i.usbVendorId === (p.vendor ?? undefined) && i.usbProductId === (p.product ?? undefined); }) || ports.length === 1;
};

// فصل الطابعة يُسقط الاتصال المحفوظ
navigator.usb?.addEventListener?.('disconnect', () => { for (const k of Object.keys(open)) if (pairing(k)?.kind === 'usb') delete open[k]; });
navigator.serial?.addEventListener?.('disconnect', () => { for (const k of Object.keys(open)) if (pairing(k)?.kind === 'serial') delete open[k]; });
