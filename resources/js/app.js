// الوضع الفاتح/الداكن: يتحفظ في المتصفح، والافتراضي حسب إعداد الجهاز
window.toggleTheme = () => {
    const dark = document.documentElement.classList.toggle('dark');
    localStorage.setItem('theme', dark ? 'dark' : 'light');
};

// تابات داخل الصفحة: <div data-tabs="key"> فيه [data-tab=x] و[data-panel=x]. التاب يتحفظ في الرابط (#tab-x) فيرجع له بعد الحفظ أو التحديث
const initTabs = (root) => {
    const tabs = [...root.querySelectorAll('[data-tab]')].filter((t) => t.closest('[data-tabs]') === root);
    const panels = [...root.querySelectorAll('[data-panel]')].filter((p) => p.closest('[data-tabs]') === root);
    const show = (key, push) => {
        if (!tabs.some((t) => t.dataset.tab === key)) key = tabs[0]?.dataset.tab;
        tabs.forEach((t) => { const on = t.dataset.tab === key; t.setAttribute('aria-selected', on); t.tabIndex = on ? 0 : -1; t.classList.toggle('tab-on', on); });
        panels.forEach((p) => { p.hidden = p.dataset.panel !== key; });
        if (push) history.replaceState(null, '', '#tab-' + key);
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
    show(fromHash ?? root.dataset.default ?? tabs[0]?.dataset.tab, false);
};
const bootTabs = () => document.querySelectorAll('[data-tabs]').forEach(initTabs);
document.readyState === 'loading' ? addEventListener('DOMContentLoaded', bootTabs) : bootTabs();

// تابات العمل: كل شاشة تفتحها تبقى تاب في الشريط فوق (لكل نافذة متصفح لحالها). التنقل داخل التاب يحدّث رابطه،
// و«+» أو Shift+نقرة على رابط يفتح تاب جديد، وتقدر تفتح أكثر من أمر بيع أو عرض سعر وتتنقل بينهم.
const ws = (() => {
    const bar = document.getElementById('wsBar');
    if (!bar) return null;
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
    document.addEventListener('input', (e) => { const f = e.target.closest('form'); if (f && (f.method || '').toLowerCase() === 'post' && !f.closest('dialog')) dirty = true; });
    document.addEventListener('submit', () => { dirty = false; });
    const leave = () => !dirty || confirm('فيه تعديلات ما انحفظت في هذه الشاشة. تتركها؟');

    const go = (url) => { location.href = url; };
    const open = (url) => {
        if (!leave()) return;
        if (tabs.length >= MAX) { alert('وصلت ' + MAX + ' تاب — سكّر تاب قبل ما تفتح جديد.'); return; }
        sessionStorage.setItem(NEW, new URL(url, location.href).pathname + new URL(url, location.href).search);
        dirty = false; go(url);
    };
    const close = (id) => {
        const i = tabs.findIndex((t) => t.id === id);
        if (i < 0) return;
        if (id === active && !leave()) return;
        tabs.splice(i, 1);
        if (!tabs.length) tabs.push({ id: uid(), url: document.body.dataset.home || '/', title: 'اللوحة' });
        if (id === active) { const n = tabs[Math.min(i, tabs.length - 1)]; save(tabs, n.id); dirty = false; go(n.url); return; }
        save(tabs, active); render();
    };
    const render = () => {
        const box = document.getElementById('wsTabs');
        box.replaceChildren(...tabs.map((t) => {
            const a = document.createElement('a');
            a.href = t.url; a.className = 'group wtab' + (t.id === active ? ' wtab-on' : '');
            a.setAttribute('role', 'tab'); a.setAttribute('aria-selected', t.id === active); a.title = t.title;
            a.innerHTML = '<span class="truncate"></span><button type="button" class="grid size-5 shrink-0 place-items-center rounded-md text-slate-400 opacity-60 hover:bg-slate-200 hover:text-slate-900 group-hover:opacity-100 dark:hover:bg-slate-700 dark:hover:text-white" aria-label="إغلاق التاب">✕</button>';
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
    // Shift+نقرة على رابط داخلي = تاب عمل جديد
    document.addEventListener('click', (e) => {
        const a = e.target.closest('a[href]');
        if (!a || !e.shiftKey || a.target || a.closest('#wsBar') || a.hasAttribute('download')) return;
        const u = new URL(a.href, location.href);
        if (u.origin !== location.origin) return;
        e.preventDefault(); open(u.href);
    });
    addEventListener('keydown', (e) => {
        if (e.altKey && (e.key === 't' || e.key === 'ت')) { e.preventDefault(); open(document.body.dataset.home || '/'); }
        if (e.altKey && (e.key === 'w' || e.key === 'ص')) { e.preventDefault(); close(active); }
    });
    return { open, close };
})();
window.ws = ws;
