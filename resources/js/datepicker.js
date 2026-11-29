// منتقي التاريخ الموحّد في كل النظام.
// - كل input[type=date] يصير حقلًا نصيًا بتقويم عربي (القيمة تبقى Y-m-d، فلا يتغير شيء في الخادم أو openForm).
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

function calendar(view, a, b, min, max, cal = 'g') {
    const H = cal === 'h';
    const first = H ? hFirst(view) : new Date(view.getFullYear(), view.getMonth(), 1);
    const start = addDays(first, -first.getDay());
    const [hy, hm] = H ? hijri(first) : [];
    const sameMonth = (d) => (H ? hijri(d)[1] === hm : d.getMonth() === view.getMonth());
    const tod = iso(today());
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
            k === tod && !isEdge ? 'ring-1 ring-inset ring-slate-400 dark:ring-slate-500' : '',
            disabled ? 'pointer-events-none opacity-30' : '',
        ].join(' ');
        cells += `<button type="button" class="${cls}" data-d="${k}"${H ? ` title="${d.getDate()} ${MONTHS[d.getMonth()]} ${d.getFullYear()}"` : ''}>${H ? hijri(d)[2] : d.getDate()}</button>`;
    }
    const arrow = (dir, path) => `<button type="button" class="grid size-8 place-items-center rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800" data-nav="${dir}" aria-label="${dir > 0 ? t('الشهر التالي') : t('الشهر السابق')}"><svg class="size-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="${path}"/></svg></button>`;
    return `<div class="w-64">
        <div class="mb-2 flex items-center justify-between">
            ${arrow(-1, 'M15 19l-7-7 7-7')}
            <div class="flex items-center gap-1 text-sm font-semibold">
                <select data-month class="dp-sel">${(H ? H_MONTHS : MONTHS).map((m, i) => `<option value="${i}" ${i === (H ? hm - 1 : view.getMonth()) ? 'selected' : ''}>${m}</option>`).join('')}</select>
                <input data-year class="dp-sel w-16 text-center tabular-nums" inputmode="numeric" maxlength="4" value="${H ? hy : view.getFullYear()}">
            </div>
            ${arrow(1, 'M9 5l7 7-7 7')}
        </div>
        <div class="grid grid-cols-7 text-center text-xs text-slate-400">${DAYS.map((d) => `<div class="py-1">${d}</div>`).join('')}</div>
        <div class="grid grid-cols-7 gap-y-0.5">${cells}</div>
        ${H ? `<div class="mt-1 text-center text-xs text-slate-500">${gSpan(first)}</div>` : ''}
    </div>`;
}

function render() {
    const s = state;
    if (s.mode === 'single') {
        const tab = (c, l) => `<button type="button" data-cal="${c}" class="flex-1 rounded-md px-2 py-1 ${s.cal === c ? 'bg-white font-semibold shadow-sm dark:bg-slate-700' : 'text-slate-500'}">${l}</button>`;
        pop.innerHTML = `<div class="mb-2 flex rounded-lg bg-slate-100 p-0.5 text-sm dark:bg-slate-800">${tab('g', t('ميلادي'))}${tab('h', t('هجري'))}</div>`
            + calendar(s.view, s.a, null, s.min, s.max, s.cal)
            + (s.a ? `<div class="mt-1 text-center text-xs text-slate-500">${s.cal === 'h' ? `${t('يوافق')} ${s.a.getDate()} ${MONTHS[s.a.getMonth()]} ${s.a.getFullYear()}` : `${t('يوافق')} ${hijriLabel(s.a)}`}</div>` : '') + `
            <div class="mt-2 flex items-center justify-between border-t border-slate-100 pt-2 text-sm dark:border-slate-800">
                <button type="button" class="rounded-lg px-2 py-1 font-medium hover:bg-slate-100 dark:hover:bg-slate-800" data-today>${t('اليوم')}</button>
                ${s.anchor.required ? '' : `<button type="button" class="rounded-lg px-2 py-1 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" data-clear>${t('مسح')}</button>`}
            </div>`;
        return;
    }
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

function onClick(e) {
    const s = state, el = e.target.closest('button');
    if (!s || !el) return;
    if (el.dataset.cal) { s.cal = el.dataset.cal; localStorage.setItem('dp.cal', s.cal); return render(); }
    if (el.dataset.nav) {
        s.view = s.cal === 'h' && s.mode === 'single'
            ? hFirst(+el.dataset.nav > 0 ? addDays(hFirst(s.view), 32) : addDays(hFirst(s.view), -1))
            : new Date(s.view.getFullYear(), s.view.getMonth() + +el.dataset.nav, 1);
        return render();
    }
    if (el.dataset.d) {
        const d = parseDate(el.dataset.d);
        if (s.mode === 'single') return pick(d);
        if (!s.a || s.b) { s.a = d; s.b = null; } else { s.b = d; if (s.b < s.a) [s.a, s.b] = [s.b, s.a]; }
        return render();
    }
    if ('today' in el.dataset) return pick(today());
    if ('clear' in el.dataset) return pick(null);
    if ('cancel' in el.dataset) return close();
    if (el.dataset.preset) { const [, a, b] = presets()[+el.dataset.preset]; s.a = a; s.b = b; return apply(); }
    if ('apply' in el.dataset) { s.b ||= s.a; return apply(); }
}

// تغيير الشهر أو السنة من القائمة
document.addEventListener('change', (e) => {
    if (!state || !pop?.contains(e.target)) return;
    if (state.cal === 'h' && state.mode === 'single') {
        const [hy, hm] = hijri(hFirst(state.view));
        if (e.target.matches('[data-month]')) state.view = fromHijri(hy, +e.target.value + 1, 1) || state.view;
        if (e.target.matches('[data-year]')) { const y = +digits(e.target.value); if (y > 1300 && y < 1600) state.view = fromHijri(y, hm, 1) || state.view; }
        return render();
    }
    if (e.target.matches('[data-month]')) state.view = new Date(state.view.getFullYear(), +e.target.value, 1);
    if (e.target.matches('[data-year]')) { const y = +digits(e.target.value); if (y > 1900 && y < 2200) state.view = new Date(y, state.view.getMonth(), 1); }
    render();
});

function pick(d) {
    const input = state.anchor;
    input.value = d ? iso(d) : '';
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
    close();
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

// ───────────── حقل التاريخ المفرد ─────────────
function enhanceDate(input) {
    if (input.dataset.dp || input.dataset.native !== undefined) return;
    input.dataset.dp = '1';
    input.type = 'text';
    input.dir = 'ltr';
    input.autocomplete = 'off';
    input.inputMode = 'numeric';
    input.placeholder ||= 'YYYY-MM-DD';
    input.classList.add('dp-input');
    const min = input.getAttribute('min'), max = input.getAttribute('max');
    const show = () => { const d = parseDate(input.value); open({ mode: 'single', anchor: input, a: d, view: d || today(), min, max, cal: calPref() }); };
    // في نماذج الإدخال (حقل له عنوان): سطر «يوافق … هـ» تحت الحقل لمن يفضّل الهجري
    if (input.parentElement?.querySelector('label, .label')) {
        const hint = document.createElement('p');
        hint.className = 'dp-hint mt-1 text-xs text-slate-500';
        input.after(hint);
        const sync = () => { const d = parseDate(input.value); hint.textContent = d && calPref() === 'h' ? `${t('يوافق')} ${hijriLabel(d)}` : ''; hint.hidden = !hint.textContent; };
        input.addEventListener('change', sync);
        input.addEventListener('input', sync);
        sync();
    }
    input.addEventListener('click', show);
    input.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown' || (e.key === ' ' && !input.value)) { e.preventDefault(); show(); }
        if (e.key === 'Tab' || e.key === 'Enter') close();
    });
    // كتابة يدوية بأي صيغة تُوحَّد عند الخروج
    input.addEventListener('blur', () => { const d = parseDate(input.value); if (d && iso(d) !== input.value) { input.value = iso(d); input.dispatchEvent(new Event('change', { bubbles: true })); } });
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
    if (node.matches('input[type=date]')) enhanceDate(node);
    if (node.matches('[data-date-range]')) enhanceRange(node);
    node.querySelectorAll?.('input[type=date]').forEach(enhanceDate);
    node.querySelectorAll?.('[data-date-range]').forEach(enhanceRange);
}

if (HTMLElement.prototype.showPopover) {
    scan(document.body);
    new MutationObserver((list) => list.forEach((m) => m.addedNodes.forEach(scan))).observe(document.body, { childList: true, subtree: true });
} else {
    // متصفح قديم بلا popover: حقل الفترة يعود حقلين من منتقي المتصفح
    document.querySelectorAll('[data-date-range]').forEach((r) => {
        r.querySelector('[data-open]').remove();
        r.querySelectorAll('[data-from], [data-to]').forEach((i) => { i.type = 'date'; i.className = 'input !w-40'; });
        r.classList.add('flex', 'gap-2');
    });
}
