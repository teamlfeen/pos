{{-- قسم واحد من أقسام الصفحات (TAS-2837): في صفحات المتجر، وفي صفحاته الأخرى من المحرر المرئي (TAS-3757).
     المدخلات: $b القسم بعد التطبيع والتجهيز، و$h وسم العنوان (h2 افتراضيًا)، و$preview لتنبيهات الأقسام الناقصة --}}
@php
    $B = \App\Services\StorePageBlocks::class;
    $t = fn (array $b, string $k) => $B::t($b, $k);
    $base = rtrim(\App\Support\StoreDomain::route('store.show', [$store->slug]), '/');
    // الروابط الداخلية تُكتب نسبية للمتجر (/products) فتعمل على نطاقه أو على /s/{slug}
    $href = fn (?string $l) => $l === null ? null : (str_starts_with($l, '/') ? $base.($l === '/' ? '' : $l) : $l);
    $external = fn (?string $l) => $l && str_starts_with($l, 'http') && ! str_starts_with($l, $base);
    $pads = ['sm' => 'px-4 py-5 sm:px-6', 'md' => 'px-5 py-8 sm:px-8 sm:py-10', 'lg' => 'px-5 py-12 sm:px-10 sm:py-16'];
    $heights = ['sm' => 'min-h-48', 'md' => 'min-h-72 sm:min-h-80', 'lg' => 'min-h-96 sm:min-h-[28rem]'];
    $aligns = ['start' => 'text-start', 'center' => 'text-center', 'end' => 'text-end'];
    // أعمدة الشبكة بحسب عدد العناصر (أسماء كاملة كي يجدها Tailwind)
    $lgCols = [1 => 'lg:grid-cols-1', 2 => 'lg:grid-cols-2', 3 => 'lg:grid-cols-3', 4 => 'lg:grid-cols-4', 5 => 'lg:grid-cols-5', 6 => 'lg:grid-cols-6'];
    $smCols = [2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-3', 4 => 'sm:grid-cols-4'];
    $bgs = ['' => '', 'soft' => 'bg-slate-100 dark:bg-slate-800/60', 'dark' => 'bg-slate-900 text-white dark:bg-black', 'brand' => 'bg-brand-600 text-on-brand', 'accent' => 'bg-accent-600 text-on-accent', 'custom' => ''];
    $money = fn ($v) => number_format((float) $v, 2);
    $star = '<svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L10 14.8l-5.2 2.8 1-5.8L1.5 7.7l5.9-.8z"/></svg>';
@endphp
@once
<style>
    .pg-rich h1, .pg-rich h2 { font-size: 1.35rem; font-weight: 700; margin: 1.2em 0 .5em }
    .pg-rich h3, .pg-rich h4 { font-size: 1.1rem; font-weight: 700; margin: 1em 0 .4em }
    .pg-rich p { margin: .7em 0 } .pg-rich ul, .pg-rich ol { margin: .7em 0; padding-inline-start: 1.4em }
    .pg-rich ul { list-style: disc } .pg-rich ol { list-style: decimal } .pg-rich li { margin: .25em 0 }
    .pg-rich a { text-decoration: underline } .pg-rich strong { font-weight: 700 } .pg-rich > :first-child { margin-top: 0 }
    .pg-rich blockquote { border-inline-start: 3px solid currentColor; padding-inline-start: 1em; opacity: .85 }
    /* المشهد بالتمرير (TAS-4253): المراحل في خلية واحدة تتبادل الظهور، وبلا حركة تظهر كلها تحت بعضها */
    .scene-step { grid-area: 1 / 1; opacity: 0; transform: translateY(1.25rem); transition: opacity .6s ease, transform .6s ease; pointer-events: none }
    .scene-step[data-on] { opacity: 1; transform: none; pointer-events: auto }
    .scene-cta { opacity: 0; transform: translateY(.75rem); transition: opacity .5s ease, transform .5s ease; pointer-events: none }
    .scene-cta[data-on] { opacity: 1; transform: none; pointer-events: auto }
    [data-scene].is-static { height: auto !important }
    [data-scene].is-static [data-scene-stage] { position: relative; min-height: var(--scene-h, 100svh); height: auto !important }
    [data-scene].is-static [data-scene-steps] { gap: 1.5rem }
    /* المشهد الأفقي (TAS-4279): المرحلة القادمة تدخل من جانب والسابقة تخرج من الآخر حسب اتجاه اللغة، ومعها بطاقاتها وكلماتها */
    [data-dir=h] { --sd: 1 } [dir=rtl] [data-dir=h] { --sd: -1 }
    [data-dir=h] .scene-step { transform: translateX(calc(var(--sd) * 45%)); transition: opacity .7s ease, transform .85s cubic-bezier(.2, .8, .2, 1) }
    [data-dir=h] .scene-step[data-past] { transform: translateX(calc(var(--sd) * -45%)) }
    [data-dir=h] .scene-step[data-on] { transform: none }
    [data-dir=h] .sw > span { transform: translateX(calc(var(--sd) * 1.5em)); opacity: 0; transition: transform .8s cubic-bezier(.2, .75, .2, 1) calc(var(--i) * 60ms), opacity .6s ease calc(var(--i) * 60ms) }
    [data-dir=h] .scene-step[data-on] .sw > span { transform: none; opacity: 1 }
    [data-dir=h] .scene-sub { transform: translateX(calc(var(--sd) * 2rem)) }
    [data-dir=h] .scene-step[data-on] .scene-sub { transform: none }
    [data-dir=h] .scene-prod, [dir=rtl] [data-dir=h] .scene-prod { transform: translateX(calc(var(--sd) * 115%)) rotate(calc(var(--sd) * 4deg)); transition: opacity .6s ease, transform .85s cubic-bezier(.2, .8, .2, 1) }
    [data-dir=h] .scene-prod[data-past], [dir=rtl] [data-dir=h] .scene-prod[data-past] { transform: translateX(calc(var(--sd) * -115%)) rotate(calc(var(--sd) * -4deg)) }
    [data-dir=h] .scene-prod[data-on], [dir=rtl] [data-dir=h] .scene-prod[data-on] { transform: none }
    [data-dir=h] .scene-dot { transition: width .35s ease, background .35s ease } [data-dir=h] .scene-dot[data-on] { height: 6px; width: 26px }
    [data-scene].is-static .scene-step, [data-scene].is-static .scene-cta { grid-area: auto; opacity: 1; transform: none; pointer-events: auto }
    [data-scene].is-static [data-scene-hint] { display: none }
    /* المشهد بعرض الشاشة كاملًا (TAS-4256): --vw عرض الصفحة بلا شريط التمرير */
    .scene-bleed { width: var(--vw, 100vw); max-width: none; margin-inline: calc(50% - var(--vw, 100vw) / 2) }
    .sw { display: inline-block; overflow: hidden; vertical-align: bottom; padding-bottom: .12em; margin-bottom: -.12em }
    .sw > span { display: inline-block; transform: translateY(110%); transition: transform .8s cubic-bezier(.2, .75, .2, 1) calc(var(--i) * 70ms) }
    .scene-step[data-on] .sw > span { transform: none }
    .scene-sub { opacity: 0; transform: translateY(.75rem); transition: opacity .6s ease .3s, transform .6s ease .3s }
    .scene-step[data-on] .scene-sub { opacity: .9; transform: none }
    .scene-vignette { background: radial-gradient(ellipse at center, transparent 55%, rgba(0, 0, 0, .45) 100%) }
    .scene-ticker { font-size: clamp(5rem, 16vw, 15rem); color: rgba(255, 255, 255, .09); mix-blend-mode: screen }
    .scene-ticker > span { padding-inline: .25em } .scene-star { color: rgba(255, 255, 255, .22); font-size: .4em; vertical-align: middle }
    .scene-dot { width: 6px; height: 6px; border-radius: 9999px; background: rgba(255, 255, 255, .35); transition: height .35s ease, background .35s ease }
    .scene-dot[data-on] { height: 26px; background: #fff }
    /* بطاقات المراحل في خلية واحدة: في الجوال تستقر أسفلها فوق شريط التنقل (ولو كانت بطاقات مرحلة أخرى أطول)، وعلى الجانب في المنتصف */
    .scene-prods { display: grid; align-items: end } @media (min-width: 640px) { .scene-prods { align-items: center } } .scene-prod { grid-area: 1 / 1; opacity: 0; transform: translateX(2.5rem) rotate(4deg) scale(.94); transition: opacity .55s ease, transform .7s cubic-bezier(.2, .75, .2, 1); pointer-events: none }
    [dir=rtl] .scene-prod { transform: translateX(-2.5rem) rotate(-4deg) scale(.94) }
    .scene-prod[data-on], [dir=rtl] .scene-prod[data-on] { opacity: 1; transform: none; pointer-events: auto }
    .scene-prod[data-on] .scene-prod-in { animation: scene-bob 6s ease-in-out infinite }
    /* بطاقات المرحلة المائلة (طلب حسن #13): تتداخل قليلًا كأوراق في اليد، وتدخل بالتتابع، والمرور يعدّل البطاقة ويرفعها */
    .scene-fan-card { margin-inline: -.45rem; transform: translateY(var(--y)) rotate(var(--r)); transform-origin: 50% 120%; transition: transform .35s cubic-bezier(.2, .8, .2, 1), box-shadow .35s ease; position: relative }
    [dir=rtl] .scene-fan-card { transform: translateY(var(--y)) rotate(calc(var(--r) * -1)) }
    .scene-fan-card:hover, .scene-fan-card:focus-within, [dir=rtl] .scene-fan-card:hover, [dir=rtl] .scene-fan-card:focus-within { z-index: 3; transform: translateY(-10px) rotate(0) }
    .scene-prod[data-on] .scene-fan-card { animation: scene-fan-in .7s cubic-bezier(.2, .8, .2, 1) backwards var(--d) }
    @keyframes scene-fan-in { from { opacity: 0; transform: translateY(2.5rem) rotate(0) } }
    [data-scene].is-static .scene-fan-card { animation: none }
    @keyframes scene-bob { 0%, 100% { transform: translateY(0) } 50% { transform: translateY(-8px) } }
    [data-scene].is-static .scene-prods { position: relative; inset: auto; transform: none; width: auto; margin: 0 1.5rem 1.5rem; grid-template-columns: repeat(auto-fill, minmax(14rem, 1fr)); gap: 1rem }
    [data-scene].is-static .scene-prod { grid-area: auto; opacity: 1; transform: none; pointer-events: auto }
    [data-scene].is-static .sw > span, [data-scene].is-static .scene-sub { transform: none; opacity: 1; transition: none }
    [data-scene].is-static [data-scene-stage] { flex-direction: column }
    /* الصورة التفاعلية (TAS-4256): النقطة نبضة، والبطاقة تفتح بجانبها نحو داخل الصورة، وفي الجوال أسفل الصورة بعرضها */
    .hs-dot { position: absolute; z-index: 2; display: grid; place-items: center; width: 2.25rem; height: 2.25rem; margin: -1.125rem 0 0 -1.125rem; border-radius: 9999px; background: #fff; color: #0f172a; box-shadow: 0 0 0 2px rgba(15, 23, 42, .55), 0 6px 18px rgba(0, 0, 0, .25); transition: transform .25s ease, background .25s ease, color .25s ease }
    .hs-dot::before { content: ''; position: absolute; inset: -6px; border-radius: inherit; border: 2px solid #fff; opacity: 0; animation: hs-pulse 2.2s ease-out infinite }
    .hs-dot svg { transition: transform .3s ease } .hs-dot:hover, .hs-dot[aria-expanded=true], .hs-dot[data-lit] { transform: scale(1.12); background: #0f172a; color: #fff; box-shadow: 0 0 0 2px #fff, 0 6px 18px rgba(0, 0, 0, .3) }
    .hs-dot[aria-expanded=true] svg { transform: rotate(45deg) } .hs-dot:focus-visible { outline: 3px solid #fff; outline-offset: 3px }
    @keyframes hs-pulse { 0% { transform: scale(.7); opacity: .9 } 100% { transform: scale(1.6); opacity: 0 } }
    .hs-card { position: absolute; z-index: 3; width: min(17rem, calc(100% - 1rem)); opacity: 0; visibility: hidden; transform: translateY(.4rem) scale(.98); transition: opacity .2s ease, transform .2s ease, visibility 0s linear .2s; pointer-events: none }
    .hs-card[data-open] { opacity: 1; visibility: visible; transform: none; transition-delay: 0s; pointer-events: auto }
    .hs-card[data-h=l] { left: clamp(.5rem, calc(var(--x) - 1.25rem), calc(100% - min(17rem, calc(100% - 1rem)) - .5rem)) }
    .hs-card[data-h=r] { right: clamp(.5rem, calc(100% - var(--x) - 1.25rem), calc(100% - min(17rem, calc(100% - 1rem)) - .5rem)) }
    .hs-card[data-v=t] { top: calc(var(--y) + 1.6rem) } .hs-card[data-v=b] { bottom: calc(100% - var(--y) + 1.6rem) }
    @media (max-width: 639px) { .hs-card { left: .5rem !important; right: .5rem !important; top: auto !important; bottom: .5rem !important; width: auto } }
    @media (prefers-reduced-motion: reduce) { .hs-dot::before { animation: none } .hs-card, .hs-dot, .hs-dot svg { transition: none } }
</style>
<script>
    // المشهد بالتمرير (TAS-4253): تحميل تدريجي للإطارات (الأول والأخير ثم الأوسط فالأدق)، ورسم أقرب إطار محمّل بحركة ناعمة نحو موضع التمرير
    window.storeScenes ??= (() => {
        const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches, scenes = [];
        const order = (n) => { const out = [0, n - 1], seen = new Set(out); for (let step = 2 ** Math.ceil(Math.log2(n)); step >= 1; step /= 2) for (let i = 0; i < n; i += step) if (! seen.has(i)) { seen.add(i); out.push(i); } return out; };
        // أعلى المشهد تحت رأس المتجر الملتصق، وأسفله فوق شريط التنقل السفلي في الجوال، فيبقى المشهد كله ظاهرًا
        const top = () => { const h = document.querySelector('[data-store-header]'); if (! h || getComputedStyle(h).position !== 'sticky' || ! h.offsetHeight) return 0; return Math.max(0, Math.round(h.getBoundingClientRect().bottom)); };
        // شريط التنقل السفلي: الملاصق بالحافة يقتطع من المشهد، والعائم (عائم وزجاجي وكبسولة) يطفو فوقه فيظهر المشهد خلفه وحوله،
        // وما في أسفل المشهد (البطاقات والتقدم والتلميح) يرتفع فوقه بـ --scene-under (طلب حسن، chat:59859)
        const navOver = () => { const n = document.querySelector('[data-bnav]'); if (! n || ! n.offsetHeight || ! ['fixed', 'sticky'].includes(getComputedStyle(n).position)) return 0; return Math.max(0, Math.min(n.offsetHeight, Math.round(innerHeight - n.getBoundingClientRect().top))); };
        const navFloats = () => ['floating', 'glass', 'island'].includes(document.querySelector('[data-bnav]')?.dataset.bnavStyle);
        const bottom = () => navFloats() ? 0 : navOver();
        const under = () => navFloats() ? navOver() : 0;
        function init(el) {
            // الفيديو العمودي للجوال إن رفعه التاجر، والشاشة عمودية
            const cfg = JSON.parse(el.dataset.scene), $ = (s) => el.querySelector(s);
            if (cfg.mobile && matchMedia('(max-aspect-ratio: 4/5)').matches) { cfg.frames = cfg.mobile; const p = $('[data-scene-poster]'); if (p) p.src = cfg.frames[0]; }
            const n = cfg.frames.length;
            const stage = $('[data-scene-stage]'), canvas = $('[data-scene-canvas]'), ctx = canvas.getContext('2d'), poster = $('[data-scene-poster]');
            const steps = [...el.querySelectorAll('[data-scene-step]')], cta = $('[data-scene-cta]'), bar = $('[data-scene-bar]'), hint = $('[data-scene-hint]'), load = $('[data-scene-load]');
            const media = $('[data-scene-media]'), ticker = $('[data-scene-ticker]'), num = $('[data-scene-num]'), dots = [...el.querySelectorAll('[data-scene-dot]')], prods = [...el.querySelectorAll('[data-scene-prod]')];
            const rtl = getComputedStyle(el).direction === 'rtl', horiz = el.dataset.dir === 'h';
            // الأفقي: السحب الجانبي باللمس أو بلوحة اللمس يتقدم بالمشهد كما يفعل التمرير (نحو المرحلة القادمة من جهة دخولها)
            if (horiz && ! reduce) {
                let tx = null, ty = 0;
                stage.addEventListener('touchstart', e => { tx = e.touches[0].clientX; ty = e.touches[0].clientY; }, { passive: true });
                stage.addEventListener('touchmove', e => {
                    if (tx === null) return;
                    const x = e.touches[0].clientX, y = e.touches[0].clientY, dx = x - tx;
                    if (Math.abs(dx) > 6 && Math.abs(dx) > Math.abs(y - ty)) { scrollBy(0, (rtl ? dx : -dx) * 2.2); tx = x; ty = y; }
                }, { passive: true });
                stage.addEventListener('touchend', () => tx = null, { passive: true });
                stage.addEventListener('wheel', e => { if (Math.abs(e.deltaX) > Math.abs(e.deltaY)) { e.preventDefault(); scrollBy(0, rtl ? -e.deltaX : e.deltaX); } }, { passive: false });
            }
            // من 2 إلى 12 صورة = صور المراحل بدقتها الأصلية (طلب حسن #14): تُرسم حيّة على canvas بتقريب هادئ وذوبان بينها،
            // فتبقى واضحة على أي شاشة، والأولى تظهر كاملة بلا تقريب حتى يبدأ التمرير. وأكثر منها = إطارات متتابعة (فيديو)
            const photos = n >= 2 && n <= 12;
            const imgs = new Array(n);
            let loaded = 0, cur = 0, drawn = -1, raf = 0, active = -1, ctaOn = false;
            const S = { el, size, kick };
            // التحميل: 6 طلبات معًا بالترتيب التدريجي
            const queue = order(n);
            const next = () => { const i = queue.shift(); if (i === undefined) return; const im = new Image(); im.decoding = 'async'; im.onload = () => { imgs[i] = im; loaded++; progress(); if (photos || Math.abs(i - Math.round(cur)) < n / 8 || drawn < 0) { drawn = -1; kick(); } next(); }; im.onerror = () => { loaded++; progress(); next(); }; im.src = cfg.frames[i]; };
            const progress = () => { if (! load) return; load.classList.toggle('hidden', loaded >= n); load.textContent = Math.round(loaded / n * 100) + '%'; };
            const nearest = (i) => { for (let d = 0; d < n; d++) { if (imgs[i - d]) return imgs[i - d]; if (imgs[i + d]) return imgs[i + d]; } return null; };
            const section = el.closest('section');
            let glued = false;
            function size() {
                const t = top();
                // عرض الصفحة بلا شريط التمرير للمشهد الممتد، وإن كان أول ما في الصفحة يلتصق برأس المتجر بلا فراغ
                document.documentElement.style.setProperty('--vw', document.documentElement.clientWidth + 'px');
                let prev = section?.previousElementSibling; while (prev && ['STYLE', 'SCRIPT'].includes(prev.tagName)) prev = prev.previousElementSibling;
                if (section && ! prev && ! glued && scrollY === 0) {
                    glued = true; const gap = section.getBoundingClientRect().top - (document.querySelector('[data-store-header]')?.getBoundingClientRect().bottom ?? 0);
                    if (gap > 0 && gap < 80) section.style.marginTop = -gap + 'px';
                }
                el.style.setProperty('--scene-top', t + 'px'); el.style.setProperty('--scene-h', (innerHeight - t - bottom()) + 'px'); el.style.setProperty('--scene-under', under() + 'px');
                const dpr = Math.min(devicePixelRatio || 1, 2);
                canvas.width = Math.round(stage.clientWidth * dpr); canvas.height = Math.round(stage.clientHeight * dpr);
                drawn = -1; kick(); lift(active);
            }
            // الصورة الطولية على شاشة عريضة تظهر كاملة وواضحة فوق خلفية منها مموهة،
            // والقريبة منها تملأ الشاشة. التمويه بتصغير الصورة ثم تكبيرها (يعمل على كل المتصفحات)
            const blurs = new Map();
            const blurOf = (img) => { if (! blurs.has(img)) { const c = document.createElement('canvas'), k = 24 / Math.max(img.naturalWidth, img.naturalHeight); c.width = Math.max(2, Math.round(img.naturalWidth * k)); c.height = Math.max(2, Math.round(img.naturalHeight * k)); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); blurs.set(img, c); } return blurs.get(img); };
            function photo(img, k, u, alpha) {
                const cw = canvas.width, ch = canvas.height, iw = img.naturalWidth, ih = img.naturalHeight;
                const cover = Math.max(cw / iw, ch / ih), fit = Math.min(cw / iw, ch / ih), whole = cfg.fit === 'contain' || iw / ih < cw / ch / 1.5; // صورة أطول كثيرًا من الشاشة فقط، والعرضية على الجوال تملؤه
                ctx.globalAlpha = alpha;
                if (whole) {
                    const bg = blurOf(img), bw = iw * cover * 1.1, bh = ih * cover * 1.1;
                    ctx.imageSmoothingQuality = 'low'; ctx.drawImage(bg, (cw - bw) / 2, (ch - bh) / 2, bw, bh); ctx.imageSmoothingQuality = 'high';
                    ctx.fillStyle = 'rgba(0,0,0,.35)'; ctx.fillRect(0, 0, cw, ch);
                }
                const s = (whole ? fit : cover) * (1 + (whole ? 0.06 : 0.1) * u), w = iw * s, h = ih * s, dx = (k % 2 ? 1 : -1) * Math.max(0, w - cw) * 0.3 * u; // انزياح يبدأ من المنتصف ويتبدل اتجاهه بين الصور
                ctx.drawImage(img, (cw - w) / 2 + dx, (ch - h) / 2, w, h); ctx.globalAlpha = 1;
            }
            function drawPhotos(q) {
                const x = Math.min(q, 0.9999) * n, k = Math.floor(x), u = x - k, im = imgs[k] || nearest(k); if (! im) return;
                const ctxw = canvas.width, ctxh = canvas.height; ctx.clearRect(0, 0, ctxw, ctxh);
                photo(im, k, u, 1);
                if (k < n - 1 && u > 0.75 && imgs[k + 1]) photo(imgs[k + 1], k + 1, 0, (u - 0.75) / 0.25);
                if (poster) poster.style.visibility = 'hidden';
                drawn = q;
            }
            function draw(i) {
                if (photos) { drawPhotos(i / Math.max(1, n - 1)); return; }
                const im = nearest(i); if (! im) return;
                const cw = canvas.width, ch = canvas.height, k = (cfg.fit === 'contain' ? Math.min : Math.max)(cw / im.naturalWidth, ch / im.naturalHeight);
                const w = im.naturalWidth * k, h = im.naturalHeight * k;
                ctx.clearRect(0, 0, cw, ch); ctx.drawImage(im, (cw - w) / 2, (ch - h) / 2, w, h);
                if (poster) poster.style.visibility = 'hidden';
                drawn = i;
            }
            // في الجوال تنزل النصوص فوق بطاقات مرحلتها مباشرة بمسافة 20 بكسل (طلب حسن، chat:59859)، ومكان الزر لا يُحجز إلا حين يظهر في آخر المشهد
            const prodsBox = $('.scene-prods');
            function lift(i) {
                if (! prodsBox) return;
                const p = prods.find(x => +x.dataset.sceneProd === i);
                if (innerWidth >= 640) { stage.style.removeProperty('--scene-pb'); return; }
                // المرحلة التي لا بطاقة لها (كالافتتاحية) تنزل نصوصها إلى أسفل المشهد فوق شريط التنقل، لا في منتصفه (طلب حسن، chat:59875)
                const btn = cta && ! cta.hasAttribute('data-on') ? cta.offsetHeight + 24 : 0;
                if (! p) { stage.style.setProperty('--scene-pb', Math.max(0, under() + 64 - btn) + 'px'); return; }
                const cardTop = prodsBox.offsetTop + prodsBox.offsetHeight - p.offsetHeight;
                stage.style.setProperty('--scene-pb', Math.max(0, stage.clientHeight - cardTop + 20 - btn) + 'px');
            }
            const ratio = () => { const r = el.getBoundingClientRect(), total = el.offsetHeight - stage.offsetHeight; return total > 0 ? Math.min(1, Math.max(0, (stage.getBoundingClientRect().top - r.top) / total)) : 0; };
            function text(q) {
                // المراحل تتقاسم المشهد بالتساوي فتوافق مراحل الفيديو، والأخيرة تبقى حتى النهاية ومعها الزر
                const i = steps.length ? Math.min(steps.length - 1, Math.floor(Math.min(q, 0.9999) * steps.length)) : -1;
                if (i !== active) {
                    steps.forEach((s, j) => { s.toggleAttribute('data-on', j === i); s.toggleAttribute('data-past', j < i); }); dots.forEach((d, j) => d.toggleAttribute('data-on', j === i));
                    prods.forEach(p => { p.toggleAttribute('data-on', +p.dataset.sceneProd === i); p.toggleAttribute('data-past', +p.dataset.sceneProd < i); });
                    lift(i);
                    if (num) num.textContent = String(i + 1).padStart(2, '0');
                    active = i;
                }
                // تكبير بطيء للإطار، والشريط النصي ينزلق مع التمرير
                // يبدأ من حجمه الطبيعي (بلا تقريب قبل التمرير، طلب حسن #14)
                // والأفقي (TAS-4279) تنتقل فيه الصورة جانبيًا مع المراحل، مكبّرة قليلًا كي لا تظهر حوافها
                if (media) media.style.transform = horiz ? `scale(1.14) translateX(${((rtl ? 1 : -1) * (q * 10 - 5)).toFixed(2)}%)` : `scale(${(1 + q * (photos ? 0.04 : 0.1)).toFixed(4)}) translateY(${(-q * 1.5).toFixed(2)}%)`;
                if (ticker) ticker.style.transform = `translate3d(${((rtl ? 1 : -1) * (5 + q * 45)).toFixed(2)}%,0,0)`;
                if (cta && cta.toggleAttribute('data-on', q > Math.max(0.82, (steps.length - 1) / Math.max(1, steps.length) + 0.02)) !== ctaOn) { ctaOn = ! ctaOn; lift(active); }
                if (bar) bar.style.transform = `scaleX(${q})`;
                if (hint) hint.style.opacity = q < 0.02 ? 1 : 0;
            }
            function tick() {
                raf = 0;
                const q = ratio(), target = q * (n - 1);
                cur += (target - cur) * 0.2;
                if (Math.abs(target - cur) < 0.05) cur = target;
                const f = photos ? cur : Math.round(cur);
                if (f !== drawn) draw(f);
                text(cur / Math.max(1, n - 1));
                if (cur !== target) raf = requestAnimationFrame(tick);
            }
            function kick() { if (! raf) raf = requestAnimationFrame(tick); }
            if (reduce) {
                // بلا حركة: إطار المنتصف ثابت، والمراحل والزر ظاهرة كلها
                el.classList.add('is-static');
                const im = new Image(); im.onload = () => { imgs[Math.floor(n / 2)] = im; size(); draw(Math.floor(n / 2)); }; im.src = cfg.frames[Math.floor(n / 2)];
                return null;
            }
            for (let k = 0; k < Math.min(6, n); k++) next();
            size();
            return S;
        }
        const boot = () => document.querySelectorAll('[data-scene]:not([data-scene-on])').forEach(el => { el.setAttribute('data-scene-on', ''); const s = init(el); if (s) scenes.push(s); });
        // التمرير قد يكون في عنصر داخلي (capture يلتقطه)، وتغيّر حجم الشاشة يعيد حساب ارتفاع المشهد
        addEventListener('scroll', () => scenes.forEach(s => s.kick()), { passive: true, capture: true });
        addEventListener('resize', () => scenes.forEach(s => s.size()));
        document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', boot) : boot();
        return { boot };
    })();
    // الصورة التفاعلية (TAS-4256): بطاقة واحدة مفتوحة في كل صورة. الضغط يثبّتها، والمرور بالفأرة يفتحها مؤقتًا، وEsc أو النقر خارجها يغلقها
    window.storeHotspots ??= (() => {
        const fine = matchMedia('(hover: hover) and (pointer: fine)');
        let timer = 0;
        const parts = (box, j) => [box.querySelector(`[data-hs-dot="${j}"]`), box.querySelector(`[data-hs-card="${j}"]`)];
        function show(box, j, pin) {
            box.querySelectorAll('[data-hs-card][data-open]').forEach(c => { if (c.dataset.hsCard !== String(j)) close(box, c.dataset.hsCard); });
            const [dot, card] = parts(box, j); if (! card) return;
            card.setAttribute('data-open', ''); dot.setAttribute('aria-expanded', 'true');
            if (pin) card.dataset.pin = '1';
        }
        function close(box, j) { const [dot, card] = parts(box, j); card?.removeAttribute('data-open'); card && delete card.dataset.pin; dot?.setAttribute('aria-expanded', 'false'); }
        const closeAll = (except) => document.querySelectorAll('[data-hotspots]').forEach(box => { if (box !== except) box.querySelectorAll('[data-hs-card][data-open]').forEach(c => close(box, c.dataset.hsCard)); });
        document.addEventListener('click', (e) => {
            const box = e.target.closest('[data-hotspots]'), dot = e.target.closest('[data-hs-dot]'), row = e.target.closest('[data-hs-row]');
            closeAll(box);
            if (! box) return;
            if (dot) { const j = dot.dataset.hsDot, card = parts(box, j)[1]; card.dataset.pin && card.hasAttribute('data-open') ? close(box, j) : show(box, j, true); return; }
            if (row) {
                show(box, row.dataset.hsRow, true);
                const fig = box.querySelector('figure').getBoundingClientRect();
                if (fig.top < 0 || fig.bottom > innerHeight) box.querySelector('figure').scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
                return;
            }
            if (! e.target.closest('[data-hs-card]')) box.querySelectorAll('[data-hs-card][data-open]').forEach(c => close(box, c.dataset.hsCard));
        });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeAll(null); });
        // المرور بالفأرة: النقطة تفتح بطاقتها، والخروج منهما يغلقها بعد لحظة ما لم تُثبّت بالضغط. وصف القائمة يضيء نقطته
        document.addEventListener('pointerover', (e) => {
            if (! fine.matches || e.pointerType === 'touch') return;
            const box = e.target.closest('[data-hotspots]'); if (! box) return;
            const dot = e.target.closest('[data-hs-dot]'), card = e.target.closest('[data-hs-card]'), row = e.target.closest('[data-hs-row]');
            box.querySelectorAll('[data-hs-dot][data-lit]').forEach(d => d.removeAttribute('data-lit'));
            if (row) box.querySelector(`[data-hs-dot="${row.dataset.hsRow}"]`)?.setAttribute('data-lit', '');
            if (dot || card) { clearTimeout(timer); if (dot && ! box.querySelector('[data-hs-card][data-pin]')) show(box, dot.dataset.hsDot, false); return; }
            clearTimeout(timer);
            timer = setTimeout(() => box.querySelectorAll('[data-hs-card][data-open]:not([data-pin])').forEach(c => close(box, c.dataset.hsCard)), 280);
        });
        document.addEventListener('pointerout', (e) => { const box = e.target.closest('[data-hotspots]'); if (box && ! box.contains(e.relatedTarget)) { box.querySelectorAll('[data-hs-dot][data-lit]').forEach(d => d.removeAttribute('data-lit')); clearTimeout(timer); timer = setTimeout(() => box.querySelectorAll('[data-hs-card][data-open]:not([data-pin])').forEach(c => close(box, c.dataset.hsCard)), 280); } });
        return { show, close };
    })();
    // الصورة التفاعلية تتحرك مع التمرير (TAS-4256): تكبر حين تقترب من وسط الشاشة وتنزاح قليلًا بعكس التمرير، ونقاطها تتحرك معها
    window.storeHsPar ??= (() => {
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) return null;
        let raf = 0;
        const run = () => { raf = 0; const vh = innerHeight; document.querySelectorAll('[data-hs-par]').forEach(f => {
            const r = f.getBoundingClientRect(); if (r.bottom < -100 || r.top > vh + 100) return;
            const p = Math.max(-1, Math.min(1, (r.top + r.height / 2 - vh / 2) / (vh / 2 + r.height / 2)));
            f.style.transform = `translate3d(0,${(p * 28).toFixed(1)}px,0) scale(${(1 - Math.abs(p) * 0.06).toFixed(4)})`;
        }); };
        const kick = () => { if (! raf) raf = requestAnimationFrame(run); };
        addEventListener('scroll', kick, { passive: true, capture: true }); addEventListener('resize', kick);
        document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', kick) : kick();
        return { kick };
    })();
</script>
@endonce
    @php
        $h ??= 'h2';
        $preview ??= false;
        $loyalty ??= null;
        $s = $b['style'];
        $scene = $b['type'] === 'scene';
        $styled = ($s['bg'] !== '' || $b['type'] === 'hero') && ! $scene;
        $inline = trim(($s['bg'] === 'custom' && $s['bg_color'] ? 'background-color:'.$s['bg_color'].';' : '').($s['color'] ? 'color:'.$s['color'].';' : ''));
        $muted = $s['bg'] === '' && ! $s['color'] ? 'text-slate-600 dark:text-slate-300' : 'opacity-85';
        // الزر عكس خلفية القسم: على لون المتجر بلون نصه (يبقى ظاهرًا حين يصير لون المتجر فاتحًا في الوضع الداكن)
        $btnClass = ['brand' => 'bg-on-brand text-brand-600 hover:opacity-90', 'accent' => 'bg-on-accent text-accent-600 hover:opacity-90', 'dark' => 'bg-white text-slate-900 hover:bg-slate-100'][$s['bg']] ?? 'bg-brand-600 text-on-brand hover:bg-brand-700';
        // بطاقات داخل قسم ملوّن: شفافة على الداكن ولون المتجر، وبيضاء شبه معتمة على الفاتح والمخصص
        $cardBg = in_array($s['bg'], ['dark', 'brand', 'accent'], true) ? 'bg-white/10' : 'bg-white/70 dark:bg-white/10';
        $title = $t($b, 'title');
        // العنوان بحركته (TAS-4256): يُكتب في وسم العنوان نفسه، وبلا حركة نصًا عاديًا
        $T = \App\Support\StoreMotion::title($title, $s['anim'] ?? 'none', $t($b, 'words'));
    @endphp
    {{-- المشهد بالتمرير يثبت داخل القسم بـ sticky، وoverflow-hidden في القسم يعطّله --}}
    <section @class(['relative', 'overflow-hidden' => ! $scene, 'scene-bleed' => $scene, 'rounded-3xl' => $styled, $pads[$s['pad']] => $styled, $bgs[$s['bg']], $aligns[$s['align']]]) @if ($inline) style="{{ $inline }}" @endif data-block="{{ $b['type'] }}" id="b-{{ $b['id'] }}">
        @switch($b['type'])
            @case('hero')
                @php $img = $B::imageUrl($store, $b['image']); @endphp
                @if ($img)<img src="{{ $img }}" alt="" class="absolute inset-0 h-full w-full object-cover" loading="lazy"><div class="absolute inset-0 bg-black/45"></div>@endif
                <div @class(['relative flex flex-col gap-4', $heights[$b['height']], 'justify-center', 'items-center' => $s['align'] === 'center', 'items-end' => $s['align'] === 'end', 'text-white' => $img && ! $s['color']])>
                    @if ($title)<{{ $h }} class="max-w-3xl text-3xl font-extrabold leading-tight sm:text-5xl">{{ $T }}</{{ $h }}>@endif
                    @if ($x = $t($b, 'text'))<p class="max-w-2xl text-base leading-8 sm:text-lg {{ $img ? 'text-white/90' : $muted }}">{{ $x }}</p>@endif
                    @if (($btn = $t($b, 'button')) && $b['link'])<a href="{{ $href($b['link']) }}" @if ($external($b['link'])) target="_blank" rel="noopener" @endif class="mt-2 inline-flex h-12 items-center rounded-full px-7 text-sm font-bold shadow-sm {{ $img ? 'bg-white text-slate-900 hover:bg-slate-100' : $btnClass }}">{{ $btn }}</a>@endif
                </div>
                @break
            @case('rich')
                @if ($title)<{{ $h }} class="mb-3 text-xl font-bold sm:text-2xl">{{ $T }}</{{ $h }}>@endif
                <div @class(['pg-rich leading-8', $muted, 'mx-auto max-w-3xl' => $s['align'] === 'center'])>{!! $B::rich($t($b, 'text')) !!}</div>
                @break
            @case('image_text')
                @php $img = $B::imageUrl($store, $b['image']); @endphp
                <div class="grid items-center gap-6 md:grid-cols-2 md:gap-10">
                    <div @class(['overflow-hidden rounded-2xl', 'md:order-last' => $b['side'] === 'end'])>
                        @if ($img)<img src="{{ $img }}" alt="{{ $title }}" class="aspect-[4/3] w-full object-cover" loading="lazy">
                        @else<div class="flex aspect-[4/3] w-full items-center justify-center bg-slate-100 text-slate-400 dark:bg-slate-800"><svg class="h-12 w-12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/></svg></div>@endif
                    </div>
                    <div>
                        @if ($title)<{{ $h }} class="text-2xl font-bold sm:text-3xl">{{ $T }}</{{ $h }}>@endif
                        @if ($x = $t($b, 'text'))<div class="pg-rich mt-3 leading-8 {{ $muted }}">{!! $B::rich($x) !!}</div>@endif
                        @if (($btn = $t($b, 'button')) && $b['link'])<a href="{{ $href($b['link']) }}" @if ($external($b['link'])) target="_blank" rel="noopener" @endif class="mt-5 inline-flex h-11 items-center rounded-full px-6 text-sm font-bold {{ $btnClass }}">{{ $btn }}</a>@endif
                    </div>
                </div>
                @break
            @case('features')
                @if ($title)<{{ $h }} class="mb-5 text-xl font-bold sm:text-2xl">{{ $T }}</{{ $h }}>@endif
                @if ($x = $t($b, 'text'))<p class="-mt-3 mb-5 {{ $muted }}">{{ $x }}</p>@endif
                <div @class(['grid gap-3 sm:gap-4', 'sm:grid-cols-2' => true, 'lg:grid-cols-3' => $b['cols'] >= 3, 'lg:grid-cols-4' => $b['cols'] === 4])>
                    @foreach ($b['items'] as $it)
                        <div @class(['rounded-2xl p-5', 'border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900' => ! $styled, $cardBg => $styled, $aligns[$s['align']]]) data-feature>
                            @if ($it['icon'])<span @class(['mb-3 inline-flex h-11 w-11 items-center justify-center rounded-xl', 'bg-slate-100 dark:bg-slate-800' => ! $styled, 'bg-white/15' => $styled])>@include('store.icon', ['icon' => $it['icon'], 'class' => 'h-6 w-6'])</span>@endif
                            @if ($v = $t($it, 'title'))<div class="font-bold">{{ $v }}</div>@endif
                            @if ($v = $t($it, 'text'))<p class="mt-1 text-sm leading-7 {{ $muted }}">{{ $v }}</p>@endif
                        </div>
                    @endforeach
                </div>
                @break
            @case('steps')
                {{-- خطوات مرقمة في خط زمني (TAS-3301) بالشكل الذي يختاره التاجر --}}
                @if ($title)<{{ $h }} class="mb-5 text-xl font-bold sm:text-2xl">{{ $T }}</{{ $h }}>@endif
                @if ($x = $t($b, 'text'))<p class="-mt-3 mb-5 {{ $muted }}">{{ $x }}</p>@endif
                <div @class(['text-start', 'mx-auto max-w-xl' => $b['layout'] === 'vertical', 'mx-auto max-w-4xl' => $b['layout'] === 'zigzag']) data-steps-block>
                    @include('store.timeline', ['look' => $b, 'items' => array_map(fn ($it) => ['icon' => $it['icon'] ?? 'check', 'title' => $t($it, 'title'), 'text' => $t($it, 'text'),
                        'tag' => $t($it, 'tag'), 'link' => $href($it['link'] ?? null)], $b['items'])])
                </div>
                @break
            @case('faq')
                @if ($title)<{{ $h }} class="mb-4 text-xl font-bold sm:text-2xl">{{ $T }}</{{ $h }}>@endif
                <div @class(['divide-y overflow-hidden rounded-2xl text-start', 'divide-slate-200 border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900' => ! $styled, 'divide-current/10 '.$cardBg => $styled, 'mx-auto max-w-3xl' => $s['align'] === 'center'])>
                    @foreach ($b['items'] as $it)
                        <details class="group" data-faq>
                            <summary class="flex cursor-pointer list-none items-center gap-3 px-5 py-4 font-semibold [&::-webkit-details-marker]:hidden">
                                <span class="flex-1">{{ $t($it, 'q') }}</span>
                                <svg class="h-5 w-5 shrink-0 transition group-open:rotate-45" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                            </summary>
                            @if ($v = $t($it, 'a'))<div class="pg-rich px-5 pb-5 text-sm leading-7 {{ $muted }}">{!! $B::rich($v) !!}</div>@endif
                        </details>
                    @endforeach
                </div>
                @break
            @case('products')
                <div class="mb-4 flex items-end gap-3">
                    @if ($title)<{{ $h }} class="flex-1 text-xl font-bold sm:text-2xl">{{ $T }}</{{ $h }}>@else<span class="flex-1"></span>@endif
                    @if (($btn = $t($b, 'button')) && $b['link'])<a href="{{ $href($b['link']) }}" class="shrink-0 text-sm font-semibold underline-offset-4 hover:underline">{{ $btn }}</a>@endif
                </div>
                @if ($b['tiles']->isEmpty())
                    @if ($preview)<div class="rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا توجد منتجات لهذا الاختيار بعد.') }}</div>@endif
                @else
                    <div class="grid grid-cols-2 gap-3 text-start sm:gap-4 md:grid-cols-3 lg:grid-cols-4">
                        @foreach ($b['tiles'] as $tile)@include('store.card', ['t' => $tile])@endforeach
                    </div>
                @endif
                @break
            @case('cta')
                <div @class(['flex flex-col gap-4', 'items-center' => $s['align'] === 'center', 'items-end' => $s['align'] === 'end', 'sm:flex-row sm:items-center sm:justify-between' => $s['align'] === 'start'])>
                    <div>
                        @if ($title)<{{ $h }} class="text-2xl font-extrabold sm:text-3xl">{{ $T }}</{{ $h }}>@endif
                        @if ($x = $t($b, 'text'))<p class="mt-2 {{ $muted }}">{{ $x }}</p>@endif
                    </div>
                    @if (($btn = $t($b, 'button')) && $b['link'])<a href="{{ $href($b['link']) }}" @if ($external($b['link'])) target="_blank" rel="noopener" @endif class="inline-flex h-12 shrink-0 items-center rounded-full px-7 text-sm font-bold shadow-sm {{ $btnClass }}">{{ $btn }}</a>@endif
                </div>
                @break
            @case('stats')
                @if ($title)<{{ $h }} class="mb-5 text-xl font-bold sm:text-2xl">{{ $T }}</{{ $h }}>@endif
                <dl class="grid grid-cols-2 gap-6 {{ $smCols[min(4, max(2, count($b['items'])))] }}">
                    @foreach ($b['items'] as $it)
                        <div data-stat><dt class="sr-only">{{ $t($it, 'label') }}</dt><dd class="text-3xl font-extrabold tabular-nums sm:text-4xl" dir="ltr">{{ $it['value'] }}</dd><dd class="mt-1 text-sm {{ $muted }}">{{ $t($it, 'label') }}</dd></div>
                    @endforeach
                </dl>
                @break
            @case('loyalty')
                @if ($title)<{{ $h }} class="mb-5 text-xl font-bold sm:text-2xl">{{ $T }}</{{ $h }}>@endif
                @if ($x = $t($b, 'text'))<p class="-mt-3 mb-5 {{ $muted }}">{{ $x }}</p>@endif
                @if (! $loyalty)
                    @if ($preview)<div class="rounded-2xl border border-dashed border-current/30 p-6 text-center text-sm">{{ __('برنامج الولاء غير مفعّل، فلن يظهر هذا القسم لزوار المتجر. فعّله من الإعدادات ← برنامج الولاء.') }}</div>@endif
                @else
                    @php
                        $cards = array_filter([
                            [__('تكسب عن كل :amount', ['amount' => '1 '.$cur]), __(':n نقطة', ['n' => rtrim(rtrim(number_format($loyalty['earn_rate'], 2), '0'), '.')])],
                            [__('قيمة النقطة'), $money($loyalty['point_value']).' '.$cur],
                            $loyalty['back_pct'] > 0 ? [__('يعود عليك'), __(':pct% من مشترياتك', ['pct' => rtrim(rtrim(number_format($loyalty['back_pct'], 2), '0'), '.')])] : null,
                            $loyalty['min_redeem'] > 0 ? [__('تستبدل من'), __(':n نقطة', ['n' => number_format($loyalty['min_redeem'])])] : null,
                            [__('صلاحية النقاط'), $loyalty['expiry_months'] > 0 ? __(':n شهرًا', ['n' => $loyalty['expiry_months']]) : __('لا تنتهي')],
                            $loyalty['birthday_points'] > 0 ? [__('هدية عيد ميلادك'), __(':n نقطة', ['n' => number_format($loyalty['birthday_points'])])] : null,
                            ($loyalty['signup_points'] ?? 0) > 0 ? [__('هدية التسجيل'), __(':n نقطة', ['n' => number_format($loyalty['signup_points'])])] : null,
                            ! empty($loyalty['boost']) ? [$loyalty['boost']['name'].' · '.__('حتى :date', ['date' => $loyalty['boost']['to']]), __('نقاط ×:x', ['x' => rtrim(rtrim(number_format($loyalty['boost']['multiplier'], 2), '0'), '.')])] : null,
                        ]);
                    @endphp
                    <div class="grid grid-cols-2 gap-3 text-start sm:grid-cols-3 {{ $lgCols[min(6, count($cards))] }}" data-loyalty-rates>
                        @foreach ($cards as [$label, $value])
                            <div @class(['rounded-2xl p-4', 'border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900' => ! $styled, $cardBg => $styled])><div class="text-xs {{ $muted }}">{{ $label }}</div><div class="mt-1 text-base font-extrabold sm:text-lg">{{ $value }}</div></div>
                        @endforeach
                    </div>
                    @if ($b['tiers'] && $loyalty['tiers'])
                        <div class="mt-6 grid gap-3 text-start sm:grid-cols-2 {{ $lgCols[min(5, count($loyalty['tiers']))] }}" data-loyalty-tiers>
                            @foreach ($loyalty['tiers'] as $i => $tier)
                                <div @class(['rounded-2xl p-5', 'border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900' => ! $styled, $cardBg => $styled])>
                                    <div class="flex items-center gap-2"><span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-brand-600 text-sm font-bold text-on-brand">{{ $i + 1 }}</span><span class="text-lg font-extrabold">{{ $tier['name'] }}</span></div>
                                    <ul class="mt-3 space-y-1.5 text-sm {{ $muted }}">
                                        <li>{{ $tier['min'] > 0 ? __('عند مشتريات :amount في السنة', ['amount' => number_format($tier['min']).' '.$cur]) : __('من أول طلب') }}</li>
                                        @if ($tier['discount'] > 0)<li>{{ __('خصم :pct% على كل طلب', ['pct' => rtrim(rtrim(number_format($tier['discount'], 2), '0'), '.')]) }}</li>@endif
                                        @if ($tier['multiplier'] > 1)<li>{{ __('النقاط مضاعفة ×:n', ['n' => rtrim(rtrim(number_format($tier['multiplier'], 2), '0'), '.')]) }}</li>@endif
                                    </ul>
                                </div>
                            @endforeach
                        </div>
                    @endif
                @endif
                @break
            @case('countdown')
                @php
                    $end = $B::endsAt($b);
                    $left = $end ? max(0, $end - now()->getTimestamp()) : 0;
                    $parts = ['d' => intdiv($left, 86400), 'h' => intdiv($left % 86400, 3600), 'm' => intdiv($left % 3600, 60), 's' => $left % 60];
                @endphp
                @if ($title)<{{ $h }} class="text-xl font-bold sm:text-2xl">{{ $T }}</{{ $h }}>@endif
                @if ($x = $t($b, 'text'))<p class="mt-2 {{ $muted }}">{{ $x }}</p>@endif
                @if (! $end)
                    <div class="mt-4 rounded-2xl border border-dashed border-current/30 p-4 text-sm">{{ __('اختر موعد الانتهاء ليظهر العدّاد للزوار.') }}</div>
                @else
                    <div @class(['mt-4 flex flex-wrap gap-2 sm:gap-3', 'justify-center' => $s['align'] === 'center', 'justify-end' => $s['align'] === 'end']) data-countdown="{{ $end }}" data-after="{{ $b['after'] }}" @if (! $left) hidden @endif>
                        @foreach (['d' => __('يوم'), 'h' => __('ساعة (العدّاد)'), 'm' => __('دقيقة'), 's' => __('ثانية')] as $k => $label)
                            <div @class(['min-w-[4.25rem] rounded-2xl px-3 py-3 text-center sm:min-w-20', 'border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900' => ! $styled, $cardBg => $styled])>
                                <div class="text-3xl font-extrabold tabular-nums sm:text-4xl" data-cd="{{ $k }}">{{ str_pad($parts[$k], 2, '0', STR_PAD_LEFT) }}</div>
                                <div class="mt-0.5 text-xs {{ $muted }}">{{ $label }}</div>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-4 text-lg font-bold" data-countdown-ended @if ($left) hidden @endif>{{ $t($b, 'ended') ?: __('انتهى العرض.') }}@if ($preview && $b['after'] === 'hide' && ! $left) <span class="text-xs font-normal opacity-75">({{ __('مخفي عن الزوار') }})</span>@endif</p>
                @endif
                @if (($btn = $t($b, 'button')) && $b['link'])<a href="{{ $href($b['link']) }}" @if ($external($b['link'])) target="_blank" rel="noopener" @endif class="mt-5 inline-flex h-12 items-center rounded-full px-7 text-sm font-bold shadow-sm {{ $btnClass }}">{{ $btn }}</a>@endif
                @break
            @case('testimonials')
                @if ($title)<{{ $h }} class="mb-5 text-xl font-bold sm:text-2xl">{{ $T }}</{{ $h }}>@endif
                @if (! $b['items'])
                    <div class="rounded-2xl border border-dashed border-current/30 p-6 text-center text-sm">{{ $b['source'] === 'reviews' ? __('لا توجد تقييمات منشورة بأربع نجوم فأكثر بعد، فلن يظهر هذا القسم للزوار.') : __('أضف رأيًا واحدًا على الأقل.') }}</div>
                @else
                    <div @class(['grid gap-3 text-start sm:gap-4', 'sm:grid-cols-2' => count($b['items']) > 1, 'lg:grid-cols-3' => count($b['items']) > 2])>
                        @foreach ($b['items'] as $it)
                            <figure @class(['flex flex-col rounded-2xl p-5', 'border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900' => ! $styled, $cardBg => $styled]) data-testimonial>
                                <div class="flex gap-0.5 text-amber-400" role="img" aria-label="{{ __(':n من 5', ['n' => $it['rating'] ?? 5]) }}">@for ($i = 0; $i < ($it['rating'] ?? 5); $i++){!! $star !!}@endfor</div>
                                <blockquote class="mt-3 flex-1 leading-7">{{ $t($it, 'text') }}</blockquote>
                                @if ($v = $t($it, 'name'))<figcaption class="mt-3 text-sm font-semibold {{ $muted }}">{{ $v }}</figcaption>@endif
                            </figure>
                        @endforeach
                    </div>
                @endif
                @break
            @case('subscribe')
                <div @class(['mx-auto max-w-xl' => $s['align'] === 'center', 'max-w-xl' => $s['align'] !== 'center', 'ms-auto' => $s['align'] === 'end'])>
                    @if ($title)<{{ $h }} class="text-2xl font-extrabold sm:text-3xl">{{ $T }}</{{ $h }}>@endif
                    @if ($x = $t($b, 'text'))<p class="mt-2 {{ $muted }}">{{ $x }}</p>@endif
                    <form class="mt-5 flex flex-col gap-2 text-start text-slate-900 sm:flex-row dark:text-slate-100" data-page-subscribe novalidate>
                        <label class="sr-only" for="ps-{{ $b['id'] }}">{{ __('رقم الجوال') }}</label>
                        <div class="min-w-0 flex-1">@include('store.phone-input', ['id' => 'ps-'.$b['id'], 'required' => true])</div>
                        <button type="submit" class="inline-flex h-11 shrink-0 items-center justify-center rounded-xl px-6 text-sm font-bold {{ $btnClass }}">{{ $t($b, 'button') ?: __('اشترك') }}</button>
                    </form>
                    <p class="mt-2 hidden text-sm font-medium" role="alert" data-ps-error></p>
                    <p class="mt-4 hidden rounded-xl bg-white/90 p-3 text-sm font-semibold text-slate-900" role="status" data-ps-done>{{ $t($b, 'done') ?: __('تم اشتراكك — ستصلك عروضنا على واتساب.') }}</p>
                    <p class="mt-2 text-xs {{ $muted }}">{{ __('بالاشتراك توافق على تلقي العروض على واتساب، ويمكنك إلغاؤه متى شئت.') }}</p>
                </div>
                @break
            @case('gallery')
                {{-- صور بروابط (TAS-3757): مربعة أو عريضة أو طولية، بعدد أعمدة يختاره التاجر --}}
                @if ($title)<{{ $h }} class="mb-4 text-xl font-bold sm:text-2xl">{{ $T }}</{{ $h }}>@endif
                @if (! $b['items'])
                    @if ($preview)<div class="rounded-2xl border border-dashed border-current/30 p-6 text-center text-sm">{{ __('أضف صورة واحدة على الأقل.') }}</div>@endif
                @else
                    <div @class(['grid gap-3 sm:gap-4', 'grid-cols-1' => $b['cols'] === 1, 'grid-cols-2' => $b['cols'] > 1, 'lg:grid-cols-3' => $b['cols'] === 3, 'lg:grid-cols-4' => $b['cols'] === 4]) data-gallery="{{ $b['shape'] }}">
                        @foreach ($b['items'] as $it)
                            @php $ratio = ['square' => 'aspect-square', 'wide' => 'aspect-[16/9]', 'tall' => 'aspect-[3/4]'][$b['shape']]; $cap = $t($it, 'caption'); @endphp
                            <figure class="min-w-0">
                                @if ($it['link'])<a href="{{ $href($it['link']) }}" @if ($external($it['link'])) target="_blank" rel="noopener" @endif class="block overflow-hidden rounded-2xl">@else<div class="overflow-hidden rounded-2xl">@endif
                                    <img src="{{ $B::imageUrl($store, $it['image']) }}" alt="{{ $cap }}" class="{{ $ratio }} w-full object-cover transition duration-300 hover:scale-[1.03]" loading="lazy">
                                @if ($it['link'])</a>@else</div>@endif
                                @if ($cap)<figcaption class="mt-2 text-sm font-medium {{ $muted }}">{{ $cap }}</figcaption>@endif
                            </figure>
                        @endforeach
                    </div>
                @endif
                @break
            @case('scene')
                {{-- مشهد بالتمرير (TAS-4253): الإطارات على canvas تتقدم مع التمرير وترجع معه، والمراحل تظهر بالتتابع، والزر في آخره --}}
                @php
                    $frames = array_map(fn ($f) => $B::imageUrl($store, $f), $b['frames'] ?: $b['frames_mobile']);
                    $mobileFrames = $b['frames'] && $b['frames_mobile'] ? array_map(fn ($f) => $B::imageUrl($store, $f), $b['frames_mobile']) : null;
                    $steps = [];
                    if ($title || $t($b, 'text')) { $steps[] = ['title' => $title, 'text' => $t($b, 'text'), 'main' => true, 'tile' => null, 'tiles' => []]; }
                    foreach ($b['items'] as $it) { $steps[] = ['title' => $t($it, 'title'), 'text' => $t($it, 'text'), 'main' => false, 'tile' => $it['tile'] ?? null, 'tiles' => $it['tiles'] ?? array_filter([$it['tile'] ?? null])]; }
                    // كلمات العنوان تصعد بالتتابع من خلف حدها (TAS-4256)
                    $rise = fn (string $x) => new \Illuminate\Support\HtmlString(collect(preg_split('/\s+/u', trim($x)))->map(fn ($w, $k) => '<span class="sw"><span style="--i:'.$k.'">'.e($w).'</span></span>')->join(' '));
                    $ticker = $t($b, 'ticker') ?: $title;
                    $hasProds = collect($steps)->contains(fn ($st) => $st['tile']);
                    $hasFan = collect($steps)->contains(fn ($st) => count($st['tiles']) > 1); // مرحلة بعدة منتجات: بطاقات مائلة (طلب حسن #13)
                    $btn = $t($b, 'button');
                    $stageBg = $s['bg'] === 'custom' && $s['bg_color'] ? 'background-color:'.$s['bg_color'].';' : '';
                    $shade = ['bottom' => 'bg-gradient-to-t from-black/75 via-black/20 to-transparent', 'top' => 'bg-gradient-to-b from-black/75 via-black/20 to-transparent', 'center' => 'bg-black/40'][$b['spot']];
                @endphp
                @if (! $frames)
                    @if ($preview)<div class="mx-4 rounded-2xl border border-dashed border-current/30 p-10 text-center text-sm sm:mx-0">{{ __('ارفع فيديو أو صورًا متتابعة ليظهر المشهد.') }}</div>@endif
                @else
                    <div class="relative" style="height:calc(var(--scene-h,100svh) * {{ $B::SCENE_SCREENS[$b['length']] }})" data-dir="{{ $b['dir'] ?? 'v' }}" data-scene="{{ json_encode(['frames' => $frames, 'mobile' => $mobileFrames, 'fit' => $b['fit']]) }}">
                        <div @class(['sticky flex overflow-hidden', 'bg-black text-white' => ! $stageBg, 'text-white' => $stageBg && ! $s['color']]) style="top:var(--scene-top,0px);height:var(--scene-h,100svh);{{ $stageBg }}{{ $s['color'] ? 'color:'.$s['color'].';' : '' }}" data-scene-stage>
                            {{-- الإطار يكبر ببطء مع التمرير (Ken Burns) --}}
                            <div class="absolute inset-0 will-change-transform" data-scene-media>
                                <img src="{{ $frames[0] }}" alt="" class="absolute inset-0 h-full w-full {{ $b['fit'] === 'contain' ? 'object-contain' : 'object-cover' }}" data-scene-poster>
                                <canvas class="absolute inset-0 h-full w-full" aria-hidden="true" data-scene-canvas></canvas>
                            </div>
                            @if ($b['dim'] && ($steps || $btn))<div class="pointer-events-none absolute inset-0 {{ $shade }}"></div>@endif
                            <div class="scene-vignette pointer-events-none absolute inset-0" aria-hidden="true"></div>
                            {{-- شريط نص ضخم مفرّغ يتحرك أفقيًا مع التمرير --}}
                            @if ($ticker)
                                <div @class(['pointer-events-none absolute inset-x-0 top-1/2 -translate-y-1/2 overflow-hidden', 'max-sm:top-[24%]' => $hasProds]) aria-hidden="true">
                                    <div class="scene-ticker whitespace-nowrap font-black leading-none will-change-transform" data-scene-ticker>@for ($k = 0; $k < 4; $k++)<span>{{ $ticker }}</span><span class="scene-star">✦</span>@endfor</div>
                                </div>
                            @endif
                            @if (count($steps) > 1)
                                {{-- رقم المرحلة ونقاطها --}}
                                {{-- والأفقي صف في أعلى المشهد (TAS-4279) --}}
                                <div @class(['pointer-events-none absolute z-[1] hidden items-center gap-3 sm:flex', 'start-4 top-1/2 -translate-y-1/2 flex-col sm:start-8' => ($b['dir'] ?? 'v') !== 'h', 'inset-x-0 top-6 flex-row justify-center' => ($b['dir'] ?? 'v') === 'h']) aria-hidden="true">
                                    <span class="text-xs font-bold tabular-nums tracking-widest opacity-80" data-scene-num>01</span>
                                    @foreach ($steps as $i => $st)<span class="scene-dot" @if ($i === 0) data-on @endif data-scene-dot></span>@endforeach
                                    <span class="text-xs font-bold tabular-nums tracking-widest opacity-50">{{ str_pad((string) count($steps), 2, '0', STR_PAD_LEFT) }}</span>
                                </div>
                            @endif
                            {{-- في الجوال مع المنتجات: النصوص أسفل المشهد فوق البطاقات مباشرة، والشريط المفرّغ فوقها (طلب حسن، chat:59859) --}}
                            <div @class(['relative flex w-full flex-col px-6 pt-14 pb-[calc(3.5rem+var(--scene-under,0px))] sm:px-20 sm:pt-16 sm:pb-[calc(4rem+var(--scene-under,0px))]', 'max-sm:pb-[var(--scene-pb,10rem)] max-sm:transition-[padding] max-sm:duration-500' => $hasProds && ! $hasFan, 'max-sm:pb-[var(--scene-pb,17rem)] max-sm:transition-[padding] max-sm:duration-500' => $hasFan, 'max-sm:justify-end' => $hasProds, 'justify-end' => $b['spot'] === 'bottom', 'justify-center' => $b['spot'] === 'center', 'justify-start' => $b['spot'] === 'top', 'items-center' => $s['align'] === 'center', 'items-end' => $s['align'] === 'end', 'sm:items-start sm:text-start' => $hasProds])>
                                <div @class(['grid w-full max-w-2xl', 'sm:max-w-xl lg:max-w-2xl' => $hasProds]) data-scene-steps>
                                    @foreach ($steps as $i => $st)
                                        <div class="scene-step" @if ($i === 0) data-on @endif data-scene-step>
                                            @if ($st['title'])
                                                @if ($st['main'])<{{ $h }} class="text-4xl font-extrabold leading-tight drop-shadow sm:text-6xl lg:text-7xl">{{ $rise($st['title']) }}</{{ $h }}>
                                                @else<h3 class="text-3xl font-extrabold leading-tight drop-shadow sm:text-5xl">{{ $rise($st['title']) }}</h3>@endif
                                            @endif
                                            @if ($st['text'])<p class="scene-sub mt-3 text-base leading-8 opacity-90 drop-shadow sm:text-xl">{{ $st['text'] }}</p>@endif
                                        </div>
                                    @endforeach
                                </div>
                                @if ($btn && $b['link'])<a href="{{ $href($b['link']) }}" @if ($external($b['link'])) target="_blank" rel="noopener" @endif class="scene-cta mt-6 inline-flex h-12 items-center rounded-full bg-white px-7 text-sm font-bold text-slate-900 shadow-lg hover:bg-slate-100" data-scene-cta>{{ $btn }}</a>@endif
                            </div>
                            {{-- منتج كل مرحلة: بطاقة زجاجية تدخل مع مرحلتها، فيها العلامة والسعر وزر الإضافة إلى السلة --}}
                            @if ($hasProds)
                                {{-- في الجوال أسفل المشهد تحت النصوص (طلب حسن #15)، وعلى الشاشات الأوسع على جانبه --}}
                                <div @class(['scene-prods pointer-events-none absolute inset-x-3 bottom-[calc(var(--scene-under,0px)+1.5rem)] z-[2] sm:inset-x-auto sm:bottom-auto sm:end-10 sm:top-1/2 sm:-translate-y-1/2 lg:end-16', 'sm:w-72 lg:w-80' => ! $hasFan, 'sm:w-[25rem] lg:w-[28rem]' => $hasFan]) data-scene-prods>
                                    @foreach ($steps as $i => $st)
                                        @if ($st['tiles'])
                                            @php
                                                $act = function (array $tile, string $cls, bool $small = false) {
                                                    $out = $tile['stock'] !== null && $tile['stock'] <= 0;
                                                    if ($out) return '<span class="'.$cls.' bg-white/15 font-semibold">'.e(__('نفدت الكمية')).'</span>';
                                                    if (! $tile['add']) return '<a href="'.e($tile['url']).'" class="'.$cls.' bg-white font-bold text-slate-900 hover:bg-slate-100" data-product-link data-quick="'.e($tile['pid']).'">'.e(__('اختر الخيارات')).'</a>';
                                                    // بعد الإضافة يصير الزر حذفًا (أو إنقاصًا) والعدد وزيادة (طلب حسن، chat:59834)
                                                    $id = e($tile['add']); $stock = e($tile['stock']);
                                                    $svg = fn (string $d, string $attr = '') => '<svg class="h-4 w-4" '.$attr.' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.$d.'"/></svg>';
                                                    $step = 'grid aspect-square h-full shrink-0 place-items-center rounded-full hover:bg-slate-100';
                                                    return '<div class="contents" data-stepper="'.$id.'">'
                                                        .'<button type="button" class="'.$cls.' bg-white font-bold text-slate-900 hover:bg-slate-100" data-add="'.$id.'" data-stock="'.$stock.'" data-step-add>'.$svg('M12 5v14M5 12h14').e($small ? __('أضف') : __('أضف للسلة')).'</button>'
                                                        .'<div class="'.$cls.' justify-between bg-white px-1! font-bold text-slate-900" data-step-ctl hidden>'
                                                        .'<button type="button" class="'.$step.'" data-step-dec="'.$id.'" aria-label="'.e(__('إنقاص الكمية')).'">'.$svg('M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3', 'data-step-trash').$svg('M5 12h14', 'data-step-minus hidden').'</button>'
                                                        .'<span class="min-w-6 text-center tabular-nums" data-cart-qty="'.$id.'">0</span>'
                                                        .'<button type="button" class="'.$step.'" data-add="'.$id.'" data-stock="'.$stock.'" aria-label="'.e(__('زيادة الكمية')).'">'.$svg('M12 5v14M5 12h14').'</button>'
                                                        .'</div></div>';
                                                };
                                                $priceOf = fn (array $tile) => $tile['offer'] ?? $tile['price'];
                                                $wasOf = fn (array $tile) => $tile['offer'] !== null ? ($tile['price'] > $tile['offer'] ? $tile['price'] : null) : ($tile['was'] ?? null);
                                                $cnt = count($st['tiles']);
                                            @endphp
                                            <div class="scene-prod" @if ($i === 0) data-on @endif data-scene-prod="{{ $i }}">
                                                @if ($cnt === 1)
                                                    @php $tile = $st['tiles'][0]; $was = $wasOf($tile); @endphp
                                                    <div class="scene-prod-in flex items-center gap-3 rounded-3xl border border-white/25 bg-white/10 p-3 text-white shadow-2xl backdrop-blur-xl sm:flex-col sm:items-stretch sm:p-4">
                                                        @if ($tile['img'])<a href="{{ $tile['url'] }}" class="block shrink-0 overflow-hidden rounded-2xl bg-white/10"><img src="{{ $tile['img'] }}" alt="" class="h-16 w-16 object-cover sm:aspect-square sm:h-auto sm:w-full" loading="lazy"></a>@endif
                                                        <a href="{{ $tile['url'] }}" class="min-w-0 flex-1 text-start">
                                                            @if ($tile['brand_label'])<span class="block truncate text-[11px] font-bold uppercase tracking-widest text-white/70">{{ $tile['brand_label'] }}</span>@endif
                                                            <span class="line-clamp-2 text-sm font-bold leading-5 sm:text-base sm:leading-6">{{ $tile['name'] }}</span>
                                                            <span class="mt-0.5 block text-sm font-extrabold tabular-nums sm:text-lg">{{ $money($priceOf($tile)) }} <span class="text-xs font-normal text-white/70">{{ $cur }}</span>@if ($was) <s class="text-xs font-normal text-white/50">{{ $money($was) }}</s>@endif</span>
                                                        </a>
                                                        {!! $act($tile, 'inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-full px-4 text-sm sm:w-full') !!}
                                                    </div>
                                                @else
                                                    {{-- عدة منتجات: بطاقات مائلة كأوراق في اليد، والمرور أو اللمس يعدّل البطاقة ويرفعها --}}
                                                    <div class="scene-fan flex items-end justify-center max-sm:pb-4">
                                                        @foreach ($st['tiles'] as $k => $tile)
                                                            @php $off = $k - ($cnt - 1) / 2; $was = $wasOf($tile); @endphp
                                                            <div class="scene-fan-card flex w-[7.4rem] shrink-0 flex-col gap-1.5 rounded-2xl border border-white/25 bg-white/10 p-2 text-white shadow-2xl backdrop-blur-xl sm:w-36 sm:p-2.5 lg:w-40" style="--r:{{ $off * 7 }}deg;--y:{{ abs($off) * 12 }}px;--d:{{ $k * 90 }}ms">
                                                                @if ($tile['img'])<a href="{{ $tile['url'] }}" class="block overflow-hidden rounded-xl bg-white/10"><img src="{{ $tile['img'] }}" alt="" class="aspect-[4/3] w-full object-cover sm:aspect-square" loading="lazy"></a>@endif
                                                                <a href="{{ $tile['url'] }}" class="min-w-0 text-start">
                                                                    <span class="line-clamp-2 text-xs font-bold leading-4 sm:text-sm sm:leading-5">{{ $tile['name'] }}</span>
                                                                    <span class="mt-0.5 block text-sm font-extrabold tabular-nums">{{ $money($priceOf($tile)) }} <span class="text-[11px] font-normal text-white/70">{{ $cur }}</span>@if ($was) <s class="text-[11px] font-normal text-white/50">{{ $money($was) }}</s>@endif</span>
                                                                </a>
                                                                {!! $act($tile, 'inline-flex h-8 w-full items-center justify-center gap-1 rounded-full text-xs sm:h-9 sm:text-sm', true) !!}
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                            <div @class(["pointer-events-none absolute inset-x-0 bottom-[calc(var(--scene-under,0px)+1rem)] flex justify-center transition-opacity duration-500", "max-sm:top-4 max-sm:bottom-auto" => $hasProds]) data-scene-hint aria-hidden="true">
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-black/45 px-3 py-1.5 text-xs font-semibold text-white backdrop-blur">@if (($b['dir'] ?? 'v') === 'h')<svg class="h-4 w-4 animate-pulse rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="m9 6 6 6-6 6"/></svg>{{ __('مرّر أو اسحب جانبًا لمشاهدة المشهد') }}@else<svg class="h-4 w-4 animate-bounce" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="m6 9 6 6 6-6"/></svg>{{ __('مرّر لمشاهدة المشهد') }}@endif</span>
                            </div>
                            <span class="pointer-events-none absolute end-4 top-4 hidden rounded-full bg-black/45 px-2.5 py-1 text-[11px] font-semibold text-white tabular-nums backdrop-blur" data-scene-load></span>
                            @if ($b['bar'])<div class="pointer-events-none absolute inset-x-0 bottom-[var(--scene-under,0px)] h-1 bg-white/15"><div class="h-full origin-left bg-white/90 rtl:origin-right" style="transform:scaleX(0)" data-scene-bar></div></div>@endif
                        </div>
                    </div>
                @endif
                @break
            @case('hotspots')
                {{-- الصورة التفاعلية (TAS-4256): النقطة تفتح بطاقة المنتج بالضغط (وبالمرور على سطح المكتب)، والقائمة المرقمة تفتح نقطتها --}}
                @php
                    $img = $B::imageUrl($store, $b['image']);
                    $spots = $b['items'];
                    $hsList = $b['list'] !== 'none' && $spots;
                    $plus = '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>';
                @endphp
                @if ($title)<{{ $h }} class="mb-2 text-xl font-bold sm:text-3xl">{{ $T }}</{{ $h }}>@endif
                @if ($x = $t($b, 'text'))<p class="mb-5 {{ $muted }}">{{ $x }}</p>@endif
                @if (! $img)
                    @if ($preview || \App\Services\StoreThemes::editing())<div class="rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('ارفع صورة القسم، ثم انقر عليها لتضع النقاط.') }}</div>@endif
                @else
                    <div @class(['grid gap-4 text-start sm:gap-6', 'lg:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)] lg:items-center' => $hsList && $b['list'] === 'side']) data-hotspots>
                        <figure class="relative m-0 will-change-transform" data-hs-par>
                            <img src="{{ $img }}" alt="{{ $title }}" class="block h-auto w-full rounded-2xl" loading="lazy">
                            @foreach ($spots as $j => $it)
                                @php
                                    $tile = $it['tile'];
                                    $name = $tile ? $tile['name'] : $t($it, 'title');
                                    $price = $tile ? ($tile['offer'] ?? $tile['price']) : null;
                                    $was = $tile ? ($tile['offer'] !== null ? ($tile['price'] > $tile['offer'] ? $tile['price'] : null) : ($tile['was'] ?? null)) : null;
                                    $out = $tile && $tile['stock'] !== null && $tile['stock'] <= 0;
                                    $more = $it['link'] ?? null;
                                @endphp
                                <button type="button" class="hs-dot" style="left:{{ $it['x'] }}%;top:{{ $it['y'] }}%" data-hs-dot="{{ $j }}" aria-expanded="false" aria-controls="hs-{{ $b['id'] }}-{{ $j }}" aria-label="{{ $name }}">{!! $plus !!}</button>
                                <div id="hs-{{ $b['id'] }}-{{ $j }}" class="hs-card rounded-2xl border border-slate-200 bg-white p-3 text-slate-900 shadow-xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" style="--x:{{ $it['x'] }}%;--y:{{ $it['y'] }}%"
                                    data-h="{{ $it['x'] > 50 ? 'r' : 'l' }}" data-v="{{ $it['y'] > 55 ? 'b' : 't' }}" data-hs-card="{{ $j }}" role="group" aria-label="{{ $name }}">
                                    @if ($tile)
                                        {{-- في الجوال بطاقة مختصرة بسطر واحد (الزر بجانب الاسم) كي لا تغطي الصورة، وفي الشاشات الأوسع الوصف والزر تحته --}}
                                        @php
                                            $act = fn (string $cls) => $out ? '<span class="'.$cls.' bg-slate-100 font-semibold text-slate-500 dark:bg-slate-800">'.e(__('نفدت الكمية')).'</span>'
                                                : ($tile['add'] ? '<button type="button" class="'.$cls.' bg-brand-600 font-bold text-on-brand hover:bg-brand-700" data-add="'.e($tile['add']).'" data-stock="'.e($tile['stock']).'">'.e(__('أضف للسلة')).'</button>'
                                                : '<a href="'.e($tile['url']).'" class="'.$cls.' bg-brand-600 font-bold text-on-brand hover:bg-brand-700">'.e(__('اختر الخيارات')).'</a>');
                                        @endphp
                                        <div class="flex items-center gap-3">
                                            @if ($tile['img'])<img src="{{ $tile['img'] }}" alt="" class="h-12 w-12 shrink-0 rounded-xl object-cover sm:h-16 sm:w-16" loading="lazy">@endif
                                            <a href="{{ $tile['url'] }}" class="min-w-0 flex-1">
                                                <span class="line-clamp-1 text-sm font-bold sm:line-clamp-2">{{ $name }}</span>
                                                <span class="mt-0.5 block text-sm font-extrabold tabular-nums">{{ $money($price) }} <span class="text-xs font-normal text-slate-500">{{ $cur }}</span>@if ($was) <s class="text-xs font-normal text-slate-400">{{ $money($was) }}</s>@endif</span>
                                            </a>
                                            {!! $act('inline-flex h-10 shrink-0 items-center rounded-xl px-4 text-sm sm:hidden') !!}
                                        </div>
                                        @if ($x = $t($it, 'text'))<p class="mt-2 hidden text-xs leading-6 text-slate-600 sm:block dark:text-slate-300">{{ $x }}</p>@endif
                                        {!! $act('mt-3 hidden h-10 w-full items-center justify-center rounded-xl text-sm sm:flex') !!}
                                    @else
                                        <div class="text-sm font-bold">{{ $name }}</div>
                                        @if ($x = $t($it, 'text'))<p class="mt-1 text-xs leading-6 text-slate-600 dark:text-slate-300">{{ $x }}</p>@endif
                                        @if ($more)<a href="{{ $href($more) }}" @if ($external($more)) target="_blank" rel="noopener" @endif class="mt-2 inline-flex text-sm font-semibold underline underline-offset-4">{{ __('اكتشف المزيد') }}</a>@endif
                                    @endif
                                </div>
                            @endforeach
                        </figure>
                        @if ($hsList)
                            <ol @class(['grid gap-2', 'sm:grid-cols-2' => $b['list'] === 'below', 'sm:grid-cols-2 lg:grid-cols-1' => $b['list'] === 'side'])>
                                @foreach ($spots as $j => $it)
                                    @php $tile = $it['tile']; @endphp
                                    <li>
                                        <button type="button" @class(['flex w-full items-center gap-3 rounded-2xl p-2.5 text-start transition', 'border border-slate-200 bg-white hover:border-slate-400 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-600' => ! $styled, $cardBg => $styled]) data-hs-row="{{ $j }}">
                                            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-slate-900 text-xs font-bold text-white tabular-nums dark:bg-white dark:text-slate-900">{{ $j + 1 }}</span>
                                            @if ($tile && $tile['img'])<img src="{{ $tile['img'] }}" alt="" class="h-11 w-11 shrink-0 rounded-lg object-cover" loading="lazy">@endif
                                            <span class="min-w-0 flex-1">
                                                <span class="block truncate text-sm font-semibold">{{ $tile ? $tile['name'] : $t($it, 'title') }}</span>
                                                @if ($tile)<span class="text-xs tabular-nums {{ $muted }}">{{ $money($tile['offer'] ?? $tile['price']) }} {{ $cur }}</span>@elseif ($x = $t($it, 'text'))<span class="block truncate text-xs {{ $muted }}">{{ $x }}</span>@endif
                                            </span>
                                        </button>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </div>
                @endif
                @break
            @case('builder')
                @include('store.order-builder')
                @break
            @case('shelf')
                @include('store.shelf')
                @break
            @case('divider')
                <div @class(['flex items-center', 'h-4' => $b['height'] === 'sm', 'h-10' => $b['height'] === 'md', 'h-16' => $b['height'] === 'lg']) role="separator" data-divider="{{ $b['rule'] }}">
                    @if ($b['rule'] === 'line')<hr class="w-full border-current opacity-15">@elseif ($b['rule'] === 'dots')<span class="mx-auto tracking-[.6em] opacity-40" aria-hidden="true">• • •</span>@endif
                </div>
                @break
        @endswitch
    </section>
