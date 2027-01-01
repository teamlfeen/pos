// الطباعة الموحّدة (TAS-2886): window.lfeenPrint(مستند، رابط) يطبع حسب إعداد صندوق هذا الجهاز لكل مستند:
// الطابعة وعدد النسخ والمقاس والطريقة (مباشرة أو معاينة). المباشرة على طابعة محلية أو طابعة شبكة تمر بوسيط الطباعة (QZ Tray)،
// وعلى طابعة موصولة بالجهاز يطبع المتصفح نفسه بلا نافذة ولا برنامج (Web Serial أو WebUSB، TAS-3377: device-printer.js)،
// وعلى طابعة الجهاز تمر بالإطار المخفي (صامتة مع Chrome ‎--kiosk-printing). إن فشلت الطباعة المباشرة تُفتح نافذة الطباعة فورًا مع تنبيه،
// فلا يتأخر الكاشير. وكل نتيجة تُسجَّل في سجل الطباعة. والجهاز الذي فيه الوسيط يطبع طابور تذاكر أقسام المطبخ في فرعه.
const REG_KEY = 'lfeen.print.register';
const csrf = () => document.querySelector('meta[name=csrf-token]')?.content || '';
const post = (url, data) => fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(data) });
const abs = (u) => new URL(u, location.href).href;
const wait = (ms) => new Promise((r) => setTimeout(r, ms));

// ===== الإعداد: من نقطة البيع (window.PRINT_CFG)، وإلا من صندوق آخر نقطة بيع فُتحت على هذا الجهاز =====
let cfgPromise = null;
const config = () => {
    if (window.PRINT_CFG) return Promise.resolve(window.PRINT_CFG);
    const reg = localStorage.getItem(REG_KEY), url = document.body?.dataset.printConfig;
    if (!reg || !url) return Promise.resolve(null);
    const cached = JSON.parse(sessionStorage.getItem(REG_KEY + '.cfg') || 'null');
    if (cached && cached.at > Date.now() - 300000 && cached.cfg?.register === reg) return Promise.resolve(cached.cfg);
    cfgPromise ??= fetch(url + '?register=' + encodeURIComponent(reg), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then((r) => (r.ok ? r.json() : null)).catch(() => null)
        .then((cfg) => { cfgPromise = null; if (cfg) sessionStorage.setItem(REG_KEY + '.cfg', JSON.stringify({ at: Date.now(), cfg })); return cfg; });
    return cfgPromise;
};

// ===== وسيط الطباعة QZ Tray: يُحمَّل عند الحاجة فقط، والفشل يُتذكر 30 ثانية فلا ينتظر الكاشير في كل طباعة =====
// qzReady = اكتملت المصافحة مع الوسيط (الشهادة والإصدار). مقبس فُتح مع خدمة أخرى على منفذ الوسيط ولم يُكمل المصافحة
// يبدو «نشطًا» للمكتبة، فتنهار الطباعة بخطأ داخلي (versionCompare)؛ لذلك لا يُعتمد إلا اتصال اكتمل (TAS-2886)
let qzLib = null, qzDown = 0, qzReady = false;
const qz = async (cfg) => {
    if (Date.now() - qzDown < 30000) throw new Error(__('وسيط الطباعة غير متصل على هذا الجهاز.'));
    try {
        if (!qzLib) {
            qzLib = (await import('qz-tray')).default;
            qzLib.api.setPromiseType((r) => new Promise(r));
            qzLib.security.setSignatureAlgorithm('SHA512');
            qzLib.security.setCertificatePromise((resolve) => fetch(cfg.cert_url, { credentials: 'same-origin' }).then((r) => (r.ok ? r.text() : '')).then(resolve, () => resolve('')));
            qzLib.security.setSignaturePromise((req) => (resolve) => post(cfg.sign_url, { request: req }).then((r) => (r.ok ? r.text() : '')).then(resolve, () => resolve('')));
        }
        if (qzReady && qzLib.websocket.isActive()) return qzLib;
        qzReady = false;
        if (qzLib.websocket.isActive()) await Promise.race([qzLib.websocket.disconnect().catch(() => {}), wait(500)]);
        await Promise.race([qzLib.websocket.connect({ retries: 0, delay: 0 }), wait(3000).then(() => { throw new Error('timeout'); })]);
        qzReady = true;
        return qzLib;
    } catch (e) {
        qzDown = Date.now();
        if (qzLib?.websocket.isActive()) qzLib.websocket.disconnect().catch(() => {}); // لا يبقى مقبس معلّق بلا مصافحة
        throw new Error(__('وسيط الطباعة غير متصل على هذا الجهاز.'));
    }
};

// صفحة المستند كما يراها المتصفح (بجلسة المستخدم)، بلا سكربتاتها، وروابطها النسبية من الموقع.
// pre = نص المستند جاهزًا (الإيصال مع رد إصدار الفاتورة، TAS-3643) فلا يُطلب من الخادم
const clean = (text) => text.replace(/<script\b[\s\S]*?<\/script>/gi, '').replace(/<head([^>]*)>/i, `<head$1><base href="${location.origin}/">`);
const html = async (url, pre) => {
    if (pre) return clean(pre);
    const u = new URL(abs(url)); u.searchParams.delete('autoprint');
    const r = await fetch(u, { credentials: 'same-origin' });
    if (!r.ok) throw new Error(__('تعذر تحميل المستند (:s).').replace(':s', r.status));
    return clean(await r.text());
};

// عرض الورق بالملم (للطابعة المحلية) وبالنقاط (لطابعة الشبكة الحرارية بدقة 203 نقطة/بوصة)
const MM = { thermal80: 72, thermal58: 48, a4: 210, label: 50 };
const DOTS = { thermal80: 576, thermal58: 384 };
const viaQz = async (cfg, printer, url, copies, pre) => {
    const [q, doc] = await Promise.all([qz(cfg), html(url, pre)]);
    if (printer.connection === 'network') {
        const c = q.configs.create({ host: printer.host, port: +printer.port || 9100 }, { copies });
        await q.print(c, [
            { type: 'raw', format: 'html', flavor: 'plain', data: doc, options: { language: 'ESCPOS', dotDensity: 'double', pageWidth: DOTS[printer.paper] || 576 } },
            { type: 'raw', format: 'command', flavor: 'plain', data: '\n\n\n\x1D\x56\x41\x10' }, // تغذية ثم قص الورق
        ]);
        return 'network';
    }
    const c = q.configs.create(printer.device, { copies, units: 'mm', scaleContent: true, margins: 0 });
    await q.print(c, [{ type: 'pixel', format: 'html', flavor: 'plain', data: doc, options: { pageWidth: MM[printer.paper] || 72 } }]);
    return 'qz';
};

// الطابعة الموصولة بالجهاز: الوحدة تُحمَّل عند أول طباعة عليها، وربطها محفوظ في هذا الجهاز
const DEVICE_KEY = 'lfeen.print.device.';
const device = () => import('./device-printer.js');
const pairedHere = (cfg) => Object.values(cfg?.printers || {}).filter((p) => p.connection === 'device' && localStorage.getItem(DEVICE_KEY + p.id)).map((p) => p.id);
const direct = (cfg, printer, url, copies, pre, head = false) => (printer.connection === 'device' ? device().then((m) => m.print(printer, url, copies, pre, head)) : viaQz(cfg, printer, url, copies, pre));

// المقاس في رابط المستند (الفاتورة والسندات تقبل format وwidth)
const sized = (url, format) => {
    const u = new URL(abs(url));
    if (format === 'a4') { u.searchParams.set('format', 'a4'); u.searchParams.delete('width'); }
    else if (format === '80' || format === '58') { u.searchParams.set('format', 'thermal'); u.searchParams.set('width', format); }
    return u.href;
};
const withAutoprint = (url) => { const u = new URL(abs(url)); u.searchParams.set('autoprint', '1'); return u.href; };
const withoutAutoprint = (url) => { const u = new URL(abs(url)); u.searchParams.delete('autoprint'); return u.href; };

const log = (cfg, data) => (cfg?.log_url ? post(cfg.log_url, { register: cfg.register, ...data }).catch(() => {}) : Promise.resolve());
// سبب الفشل للكاشير: رسائلنا كما هي، وأخطاء المكتبات والمتصفح البرمجية (TypeError…) تصير رسالة مفهومة لا نصًا خامًا بالإنجليزية (TAS-2886)
const why = (e, printer) => {
    if (e && !(e instanceof TypeError || e instanceof ReferenceError || e instanceof RangeError || e instanceof SyntaxError) && e.message) return String(e.message);
    return printer?.connection === 'network'
        ? __('تعذر الوصول إلى الطابعة :h عبر وسيط الطباعة. تأكد أن الوسيط يعمل على هذا الجهاز وأن الطابعة موصولة بالشبكة.').replace(':h', `${printer.host}:${+printer.port || 9100}`)
        : __('تعذرت الطباعة المباشرة. تأكد أن وسيط الطباعة يعمل على هذا الجهاز وأن الطابعة موصولة.');
};
// المستند ملف PDF؟ {pdf: base64} إن كان، وإلا {} فيُطبع كصفحة
const pdfOf = async (url) => {
    const r = await fetch(abs(url), { credentials: 'same-origin' });
    if (!r.ok) throw new Error(String(r.status));
    if (!/pdf/i.test(r.headers.get('content-type') || '')) return {};
    const b = new Uint8Array(await r.arrayBuffer());
    let s = '';
    for (let i = 0; i < b.length; i += 32768) s += String.fromCharCode(...b.subarray(i, i + 32768));
    return { pdf: btoa(s) };
};
// داخل تطبيق «لفين plus» (TAS-3779): المستند الذي يعرفه التطبيق يُرسل إليه فيطبعه فورًا على طابعته المحفوظة (قناة LfeenPrint في WebPageScreen)
const APP_DOCS = {
    invoice: ['invoice', /^\/invoices\/([a-z0-9]{20})\/print$/],
    pick_list: ['pick-list', /^\/online-orders\/([a-z0-9]{20})\/pick-list$/],
    waybill: ['waybill', /^\/online-orders\/([a-z0-9]{20})\/shipping-label$/],
};
// المستندات التي اختير لها طابعة في التطبيق (window.LfeenPrintKinds، طابعة البوليصات وحدها تكفي للبوليصة)؛ النسخ الأقدم لا ترسلها
const appTakes = (doc) => !Array.isArray(window.LfeenPrintKinds) || window.LfeenPrintKinds.includes(APP_DOCS[doc]?.[0]);
// داخل التطبيق بلا طابعة للبوليصة: ملفها PDF لا يُعرض في إطار WebView (يعيد طلبه بلا توقف، بلاغ حسن 23/12)، فيُطلب اختيار الطابعة
const appNeedsPrinter = (doc) => Boolean(window.LfeenApp) && doc === 'waybill' && !(window.LfeenPrint && appTakes(doc));
const appPrint = (doc, url) => {
    if (!window.LfeenPrint || !APP_DOCS[doc] || !appTakes(doc)) return false;
    const u = new URL(abs(url)), m = u.pathname.match(APP_DOCS[doc][1]);
    if (!m) return false;
    window.LfeenPrint.postMessage(JSON.stringify({ kind: APP_DOCS[doc][0], key: m[1], copy: u.searchParams.get('copy') || null }));
    return true;
};
const DOC_NAMES = { invoice: 'الفاتورة', refund: 'المرتجع', voucher: 'السند', release_slip: 'ورقة الفسح', kitchen: 'تذكرة المطبخ', restaurant_bill: 'فاتورة الطاولة', label: 'الملصقات', z_report: 'تقرير الوردية', pick_list: 'قائمة التجهيز', waybill: 'البوليصة', test: 'صفحة الاختبار' };

/**
 * lfeenPrint(doc, url, {title, printer, copies, mode, fallback}) → Promise<status>.
 * بلا إعداد صندوق على الجهاز: fallback = 'frame' (الإطار المخفي كما كان) أو 'dialog' (المعاينة كما كانت، الافتراضي).
 * asIs: الرابط بمقاسه كما هو (المقاس الذي اختاره المستخدم في نافذة المعاينة) لا مقاس إعداد المستند.
 * html وhtmlFormat: نص المستند جاهزًا بمقاسه (80 أو 58 أو a4)، يُطبع فورًا بلا طلب ثانٍ إن طابق مقاس إعداد المستند (TAS-3643).
 */
window.lfeenPrint = async (doc, url, opts = {}) => {
    if (appPrint(doc, url)) return 'sent';
    if (appNeedsPrinter(doc)) {
        window.toast?.(__('اختر طابعة البوليصات في التطبيق من «الطابعات»، ثم اطبع البوليصة من «طلباتي».'), 'warning');
        return 'blocked';
    }
    const cfg = await config();
    const s = cfg?.docs?.[doc] || {};
    const printer = opts.printer || (s.printer_id ? cfg?.printers?.[s.printer_id] : null);
    const copies = Math.max(1, Math.min(5, +(opts.copies || s.copies || 1)));
    const mode = opts.mode || s.mode || (opts.fallback === 'frame' ? 'direct' : 'preview');
    const target = s.format && cfg?.docs?.[doc] && !opts.asIs ? sized(url, s.format) : abs(url);
    const pre = opts.html && !opts.asIs && s.format && s.format === opts.htmlFormat ? opts.html : null;
    const title = opts.title || __(DOC_NAMES[doc] || 'المستند');
    const base = { printer_id: printer?.id || null, document: doc, title, url: target, copies };
    // البوليصة قد تكون ملف الشركة (PDF، TAS-3779): يُطبع على طابعة معرّفة في الجهاز عبر الوسيط، وإلا من نافذة الطباعة
    if (doc === 'waybill' && mode !== 'preview') {
        const file = await pdfOf(target).catch(() => ({ failed: true }));
        if (file.pdf || file.failed) {
            if (file.pdf && printer?.connection === 'local') {
                try {
                    const q = await qz(cfg);
                    await q.print(q.configs.create(printer.device, { copies, units: 'mm', scaleContent: true, margins: 0 }), [{ type: 'pixel', format: 'pdf', flavor: 'base64', data: file.pdf }]);
                    log(cfg, { ...base, status: 'printed', via: 'qz' });
                    return 'printed';
                } catch (e) {
                    window.toast?.(__('تعذرت الطباعة على «:p»: :e. فُتحت نافذة الطباعة.').replace(':p', printer.name).replace(':e', why(e, printer).replace(/[.\s]+$/, '')), 'warning');
                }
            }
            window.printDialog.open(withoutAutoprint(target));
            if (cfg) log(cfg, { ...base, status: 'preview', via: 'dialog' });
            return 'preview';
        }
    }
    if (mode === 'preview') {
        window.printDialog.open(withoutAutoprint(target));
        if (cfg) log(cfg, { ...base, status: 'preview', via: 'dialog' });
        return 'preview';
    }
    if (printer && printer.connection !== 'browser') {
        try {
            const via = await direct(cfg, printer, target, copies, pre, doc === 'invoice' && Boolean(pre));
            log(cfg, { ...base, status: 'printed', via });
            return 'printed';
        } catch (e) {
            // الفشل لا يؤخر الكاشير: نافذة الطباعة فورًا وتنبيه بالسبب
            window.printDialog.open(withoutAutoprint(target)); // النافذة أولًا فيظهر التنبيه فوقها
            window.toast?.(__('تعذرت الطباعة على «:p»: :e. فُتحت نافذة الطباعة.').replace(':p', printer.name).replace(':e', why(e, printer).replace(/[.\s]+$/, '')), 'warning');
            log(cfg, { ...base, status: 'fallback', via: 'dialog', error: why(e, printer).slice(0, 400) });
            return 'fallback';
        }
    }
    for (let i = 0; i < copies; i++) { if (i) await wait(2500); window.printFrame(withAutoprint(target), pre); }
    // تطبيق سطح المكتب يطبع مباشرة على طابعته المحفوظة، والمتصفح يعرض نافذته (BUG-3716): يُميَّزان في السجل
    const desktop = Boolean(window.sabeelDesktop);
    if (cfg) log(cfg, { ...base, status: 'sent', via: desktop ? 'desktop' : 'browser' });
    if (!desktop) browserHint();
    return 'sent';
};

// لحظة «إصدار الفاتورة» (TAS-3643): الطابعة الموصولة بالجهاز تبدأ برأس الإيصال قبل رد الخادم، ويُكمل lfeenPrint الباقي.
// format: المقاس الذي طُلب به الإيصال مع الإصدار؛ لا يُرسل الرأس إلا إن طابق مقاس الطابعة فيكمل عليه الإيصال نفسه
window.lfeenPrint.prime = async (doc, format) => {
    try {
        const cfg = window.PRINT_CFG, s = cfg?.docs?.[doc];
        const printer = s?.printer_id ? cfg.printers?.[s.printer_id] : null;
        if (!printer || printer.connection !== 'device' || s.mode === 'preview' || !format || s.format !== format) return false;
        if (!localStorage.getItem(DEVICE_KEY + printer.id)) return false;
        return await (await device()).prime(printer);
    } catch { return false; }
};

// طابعة الجهاز من المتصفح تمر بنافذة الطباعة دائمًا: يُشرح للكاشير مرة كل أسبوع على الجهاز كيف يطبع دونها
const HINT_KEY = 'lfeen.print.browserHint';
const browserHint = () => {
    if (!matchMedia('(min-width: 640px)').matches || +localStorage.getItem(HINT_KEY) > Date.now() - 7 * 864e5) return; // التطبيق للحاسب لا للجوال
    localStorage.setItem(HINT_KEY, String(Date.now()));
    setTimeout(() => window.toast?.(__('للطباعة الفورية دون نافذة الطباعة: أضف طابعة الإيصالات في «الطابعات» بنوع «موصولة بهذا الجهاز» واربطها، فيطبع المتصفح عليها مباشرة دون أي برنامج. وتطبيق LFEEN POS خيار آخر.'), 'warning'), 1500);
};

// روابط الطباعة في كل الصفحات: المستندات التي لها إعداد في صندوق الجهاز تتبعه (app.js يسأل قبل فتح المعاينة)
const DOC_OF = [
    [/^\/invoices\/[^/]+\/print$/, 'invoice'],
    [/^\/invoices\/[^/]+\/receipt$|\/release-slip|\/slips(\/|$)/, 'release_slip'],
    [/^\/vouchers\/\d+\/?$|^\/deposits\/[^/]+\/voucher$|\/vouchers\/[^/]+\/print$/, 'voucher'],
    [/^\/sessions\/[^/]+\/report$/, 'z_report'],
    [/\/tickets\/[^/]+\/print$/, 'kitchen'],
    [/\/bill$/, 'restaurant_bill'],
    [/^\/online-orders\/[^/]+\/pick-list$/, 'pick_list'],
    [/^\/online-orders\/[^/]+\/shipping-label$/, 'waybill'],
];
window.lfeenPrint.docOf = (href) => {
    try { const p = new URL(href, location.href).pathname; return DOC_OF.find(([re]) => re.test(p))?.[1] || null; } catch { return null; }
};
// يُستدعى من معالج روابط الطباعة: true = تولّاها (مستند معروف وجهاز له صندوق)
window.lfeenPrint.route = (href) => {
    const doc = window.lfeenPrint.docOf(href);
    if (!doc || !(window.PRINT_CFG || localStorage.getItem(REG_KEY) || (window.LfeenPrint && APP_DOCS[doc]) || appNeedsPrinter(doc))) return false;
    window.lfeenPrint(doc, href);
    return true;
};
// زر «طباعة» في نافذة المعاينة (TAS-3387): طابعة المستند المضبوطة في صندوق الجهاز إن ناسبت مقاس المعاينة
// (A4 على طابعة A4، والحراري على الحرارية)، وإلا null فيطبع المتصفح الإطار نفسه
window.lfeenPrint.printerFor = async (href) => {
    const doc = window.lfeenPrint.docOf(href), cfg = doc ? await config() : null;
    const s = cfg?.docs?.[doc], printer = s?.printer_id ? cfg?.printers?.[s.printer_id] : null;
    if (!printer || printer.connection === 'browser' || printer.paper === 'label') return null;
    const a4 = new URL(abs(href)).searchParams.get('format') === 'a4';
    return (printer.paper === 'a4') === a4 ? { doc, printer } : null;
};
window.lfeenPrint.remember = (register) => { if (register) localStorage.setItem(REG_KEY, register); };

// ===== الطابور: جهاز فيه الوسيط يأخذ تذاكر فرعه على طابعات الشبكة (والمحلية التي عليه)، والجهاز المربوطة به طابعة يأخذ تذاكرها، فيطبعها ويرد بالنتيجة =====
window.lfeenPrint.agent = (cfg) => {
    if (!cfg?.agent || !cfg.claim_url || window.lfeenPrint.agentOn) return;
    window.lfeenPrint.agentOn = true;
    let local = null, busy = false, warned = {};
    const tick = async () => {
        if (busy) return;
        busy = true;
        try {
            const needQz = Object.values(cfg.printers || {}).some((p) => p.connection === 'local' || p.connection === 'network');
            const q = needQz ? await qz(cfg).catch(() => null) : null, devices = pairedHere(cfg);
            if (!q && !devices.length) throw new Error('idle');
            if (q) local ??= await q.printers.find().catch(() => []);
            const r = await post(cfg.claim_url, { branch: cfg.branch, local: [].concat(local || []), device: devices, agent: Boolean(q) });
            const { jobs = [] } = r.ok ? await r.json() : {};
            for (const j of jobs) {
                let status = 'printed', error = null, via = null;
                try { via = await direct(cfg, j.printer, j.url, j.copies || 1); } catch (e) { status = 'failed'; error = why(e, j.printer).slice(0, 400); }
                await post(j.result_url, { status, error, via }).catch(() => {});
                if (status === 'failed' && !warned[j.printer?.id]) {
                    warned[j.printer?.id] = true; setTimeout(() => delete warned[j.printer?.id], 60000);
                    window.toast?.(__('تعذرت طباعة «:t» على «:p». ستُعاد المحاولة تلقائيًا.').replace(':t', j.title || '').replace(':p', j.printer?.name || ''), 'error');
                }
            }
        } catch { /* لا وسيط ولا طابعة مربوطة على هذا الجهاز: يطبعها جهاز آخر في الفرع */ }
        busy = false;
    };
    tick();
    setInterval(tick, 5000);
};

// نقطة البيع وشاشة المطبخ تمرران إعدادهما، فيبدأ الطابور إن كان في الفرع طابعة تحتاج الوسيط
addEventListener('DOMContentLoaded', () => {
    if (window.PRINT_CFG?.register) window.lfeenPrint.remember(window.PRINT_CFG.register);
    if (window.PRINT_CFG?.agent) window.lfeenPrint.agent(window.PRINT_CFG);
});

// وسيط الطباعة على هذا الجهاز وأسماء طابعاته (صفحة الطابعات)، ويرفض إن لم يكن متصلًا
window.lfeenPrint.probe = async (cfg) => { qzDown = 0; const q = await qz(cfg); return [].concat(await q.printers.find().catch(() => [])); };

// اختبار طابعة من صفحة الطابعات: يطبع صفحة الاختبار مباشرة عليها ويعرض النتيجة
window.lfeenPrint.test = async (printer, url, cfg) => {
    const c = { ...(window.PRINT_CFG || {}), ...cfg };
    const base = { printer_id: printer.id, document: 'test', title: __('اختبار «:p»').replace(':p', printer.name), url: abs(url), copies: 1 };
    if (printer.connection === 'browser') {
        window.printFrame(withAutoprint(url));
        log(c, { ...base, status: 'sent', via: 'browser' });
        return { ok: true, message: __('أُرسلت صفحة الاختبار إلى طابعة الجهاز.') };
    }
    try {
        const via = await direct(c, printer, url, 1);
        log(c, { ...base, status: 'printed', via });
        return { ok: true, message: __('طُبعت صفحة الاختبار على «:p».').replace(':p', printer.name) };
    } catch (e) {
        // يُسجَّل الفشل قبل الرد فتصير الطابعة «متعطلة» بسببه في الصفحة
        const message = why(e, printer);
        await log(c, { ...base, status: 'failed', error: message.slice(0, 400) });
        return { ok: false, message };
    }
};

// ===== درج النقود (TAS-3383): يُفتح بنبضة ESC p من طابعة الإيصالات الموصول بها =====
// يعمل على الطابعة الموصولة بالجهاز (Web Serial أو WebUSB) وعلى المحلية والشبكة عبر الوسيط. طابعة الجهاز من المتصفح
// وتطبيق سطح المكتب لا يرسلان أوامر خامًا، فيُفتح الدرج هناك من خيار «فتح الدرج» في تعريف الطابعة نفسها.
const DRAWER_KICK = [0x1b, 0x70, 0x00, 0x19, 0xfa];
const DRAWER_AUTO = 'lfeen.drawer.auto';
window.lfeenPrint.drawerPrinter = (cfg) => {
    const id = cfg?.docs?.invoice?.printer_id;
    return id ? cfg.printers?.[id] || null : null;
};
window.lfeenPrint.drawerSupported = (printer) => Boolean(printer) && printer.connection !== 'browser';
window.lfeenPrint.drawerAuto = (on) => {
    if (on !== undefined) on ? localStorage.setItem(DRAWER_AUTO, '1') : localStorage.removeItem(DRAWER_AUTO);
    return localStorage.getItem(DRAWER_AUTO) === '1';
};
/** فتح الدرج: يُرجع {ok, message}، ولا يرمي خطأ */
window.lfeenPrint.drawer = async (cfgIn) => {
    const cfg = cfgIn || (await config());
    const printer = window.lfeenPrint.drawerPrinter(cfg);
    if (!printer) return { ok: false, message: __('حدّد طابعة للفواتير في هذا الصندوق أولًا، فالدرج يُفتح من الطابعة الموصول بها.') };
    if (!window.lfeenPrint.drawerSupported(printer)) return { ok: false, message: __('طابعة الجهاز من المتصفح لا تفتح الدرج. فعّل «فتح الدرج» في تعريف الطابعة، أو أضفها بنوع «موصولة بهذا الجهاز».') };
    try {
        if (printer.connection === 'device') await device().then((m) => m.raw(printer.id, Uint8Array.from(DRAWER_KICK)));
        else {
            const q = await qz(cfg);
            const c = printer.connection === 'network' ? q.configs.create({ host: printer.host, port: +printer.port || 9100 }) : q.configs.create(printer.device);
            await q.print(c, [{ type: 'raw', format: 'command', flavor: 'plain', data: String.fromCharCode(...DRAWER_KICK) }]);
        }
        return { ok: true, message: __('أُرسل أمر فتح الدرج إلى «:p».').replace(':p', printer.name) };
    } catch (e) {
        return { ok: false, message: why(e, printer) };
    }
};
// حالة طابعة على هذا الجهاز: paired (مربوطة)، online (موصولة الآن أو الوسيط متصل)
window.lfeenPrint.status = async (printer, cfg) => {
    if (!printer) return { state: 'none' };
    if (printer.connection === 'browser') return { state: window.sabeelDesktop ? 'desktop' : 'browser' };
    if (printer.connection === 'device') {
        if (!localStorage.getItem(DEVICE_KEY + printer.id)) return { state: 'unpaired' };
        return { state: (await device().then((m) => m.present(printer.id)).catch(() => false)) ? 'online' : 'offline' };
    }
    try { await qz(cfg); return { state: 'online' }; } catch { return { state: 'agent' }; }
};

// ربط طابعة موصولة بهذا الجهاز (من ضغطة زر في صفحة الطابعات): kind = serial (منفذ COM أو بلوتوث) أو usb
window.lfeenPrint.pair = (printerId, kind, baud) => device().then((m) => m.pair(printerId, kind, baud));
window.lfeenPrint.unpair = (printerId) => device().then((m) => m.unpair(printerId));
window.lfeenPrint.pairing = (printerId) => JSON.parse(localStorage.getItem(DEVICE_KEY + printerId) || 'null');
window.lfeenPrint.deviceSupport = () => ({ serial: 'serial' in navigator, usb: 'usb' in navigator });
