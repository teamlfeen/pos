// جسر أجهزة الشبكة على شبكة المحل (ECR). الخادم لا يصل إلى الجهاز، فالمتصفح:
// ١) يفتح العملية في الخادم  ٢) يرسل المبلغ للجهاز أو لوكيله المحلي  ٣) يرجع بالنتيجة للخادم.
// الصفحة على https، فالمتصفح لا يسمح إلا بـ ws://127.0.0.1 أو wss://؛ لذلك يعمل الجهاز عبر
// وكيل محلي على جهاز الكاشير (WebECR في جيديا) أو عبر wss مباشرة إذا كان الجهاز يدعمه.

const post = async (url, body) => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf || '' }, body: JSON.stringify(body) });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) { const e = new Error(data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'تعذّر الاتصال بالخادم.')); e.data = data; throw e; }
    return data;
};

const STATUS = { approved: 'approved', declined: 'declined', cancelled: 'cancelled', timeout: 'timeout' };

// محادثة WebSocket واحدة: يرسل الطلب وينتظر أول رد نهائي (الأجهزة ترسل أحيانًا رسائل حالة قبله)
function exchange(url, request, { timeout, isFinal, onStatus }) {
    return new Promise((resolve) => {
        let ws, done = false;
        const finish = (r) => { if (done) return; done = true; clearTimeout(timer); try { ws?.close(); } catch {} resolve(r); };
        const timer = setTimeout(() => finish({ status: 'timeout', message: 'انتهت مهلة انتظار الجهاز.' }), timeout * 1000);
        try { ws = new WebSocket(url); } catch { return finish({ status: 'failed', message: 'عنوان الجهاز غير صالح.' }); }
        ws.onopen = () => { onStatus?.('أدخل البطاقة أو قرّبها من الجهاز…'); ws.send(JSON.stringify(request)); };
        ws.onerror = () => finish({ status: 'failed', message: 'تعذّر الاتصال بالجهاز. تأكد أن الوكيل المحلي يعمل وأن الجهاز على الشبكة نفسها.' });
        ws.onclose = () => finish({ status: 'failed', message: 'انقطع الاتصال بالجهاز قبل النتيجة.' });
        ws.onmessage = (e) => {
            let m; try { m = JSON.parse(e.data); } catch { return; }
            const r = isFinal(m);
            if (r) finish({ ...r, raw: m }); else if (m.message || m.status) onStatus?.(String(m.message || m.status));
        };
    });
}

const wsUrl = (t) => `${t.secure ? 'wss' : 'ws'}://${t.host}${t.port ? ':' + t.port : ''}${t.path || ''}`;

// كل مزود: يحوّل الطلب إلى رسالته، ويقرأ رده. الحقول الموحدة: status, rrn, auth_code, card_scheme, masked_pan, response_code, message, amount
const DRIVERS = {
    // للتجربة بلا جهاز: نفس قواعد المحاكي في الخادم (.13 رفض، .99 انتهاء المهلة)
    local_simulator: async (t, tx, onStatus) => {
        onStatus?.('محاكاة الجهاز…');
        await new Promise((r) => setTimeout(r, 1200));
        const cents = tx.minor % 100;
        if (cents === 13) return { status: 'declined', response_code: '51', message: 'الرصيد غير كافٍ' };
        if (cents === 99) return { status: 'timeout', message: 'انتهت مهلة انتظار الجهاز' };
        const n = (d) => String(Math.floor(Math.random() * 10 ** d)).padStart(d, '0');
        return { status: 'approved', rrn: n(12), auth_code: n(6), card_scheme: 'mada', masked_pan: '446404******' + n(4), response_code: '00', message: 'تمت الموافقة', amount: tx.amount };
    },

    // البروتوكول الموحد لوكيل لفين المحلي (docs/ECR-BRIDGE.md): وكيل يترجم إلى بروتوكول الجهاز
    geidea: (t, tx, onStatus) => agent(t, tx, onStatus),
    neoleap: (t, tx, onStatus) => agent(t, tx, onStatus),
};

function agent(t, tx, onStatus) {
    return exchange(wsUrl(t), { type: 'purchase', provider: t.driver, terminal_id: t.terminal_id, amount: tx.amount, amount_minor: tx.minor, currency: 'SAR', reference: tx.reference }, {
        timeout: t.timeout || 120,
        onStatus,
        isFinal: (m) => {
            const s = STATUS[String(m.status || '').toLowerCase()];
            if (!s) return m.status === 'error' || m.status === 'failed' ? { status: 'failed', message: m.message || 'خطأ في الجهاز.' } : null;
            return { status: s, rrn: m.rrn ?? null, auth_code: m.auth_code ?? null, card_scheme: m.card_scheme ?? null, masked_pan: m.masked_pan ?? null, response_code: m.response_code != null ? String(m.response_code) : null, message: m.message ?? null, amount: m.amount_minor != null ? m.amount_minor / 100 : (m.amount ?? null) };
        },
    });
}

/**
 * startUrl = route('terminals.bridge.start', الجهاز). يرسل المبلغ لجهاز محلي ويرجع نتيجة الخادم: {uuid, status, approved, rrn, auth_code, message}
 * onStatus(نص) لعرض حالة الجهاز للكاشير أثناء الانتظار.
 */
async function pay(startUrl, registerId, amount, onStatus, purpose = 'sale') {
    let tx;
    // محاولة سابقة بدأها العميل على شاشة العميل: تُنتظر نتيجتها ولا تبدأ أخرى (TAS-4036)
    try { tx = await post(startUrl, { cash_register_id: registerId, amount, purpose }); } catch (e) { if (!e.data?.pending) throw e; tx = e.data.pending; onStatus?.(e.message, { resumed: true }); }
    if (tx.terminal.mode === 'screen') return onScreen(tx, onStatus);
    const driver = DRIVERS[tx.terminal.driver];
    let r;
    try { r = driver ? await driver(tx.terminal, tx, onStatus) : { status: 'failed', message: 'هذا المزود لا يعمل عبر المتصفح.' }; } catch (e) { r = { status: 'failed', message: e.message }; }
    // النتيجة تُعاد للخادم حتى لو انقطع الاتصال لحظة (الخادم يتجاهل التكرار)
    for (let i = 0; ; i++) {
        try { return await post(tx.result_url, r); } catch (e) { if (i >= 2) throw new Error(r.status === 'approved' ? 'وافق الجهاز على الخصم ولم يصل الرد إلى الخادم. لا تعد الخصم قبل مراجعة عمليات الجهاز. ' + e.message : e.message); await new Promise((ok) => setTimeout(ok, 1500)); }
    }
}

// الدفع اللاتلامسي من خلف شاشة العميل (TAS-3614): شاشة العميل تستدعي تطبيق المزوّد وترسل النتيجة للخادم،
// ونقطة البيع تتابع حالة العملية. «إلغاء» يعمل قبل أن يبدأ العميل، وبعدها يُنتظر رد الشاشة.
const SCREEN = ['screen_simulator', 'hala', 'surepay'];
const tr = (s) => (window.__ ? window.__(s) : s);
let current = null;
const get = async (url) => {
    const res = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
    if (!res.ok) throw new Error(tr('تعذّر الاتصال بالخادم.'));
    return res.json();
};
async function onScreen(tx, onStatus) {
    const until = Date.now() + ((tx.terminal.timeout || 120) + 30) * 1000;
    current = tx;
    try {
        for (let fails = 0; ; ) {
            await new Promise((ok) => setTimeout(ok, 1000));
            let r;
            try { r = await get(tx.status_url); fails = 0; } catch (e) { if (++fails >= 10) throw e; continue; }
            if (r.status !== 'pending') return { ...r, amount: tx.amount };
            current.claimed = r.claimed;
            // الحالة الثانية للنافذة: claimed (بدأ العميل) وstage (مرحلة القراءة على الشاشة)
            onStatus?.(r.claimed ? tr('العميل يدفع الآن على شاشة العميل…') : tr('أُرسل المبلغ إلى شاشة العميل. بانتظار العميل…'), { claimed: r.claimed, stage: r.stage, amount: tx.amount });
            // انتهت المهلة قبل أن يبدأ العميل: تُلغى العملية. وإن بدأ يبقى الانتظار حتى ترد الشاشة
            if (Date.now() > until && !r.claimed) { const c = await cancel(); if (c && c.status !== 'pending') return c; }
        }
    } finally { current = null; }
}
async function cancel() {
    if (!current) return null;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const res = await fetch(current.cancel_url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf || '' } });
    return res.json().catch(() => null);
}

// نير باي يصل نقطة البيع على الموقع عبر شاشة العميل فقط (ScreenCard في الخادم)
window.Terminals = { pay, cancel, waiting: () => !!current && !current.claimed, local: (driver) => driver in DRIVERS || SCREEN.includes(driver) || driver === 'nearpay' };

// نموذج «إرسال للجهاز» في صفحة الصناديق: <form data-terminal-bridge="رابط البدء" data-register="id">
document.addEventListener('submit', async (e) => {
    const f = e.target.closest?.('form[data-terminal-bridge]');
    if (!f) return;
    e.preventDefault();
    const btn = f.querySelector('button'), out = f.parentElement.querySelector('[data-terminal-status]');
    const say = (t, bad) => { if (out) { out.textContent = t; out.hidden = false; out.classList.toggle('text-red-600', !!bad); } };
    btn.disabled = true;
    try {
        const r = await pay(f.dataset.terminalBridge, +f.dataset.register, +f.amount.value, (m) => say(m), 'deposit');
        const iso = (v) => `\u2068${v}\u2069`; // عزل الأرقام اللاتينية داخل السطر العربي
        say(r.approved ? `مقبولة · رقم العملية ${iso(r.rrn)} · رقم الموافقة ${iso(r.auth_code || '—')}` : `${r.message || r.status}`, !r.approved);
        if (r.approved) f.reset();
    } catch (err) { say(err.message, true); }
    btn.disabled = false;
});
