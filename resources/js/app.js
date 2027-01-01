// ترجمة نصوص السكربتات: __('النص العربي') يرجع الإنجليزي من window.I18N (lang/js/en.json) عند اختيار الإنجليزية
window.__ = (s) => (window.I18N && window.I18N[s]) || s;
import './input-clean.js';
import './datepicker.js';
import './logo-editor.js';
import './image-crop.js';
import './address-map.js';
import './geo-picker.js';
import './zone-editor.js';
import './place-picker.js';
import './prefs-format.js';
import './order-alarm.js';
// مع متغيرات: __f('أضفت :n سطر', {n: 3})
const __f = (s, p = {}) => Object.entries(p).reduce((r, [k, v]) => r.split(':' + k).join(v), __(s));

import './terminals';
import './camera-scan.js';
import './printing.js';
import './offline-invoice.js';

// تفضيلات المستخدم (TAS-2768): window.PREFS من القالب، والحفظ على الحساب فتتبعه على كل أجهزته
const PREFS = window.PREFS ?? {};
const savePref = (data) => {
    const token = document.querySelector('meta[name=csrf-token]')?.content;
    if (!token || !document.body?.dataset.prefsUrl) return;
    fetch(document.body.dataset.prefsUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(data) }).catch(() => {});
};

// الوضع الفاتح/الداكن: زر الرأس يثبّت الوضع المعاكس للحالي (و«حسب الجهاز» من صفحة التفضيلات)
window.toggleTheme = () => {
    const dark = document.documentElement.classList.toggle('dark');
    PREFS.theme = dark ? 'dark' : 'light';
    localStorage.setItem('theme', PREFS.theme);
    savePref({ theme: PREFS.theme });
};
// اختيار قديم كان في المتصفح فقط: يُنقل إلى الحساب مرة واحدة
if (PREFS.migrateTheme) { savePref({ theme: PREFS.theme }); localStorage.themeSynced = '1'; }
// «حسب الجهاز»: يتبع تغيّر وضع الجهاز أثناء فتح الصفحة
if (PREFS.theme === 'system') matchMedia('(prefers-color-scheme: dark)').addEventListener?.('change', (e) => document.documentElement.classList.toggle('dark', e.matches));

// طيّ القائمة الجانبية وفتحها من زر الرأس: يُحفظ في التفضيلات (إلا في نقطة البيع، فطيّها هناك له تفضيل مستقل)
window.toggleNavRail = (btn) => {
    const on = document.documentElement.classList.toggle('nav-rail');
    btn?.setAttribute('aria-pressed', on);
    if (document.body.dataset.route !== 'pos') savePref({ nav_collapsed: on });
};

// تابات داخل الصفحة: <div data-tabs="key"> فيه [data-tab=x] و[data-panel=x]. التاب يتحفظ في الرابط (#tab-x) فيرجع له بعد الحفظ أو التحديث
const initTabs = (root) => {
    const tabs = [...root.querySelectorAll('[data-tab]')].filter((t) => t.closest('[data-tabs]') === root);
    const panels = [...root.querySelectorAll('[data-panel]')].filter((p) => p.closest('[data-tabs]') === root);
    const show = (key, push) => {
        // data-tab-alias: مفاتيح تبويبات قديمة ضُمّت إلى هذا التبويب، فتبقى روابطها (#tab-x) والتبويب المحفوظ صالحة
        if (!tabs.some((t) => t.dataset.tab === key)) key = tabs.find((t) => t.dataset.tabAlias?.split(' ').includes(key))?.dataset.tab ?? tabs[0]?.dataset.tab;
        tabs.forEach((t) => { const on = t.dataset.tab === key; t.setAttribute('aria-selected', on); t.tabIndex = on ? 0 : -1; t.classList.toggle('tab-on', on); });
        panels.forEach((p) => { p.hidden = p.dataset.panel !== key; });
        if (push) history.replaceState(null, '', '#tab-' + key);
        if (memo) sessionStorage[memo] = key;
    };
    // data-remember: يعود التبويب الأخير بعد الحفظ (التحويل بلا #)، ورابط #معرّف قسم داخل تبويب يفتحه ويمرر إليه
    const memo = root.hasAttribute('data-remember') ? 'tab:' + root.dataset.tabs + ':' + location.pathname : null;
    const panelOf = (hash) => {
        const el = hash.length > 1 && !hash.startsWith('#tab-') ? document.getElementById(decodeURIComponent(hash.slice(1))) : null;
        const p = el?.closest('[data-panel]');
        return p && panels.includes(p) ? [p.dataset.panel, el] : null;
    };
    const jump = (hash) => {
        const hit = panelOf(hash);
        if (!hit) return false;
        show(hit[0], false);
        requestAnimationFrame(() => hit[1].scrollIntoView({ block: 'start' }));
        return true;
    };
    tabs.forEach((t, i) => {
        t.addEventListener('click', () => show(t.dataset.tab, true));
        t.addEventListener('keydown', (e) => {
            const d = { ArrowLeft: 1, ArrowRight: -1 }[e.key]; // RTL: اليسار = التالي
            if (!d) return;
            const n = tabs[(i + d + tabs.length) % tabs.length];
            n.focus(); show(n.dataset.tab, true);
        });
    });
    const fromHash = location.hash.startsWith('#tab-') ? location.hash.slice(5) : null;
    if (!jump(location.hash)) show(fromHash ?? (memo && sessionStorage[memo]) ?? root.dataset.default ?? tabs[0]?.dataset.tab, false);
    // رابط #tab-x أو #قسم داخل نفس الصفحة
    addEventListener('hashchange', () => { const k = location.hash.slice(5); if (location.hash.startsWith('#tab-') && tabs.some((t) => t.dataset.tab === k || t.dataset.tabAlias?.split(' ').includes(k))) show(k, false); else jump(location.hash); });
};
// السايد بار المطوي يتوسع بمرور المؤشر: :hover في CSS، وهذه الفئة احتياط لمتصفحات لا تحدّث :hover
// (نافذة غير نشطة في تطبيق سطح المكتب، أو تغيّر العرض تحت المؤشر). تأخير الإغلاق يمنع الارتجاف عند الحافة
// وفي تفضيل «بالنقر فقط» (html.nav-click) لا يتوسع بالمرور: النقر على القائمة يفتحها، والنقر خارجها أو Esc يطويها
const navClick = () => document.documentElement.classList.contains('nav-click');
document.querySelectorAll('.side-rail > aside').forEach((aside) => {
    let t;
    aside.addEventListener('pointerenter', (e) => { if (e.pointerType !== 'touch' && !navClick()) { clearTimeout(t); aside.classList.add('rail-open'); } });
    aside.addEventListener('pointerleave', () => { if (navClick()) return; clearTimeout(t); t = setTimeout(() => aside.classList.remove('rail-open'), 120); });
    aside.addEventListener('click', (e) => {
        if (!navClick() || aside.classList.contains('rail-open') || getComputedStyle(aside).position !== 'fixed') return;
        // النقرة الأولى على القائمة المطوية تفتحها فقط (حتى لو وقعت على رابط)، والتالية تتنقل
        if (e.target.closest('a')) e.preventDefault();
        aside.classList.add('rail-open');
    }, true);
    document.addEventListener('click', (e) => { if (navClick() && !aside.contains(e.target)) aside.classList.remove('rail-open'); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && aside.classList.contains('rail-open')) { aside.classList.remove('rail-open'); document.activeElement?.blur(); } });
});

// Enter في بحث الخريطة لا يرسل النموذج المحيط ولو قبل تحميل الخريطة (TAS-3047)؛ والبحث نفسه في mapSearch()
document.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.matches?.('[data-ms-q]')) e.preventDefault(); }, true);

// صوت عند زيادة تنبيهات الجرس منذ آخر صفحة (تفضيل «صوت التنبيهات»)
(() => {
    const bell = document.querySelector('[data-bell]');
    if (!bell) return;
    const n = +bell.dataset.bell, last = +(sessionStorage.bellCount ?? n);
    sessionStorage.bellCount = n;
    if (PREFS.bell_sound && n > last) window.prefBeep?.();
})();

// السايد بار أكورديون: فتح قسم يقفل الباقي
document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-nav-toggle]');
    if (!btn) return;
    const open = btn.getAttribute('aria-expanded') !== 'true';
    btn.closest('nav').querySelectorAll('[data-nav-toggle]').forEach((b) => {
        const on = b === btn && open;
        b.setAttribute('aria-expanded', on);
        b.closest('[data-nav-group]').querySelector('[data-nav-items]').hidden = !on;
    });
    if (open) btn.closest('[data-nav-group]').scrollIntoView({ block: 'nearest', behavior: 'smooth' });
});
const bootTabs = () => document.querySelectorAll('[data-tabs]').forEach(initTabs);
document.readyState === 'loading' ? addEventListener('DOMContentLoaded', bootTabs) : bootTabs();

// تابات العمل: كل شاشة تفتحها تبقى تاب في الشريط فوق (لكل نافذة متصفح لحالها). فتح شاشة أخرى من أي رابط يفتح تابًا
// جديدًا (أو ينتقل إلى تابها إن كان مفتوحًا)، والتنقل داخل الشاشة نفسها وإرسال النماذج يحدّثان رابط التاب الحالي.
const ws = (() => {
    const bar = document.getElementById('wsBar');
    if (!bar || document.documentElement.classList.contains('in-frame')) return null; // داخل نافذة منبثقة: لا تابات عمل (sessionStorage مشترك مع الصفحة الأم)
    const KEY = 'ws.tabs', ACT = 'ws.active', NEW = 'ws.new', MAX = 12;
    const read = () => { try { return JSON.parse(sessionStorage.getItem(KEY)) || []; } catch { return []; } };
    const save = (tabs, active) => { sessionStorage.setItem(KEY, JSON.stringify(tabs)); sessionStorage.setItem(ACT, active); };
    const here = location.pathname + location.search;
    const title = (document.querySelector('main h1')?.textContent || document.title.split(' — ')[0]).trim();
    const uid = () => Math.random().toString(36).slice(2, 9);
    let tabs = read(), active = sessionStorage.getItem(ACT);
    // صفحات ما تنفتح كتاب (تحميل/طباعة) ما توصل هنا لأنها بدون هذا الشريط
    if (sessionStorage.getItem(NEW) === here || !tabs.some((t) => t.id === active)) {
        sessionStorage.removeItem(NEW);
        const same = tabs.find((t) => t.url === here);
        if (same) active = same.id;
        else { active = uid(); tabs.push({ id: active, url: here, title }); }
        tabs = tabs.slice(-MAX);
    } else {
        const t = tabs.find((x) => x.id === active);
        t.url = here; t.title = title;
    }
    save(tabs, active);

    // تعديلات ما انحفظت: نسأل قبل ترك الصفحة لتاب ثاني
    let dirty = false;
    document.addEventListener('input', (e) => { const f = e.target.closest('form'); if (f && (f.getAttribute('method') || '').toLowerCase() === 'post' && !f.closest('dialog')) dirty = true; });
    document.addEventListener('submit', () => { dirty = false; });
    const leave = () => !dirty || confirm(__('توجد تعديلات لم تُحفظ في هذه الشاشة. هل تريد المغادرة؟'));

    const go = (url) => { location.href = url; };
    const open = (url) => {
        if (!leave()) return;
        // عند الحد يُغلق أقدم تبويب غير النشط بدل رفض الفتح
        while (tabs.length >= MAX) { const i = tabs.findIndex((t) => t.id !== active); if (i < 0) break; tabs.splice(i, 1); }
        save(tabs, active);
        sessionStorage.setItem(NEW, new URL(url, location.href).pathname + new URL(url, location.href).search);
        dirty = false; go(url);
    };
    // نقرة عادية على رابط لشاشة أخرى: تنتقل إلى تبويبها إن كان مفتوحًا، وإلا تفتح تبويبًا جديدًا.
    // صفحات الإنشاء (‎/create) تفتح تبويبًا جديدًا دائمًا ليمكن فتح أكثر من أمر بيع أو عرض سعر.
    const visit = (u) => {
        const url = u.pathname + u.search;
        const t = tabs.find((x) => x.url === url) || (!/\/create$/.test(u.pathname) && tabs.find((x) => new URL(x.url, location.origin).pathname === u.pathname));
        if (!t) return open(u.href);
        if (!leave()) return;
        save(tabs, t.id); dirty = false; go(u.href);
    };
    const close = (id) => {
        const i = tabs.findIndex((t) => t.id === id);
        if (i < 0) return;
        if (id === active && !leave()) return;
        tabs.splice(i, 1);
        if (!tabs.length) tabs.push({ id: uid(), url: document.body.dataset.home || '/', title: __('اللوحة') });
        if (id === active) { const n = tabs[Math.min(i, tabs.length - 1)]; save(tabs, n.id); dirty = false; go(n.url); return; }
        save(tabs, active); render();
    };
    const render = () => {
        const box = document.getElementById('wsTabs');
        box.replaceChildren(...tabs.map((t) => {
            const a = document.createElement('a');
            a.href = t.url; a.className = 'group wtab' + (t.id === active ? ' wtab-on' : '');
            a.setAttribute('role', 'tab'); a.setAttribute('aria-selected', t.id === active); a.title = t.title;
            a.innerHTML = '<span class="truncate"></span><button type="button" class="grid size-5 shrink-0 place-items-center rounded-md text-slate-400 opacity-60 hover:bg-slate-200 hover:text-slate-900 group-hover:opacity-100 dark:hover:bg-slate-700 dark:hover:text-white" aria-label="' + __('إغلاق التبويب') + '">✕</button>';
            a.firstChild.textContent = t.title;
            a.addEventListener('click', (e) => {
                if (e.target.closest('button')) { e.preventDefault(); close(t.id); return; }
                if (e.ctrlKey || e.metaKey || e.button === 1) return; // تاب متصفح عادي
                e.preventDefault();
                if (t.id === active || !leave()) return;
                save(tabs, t.id); dirty = false; go(t.url);
            });
            a.addEventListener('auxclick', (e) => { if (e.button === 1) { e.preventDefault(); close(t.id); } });
            return a;
        }));
        bar.classList.toggle('sm:flex', tabs.length > 0);
        box.querySelector('.wtab-on')?.scrollIntoView({ inline: 'nearest', block: 'nearest' });
    };
    render();
    document.getElementById('wsNew').addEventListener('click', () => open(document.body.dataset.home || '/'));
    // كل نقرة على رابط داخلي لشاشة أخرى تفتح تبويب عمل (Shift+نقرة = تبويب جديد دائمًا).
    // الروابط داخل الشاشة نفسها (الترقيم، والفلاتر، والفرز، و#) تبقى في التبويب الحالي، وdata-ws="same" يُبقي أي رابط فيه.
    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.altKey) return;
        const a = e.target.closest('a[href]');
        if (!a || a.target || a.closest('#wsBar') || a.hasAttribute('download') || a.closest('[data-ws="same"]')) return;
        const u = new URL(a.href, location.href);
        if (u.origin !== location.origin || !/^https?:$/.test(u.protocol)) return;
        if (e.shiftKey) { e.preventDefault(); open(u.href); return; }
        // رابط التفاصيل المنبثقة ([data-peek]) تفتحه النافذة لا تبويب جديد
        const peek = a.closest('[data-peek]');
        if (peek && (peek === a || a.hasAttribute('data-peek-link'))) return;
        if (u.pathname === location.pathname) return;
        // الملفات والطباعة ليست شاشات: تبقى كما هي
        if (/\/(print|export|pdf|template|logout)(\/|$)|\.(pdf|xlsx|csv)$/.test(u.pathname) || /(^|&)(export|pdf|format)=/.test(u.search.slice(1))) return;
        e.preventDefault(); visit(u);
    });
    addEventListener('keydown', (e) => {
        if (e.defaultPrevented) return; // الصفحة استعملت الاختصار (Alt+T الطاولات في نقطة بيع المطعم)
        if (e.altKey && (e.key === 't' || e.key === 'ت')) { e.preventDefault(); open(document.body.dataset.home || '/'); }
        if (e.altKey && (e.key === 'w' || e.key === 'ص')) { e.preventDefault(); close(active); }
    });
    return { open, close };
})();
window.ws = ws;

// داخل نافذة منبثقة (html.in-frame، TAS-3039): رابط إلى شاشة الصفحة الأم نفسها يُفتح فيها لا داخل الإطار
if (document.documentElement.classList.contains('in-frame')) {
    document.addEventListener('click', (e) => {
        const a = e.target.closest('a[href]');
        if (!a || a.target || e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey) return;
        const u = new URL(a.href, location.href);
        if (u.origin === location.origin && u.pathname === top.location.pathname) { e.preventDefault(); top.location.href = u.href; }
    });
}

// عنوان الصفحة الثابت: يأخذ مكانه تحت الرأس وتابات العمل، ويظهر له حد سفلي عندما يلتصق
(() => {
    const top = document.getElementById('topBar'), head = document.getElementById('pageHead');
    if (!top || !head) return;
    // --stick = ارتفاع الرأس، و--stick2 = الرأس + عنوان الصفحة (للفلاتر الثابتة تحته)
    const set = () => { const st = document.documentElement.style; st.setProperty('--stick', top.offsetHeight + 'px'); st.setProperty('--stick2', top.offsetHeight + (getComputedStyle(head).position === 'sticky' ? head.offsetHeight : 0) + 'px'); };
    const stuck = () => head.classList.toggle('is-stuck', scrollY > 0 && head.getBoundingClientRect().top <= top.offsetHeight + 1);
    set(); stuck();
    const ro = new ResizeObserver(set); ro.observe(top); ro.observe(head);
    addEventListener('scroll', stuck, { passive: true });
})();

// اختيار العميل/المورد بنافذة بحث بدل القائمة المنسدلة: <select data-picker="customer|supplier" [data-picker-add="0"]>.
// القائمة الأصلية تبقى (مخفية) فكل منطق الصفحة اللي يقرأ value وselectedOptions يشتغل كما هو، والإضافة السريعة تضيف <option> جديد وتختاره.
const picker = (() => {
    // حقول العنوان الوطني (NationalAddress::KEYS)
    const NA_KEYS = ['short_address', 'region', 'city', 'district', 'street', 'building', 'additional_number', 'postal_code', 'lat', 'lng'];
    const norm = (s) => String(s || '').toLowerCase().replace(/[ً-ْـ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
        .replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/\s+/g, ' ').trim();
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const T = Object.defineProperties({}, Object.fromEntries(Object.entries({ customer: ['العميل', 'عميل', 'ابحث بالاسم أو الجوال أو الرقم الضريبي…'], supplier: ['المورد', 'مورد', 'ابحث باسم المورد أو جواله أو رقمه الضريبي…'], any: ['الطرف', 'طرف', 'ابحث بالاسم أو الجوال…'], product: ['الصنف', 'صنف', 'ابحث باسم الصنف أو رمزه…'], account: ['الحساب', 'حساب', 'ابحث برقم الحساب أو اسمه…'], activity: ['النشاط', 'نشاطًا', 'ابحث عن نشاطك، مثل: إطارات أو صيدلية أو مقهى…'] }).map(([k, v]) => [k, { get: () => v.map((s) => __(s)), enumerable: true }]))); // تُترجم عند الاستعمال: بعض الصفحات تعرّف I18N بعد هذا السكربت
    let dlg, sel, rows = [], hi = 0, editId = null; // editId = الطرف الجاري تعديله من النافذة

    const build = () => {
        dlg = document.createElement('dialog');
        dlg.className = 'pk-dlg pk-party';
        dlg.innerHTML = `
            <div class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h3 class="text-lg font-bold" data-pk-title></h3>
                <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" data-pk-close aria-label="${__('إغلاق')}">✕</button>
            </div>
            <div data-pk-find>
                <div class="p-4 pb-2">
                    <div class="flex flex-col gap-2 sm:flex-row">
                    <div class="relative min-w-0 flex-1">
                        <svg class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                        <input type="text" class="input !h-full !rounded-xl !py-2.5 !ps-9 !pe-28" data-pk-q autocomplete="off" aria-label="${__('بحث')}">
                        <button type="button" class="btn btn-primary absolute end-1.5 top-1/2 !h-8 -translate-y-1/2 !px-3 !py-0 text-xs" data-pk-add>+ ${__('إضافة')}</button>
                    </div>
                    <select class="input shrink-0 !rounded-xl !py-2.5 sm:!w-auto sm:max-w-[45%]" data-pk-grp aria-label="${__('الفئة')}" hidden></select>
                    </div>
                    <div class="mt-2 flex items-center justify-between text-[11px] text-slate-400"><span data-pk-count></span><span class="hidden sm:inline"><span class="kbd">↑</span> <span class="kbd">↓</span> ${__('للتنقل')} · <span class="kbd">Enter</span> ${__('اختيار')}<span data-pk-addhint> · <span class="kbd">Alt</span>+<span class="kbd">N</span> ${__('إضافة')}</span></span></div>
                </div>
                <ul class="max-h-[50vh] min-h-40 overflow-y-auto px-2 pb-3" role="listbox" data-pk-list></ul>
            </div>
            <form data-pk-form hidden class="pk-form" novalidate>
                <div class="pk-body">
                    <div class="space-y-4">
                        <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="${__('النوع')}">
                            <label class="pk-seg"><input type="radio" name="kind" value="individual" class="sr-only" checked><span>${__('فرد')}</span></label>
                            <label class="pk-seg"><input type="radio" name="kind" value="company" class="sr-only"><span>${__('شركة / مؤسسة')}</span></label>
                        </div>
                        <div><label class="label" for="pk-name">${__('الاسم')}</label><input id="pk-name" name="name" class="input" maxlength="255" required><p class="pk-err" data-err="name"></p></div>
                        <div><label class="label" for="pk-phone">${__('الجوال')}</label><input id="pk-phone" name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"><p class="pk-err" data-err="phone"></p></div>
                        <div class="hidden rounded-xl border border-slate-300 bg-slate-50 p-3 text-sm text-slate-800 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200" data-pk-dup></div>
                        <details class="pk-adv" data-pk-adv>
                            <summary>${__('إضافة بيانات متقدمة')} <span class="text-xs font-normal text-slate-400">(${__('اختيارية')})</span></summary>
                            <div class="grid gap-3 pt-3 sm:grid-cols-2">
                                <div><label class="label" for="pk-email">${__('البريد')}</label><input id="pk-email" name="email" type="email" class="input" dir="ltr" placeholder="name@mail.com"><p class="pk-err" data-err="email"></p></div>
                                <div data-pk-ind><label class="label" for="pk-nid">${__('الهوية / الإقامة')}</label><input id="pk-nid" name="national_id" class="input" dir="ltr" inputmode="numeric" maxlength="10" placeholder="1xxxxxxxxx"><p class="pk-err" data-err="national_id"></p></div>
                                <div class="sm:col-span-2"><label class="label" for="pk-notes">${__('ملاحظات')}</label><textarea id="pk-notes" name="notes" rows="2" class="input" maxlength="1000" placeholder="${__('تظهر للموظفين فقط')}"></textarea><p class="pk-err" data-err="notes"></p></div>
                            </div>
                        </details>
                    </div>
                    <div class="pk-side grid content-start gap-3 sm:grid-cols-2" data-pk-side hidden>
                        <div class="sm:col-span-2" data-pk-taxhead hidden><p class="text-sm font-semibold">${__('البيانات الضريبية')}</p><p class="text-xs text-slate-500">${__('الرقم الضريبي والسجل التجاري والعنوان الوطني كما تظهر في الفاتورة الضريبية. عنوان التوصيل يُضاف منفصلًا.')}</p></div>
                        <div data-pk-vatbox><label class="label" for="pk-vat">${__('الرقم الضريبي')} <span class="text-xs font-normal text-slate-400">(${__('اختياري')})</span></label><input id="pk-vat" name="vat_number" class="input" dir="ltr" inputmode="numeric" maxlength="15" placeholder="3xxxxxxxxxxxxx3"><p class="pk-err" data-err="vat_number"></p></div>
                        <div data-pk-co hidden><label class="label" for="pk-cr">${__('السجل التجاري')}</label><input id="pk-cr" name="cr_number" class="input" dir="ltr" maxlength="20"><p class="pk-err" data-err="cr_number"></p></div>
                        <div class="sm:col-span-2" data-pk-delhead><p class="text-sm font-semibold">${__('عنوان التوصيل')}</p></div>
                        <div class="sm:col-span-2" data-pk-addr data-geo-row><label class="label" for="pk-short">${__('العنوان المختصر')}</label>
                            <div class="flex flex-wrap gap-2"><input id="pk-short" name="short_address" class="input min-w-0 flex-1 basis-36 font-mono uppercase tracking-wider" dir="ltr" maxlength="8" placeholder="ABCD1234" autocomplete="off">
                            ${window.GeoPick?.enabled ? `<button type="button" class="btn btn-ghost shrink-0" data-geo-fetch>${__('جلب الموقع')}</button><button type="button" class="btn btn-ghost shrink-0" data-geo-map>${__('من الخريطة')}</button>` : ''}</div>
                            <p class="pk-err" data-err="primary.short_address"></p><input type="hidden" name="region"><input type="hidden" name="lat"><input type="hidden" name="lng"></div>
                        <div data-pk-addr><label class="label" for="pk-city">${__('المدينة')}</label><input id="pk-city" name="city" class="input"><p class="pk-err" data-err="primary.city"></p></div>
                        <div data-pk-addr><label class="label" for="pk-dist">${__('الحي')}</label><input id="pk-dist" name="district" class="input"><p class="pk-err" data-err="primary.district"></p></div>
                        <div data-pk-addr><label class="label" for="pk-street">${__('الشارع')}</label><input id="pk-street" name="street" class="input"><p class="pk-err" data-err="primary.street"></p></div>
                        <div data-pk-addr><label class="label" for="pk-bld">${__('رقم المبنى')}</label><input id="pk-bld" name="building" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="20"><p class="pk-err" data-err="primary.building"></p></div>
                        <div data-pk-addr><label class="label" for="pk-add">${__('الرقم الإضافي')}</label><input id="pk-add" name="additional_number" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="4"><p class="pk-err" data-err="primary.additional_number"></p></div>
                        <div data-pk-addr><label class="label" for="pk-zip">${__('الرمز البريدي')}</label><input id="pk-zip" name="postal_code" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="5"><p class="pk-err" data-err="primary.postal_code"></p></div>
                        <div class="sm:col-span-2" data-pk-addr data-pk-deldet><label class="label" for="pk-details">${__('وصف المبنى')}</label><input id="pk-details" name="details" class="input" maxlength="255" placeholder="${__('مثال: عمارة بيضاء، الدور الثاني')}"><p class="pk-err" data-err="primary.details"></p></div>
                    </div>
                </div>
                <div class="flex shrink-0 justify-end gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                    <button type="button" class="btn btn-ghost" data-pk-back>${__('العودة إلى البحث')}</button>
                    <button class="btn btn-primary" data-pk-save>${__('حفظ واختيار')}</button>
                </div>
            </form>`;
        document.body.append(dlg);
        const $ = (s) => dlg.querySelector(s);
        $('[data-pk-close]').onclick = () => dlg.close();
        dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
        $('[data-pk-q]').addEventListener('input', () => { hi = 0; list(); });
        $('[data-pk-grp]').addEventListener('change', () => { hi = 0; list(); $('[data-pk-q]').focus(); });
        $('[data-pk-q]').addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); hi = Math.max(0, Math.min(rows.length - 1, hi + (e.key === 'ArrowDown' ? 1 : -1))); mark(); }
            if (e.key === 'Enter') { e.preventDefault(); rows[hi] ? choose(rows[hi].value) : $('[data-pk-vat]') ? byVat() : addMode(); }
        });
        dlg.addEventListener('keydown', (e) => { if (e.altKey && (e.key === 'n' || e.key === 'ى')) { e.preventDefault(); addMode(); } });
        $('[data-pk-add]').onclick = () => addMode();
        $('[data-pk-back]').onclick = () => findMode();
        $('[data-pk-list]').addEventListener('click', (e) => {
            const ed = e.target.closest('[data-pk-edit]'); if (ed) return editMode(ed.dataset.pkEdit);
            const li = e.target.closest('[data-v]'); if (li) choose(li.dataset.v);
        });
        // اختيار «شركة» يفتح البيانات المتقدمة لأن فيها البيانات الضريبية
        dlg.querySelectorAll('[name=kind]').forEach((r) => r.addEventListener('change', () => { vatHint(); if (r.checked && r.value === 'company') adv(true); }));
        $('[data-pk-adv]').addEventListener('toggle', side);
        wide.addEventListener?.('change', () => adv($('[data-pk-adv]').open));
        $('[data-pk-form]').addEventListener('submit', save);
    };
    const $ = (s) => dlg.querySelector(s);
    // نموذج الإضافة/التعديل على الشاشة العريضة (أجهزة الكاشير الأفقية): عمودان، والبيانات المتقدمة ظاهرة دائمًا بلا زر طي.
    // وعلى الضيقة عمود واحد، والعمود الثاني (الضريبية والعنوان) يظهر مع «إضافة بيانات متقدمة».
    const wide = matchMedia('(min-width: 48rem)');
    const side = () => {
        const co = $('[name=kind]:checked').value === 'company', one = !co && !!editId; // تعديل الفرد: لا عنوان في النافذة
        dlg.classList.toggle('pk-one', one);
        $('[data-pk-side]').hidden = one || !$('[data-pk-adv]').open;
    };
    const adv = (on) => { $('[data-pk-adv]').open = on || wide.matches; side(); };
    // الجوال (data-phone) أول التفاصيل تحت الاسم، ثم الباقي (العربون، النقاط…)، ما لم يكن هو الاسم أو موجودًا في النص
    const opts = () => [...sel.options].map((o) => {
        const [name, ...rest] = o.textContent.split(' · '), phone = o.dataset.phone || '';
        const meta = [phone && !o.textContent.includes(phone) ? phone : '', ...rest.map((x) => x.trim())].filter(Boolean).join(' · ');
        // الخيارات داخل optgroup تُعرض تحت عنوان مجموعتها، والبحث باسم المجموعة يجد كل خياراتها
        const group = o.parentElement?.tagName === 'OPTGROUP' ? o.parentElement.label : '';
        return { value: o.value, name: name.trim(), meta, group, hay: norm(o.textContent + ' ' + group + ' ' + Object.values(o.dataset).join(' ')), empty: o.value === '' };
    });
    // الجوال بأي صيغة: ‎+966 و966 و00966 تصير 0 (والأرقام العربية يوحّدها norm)
    const phoneQ = (w) => (/^(\+|00)?9665\d*$/.test(w) ? w.replace(/^(\+|00)?966/, '0') : w);
    // عدد الأنشطة بصيغة العدد (نشاط واحد، نشاطان، 3–10 أنشطة، 11+ نشاطًا؛ وبالإنجليزية activity/activities)، وبقية الأنواع كما هي
    const countText = (n) => sel.dataset.picker !== 'activity' ? `${n} ${T[sel.dataset.picker][1]}`
        : document.documentElement.lang === 'en' ? (n === 1 ? '1 activity' : `${n} activities`)
        : (n === 1 ? 'نشاط واحد' : n === 2 ? 'نشاطان' : n % 100 >= 3 && n % 100 <= 10 ? `${n} أنشطة` : `${n} نشاطًا`);
    const editable = () => ['customer', 'supplier', 'any'].includes(sel.dataset.picker) && sel.dataset.pickerAdd !== '0';
    const list = () => {
        const q = norm($('[data-pk-q]').value), words = q.split(' ').filter(Boolean).map(phoneQ);
        // قائمة الفئة (data-picker-groups="1") تحصر الخيارات في مجموعة واحدة، وتعمل مع البحث معًا
        const grp = $('[data-pk-grp]').hidden ? '' : $('[data-pk-grp]').value;
        const all = opts().filter((r) => !grp || r.group === grp);
        rows = all.filter((r) => (r.empty ? !words.length : words.every((w) => r.hay.includes(w)))).slice(0, all.some((r) => r.group) ? 300 : 80);
        const total = all.filter((r) => !r.empty).length, found = rows.filter((r) => !r.empty).length;
        $('[data-pk-count]').textContent = words.length ? __f(':found نتيجة من :total', { found, total }) : countText(total);
        const add = sel.dataset.pickerAdd !== '0';
        $('[data-pk-list]').innerHTML = rows.length ? rows.map((r, i) => `${r.group && r.group !== rows[i - 1]?.group ? `<li role="presentation" class="pk-group">${esc(r.group)}</li>` : ''}
            <li role="option" data-v="${esc(r.value)}" data-i="${i}" class="pk-row${r.value === sel.value ? ' pk-cur' : ''}" aria-current="${r.value === sel.value}">
                ${r.value === sel.value
                    ? `<span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-900 text-white dark:bg-white dark:text-slate-900" title="${__('المختار')}"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>`
                    : `<span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-sm font-bold dark:bg-slate-800">${r.empty ? '—' : esc(r.name.slice(0, 1))}</span>`}
                <span class="min-w-0 flex-1"><span class="block truncate font-medium">${esc(r.name)}${r.value === sel.value ? ` <span class="text-xs font-normal text-slate-500">· ${__('المختار')}</span>` : ''}</span>${r.meta ? `<span class="block truncate text-xs text-slate-500">${r.meta.split(' · ').map((m) => /^[\d+]+$/.test(m) ? `<bdi dir="ltr">${esc(m)}</bdi>` : esc(m)).join(' · ')}</span>` : ''}</span>
                ${!r.empty && editable() ? `<button type="button" class="pk-edit" data-pk-edit="${esc(r.value)}" title="${__('تعديل البيانات')}" aria-label="${__('تعديل البيانات')}"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16v4z"/><path d="M13.5 6.5l4 4"/></svg></button>` : ''}
            </li>`).join('')
            : vatQ() && add && sel.dataset.picker !== 'supplier' ? `<li class="px-4 py-8 text-center text-sm text-slate-500"><p>${__('لا يوجد عميل بهذا الرقم الضريبي في ملفاتك.')}</p><div class="mt-3"><button type="button" class="btn btn-primary" data-pk-vat>${__('جلب بيانات المنشأة بالرقم الضريبي')}</button></div><p class="pk-err mt-2" data-pk-vaterr></p></li>`
            : `<li class="px-4 py-10 text-center text-sm text-slate-500">${__f('لا توجد نتائج لـ «:q».', { q: esc($('[data-pk-q]').value) })}${add ? `<div class="mt-3"><button type="button" class="btn btn-primary" data-pk-add2>+ ${__f('إضافة «:q» ك:what جديد', { q: esc($('[data-pk-q]').value), what: T[sel.dataset.picker][1] })}</button></div>` : ''}</li>`;
        dlg.querySelector('[data-pk-add2]')?.addEventListener('click', addMode);
        dlg.querySelector('[data-pk-vat]')?.addEventListener('click', byVat);
        mark();
    };
    // رقم ضريبي سعودي في البحث (15 رقمًا يبدأ وينتهي بـ 3، والأرقام العربية يوحّدها norm)
    const vatQ = () => { const d = norm($('[data-pk-q]').value).replace(/\s/g, ''); return /^3\d{13}3$/.test(d) ? d : null; };
    // عميل المنشأة بالرقم الضريبي فقط: من ملفاتنا أو دليل المنصة بالاسم والسجل والعنوان الوطني، وإلا تُكمل بياناته مرة واحدة
    async function byVat() {
        const vat = vatQ(), btn = $('[data-pk-vat]'), err = $('[data-pk-vaterr]');
        if (!vat || !btn) return;
        btn.disabled = true; btn.textContent = __('جارٍ البحث…');
        try {
            const r = await fetch('/parties/by-vat', { method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' },
                body: JSON.stringify({ vat }) });
            const d = await r.json().catch(() => ({}));
            if (r.ok) {
                addOption(d.party);
                window.toast?.(d.source === 'directory' ? __f('أُضيفت «:name» ببياناتها كاملة من الرقم الضريبي.', { name: d.party.name }) : __f('اختير «:name».', { name: d.party.name }), d.party.gaps?.length ? 'warning' : 'success');
                return;
            }
            if (r.status === 404) {
                // غير موجودة في الدليل: نموذج الإضافة كشركة والرقم الضريبي مكتوب، مع رسالة الخادم
                addMode(); const f = $('[data-pk-form]');
                f.kind.value = 'company'; vatHint(); f.vat_number.value = vat; f.phone.value = ''; f.name.value = '';
                adv(true); $('[data-err=name]').textContent = d.message || ''; f.name.focus();
                return;
            }
            err.textContent = d.message || __('تعذّر البحث — حاول مرة أخرى.');
        } catch { err.textContent = __('لا يوجد اتصال بالخادم — البحث يحتاج إلى اتصال بالإنترنت.'); }
        finally { if (btn.isConnected) { btn.disabled = false; btn.textContent = __('جلب بيانات المنشأة بالرقم الضريبي'); } }
    }
    // التمرير داخل القائمة فقط (scrollIntoView كان يحرّك الصفحة كلها)
    const mark = () => dlg.querySelectorAll('.pk-row').forEach((li) => {
        const on = +li.dataset.i === hi; li.classList.toggle('pk-hi', on); li.setAttribute('aria-selected', on);
        if (!on) return;
        const ul = li.parentElement;
        if (li.offsetTop < ul.scrollTop) ul.scrollTop = li.offsetTop - 8;
        else if (li.offsetTop + li.offsetHeight > ul.scrollTop + ul.clientHeight) ul.scrollTop = li.offsetTop + li.offsetHeight - ul.clientHeight + 8;
    });
    const choose = (v) => {
        sel.value = v; dlg.close();
        sel.dispatchEvent(new Event('input', { bubbles: true })); sel.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const findMode = () => { dlg.classList.remove('pk-form-on', 'pk-one'); $('[data-pk-form]').hidden = true; $('[data-pk-find]').hidden = false; $('[data-pk-title]').textContent = __f('اختر :what', { what: T[sel.dataset.picker][0] }); $('[data-pk-q]').focus(); };
    // الفرد ما له رقم ضريبي: الحقل يختفي ويتصفر، والشركة يلزمها
    const vatHint = () => {
        const co = $('[name=kind]:checked').value === 'company';
        $('[data-pk-vatbox]').hidden = !co; if (!co) $('#pk-vat').value = ''; // الرقم الضريبي اختياري، في البيانات المتقدمة
        $('[data-pk-ind]').hidden = co; $('[data-pk-co]').hidden = !co;
        // الشركة: حقول العنوان هي عنوانها الوطني (الضريبي)، في الإضافة والتعديل. الفرد: عنوان توصيل في الإضافة فقط
        // (عناوين التوصيل قائمة مستقلة لا تُخلط بالعنوان الضريبي — TAS-3405)
        $('#pk-email').parentElement.classList.toggle('sm:col-span-2', co);
        $('[data-pk-taxhead]').hidden = !co;
        dlg.querySelectorAll('[data-pk-addr]').forEach((d) => (d.hidden = !co && !!editId));
        dlg.querySelectorAll('[data-pk-delhead],[data-pk-deldet]').forEach((d) => (d.hidden = co || !!editId));
        side();
    };
    const addMode = () => {
        if (sel.dataset.pickerAdd === '0') return;
        if (sel.dataset.picker === 'product') {
            // صنف غير موجود: نافذة «صنف جديد» نفسها، ثم يُختار في هذا الحقل (والصفحة تلتقطه بحدث picker:created)
            const s = sel, q = $('[data-pk-q]').value.trim();
            dlg.close();
            window.productFinder.create({ add: 'stock', onPick: (p) => {
                sel = s; s.dispatchEvent(new CustomEvent('picker:created', { detail: p, bubbles: true }));
                addOption({ id: p.id, label: p.name + (p.sku ? ' · #' + p.sku : ''), vat_number: p.vat }); // data-vat = ضريبة الصنف في صفوف المشتريات
            } }, q);
            return;
        }
        const f = $('[data-pk-form]'), q = $('[data-pk-q]').value.trim();
        resetForm(f);
        const digits = q.replace(/[^\d٠-٩+]/g, '');
        if (q && digits.length >= 7 && digits.length >= q.replace(/\s/g, '').length - 1) f.phone.value = digits; else f.name.value = q;
        // المورد غالبًا شركة، والعميل غالبًا فرد
        f.kind.value = sel.dataset.picker === 'supplier' ? 'company' : 'individual';
        $('[data-pk-find]').hidden = true; f.hidden = false; dlg.classList.add('pk-form-on'); $('[data-pk-title]').textContent = __f('إضافة :what جديد', { what: T[sel.dataset.picker][1] });
        vatHint(); (f.name.value ? f.phone : f.name).focus();
    };
    const resetForm = (f) => {
        editId = null; f.reset(); f.querySelectorAll('.pk-err').forEach((p) => (p.textContent = '')); $('[data-pk-dup]').classList.add('hidden'); adv(false);
        $('[data-pk-save]').textContent = __('حفظ واختيار'); f.notes.maxLength = 1000;
    };
    // تعديل بيانات طرف موجود من النافذة نفسها (الاسم والجوال والبريد والهوية/الضريبي والملاحظات؛ العناوين من صفحة الطرف)
    const editMode = async (id) => {
        const f = $('[data-pk-form]');
        resetForm(f);
        let p;
        try { p = (await (await fetch(`/parties/${id}/quick`, { credentials: 'same-origin', headers: { Accept: 'application/json' } })).json()).party; } catch { p = null; }
        if (!p) { $('[data-pk-count]').textContent = __('لا يوجد اتصال بالخادم — التعديل يحتاج إلى اتصال بالإنترنت.'); return; }
        editId = String(p.id);
        f.kind.value = p.kind; vatHint();
        ['name', 'phone', 'email', 'national_id', 'vat_number', 'cr_number', 'notes'].forEach((k) => { if (f.elements[k]) f.elements[k].value = p[k] ?? ''; });
        NA_KEYS.forEach((k) => (f.elements[k].value = p.address?.[k] ?? ''));
        f.notes.maxLength = 5000; $('[data-pk-save]').textContent = __('حفظ');
        adv(!!(p.email || p.national_id || p.vat_number || p.cr_number || p.notes || (p.kind === 'company' && Object.keys(p.address || {}).length)));
        $('[data-pk-find]').hidden = true; f.hidden = false; dlg.classList.add('pk-form-on');
        $('[data-pk-title]').textContent = __f('تعديل بيانات :what', { what: T[sel.dataset.picker][0] });
        f.name.focus(); f.name.select();
    };
    // بعد التعديل: يتحدث نص الخيار (الاسم أولًا والباقي كما هو) وبياناته
    const refreshOption = (p) => {
        const o = [...sel.options].find((x) => x.value === String(p.id)); if (!o) return addOption(p);
        const rest = o.textContent.split(' · ').slice(1).filter((x) => x.trim() !== (o.dataset.phone || ''));
        o.textContent = [p.name + (p.kind === 'company' && sel.id === 'party' ? ` (${__('شركة')})` : ''), ...rest].join(' · ');
        o.dataset.phone = p.phone || ''; o.dataset.vat = p.vat_number || ''; if (p.kind) o.dataset.kind = p.kind; if ('gaps_text' in p) o.dataset.gaps = p.gaps_text;
        // الطرف الذي نُقل منه الرقم: يُحذف رقمه من قائمته أيضًا
        if (p.phone) [...sel.options].forEach((x) => { if (x !== o && x.dataset.phone === p.phone) x.dataset.phone = ''; });
        choose(String(p.id));
    };
    const addOption = (p) => {
        let o = [...sel.options].find((x) => x.value === String(p.id));
        if (!o) {
            // الجوال يقرؤه حقل الاستلام والتوصيل (TAS-3699)، فلا يظهر حقل جوال ثانٍ للعميل الجديد
            o = new Option(p.label, p.id); o.dataset.vat = p.vat_number || ''; if (p.phone) o.dataset.phone = p.phone; if (p.kind) o.dataset.kind = p.kind; if (p.gaps_text) o.dataset.gaps = p.gaps_text;
            const after = [...sel.options].find((x) => x.value !== '' && x.textContent.localeCompare(p.label, 'ar') > 0);
            sel.add(o, after || null);
        }
        choose(String(p.id));
    };
    async function save(e, move = false) {
        e.preventDefault?.();
        const f = $('[data-pk-form]'), btn = $('[data-pk-save]');
        f.querySelectorAll('.pk-err').forEach((p) => (p.textContent = '')); $('[data-pk-dup]').classList.add('hidden');
        if (!f.name.value.trim()) { $('[data-err=name]').textContent = __('اكتب الاسم.'); f.name.focus(); return; }
        btn.disabled = true; btn.textContent = __('جارٍ الحفظ…');
        const v = (k) => f.elements[k].value.trim() || null, co = f.kind.value === 'company';
        try {
            const r = await fetch(editId ? `/parties/${editId}/quick` : sel.dataset.pickerUrl || '/parties/quick', {
                method: editId ? 'PUT' : 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || document.querySelector('input[name=_token]')?.value || '' },
                body: JSON.stringify({ type: sel.dataset.picker, kind: f.kind.value, name: f.name.value.trim(), phone: v('phone'), vat_number: co ? v('vat_number') : null,
                    email: v('email'), notes: v('notes'), national_id: co ? null : v('national_id'), cr_number: co ? v('cr_number') : null,
                    // الشركة: العنوان وطني (parties.address) للفاتورة الضريبية؛ الفرد: عنوان توصيل افتراضي عند الإضافة
                    move_phone: move, ...(co ? { address: Object.fromEntries(NA_KEYS.map((k) => [k, v(k)])) } : editId ? {} : { primary: Object.fromEntries([...NA_KEYS, 'details'].map((k) => [k, v(k)])) }) }),
            });
            const d = await r.json().catch(() => ({}));
            if (r.ok) {
                if (editId) refreshOption(d.party); else addOption(d.party);
                return;
            }
            if (!d.existing) Object.entries(d.errors || {}).forEach(([k, m]) => { const p = f.querySelector(`[data-err="${k}"]`) || f.querySelector(`[data-err="${k.replace(/^address\./, 'primary.')}"]`); if (p) { p.textContent = m[0]; if (p.closest('[data-pk-adv],[data-pk-side]')) adv(true); } });
            if (d.existing) {
                const box = $('[data-pk-dup]'); box.classList.remove('hidden');
                // الرقم لطرف آخر: اختياره بدل التكرار (في الإضافة)، أو نقل الرقم إلى هذا الطرف مع تسجيل النقل في ملاحظات الآخر
                box.innerHTML = `<p>${esc(d.message)}</p><div class="mt-2 flex flex-wrap gap-2">
                    ${editId ? '' : `<button type="button" class="btn btn-ghost !py-1 text-xs" data-dup-pick>${__f('اختر «:name»', { name: esc(d.existing.name) })}</button>`}
                    <button type="button" class="btn btn-primary !py-1 text-xs" data-dup-move>${editId ? __('انقل الرقم إلى هذا الطرف') : __('انقل الرقم إلى الطرف الجديد')}</button></div>
                    <p class="mt-2 text-xs opacity-80">${__f('يُحذف الرقم من «:name»، ويُكتب في ملاحظاته تاريخ النقل واسم الطرف الجديد واسمك.', { name: esc(d.existing.name) })}</p>`;
                box.querySelector('[data-dup-pick]')?.addEventListener('click', () => addOption(d.existing));
                box.querySelector('[data-dup-move]').onclick = () => save({}, true);
            } else if (!d.errors) $('[data-err=name]').textContent = d.message || __('لم يُحفظ — حاول مرة أخرى.');
        } catch { $('[data-err=name]').textContent = __('لا يوجد اتصال بالخادم — الإضافة تحتاج إلى اتصال بالإنترنت.'); }
        finally { btn.disabled = false; btn.textContent = editId ? __('حفظ') : __('حفظ واختيار'); }
    }
    const open = (s) => {
        if (!dlg) build();
        sel = s; hi = 0;
        $('[data-pk-q]').value = ''; $('[data-pk-q]').placeholder = T[s.dataset.picker][2];
        $('[data-pk-add]').hidden = s.dataset.pickerAdd === '0'; $('[data-pk-addhint]').hidden = s.dataset.pickerAdd === '0';
        $('[data-pk-q]').classList.toggle('!pe-28', s.dataset.pickerAdd !== '0');
        // الفئة تبدأ «الكل» مع كل فتح، وخياراتها مجموعات الحقل الحالية بعدد خيارات كل منها
        const groups = s.dataset.pickerGroups === '1' ? [...s.querySelectorAll('optgroup')].filter((g) => g.children.length) : [];
        $('[data-pk-grp]').hidden = groups.length < 2;
        $('[data-pk-grp]').innerHTML = `<option value="">${__('الكل')}</option>` + groups.map((g) => `<option value="${esc(g.label)}">${esc(g.label)} (${g.children.length})</option>`).join('');
        findMode(); list(); dlg.showModal(); $('[data-pk-q]').focus();
        const cur = rows.findIndex((r) => r.value === s.value); if (cur > 0) { hi = cur; mark(); }
    };
    // يلبس كل select عليه data-picker زرًّا بشكل الحقل، والـselect يبقى تحته شفاف (عشان required ورسالة المتصفح)
    const enhance = (s) => {
        if (s.dataset.pickerReady) return; s.dataset.pickerReady = 1;
        const wrap = document.createElement('div'); wrap.className = 'relative min-w-0 ' + ((s.className.match(/(^|\s)!?w-\S+/g) || []).join(' ') || 'w-full') + ' ' + (s.className.match(/\S*col-span-\S+/g) || []).join(' ');
        s.className = s.className.replace(/\S*col-span-\S+/g, '');
        if (getComputedStyle(s.parentElement).display.includes('flex')) wrap.classList.add('flex-1', 'basis-56');
        s.before(wrap); wrap.append(s); s.classList.add('pk-native'); s.tabIndex = -1;
        const b = document.createElement('div');
        b.className = 'input pk-field'; b.tabIndex = 0; b.setAttribute('role', 'combobox'); b.setAttribute('aria-haspopup', 'dialog');
        b.innerHTML = `<span class="min-w-0 flex-1 truncate" data-pk-label></span>
            <button type="button" class="pk-clear" aria-label="${__('مسح الاختيار')}" hidden>✕</button>
            <svg class="size-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>`;
        wrap.append(b);
        // الإضافة من نافذة البحث نفسها (طلب حسن 02/12: لا زر «+» بجانب الحقل)، وdata-picker-plus="1" يُظهره حيث يلزم
        if (s.dataset.pickerAdd !== '0' && s.dataset.pickerPlus === '1') {
            wrap.classList.add('flex', 'gap-1.5');
            b.classList.add('flex-1', 'min-w-0');
            const plus = document.createElement('button');
            plus.type = 'button'; plus.className = 'pk-plus'; plus.textContent = '+';
            plus.title = plus.ariaLabel = __f('إضافة :what جديد', { what: T[s.dataset.picker][1] });
            plus.addEventListener('click', () => { if (!s.disabled) { open(s); addMode(); } });
            wrap.append(plus);
        }
        if (s.id) { b.id = s.id + '-pk'; document.querySelector(`label[for="${s.id}"]`)?.setAttribute('for', b.id); }
        const sync = () => {
            const o = s.selectedOptions[0], empty = !o || o.value === '';
            const lbl = b.querySelector('[data-pk-label]');
            lbl.textContent = o ? o.textContent.split(' · ')[0] : '';
            if (o && !empty && o.textContent.includes(' · ')) lbl.insertAdjacentHTML('beforeend', ` <span class="text-xs text-slate-500" dir="auto">· ${esc(o.textContent.split(' · ').slice(1).join(' · '))}</span>`);
            lbl.classList.toggle('text-slate-400', empty);
            b.querySelector('.pk-clear').hidden = empty || ![...s.options].some((x) => x.value === '');
            b.classList.toggle('opacity-60', s.disabled);
        };
        b.addEventListener('click', (e) => {
            if (s.disabled) return;
            if (e.target.closest('.pk-clear')) { s.value = ''; s.dispatchEvent(new Event('change', { bubbles: true })); return; }
            open(s);
        });
        b.addEventListener('keydown', (e) => { if (['Enter', ' ', 'ArrowDown', 'F3'].includes(e.key) || (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey)) { e.preventDefault(); open(s); if (e.key.length === 1 && e.key !== ' ') { $('[data-pk-q]').value = e.key; list(); } } });
        s.addEventListener('change', sync);
        s.addEventListener('invalid', () => b.classList.add('pk-invalid'));
        s.addEventListener('change', () => b.classList.remove('pk-invalid'));
        s.form?.addEventListener('reset', () => setTimeout(sync));
        // تغيير القيمة برمجيًا (s.value = …) بدون change: نراقبها بخفة
        let last = s.value; setInterval(() => { if (s.value !== last) { last = s.value; sync(); } }, 400);
        s.focus = () => open(s); // اختصارات مثل F3 في نقطة البيع تفتح البحث مباشرة
        sync();
    };
    const boot = () => document.querySelectorAll('select[data-picker]').forEach(enhance);
    document.readyState === 'loading' ? addEventListener('DOMContentLoaded', boot) : boot();
    return { open, enhance };
})();
window.picker = picker;

// نافذة اختيار الصنف في المحررات (عرض سعر، أمر شراء، طلب شراء/تحويل): productFinder.attach(input, { items, onPick, add: 'stock'|'any'|false, meta })
// الحقل يبقى للمسح السريع (الرمز/الباركود + Enter يضيف مباشرة)، وأي بحث ثاني يفتح النافذة. النافذة تبقى مفتوحة لإضافة أكثر من صنف.
const productFinder = (() => {
    const norm = (s) => String(s || '').toLowerCase().replace(/[ً-ْـ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
        .replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/\s+/g, ' ').trim();
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const money = (v) => (+v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    let dlg, cfg, rows = [], hi = 0, added = new Map();
    const $ = (s) => dlg.querySelector(s);
    // مكتبة المنتجات (TAS-2978): نتائجها بعد أصناف المتجر، والاختيار ينشئ الصنف في الحساب بسعره المقترح
    const LIB = document.querySelector('meta[name=product-library]')?.content, libCache = {};
    let libTimer;
    const libHits = (q) => {
        const k = norm(q);
        if (!LIB || !cfg.add || k.length < 2) return [];
        if (k in libCache) return libCache[k];
        clearTimeout(libTimer);
        libTimer = setTimeout(async () => {
            try {
                const r = await fetch(LIB + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                libCache[k] = r.ok ? ((await r.json()).items || []).map((x) => ({ ...x, lib: true })) : [];
            } catch { libCache[k] = []; }
            if (dlg?.open && norm($('[data-pf-q]').value) === k) list();
        }, 250);
        return [];
    };
    const adopt = async (x) => {
        try {
            const r = await fetch(LIB.replace(/search$/, 'items/' + x.id), { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' } });
            const d = await r.json().catch(() => ({}));
            if (!r.ok) return window.toast?.(Object.values(d.errors || {})[0]?.[0] || d.message || __('لم يُحفظ — حاول مرة أخرى.'), 'error');
            Object.keys(libCache).forEach((k) => delete libCache[k]);
            const all = cfg.items(), p = all.find((y) => y.id === d.product.id) || (all.push(d.product), cfg.onCreate?.(d.product), d.product);
            window.toast?.(__f('أُضيف «:x» إلى أصنافك بسعر :p. عدّل السعر من صفحة الأصناف متى شئت.', { x: p.name, p: money(p.price) }), 'success');
            choose(p);
        } catch { window.toast?.(__('لا يوجد اتصال بالخادم — الإضافة تحتاج إلى اتصال بالإنترنت.'), 'error'); }
    };
    const hay = (p) => p._hay ??= norm([p.name, p.sku, p.barcode, ...(p.codes || []), ...(p.units || []).map((u) => u.code || u.barcode)].filter(Boolean).join(' '));
    const defMeta = (p) => [p.sku && '#' + p.sku, p.unit, p.price != null && cfg.price !== false ? money(p.price) + ' ⃁' : null, p.stock != null ? __f('المتوفر :qty', { qty: +p.stock }) : null].filter(Boolean).join(' · ');

    const build = () => {
        dlg = document.createElement('dialog');
        dlg.className = 'pk-dlg';
        dlg.innerHTML = `
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h3 class="text-lg font-bold" data-pf-title>${__('اختر صنفًا')}</h3>
                <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" data-pf-close aria-label="${__('إغلاق')}">✕</button>
            </div>
            <div data-pf-find>
                <div class="p-4 pb-2">
                    <div class="relative">
                        <svg class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                        <input type="text" class="input !rounded-xl !py-2.5 !ps-9 !pe-32" data-pf-q data-cam-scan="fill" data-cam-scan-end="7rem" autocomplete="off" aria-label="${__('بحث')}" placeholder="${__('ابحث بالاسم أو الرمز أو الباركود…')}">
                        <button type="button" class="btn btn-primary absolute end-1.5 top-1/2 !h-8 -translate-y-1/2 !px-3 !py-0 text-xs" data-pf-add>+ ${__('صنف جديد')}</button>
                    </div>
                    <div class="mt-2 flex items-center justify-between text-[11px] text-slate-400"><span data-pf-count></span><span class="hidden sm:inline"><span class="kbd">↑</span> <span class="kbd">↓</span> ${__('للتنقل')} · <span class="kbd">Enter</span> ${__('إضافة')} · <span class="kbd">Alt</span>+<span class="kbd">N</span> ${__('صنف جديد')}</span></div>
                </div>
                <ul class="max-h-[50vh] min-h-40 overflow-y-auto px-2 pb-2" role="listbox" data-pf-list></ul>
                <div class="flex items-center justify-between gap-3 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                    <span class="text-sm text-slate-500" data-pf-done-note>${__('اضغط على الصنف لإضافته — تبقى النافذة مفتوحة لإضافة صنف آخر.')}</span>
                    <button type="button" class="btn btn-primary shrink-0" data-pf-done>${__('تم')}</button>
                </div>
            </div>
            <form data-pf-form hidden class="space-y-4 p-5" novalidate>
                <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="${__('النوع')}" data-pf-type>
                    <label class="pk-seg"><input type="radio" name="type" value="stock" class="sr-only" checked><span>${__('صنف مخزني')}</span></label>
                    <label class="pk-seg"><input type="radio" name="type" value="service" class="sr-only"><span>${__('خدمة')}</span></label>
                </div>
                <div><label class="label" for="pf-name">${__('اسم الصنف')}</label><input id="pf-name" name="name" class="input" maxlength="255" required><p class="pk-err" data-err="name"></p></div>
                <div class="grid gap-3 grid-cols-2">
                    <div><label class="label" for="pf-price">${__('سعر البيع')}</label><input id="pf-price" name="price" class="input" type="number" min="0" step="0.01" inputmode="decimal" dir="ltr" required><p class="pk-err" data-err="price"></p></div>
                    <div><label class="label" for="pf-cost">${__('التكلفة')}</label><input id="pf-cost" name="cost" class="input" type="number" min="0" step="0.0001" inputmode="decimal" dir="ltr"><p class="pk-err" data-err="cost"></p></div>
                    <div><label class="label" for="pf-unit">${__('الوحدة')}</label><input id="pf-unit" name="unit" class="input" maxlength="20" placeholder="${__('حبة')}"><p class="pk-err" data-err="unit"></p></div>
                    <div><label class="label" for="pf-sku">${__('الرمز (SKU)')} <span class="text-xs font-normal text-slate-400">(${__('تلقائي')})</span></label><input id="pf-sku" name="sku" class="input" dir="ltr" maxlength="50"><p class="pk-err" data-err="sku"></p></div>
                </div>
                <div><label class="label" for="pf-bc">${__('الباركود')}</label><div class="relative"><input id="pf-bc" name="barcode" class="input" data-cam-scan="fill" dir="ltr" maxlength="64" placeholder="${__('امسح أو اكتب')}"></div><p class="pk-err" data-err="barcodes"></p></div>
                <p class="text-xs text-slate-500">${__('تُطبَّق الضريبة الافتراضية للمنشأة. ويمكنك إكمال الصورة والوحدات الإضافية والتصنيف لاحقًا من صفحة الأصناف.')}</p>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <button type="button" class="btn btn-ghost" data-pf-back>${__('العودة إلى البحث')}</button>
                    <button class="btn btn-primary" data-pf-save>${__('حفظ وإضافة')}</button>
                </div>
            </form>`;
        document.body.append(dlg);
        $('[data-pf-close]').onclick = () => dlg.close();
        $('[data-pf-done]').onclick = () => dlg.close();
        dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
        dlg.addEventListener('close', () => cfg?.input?.focus());
        $('[data-pf-q]').addEventListener('input', () => { hi = 0; list(); });
        $('[data-pf-q]').addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); hi = Math.max(0, Math.min(rows.length - 1, hi + (e.key === 'ArrowDown' ? 1 : -1))); mark(); }
            if (e.key === 'Enter') { e.preventDefault(); rows[hi] ? choose(rows[hi]) : addMode(); }
        });
        dlg.addEventListener('keydown', (e) => { if (e.altKey && (e.key === 'n' || e.key === 'ى')) { e.preventDefault(); addMode(); } });
        $('[data-pf-add]').onclick = () => addMode();
        $('[data-pf-back]').onclick = () => (cfg.createOnly ? dlg.close() : findMode());
        $('[data-pf-list]').addEventListener('click', (e) => { const li = e.target.closest('[data-i]'); if (li) choose(rows[+li.dataset.i]); });
        $('[data-pf-form]').addEventListener('submit', save);
    };
    const list = () => {
        const words = norm($('[data-pf-q]').value).split(' ').filter(Boolean), items = cfg.items();
        rows = (words.length ? items.filter((p) => words.every((w) => hay(p).includes(w))) : items).slice(0, 100);
        if (words.length) rows = [...rows, ...libHits($('[data-pf-q]').value.trim()).filter((x) => !items.some((p) => p.name === x.name))];
        $('[data-pf-count]').textContent = words.length ? __f(':found نتيجة من :total', { found: rows.length >= 100 ? '+100' : rows.length, total: items.length }) : __f(':count صنف', { count: items.length });
        const q = esc($('[data-pf-q]').value);
        $('[data-pf-list]').innerHTML = rows.length ? rows.map((p, i) => {
            if (p.lib) {
                return `${rows[i - 1]?.lib ? '' : `<li class="${i ? 'mt-1 border-t pt-2' : 'pt-1'} border-slate-200 px-3 pb-1 text-[11px] font-bold text-slate-500 dark:border-slate-700" data-pf-lib-head>${__('من مكتبة المنتجات — يُضاف إلى أصنافك عند اختياره')}</li>`}
                <li role="option" data-i="${i}" class="pk-row" data-pf-lib>
                    <span class="grid size-9 shrink-0 place-items-center rounded-lg border border-dashed border-slate-300 text-sm font-bold dark:border-slate-600">${esc(p.name.slice(0, 1))}</span>
                    <span class="min-w-0 flex-1"><span class="block truncate font-medium">${esc(p.name)} <span class="badge">${__('المكتبة')}</span></span><span class="block truncate text-xs text-slate-500" dir="auto">${esc([p.size, p.category, p.barcode, __('سعر مقترح') + ' ' + money(p.price)].filter(Boolean).join(' · '))}</span></span>
                    <span class="shrink-0 text-lg text-slate-300 dark:text-slate-600">＋</span>
                </li>`;
            }
            const n = added.get(p.id), meta = (cfg.meta || defMeta)(p);
            return `<li role="option" data-i="${i}" class="pk-row${n ? ' pk-cur' : ''}">
                <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-slate-100 text-sm font-bold dark:bg-slate-800">${esc(p.name.slice(0, 1))}</span>
                <span class="min-w-0 flex-1"><span class="block truncate font-medium">${esc(p.name)}</span>${meta ? `<span class="block truncate text-xs text-slate-500" dir="auto">${esc(meta)}</span>` : ''}</span>
                ${n ? `<span class="shrink-0 rounded-full bg-slate-900 px-2 py-0.5 text-xs font-semibold text-white dark:bg-white dark:text-slate-900">✓ ${n > 1 ? '×' + n : __('أُضيف')}</span>` : '<span class="shrink-0 text-lg text-slate-300 dark:text-slate-600">＋</span>'}
            </li>`;
        }).join('')
            : `<li class="px-4 py-10 text-center text-sm text-slate-500">${__f('لا توجد نتائج لـ «:q» في الأصناف.', { q })}${cfg.add ? `<div class="mt-3"><button type="button" class="btn btn-primary" data-pf-add2>+ ${__f('إضافة «:q» كصنف جديد', { q })}</button></div>` : ''}</li>`;
        dlg.querySelector('[data-pf-add2]')?.addEventListener('click', addMode);
        mark();
    };
    const mark = () => dlg.querySelectorAll('.pk-row').forEach((li) => {
        const on = +li.dataset.i === hi; li.classList.toggle('pk-hi', on); li.setAttribute('aria-selected', on);
        if (!on) return;
        const ul = li.parentElement;
        if (li.offsetTop < ul.scrollTop) ul.scrollTop = li.offsetTop - 8;
        else if (li.offsetTop + li.offsetHeight > ul.scrollTop + ul.clientHeight) ul.scrollTop = li.offsetTop + li.offsetHeight - ul.clientHeight + 8;
    });
    const doneNote = () => {
        const n = [...added.values()].reduce((a, b) => a + b, 0);
        $('[data-pf-done-note]').textContent = n ? __f(n === 1 ? 'أضفت :n سطر — تابع أو اضغط «تم».' : 'أضفت :n أسطر — تابع أو اضغط «تم».', { n }) : __('اضغط على الصنف لإضافته — تبقى النافذة مفتوحة لإضافة صنف آخر.');
    };
    const choose = (p) => {
        if (p.lib) return adopt(p);
        cfg.onPick(p); added.set(p.id, (added.get(p.id) || 0) + 1); doneNote();
        const q = $('[data-pf-q]'); q.select(); list(); q.focus();
    };
    const findMode = () => { $('[data-pf-form]').hidden = true; $('[data-pf-find]').hidden = false; $('[data-pf-title]').textContent = __('اختر صنفًا'); $('[data-pf-q]').focus(); };
    const addMode = () => {
        if (!cfg.add) return;
        const f = $('[data-pf-form]'), q = $('[data-pf-q]').value.trim();
        f.reset(); f.querySelectorAll('.pk-err').forEach((p) => (p.textContent = ''));
        if (/^\d{6,}$/.test(q)) f.barcode.value = q; else f.name.value = q;
        $('[data-pf-type]').hidden = cfg.add !== 'any';
        $('[data-pf-find]').hidden = true; f.hidden = false; $('[data-pf-title]').textContent = __('إضافة صنف جديد');
        (f.name.value ? f.price : f.name).focus();
    };
    async function save(e) {
        e.preventDefault();
        const f = e.target, btn = $('[data-pf-save]');
        f.querySelectorAll('.pk-err').forEach((p) => (p.textContent = ''));
        if (!f.name.value.trim()) { $('[data-err=name]').textContent = __('اكتب اسم الصنف.'); f.name.focus(); return; }
        if (f.price.value === '') { $('[data-err=price]').textContent = __('اكتب سعر البيع (0 إذا كان لا يُباع).'); f.price.focus(); return; }
        btn.disabled = true; btn.textContent = __('جارٍ الحفظ…');
        try {
            const r = await fetch('/products/quick', {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' },
                body: JSON.stringify({ type: cfg.add === 'any' ? f.type.value : 'stock', name: f.name.value.trim(), price: f.price.value, cost: f.cost.value || null, unit: f.unit.value.trim() || null, sku: f.sku.value.trim() || null, barcode: f.barcode.value.trim() || null, preferred_supplier_id: cfg.supplier?.() || null }),
            });
            const d = await r.json().catch(() => ({}));
            if (r.ok) {
                cfg.items().push(d.product); cfg.onCreate?.(d.product);
                findMode(); $('[data-pf-q]').value = d.product.name; choose(d.product);
                return;
            }
            Object.entries(d.errors || {}).forEach(([k, v]) => { const p = f.querySelector(`[data-err="${k}"]`) || $('[data-err=name]'); p.textContent = v[0]; });
            if (!d.errors) $('[data-err=name]').textContent = d.message || __('لم يُحفظ — حاول مرة أخرى.');
        } catch { $('[data-err=name]').textContent = __('لا يوجد اتصال بالخادم — الإضافة تحتاج إلى اتصال بالإنترنت.'); }
        finally { btn.disabled = false; btn.textContent = __('حفظ وإضافة'); }
    }
    const open = (c, q = '') => {
        if (!dlg) build();
        cfg = c; hi = 0; added = new Map(); doneNote();
        $('[data-pf-add]').hidden = !c.add; $('[data-pf-q]').classList.toggle('!pe-32', !!c.add);
        $('[data-pf-q]').value = q; findMode(); list(); dlg.showModal(); $('[data-pf-q]').focus();
    };
    // إضافة صنف جديد فقط (من قائمة اختيار لا يوجد فيها): تُغلق النافذة بعد الحفظ أو الرجوع
    const create = (c, q = '') => {
        open({ ...c, createOnly: true, items: () => [], onPick: (p) => { dlg.close(); c.onPick(p); } }, q);
        addMode();
    };
    // الحقل في الصفحة: Enter برمز/باركود مطابق يضيف مباشرة (القارئ)، وغيره يفتح النافذة بنفس البحث
    const attach = (input, c) => {
        const items = Array.isArray(c.items) ? () => c.items : c.items;
        const conf = { ...c, items, input };
        input.removeAttribute('list');
        input.placeholder = __('ابحث عن صنف أو امسح الباركود…');
        const wrap = document.createElement('div'); wrap.className = 'relative';
        // زر الكاميرا (camera-scan.js) قبل زري الاستعراض والإضافة
        input.dataset.camScan = ''; input.dataset.camScanEnd = c.add ? '6.75rem' : '2.75rem';
        input.before(wrap); wrap.append(input); input.classList.add(c.add ? '!pe-28' : '!pe-12');
        wrap.insertAdjacentHTML('beforeend', `<div class="absolute end-1.5 top-1/2 flex -translate-y-1/2 gap-1">
            <button type="button" class="btn btn-ghost !h-8 !px-2.5 !py-0 text-xs" data-pf-browse title="${__('استعراض الأصناف')} (F2)" aria-label="${__('استعراض الأصناف')}"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg></button>
            ${c.add ? `<button type="button" class="btn btn-primary !h-8 !px-2.5 !py-0 text-xs" data-pf-new title="${__('صنف جديد')}">+ ${__('صنف')}</button>` : ''}</div>`);
        wrap.querySelector('[data-pf-browse]').onclick = () => open(conf, input.value.trim());
        wrap.querySelector('[data-pf-new]')?.addEventListener('click', () => { open(conf, input.value.trim()); addMode(); });
        input.addEventListener('keydown', (e) => {
            if (e.key === 'F2' || (e.key === 'ArrowDown' && !input.value)) { e.preventDefault(); open(conf, input.value.trim()); return; }
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const v = norm(input.value);
            if (!v) { open(conf); return; }
            const all = items();
            const exact = all.find((p) => [p.sku, p.barcode, ...(p.codes || []), ...(p.units || []).map((u) => u.code || u.barcode)].some((x) => x && norm(x) === v))
                ?? all.filter((p) => norm(p.name) === v).at(0);
            const hits = exact ? [exact] : all.filter((p) => v.split(' ').every((w) => hay(p).includes(w)));
            if (hits.length === 1) { c.onPick(hits[0]); input.value = ''; return; }
            open(conf, input.value.trim()); input.value = '';
        });
    };
    return { open, attach, create };
})();
window.productFinder = productFinder;

// نوافذ x-form-dialog الطويلة (:tabs="true"): كل .fd-sec يصير تاب، والحقل المطلوب الفاضي يفتح تابه عند الحفظ
const secTabs = (dlg) => {
    const body = dlg.querySelector('[data-fd-body]'), secs = [...body.children].filter((c) => c.classList.contains('fd-sec'));
    if (secs.length < 2) return;
    const groups = secs.map(() => []);
    let g = -1;
    [...body.children].forEach((c) => { if (c.classList.contains('fd-sec')) g++; else if (g >= 0) groups[g].push(c); else groups[0].push(c); });
    const bar = document.createElement('div');
    bar.className = 'tabs fd-tabs'; bar.setAttribute('role', 'tablist');
    // كل تاب مرقّم (1، 2، 3…)، والتاب الذي فيه حقول مطلوبة عليه * مثل الحقول نفسها
    const req = groups.map((els) => els.some((el) => el.matches('[required]') || el.querySelector('[required]')));
    bar.innerHTML = secs.map((s, i) => `<button type="button" role="tab" class="tab" data-i="${i}"><span class="tab-num">${(i + 1).toLocaleString(document.documentElement.lang === 'ar' ? 'ar-SA-u-nu-latn' : 'en')}</span>${s.textContent.trim()}${req[i] ? '<span class="text-rose-500" aria-hidden="true">*</span>' : ''}<span class="tab-count hidden" data-err-count></span></button>`).join('');
    body.before(bar);
    // شريط جانبي (data-sec-side، TAS-3404): الأقسام عمودًا بجانب المحتوى على الشاشة الواسعة، وتابات أفقية على الجوال
    if (dlg.hasAttribute('data-sec-side')) {
        const wrap = document.createElement('div');
        wrap.className = 'fd-side-wrap';
        bar.classList.add('side-tabs', 'fd-side');
        bar.setAttribute('aria-orientation', 'vertical');
        bar.before(wrap); wrap.append(bar, body);
    }
    const show = (i) => {
        bar.querySelectorAll('[role=tab]').forEach((t) => { const on = +t.dataset.i === i; t.classList.toggle('tab-on', on); t.setAttribute('aria-selected', on); });
        groups.forEach((els, k) => els.forEach((el) => el.classList.toggle('fd-off', k !== i)));
        body.scrollTop = 0;
        const on = bar.querySelector('.tab-on'); if (on) bar.scrollLeft += on.getBoundingClientRect().left < bar.getBoundingClientRect().left || on.getBoundingClientRect().right > bar.getBoundingClientRect().right ? on.getBoundingClientRect().left - bar.getBoundingClientRect().left - 16 : 0;
        cur = i; dlg.onStep?.(i);
    };
    let cur = 0;
    // الترقيم للتابات الظاهرة فقط (1، 2، 3…)، ويُعاد عند ظهور تاب مشروط أو اختفائه
    const renum = () => [...bar.querySelectorAll('[role=tab]')].filter((t) => !t.hidden)
        .forEach((t, n) => (t.querySelector('.tab-num').textContent = (n + 1).toLocaleString(document.documentElement.lang === 'ar' ? 'ar-SA-u-nu-latn' : 'en')));
    // خطوات (data-sec-steps): «التالي» و«السابق»، والانتقال إلى الأمام يتحقق من كل خطوة قبله، وزر الإرسال في آخر خطوة ظاهرة
    if (dlg.hasAttribute('data-sec-steps')) {
        const submit = dlg.querySelector('form button.btn-primary:not([type=button])');
        const back = document.createElement('button'), next = document.createElement('button');
        back.type = next.type = 'button'; back.className = 'btn btn-ghost'; next.className = 'btn btn-primary min-w-24';
        back.textContent = __('السابق'); next.textContent = __('التالي'); back.dataset.stepBack = ''; next.dataset.stepNext = '';
        submit.before(back, next);
        const visible = () => [...bar.querySelectorAll('[role=tab]')].filter((t) => !t.hidden).map((t) => +t.dataset.i);
        const bad = (k) => groups[k].flatMap((g) => (g.matches('input,select,textarea') ? [g] : [...g.querySelectorAll('input,select,textarea')])).find((el) => el.willValidate && !el.validity.valid);
        const go = (i) => {
            for (const k of visible().filter((k) => k >= cur && k < i)) { const el = bad(k); if (el) { show(k); el.reportValidity(); return; } }
            show(i);
        };
        const sync = (i) => {
            const v = visible(), last = v[v.length - 1];
            back.hidden = i === v[0]; next.hidden = i === last; submit.hidden = i !== last;
            bar.querySelectorAll('[role=tab]').forEach((t) => t.classList.toggle('tab-done', v.includes(+t.dataset.i) && +t.dataset.i < i));
            renum();
            dlg.dispatchEvent(new CustomEvent('fd-step', { detail: i }));
        };
        dlg.onStep = sync;
        next.addEventListener('click', () => { const v = visible(); go(v[v.indexOf(cur) + 1] ?? cur); });
        back.addEventListener('click', () => { const v = visible(); show(v[v.indexOf(cur) - 1] ?? v[0]); });
        bar.addEventListener('click', (e) => { const t = e.target.closest('[role=tab]'); if (t) go(+t.dataset.i); });
    } else {
        bar.addEventListener('click', (e) => { const t = e.target.closest('[role=tab]'); if (t) show(+t.dataset.i); });
    }
    // التحقق بأنفسنا (المتصفح يشتكي من الحقول المطلوبة في تاب مخفي): أول حقل ناقص يفتح تابه، والتابات اللي فيها نواقص تتعلّم
    const form = dlg.querySelector('form');
    form.noValidate = true;
    form.addEventListener('submit', (e) => {
        if (form.checkValidity()) return;
        e.preventDefault(); e.stopImmediatePropagation();
        const bad = [...form.elements].filter((el) => el.willValidate && !el.validity.valid);
        groups.forEach((els, k) => bar.querySelector(`[data-i="${k}"] [data-err-count]`).classList.toggle('hidden', !bad.some((el) => els.some((g) => g.contains(el)))));
        bar.querySelectorAll('[data-err-count]').forEach((c) => (c.textContent = '!'));
        const k = groups.findIndex((els) => els.some((g) => g.contains(bad[0])));
        if (k >= 0) show(k);
        bad[0].reportValidity();
    }, true);
    // فتح تبويب حقل معيّن (لأخطاء الخادم بعد إعادة فتح النافذة)
    dlg.showTabOf = (el) => { const k = el ? groups.findIndex((els) => els.some((g) => g === el || g.contains(el))) : -1; if (k >= 0) { show(k); const c = bar.querySelector(`[data-i="${k}"] [data-err-count]`); c.textContent = '!'; c.classList.remove('hidden'); } };
    dlg.querySelector('form').addEventListener('input', (e) => {
        const k = groups.findIndex((els) => els.some((el) => el.contains(e.target)));
        if (k >= 0 && !groups[k].some((el) => el.querySelector(':invalid'))) bar.querySelector(`[data-i="${k}"] [data-err-count]`).classList.add('hidden');
    });
    // تاب مشروط: <div class="fd-sec" data-when="kind=company"> يظهر بس لما الحقل بهالقيمة، وحقوله تتعطل (ما تنرسل ولا تتحقق) لما يختفي
    // data-when="field=value" أو "field!=value"، وعدة قيم بـ | (kind=vehicle|device)
    const conds = secs.map((sec) => { const w = sec.dataset.when; if (!w) return null; const neg = w.includes('!='); return [...w.split(neg ? '!=' : '='), neg]; });
    const applyWhen = () => { conds.forEach((c, k) => {
        if (!c) return;
        const on = c[1].split('|').includes(form.elements[c[0]]?.value) !== c[2], tab = bar.querySelector(`[data-i="${k}"]`);
        tab.hidden = !on;
        groups[k].forEach((g) => (g.matches('input,select,textarea') ? [g] : g.querySelectorAll('input,select,textarea')).forEach((el) => (el.disabled = !on)));
        if (!on && tab.classList.contains('tab-on')) show(0);
    }); dlg.onStep ? dlg.onStep(cur) : renum(); };
    if (conds.some(Boolean)) { form.addEventListener('change', applyWhen); form.addEventListener('reset', () => setTimeout(applyWhen)); }
    // كل فتح للنافذة يبدأ من أول تاب
    new MutationObserver(() => { if (dlg.open) { applyWhen(); show(0); bar.querySelectorAll('[data-err-count]').forEach((c) => c.classList.add('hidden')); } }).observe(dlg, { attributes: true, attributeFilter: ['open'] });
    show(0);
};
const bootSecTabs = () => document.querySelectorAll('dialog[data-sec-tabs]').forEach(secTabs);
document.readyState === 'loading' ? addEventListener('DOMContentLoaded', bootSecTabs) : bootSecTabs();

// تخصيص أعمدة القوائم: <table data-cols="مفتاح"> يضيف زر «الأعمدة» (في [data-cols-slot="مفتاح"] لو موجود، وإلا أيقونة في آخر خلية من رأس الجدول)
// يخفي/يظهر الأعمدة بعناوينها، والاختيار ينحفظ على حساب المستخدم (window.TABLE_COLS من الخادم). أول عمود ثابت، و th[data-col-fixed] ما يتخفى.
// كل جداول القوائم (5 أعمدة فأكثر) تحصل على الزر تلقائيًا بمفتاح اسم المسار؛ data-cols="off" يستثني جدولًا
const autoCols = () => {
    const route = (document.body.dataset.route || '').replace(/[^\w-]+/g, '-');
    if (!route) return;
    document.querySelectorAll('main table.table:not([data-cols])').forEach((t, i) => {
        const row = t.tHead?.rows[0];
        if (!row || row.cells.length < 5 || [...row.cells].some((c) => c.colSpan > 1) || t.tHead.rows.length > 1 || t.closest('dialog, [data-tabs], form, .pv-dlg')) return;
        t.dataset.cols = ('r-' + route).slice(0, 36) + (i ? '-' + i : '');
    });
};
const colTables = () => (autoCols(), document.querySelectorAll('table[data-cols]').forEach((table) => {
    if (table.dataset.colsReady || !table.tHead || table.dataset.cols === 'off') return; // off = جدول مستثنى
    table.dataset.colsReady = '1';
    const key = table.dataset.cols;
    const heads = [...table.tHead.rows[0].cells];
    const labels = heads.map((th) => (th.dataset.colLabel || th.innerText || th.textContent).trim().replace(/\s+/g, ' '));
    const saved = (window.TABLE_COLS || {})[key];
    // th[data-col-hidden] = عمود اختياري مخفي حتى يختاره المستخدم (ما لم يحفظ اختيارًا لهذا الجدول)
    const defaults = labels.filter((l, i) => heads[i].hasAttribute('data-col-hidden'));
    const hidden = new Set((saved || defaults).filter((l) => labels.includes(l)));
    const style = document.createElement('style');
    document.head.append(style);
    // الزر أيقونة صغيرة في آخر خلية ظاهرة من رأس الجدول، أو زر بنص داخل شريط أدوات الصفحة ([data-cols-slot]) حين يوجد
    const slot = document.querySelector(`[data-cols-slot="${key}"]`);
    const icon = '<svg class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M4 4h16v16H4zM10 4v16M15 4v16"/></svg>';
    const box = document.createElement('details');
    box.className = slot ? 'relative print:hidden' : 'cols-head float-end -my-1 ms-2 print:hidden';
    box.dataset.colsMenu = key;
    box.innerHTML = (slot
        ? '<summary class="btn btn-ghost cursor-pointer list-none select-none">' + icon + __('الأعمدة') + '<span data-n class="tab-count hidden"></span><svg class="size-4 transition [[open]>summary_&]:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></summary>'
        : '<summary class="cols-btn" role="button"><span data-n class="hidden"></span>' + icon + '</summary>')
        + '<div data-menu class="fixed z-50 max-h-80 w-60 overflow-y-auto rounded-xl border border-slate-200 bg-white p-1.5 text-start text-sm font-normal text-slate-700 shadow-xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"><p class="px-2 pb-1 pt-0.5 text-xs font-semibold text-slate-500">' + __('الأعمدة الظاهرة') + '</p><div data-list></div>'
        + '<button type="button" data-reset class="mt-1 w-full rounded-lg px-2 py-1.5 text-start text-xs text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800">' + __('الأعمدة الافتراضية') + '</button></div>';
    const summary = box.querySelector('summary'), menu = box.querySelector('[data-menu]');
    summary.setAttribute('aria-label', __('الأعمدة'));
    summary.title = __('الأعمدة');
    const list = box.querySelector('[data-list]'), n = box.querySelector('[data-n]');
    const checks = [];
    let timer;
    const save = () => {
        clearTimeout(timer);
        timer = setTimeout(() => fetch('/me/table-columns', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
            body: JSON.stringify({ table: key, hidden: [...hidden], custom: hidden.size !== defaults.length || defaults.some((l) => !hidden.has(l)) }),
        }).then(() => { (window.TABLE_COLS ||= {})[key] = [...hidden]; }), 400);
    };
    // في الرأس: الزر يسكن آخر عمود ظاهر (لو أخفى المستخدم العمود الأخير ينتقل إلى ما قبله)
    const dock = () => {
        if (slot) return;
        const last = heads.filter((th, i) => !hidden.has(labels[i])).pop();
        if (last && box.parentElement !== last) last.append(box);
    };
    const apply = () => {
        style.textContent = labels.map((l, i) => (hidden.has(l) ? `table[data-cols="${key}"] tr > :nth-child(${i + 1}){display:none}` : '')).join('');
        n.textContent = hidden.size ? __f(':count مخفي', { count: hidden.size }) : '';
        n.classList.toggle('hidden', !hidden.size || !slot);
        summary.toggleAttribute('data-on', !!hidden.size);
        if (!slot) summary.title = __('الأعمدة') + (hidden.size ? ' · ' + n.textContent : '');
        checks.forEach(([cb, l]) => (cb.checked = !hidden.has(l)));
        dock();
        place();
    };
    labels.forEach((l, i) => {
        if (i === 0 || !l || heads[i].hasAttribute('data-col-fixed') || labels.indexOf(l) !== i) return;
        const row = document.createElement('label');
        row.className = 'flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-100 dark:hover:bg-slate-800';
        row.innerHTML = '<input type="checkbox" class="size-4"><span class="truncate"></span>';
        row.querySelector('span').textContent = l;
        const cb = row.querySelector('input');
        cb.addEventListener('change', () => { cb.checked ? hidden.delete(l) : hidden.add(l); apply(); save(); });
        checks.push([cb, l]);
        list.append(row);
    });
    if (!checks.length) return;
    box.querySelector('[data-reset]').addEventListener('click', () => { hidden.clear(); defaults.forEach((l) => hidden.add(l)); apply(); save(); });
    document.addEventListener('click', (e) => { if (box.open && !box.contains(e.target)) box.open = false; });
    box.addEventListener('keydown', (e) => { if (e.key === 'Escape' && box.open) { e.stopPropagation(); box.open = false; summary.focus(); } });
    // القائمة ثابتة الموضع (fixed) تحت الزر، فلا يقصّها التمرير الأفقي للجدول، وتفتح لجهة فيها مساحة
    const place = () => {
        if (!box.open) return;
        const b = summary.getBoundingClientRect(), w = menu.offsetWidth, h = menu.offsetHeight;
        const rtl = getComputedStyle(box).direction === 'rtl';
        let left = rtl ? b.left : b.right - w;
        left = Math.max(8, Math.min(left, innerWidth - w - 8));
        const below = b.bottom + 4 + h <= innerHeight - 8 || b.top < h + 12;
        menu.style.left = left + 'px';
        menu.style.top = (below ? b.bottom + 4 : b.top - h - 4) + 'px';
    };
    box.addEventListener('toggle', () => { place(); if (box.open) menu.querySelector('input')?.focus({ preventScroll: true }); });
    addEventListener('resize', place);
    addEventListener('scroll', (e) => { if (box.open && !menu.contains(e.target)) place(); }, true);
    if (slot) slot.append(box);
    apply();
}));
document.readyState === 'loading' ? addEventListener('DOMContentLoaded', colTables) : colTables();

// الحالة الفارغة داخل جدول يتمرر أفقيًا: عرضها = عرض الجزء الظاهر من الجدول، فلا تتوسط عرض الجدول كله وتنقص على الجوال.
// الجدول المخفي (تبويب أو نافذة مغلقة) عرضه صفر: لا يُكتب له عرض، ويُعاد الحساب حين يظهر (ResizeObserver على الخلية).
const fitOne = (el) => {
    const td = el.parentElement;
    if (!td.clientWidth) return el.style.removeProperty('--empty-w');
    let box = td.closest('table').parentElement;
    while (box && box !== document.body && box.scrollWidth <= box.clientWidth + 1) box = box.parentElement;
    const visible = box && box !== document.body ? box.clientWidth : innerWidth;
    const pad = parseFloat(getComputedStyle(td).paddingInlineStart) + parseFloat(getComputedStyle(td).paddingInlineEnd);
    el.style.setProperty('--empty-w', Math.max(0, Math.min(td.clientWidth, visible) - pad) + 'px');
};
const emptyWatch = window.ResizeObserver ? new ResizeObserver((rows) => rows.forEach((r) => { const el = r.target.querySelector(':scope > .empty-state'); el && fitOne(el); })) : null;
const fitEmpty = () => document.querySelectorAll('.empty-row .empty-state').forEach((el) => {
    if (emptyWatch && !el.parentElement.dataset.emptyWatched) { el.parentElement.dataset.emptyWatched = '1'; emptyWatch.observe(el.parentElement); }
    fitOne(el);
});
window.fitEmpty = fitEmpty;
document.readyState === 'loading' ? addEventListener('DOMContentLoaded', fitEmpty) : fitEmpty();
addEventListener('resize', fitEmpty);

// قائمة بشريط ثابت وبحث فوري (TAS-2888): #listBar فيه form[data-live]. الكتابة (بتأخير قصير) وتغيير الفلاتر وشرائحها والترقيم
// تجلب الشرائح والصفوف والترقيم فقط (هيدر X-Live) وتستبدلها، ويتحدّث الرابط ورابط التصدير بلا إعادة تحميل.
// --stick3 = أسفل الشريط (ارتفاع جدول القائمة)، والأرقام المضغوطة تظهر حين تختفي البطاقات تحت الشريط.
const liveList = () => {
    const bar = document.getElementById('listBar'), form = bar?.querySelector('form[data-live]');
    if (!form) return;
    const full = document.querySelector('[data-stats-full]'), mini = bar.querySelector('[data-stats-mini]'), box = document.querySelector('[data-live-busy]');
    const top = () => parseFloat(getComputedStyle(bar).top) || 0;
    const measure = () => document.documentElement.style.setProperty('--stick3', top() + bar.offsetHeight + 'px');
    const onScroll = () => {
        if (full && mini) mini.hidden = full.getBoundingClientRect().bottom > top();
        bar.classList.toggle('is-stuck', scrollY > 0 && bar.getBoundingClientRect().top <= top() + 1);
    };
    new ResizeObserver(measure).observe(bar);
    addEventListener('resize', measure);
    addEventListener('scroll', onScroll, { passive: true });
    measure(); onScroll();

    const fields = () => [...form.querySelectorAll('select, input[name="q"]')];
    const sync = () => {
        fields().forEach((f) => f.tagName === 'SELECT' && f.classList.toggle('f-on', f.value !== ''));
        const n = fields().filter((f) => f.tagName === 'SELECT' && f.value !== '').length, badge = form.querySelector('[data-filters-n]');
        if (badge) { badge.textContent = n; badge.hidden = !n; }
        const more = form.querySelector('[data-more-n]'), m = [...form.querySelectorAll('[data-more-filters] select')].filter((f) => f.value !== '').length;
        if (more) { more.textContent = m; more.hidden = !m; }
    };
    const url = () => {
        const p = new URLSearchParams();
        new FormData(form).forEach((v, k) => { if (String(v).trim() !== '') p.append(k, String(v).trim()); });
        return location.pathname + (p.size ? '?' + p : '');
    };
    let ctl, timer;
    const load = (to) => {
        clearTimeout(timer);
        ctl?.abort();
        const c = (ctl = new AbortController());
        box?.setAttribute('aria-busy', 'true');
        fetch(to, { headers: { 'X-Live': '1', Accept: 'text/html' }, signal: c.signal })
            .then((r) => (r.ok ? r.text() : Promise.reject(r)))
            .then((html) => {
                const t = document.createElement('template');
                // الصفوف داخل <table> حتى لا يُسقط المحلّل <tbody> الآتي بعد <div>
                t.innerHTML = html.replace(/<tbody[\s\S]*<\/tbody>/, '<table>$&</table>');
                ['listChips', 'listRows', 'listPager', 'listExtra'].forEach((id) => { const n = t.content.getElementById(id); n && document.getElementById(id)?.replaceWith(n); });
                history.replaceState(history.state, '', to);
                const ex = document.getElementById('listExport');
                if (ex) { const u = new URL(to, location.href); u.searchParams.delete('page'); u.searchParams.set('export', 'xlsx'); ex.href = u.pathname + u.search; }
                if (box) box.scrollTop = 0;
                sync();
            })
            .catch((e) => { if (e?.name !== 'AbortError') location.href = to; })
            .finally(() => { if (ctl === c) box?.removeAttribute('aria-busy'); });
    };
    form.addEventListener('submit', (e) => { e.preventDefault(); load(url()); });
    form.addEventListener('input', (e) => { if (e.target.name === 'q') { clearTimeout(timer); timer = setTimeout(() => load(url()), 300); } });
    form.addEventListener('change', (e) => { if (e.target.tagName === 'SELECT') load(url()); });
    bar.addEventListener('click', (e) => {
        const chip = e.target.closest('[data-clear]');
        if (!chip) return;
        const k = chip.dataset.clear;
        fields().forEach((f) => { if (k === '*' || f.name === k) f.value = ''; });
        load(url());
    });
    form.querySelector('[data-filters-toggle]')?.addEventListener('click', (e) => {
        const b = e.currentTarget, panel = form.querySelector('[data-filters]');
        const open = panel.classList.toggle('max-sm:hidden') === false;
        b.setAttribute('aria-expanded', open);
    });
    document.addEventListener('click', (e) => {
        const a = e.target.closest('#listPager a[href]');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();
        load(a.href);
    });
    sync();
};
document.readyState === 'loading' ? addEventListener('DOMContentLoaded', liveList) : liveList();

// القوائم المنسدلة (<details data-dropdown>): تُغلق بالضغط خارجها أو بـ Esc، وفتح واحدة يغلق الأخرى
document.addEventListener('click', (e) => {
    document.querySelectorAll('details[data-dropdown][open]').forEach((d) => { if (!d.contains(e.target)) d.open = false; });
});
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') document.querySelectorAll('details[data-dropdown][open]').forEach((d) => { d.open = false; });
    // الأسهم تتنقل بين عناصر القائمة (وسهم لأسفل على العنوان يفتحها)، وHome/End للأول والأخير
    const d = e.target.closest?.('details[data-dropdown]');
    if (!d || !['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(e.key) || e.target.matches('input, textarea, select')) return;
    e.preventDefault();
    const wasOpen = d.open;
    d.open = true;
    const items = [...d.querySelectorAll(':scope > :not(summary) :is(a[href], button):not([disabled])')].filter((el) => el.getClientRects().length);
    const i = wasOpen ? items.indexOf(document.activeElement) : -1;
    const next = e.key === 'Home' ? 0 : e.key === 'End' ? items.length - 1 : i < 0 ? (e.key === 'ArrowUp' ? items.length - 1 : 0) : (i + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
    items[next]?.focus();
});

// طباعة صفحة في إطار مخفي بدل فتح تبويب: الصفحة تطبع نفسها عند التحميل (autoprint). للطباعة الصامتة بلا نافذة الطباعة
// يُشغَّل Chrome على جهاز الكاشير بالخيار ‎--kiosk-printing فتذهب للطابعة الافتراضية مباشرة.
// html: الصفحة جاهزة (الإيصال مع رد إصدار الفاتورة، TAS-3643) فتُطبع حين تكتمل خطوطها بلا طلب للخادم. تطبيق سطح المكتب
// يطبع الإطار من رابطه، فيبقى له الرابط.
window.printFrame = (url, html = null) => {
    const f = document.createElement('iframe');
    f.style.cssText = 'position:fixed;width:0;height:0;border:0;inset-inline-start:-9999px';
    if (html && !window.sabeelDesktop) {
        f.onload = () => (f.contentDocument.fonts?.ready ?? Promise.resolve()).then(() => f.contentWindow.print());
        f.srcdoc = html;
    } else f.src = url;
    document.body.append(f);
    setTimeout(() => f.remove(), 120000);
};

// المعاينة والطباعة في نافذة داخل الصفحة بدل صفحة جديدة: روابط الطباعة (target=_blank) ونماذجها تُفتح في إطار داخل نافذة،
// وفيها «طباعة» و«إغلاق»، وإن كان للصفحة شريط [data-pd-toolbar] تُنقل مقاساتها ([data-pd-format]) وتحميل PDF ([data-pd-pdf]) إلى رأس النافذة ويُخفى الشريط. رابط عليه data-newtab يبقى في صفحة جديدة.
const PRINTABLE = /\/(print|pdf|voucher|release-slip|slips|report|label|approval|pick-list|shipping-label)(\/|$)|^\/invoices\/[^/]+\/receipt$|^\/gift-cards\/batch\/|^\/vouchers\/\d+\/?$/;
const printable = (href) => {
    try { const u = new URL(href, location.href); return u.origin === location.origin && PRINTABLE.test(u.pathname); } catch { return false; }
};
window.printDialog = (() => {
    let dlg, frame;
    const build = () => {
        dlg = document.createElement('dialog');
        dlg.className = 'pd-dlg';
        dlg.innerHTML = `
            <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-2.5 dark:border-slate-800">
                <h3 class="min-w-0 flex-1 truncate font-bold" data-pd-title>${__('معاينة')}</h3>
                <div class="flex items-center gap-2 max-sm:order-last max-sm:w-full max-sm:justify-center" data-pd-tools></div>
                <button type="button" class="btn btn-primary !py-1.5" data-pd-print>${__('طباعة')}</button>
                <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" data-pd-close aria-label="${__('إغلاق')}">✕</button>
            </div>
            <div class="relative flex-1 bg-slate-200 dark:bg-slate-800">
                <div class="absolute inset-0 grid place-items-center text-sm text-slate-500" data-pd-wait>${__('جارٍ التحميل…')}</div>
                <iframe name="pd-frame" class="relative size-full border-0 bg-transparent" title="${__('معاينة')}"></iframe>
            </div>`;
        document.body.append(dlg);
        frame = dlg.querySelector('iframe');
        dlg.querySelector('[data-pd-close]').onclick = () => dlg.close();
        dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
        dlg.addEventListener('close', () => { frame.src = 'about:blank'; clearInterval(poll); clearTimeout(slow); });
        dlg.querySelector('[data-pd-print]').onclick = async () => {
            // المستند نفسه بمقاسه المعروض، على طابعته المضبوطة في صندوق الجهاز إن وُجدت (TAS-2886)، وإلا من المتصفح
            let url = frame.src;
            try { url = frame.contentWindow.location.href; } catch {}
            // نسخة في سجل الطباعة عند الطباعة فعلًا، لا عند فتح المعاينة (TAS-3608)
            try {
                const log = frame.contentDocument?.querySelector('meta[name="pd-print-log"]')?.content;
                if (log) fetch(log, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': frame.contentDocument.querySelector('meta[name=csrf-token]')?.content || document.querySelector('meta[name=csrf-token]')?.content || '' } }).catch(() => {});
            } catch {}
            const via = await window.lfeenPrint?.printerFor?.(url).catch(() => null);
            if (via) {
                const st = await window.lfeenPrint(via.doc, url, { mode: 'direct', printer: via.printer, asIs: true });
                if (st === 'printed') window.toast?.(__('أُرسل المستند إلى الطابعة «:p».').replace(':p', via.printer.name), 'success');
                return;
            }
            try { frame.contentWindow.focus(); frame.contentWindow.print(); } catch { window.open(frame.src, '_blank'); }
        };
        frame.addEventListener('load', ready);
    };
    // تجهيز الصفحة في الإطار مرة لكل مستند: عند اكتمال بنائها (DOMContentLoaded) لا عند تحميل كل مواردها،
    // فلا تعلق المعاينة إن تأخر خط أو صورة أو QR (طلب حسن: «بعض الأوقات يعلق»)
    let seen = null, poll = null, slow = null;
    const ready = () => {
        let doc;
        try { doc = frame.contentDocument; } catch { return; }
        if (!doc || doc === seen || doc.readyState === 'loading' || doc.URL === 'about:blank' || !doc.body) return;
        seen = doc;
        clearTimeout(slow);
        dlg.querySelector('[data-pd-wait]').hidden = true;
        dlg.querySelector('[data-pd-title]').textContent = doc.title || __('معاينة');
        tools(doc);
        // داخل النافذة: «رجوع» يغلقها، والروابط تبقى في الإطار
        doc.querySelectorAll('a').forEach((a) => {
            if (/^(رجوع|Back)$/i.test(a.textContent.trim())) a.addEventListener('click', (e) => { e.preventDefault(); dlg.close(); });
            else if (a.target === '_blank' && printable(a.href)) a.target = '_self';
        });
    };
    const watch = (url) => {
        seen = null; clearInterval(poll); clearTimeout(slow);
        poll = setInterval(() => { if (!dlg.open) return clearInterval(poll); ready(); }, 120);
        // تأخر التحميل: رابط لفتحها في صفحة مستقلة بدل الانتظار
        slow = setTimeout(() => {
            const w = dlg.querySelector('[data-pd-wait]');
            if (w.hidden || !url) return;
            w.innerHTML = `<div class="text-center">${__('تأخر تحميل المعاينة.')}<br><a class="underline" href="${url}" target="_blank" data-newtab>${__('افتحها في صفحة مستقلة')}</a></div>`;
        }, 8000);
    };
    // أزرار الصفحة في رأس النافذة: مقاسات الطباعة (تُحمّل في الإطار نفسه) وتحميل PDF
    const tools = (doc) => {
        // شريط الصفحة: [data-pd-toolbar]، أو .toolbar في المستندات الأخرى (مقاساتها روابط A4/58/80، و«رجوع» لا يلزم داخل النافذة)
        const box = dlg.querySelector('[data-pd-tools]'), bar = doc.querySelector('[data-pd-toolbar]') || doc.querySelector('.toolbar');
        box.replaceChildren();
        if (!bar) return;
        bar.style.display = 'none';
        const FMT = /^(A4|5?8\s*(ملم|mm)|80\s*(ملم|mm)|حراري.*)$/i;
        let formats = [...bar.querySelectorAll('a[data-pd-format]')];
        if (!formats.length && !bar.hasAttribute('data-pd-toolbar')) {
            formats = [...bar.querySelectorAll('a[href]')].filter((a) => FMT.test(a.textContent.trim()));
            const cur = new URL(frame.contentWindow.location.href).searchParams;
            formats.forEach((a) => { const q = new URL(a.href).searchParams; if ((q.get('width') || '') === (cur.get('width') || '') && (q.get('format') || '') === (cur.get('format') || '')) a.setAttribute('data-pd-active', ''); });
            if (formats.length && !formats.some((a) => a.hasAttribute('data-pd-active'))) formats[0].setAttribute('data-pd-active', '');
        }
        if (formats.length) {
            const seg = document.createElement('div');
            seg.className = 'flex rounded-full border border-slate-200 p-0.5 text-sm dark:border-slate-700';
            formats.forEach((a) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.textContent = a.textContent.trim();
                b.className = a.hasAttribute('data-pd-active') ? 'whitespace-nowrap rounded-full bg-slate-900 px-3 py-1 max-sm:px-2 font-bold text-white dark:bg-white dark:text-slate-900' : 'whitespace-nowrap rounded-full px-3 py-1 max-sm:px-2 text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white';
                b.onclick = () => { dlg.querySelector('[data-pd-wait]').hidden = false; frame.src = a.href; watch(a.href); };
                seg.append(b);
            });
            box.append(seg);
        }
        const pdf = bar.querySelector('a[data-pd-pdf]') || [...bar.querySelectorAll('a[href]')].find((a) => /pdf/i.test(a.textContent) || /\/pdf(\/|\?|$)|[?&]pdf=/.test(a.href));
        if (pdf && pdf.getAttribute('href') !== '#') {
            const d = document.createElement('a');
            d.href = pdf.href; d.download = ''; d.dataset.newtab = '';
            d.className = 'btn btn-ghost whitespace-nowrap !py-1.5 max-sm:!px-3';
            d.textContent = __('تحميل PDF');
            box.append(d);
        }
    };
    const open = (url = null) => {
        if (!dlg) build();
        dlg.querySelector('[data-pd-tools]').replaceChildren();
        dlg.querySelector('[data-pd-wait]').hidden = false;
        dlg.querySelector('[data-pd-title]').textContent = __('معاينة');
        dlg.querySelector('[data-pd-wait]').textContent = __('جارٍ التحميل…');
        frame.src = url || 'about:blank';
        watch(url);
        if (!dlg.open) dlg.showModal();
        return frame.name;
    };
    return { open };
})();
document.addEventListener('click', (e) => {
    const a = e.target.closest('a[target="_blank"]');
    // الصفحة تولّت النقرة (زر «طباعة حرارية» في نقطة البيع يطبع بنفسه): لا تُطبع مرة ثانية من هنا (BUG-3705، الفاتورة تُطبع مرتين)
    if (!a || e.defaultPrevented || a.hasAttribute('data-newtab') || a.hasAttribute('download') || e.ctrlKey || e.metaKey || e.shiftKey || !printable(a.href)) return;
    e.preventDefault();
    if (window.lfeenPrint?.route(a.href)) return; // مستند له إعداد طباعة في صندوق الجهاز (مباشرة أو معاينة)
    window.printDialog.open(a.href);
});
document.addEventListener('submit', (e) => {
    const f = e.target;
    if (e.defaultPrevented || f.getAttribute('target') !== '_blank' || !printable(f.getAttribute('action') || location.href)) return;
    f.target = window.printDialog.open(); // يُرسل النموذج إلى إطار النافذة
    setTimeout(() => { f.target = '_blank'; });
});

// نافذة التفاصيل المنبثقة: عنصر [data-peek="رابط"] (صف أو رابط) يفتح تفاصيله في نافذة بدل صفحة جديدة.
// الخادم يعيد جزء <x-peek> عند هيدر X-Peek. Ctrl/⌘ أو الضغط على رابط آخر داخل الصف يبقى كما هو.
window.peek = (() => {
    let dlg, seq = 0;
    const build = () => {
        dlg = document.createElement('dialog');
        dlg.className = 'pv-dlg';
        document.body.append(dlg);
        dlg.addEventListener('click', (e) => { if (e.target === dlg || e.target.closest('[data-peek-close]')) dlg.close(); });
    };
    const open = async (url) => {
        if (!dlg) build();
        const n = ++seq;
        dlg.innerHTML = `<div class="grid h-48 place-items-center text-sm text-slate-500">${__('جارٍ التحميل…')}</div>`;
        if (!dlg.open) dlg.showModal();
        try {
            const r = await fetch(url, { headers: { 'X-Peek': '1', Accept: 'text/html' }, credentials: 'same-origin' });
            if (!r.ok || r.redirected) throw new Error(r.status);
            const html = await r.text();
            if (n !== seq) return;
            dlg.innerHTML = html;
            const hash = new URL(url, location.href).hash.slice(1);
            if (hash) dlg.querySelector('#' + CSS.escape(hash))?.scrollIntoView({ block: 'start' });
        } catch { if (n === seq) location.href = url; }
    };
    return { open };
})();
document.addEventListener('click', (e) => { if (e.target.closest('[data-peek-close]')) e.target.closest('dialog')?.close(); });
document.addEventListener('click', (e) => {
    const a = e.target.closest('.pv-dlg a[data-legal-jump]');
    if (!a) return;
    e.preventDefault();
    a.closest('.pv-dlg').querySelector(a.getAttribute('href'))?.scrollIntoView({ block: 'start', behavior: 'smooth' });
});
document.addEventListener('click', (e) => {
    const el = e.target.closest('[data-peek]');
    if (!el || e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
    const inner = e.target.closest('a, button, input, select, label, summary, details');
    if (inner && inner !== el && el.contains(inner) && !inner.hasAttribute('data-peek-link')) return;
    e.preventDefault();
    window.peek.open(el.dataset.peek);
});

// معاينة الصور والمرفقات في نافذة بدل تبويب جديد: <a href="الملف" data-preview="image|pdf" data-preview-group="…" data-preview-title="…">
// المجموعة تتنقل بالأسهم (الأزرار ولوحة المفاتيح)، والنوع غير المعروف يعرض زر التنزيل. Ctrl/⌘ يفتح الرابط كما هو.
window.preview = (() => {
    let dlg, items = [], i = 0;
    const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const rtl = () => document.documentElement.dir === 'rtl';
    const chev = (d) => `<svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"/></svg>`;
    const build = () => {
        dlg = document.createElement('dialog');
        dlg.className = 'pv-dlg pv-media';
        dlg.innerHTML = `<div class="flex items-center gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                <div class="min-w-0 flex-1"><div class="truncate font-bold" data-pv-title></div><div class="text-xs tabular-nums text-slate-500" data-pv-count></div></div>
                <a class="act" data-pv-download download title="${esc(__('تنزيل'))}" aria-label="${esc(__('تنزيل'))}"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg></a>
                <button type="button" class="act" data-pv-close aria-label="${esc(__('إغلاق'))}">✕</button>
            </div>
            <div class="pv-stage" data-pv-stage></div>
            <button type="button" class="pv-nav start-3" data-pv-step="-1" aria-label="${esc(__('السابق'))}">${chev('M15 6l-6 6 6 6')}</button>
            <button type="button" class="pv-nav end-3" data-pv-step="1" aria-label="${esc(__('التالي'))}">${chev('M9 6l6 6-6 6')}</button>`;
        document.body.append(dlg);
        dlg.addEventListener('click', (e) => {
            if (e.target === dlg || e.target.closest('[data-pv-close]')) dlg.close();
            const step = e.target.closest('[data-pv-step]');
            if (step) show(i + Number(step.dataset.pvStep));
        });
        dlg.addEventListener('keydown', (e) => {
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            e.preventDefault();
            show(i + ((e.key === 'ArrowLeft') === rtl() ? 1 : -1));
        });
        dlg.addEventListener('close', () => { dlg.querySelector('[data-pv-stage]').innerHTML = ''; });
    };
    const show = (n) => {
        if (n < 0 || n >= items.length) return;
        i = n;
        const it = items[i], stage = dlg.querySelector('[data-pv-stage]');
        dlg.querySelector('[data-pv-title]').textContent = it.title;
        dlg.querySelector('[data-pv-count]').textContent = items.length > 1 ? __(':i من :n').replace(':i', i + 1).replace(':n', items.length) : '';
        const dl = dlg.querySelector('[data-pv-download]');
        dl.href = it.url; dl.setAttribute('download', it.name || '');
        // رابط بلا امتداد (مثل /payout-account/certificate): النوع من Content-Type بطلب HEAD ثم تُعاد المعاينة
        if (!it.type && !it.probed) {
            it.probed = true;
            stage.innerHTML = '<div class="p-10 text-center text-sm text-slate-500" aria-busy="true">…</div>';
            fetch(it.url, { method: 'HEAD', credentials: 'same-origin' }).then((r) => {
                const ct = (r.headers.get('content-type') || '').toLowerCase();
                it.type = ct.startsWith('image/') ? 'image' : ct.includes('pdf') ? 'pdf' : '';
            }).catch(() => {}).finally(() => { if (items[i] === it) show(i); });
            return;
        }
        stage.innerHTML = it.type === 'image' ? `<img src="${esc(it.url)}" alt="${esc(it.title)}">`
            : it.type === 'pdf' ? `<iframe src="${esc(it.url)}" title="${esc(it.title)}"></iframe>`
            : `<div class="p-10 text-center text-sm text-slate-500">${esc(__('لا تتوفر معاينة لهذا الملف.'))}<div class="mt-3"><a class="btn btn-primary" href="${esc(it.url)}" download>${esc(__('تنزيل'))}</a></div></div>`;
        dlg.querySelectorAll('[data-pv-step]').forEach((b) => { b.hidden = items.length < 2; b.disabled = i + Number(b.dataset.pvStep) < 0 || i + Number(b.dataset.pvStep) >= items.length; });
    };
    const open = (list, start = 0) => {
        if (!dlg) build();
        items = list;
        if (!dlg.open) dlg.showModal();
        show(start);
    };
    const itemOf = (a) => ({ url: a.href, type: a.dataset.preview || (/\.(png|jpe?g|webp|gif)$/i.test(a.pathname) ? 'image' : /\.pdf$/i.test(a.pathname) ? 'pdf' : ''), title: a.dataset.previewTitle || a.textContent.trim() || __('مرفق'), name: a.dataset.previewName || '' });
    document.addEventListener('click', (e) => {
        const a = e.target.closest('a[data-preview]');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
        e.preventDefault();
        const g = a.dataset.previewGroup;
        const links = g ? [...document.querySelectorAll('a[data-preview]')].filter((x) => x.dataset.previewGroup === g) : [a];
        open(links.map(itemOf), Math.max(0, links.indexOf(a)));
    });
    return { open };
})();

// نموذج يُرسل مرة واحدة (form[data-once]): يتعطّل زره بعد أول ضغطة ويظهر «جارٍ التنفيذ…» حتى تعود الصفحة
document.addEventListener('submit', (e) => {
    const f = e.target;
    if (e.defaultPrevented || !f.hasAttribute('data-once')) return;
    if (f.dataset.sent) { e.preventDefault(); return; }
    f.dataset.sent = '1';
    setTimeout(() => f.querySelectorAll('button:not([type=button])').forEach((b) => { b.disabled = true; b.setAttribute('aria-busy', 'true'); b.textContent = __('جارٍ التنفيذ…'); }));
});

// ===== التنبيهات العائمة (نتيجة العملية) =====
// تختفي وحدها (النجاح 5 ثوانٍ، والتنبيه والفشل 9)، وتثبت ما دام المؤشر فوقها، وتُغلق بـ ✕ أو Esc
const TOAST_TONES = {
    success: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100',
    warning: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100',
    error: 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-100',
};
const TOAST_ICONS = {success: 'M5 13l4 4L19 7', warning: 'M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z', error: 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z'};
function toastBox() {
    let box = document.getElementById('toasts');
    if (!box) {
        box = document.createElement('div');
        box.id = 'toasts'; box.setAttribute('aria-live', 'polite'); box.setAttribute('role', 'status');
        box.className = 'pointer-events-none fixed inset-x-3 top-3 z-[100] flex flex-col items-center gap-2 sm:inset-x-auto sm:left-1/2 sm:top-4 sm:w-[28rem] sm:-translate-x-1/2';
        document.body.appendChild(box);
    }
    if (box.parentElement !== document.body) document.body.appendChild(box);
    // الطبقة العليا (popover): التنبيه يظهر فوق النوافذ المفتوحة أيضًا
    if (box.showPopover && !box.hasAttribute('popover')) {
        box.setAttribute('popover', 'manual');
        box.classList.add('m-0', 'h-auto', 'w-auto', 'bottom-auto', 'overflow-visible', 'border-0', 'bg-transparent', 'p-0');
    }
    return box;
}
function raiseToasts(box) {
    if (!box.hasAttribute('popover')) return;
    try { if (box.matches(':popover-open')) box.hidePopover(); box.showPopover(); } catch { /* المتصفح القديم: يبقى عنصرًا ثابتًا */ }
}
function dismissToast(t) {
    if (!t || t.dataset.gone) return;
    t.dataset.gone = '1'; t.style.transition = 'opacity .2s, transform .2s'; t.style.opacity = '0'; t.style.transform = 'translateY(-6px)';
    setTimeout(() => t.remove(), 200);
}
function armToast(t) {
    const ms = t.dataset.toast === 'success' ? 5000 : 9000;
    let timer = setTimeout(() => dismissToast(t), ms);
    t.addEventListener('mouseenter', () => clearTimeout(timer));
    t.addEventListener('mouseleave', () => { timer = setTimeout(() => dismissToast(t), 2500); });
    t.querySelector('[data-toast-close]')?.addEventListener('click', () => dismissToast(t));
}
window.toast = (message, type = 'success') => {
    if (!message) return;
    type = TOAST_TONES[type] ? type : 'success';
    const box = toastBox();
    [...box.children].filter((x) => x.textContent.trim().startsWith(String(message).trim())).forEach(dismissToast); // لا تتكرر الرسالة نفسها
    const t = document.createElement('div');
    t.dataset.toast = type; t.setAttribute('role', type === 'error' ? 'alert' : 'status');
    t.className = `toast pointer-events-auto flex w-full items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-lg ${TOAST_TONES[type]}`;
    t.innerHTML = `<svg class="mt-0.5 size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="${TOAST_ICONS[type]}"/></svg><div class="min-w-0 flex-1 leading-6"></div><button type="button" data-toast-close class="-me-1 shrink-0 rounded-md px-1 opacity-60 hover:opacity-100" aria-label="${__('إغلاق')}">✕</button>`;
    t.querySelector('div').textContent = message;
    box.appendChild(t); armToast(t); raiseToasts(box);
    while (box.children.length > 4) box.firstElementChild.remove();
    return t;
};
// نسخ رابط ([data-copy-link]، مثل رابط المنتج في المتجر، TAS-3752)
document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-copy-link]');
    if (!b) return;
    e.preventDefault();
    const url = b.dataset.copyLink;
    (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(() => window.toast(__('نُسخ الرابط.')), () => window.prompt(__('انسخ الرابط:'), url));
});
document.querySelectorAll('#toasts [data-toast]').forEach(armToast);
if (document.querySelector('#toasts [data-toast]')) raiseToasts(toastBox());
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') document.querySelectorAll('#toasts [data-toast]').forEach(dismissToast); });

// الأرقام العربية تُنسخ بالأرقام الإنجليزية (TAS-4287): ٠-٩ و۰-۹ والفاصلتان العربيتان، من تحديد الصفحة أو الحقول أو أزرار النسخ
const latinDigits = (t) => String(t).replace(/[\u0660-\u0669\u06F0-\u06F9\u066B\u066C]/g, (c) => ({ '\u066B': '.', '\u066C': ',' })[c] ?? String((c.charCodeAt(0) & 0xF) % 10));
window.latinDigits = latinDigits;
document.addEventListener('copy', (e) => {
    const el = document.activeElement, field = el && /^(INPUT|TEXTAREA)$/.test(el.tagName) && typeof el.selectionStart === 'number';
    const text = field ? el.value.slice(el.selectionStart, el.selectionEnd) : String(getSelection());
    if (!text || latinDigits(text) === text || !e.clipboardData) return;
    e.clipboardData.setData('text/plain', latinDigits(text));
    e.preventDefault();
});
if (navigator.clipboard?.writeText) {
    const write = navigator.clipboard.writeText.bind(navigator.clipboard);
    navigator.clipboard.writeText = (t) => write(latinDigits(t));
}

// القوائم المنسدلة (x-menu): تُغلق بالنقر خارجها أو على عنصر فيها أو Esc، وفتح واحدة يغلق غيرها
document.addEventListener('click', (e) => {
    document.querySelectorAll('details[data-menu][open]').forEach((d) => { if (!d.contains(e.target) || e.target.closest('.menu-item')) d.open = false; });
});
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') document.querySelectorAll('details[data-menu][open]').forEach((d) => { d.open = false; d.querySelector('summary').focus(); }); });
document.addEventListener('toggle', (e) => {
    const d = e.target;
    if (!d.matches?.('details[data-menu]') || !d.open) return;
    document.querySelectorAll('details[data-menu][open]').forEach((o) => o !== d && (o.open = false));
    placeMenu(d);
}, true);
// موضع القائمة (TAS-4286): داخل حاوية تقصّها (كجدول يمرَّر أفقيًا) تُثبَّت على الشاشة فتظهر كاملة، وتفتح للأعلى حين لا يكفي المكان تحتها،
// وفي صفوف الجداول بالنصف السفلي من الشاشة تفتح للأعلى أيضًا. وإلا تبقى تحت الزر وتنقلب إلى الجهة التي فيها مساحة
const MENU_FLIP = ['top-full', 'mt-1.5', 'bottom-full', 'mb-1.5'];
function resetMenu(p) {
    p.dataset.menuClass ??= p.className;
    p.className = p.dataset.menuClass;
    ['position', 'top', 'left', 'right', 'bottom', 'maxHeight'].forEach((k) => { p.style[k] = ''; });
    delete p.dataset.menuFixed;
}
function placeMenu(d) {
    const p = d.querySelector('[role=menu]'), s = d.querySelector('summary').getBoundingClientRect();
    if (!p) return;
    resetMenu(p);
    const h = p.offsetHeight, w = p.offsetWidth, below = innerHeight - s.bottom - 12, above = s.top - 12;
    const up = (h > below && above > below) || (!!d.closest('td') && s.top > innerHeight / 2 && above >= h);
    let clip = false;
    for (let el = d.parentElement; el && el !== document.body; el = el.parentElement) {
        const cs = getComputedStyle(el);
        if (cs.overflowX !== 'visible' || cs.overflowY !== 'visible') { clip = true; break; }
    }
    if (clip) {
        const maxH = Math.max(160, (up ? above : below) - 6), rtl = getComputedStyle(d).direction === 'rtl';
        p.classList.remove(...MENU_FLIP, 'end-0', 'start-0', 'absolute');
        p.style.position = 'fixed'; p.style.maxHeight = maxH + 'px';
        const top = up ? Math.max(8, s.top - 6 - Math.min(h, maxH)) : s.bottom + 6, left = Math.min(Math.max(8, rtl ? s.left : s.right - w), innerWidth - w - 8);
        p.style.top = top + 'px'; p.style.left = left + 'px';
        // أصل متحوّل (transform) يجعل fixed نسبيًا إليه، فيُصحَّح الفرق بالقياس
        const got = p.getBoundingClientRect();
        if (Math.abs(got.top - top) > 1 || Math.abs(got.left - left) > 1) { p.style.top = (2 * top - got.top) + 'px'; p.style.left = (2 * left - got.left) + 'px'; }
        p.dataset.menuFixed = '1';
        return;
    }
    if (up && p.classList.contains('top-full')) { p.classList.remove('top-full', 'mt-1.5'); p.classList.add('bottom-full', 'mb-1.5'); }
    p.classList.add('end-0'); p.classList.remove('start-0');
    const r = p.getBoundingClientRect();
    if (r.left < 8 || r.right > innerWidth - 8) { p.classList.remove('end-0'); p.classList.add('start-0'); }
}
// القائمة المثبتة على الشاشة تُغلق حين تتحرك الصفحة من تحتها (إلا التمرير داخلها)
const closeFixedMenus = (e) => document.querySelectorAll('details[data-menu][open] [data-menu-fixed]').forEach((p) => { if (!(e?.target instanceof Node && p.contains(e.target))) p.closest('details').open = false; });
addEventListener('scroll', closeFixedMenus, true);
addEventListener('resize', closeFixedMenus);

// مجموعة خانات إجبارية (data-req-group): مطلوب اختيار واحدة على الأقل، فتبقى كلها required حتى تُختار إحداها
const syncReqGroup = (wrap) => {
    const boxes = [...wrap.querySelectorAll('input[type=checkbox]')], any = boxes.some((b) => b.checked);
    boxes.forEach((b, i) => { b.required = !any; b.setCustomValidity(!any && i === 0 ? __('اختر واحدًا على الأقل') : ''); });
};
document.addEventListener('change', (e) => { const w = e.target.closest?.('[data-req-group]'); if (w) syncReqGroup(w); });
// قبل تحقق المتصفح: الخانات قد تتغير بالسكربت (openForm) بلا حدث change
const syncReqGroupsOf = (form) => form?.querySelectorAll('[data-req-group]').forEach(syncReqGroup);
document.addEventListener('click', (e) => { const b = e.target.closest?.('button:not([type=button]), input[type=submit]'); if (b) syncReqGroupsOf(b.form); }, true);
document.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.form) syncReqGroupsOf(e.target.form); }, true);

// قوائم الاقتراحات (طلب حسن 27/12): كل <input list> يعرض قائمة النظام بتصميمه (الفاتح والداكن) لا قائمة الجهاز.
// الـ datalist يبقى مصدر الخيارات (ويُقرأ عند كل فتح، فما يُملأ بالسكربت لاحقًا يظهر)، والحقل يبقى نصًا حرًّا يُكتب فيه غير المقترح.
(() => {
    let input = null, opts = [], hi = -1, menu = null;
    const convert = (el) => { if (!el.matches?.('input[list]')) return; el.dataset.dl = el.getAttribute('list'); el.removeAttribute('list'); el.classList.add('dl-input'); el.setAttribute('autocomplete', 'off'); el.setAttribute('role', 'combobox'); el.setAttribute('aria-autocomplete', 'list'); el.setAttribute('aria-expanded', 'false'); };
    const scan = (root) => { convert(root); root.querySelectorAll?.('input[list]').forEach(convert); };
    scan(document.documentElement);
    new MutationObserver((ms) => ms.forEach((m) => (m.type === 'attributes' ? convert(m.target) : m.addedNodes.forEach((n) => n.nodeType === 1 && scan(n))))).observe(document.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['list'] });
    const close = () => { menu?.remove(); input?.setAttribute('aria-expanded', 'false'); input = null; hi = -1; };
    const place = () => {
        if (!input || !menu) return;
        const b = input.getBoundingClientRect(), h = menu.offsetHeight;
        const below = b.bottom + 4 + h <= innerHeight - 8 || b.top < h + 12;
        const x = b.left, y = below ? b.bottom + 4 : b.top - h - 4;
        menu.style.width = b.width + 'px'; menu.style.left = x + 'px'; menu.style.top = y + 'px';
        // داخل نافذة متحركة (transform) يُقاس الموضع منها: نصحح بالفرق بين المطلوب والفعلي
        const r = menu.getBoundingClientRect();
        menu.style.left = x + (x - r.left) + 'px'; menu.style.top = y + (y - r.top) + 'px';
    };
    const mark = (i) => {
        hi = i;
        menu.querySelectorAll('[role=option]').forEach((o, k) => { o.setAttribute('aria-selected', k === i ? 'true' : 'false'); if (k === i) o.scrollIntoView({ block: 'nearest' }); });
    };
    const pick = (v) => {
        const el = input; close();
        el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); el.focus();
    };
    const open = (el, all) => {
        const dl = document.getElementById(el.dataset.dl);
        const list = dl ? [...dl.options].map((o) => ({ v: o.value, l: o.label && o.label !== o.value ? o.label : '' })).filter((o) => o.v) : [];
        const q = el.value.trim().toLowerCase();
        // فتح الحقل أو قيمة تطابق خيارًا: كل الخيارات؛ والكتابة تصفّي
        opts = all || list.some((o) => o.v.toLowerCase() === q) ? list : list.filter((o) => (o.v + ' ' + o.l).toLowerCase().includes(q));
        if (!opts.length) return close();
        if (!menu) {
            menu = document.createElement('div');
            menu.className = 'dl-menu fixed z-[60] max-h-64 overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 text-sm text-slate-700 shadow-xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200';
            menu.setAttribute('role', 'listbox');
            menu.addEventListener('mousedown', (e) => e.preventDefault());
            menu.addEventListener('click', (e) => { const o = e.target.closest('[role=option]'); if (o) pick(opts[+o.dataset.i].v); });
        }
        if (input && input !== el) input.setAttribute('aria-expanded', 'false');
        input = el;
        menu.id ||= 'dlMenu';
        el.setAttribute('aria-controls', menu.id); el.setAttribute('aria-expanded', 'true');
        menu.replaceChildren(...opts.map((o, i) => {
            const d = document.createElement('div');
            d.className = 'flex cursor-pointer items-baseline justify-between gap-3 rounded-lg px-3 py-2 hover:bg-slate-100 aria-selected:bg-slate-100 dark:hover:bg-slate-800 dark:aria-selected:bg-slate-800';
            d.setAttribute('role', 'option'); d.dataset.i = i;
            d.innerHTML = '<bdi class="truncate"></bdi>' + (o.l ? '<span class="truncate text-xs text-slate-500"></span>' : '');
            d.firstChild.textContent = o.v; if (o.l) d.lastChild.textContent = o.l;
            return d;
        }));
        // في النافذة المنبثقة (top layer) تُلحق بها لتظهر فوقها، وإلا بالصفحة
        const host = el.closest('dialog[open], [popover]') || document.body;
        if (menu.parentNode !== host) host.append(menu);
        hi = -1; place();
    };
    document.addEventListener('focusin', (e) => { if (e.target.dataset?.dl) open(e.target, true); else if (input && !menu?.contains(e.target)) close(); });
    document.addEventListener('focusout', (e) => { if (e.target === input) setTimeout(() => { if (document.activeElement !== input) close(); }, 0); });
    document.addEventListener('click', (e) => { const el = e.target.closest?.('input[data-dl]'); if (el && !menu?.isConnected) open(el, true); });
    document.addEventListener('input', (e) => { if (e.target.dataset?.dl && e.isTrusted) open(e.target, false); });
    document.addEventListener('keydown', (e) => {
        const el = e.target;
        if (!el.dataset?.dl) return;
        const shown = el === input && menu?.isConnected;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (!shown) return open(el, true);
            mark(e.key === 'ArrowDown' ? (hi + 1) % opts.length : (hi - 1 + opts.length) % opts.length);
        } else if (e.key === 'Enter' && shown && hi >= 0) { e.preventDefault(); e.stopPropagation(); pick(opts[hi].v); }
        else if (e.key === 'Escape' && shown) { e.preventDefault(); e.stopPropagation(); close(); }
        else if (e.key === 'Tab') close();
    }, true);
    addEventListener('resize', place);
    addEventListener('scroll', (e) => { if (menu?.isConnected && !menu.contains(e.target)) place(); }, true);
})();
