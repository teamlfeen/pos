// منبّه الطلب الجديد (TAS-3945، طلب حسن 25/12): نغمة مميزة تتكرر في أي صفحة مفتوحة حتى يفتح الموظف الطلبات أو يقبلها.
// الخادم (OrderAlarm::state) يعيد أعلى رقم منتظر في كل قناة (المنيو، والمتجر، والمطبخ)، والرنين ما دام فيه رقم أعلى مما أسكته الموظف.
// تبويب واحد يسأل الخادم ويرن (القائد، بنبض في localStorage)، والإسكات مشترك بين التبويبات. وإشعار المتصفح حين تكون الصفحة في الخلفية.

const t = (s) => window.__?.(s) ?? s; // app.js يعرّف __ بعد الاستيراد
let ctx;
const audio = () => {
    ctx ??= new (window.AudioContext || window.webkitAudioContext)();
    if (ctx.state === 'suspended') ctx.resume();
    return ctx;
};
// المتصفح لا يسمح بالصوت قبل أول تفاعل: نجهّز الصوت عند أول نقرة أو مفتاح
['pointerdown', 'keydown'].forEach((e) => addEventListener(e, () => { try { audio(); } catch {} }, { passive: true }));

// [التردد، البداية، المدة] بالثواني. البيجر: نبضتان من ثلاث نقرات حادة. الرسالة: نغمتان صاعدتان. الجرس: نغمتان هابطتان طويلتان
const TONES = {
    pager: { wave: 'square', gain: 0.1, notes: [[2400, 0, 0.08], [2400, 0.13, 0.08], [2400, 0.26, 0.08], [2400, 0.62, 0.08], [2400, 0.75, 0.08], [2400, 0.88, 0.08]] },
    message: { wave: 'sine', gain: 0.35, notes: [[1046, 0, 0.16], [1568, 0.16, 0.4], [1046, 0.8, 0.16], [1568, 0.96, 0.4]] },
    bell: { wave: 'triangle', gain: 0.4, notes: [[1318, 0, 0.7], [988, 0.35, 1.1]] },
};
window.orderTone = (name = 'pager') => {
    try {
        const a = audio(), t0 = a.currentTime + 0.02, { wave, gain, notes } = TONES[name] ?? TONES.pager;
        notes.forEach(([f, t, d]) => {
            const o = a.createOscillator(), g = a.createGain();
            o.type = wave; o.frequency.value = f;
            g.gain.setValueAtTime(0.0001, t0 + t);
            g.gain.exponentialRampToValueAtTime(gain, t0 + t + 0.01);
            g.gain.exponentialRampToValueAtTime(0.0001, t0 + t + d);
            o.connect(g).connect(a.destination); o.start(t0 + t); o.stop(t0 + t + d + 0.02);
        });
    } catch {}
};

// زر «جرّب النغمة» في التفضيلات: النغمة المختارة، ويطلب إذن إشعارات المتصفح للتنبيه والصفحة في الخلفية
document.addEventListener('click', (e) => {
    if (!e.target.closest('[data-tone-try]')) return;
    window.orderTone(document.querySelector('input[name="order_tone"]:checked')?.value);
    if (window.Notification?.permission === 'default') Notification.requestPermission();
});

const URL_ = document.body?.dataset.orderAlarm;
window.orderAlarm = { on: false };
if (URL_) {
    const ACK = 'orderAlarmAck', LEAD = 'orderAlarmLead', STATE = 'orderAlarmState', me = Math.random().toString(36).slice(2);
    const POLL = 10000, RING = 3500, ORDER_PAGES = ['menu-orders.index', 'menu-orders.tracking', 'online-orders.index', 'kitchen.index'];
    const read = (k, d) => { try { return JSON.parse(localStorage.getItem(k)) ?? d; } catch { return d; } };
    let state = read(STATE, null), ring = null, bar = null, notified = '';

    const isLeader = () => {
        const l = read(LEAD, null), now = Date.now();
        if (l && l.id !== me && now - l.t < POLL * 2.5) return false;
        localStorage.setItem(LEAD, JSON.stringify({ id: me, t: now }));
        return true;
    };
    addEventListener('pagehide', () => { if (read(LEAD, null)?.id === me) localStorage.removeItem(LEAD); });

    const fresh = (s) => !!s && s.count > 0 && Object.entries(s.last ?? {}).some(([ch, id]) => id > (read(ACK, {})[ch] ?? 0));
    const silence = () => {
        if (!state) return;
        const a = read(ACK, {});
        for (const [ch, id] of Object.entries(state.last ?? {})) a[ch] = Math.max(a[ch] ?? 0, id);
        localStorage.setItem(ACK, JSON.stringify(a));
        update();
    };

    function show(on) {
        if (!on) { bar?.remove(); bar = null; return; }
        if (!bar) {
            bar = document.createElement('div');
            bar.setAttribute('role', 'alert');
            bar.dataset.orderAlarmBar = '';
            bar.className = 'fixed inset-x-3 top-3 z-[70] mx-auto flex max-w-md items-center gap-2 rounded-2xl sm:gap-3 bg-slate-900 px-4 py-3 text-white shadow-2xl ring-1 ring-white/10 dark:bg-white dark:text-slate-900';
            bar.innerHTML = `<svg class="size-6 shrink-0 animate-pulse" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg><span class="min-w-0 flex-1"><span class="block truncate text-sm font-bold">${t('طلب جديد بانتظارك')}</span><span class="block truncate text-xs opacity-80" data-oa-lines></span></span>
                <a class="btn btn-sm shrink-0 !bg-white !text-slate-900 dark:!bg-slate-900 dark:!text-white" data-oa-open>${t('افتح الطلبات')}</a>
                <button type="button" class="shrink-0 rounded-lg px-2 py-1 text-xs underline" data-oa-mute>${t('إسكات')}</button>`;
            bar.querySelector('[data-oa-open]').addEventListener('click', silence);
            bar.querySelector('[data-oa-mute]').addEventListener('click', silence);
            document.body.append(bar);
        }
        bar.querySelector('[data-oa-open]').href = state.url;
        bar.querySelector('[data-oa-lines]').textContent = state.lines.join(t('، '));
    }

    function update() {
        const on = fresh(state);
        window.orderAlarm.on = on;
        show(on);
        const leader = read(LEAD, null)?.id === me;
        if (on && leader && !ring) { window.orderTone(PREFS.order_tone); ring = setInterval(() => window.orderTone(PREFS.order_tone), RING); }
        if ((!on || !leader) && ring) { clearInterval(ring); ring = null; }
        // إشعار المتصفح مرة لكل طلب جديد حين لا يرى الموظف الصفحة
        const key = JSON.stringify(state?.last ?? {});
        if (on && leader && document.hidden && key !== notified && window.Notification?.permission === 'granted') {
            notified = key;
            try { const n = new Notification(t('طلب جديد بانتظارك'), { body: state.lines.join('\n'), tag: 'order-alarm', renotify: true, requireInteraction: true }); n.onclick = () => { focus(); silence(); location.href = state.url; }; } catch {}
        }
    }

    async function poll() {
        if (!isLeader()) return;
        try {
            const r = await fetch(URL_, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!r.ok) return;
            state = await r.json();
            localStorage.setItem(STATE, JSON.stringify(state));
            update();
        } catch {}
    }
    // التبويبات الأخرى تتبع حالة القائد وإسكاته
    addEventListener('storage', (e) => {
        if (e.key === STATE) state = read(STATE, null);
        if ([STATE, ACK, LEAD].includes(e.key)) update();
    });
    // في صفحات الطلبات نفسها: أي تفاعل من الموظف يعني أنه أمامها، فيسكت المنبّه حتى يصل طلب أحدث
    if (ORDER_PAGES.includes(document.body.dataset.route)) {
        ['pointerdown', 'keydown'].forEach((e) => addEventListener(e, () => { if (window.orderAlarm.on) silence(); }, { passive: true }));
    }
    update();
    poll();
    setInterval(poll, POLL);
}
