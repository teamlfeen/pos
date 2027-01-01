// منتقي التاريخ والوقت الموحّد في كل النظام (TAS-2877).
// - كل input[type=date|datetime-local|time|month] يُعرض بتنسيق المستخدم (التاريخ YYYY-MM-DD أو يوم/شهر/سنة، والوقت 12 أو 24 ساعة)
//   مع تقويم عربي أو إنجليزي، والحقل الأصلي يبقى مخفيًا بالصيغة نفسها للخادم، فلا يتغير تحقق ولا سكربت.
// - [data-date-range] حقل فترة واحد بدل «من/إلى»: اختصارات (اليوم، أمس، آخر 7 أيام…) وتقويم يُختار فيه يوم البداية ثم النهاية.
// النافذة popover في الطبقة العليا حتى تظهر فوق النوافذ (dialog).

const t = (s) => (window.__ ? window.__(s) : s);
const LANG = document.documentElement.lang;
// الهندية والبنغالية: أسماء الشهور والأيام من المتصفح (Intl) بأرقام لاتينية
const intl = (opts, d) => new Intl.DateTimeFormat(`${LANG}-u-nu-latn`, opts).format(d);
const MONTHS = LANG === 'ar'
    ? ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر']
    : LANG === 'en'
        ? ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']
        : Array.from({ length: 12 }, (_, m) => intl({ month: 'long' }, new Date(2026, m, 1)));
const DAYS = LANG === 'ar'
    ? ['ح', 'ن', 'ث', 'ر', 'خ', 'ج', 'س'] // الأسبوع يبدأ الأحد
    : LANG === 'en' ? ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'] : Array.from({ length: 7 }, (_, d) => intl({ weekday: 'narrow' }, new Date(2026, 10, 1 + d)));
const pad = (n) => String(n).padStart(2, '0');
const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const digits = (s) => String(s).replace(/[٠-٩]/g, (c) => '٠١٢٣٤٥٦٧٨٩'.indexOf(c));
const today = () => { const d = new Date(); d.setHours(0, 0, 0, 0); return d; };
const addDays = (d, n) => { const x = new Date(d); x.setDate(x.getDate() + n); return x; };

// ───────────── التقويم الهجري (أم القرى) ─────────────
// التخزين ميلادي دائمًا؛ الهجري للعرض والاختيار فقط. التقويم المفضّل في localStorage «dp.cal» (g أو h).
const H_FMT = new Intl.DateTimeFormat('en-u-ca-islamic-umalqura-nu-latn', { year: 'numeric', month: 'numeric', day: 'numeric' });
const H_MONTHS = LANG === 'ar'
    ? ['محرم', 'صفر', 'ربيع الأول', 'ربيع الآخر', 'جمادى الأولى', 'جمادى الآخرة', 'رجب', 'شعبان', 'رمضان', 'شوال', 'ذو القعدة', 'ذو الحجة']
    : ['Muharram', 'Safar', 'Rabi I', 'Rabi II', 'Jumada I', 'Jumada II', 'Rajab', "Sha'ban", 'Ramadan', 'Shawwal', "Dhu al-Qi'dah", 'Dhu al-Hijjah'];
/** [سنة، شهر، يوم] هجري لتاريخ ميلادي */
export function hijri(d) {
    const p = Object.fromEntries(H_FMT.formatToParts(d).map((x) => [x.type, x.value]));
    return [+p.year, +p.month, +p.day];
}
/** التاريخ الميلادي ليوم هجري (null إن لم يوجد، مثل 30 في شهر من 29 يومًا) */
export function fromHijri(hy, hm, hd) {
    if (!(hy > 1300 && hy < 1600 && hm >= 1 && hm <= 12 && hd >= 1 && hd <= 30)) return null;
    let d = new Date(622, 6, 19 + Math.round((hy - 1) * 354.367 + (hm - 1) * 29.53 + hd - 1));
    for (let i = 0; i < 6; i++) {
        const [y, m, dd] = hijri(d);
        if (y === hy && m === hm && dd === hd) break;
        const diff = ((hy - y) * 12 + (hm - m)) * 29.5 + (hd - dd);
        d = addDays(d, Math.round(diff) || Math.sign(diff));
    }
    const [y, m, dd] = hijri(d);
    return y === hy && m === hm && dd === hd ? d : null;
}
/** «12 جمادى الآخرة 1447 هـ» */
export function hijriLabel(d) {
    const [y, m, dd] = hijri(d);
    return `${dd} ${H_MONTHS[m - 1]} ${y} ${LANG === 'ar' ? 'هـ' : 'AH'}`;
}
const calPref = () => (localStorage.getItem('dp.cal') === 'h' ? 'h' : 'g');
const hFirst = (d) => addDays(d, 1 - hijri(d)[2]); // أول الشهر الهجري الذي فيه d
/** الأشهر الميلادية التي يقع فيها الشهر الهجري: «نوفمبر – ديسمبر 2026» */
function gSpan(first) {
    const last = addDays(hFirst(addDays(first, 32)), -1);
    const a = MONTHS[first.getMonth()], b = MONTHS[last.getMonth()];
    if (a === b) return `${a} ${last.getFullYear()}`;
    return first.getFullYear() === last.getFullYear() ? `${a} – ${b} ${last.getFullYear()}` : `${a} ${first.getFullYear()} – ${b} ${last.getFullYear()}`;
}

/** يقرأ 2026-11-29 أو 29/11/2026 أو 29-11-2026 (وبالأرقام العربية) */
export function parseDate(s) {
    s = digits(s || '').trim();
    s = s.replace(/\s*(هـ|ه|AH)$/i, '');
    let m = s.match(/^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$/);
    if (m) return +m[1] < 1600 ? fromHijri(+m[1], +m[2], +m[3]) : valid(+m[1], +m[2], +m[3]); // سنة أقل من 1600 = هجري
    m = s.match(/^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$/);
    return m ? (+m[3] < 1600 ? fromHijri(+m[3], +m[2], +m[1]) : valid(+m[3], +m[2], +m[1])) : null;
}
function valid(y, mo, d) {
    const x = new Date(y, mo - 1, d);
    return x.getFullYear() === y && x.getMonth() === mo - 1 && x.getDate() === d ? x : null;
}

/** «29 نوفمبر 2026» أو «1 – 29 نوفمبر 2026» */
function label(a, b) {
    const one = (d, year = true) => `${d.getDate()} ${MONTHS[d.getMonth()]}${year ? ' ' + d.getFullYear() : ''}`;
    if (!a) return t('اختر الفترة');
    if (!b || iso(a) === iso(b)) return one(a);
    if (a.getFullYear() !== b.getFullYear()) return `${one(a)} – ${one(b)}`;
    if (a.getMonth() === b.getMonth()) return `${a.getDate()} – ${one(b)}`;
    return `${one(a, false)} – ${one(b)}`;
}

/** اختصارات الفترة: [العنوان، البداية، النهاية] (الشهر الماضي كاملًا، والباقي حتى اليوم) */
function presets() {
    const d = today();
    const weekStart = addDays(d, -d.getDay());
    return [
        [t('اليوم'), d, d],
        [t('أمس'), addDays(d, -1), addDays(d, -1)],
        [t('هذا الأسبوع'), weekStart, d],
        [t('آخر 7 أيام'), addDays(d, -6), d],
        [t('آخر 30 يومًا'), addDays(d, -29), d],
        [t('هذا الشهر'), new Date(d.getFullYear(), d.getMonth(), 1), d],
        [t('الشهر الماضي'), new Date(d.getFullYear(), d.getMonth() - 1, 1), new Date(d.getFullYear(), d.getMonth(), 0)],
        [t('هذه السنة'), new Date(d.getFullYear(), 0, 1), d],
    ];
}

// ───────────── النافذة المشتركة ─────────────
let pop, state;

function popEl() {
    if (pop) return pop;
    pop = document.createElement('div');
    pop.setAttribute('popover', 'manual');
    pop.className = 'dp-pop m-0 rounded-2xl border border-slate-200 bg-white p-3 text-slate-900 shadow-2xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100';
    pop.addEventListener('mousedown', (e) => { if (!e.target.closest('select, input')) e.preventDefault(); }); // لا يفقد الحقل التركيز (إلا لقائمة الشهر وخانة السنة)
    pop.addEventListener('click', onClick);
    document.body.appendChild(pop);
    document.addEventListener('mousedown', (e) => { if (state && !pop.contains(e.target) && e.target !== state.anchor && !state.anchor.contains(e.target)) close(); }, true);
    document.addEventListener('keydown', (e) => { if (state && e.key === 'Escape') { e.stopPropagation(); e.preventDefault(); close(); } }, true);
    window.addEventListener('resize', () => state && place());
    document.addEventListener('scroll', (e) => { if (state && !pop.contains(e.target)) place(); }, true);
    return pop;
}

function open(s) {
    state = s;
    const p = popEl();
    // داخل نافذة dialog: نضع المنتقي داخلها حتى يبقى فوقها وتعمل لوحة المفاتيح
    const host = s.anchor.closest('dialog[open]') || document.body;
    if (p.parentElement !== host) host.appendChild(p);
    render();
    if (!p.matches(':popover-open')) p.showPopover();
    place();
}

function close() {
    if (!state) return;
    if (pop.matches(':popover-open')) pop.hidePopover();
    state = null;
}

/** تحت الحقل (أو فوقه إذا لم تتسع الشاشة)، وعلى الجوال بعرض الشاشة */
function place() {
    const r = state.anchor.getBoundingClientRect(), w = pop.offsetWidth, h = pop.offsetHeight, vw = innerWidth, vh = innerHeight;
    const rtl = getComputedStyle(state.anchor).direction === 'rtl';
    let left = rtl ? r.right - w : r.left;
    left = Math.max(8, Math.min(left, vw - w - 8));
    let top = r.bottom + 6;
    if (top + h > vh - 8 && r.top - h - 6 > 8) top = r.top - h - 6;
    Object.assign(pop.style, { position: 'fixed', inset: 'auto', left: left + 'px', top: Math.max(8, Math.min(top, vh - h - 8)) + 'px' });
}

// ───────────── التنسيق: التاريخ حسب تفضيل المستخدم، والوقت 12 أو 24 ساعة ─────────────
const PREFS = window.PREFS ?? {};
const DMY = PREFS.date_format === 'dmy' || PREFS.date_format === 'long';
const H12 = (PREFS.time_format ?? '12') === '12';
const AMPM = LANG === 'ar' ? ['ص', 'م'] : ['AM', 'PM'];
const RTL = document.documentElement.dir === 'rtl';
const COARSE = matchMedia('(pointer: coarse)').matches;
const showDate = (d) => (DMY ? `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}` : iso(d));
const showTime = (h, m) => (H12 ? `${pad(h % 12 || 12)}:${pad(m)} ${AMPM[h >= 12 ? 1 : 0]}` : `${pad(h)}:${pad(m)}`);
const PLACEHOLDER = {
    date: DMY ? 'DD/MM/YYYY' : 'YYYY-MM-DD',
    'datetime-local': `${DMY ? 'DD/MM/YYYY' : 'YYYY-MM-DD'} ${H12 ? 'hh:mm' : 'HH:mm'}`,
    time: H12 ? 'hh:mm' : 'HH:mm',
    month: LANG === 'ar' ? 'الشهر والسنة' : 'Month year',
};

/** يقرأ 14:30 أو 2:30 م أو 2:30pm أو 1430 (وبالأرقام العربية) → [ساعة، دقيقة] */
export function parseTime(s) {
    s = digits(s || '').trim().toLowerCase().replace(/\s+/g, ' ');
    const m = s.match(/^(\d{1,2})(?:[:.]?(\d{2}))?(?::\d{2})?\s*(ص|م|am|pm|a|p)?$/);
    if (!m) return null;
    let h = +m[1];
    const mi = +(m[2] ?? 0), ap = m[3];
    if (ap) {
        if (h < 1 || h > 12) return null;
        h = (h % 12) + (ap === 'م' || ap[0] === 'p' ? 12 : 0);
    }
    return h < 24 && mi < 60 ? [h, mi] : null;
}

/** «ديسمبر 2026» أو 12/2026 أو 2026-12 → أول يوم في الشهر */
function parseMonth(s) {
    s = digits(s || '').trim();
    let m = s.match(/^(\d{4})[-/.](\d{1,2})$/);
    if (m) return valid(+m[1], +m[2], 1);
    m = s.match(/^(\d{1,2})[-/.](\d{4})$/);
    if (m) return valid(+m[2], +m[1], 1);
    m = s.match(/^(.+?)\s+(\d{4})$/);
    const i = m ? MONTHS.findIndex((x) => x.toLowerCase() === m[1].toLowerCase()) : -1;
    return i >= 0 ? new Date(+m[2], i, 1) : null;
}

// قيمة الحقل الأصلي (ما يُرسل) ↔ الحالة {d, h, m} ↔ النص المعروض
function readValue(kind, v) {
    v = (v || '').trim();
    if (!v) return null;
    if (kind === 'date') { const d = parseDate(v); return d && { d }; }
    if (kind === 'month') { const d = parseMonth(v); return d && { d }; }
    if (kind === 'time') { const t = parseTime(v); return t && { h: t[0], m: t[1] }; }
    const m = v.match(/^(\d{4}-\d{2}-\d{2})[T ](\d{2}):(\d{2})/);
    const d = m && parseDate(m[1]);
    return d && { d, h: +m[2], m: +m[3] };
}
function writeValue(kind, s) {
    if (kind === 'date') return iso(s.d);
    if (kind === 'month') return iso(s.d).slice(0, 7);
    if (kind === 'time') return `${pad(s.h)}:${pad(s.m)}`;
    return `${iso(s.d)}T${pad(s.h)}:${pad(s.m)}`;
}
function display(kind, s) {
    if (kind === 'date') return showDate(s.d);
    if (kind === 'month') return `${MONTHS[s.d.getMonth()]} ${s.d.getFullYear()}`;
    if (kind === 'time') return showTime(s.h, s.m);
    return `${showDate(s.d)} ${showTime(s.h, s.m)}`;
}
function parseShown(kind, text, prev) {
    text = digits(text || '').trim();
    if (!text) return null;
    if (kind === 'date') { const d = parseDate(text); return d && { d }; }
    if (kind === 'month') { const d = parseMonth(text); return d && { d }; }
    if (kind === 'time') { const t = parseTime(text); return t && { h: t[0], m: t[1] }; }
    const m = text.match(/^(\S+)(?:\s+|T)(.+)$/);
    const d = parseDate(m ? m[1] : text), tm = m ? parseTime(m[2]) : [prev?.h ?? 0, prev?.m ?? 0];
    return d && tm && { d, h: tm[0], m: tm[1] };
}

/** الوقت الافتراضي لحقل فارغ: الآن مقرّبًا إلى الخطوة التالية */
function nowTime(step) {
    const n = new Date(), t = Math.ceil((n.getHours() * 60 + n.getMinutes()) / step) * step;
    return t >= 1440 ? [23, 60 - step] : [Math.floor(t / 60), t % 60];
}

function calendar(view, a, b, min, max, cal = 'g', cursor = null) {
    const H = cal === 'h';
    const first = H ? hFirst(view) : new Date(view.getFullYear(), view.getMonth(), 1);
    const start = addDays(first, -first.getDay());
    const [hy, hm] = H ? hijri(first) : [];
    const sameMonth = (d) => (H ? hijri(d)[1] === hm : d.getMonth() === view.getMonth());
    const tod = iso(today()), cur = cursor && iso(cursor);
    const lo = a && b && a > b ? b : a, hi = a && b && a > b ? a : b;
    let cells = '';
    for (let i = 0; i < 42; i++) {
        const d = addDays(start, i), k = iso(d), out = !sameMonth(d);
        if (i === 35 && out) break; // الصف السادس فقط إذا احتاجه الشهر
        const disabled = (min && k < min) || (max && k > max);
        const isEdge = (lo && k === iso(lo)) || (hi && k === iso(hi));
        const inside = lo && hi && k > iso(lo) && k < iso(hi);
        const cls = [
            'dp-day grid h-9 place-items-center rounded-lg text-sm tabular-nums',
            isEdge ? 'bg-slate-900 font-semibold text-white dark:bg-white dark:text-slate-900'
                : inside ? 'rounded-none bg-slate-100 dark:bg-slate-800'
                : 'hover:bg-slate-100 dark:hover:bg-slate-800',
            out && !isEdge ? 'text-slate-300 dark:text-slate-600' : '',
            k === cur ? 'ring-2 ring-inset ring-slate-900 dark:ring-white'
                : k === tod && !isEdge ? 'ring-1 ring-inset ring-slate-400 dark:ring-slate-500' : '',
            disabled ? 'pointer-events-none opacity-30' : '',
        ].join(' ');
        cells += `<button type="button" class="${cls}" data-d="${k}"${H ? ` title="${d.getDate()} ${MONTHS[d.getMonth()]} ${d.getFullYear()}"` : ''}>${H ? hijri(d)[2] : d.getDate()}</button>`;
    }
    return `<div class="w-64">
        <div class="mb-2 flex items-center justify-between">
            ${arrow(-1, 'nav', t('الشهر السابق'))}
            <div class="flex items-center gap-1 text-sm font-semibold">
                <select data-month class="dp-sel">${(H ? H_MONTHS : MONTHS).map((m, i) => `<option value="${i}" ${i === (H ? hm - 1 : view.getMonth()) ? 'selected' : ''}>${m}</option>`).join('')}</select>
                <input data-year class="dp-sel w-16 text-center tabular-nums" inputmode="numeric" maxlength="4" value="${H ? hy : view.getFullYear()}">
            </div>
            ${arrow(1, 'nav', t('الشهر التالي'))}
        </div>
        <div class="grid grid-cols-7 text-center text-xs text-slate-400">${DAYS.map((d) => `<div class="py-1">${d}</div>`).join('')}</div>
        <div class="grid grid-cols-7 gap-y-0.5">${cells}</div>
        ${H ? `<div class="mt-1 text-center text-xs text-slate-500">${gSpan(first)}</div>` : ''}
    </div>`;
}

function arrow(dir, key, label) {
    const path = dir > 0 ? 'M9 5l7 7-7 7' : 'M15 19l-7-7 7-7';
    return `<button type="button" class="grid size-8 place-items-center rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800" data-${key}="${dir}" aria-label="${label}"><svg class="size-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="${path}"/></svg></button>`;
}

const btn = (attr, text, strong = false) => `<button type="button" ${attr} class="rounded-lg px-2 py-1 ${strong ? 'font-medium' : 'text-slate-500'} hover:bg-slate-100 disabled:pointer-events-none disabled:opacity-30 dark:hover:bg-slate-800">${text}</button>`;

/** صف الوقت: الساعة والدقيقة (بخطوة الحقل) وص/م */
function timeRow(s) {
    const [lo, hi] = [s.min?.slice(-5), s.max?.slice(-5)].map((x) => (x && /^\d{2}:\d{2}$/.test(x) ? +x.slice(0, 2) * 60 + +x.slice(3) : null));
    const inRange = (mins) => (s.mode !== 'time' || ((lo == null || mins >= lo) && (hi == null || mins <= hi)));
    const base = s.mode === 'time' && lo != null ? lo % s.step : 0;
    const hours = Array.from({ length: 24 }, (_, h) => h).filter((h) => h === s.h || Array.from({ length: 60 }, (_, m) => m).some((m) => (m - base) % s.step === 0 && inRange(h * 60 + m)));
    const shown = H12 ? [...new Set(hours.map((h) => h % 12))].sort((a, b) => a - b) : hours;
    const mins = Array.from({ length: 60 }, (_, m) => m).filter((m) => ((m - base) % s.step === 0 && m >= 0) || m === s.m);
    const hSel = `<select data-hour class="dp-sel tabular-nums" aria-label="${t('الساعة')}">${shown.map((h) => `<option value="${h}" ${h === (H12 ? s.h % 12 : s.h) ? 'selected' : ''}>${H12 ? pad(h || 12) : pad(h)}</option>`).join('')}</select>`;
    const mSel = `<select data-minute class="dp-sel tabular-nums" aria-label="${t('الدقيقة')}">${mins.map((m) => `<option value="${m}" ${m === s.m ? 'selected' : ''}>${pad(m)}</option>`).join('')}</select>`;
    const ap = H12 ? `<div class="ms-1 flex rounded-lg bg-slate-100 p-0.5 text-xs dark:bg-slate-800">${AMPM.map((x, i) => `<button type="button" data-ap="${i}" class="rounded-md px-2 py-1 ${(s.h >= 12 ? 1 : 0) === i ? 'bg-white font-semibold shadow-sm dark:bg-slate-700' : 'text-slate-500'}">${x}</button>`).join('')}</div>` : '';
    return `<div class="flex items-center justify-center gap-1 text-sm font-semibold" dir="ltr">
        <svg class="me-1 size-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
        ${hSel}<span>:</span>${mSel}${ap}
    </div>`;
}

/** شبكة الأشهر لحقل الشهر */
function monthGrid(s) {
    const y = s.view.getFullYear(), sel = s.d && iso(s.d).slice(0, 7), now = iso(today()).slice(0, 7);
    const cells = MONTHS.map((m, i) => {
        const k = `${y}-${pad(i + 1)}`, off = (s.min && k < s.min.slice(0, 7)) || (s.max && k > s.max.slice(0, 7));
        const cls = k === sel ? 'bg-slate-900 font-semibold text-white dark:bg-white dark:text-slate-900' : `hover:bg-slate-100 dark:hover:bg-slate-800 ${k === now ? 'ring-1 ring-inset ring-slate-400' : ''}`;
        return `<button type="button" data-mo="${i}" class="rounded-lg px-1 py-2 text-sm ${cls} ${off ? 'pointer-events-none opacity-30' : ''}">${m}</button>`;
    }).join('');
    return `<div class="w-64">
        <div class="mb-2 flex items-center justify-between">${arrow(-1, 'ynav', t('السنة السابقة'))}<span class="font-semibold tabular-nums">${y}</span>${arrow(1, 'ynav', t('السنة التالية'))}</div>
        <div class="grid grid-cols-3 gap-1">${cells}</div>
    </div>`;
}

function render() {
    const s = state;
    if (s.mode === 'range') return renderRange(s);
    const clear = s.proxy.required ? '' : btn('data-clear', t('مسح'));
    const day = (n) => { const d = addDays(today(), n), k = iso(d); return (s.min && k < s.min.slice(0, 10)) || (s.max && k > s.max.slice(0, 10)) ? 'disabled' : ''; };
    const quick = `<div class="flex gap-1">${btn(`data-q="0" ${day(0)}`, t('اليوم'), true)}${btn(`data-q="1" ${day(1)}`, t('غدًا'), true)}${btn(`data-q="7" ${day(7)}`, t('بعد أسبوع'), true)}</div>`;
    const foot = (a, b) => `<div class="mt-2 flex items-center justify-between gap-2 border-t border-slate-100 pt-2 text-sm dark:border-slate-800">${a}<div class="flex gap-1">${b}</div></div>`;
    const done = `<button type="button" data-done class="btn btn-primary !px-3 !py-1 text-sm">${t('تم')}</button>`;
    if (s.mode === 'time') {
        pop.innerHTML = `<div class="w-64">${timeRow(s)}</div>` + foot(btn('data-now', t('الآن'), true), clear + done);
        return;
    }
    if (s.mode === 'month') {
        pop.innerHTML = monthGrid(s) + foot(btn('data-q="m"', t('هذا الشهر'), true), clear);
        return;
    }
    const tab = (c, l) => `<button type="button" data-cal="${c}" class="flex-1 rounded-md px-2 py-1 ${s.cal === c ? 'bg-white font-semibold shadow-sm dark:bg-slate-700' : 'text-slate-500'}">${l}</button>`;
    const other = s.d ? `<div class="mt-1 text-center text-xs text-slate-500">${s.cal === 'h' ? `${t('يوافق')} ${s.d.getDate()} ${MONTHS[s.d.getMonth()]} ${s.d.getFullYear()}` : `${t('يوافق')} ${hijriLabel(s.d)}`}</div>` : '';
    pop.innerHTML = `<div class="mb-2 flex rounded-lg bg-slate-100 p-0.5 text-sm dark:bg-slate-800">${tab('g', t('ميلادي'))}${tab('h', t('هجري'))}</div>`
        + calendar(s.view, s.d, null, s.min?.slice(0, 10), s.max?.slice(0, 10), s.cal, s.cursor) + other
        + (s.mode === 'datetime-local' ? `<div class="mt-2 border-t border-slate-100 pt-2 dark:border-slate-800">${timeRow(s)}</div>` + foot(quick, clear + done) : foot(quick, clear));
}

function renderRange(s) {
    const cur = s.a && s.b ? [iso(s.a), iso(s.b)].join() : '';
    const on = presets().findIndex(([, a, b]) => cur === [iso(a), iso(b)].join()); // أول اختصار مطابق فقط (الأحد: «اليوم» = «هذا الأسبوع»)
    const list = presets().map(([l], i) => `<button type="button" data-preset="${i}" class="w-full rounded-lg px-3 py-2 text-start text-sm ${i === on ? 'bg-slate-900 font-semibold text-white dark:bg-white dark:text-slate-900' : 'hover:bg-slate-100 dark:hover:bg-slate-800'}">${l}</button>`).join('');
    pop.innerHTML = `<div class="flex flex-col gap-3 sm:flex-row">
        <div class="order-2 flex flex-col gap-0.5 sm:order-none sm:w-40 sm:border-e sm:border-slate-100 sm:pe-3 dark:sm:border-slate-800">
            <div class="mb-1 rounded-lg bg-slate-50 px-3 py-2 text-xs dark:bg-slate-800"><div class="text-slate-500">${s.b || !s.a ? t('الفترة المحددة') : t('اختر يوم النهاية')}</div><div class="mt-0.5 font-semibold">${label(s.a, s.b)}</div></div>
            <div class="grid grid-cols-2 gap-0.5 sm:grid-cols-1">${list}</div>
        </div>
        <div>${calendar(s.view, s.a, s.b, s.min, s.max)}
            <div class="mt-2 flex justify-end gap-2 border-t border-slate-100 pt-2 dark:border-slate-800">
                <button type="button" class="btn btn-ghost !px-3 !py-1.5 text-sm" data-cancel>${t('إلغاء')}</button>
                <button type="button" class="btn btn-primary !px-4 !py-1.5 text-sm" data-apply ${s.a ? '' : 'disabled'}>${t('تطبيق')}</button>
            </div>
        </div>
    </div>`;
}

/** يوم مختار في التقويم: التاريخ يُغلق، والتاريخ والوقت يبقى مفتوحًا لضبط الوقت */
function chooseDay(d) {
    const s = state;
    s.d = d; s.view = d; s.cursor = null;
    commit(s);
    if (s.mode === 'date') close(); else render();
}

function onClick(e) {
    const s = state, el = e.target.closest('button');
    if (!s || !el) return;
    if (el.dataset.cal) { s.cal = el.dataset.cal; localStorage.setItem('dp.cal', s.cal); return render(); }
    if (el.dataset.nav) {
        s.view = s.cal === 'h' && s.mode !== 'range'
            ? hFirst(+el.dataset.nav > 0 ? addDays(hFirst(s.view), 32) : addDays(hFirst(s.view), -1))
            : new Date(s.view.getFullYear(), s.view.getMonth() + +el.dataset.nav, 1);
        return render();
    }
    if (el.dataset.ynav) { s.view = new Date(s.view.getFullYear() + +el.dataset.ynav, 0, 1); return render(); }
    if (el.dataset.d) {
        const d = parseDate(el.dataset.d);
        if (s.mode !== 'range') return chooseDay(d);
        if (!s.a || s.b) { s.a = d; s.b = null; } else { s.b = d; if (s.b < s.a) [s.a, s.b] = [s.b, s.a]; }
        return render();
    }
    if (el.dataset.mo) { s.d = new Date(s.view.getFullYear(), +el.dataset.mo, 1); commit(s); return close(); }
    if (el.dataset.q === 'm') { s.d = new Date(today().getFullYear(), today().getMonth(), 1); commit(s); return close(); }
    if (el.dataset.q) return chooseDay(addDays(today(), +el.dataset.q));
    if (el.dataset.ap) { s.h = (s.h % 12) + (+el.dataset.ap ? 12 : 0); commit(s); return render(); }
    if ('now' in el.dataset) { [s.h, s.m] = nowTime(s.step); commit(s); return render(); }
    if ('done' in el.dataset) { commit(s); return close(); }
    if ('clear' in el.dataset) { s.d = null; commit(s, true); return close(); }
    if ('cancel' in el.dataset) return close();
    if (el.dataset.preset) { const [, a, b] = presets()[+el.dataset.preset]; s.a = a; s.b = b; return apply(); }
    if ('apply' in el.dataset) { s.b ||= s.a; return apply(); }
}

// تغيير الشهر أو السنة أو الساعة أو الدقيقة من القوائم
document.addEventListener('change', (e) => {
    const s = state;
    if (!s || !pop?.contains(e.target)) return;
    if (e.target.matches('[data-hour]')) { const h = +e.target.value; s.h = H12 ? h + (s.h >= 12 ? 12 : 0) : h; commit(s); return render(); }
    if (e.target.matches('[data-minute]')) { s.m = +e.target.value; commit(s); return render(); }
    if (s.cal === 'h' && s.mode !== 'range') {
        const [hy, hm] = hijri(hFirst(s.view));
        if (e.target.matches('[data-month]')) s.view = fromHijri(hy, +e.target.value + 1, 1) || s.view;
        if (e.target.matches('[data-year]')) { const y = +digits(e.target.value); if (y > 1300 && y < 1600) s.view = fromHijri(y, hm, 1) || s.view; }
        return render();
    }
    if (e.target.matches('[data-month]')) s.view = new Date(s.view.getFullYear(), +e.target.value, 1);
    if (e.target.matches('[data-year]')) { const y = +digits(e.target.value); if (y > 1900 && y < 2200) s.view = new Date(y, s.view.getMonth(), 1); }
    render();
});

/** يكتب حالة النافذة في الحقل الأصلي (التاريخ والوقت يحتاج يومًا، والوقت وحده لا) */
function commit(s, clear = false) {
    const st = clear ? null : s.mode === 'time' ? { h: s.h, m: s.m } : s.d && { d: s.d, h: s.h, m: s.m };
    if (st || clear) setField(s.field, st);
}

function apply() {
    const { root, a, b } = state;
    root.querySelector('[data-from]').value = iso(a);
    root.querySelector('[data-to]').value = iso(b);
    setRangeLabel(root);
    close();
    root.dispatchEvent(new Event('change', { bubbles: true }));
    if (root.hasAttribute('data-submit')) root.closest('form')?.requestSubmit();
}

// ───────────── حقول التاريخ والوقت المفردة ─────────────
// الحقل الأصلي يبقى في النموذج مخفيًا بقيمته بصيغة الخادم (Y-m-d، وY-m-dTH:i، وH:i، وY-m)، فلا يتغير تحقق ولا سكربت يقرأه أو يكتبه.
// وأمامه حقل عرض بتنسيق المستخدم، يُكتب فيه يدويًا أو يُختار من النافذة.
const NATIVE_VALUE = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
const NATIVE_REQUIRED = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'required');
const NATIVE_DISABLED = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'disabled');
const KINDS = ['date', 'datetime-local', 'time', 'month'];
const SELECTOR = KINDS.map((k) => `input[type=${k}]`).join(', ');

/** قيمة جديدة للحقل الأصلي مع حدثَي input وchange إن تغيّرت */
function setField(input, st) {
    const v = st ? writeValue(input.dataset.dp, st) : '';
    if (v === NATIVE_VALUE.get.call(input)) return input._dpSync();
    input.value = v;
    input._dpCommitted = v;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

function enhance(input) {
    if (input.dataset.dp || input.dataset.native !== undefined) return;
    const kind = input.type;
    input.dataset.dp = kind;
    const proxy = document.createElement('input');
    proxy.type = 'text';
    proxy.className = `${input.className} dp-input`;
    proxy.dir = kind === 'month' ? 'auto' : 'ltr';
    proxy.autocomplete = 'off';
    proxy.inputMode = COARSE ? 'none' : kind === 'month' || (kind !== 'date' && H12) ? 'text' : 'numeric'; // باللمس: النافذة بدل لوحة المفاتيح
    proxy.placeholder = input.placeholder || PLACEHOLDER[kind];
    proxy.required = input.required;
    proxy.disabled = input.disabled;
    for (const a of ['form', 'title', 'aria-label', 'aria-describedby']) if (input.hasAttribute(a)) proxy.setAttribute(a, input.getAttribute(a));
    if (input.id) {
        proxy.id = `${input.id}-dp`;
        document.querySelectorAll(`label[for="${CSS.escape(input.id)}"]`).forEach((l) => { l.htmlFor = proxy.id; });
    }
    input.required = false;
    input.type = 'text';
    input.hidden = true;
    input.tabIndex = -1;
    input.after(proxy);
    input._dpProxy = proxy;
    const step = Math.max(1, Math.round((+input.getAttribute('step') || 300) / 60)); // خطوة الدقائق (الافتراضي 5)

    // سطر «يوافق … هـ» تحت حقول التاريخ في نماذج الإدخال لمن يفضّل الهجري
    let hint = null;
    if ((kind === 'date' || kind === 'datetime-local') && input.parentElement?.querySelector('label, .label')) {
        hint = document.createElement('p');
        hint.className = 'dp-hint mt-1 text-xs text-slate-500';
        proxy.after(hint);
    }
    input._dpSync = () => {
        const st = readValue(kind, NATIVE_VALUE.get.call(input));
        if (document.activeElement !== proxy || !proxy.value || st) proxy.value = st ? display(kind, st) : '';
        proxy.setCustomValidity('');
        if (hint) { hint.textContent = st?.d && calPref() === 'h' ? `${t('يوافق')} ${hijriLabel(st.d)}` : ''; hint.hidden = !hint.textContent; }
        if (state?.field === input) { Object.assign(state, st ?? { d: null }); render(); } // نافذته مفتوحة: تُعاد بالقيمة الجديدة
    };
    // السكربتات التي تكتب القيمة أو تغيّر الإلزام والتعطيل تبقى تعمل على الحقل الأصلي
    Object.defineProperty(input, 'value', { configurable: true, get() { return NATIVE_VALUE.get.call(this); }, set(v) { NATIVE_VALUE.set.call(this, v); this._dpSync(); } });
    Object.defineProperty(input, 'required', { configurable: true, get: () => proxy.required, set: (v) => { proxy.required = !!v; } });
    Object.defineProperty(input, 'disabled', { configurable: true, get() { return NATIVE_DISABLED.get.call(this); }, set(v) { NATIVE_DISABLED.set.call(this, v); proxy.disabled = !!v; } });
    new MutationObserver(() => {
        if (input.hasAttribute('required')) { proxy.required = true; NATIVE_REQUIRED.set.call(input, false); }
        proxy.disabled = NATIVE_DISABLED.get.call(input);
        proxy.hidden = input.style.display === 'none';
        input.hasAttribute('aria-invalid') ? proxy.setAttribute('aria-invalid', input.getAttribute('aria-invalid')) : proxy.removeAttribute('aria-invalid'); // خطأ التحقق من الخادم
    }).observe(input, { attributes: true, attributeFilter: ['required', 'disabled', 'style', 'aria-invalid'] });
    input.form?.addEventListener('reset', () => setTimeout(input._dpSync));
    input._dpSync();
    input._dpCommitted = input.value;

    const show = () => {
        if (proxy.disabled || proxy.readOnly) return;
        const st = readValue(kind, input.value) ?? {};
        const [h, m] = st.h != null ? [st.h, st.m] : nowTime(step);
        open({ mode: kind, anchor: proxy, proxy, field: input, d: st.d ?? null, h, m, step, view: st.d || today(), cursor: null,
            min: input.getAttribute('min'), max: input.getAttribute('max'), cal: calPref() });
    };
    proxy.addEventListener('click', () => (state?.field === input ? null : show()));
    proxy.addEventListener('focus', () => { input._dpCommitted = input.value; });
    // كتابة يدوية: تُحدَّث القيمة مع الكتابة، وتُوحَّد صيغتها عند الخروج
    proxy.addEventListener('input', () => {
        const st = parseShown(kind, proxy.value, readValue(kind, input.value));
        proxy.setCustomValidity('');
        if (!st && proxy.value.trim()) return;
        NATIVE_VALUE.set.call(input, st ? writeValue(kind, st) : '');
        if (state?.field === input) { Object.assign(state, st ?? { d: null }); if (st?.d) state.view = st.d; render(); }
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    proxy.addEventListener('blur', () => {
        const text = proxy.value.trim(), st = parseShown(kind, text, readValue(kind, input.value));
        if (text && !st) { proxy.setCustomValidity(kind === 'time' ? t('وقت غير صحيح') : t('تاريخ غير صحيح')); return; }
        NATIVE_VALUE.set.call(input, st ? writeValue(kind, st) : '');
        input._dpSync();
        if (input.value !== input._dpCommitted) { input._dpCommitted = input.value; input.dispatchEvent(new Event('change', { bubbles: true })); }
    });
    proxy.addEventListener('keydown', (e) => {
        const s = state?.field === input ? state : null;
        if (!s) {
            if (e.key === 'ArrowDown' || (e.key === ' ' && !proxy.value) || (e.key === 'Enter' && e.altKey)) { e.preventDefault(); show(); }
            return;
        }
        if (e.key === 'Tab') return close();
        if (kind === 'date' || kind === 'datetime-local') {
            // الأسهم تتنقل بين الأيام (أعلى وأسفل أولًا، ثم يمين ويسار)، وPageUp/PageDown بين الأشهر، وEnter يختار
            const horiz = { ArrowLeft: RTL ? 1 : -1, ArrowRight: RTL ? -1 : 1 }[e.key];
            const delta = { ArrowUp: -7, ArrowDown: 7 }[e.key] ?? (s.cursor ? horiz : undefined);
            if (delta) { e.preventDefault(); s.cursor = addDays(s.cursor || s.d || today(), s.cursor || s.d ? delta : 0); s.view = s.cursor; return render(); }
            if (e.key === 'PageUp' || e.key === 'PageDown') {
                e.preventDefault();
                const c = s.cursor || s.d || today();
                s.cursor = new Date(c.getFullYear(), c.getMonth() + (e.key === 'PageDown' ? 1 : -1), Math.min(c.getDate(), 28));
                s.view = s.cursor;
                return render();
            }
            if (e.key === 'Enter' && s.cursor) { e.preventDefault(); return chooseDay(s.cursor); }
        }
        if (e.key === 'Enter') { e.preventDefault(); proxy.blur(); proxy.focus(); close(); }
    });
}

// ───────────── حقل الفترة ─────────────
function setRangeLabel(root) {
    const a = parseDate(root.querySelector('[data-from]').value), b = parseDate(root.querySelector('[data-to]').value);
    const p = a && b ? presets().find(([, x, y]) => iso(x) === iso(a) && iso(y) === iso(b)) : null;
    root.querySelector('[data-label]').textContent = p ? `${p[0]} · ${label(a, b)}` : a || b ? label(a || b, b || a) : root.dataset.placeholder || t('كل التواريخ');
}

function enhanceRange(root) {
    if (root.dataset.dp) return;
    root.dataset.dp = '1';
    setRangeLabel(root);
    root.querySelector('[data-open]').addEventListener('click', () => {
        if (state?.root === root) return close();
        const a = parseDate(root.querySelector('[data-from]').value), b = parseDate(root.querySelector('[data-to]').value);
        open({ mode: 'range', anchor: root.querySelector('[data-open]'), root, a, b, view: b || a || today() });
    });
}


function scan(node) {
    if (node.nodeType !== 1) return;
    if (node.matches(SELECTOR)) enhance(node);
    if (node.matches('[data-date-range]')) enhanceRange(node);
    node.querySelectorAll?.(SELECTOR).forEach(enhance);
    node.querySelectorAll?.('[data-date-range]').forEach(enhanceRange);
}

if (HTMLElement.prototype.showPopover) {
    scan(document.body);
    new MutationObserver((list) => list.forEach((m) => m.addedNodes.forEach(scan))).observe(document.body, { childList: true, subtree: true });
} else {
    // متصفح قديم بلا popover: تبقى حقول المتصفح، وحقل الفترة يعود حقلين
    document.querySelectorAll('[data-date-range]').forEach((r) => {
        r.querySelector('[data-open]').remove();
        r.querySelectorAll('[data-from], [data-to]').forEach((i) => { i.type = 'date'; i.className = 'input !w-40'; });
        r.classList.add('flex', 'gap-2');
    });
}
