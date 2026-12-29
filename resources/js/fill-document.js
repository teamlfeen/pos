// تعبئة المستندات (TAS-4065): صفحات الملف بالتمرير، والضغط في أي موضع يضيف حقلًا (نص، تاريخ، علامة، توقيع، أو بيان من بيانات المنشأة)،
// والحقل يُسحب ويُكبَّر ويُحذف، والحفظ تلقائي بعد كل تعديل. المواضع نسب 0–1 من الصفحة، وحجم الخط بالنقطة على مقاس الصفحة الحقيقي،
// فيطابق ما يُكتب هنا PDF الناتج (App\Services\DocumentFiller). ملف PDF لا يقرأ الخادم بنيته تُرسم صفحاته هنا وتُرفع صورًا مرة واحدة.
const root = document.querySelector('[data-fill-editor]');
const __ = (s) => (window.__ ? window.__(s) : s);

if (root) {
    const cfg = JSON.parse(root.dataset.config);
    const box = root.querySelector('[data-fill-pages]');
    const saveState = root.querySelector('[data-save-state]');
    const hint = root.querySelector('[data-fill-hint]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const LINE = 1.5;
    const PT_MM = 25.4 / 72;
    const BASE = 900; // أقصى عرض للصفحة بالبكسل عند 100%
    const binds = Object.fromEntries(cfg.binds.map((b) => [b.key, b]));
    const isRtl = document.documentElement.dir === 'rtl';

    let fields = cfg.fields.map((f) => ({ ...f }));
    let pages = cfg.pages; // [{w,h}] بالملم
    let tool = 'text';
    let bind = null;
    let size = 11;
    // الخط (طلب حسن: Arial افتراضيًا)، والملفات نفسها في PDF (DocumentFiller::FONTS). الحقول القديمة بلا خط كُتبت بـ Cairo
    const FONTS = { arial: "'LfArial', sans-serif", times: "'LfTimes', serif", cairo: 'Cairo, sans-serif' };
    let font = 'arial';
    let zoom = 1;
    let selected = null;
    let pdf = null;
    const pageEls = [];
    const history = [];

    const uid = () => Math.random().toString(36).slice(2, 10);
    const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
    const round = (v) => Math.round(v * 1e5) / 1e5;
    const today = () => {
        const d = new Date();
        return `${d.getFullYear()}/${String(d.getMonth() + 1).padStart(2, '0')}/${String(d.getDate()).padStart(2, '0')}`; // 2026/12/28 (طلب حسن)
    };

    // ---------- الحفظ ----------
    let saveTimer = null;
    let saving = null;
    let dirty = false;
    const setState = (text) => { if (saveState) saveState.textContent = text; };
    const save = async () => {
        clearTimeout(saveTimer);
        if (!dirty) return saving;
        dirty = false;
        setState(__('جارٍ الحفظ…'));
        const body = JSON.stringify({ fields: fields.map(({ el, ...f }) => f) });
        saving = fetch(cfg.update, { method: 'PUT', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body })
            .then((r) => {
                if (!r.ok) throw new Error(r.status);
                setState(__('حُفظت التعديلات'));
            })
            .catch(() => {
                dirty = true;
                setState(__('تعذّر الحفظ، ستُعاد المحاولة'));
                saveTimer = setTimeout(save, 4000);
            });
        return saving;
    };
    const changed = (snapshot = true) => {
        if (snapshot) pushHistory();
        dirty = true;
        setState(__('تعديلات غير محفوظة'));
        clearTimeout(saveTimer);
        saveTimer = setTimeout(save, 700);
    };
    window.addEventListener('beforeunload', (e) => { if (dirty) { save(); e.preventDefault(); } });
    // التنزيل والمعاينة وحفظ القالب بعد حفظ آخر تعديل
    root.closest('main, body').querySelectorAll('[data-fill-download], [data-fill-preview]').forEach((a) => a.addEventListener('click', async (e) => {
        if (!dirty && !saving) return;
        e.preventDefault();
        await save();
        await saving;
        a.target === '_blank' ? window.open(a.href, '_blank') : (location.href = a.href);
    }));
    document.querySelectorAll('[data-fill-template-form]').forEach((f) => f.addEventListener('submit', async (e) => {
        if (!dirty) return;
        e.preventDefault();
        await save();
        await saving;
        f.submit();
    }));

    // ---------- التراجع ----------
    const undoBtn = root.querySelector('[data-undo]');
    const snapshot = () => JSON.stringify(fields.map(({ el, ...f }) => f));
    let last = snapshot();
    function pushHistory() {
        const now = snapshot();
        if (now === last) return;
        history.push(last);
        if (history.length > 100) history.shift();
        last = now;
        if (undoBtn) undoBtn.disabled = false;
    }
    const undo = () => {
        const prev = history.pop();
        if (!prev) return;
        fields.forEach((f) => f.el?.remove());
        fields = JSON.parse(prev);
        last = prev;
        selected = null;
        fields.forEach(mount);
        if (undoBtn) undoBtn.disabled = !history.length;
        changed(false);
    };
    undoBtn?.addEventListener('click', undo);
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z' && !e.shiftKey && !e.target.closest('textarea, input')) { e.preventDefault(); undo(); }
        if ((e.key === 'Delete' || e.key === 'Backspace') && selected && !e.target.closest('textarea, input')) { e.preventDefault(); remove(selected); }
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'd' && selected && cfg.canEdit) { e.preventDefault(); duplicate(selected); }
        // Ctrl+C ينسخ الحقل المحدد (إلا إذا كان في الحقل نص محدد فيُنسخ النص)، وCtrl+V يلصقه في الصفحة الظاهرة
        const ta = e.target.closest('textarea, input');
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'c' && selected && cfg.canEdit && !(ta && ta.selectionStart !== ta.selectionEnd)) copy(selected, false);
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'v' && clip && cfg.canEdit && !ta) { e.preventDefault(); pasteVisible(); }
        if (e.key === 'Escape') { select(null); if (tool === 'paste') setTool('text'); }
    });

    // ---------- الأدوات ----------
    const toolBtns = root.querySelectorAll('[data-tool]');
    const setTool = (t, b = null) => {
        tool = t;
        bind = b;
        toolBtns.forEach((x) => x.setAttribute('aria-checked', String(x.dataset.tool === t && !b)));
        root.querySelector('[data-fill-binds] summary')?.classList.toggle('fill-tool-on', !!b);
        if (hint) {
            hint.hidden = false;
            hint.classList.remove('hidden');
            hint.textContent = b ? __('اضغط في المستند حيث تريد كتابة: :name').replace(':name', binds[b].label)
                : { text: __('اضغط في أي موضع لتكتب فيه'), date: __('اضغط حيث تريد كتابة التاريخ'), check: __('اضغط على المربع الذي تريد التأشير عليه'), sign: __('اضغط حيث تريد التوقيع'), paste: __('اضغط في أي صفحة حيث تريد لصق الحقل المنسوخ، وEsc للإنهاء') }[t];
        }
    };
    toolBtns.forEach((b) => b.addEventListener('click', () => setTool(b.dataset.tool)));
    root.querySelectorAll('[data-bind]').forEach((b) => b.addEventListener('click', () => {
        setTool('text', b.dataset.bind);
        b.closest('details').open = false;
    }));
    const sizeValue = root.querySelector('[data-size-value]');
    root.querySelectorAll('[data-size]').forEach((b) => b.addEventListener('click', () => {
        const f = selected;
        const cur = f && (f.type === 'text' || f.type === 'date') ? f.size : size;
        const next = clamp(cur + Number(b.dataset.size), 6, 36);
        size = next;
        sizeValue.textContent = next;
        if (f && (f.type === 'text' || f.type === 'date')) {
            f.size = next;
            layout(f);
            fit(f);
            changed();
        }
    }));
    const fontMenu = root.querySelector('[data-fill-fonts]');
    const showFont = (k) => {
        const b = fontMenu?.querySelector(`[data-font="${k}"]`);
        if (!b) return;
        fontMenu.querySelector('[data-font-value]').textContent = b.dataset.label;
        fontMenu.querySelectorAll('[data-font]').forEach((x) => x.setAttribute('aria-checked', String(x === b)));
    };
    fontMenu?.querySelectorAll('[data-font]').forEach((b) => b.addEventListener('click', () => {
        font = b.dataset.font;
        showFont(font);
        fontMenu.open = false;
        const f = selected;
        if (f && (f.type === 'text' || f.type === 'date')) {
            f.font = font;
            layout(f);
            document.fonts.load(`16px ${FONTS[font]}`, 'aا').finally(() => { fit(f); changed(); });
        }
    }));
    const zoomValue = root.querySelector('[data-zoom-value]');
    const ZOOMS = [0.5, 0.75, 1, 1.25, 1.5, 2, 2.5, 3];
    root.querySelectorAll('[data-zoom]').forEach((b) => b.addEventListener('click', () => {
        const i = ZOOMS.indexOf(zoom);
        zoom = ZOOMS[clamp(i + Number(b.dataset.zoom), 0, ZOOMS.length - 1)];
        zoomValue.textContent = `${Math.round(zoom * 100)}%`;
        sizePages();
    }));

    // ---------- الصفحات ----------
    const pageWidth = () => Math.min(box.clientWidth || BASE, BASE) * zoom;
    function sizePages() {
        const w = pageWidth();
        pageEls.forEach((p, i) => {
            const s = pages[i];
            p.el.style.width = `${w}px`;
            p.el.style.height = `${(w * s.h) / s.w}px`;
            // بكسل لكل نقطة: حجم الخط في الحقول بالنقطة
            p.el.style.setProperty('--pt', `${w / (s.w / PT_MM)}px`);
            p.drawn = 0;
        });
        observePages();
        fields.forEach(layout);
    }
    let io = null;
    function observePages() {
        io?.disconnect();
        io = new IntersectionObserver((entries) => entries.forEach((e) => {
            if (e.isIntersecting) draw(pageEls[Number(e.target.dataset.page)]);
        }), { rootMargin: '600px 0px' });
        pageEls.forEach((p) => io.observe(p.el));
    }
    async function draw(p) {
        const w = pageWidth();
        if (p.drawn === w || cfg.kind === 'image') return;
        p.drawn = w;
        const page = await pdf.getPage(p.index + 1);
        const base = page.getViewport({ scale: 1 });
        const dpr = Math.min(window.devicePixelRatio || 1, 2.5);
        const vp = page.getViewport({ scale: (w / base.width) * dpr });
        const canvas = document.createElement('canvas');
        canvas.width = Math.floor(vp.width);
        canvas.height = Math.floor(vp.height);
        canvas.className = 'fill-canvas';
        await page.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise;
        if (p.drawn !== w) return; // تغيّر التكبير أثناء الرسم
        p.el.querySelector('.fill-canvas')?.replaceWith(canvas) || p.el.prepend(canvas);
    }
    function buildPages() {
        box.innerHTML = '';
        pages.forEach((s, i) => {
            const el = document.createElement('div');
            el.className = 'fill-page';
            el.dataset.page = i;
            el.setAttribute('aria-label', __('صفحة :n').replace(':n', i + 1));
            if (cfg.kind === 'image') {
                const img = new Image();
                img.src = cfg.file;
                img.className = 'fill-canvas';
                img.alt = '';
                el.append(img);
            }
            const layer = document.createElement('div');
            layer.className = 'fill-layer';
            el.append(layer);
            const num = document.createElement('div');
            num.className = 'fill-num';
            num.textContent = `${i + 1} / ${pages.length}`;
            el.append(num);
            box.append(el);
            pageEls.push({ el, layer, index: i, drawn: 0 });
            if (cfg.canEdit) bindPage(pageEls[i]);
        });
        sizePages();
        fields.forEach(mount);
        new ResizeObserver(() => sizePages()).observe(box);
    }

    // ملف لا يقرأ الخادم بنيته: تُرسم صفحاته هنا وتُرفع صورًا (مرة واحدة) مع مقاس كل صفحة
    async function uploadRaster() {
        setState(__('جارٍ تجهيز صفحات المستند…'));
        const sizes = [];
        for (let i = 1; i <= pdf.numPages; i++) {
            const v = (await pdf.getPage(i)).getViewport({ scale: 1 });
            sizes.push({ w: Math.round(v.width * PT_MM * 100) / 100, h: Math.round(v.height * PT_MM * 100) / 100 });
        }
        for (let i = 1; i <= pdf.numPages; i += 4) {
            const form = new FormData();
            sizes.forEach((s, k) => { form.append(`sizes[${k}][w]`, s.w); form.append(`sizes[${k}][h]`, s.h); });
            form.append('from', i);
            for (let n = i; n < i + 4 && n <= pdf.numPages; n++) {
                const page = await pdf.getPage(n);
                const vp = page.getViewport({ scale: 2.2 });
                const c = document.createElement('canvas');
                c.width = Math.floor(vp.width);
                c.height = Math.floor(vp.height);
                const ctx = c.getContext('2d');
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, c.width, c.height);
                await page.render({ canvasContext: ctx, viewport: vp }).promise;
                form.append('images[]', await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.88)), `p${n}.jpg`);
            }
            const r = await fetch(cfg.upload, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: form });
            if (!r.ok) throw new Error(r.status);
        }
        setState('');
        return sizes;
    }

    // ---------- الحقول ----------
    const lineFrac = (f) =>(f.size * LINE * PT_MM) / pages[f.page].h; // ارتفاع سطر نسبةً إلى الصفحة

    function layout(f) {
        const el = f.el;
        if (!el) return;
        el.style.left = `${f.x * 100}%`;
        el.style.top = `${f.y * 100}%`;
        el.style.width = `${f.w * 100}%`;
        el.style.height = `${f.h * 100}%`;
        el.style.setProperty('--size', f.size);
        if (f.type === 'text' || f.type === 'date') el.style.fontFamily = FONTS[f.font] ?? FONTS.cairo;
        el.classList.toggle('fill-f-end', f.x + f.w / 2 > 0.5);
    }
    // النص يُكتب على الصفحة مباشرة: عرض الحقل يتبع أطول سطر فيه، فلا يغطي مربع خفي ما حوله،
    // ويتسع من جهة بدايته (موضع الضغط) إلا إذا غيّر المستخدم عرضه يدويًا (fixed)
    const meter = document.createElement('canvas').getContext('2d');
    function autoWidth(f) {
        const ta = f.el?.querySelector('textarea');
        const pw = pageEls[f.page]?.el.clientWidth;
        if (!ta || !pw || f.fixed) return;
        const cs = getComputedStyle(ta);
        const px = parseFloat(cs.fontSize);
        meter.font = `${cs.fontWeight} ${cs.fontSize} ${cs.fontFamily}`;
        const widest = Math.max(...(ta.value || ta.placeholder).split('\n').map((l) => meter.measureText(l).width));
        const w = round(clamp((widest + px * 0.8) / pw, (px * 1.5) / pw, 1));
        if (Math.abs(w - f.w) < 1e-4) return;
        const k = { left: 0, center: 0.5, right: 1 }[f.align ?? (isRtl ? 'right' : 'left')];
        f.x = round(clamp(f.x + (f.w - w) * k, 0, 1 - w));
        f.w = w;
        layout(f);
    }
    // النص لا يُقص: يطول الحقل بقدر أسطره
    function fit(f) {
        autoWidth(f);
        const ta = f.el?.querySelector('textarea');
        const ph = pageEls[f.page]?.el.clientHeight;
        if (!ta || !ph) return;
        // يطول فقط حين يفيض النص فعلًا (المقارنة بالبكسل، فلا يزيد الحقل بكسلًا مع كل حرف)
        if (ta.scrollHeight > ta.clientHeight + 1) {
            f.h = round(Math.min(1 - f.y, ta.scrollHeight / ph));
            layout(f);
        }
    }

    function mount(f) {
        const p = pageEls[f.page];
        if (!p) return;
        const el = document.createElement('div');
        el.className = `fill-f fill-f-${f.type}`;
        el.tabIndex = -1;
        f.el = el;
        if (f.type === 'text' || f.type === 'date') {
            const ta = document.createElement('textarea');
            ta.value = f.value ?? '';
            ta.dir = 'auto';
            ta.rows = 1;
            ta.spellcheck = false;
            ta.placeholder = f.type === 'date' ? __('التاريخ') : (f.bind ? binds[f.bind]?.label : '');
            ta.setAttribute('aria-label', f.bind ? binds[f.bind]?.label : (f.type === 'date' ? __('التاريخ') : __('نص')));
            if (f.align) ta.style.textAlign = f.align;
            ta.readOnly = !cfg.canEdit;
            let typing = null;
            ta.addEventListener('input', () => {
                f.value = ta.value;
                fit(f);
                clearTimeout(typing);
                typing = setTimeout(() => changed(), 400);
                dirty = true;
            });
            ta.addEventListener('focus', () => select(f));
            ta.addEventListener('blur', () => setTimeout(() => {
                // حقل نص فارغ يُحذف حين يُترك، فلا تتراكم مربعات فارغة من الضغط
                if (f.type === 'text' && !String(f.value ?? '').trim() && !el.contains(document.activeElement) && fields.includes(f)) remove(f, false);
            }, 150));
            el.append(ta);
        } else if (f.type === 'check') {
            el.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l5 5L20 6.5"/></svg>';
            el.setAttribute('role', 'checkbox');
            el.setAttribute('aria-label', __('علامة'));
        } else {
            el.setAttribute('role', 'button');
            el.setAttribute('aria-label', __('توقيع'));
        }
        refresh(f);
        if (cfg.canEdit) chrome(f);
        layout(f);
        p.layer.append(el);
        // القياس بعد تحميل خط الحقل، فيأخذ عرض نصه الحقيقي
        if (f.type === 'text' || f.type === 'date') document.fonts?.load(`16px ${FONTS[f.font] ?? FONTS.cairo}`, 'aا').finally(() => fit(f));
    }
    function refresh(f) {
        if (f.type === 'check') {
            f.el.classList.toggle('fill-f-on', f.value === '1');
            f.el.setAttribute('aria-checked', String(f.value === '1'));
        } else if (f.type === 'sign') {
            f.el.querySelector('img')?.remove();
            f.el.querySelector('.fill-f-ph')?.remove();
            if (f.value) {
                const img = new Image();
                img.src = f.value;
                img.alt = '';
                f.el.prepend(img);
            } else {
                const ph = document.createElement('span');
                ph.className = 'fill-f-ph';
                ph.textContent = __('اضغط للتوقيع');
                f.el.prepend(ph);
            }
        }
    }

    // أدوات الحقل المحدد: سحب، وحجم، ومحاذاة، وحذف، ومقبض التكبير
    function chrome(f) {
        const bar = document.createElement('div');
        bar.className = 'fill-f-bar';
        const btn = (label, html, fn) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.innerHTML = html;
            b.title = label;
            b.setAttribute('aria-label', label);
            b.addEventListener('pointerdown', (e) => e.stopPropagation());
            b.addEventListener('click', (e) => { e.stopPropagation(); fn(); });
            return b;
        };
        const move = document.createElement('span');
        move.className = 'fill-f-move';
        move.title = __('اسحب للتحريك');
        move.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 3v18M3 12h18M12 3l-3 3M12 3l3 3M12 21l-3-3M12 21l3-3M3 12l3-3M3 12l3 3M21 12l-3-3M21 12l-3 3"/></svg>';
        bar.append(move);
        drag(move, f, 'move');
        if (f.bind) {
            const tag = document.createElement('span');
            tag.className = 'fill-f-tag';
            tag.textContent = binds[f.bind]?.label ?? '';
            tag.title = __('يُحدَّث من بيانات المنشأة عند التعبئة من القالب');
            bar.append(tag);
        }
        if (f.type === 'text' || f.type === 'date') {
            const al = { right: ['M4 6h16M10 12h10M4 18h16', __('محاذاة لليمين')], center: ['M4 6h16M7 12h10M4 18h16', __('توسيط')], left: ['M4 6h16M4 12h10M4 18h16', __('محاذاة لليسار')] };
            Object.entries(al).forEach(([k, [d, label]]) => bar.append(btn(label, `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="${d}"/></svg>`, () => {
                f.align = f.align === k ? null : k;
                f.el.querySelector('textarea').style.textAlign = f.align ?? '';
                changed();
            })));
        }
        if (f.type === 'sign') bar.append(btn(__('توقيع'), '✎', () => openSign(f)));
        bar.append(btn(__('نسخ للصق في صفحة أخرى'), '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4h6v3H9zM9 5.5H6a1 1 0 00-1 1V20a1 1 0 001 1h12a1 1 0 001-1V6.5a1 1 0 00-1-1h-3"/></svg>', () => copy(f)));
        bar.append(btn(__('تكرار'), '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 00-2-2H6a2 2 0 00-2 2v8a2 2 0 002 2h2"/></svg>', () => duplicate(f)));
        bar.append(btn(__('حذف'), '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>', () => remove(f)));
        f.el.append(bar);
        const grip = document.createElement('span');
        grip.className = 'fill-f-grip';
        grip.title = __('اسحب لتغيير الحجم');
        f.el.append(grip);
        drag(grip, f, 'resize');
        // العلامة والتوقيع يُسحبان من أي مكان فيهما، والضغطة بلا سحب تؤشّر أو تفتح لوحة التوقيع
        if (f.type === 'check' || f.type === 'sign') {
            drag(f.el, f, 'move', () => {
                select(f);
                if (f.type === 'check') { f.value = f.value === '1' ? '' : '1'; refresh(f); changed(); } else openSign(f);
            });
        }
    }

    // الصفحة التي تحت المؤشر (للنقل بين الصفحات)
    const pageAt = (x, y) => pageEls.find((p) => { const r = p.el.getBoundingClientRect(); return y >= r.top && y <= r.bottom && x >= r.left && x <= r.right; });
    // نقل الحقل إلى صفحة أخرى بمقاسه الحقيقي بالملم (الصفحات قد تختلف مقاساتها)
    function moveToPage(f, to) {
        const [a, b] = [pages[f.page], pages[to]];
        f.w = round(Math.min(1, (f.w * a.w) / b.w));
        f.h = round(Math.min(1, (f.h * a.h) / b.h));
        f.page = to;
        pageEls[to].layer.append(f.el);
    }

    function drag(handle, f, mode, onTap = null) {
        handle.addEventListener('pointerdown', (e) => {
            if (e.button !== 0 || (e.target.closest('.fill-f-bar') && handle === f.el)) return;
            e.preventDefault();
            e.stopPropagation();
            select(f);
            const r0 = pageEls[f.page].el.getBoundingClientRect();
            // موضع المؤشر داخل الحقل بالبكسل، فيبقى الحقل تحت الإصبع حتى لو انتقل إلى صفحة أخرى
            const grab = { x: e.clientX - (r0.left + f.x * r0.width), y: e.clientY - (r0.top + f.y * r0.height) };
            const start = { x: e.clientX, y: e.clientY, fw: f.w, fh: f.h };
            let moved = false;
            handle.setPointerCapture(e.pointerId);
            const onMove = (ev) => {
                if (!moved && Math.hypot(ev.clientX - start.x, ev.clientY - start.y) < 4) return;
                moved = true;
                if (mode === 'move') {
                    const to = pageAt(ev.clientX, ev.clientY);
                    if (to && to.index !== f.page) moveToPage(f, to.index);
                    const r = pageEls[f.page].el.getBoundingClientRect();
                    f.x = round(clamp((ev.clientX - grab.x - r.left) / r.width, 0, 1 - f.w));
                    f.y = round(clamp((ev.clientY - grab.y - r.top) / r.height, 0, 1 - f.h));
                } else {
                    const r = pageEls[f.page].el.getBoundingClientRect();
                    const dx = (ev.clientX - start.x) / r.width;
                    const dy = (ev.clientY - start.y) / r.height;
                    f.w = round(clamp(start.fw + dx, 0.01, 1 - f.x));
                    if (f.type === 'text' || f.type === 'date') f.fixed = true; // عرض اختاره المستخدم: لا يتبع النص بعدها
                    f.h = round(clamp(start.fh + dy, f.type === 'text' || f.type === 'date' ? lineFrac(f) * 0.8 : 0.005, 1 - f.y));
                    if (f.type === 'check') f.h = round(clamp((f.w * pages[f.page].w) / pages[f.page].h, 0.005, 1 - f.y)); // مربع
                }
                layout(f);
            };
            const onUp = () => {
                handle.removeEventListener('pointermove', onMove);
                handle.removeEventListener('pointerup', onUp);
                handle.removeEventListener('pointercancel', onUp);
                if (moved) changed();
                else if (onTap) onTap();
                else f.el.querySelector('textarea')?.focus();
            };
            handle.addEventListener('pointermove', onMove);
            handle.addEventListener('pointerup', onUp);
            handle.addEventListener('pointercancel', onUp);
        });
    }

    function select(f) {
        if (selected === f) return;
        selected?.el?.classList.remove('fill-f-sel');
        selected = f;
        f?.el?.classList.add('fill-f-sel');
        if (f && (f.type === 'text' || f.type === 'date')) {
            sizeValue.textContent = f.size;
            showFont(f.font ?? 'cairo');
        } else {
            if (sizeValue) sizeValue.textContent = size;
            showFont(font);
        }
    }
    // النسخ واللصق في أي صفحة (طلب حسن): الحقل بقيمته وخطه ومقاسه الحقيقي، ويبقى في الحافظة لهذا التبويب
    let clip = (() => { try { return JSON.parse(sessionStorage.getItem('fill-clip')); } catch { return null; } })();
    function copy(f, paste = true) {
        const { el, ...data } = f;
        clip = { ...data, mm: { w: pages[f.page].w, h: pages[f.page].h } };
        try { sessionStorage.setItem('fill-clip', JSON.stringify(clip)); } catch { /* تجاوز السعة */ }
        if (paste) { select(null); setTool('paste'); }
        window.toast?.(__('نُسخ الحقل، اضغط في أي صفحة للصقه'), 'success');
    }
    // cx وcy نقطة الضغط، أو null لموضع الأصل نفسه
    function pasteAt(page, cx = null, cy = null) {
        if (!clip || !pages[page]) return;
        const { mm, ...data } = clip;
        const c = { ...data, id: uid(), page };
        c.w = round(Math.min(1, (c.w * mm.w) / pages[page].w));
        c.h = round(Math.min(1, (c.h * mm.h) / pages[page].h));
        if (cx !== null) {
            const text = c.type === 'text' || c.type === 'date';
            c.x = text ? (isRtl ? cx - c.w : cx) : cx - c.w / 2;
            c.y = cy - c.h / 2;
        }
        c.x = round(clamp(c.x, 0, 1 - c.w));
        c.y = round(clamp(c.y, 0, 1 - c.h));
        fields.push(c);
        mount(c);
        select(c);
        changed();
    }
    // Ctrl+V: في الصفحة التي في وسط الشاشة، بموضع الأصل
    function pasteVisible() {
        const p = pageAt(innerWidth / 2, innerHeight / 2) ?? pageEls.find((x) => x.el.getBoundingClientRect().bottom > 0);
        if (p) pasteAt(p.index);
    }
    // نسخة من الحقل بقيمته وحجمه تحت الأصل مباشرة (أو فوقه إن لم يبقَ مكان في الصفحة)
    function duplicate(f) {
        const { el, ...data } = f;
        const c = { ...data, id: uid() };
        const gap = c.h + 0.004;
        c.y = round(f.y + gap + c.h <= 1 ? f.y + gap : Math.max(0, f.y - gap));
        fields.push(c);
        mount(c);
        select(c);
        changed();
        const ta = c.el.querySelector('textarea');
        if (ta) { ta.focus(); ta.setSelectionRange(ta.value.length, ta.value.length); }
    }
    function remove(f, snapshot = true) {
        f.el?.remove();
        fields = fields.filter((x) => x !== f);
        if (selected === f) selected = null;
        changed(snapshot);
    }

    // الضغط على الصفحة يضيف حقل الأداة المختارة في موضعه
    function bindPage(p) {
        let down = null;
        p.layer.addEventListener('pointerdown', (e) => {
            if (e.target !== p.layer) return;
            // يمنع أحداث الفأرة التابعة للمس، فلا تسحب التركيز من الحقل الجديد (التمرير يبقى بـ touch-action)
            e.preventDefault();
            down = { x: e.clientX, y: e.clientY, t: Date.now() };
        });
        p.layer.addEventListener('pointerup', (e) => {
            if (!down || e.target !== p.layer) return;
            const far = Math.hypot(e.clientX - down.x, e.clientY - down.y) > 8;
            down = null;
            if (far) return; // تمرير لا ضغطة
            const rect = p.el.getBoundingClientRect();
            add(p.index, (e.clientX - rect.left) / rect.width, (e.clientY - rect.top) / rect.height);
        });
    }
    function add(page, cx, cy) {
        if (tool === 'paste') return pasteAt(page, cx, cy);
        const s = pages[page];
        const type = tool;
        const f = { id: uid(), type, page, size, font, align: null, bind, value: '' };
        if (type === 'text' || type === 'date') {
            f.h = lineFrac(f);
            f.w = type === 'date' ? 0.2 : bind ? 0.35 : 0.3;
            f.value = bind ? binds[bind].value : type === 'date' ? today() : '';
            // بداية الحقل عند موضع الضغط بحسب اتجاه الواجهة
            f.x = isRtl ? cx - f.w : cx;
            f.y = cy - f.h / 2;
        } else if (type === 'check') {
            f.h = (size * 1.3 * PT_MM) / s.h;
            f.w = (size * 1.3 * PT_MM) / s.w;
            f.x = cx - f.w / 2;
            f.y = cy - f.h / 2;
            f.value = '1';
        } else {
            f.w = 0.25;
            f.h = (0.25 * s.w) / 3 / s.h;
            f.x = cx - f.w / 2;
            f.y = cy - f.h / 2;
        }
        f.x = round(clamp(f.x, 0, 1 - f.w));
        f.y = round(clamp(f.y, 0, 1 - f.h));
        f.w = round(f.w);
        f.h = round(f.h);
        fields.push(f);
        mount(f);
        select(f);
        if (bind) setTool('text');
        if (type === 'text' || type === 'date') {
            const ta = f.el.querySelector('textarea');
            ta.focus();
            ta.setSelectionRange(ta.value.length, ta.value.length);
            fit(f);
            if (f.value) changed();
        } else {
            changed();
            if (type === 'sign') openSign(f);
        }
    }

    // ---------- لوحة التوقيع ----------
    const dlg = document.getElementById('dlg-fill-sign');
    const pad = dlg?.querySelector('[data-sign-pad]');
    let signFor = null;
    let strokes = 0;
    function openSign(f) {
        if (!cfg.canEdit) return;
        signFor = f;
        dlg.showModal();
        const r = pad.getBoundingClientRect();
        const dpr = window.devicePixelRatio || 1;
        pad.width = r.width * dpr;
        pad.height = r.height * dpr;
        const ctx = pad.getContext('2d');
        ctx.scale(dpr, dpr);
        ctx.lineWidth = 2.4;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#0b1f4d';
        strokes = 0;
    }
    if (pad) {
        let drawing = false;
        pad.addEventListener('pointerdown', (e) => {
            drawing = true;
            pad.setPointerCapture(e.pointerId);
            const ctx = pad.getContext('2d');
            ctx.beginPath();
            ctx.moveTo(e.offsetX, e.offsetY);
        });
        pad.addEventListener('pointermove', (e) => {
            if (!drawing) return;
            const ctx = pad.getContext('2d');
            ctx.lineTo(e.offsetX, e.offsetY);
            ctx.stroke();
            strokes++;
        });
        const end = () => { drawing = false; };
        pad.addEventListener('pointerup', end);
        pad.addEventListener('pointercancel', end);
        dlg.querySelector('[data-sign-clear]').addEventListener('click', () => {
            pad.getContext('2d').clearRect(0, 0, pad.width, pad.height);
            strokes = 0;
        });
        dlg.querySelector('[data-sign-save]').addEventListener('click', () => {
            if (!signFor) return dlg.close();
            if (strokes < 2) { window.toast?.(__('وقّع داخل الإطار أولًا'), 'warning'); return; }
            signFor.value = cropped(pad);
            refresh(signFor);
            changed();
            dlg.close();
        });
        dlg.addEventListener('close', () => {
            // توقيع أُضيف ولم يُعتمد يُحذف
            if (signFor && !signFor.value && fields.includes(signFor)) remove(signFor, false);
            signFor = null;
        });
    }
    // يقص الفراغ حول التوقيع، فيملأ إطاره في المستند
    function cropped(c) {
        const ctx = c.getContext('2d');
        const { data, width, height } = ctx.getImageData(0, 0, c.width, c.height);
        let [x0, y0, x1, y1] = [width, height, 0, 0];
        for (let y = 0; y < height; y++) for (let x = 0; x < width; x++) {
            if (data[(y * width + x) * 4 + 3] > 10) { if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y; }
        }
        const pad2 = 6;
        x0 = Math.max(0, x0 - pad2); y0 = Math.max(0, y0 - pad2); x1 = Math.min(width, x1 + pad2); y1 = Math.min(height, y1 + pad2);
        const out = document.createElement('canvas');
        const scale = Math.min(1, 600 / (x1 - x0));
        out.width = Math.max(1, Math.round((x1 - x0) * scale));
        out.height = Math.max(1, Math.round((y1 - y0) * scale));
        out.getContext('2d').drawImage(c, x0, y0, x1 - x0, y1 - y0, 0, 0, out.width, out.height);
        return out.toDataURL('image/png');
    }

    // الضغط خارج الحقول يلغي التحديد
    document.addEventListener('pointerdown', (e) => { if (!e.target.closest('.fill-f, .fill-bar, dialog')) select(null); });

    // ---------- التحميل ----------
    (async () => {
        try {
            if (cfg.kind === 'pdf') {
                const pdfjs = await import('pdfjs-dist/legacy/build/pdf.mjs');
                pdfjs.GlobalWorkerOptions.workerSrc = (await import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url')).default;
                pdf = await pdfjs.getDocument({ url: cfg.file, withCredentials: true, isEvalSupported: false }).promise;
                if (cfg.raster && !cfg.rasterReady) pages = await uploadRaster();
                else if (!pages.length) {
                    pages = [];
                    for (let i = 1; i <= pdf.numPages; i++) {
                        const v = (await pdf.getPage(i)).getViewport({ scale: 1 });
                        pages.push({ w: v.width * PT_MM, h: v.height * PT_MM });
                    }
                }
            }
            buildPages();
            if (cfg.canEdit) setTool('text');
        } catch (e) {
            box.innerHTML = `<div class="py-16 text-center text-sm text-rose-600">${__('تعذّر عرض المستند. أعد تحميل الصفحة، وإن تكرر فارفع الملف مرة أخرى.')}</div>`;
            console.error(e);
        }
    })();
}
