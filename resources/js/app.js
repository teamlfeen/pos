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

// اختيار العميل/المورد بنافذة بحث بدل القائمة المنسدلة: <select data-picker="customer|supplier" [data-picker-add="0"]>.
// القائمة الأصلية تبقى (مخفية) فكل منطق الصفحة اللي يقرأ value وselectedOptions يشتغل كما هو، والإضافة السريعة تضيف <option> جديد وتختاره.
const picker = (() => {
    const norm = (s) => String(s || '').toLowerCase().replace(/[ً-ْـ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
        .replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/\s+/g, ' ').trim();
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const T = { customer: ['العميل', 'عميل', 'ابحث بالاسم أو الجوال أو الرقم الضريبي…'], supplier: ['المورد', 'مورد', 'ابحث باسم المورد أو جواله أو رقمه الضريبي…'], any: ['الطرف', 'طرف', 'ابحث بالاسم أو الجوال…'] };
    let dlg, sel, rows = [], hi = 0;

    const build = () => {
        dlg = document.createElement('dialog');
        dlg.className = 'pk-dlg';
        dlg.innerHTML = `
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h3 class="text-lg font-bold" data-pk-title></h3>
                <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" data-pk-close aria-label="إغلاق">✕</button>
            </div>
            <div data-pk-find>
                <div class="p-4 pb-2">
                    <div class="relative">
                        <svg class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                        <input type="text" class="input !rounded-xl !py-2.5 !ps-9 !pe-28" data-pk-q autocomplete="off" aria-label="بحث">
                        <button type="button" class="btn btn-primary absolute end-1.5 top-1/2 !h-8 -translate-y-1/2 !px-3 !py-0 text-xs" data-pk-add>+ إضافة</button>
                    </div>
                    <div class="mt-2 flex items-center justify-between text-[11px] text-slate-400"><span data-pk-count></span><span class="hidden sm:inline"><span class="kbd">↑</span> <span class="kbd">↓</span> للتنقل · <span class="kbd">Enter</span> اختيار · <span class="kbd">Alt</span>+<span class="kbd">N</span> إضافة</span></div>
                </div>
                <ul class="max-h-[50vh] min-h-40 overflow-y-auto px-2 pb-3" role="listbox" data-pk-list></ul>
            </div>
            <form data-pk-form hidden class="space-y-4 p-5" novalidate>
                <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="النوع">
                    <label class="pk-seg"><input type="radio" name="kind" value="individual" class="sr-only" checked><span>فرد</span></label>
                    <label class="pk-seg"><input type="radio" name="kind" value="company" class="sr-only"><span>شركة / مؤسسة</span></label>
                </div>
                <div><label class="label" for="pk-name">الاسم <span class="text-rose-500">*</span></label><input id="pk-name" name="name" class="input" maxlength="255" required><p class="pk-err" data-err="name"></p></div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="pk-phone">الجوال</label><input id="pk-phone" name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"><p class="pk-err" data-err="phone"></p></div>
                    <div><label class="label" for="pk-vat">الرقم الضريبي <span class="text-xs font-normal text-slate-400" data-vat-hint>(اختياري)</span></label><input id="pk-vat" name="vat_number" class="input" dir="ltr" inputmode="numeric" maxlength="15" placeholder="3xxxxxxxxxxxxx3"><p class="pk-err" data-err="vat_number"></p></div>
                </div>
                <div class="hidden rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300" data-pk-dup></div>
                <p class="text-xs text-slate-500">باقي البيانات (العنوان، حد الائتمان، مدة السداد) تكملها لاحقاً من صفحته.</p>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <button type="button" class="btn btn-ghost" data-pk-back>رجوع للبحث</button>
                    <button class="btn btn-primary" data-pk-save>حفظ واختيار</button>
                </div>
            </form>`;
        document.body.append(dlg);
        const $ = (s) => dlg.querySelector(s);
        $('[data-pk-close]').onclick = () => dlg.close();
        dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
        $('[data-pk-q]').addEventListener('input', () => { hi = 0; list(); });
        $('[data-pk-q]').addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); hi = Math.max(0, Math.min(rows.length - 1, hi + (e.key === 'ArrowDown' ? 1 : -1))); mark(); }
            if (e.key === 'Enter') { e.preventDefault(); rows[hi] ? choose(rows[hi].value) : addMode(); }
        });
        dlg.addEventListener('keydown', (e) => { if (e.altKey && (e.key === 'n' || e.key === 'ى')) { e.preventDefault(); addMode(); } });
        $('[data-pk-add]').onclick = () => addMode();
        $('[data-pk-back]').onclick = () => findMode();
        $('[data-pk-list]').addEventListener('click', (e) => { const li = e.target.closest('[data-v]'); if (li) choose(li.dataset.v); });
        dlg.querySelectorAll('[name=kind]').forEach((r) => r.addEventListener('change', vatHint));
        $('[data-pk-form]').addEventListener('submit', save);
    };
    const $ = (s) => dlg.querySelector(s);
    const opts = () => [...sel.options].map((o) => {
        const [name, ...rest] = o.textContent.split(' · ');
        return { value: o.value, name: name.trim(), meta: rest.join(' · ').trim(), hay: norm(o.textContent + ' ' + Object.values(o.dataset).join(' ')), empty: o.value === '' };
    });
    const list = () => {
        const q = norm($('[data-pk-q]').value), words = q.split(' ').filter(Boolean);
        const all = opts();
        rows = all.filter((r) => (r.empty ? !words.length : words.every((w) => r.hay.includes(w)))).slice(0, 80);
        const total = all.filter((r) => !r.empty).length, found = rows.filter((r) => !r.empty).length;
        $('[data-pk-count]').textContent = words.length ? `${found} نتيجة من ${total}` : `${total} ${T[sel.dataset.picker][1]}`;
        const add = sel.dataset.pickerAdd !== '0';
        $('[data-pk-list]').innerHTML = rows.length ? rows.map((r, i) => `
            <li role="option" data-v="${esc(r.value)}" data-i="${i}" class="pk-row${r.value === sel.value ? ' pk-cur' : ''}">
                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-sm font-bold dark:bg-slate-800">${r.empty ? '—' : esc(r.name.slice(0, 1))}</span>
                <span class="min-w-0 flex-1"><span class="block truncate font-medium">${esc(r.name)}</span>${r.meta ? `<span class="block truncate text-xs text-slate-500" dir="auto">${esc(r.meta)}</span>` : ''}</span>
                ${r.value === sel.value ? '<span class="text-xs font-semibold">✓ المختار</span>' : ''}
            </li>`).join('')
            : `<li class="px-4 py-10 text-center text-sm text-slate-500">ما لقينا «${esc($('[data-pk-q]').value)}».${add ? `<div class="mt-3"><button type="button" class="btn btn-primary" data-pk-add2>+ إضافة «${esc($('[data-pk-q]').value)}» ك${T[sel.dataset.picker][1]} جديد</button></div>` : ''}</li>`;
        dlg.querySelector('[data-pk-add2]')?.addEventListener('click', addMode);
        mark();
    };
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
    const findMode = () => { $('[data-pk-form]').hidden = true; $('[data-pk-find]').hidden = false; $('[data-pk-title]').textContent = 'اختر ' + T[sel.dataset.picker][0]; $('[data-pk-q]').focus(); };
    const vatHint = () => { const co = $('[name=kind]:checked').value === 'company'; $('[data-vat-hint]').textContent = co ? '(مطلوب للشركة)' : '(اختياري)'; $('#pk-vat').required = co; };
    const addMode = () => {
        if (sel.dataset.pickerAdd === '0') return;
        const f = $('[data-pk-form]'), q = $('[data-pk-q]').value.trim();
        f.reset(); f.querySelectorAll('.pk-err').forEach((p) => (p.textContent = '')); $('[data-pk-dup]').classList.add('hidden');
        const digits = q.replace(/[^\d٠-٩+]/g, '');
        if (q && digits.length >= 7 && digits.length >= q.replace(/\s/g, '').length - 1) f.phone.value = digits; else f.name.value = q;
        $('[data-pk-find]').hidden = true; f.hidden = false; $('[data-pk-title]').textContent = 'إضافة ' + T[sel.dataset.picker][1] + ' جديد';
        vatHint(); (f.name.value ? f.phone : f.name).focus();
    };
    const addOption = (p) => {
        let o = [...sel.options].find((x) => x.value === String(p.id));
        if (!o) {
            o = new Option(p.label, p.id); o.dataset.vat = p.vat_number || '';
            const after = [...sel.options].find((x) => x.value !== '' && x.textContent.localeCompare(p.label, 'ar') > 0);
            sel.add(o, after || null);
        }
        choose(String(p.id));
    };
    async function save(e) {
        e.preventDefault();
        const f = e.target, btn = $('[data-pk-save]');
        f.querySelectorAll('.pk-err').forEach((p) => (p.textContent = '')); $('[data-pk-dup]').classList.add('hidden');
        if (!f.name.value.trim()) { $('[data-err=name]').textContent = 'اكتب الاسم.'; f.name.focus(); return; }
        btn.disabled = true; btn.textContent = 'جاري الحفظ…';
        try {
            const r = await fetch(sel.dataset.pickerUrl || '/parties/quick', {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || document.querySelector('input[name=_token]')?.value || '' },
                body: JSON.stringify({ type: sel.dataset.picker, kind: f.kind.value, name: f.name.value.trim(), phone: f.phone.value.trim() || null, vat_number: f.vat_number.value.trim() || null }),
            });
            const d = await r.json().catch(() => ({}));
            if (r.ok) { addOption(d.party); return; }
            if (!d.existing) Object.entries(d.errors || {}).forEach(([k, v]) => { const p = f.querySelector(`[data-err="${k}"]`); if (p) p.textContent = v[0]; });
            if (d.existing) {
                const box = $('[data-pk-dup]'); box.classList.remove('hidden');
                box.innerHTML = `${esc(d.message)} <button type="button" class="font-semibold underline">اختره بدل ما نكرره</button>`;
                box.querySelector('button').onclick = () => addOption(d.existing);
            } else if (!d.errors) $('[data-err=name]').textContent = d.message || 'ما انحفظ — حاول مرة ثانية.';
        } catch { $('[data-err=name]').textContent = 'ما فيه اتصال بالخادم — الإضافة تحتاج إنترنت.'; }
        finally { btn.disabled = false; btn.textContent = 'حفظ واختيار'; }
    }
    const open = (s) => {
        if (!dlg) build();
        sel = s; hi = 0;
        $('[data-pk-q]').value = ''; $('[data-pk-q]').placeholder = T[s.dataset.picker][2];
        $('[data-pk-add]').hidden = s.dataset.pickerAdd === '0';
        $('[data-pk-q]').classList.toggle('!pe-28', s.dataset.pickerAdd !== '0');
        findMode(); list(); dlg.showModal(); $('[data-pk-q]').focus();
        const cur = rows.findIndex((r) => r.value === s.value); if (cur > 0) { hi = cur; mark(); }
    };
    // يلبس كل select عليه data-picker زرّاً بشكل الحقل، والـselect يبقى تحته شفاف (عشان required ورسالة المتصفح)
    const enhance = (s) => {
        if (s.dataset.pickerReady) return; s.dataset.pickerReady = 1;
        const wrap = document.createElement('div'); wrap.className = 'relative min-w-0 ' + ((s.className.match(/!?w-\S+/g) || []).join(' ') || 'w-full');
        if (getComputedStyle(s.parentElement).display.includes('flex')) wrap.classList.add('flex-1', 'basis-56');
        s.before(wrap); wrap.append(s); s.classList.add('pk-native'); s.tabIndex = -1;
        const b = document.createElement('div');
        b.className = 'input pk-field'; b.tabIndex = 0; b.setAttribute('role', 'combobox'); b.setAttribute('aria-haspopup', 'dialog');
        b.innerHTML = `<span class="min-w-0 flex-1 truncate" data-pk-label></span>
            <button type="button" class="pk-clear" aria-label="مسح الاختيار" hidden>✕</button>
            ${s.dataset.pickerAdd !== '0' ? `<button type="button" class="pk-plus" title="إضافة ${T[s.dataset.picker][1]} جديد" aria-label="إضافة ${T[s.dataset.picker][1]} جديد">+</button>` : ''}
            <svg class="size-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>`;
        wrap.append(b);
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
            open(s); if (e.target.closest('.pk-plus')) addMode();
        });
        b.addEventListener('keydown', (e) => { if (['Enter', ' ', 'ArrowDown', 'F3'].includes(e.key) || (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey)) { e.preventDefault(); open(s); if (e.key.length === 1 && e.key !== ' ') { $('[data-pk-q]').value = e.key; list(); } } });
        s.addEventListener('change', sync);
        s.addEventListener('invalid', () => b.classList.add('pk-invalid'));
        s.addEventListener('change', () => b.classList.remove('pk-invalid'));
        s.form?.addEventListener('reset', () => setTimeout(sync));
        // تغيير القيمة برمجياً (s.value = …) بدون change: نراقبها بخفة
        let last = s.value; setInterval(() => { if (s.value !== last) { last = s.value; sync(); } }, 400);
        s.focus = () => open(s); // اختصارات مثل F3 في نقطة البيع تفتح البحث مباشرة
        sync();
    };
    const boot = () => document.querySelectorAll('select[data-picker]').forEach(enhance);
    document.readyState === 'loading' ? addEventListener('DOMContentLoaded', boot) : boot();
    return { open, enhance };
})();
window.picker = picker;
