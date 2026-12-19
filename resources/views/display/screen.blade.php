<!DOCTYPE html>
@php($en = $screen->lang === 'en')
<html lang="{{ $en ? 'en' : 'ar' }}" dir="{{ $en ? 'ltr' : 'rtl' }}" class="{{ $screen->theme === 'dark' ? 'dark' : '' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <title>{{ $title }} · {{ $screen->name }}</title>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @if ($brandCss)<style>{!! $brandCss !!}</style>@endif
    <style>
        html, body { margin: 0; height: 100%; overflow: hidden; background: #000; }
        body.idle { cursor: none; }
        #stage { position: fixed; top: 0; left: 0; overflow: hidden; transform-origin: top left; font-size: var(--u); display: flex; flex-direction: column; }
        #stage { background: #fff; color: #0f172a; --muted: #64748b; --line: #e2e8f0; --card: #f8fafc; }
        .dark #stage { background: #09090b; color: #fafafa; --muted: #a1a1aa; --line: #27272a; --card: #18181b; }
        .ds-head { display: flex; align-items: center; gap: 1.6em; padding: 1.6em 3em; border-bottom: .1em solid var(--line); }
        .ds-head img { height: 5.5em; width: auto; max-width: 22em; object-fit: contain; }
        .ds-brand { font-weight: 800; font-size: 3em; line-height: 1.1; }
        .ds-branch { color: var(--muted); font-size: 1.8em; }
        .ds-clock { margin-inline-start: auto; font-size: 3em; font-weight: 700; font-variant-numeric: tabular-nums; }
        .ds-main { position: relative; flex: 1; min-height: 0; }
        .ds-slide { position: absolute; inset: 0; opacity: 0; transition: opacity .8s ease; display: flex; flex-direction: column; overflow: hidden; }
        .ds-slide.on { opacity: 1; }
        .ds-media { width: 100%; height: 100%; background: #000; }
        .ds-pad { padding: 3.5em 4em; flex: 1; min-height: 0; display: flex; flex-direction: column; }
        .ds-title { font-size: 6em; font-weight: 900; line-height: 1.1; margin: 0; }
        .ds-sub { font-size: 2.6em; color: var(--muted); margin-top: .3em; }
        .ds-en { display: block; font-size: .55em; font-weight: 600; color: var(--muted); direction: ltr; }
        .ds-badge { display: inline-block; padding: .25em .8em; border-radius: 99em; background: var(--color-brand-600); color: var(--color-on-brand); font-weight: 800; }
        .ds-grid { display: grid; gap: 2.4em; margin-top: 3em; flex: 1; min-height: 0; align-content: start; }
        .ds-grid.tall { grid-auto-rows: minmax(0, 1fr); align-content: stretch; }
        .ds-card.flat .ds-price { font-size: 4.4em; }
        .nm, .ds-title, .ds-brand, .ds-text h1, .ds-text p, .ds-badge { unicode-bidi: plaintext; }
        html[dir=rtl] .ds-title { text-align: right; } html[dir=ltr] .ds-title { text-align: left; }
        .ds-card { background: var(--card); border: .1em solid var(--line); border-radius: 2em; padding: 1.8em; display: flex; flex-direction: column; min-height: 0; overflow: hidden; }
        .ds-card .img { flex: 1; min-height: 0; border-radius: 1.4em; background: rgb(127 127 127 / .12) center / contain no-repeat; }
        .ds-card .nm { font-size: 2.6em; font-weight: 800; margin-top: .5em; line-height: 1.2; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
        .ds-price { font-weight: 900; font-variant-numeric: tabular-nums; direction: ltr; unicode-bidi: isolate; white-space: nowrap; }
        .ds-was { color: var(--muted); text-decoration: line-through; font-weight: 600; font-size: .6em; margin-inline-end: .4em; }
        .ds-card .ds-price { font-size: 3.6em; margin-top: .2em; }
        .ds-list { columns: var(--cols, 1); column-gap: 5em; margin-top: 2.6em; flex: 1; min-height: 0; }
        .ds-row { display: flex; align-items: baseline; gap: 1em; break-inside: avoid; padding: .9em 0; border-bottom: .1em dashed var(--line); font-size: 3em; }
        .ds-row .nm { font-weight: 700; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ds-row .nm .ds-en { white-space: nowrap; }
        .ds-row .ds-price { margin-inline-start: auto; }
        .ds-out { color: #e11d48; font-weight: 800; font-size: .7em; }
        .is-out { opacity: .5; }
        .ds-text { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 5em; background: var(--color-brand-600); color: var(--color-on-brand); }
        .ds-text h1 { font-size: 10em; font-weight: 900; line-height: 1.1; margin: 0; }
        .ds-text p { font-size: 4.4em; margin: .5em 0 0; white-space: pre-line; opacity: .9; }
        .ds-text .ds-en { color: inherit; opacity: .75; }
        .ds-pages { position: absolute; bottom: 1.6em; inset-inline: 0; display: flex; justify-content: center; gap: .8em; }
        .ds-pages i { width: 1.2em; height: 1.2em; border-radius: 99em; background: var(--line); }
        .ds-pages i.on { background: currentColor; }
        .ds-idle { flex: 1; display: grid; place-items: center; text-align: center; font-size: 4em; color: var(--muted); }
        .ds-net { position: absolute; bottom: 1.2em; inset-inline-end: 1.2em; width: 1.4em; height: 1.4em; border-radius: 99em; background: #f59e0b; box-shadow: 0 0 0 .3em rgb(0 0 0 / .35); display: none; z-index: 5; }
        .offline .ds-net { display: block; }
        .ds-tip { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); z-index: 6; padding: 1.2em 2.4em; border-radius: 1.4em; background: rgb(0 0 0 / .78); color: #fff; font-size: 2.6em; font-weight: 700; transition: opacity .5s; pointer-events: none; }
        .ds-stopped { position: absolute; inset: 0; z-index: 7; display: grid; place-items: center; text-align: center; background: inherit; font-size: 3.4em; padding: 2em; }
    </style>
</head>
{{-- شاشة العرض الإعلانية (TAS-3379): تتبدّل الشرائح وحدها، والبيانات تتحدث كل 30 ثانية من /data، وآخر نسخة محفوظة في الجهاز
     (localStorage للبيانات، وعامل الخدمة للصفحة والصور والفيديو) فتستمر في العرض دون إنترنت. ضغطة واحدة تملأ الشاشة --}}
<body>
<div id="stage">
    <div class="ds-main" id="slides"></div>
    <span class="ds-net" title="offline"></span>
</div>
<script>
(() => {
    const TOKEN = @js($screen->token), PREVIEW = {{ request()->boolean('preview') ? 'true' : 'false' }};
    const DATA_URL = @js(route('display.data', $screen->token)) + (PREVIEW ? '?preview=1' : '');
    const KEY = 'lfeen.display.' + TOKEN, CACHE = 'lfeen-display-v1';
    const T = {
        ar: {out: 'نفد', until: 'حتى :d', tap: 'اضغط لملء الشاشة', stopped: 'توقف رابط هذه الشاشة. افتح الرابط الجديد من «الإعدادات ← شاشات العرض».', empty: 'لا شرائح للعرض بعد'},
        en: {out: 'Sold out', until: 'Until :d', tap: 'Tap for full screen', stopped: 'This screen link has stopped. Open the new link from Settings → Display screens.', empty: 'Nothing to show yet'},
    };
    const stage = document.getElementById('stage'), box = document.getElementById('slides');
    let feed = {!! json_encode($feed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) !!};
    let pending = null, frames = [], pos = -1, timer = null, current = null, started = Date.now();

    // آخر نسخة محفوظة أحدث من الصفحة المخزنة؟ (صفحة من عامل الخدمة دون إنترنت)
    try { const saved = JSON.parse(localStorage.getItem(KEY) || 'null'); if (saved && saved.at > {{ now()->getTimestampMs() }}) feed = saved.feed; } catch (e) {}
    const save = (f) => { try { localStorage.setItem(KEY, JSON.stringify({at: Date.now(), feed: f})); } catch (e) {} };
    save(feed);

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const lang = () => feed.screen.lang, L = () => T[lang() === 'en' ? 'en' : 'ar'];
    // الاسم حسب لغة الشاشة: both = العربي وتحته الإنجليزي
    const nm = (ar, en) => lang() === 'en' ? esc(en || ar) : esc(ar) + (lang() === 'both' && en && en !== ar ? `<span class="ds-en">${esc(en)}</span>` : '');
    const money = (v) => Number(v).toLocaleString('en-US', {minimumFractionDigits: Number(v) % 1 ? 2 : 0, maximumFractionDigits: 2});
    const price = (i) => `<span class="ds-price">${i.was != null ? `<span class="ds-was">${money(i.was)}</span>` : ''}${money(i.price)} <span class="sar">&#x20C1;</span></span>`;
    // صورة الصنف إن وُجدت؛ وبلاها تصغر البطاقة ويكبر السعر
    const img = (i) => i.image ? `<div class="img" style="background-image:url('${esc(i.image)}')"></div>` : '';
    const portrait = () => feed.screen.orientation === 'portrait';

    // ===== المقاس والتدوير: العمودي على تلفزيون أفقي تدور الصفحة وحدها =====
    function layout() {
        const vw = innerWidth, vh = innerHeight, rotate = !PREVIEW && portrait() !== (vh > vw);
        const w = rotate ? vh : vw, h = rotate ? vw : vh;
        Object.assign(stage.style, {width: w + 'px', height: h + 'px', transform: rotate ? `translateX(${vw}px) rotate(90deg)` : 'none'});
        stage.style.setProperty('--u', (Math.min(w, h) / 100 * (portrait() ? 0.95 : 1)).toFixed(3) + 'px');
    }
    addEventListener('resize', layout);

    // ===== الشريط العلوي =====
    function header() {
        stage.querySelector('.ds-head')?.remove();
        if (!feed.screen.header) return;
        const b = feed.brand, h = document.createElement('header');
        h.className = 'ds-head';
        h.innerHTML = (b.logo ? `<img src="${esc(b.logo)}" alt="">` : '') + `<div><div class="ds-brand">${nm(b.name, b.name_en)}</div><div class="ds-branch">${esc(b.branch)}</div></div><div class="ds-clock"></div>`;
        stage.prepend(h);
        tick();
    }
    function tick() { const c = stage.querySelector('.ds-clock'); if (c) c.textContent = new Date().toLocaleTimeString('en-GB', {hour: '2-digit', minute: '2-digit'}); }
    setInterval(tick, 15000);

    // ===== الشرائح إلى إطارات: قائمة الأسعار الطويلة صفحات =====
    function build() {
        frames = [];
        for (const s of feed.slides) {
            if (s.type === 'category') {
                const pages = Math.ceil(s.items.length / s.per_page);
                for (let p = 0; p < pages; p++) frames.push({s, page: p, pages});
            } else frames.push({s, page: 0, pages: 1});
        }
    }

    function html(f) {
        const s = f.s, t = L();
        if (s.type === 'media') {
            return s.kind === 'video'
                ? `<video class="ds-media" src="${esc(s.url)}" muted autoplay playsinline style="object-fit:${s.fit}"></video>`
                : `<img class="ds-media" src="${esc(s.url)}" alt="" style="object-fit:${s.fit}">`;
        }
        if (s.type === 'text') {
            const style = s.bg ? ` style="background:${esc(s.bg)};color:${esc(s.fg)}"` : '';
            return `<div class="ds-text"${style}>${s.title || s.title_en ? `<h1>${nm(s.title || s.title_en, s.title_en)}</h1>` : ''}${s.body || s.body_en ? `<p>${nm(s.body || s.body_en, s.body_en)}</p>` : ''}</div>`;
        }
        if (s.type === 'promotion') {
            const sum = lang() === 'en' ? esc(s.summary.en) : esc(s.summary.ar) + (lang() === 'both' ? `<span class="ds-en">${esc(s.summary.en)}</span>` : '');
            const cols = portrait() ? 2 : Math.min(3, Math.max(1, s.items.length));
            const items = s.items.map((i) => `<div class="ds-card${i.image ? '' : ' flat'}">${img(i)}<div class="nm">${nm(i.name, i.name_en)}</div>${price(i)}</div>`).join('');
            return `<div class="ds-pad"><div><span class="ds-badge" style="font-size:2.4em">${sum}</span></div><h1 class="ds-title" style="margin-top:.35em">${esc(s.name)}</h1>`
                + (s.ends ? `<div class="ds-sub">${esc(t.until.replace(':d', s.ends))}</div>` : '')
                + (items ? `<div class="ds-grid${s.items.some((i) => i.image) ? ' tall' : ''}" style="grid-template-columns:repeat(${cols},minmax(0,1fr))">${items}</div>` : '') + '</div>';
        }
        // category
        const list = s.items.slice(f.page * s.per_page, (f.page + 1) * s.per_page);
        const out = (i) => i.out ? ` <span class="ds-out">${t.out}</span>` : '';
        let body;
        if (s.layout === 'grid') {
            const cols = portrait() ? 2 : Math.min(4, Math.ceil(s.per_page / 2));
            body = `<div class="ds-grid${list.some((i) => i.image) ? ' tall' : ''}" style="grid-template-columns:repeat(${cols},minmax(0,1fr))">` + list.map((i) => `<div class="ds-card${i.out ? ' is-out' : ''}${i.image ? '' : ' flat'}">${img(i)}<div class="nm">${nm(i.name, i.name_en)}</div><div>${price(i)}${out(i)}</div></div>`).join('') + '</div>';
        } else {
            body = `<div class="ds-list" style="--cols:${portrait() || s.per_page <= 6 ? 1 : 2}">` + list.map((i) => `<div class="ds-row${i.out ? ' is-out' : ''}"><span class="nm">${nm(i.name, i.name_en)}</span>${out(i)}${price(i)}</div>`).join('') + '</div>';
        }
        const dots = f.pages > 1 ? '<div class="ds-pages">' + Array.from({length: f.pages}, (_, k) => `<i class="${k === f.page ? 'on' : ''}"></i>`).join('') + '</div>' : '';
        return `<div class="ds-pad"><h1 class="ds-title">${nm(s.name, s.name_en)}</h1>${body}</div>${dots}`;
    }

    // ===== التبديل =====
    function next() {
        clearTimeout(timer);
        if (pending) { // بيانات جديدة: تُطبّق بين شريحتين، ويبقى الموضع عند الشريحة نفسها إن بقيت
            const id = frames[pos]?.s.id;
            const relayout = pending.screen.orientation !== feed.screen.orientation || pending.screen.header !== feed.screen.header || pending.brand.logo !== feed.brand.logo || pending.brand.name !== feed.brand.name;
            feed = pending; pending = null; build();
            pos = Math.max(-1, frames.findIndex((f) => f.s.id === id && f.page === 0));
            if (relayout) { layout(); header(); }
            document.documentElement.classList.toggle('dark', feed.screen.theme === 'dark');
        }
        // إعادة تحميل يومية تقريبًا (عند الاتصال) تنظّف الذاكرة وتأخذ أحدث نسخة من الصفحة
        if (!PREVIEW && navigator.onLine && Date.now() - started > 12 * 3600e3) { location.reload(); return; }
        if (!frames.length) { show(`<div class="ds-idle">${esc(L().empty)}</div>`); timer = setTimeout(next, 10000); return; }
        pos = (pos + 1) % frames.length;
        const f = frames[pos], el = show(html(f));
        const video = el.querySelector('video');
        if (video) {
            // الفيديو حتى نهايته، والخطأ أو التوقف ينتقل بعد مدة الشريحة
            video.addEventListener('ended', next, {once: true});
            video.addEventListener('error', () => { timer = setTimeout(next, f.s.seconds * 1000); }, {once: true});
            video.play().catch(() => {});
            timer = setTimeout(next, Math.max(f.s.seconds, 300) * 1000);
        } else {
            timer = setTimeout(next, f.s.seconds * 1000);
        }
    }
    function show(markup) {
        const el = document.createElement('div');
        el.className = 'ds-slide';
        el.innerHTML = markup;
        box.append(el);
        requestAnimationFrame(() => requestAnimationFrame(() => el.classList.add('on')));
        const old = current; current = el;
        if (old) { old.classList.remove('on'); setTimeout(() => old.remove(), 900); }
        return el;
    }

    // ===== التحديث الدوري والنسخة المحفوظة =====
    async function refresh() {
        try {
            const r = await fetch(DATA_URL, {cache: 'no-store', headers: {Accept: 'application/json'}});
            if (r.status === 410) return stop();
            if (!r.ok) throw new Error(r.status);
            const f = await r.json();
            document.body.classList.toggle('offline', r.headers.get('X-Display-Offline') === '1');
            if (f.v !== (pending || feed).v) { pending = f; save(f); precache(f); if (!frames.length) next(); }
        } catch (e) {
            document.body.classList.add('offline'); // تستمر من آخر نسخة
        }
    }
    function urls(f) {
        const out = [f.brand.logo];
        for (const s of f.slides) { out.push(s.url); (s.items || []).forEach((i) => out.push(i.image)); }
        return out.filter(Boolean);
    }
    async function precache(f) {
        if (PREVIEW || !('caches' in window)) return;
        try {
            const c = await caches.open(CACHE), want = new Set(urls(f).map((u) => new URL(u, location.href).href));
            for (const u of want) if (!(await c.match(u))) await c.add(u).catch(() => {});
            for (const req of await c.keys()) if (/\/media\//.test(req.url) && !want.has(req.url)) await c.delete(req);
        } catch (e) {}
    }
    function stop() {
        clearTimeout(timer);
        localStorage.removeItem(KEY);
        if ('caches' in window) caches.delete(CACHE);
        navigator.serviceWorker?.getRegistration(location.pathname).then((r) => r?.unregister());
        const d = document.createElement('div'); d.className = 'ds-stopped'; d.textContent = L().stopped; stage.append(d);
    }

    // ===== ملء الشاشة، وإبقاء الشاشة مضاءة، وإخفاء المؤشر =====
    function fullscreen() {
        const el = document.documentElement;
        if (!document.fullscreenElement && el.requestFullscreen) el.requestFullscreen().catch(() => {});
        document.querySelector('.ds-tip')?.remove();
    }
    if (!PREVIEW) {
        addEventListener('click', fullscreen);
        addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === 'f') fullscreen(); });
        if (!document.fullscreenElement && document.fullscreenEnabled) {
            const tip = document.createElement('div'); tip.className = 'ds-tip'; tip.textContent = L().tap; stage.append(tip);
            setTimeout(() => { tip.style.opacity = 0; setTimeout(() => tip.remove(), 600); }, 6000);
        }
        let idle; const wake = () => { document.body.classList.remove('idle'); clearTimeout(idle); idle = setTimeout(() => document.body.classList.add('idle'), 3000); };
        addEventListener('mousemove', wake); wake();
        let lock = null; const keep = async () => { try { if (document.visibilityState === 'visible' && navigator.wakeLock) lock = await navigator.wakeLock.request('screen'); } catch (e) {} };
        document.addEventListener('visibilitychange', keep); keep();
        if ('serviceWorker' in navigator) navigator.serviceWorker.register(@js(route('display.worker', $screen->token)), {scope: location.pathname}).catch(() => {});
    }

    layout(); header(); build(); next(); precache(feed);
    setInterval(refresh, (feed.refresh || 30) * 1000);
    addEventListener('online', refresh);
})();
</script>
</body>
</html>
