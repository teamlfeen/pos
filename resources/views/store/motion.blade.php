{{-- حركة واجهة المتجر (TAS-4256): يُضمَّن في رأس الصفحة كي لا تظهر الأقسام ثم تختفي، والسكربت في آخرها.
     العنوان المتحرك يعمل دائمًا (يختاره التاجر لكل عنوان)، وظهور الأقسام والمؤشر والعدّاد حسب «الأسلوب».
     مع تقليل الحركة في الجهاز يبقى كل شيء ظاهرًا وثابتًا، والمتصفح القديم الذي لا يفهم المحددات الحديثة يتجاهل الإخفاء. --}}
@php
    $reveal = $style['reveal'] ?? 'off';
    $cursor = ($style['cursor'] ?? 'off') === 'ring';
    $counter = ($style['counter'] ?? 'off') === 'on';
    $targets = 'main [data-section]:not([data-section] [data-section]):not([data-block] [data-section]), main [data-block]:not([data-section] [data-block]):not([data-block] [data-block])';
@endphp
<script>
    document.documentElement.classList.add('mo-js'@if ($reveal !== 'off'), 'mo-on', 'mo-{{ $reveal }}'@endif);
    // احتياط: إن لم يعمل السكربت لأي سبب تظهر الأقسام كلها بعد لحظات
    setTimeout(() => { if (! window.storeMotion) document.documentElement.classList.add('mo-all'); }, 2500);
</script>
<style>
    [data-anim=rise] .anim-w { display: inline-block }
    /* العدّاد في هامش الصفحة: يتسع الهامش على الجانبين معًا (الرأس والمحتوى والتذييل) فلا يغطي العدّادُ المحتوى ويبقى كل شيء متحاذيًا */
    @media (min-width: 1024px) { html.mo-ctr .lg\:px-8:not(.rounded-xl) { padding-inline: 4.5rem } }
    .anim-rot { display: inline-block; position: relative; text-align: start; white-space: nowrap }
    .anim-rot-w { display: inline-block }
    @media (prefers-reduced-motion: no-preference) {
        html.mo-js:not(.mo-all) [data-anim=rise]:not(.anim-in) .anim-w { opacity: 0; transform: translateY(.55em) rotate(2deg); filter: blur(4px) }
        html.mo-js [data-anim=rise] .anim-w { transition: opacity .7s ease, transform .8s cubic-bezier(.2, .8, .2, 1), filter .7s ease; transition-delay: calc(var(--i, 0) * 85ms) }
        .anim-rot-w { transition: opacity .35s ease, transform .45s cubic-bezier(.2, .8, .2, 1), filter .35s ease }
        .anim-rot-w.is-out { opacity: 0; transform: translateY(-.5em); filter: blur(3px) }
        .anim-rot-w.is-pre { opacity: 0; transform: translateY(.5em); filter: blur(3px); transition: none }
        .anim-caret { display: inline-block; width: 2px; height: .9em; margin-inline-start: 2px; vertical-align: -.08em; background: currentColor; animation: anim-caret .8s steps(1) infinite }
        @keyframes anim-caret { 50% { opacity: 0 } }
        @if ($reveal !== 'off')
            html.mo-on:not(.mo-all) :is({!! $targets !!}):not(.mo-in):not([data-block=scene]) { opacity: 0 }
            html.mo-rise:not(.mo-all) :is({!! $targets !!}):not(.mo-in):not([data-block=scene]) { transform: translateY(var(--mo-y, 2.5rem)) }
            html.mo-zoom:not(.mo-all) :is({!! $targets !!}):not(.mo-in):not([data-block=scene]) { transform: scale(var(--mo-s, .94)) }
            html.mo-on :is({!! $targets !!}) { transition: opacity var(--mo-t, .9s) cubic-bezier(.2, .7, .2, 1), transform calc(var(--mo-t, .9s) * 1.1) cubic-bezier(.2, .7, .2, 1) }
            {{-- القسم الذي فيه مشهد بالتمرير لا يتحرك (يثبت المشهد بالتمرير داخله) --}}
            html.mo-on main [data-section]:has([data-scene]) { opacity: 1 !important; transform: none !important }
        @endif
    }
    @if ($cursor)
        .mo-cursor { position: fixed; top: 0; left: 0; z-index: 2147483000; width: 2.25rem; height: 2.25rem; margin: -1.125rem 0 0 -1.125rem; border: 1.5px solid #fff; border-radius: 9999px; pointer-events: none; mix-blend-mode: difference; opacity: 0;
            transition: width .25s ease, height .25s ease, margin .25s ease, background-color .25s ease, opacity .2s ease, border-width .25s ease; will-change: transform }
        .mo-cursor.is-on { opacity: 1 } .mo-cursor.is-hot { width: 4rem; height: 4rem; margin: -2rem 0 0 -2rem; background: #fff; border-width: 0 } .mo-cursor.is-down { width: 1.75rem; height: 1.75rem; margin: -.875rem 0 0 -.875rem }
    @endif
</style>
@push('scripts')
    @if ($counter)
        {{-- عدّاد الأقسام: يظهر على الشاشات الواسعة حين تكون في الصفحة 3 أقسام فأكثر --}}
        <nav class="pointer-events-auto fixed end-4 top-1/2 z-20 hidden -translate-y-1/2 flex-col items-center gap-2 rounded-full border border-slate-200 bg-white/85 px-1.5 py-3 text-slate-900 shadow-lg backdrop-blur dark:border-slate-700 dark:bg-slate-900/85 dark:text-slate-100" data-mo-counter aria-label="{{ __('أقسام الصفحة') }}" hidden>
            <span class="text-sm font-extrabold tabular-nums" data-mo-now>01</span>
            <span class="h-6 w-px bg-current opacity-25" aria-hidden="true"></span>
            <span class="text-[11px] font-semibold tabular-nums opacity-60" data-mo-total>01</span>
            <span class="mt-1 flex flex-col items-center gap-1.5" data-mo-dots></span>
        </nav>
    @endif
    <script>
        window.storeMotion ??= (() => {
            const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches, html = document.documentElement;
            const seen = (els, fn, opt = { threshold: 0.12, rootMargin: '0px 0px -8% 0px' }) => {
                if (! ('IntersectionObserver' in window)) { els.forEach(fn); return; }
                const io = new IntersectionObserver((list) => list.forEach(x => { if (x.isIntersecting) { io.unobserve(x.target); fn(x.target); } }), opt);
                els.forEach(el => io.observe(el));
            };
            // العناوين المتحركة: تبدأ حين يظهر العنوان
            const titles = () => {
                const all = [...document.querySelectorAll('[data-anim]:not([data-anim-on])')];
                all.forEach(el => el.setAttribute('data-anim-on', ''));
                if (reduce) { all.forEach(el => el.classList.add('anim-in')); return; }
                seen(all, (el) => {
                    const kind = el.dataset.anim;
                    if (kind === 'rise') el.classList.add('anim-in');
                    if (kind === 'type') type(el);
                    if (kind === 'rotate') rotate(el);
                }, { threshold: 0.3 });
            };
            // الكتابة: النص كله في مكانه (فلا يتحرك ما حوله)، والجزء الذي لم يُكتب بعد شفاف
            function type(el) {
                const out = el.querySelector('[data-anim-out]'), text = el.dataset.text;
                const chars = 'Segmenter' in Intl ? [...new Intl.Segmenter().segment(text)].map(s => s.segment) : Array.from(text);
                const esc = (s) => s.replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
                let i = 0; el.classList.add('is-typing');
                const step = () => {
                    i++; const done = chars.slice(0, i).join(''), rest = chars.slice(i).join('');
                    out.innerHTML = esc(done) + '<i class="anim-caret" aria-hidden="true"></i>' + (rest ? `<span style="opacity:0">${esc(rest)}</span>` : '');
                    if (i < chars.length) setTimeout(step, chars[i - 1] === ' ' ? 90 : 38 + Math.random() * 40);
                    else setTimeout(() => { el.classList.remove('is-typing'); out.textContent = text; }, 1600);
                };
                out.innerHTML = `<span style="opacity:0">${esc(text)}</span>`; setTimeout(step, 250);
            }
            // تبديل الكلمات: عرض المكان بعرض أطول كلمة، وكلمة كل 2.4 ثانية
            function rotate(el) {
                const words = JSON.parse(el.dataset.words || '[]'), w = el.querySelector('[data-anim-out]');
                if (words.length < 2) return;
                const probe = w.cloneNode(); probe.style.cssText = 'position:absolute;visibility:hidden;white-space:nowrap'; el.append(probe);
                el.style.minWidth = Math.max(...words.map(x => { probe.textContent = x; return probe.getBoundingClientRect().width; })) + 'px'; probe.remove();
                let k = 0;
                setInterval(() => {
                    if (document.hidden) return;
                    w.classList.add('is-out');
                    setTimeout(() => { k = (k + 1) % words.length; w.textContent = words[k]; w.classList.remove('is-out'); w.classList.add('is-pre'); w.offsetWidth; w.classList.remove('is-pre'); }, 360);
                }, 2400);
            }
            const sections = () => [...document.querySelectorAll(@json($targets))].filter(el => el.offsetHeight > 0);
            function reveal() {
                if (! html.classList.contains('mo-on')) return;
                const list = sections().filter(el => ! el.classList.contains('mo-in'));
                if (reduce) { list.forEach(el => el.classList.add('mo-in')); return; }
                seen(list, (el) => el.classList.add('mo-in'));
            }
            @if ($counter)
                function counter() {
                    const nav = document.querySelector('[data-mo-counter]'), list = sections();
                    if (! nav || list.length < 3 || ! matchMedia('(min-width: 1024px)').matches) return;
                    const pad = (n) => String(n).padStart(2, '0'), now = nav.querySelector('[data-mo-now]'), dots = nav.querySelector('[data-mo-dots]');
                    nav.querySelector('[data-mo-total]').textContent = pad(list.length);
                    dots.innerHTML = list.slice(0, 12).map((_, i) => `<button type="button" class="h-1.5 w-1.5 rounded-full bg-current opacity-30 transition-all hover:opacity-80" data-mo-go="${i}" aria-label="${@json(__('القسم :n')).replace(':n', i + 1)}"></button>`).join('');
                    nav.hidden = false; nav.classList.remove('hidden'); nav.classList.add('flex'); html.classList.add('mo-ctr');
                    const mark = (i) => { now.textContent = pad(i + 1); dots.querySelectorAll('button').forEach((b, j) => { b.classList.toggle('opacity-30', j !== i); b.classList.toggle('h-4', j === i); b.setAttribute('aria-current', j === i ? 'true' : 'false'); }); };
                    mark(0);
                    if ('IntersectionObserver' in window) {
                        const io = new IntersectionObserver((xs) => xs.forEach(x => { if (x.isIntersecting) mark(list.indexOf(x.target)); }), { rootMargin: '-45% 0px -45% 0px' });
                        list.forEach(el => io.observe(el));
                    }
                    dots.addEventListener('click', (e) => { const b = e.target.closest('[data-mo-go]'); if (b) list[+b.dataset.moGo].scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' }); });
                }
            @endif
            @if ($cursor)
                // المؤشر: يتبع الفأرة بنعومة، ويكبر فوق ما يُضغط. على سطح المكتب بالفأرة فقط
                function cursor() {
                    if (reduce || ! matchMedia('(hover: hover) and (pointer: fine)').matches || ! matchMedia('(min-width: 1024px)').matches) return;
                    const c = document.createElement('div'); c.className = 'mo-cursor'; c.setAttribute('aria-hidden', 'true'); document.body.append(c);
                    let x = -100, y = -100, cx = x, cy = y, raf = 0;
                    const tick = () => { cx += (x - cx) * 0.22; cy += (y - cy) * 0.22; c.style.transform = `translate3d(${cx}px, ${cy}px, 0)`; raf = Math.abs(x - cx) + Math.abs(y - cy) > 0.3 ? requestAnimationFrame(tick) : 0; };
                    addEventListener('pointermove', (e) => { if (e.pointerType !== 'mouse') return; x = e.clientX; y = e.clientY; c.classList.add('is-on'); c.classList.toggle('is-hot', !! e.target.closest('a, button, [role=button], label, summary, select, [data-hs-dot], .store-card')); if (! raf) raf = requestAnimationFrame(tick); }, { passive: true });
                    document.addEventListener('pointerleave', () => c.classList.remove('is-on'));
                    addEventListener('pointerdown', () => c.classList.add('is-down')); addEventListener('pointerup', () => c.classList.remove('is-down'));
                }
            @endif
            const boot = () => { titles(); reveal(); @if ($counter) counter(); @endif @if ($cursor) cursor(); @endif };
            document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', boot) : boot();
            return { titles, reveal };
        })();
    </script>
@endpush
