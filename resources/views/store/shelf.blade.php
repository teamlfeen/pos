{{-- الرف الدوّار (TAS-4276، فكرة ريل «Crema Spiral»): المنتجات تقف على رف منحنٍ (قطع مكافئ، أدناه في الوسط)، والنشط في المنتصف أكبر وأقرب،
     واسمه على مسار منحنٍ فوقه، وسعره وزر السلة تحته. يدور بالسحب أو الأسهم أو النقر على منتج جانبي، وتلقائيًا إن اختار التاجر (ويتوقف مع اللمس والتمرير بعيدًا وتقليل الحركة).
     المدخلات: $b القسم بعد التجهيز (tiles من الكتالوج)، و$title و$T و$h و$muted و$money و$cur و$t و$btnClass و$href و$external --}}
@php
    $tiles = $b['tiles'];
    $initial = fn (string $s) => mb_substr(trim($s), 0, 1);
    // مواضع الزخرفة ثابتة (بالنسبة المئوية) كي لا تتبدل بين زيارة وأخرى، ولكل عنصر مدة وتأخير وحجم
    // وكلها في أعلى القسم وجانبيه، بعيدة عن السعر والأزرار
    $decos = [[5, 16, 1.1, 7, 0], [14, 46, .8, 9, 1.2], [28, 6, .6, 8, .6], [55, 20, .7, 10, 2], [72, 4, 1, 7.5, .3], [88, 44, .9, 8.5, 1.6], [94, 14, .65, 9.5, .9], [40, 52, .5, 11, 2.4]];
    $deco = [
        'beans' => '<svg viewBox="0 0 24 32" aria-hidden="true"><ellipse cx="12" cy="16" rx="10" ry="14" fill="#5b3a24"/><ellipse cx="9" cy="12" rx="4" ry="6" fill="#7a4e30" opacity=".6"/><path d="M12 3c-4 6 4 12 0 26" stroke="#2c1a0f" stroke-width="2.2" fill="none" stroke-linecap="round"/></svg>',
        'leaves' => '<svg viewBox="0 0 24 32" aria-hidden="true"><path d="M12 2C3 10 3 22 12 30 21 22 21 10 12 2z" fill="#4d7c4a"/><path d="M12 5v24" stroke="#2f5230" stroke-width="1.6" fill="none"/></svg>',
        'sparks' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 1l2.6 8.4L23 12l-8.4 2.6L12 23l-2.6-8.4L1 12l8.4-2.6z" fill="currentColor"/></svg>',
    ][$b['deco']] ?? null;
    $arc = 'sh-arc-'.$b['id'];
@endphp
@once
<style>
    /* المسرح: المنتجات مطلقة الموضع يحركها السكربت على الرف، والسحب الأفقي له، والتمرير العمودي للصفحة */
    .sh-stage { position: relative; height: clamp(18rem, 40vw, 29rem); touch-action: pan-y; user-select: none; -webkit-user-select: none; cursor: grab }
    .sh-stage.is-drag { cursor: grabbing }
    .sh-ledge { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; pointer-events: none }
    .sh-item { position: absolute; left: 50%; top: 0; width: clamp(9.5rem, 18vw, 12.5rem); transform-origin: 50% 100%; transition: transform .7s cubic-bezier(.2, .8, .2, 1), opacity .5s ease, filter .5s ease; will-change: transform; -webkit-tap-highlight-color: transparent }
    .sh-item img, .sh-item .sh-init { display: block; width: 100%; aspect-ratio: 4 / 5; object-fit: cover; border-radius: 1.25rem; background: #fff; box-shadow: 0 26px 30px -18px rgba(0, 0, 0, .7), 0 0 0 1px rgba(255, 255, 255, .06); -webkit-user-drag: none; pointer-events: none }
    .sh-item .sh-init { display: grid; place-items: center; border-radius: 1.25rem; font-size: 2.5rem; font-weight: 800; background: var(--color-brand-600); color: var(--color-on-brand, #fff) }
    .sh-item:focus-visible { outline: 2px solid currentColor; outline-offset: 6px; border-radius: 1rem }
    .sh-name { font-weight: 800; fill: currentColor; transition: opacity .35s ease }
    .sh-name.is-out { opacity: 0 }
    .sh-deco { position: absolute; z-index: 0; width: calc(1.6rem * var(--k)); pointer-events: none; opacity: .9; animation: sh-float var(--d) ease-in-out var(--w) infinite alternate }
    .sh-deco svg { display: block; width: 100%; height: auto }
    @keyframes sh-float { from { transform: translateY(-8px) rotate(-14deg) } to { transform: translateY(10px) rotate(18deg) } }
    .sh-info[hidden] { display: none }
    .sh-info { animation: sh-in .45s ease }
    @keyframes sh-in { from { opacity: 0; transform: translateY(6px) } }
    .sh-dot { width: .5rem; height: .5rem; border-radius: 9999px; background: currentColor; opacity: .3; transition: width .3s ease, opacity .3s ease }
    .sh-dot[aria-current="true"] { width: 1.5rem; opacity: .9 }
    @media (prefers-reduced-motion: reduce) { .sh-item, .sh-name { transition: none } .sh-deco, .sh-info { animation: none } }
</style>
<script>
    window.storeShelf ??= (() => {
        const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
        const init = root => {
            const stage = root.querySelector('[data-sh-stage]'), items = [...root.querySelectorAll('[data-sh-item]')], infos = [...root.querySelectorAll('[data-sh-info]')];
            const dots = [...root.querySelectorAll('[data-sh-dot]')], name = root.querySelector('[data-sh-name]'), n = items.length, rtl = getComputedStyle(root).direction === 'rtl';
            let at = 0, timer = 0, idle = 0, seen = true;
            // الاسم على المسار المنحني كلمةً كلمة (TAS-4280): WebKit (سفاري) يرسم حروف textPath منفصلة فتتفكك العربية وتنعكس،
            // والحروف العربية لا تتصل إلا داخل الكلمة، فكل كلمة نص عادي يُشكَّل كاملًا ثم يوضع ويُدار على المنحنى (يعمل في كل المتصفحات).
            // ترتيب الكلمات من اليمين حين يكون الاسم عربيًا، والاسم الطويل يصغر خطه حتى يتسع له المسار (90٪ من طوله)
            const arc = root.querySelector('[data-sh-arc]'), text = name?.parentNode, words = root.querySelector('[data-sh-words]'), NS = 'http://www.w3.org/2000/svg';
            const fit = () => {
                if (!text || !arc || !words || !arc.getPointAtLength) return;
                const parts = name.textContent.trim().split(/\s+/).filter(Boolean), ar = /[\u0590-\u08ff\ufb1d-\ufdff\ufe70-\ufeff]/;
                let fs = 34;
                const els = parts.map(w => { const t = document.createElementNS(NS, 'text'); t.textContent = w; t.setAttribute('text-anchor', 'middle'); t.setAttribute('font-size', fs); t.setAttribute('direction', ar.test(w) ? 'rtl' : 'ltr'); t.style.unicodeBidi = 'embed'; return t; });
                words.replaceChildren(...els);
                let widths = els.map(t => t.getComputedTextLength()), gapW = fs * .28;
                const L = arc.getTotalLength(), total = () => widths.reduce((a, b) => a + b, 0) + gapW * (els.length - 1);
                if (total() > L * .9) { const k = L * .9 / total(); fs *= k; gapW *= k; widths = widths.map(w => w * k); els.forEach(t => t.setAttribute('font-size', fs.toFixed(1))); }
                const order = ar.test(name.textContent) ? els.map((_, i) => i).reverse() : els.map((_, i) => i);
                let pos = (L - total()) / 2;
                order.forEach(i => {
                    const mid = pos + widths[i] / 2, pt = arc.getPointAtLength(mid), a = arc.getPointAtLength(Math.max(0, mid - 2)), b = arc.getPointAtLength(Math.min(L, mid + 2));
                    els[i].setAttribute('transform', `translate(${pt.x.toFixed(1)} ${pt.y.toFixed(1)}) rotate(${(Math.atan2(b.y - a.y, b.x - a.x) * 180 / Math.PI).toFixed(1)}) translate(0 -10)`);
                    pos += widths[i] + gapW;
                });
                text.style.visibility = 'hidden';
            };
            fit(); document.fonts?.ready.then(fit);
            // الفرق الدائري بين المنتج والنشط في المجال [-n/2، n/2]، فيدور الرف بلا نهاية
            const gap = i => { let d = i - at; if (d > n / 2) d -= n; if (d < -n / 2) d += n; return d; };
            function layout() {
                const w = stage.clientWidth, h = stage.clientHeight, phone = w < 640, step = w * (phone ? .4 : .19), half = w * .6;
                items.forEach((el, i) => {
                    const d = gap(i), x = d * step * (rtl ? -1 : 1), far = Math.abs(d);
                    // القاعدة على منحنى الرف نفسه في .sh-ledge: y = 80٪ - 40٪ × (x / 60٪ من العرض)²
                    const y = h * (.8 - .4 * Math.min(1.6, (x / half) ** 2));
                    const s = Math.max(.42, 1 - far * (phone ? .3 : .17));
                    el.style.transform = `translate(calc(-50% + ${x.toFixed(1)}px), calc(${y.toFixed(1)}px - 100%)) scale(${s.toFixed(3)})`;
                    el.style.zIndex = String(20 - Math.round(far * 2));
                    el.style.opacity = far > (phone ? 1.6 : 2.6) ? '0' : String(1 - far * .12);
                    el.style.filter = far ? `brightness(${(1 - far * .14).toFixed(2)})` : '';
                    el.style.pointerEvents = far > (phone ? 1.6 : 2.6) ? 'none' : '';
                    el.tabIndex = d === 0 ? 0 : -1;
                    el.setAttribute('aria-current', d === 0 ? 'true' : 'false');
                });
            }
            function go(i, user) {
                at = (i % n + n) % n;
                layout();
                infos.forEach((el, j) => el.hidden = j !== at);
                dots.forEach((el, j) => el.setAttribute('aria-current', j === at ? 'true' : 'false'));
                const shown = words || name;
                if (name) { shown.classList.add('is-out'); setTimeout(() => { name.textContent = items[at].dataset.name; fit(); shown.classList.remove('is-out'); }, reduce ? 0 : 180); }
                if (user) { idle = Date.now(); }
            }
            const auto = +root.dataset.auto * 1000;
            const tick = () => { if (seen && !document.hidden && Date.now() - idle > Math.max(auto, 8000) && !root.matches(':hover, :focus-within')) go(at + 1); };
            if (auto && !reduce && n > 1) timer = setInterval(tick, auto);
            new IntersectionObserver(es => es.forEach(e => seen = e.isIntersecting)).observe(root);
            root.querySelector('[data-sh-prev]')?.addEventListener('click', () => go(at - 1, true));
            root.querySelector('[data-sh-next]')?.addEventListener('click', () => go(at + 1, true));
            dots.forEach((el, j) => el.addEventListener('click', () => go(j, true)));
            // المنتج الجانبي يصير نشطًا بالنقر، والنشط يفتح صفحته
            items.forEach((el, i) => el.addEventListener('click', e => { if (gap(i) !== 0 || stage.dataset.dragged) { e.preventDefault(); if (!stage.dataset.dragged) go(i, true); } }));
            root.addEventListener('keydown', e => { if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { e.preventDefault(); go(at + ((e.key === 'ArrowRight') !== rtl ? 1 : -1), true); } });
            // السحب: كل عرض خطوة منتج واحد، وأي سحب يُلغي نقرة الرابط
            let x0 = null;
            stage.addEventListener('pointerdown', e => { x0 = e.clientX; delete stage.dataset.dragged; idle = Date.now(); });
            stage.addEventListener('pointermove', e => { if (x0 !== null && Math.abs(e.clientX - x0) > 8) { stage.dataset.dragged = '1'; stage.classList.add('is-drag'); } });
            const end = e => {
                if (x0 === null) return;
                const dx = e.clientX - x0, step = stage.clientWidth * (stage.clientWidth < 640 ? .4 : .19), k = Math.round(dx / Math.max(40, step * .6));
                x0 = null; stage.classList.remove('is-drag');
                if (k) go(at + (rtl ? k : -k), true);
                setTimeout(() => delete stage.dataset.dragged, 0);
            };
            stage.addEventListener('pointerup', end); stage.addEventListener('pointercancel', end); stage.addEventListener('pointerleave', end);
            addEventListener('resize', layout);
            go(0);
            return () => clearInterval(timer);
        };
        const boot = () => document.querySelectorAll('[data-shelf]:not([data-sh-on])').forEach(el => { el.dataset.shOn = '1'; init(el); });
        document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', boot) : boot();
        return { boot };
    })();
</script>
@endonce
@if ($title)<{{ $h }} class="mb-2 text-2xl font-extrabold tracking-tight sm:text-4xl">{{ $T }}</{{ $h }}>@endif
@if ($x = $t($b, 'text'))<p class="mx-auto mb-2 max-w-2xl {{ $muted }}">{{ $x }}</p>@endif
@if ($tiles->isEmpty())
    @if ($preview || \App\Services\StoreThemes::editing())<div class="mt-4 rounded-2xl border border-dashed border-current/30 p-6 text-center text-sm opacity-70">{{ __('اختر منتجات لتظهر على الرف.') }}</div>@endif
@else
    <div class="relative mx-auto max-w-6xl outline-none" data-shelf="{{ $b['id'] }}" data-auto="{{ $b['auto'] }}" tabindex="-1" role="region" aria-roledescription="{{ __('رف دوّار') }}" aria-label="{{ $title ?: __('رف دوّار') }}">
        @if ($deco)
            @foreach ($decos as [$x, $y, $k, $d, $w])
                <span @class(['sh-deco', 'text-accent-600' => $b['deco'] === 'sparks']) style="left:{{ $x }}%;top:{{ $y }}%;--k:{{ $k }};--d:{{ $d }}s;--w:-{{ $w }}s" aria-hidden="true">{!! $deco !!}</span>
            @endforeach
        @endif
        {{-- اسم المنتج النشط على مسار منحنٍ فوق الرف --}}
        <svg class="relative z-30 mx-auto block w-full max-w-xl" viewBox="0 0 600 120" aria-hidden="true">
            <path id="{{ $arc }}" data-sh-arc d="M50 112 Q300 -6 550 112" fill="none" stroke="currentColor" stroke-opacity=".28" stroke-width="1.5" stroke-dasharray="2 7" stroke-linecap="round"/>
            <circle cx="550" cy="112" r="4" fill="currentColor" opacity=".7"/>
            <text class="sh-name" font-size="34" dy="-10"><textPath href="#{{ $arc }}" startOffset="50%" text-anchor="middle" data-sh-name>{{ $tiles[0]['name'] }}</textPath></text>
            <g class="sh-name" data-sh-words></g>
        </svg>
        <div class="sh-stage -mt-6 sm:-mt-10" data-sh-stage>
            {{-- الرف: قطع مكافئ أدناه في الوسط، وسطحه بتدرج خفيف تحته --}}
            <svg class="sh-ledge" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <defs><linearGradient id="{{ $arc }}-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="currentColor" stop-opacity=".16"/><stop offset="1" stop-color="currentColor" stop-opacity="0"/></linearGradient></defs>
                <path d="M-10 40 Q50 120 110 40 L110 100 L-10 100 Z" fill="url(#{{ $arc }}-g)"/>
                <path d="M-10 40 Q50 120 110 40" fill="none" stroke="currentColor" stroke-opacity=".45" stroke-width="2.5" vector-effect="non-scaling-stroke"/>
            </svg>
            @foreach ($tiles as $i => $tile)
                <a href="{{ $tile['url'] }}" class="sh-item" data-sh-item="{{ $i }}" data-name="{{ $tile['name'] }}" aria-label="{{ $tile['name'] }}" draggable="false">
                    @if ($tile['img'])<img src="{{ $tile['img'] }}" alt="" loading="{{ $i < 4 ? 'eager' : 'lazy' }}" draggable="false">@else<span class="sh-init">{{ $initial($tile['name']) }}</span>@endif
                </a>
            @endforeach
        </div>
        {{-- سعر النشط وزر السلة، بين سهمي التدوير --}}
        <div class="relative z-30 -mt-6 flex items-center justify-center gap-3 sm:mt-2 sm:gap-6">
            <button type="button" class="grid h-11 w-11 shrink-0 place-items-center rounded-full border border-current/25 transition hover:bg-current/10" data-sh-prev aria-label="{{ __('المنتج السابق') }}">
                <svg class="h-5 w-5 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
            </button>
            <div class="min-w-0 max-w-xs flex-1 text-center" aria-live="polite">
                @foreach ($tiles as $i => $tile)
                    @php
                        $price = $tile['offer'] ?? $tile['price'];
                        $was = $tile['offer'] !== null ? ($tile['price'] > $tile['offer'] ? $tile['price'] : null) : ($tile['was'] ?? null);
                        $out = $tile['stock'] !== null && $tile['stock'] <= 0;
                    @endphp
                    <div class="sh-info flex flex-col items-center gap-2" data-sh-info="{{ $i }}" @if ($i) hidden @endif>
                        <span class="sr-only">{{ $tile['name'] }}</span>
                        <span class="text-lg font-extrabold tabular-nums">{{ $money($price) }} <span class="text-sm font-medium opacity-70">{{ $cur }}</span>@if ($was) <s class="text-sm font-normal opacity-60">{{ $money($was) }}</s>@endif</span>
                        @if ($out)
                            <span class="inline-flex h-10 items-center rounded-full border border-current/25 px-5 text-sm font-semibold opacity-70">{{ __('نفدت الكمية') }}</span>
                        @elseif ($tile['add'])
                            {{-- بعد الإضافة يصير الزر عدادًا كما في بطاقات المشهد (طلب حسن IMG_6880، TAS-4280) --}}
                            @include('store.stepper', ['id' => $tile['add'], 'stock' => $tile['stock'], 'label' => __('أضف للسلة'),
                                'icon' => '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
                                'addClass' => 'inline-flex h-10 items-center gap-1.5 rounded-full px-5 text-sm font-bold '.$btnClass,
                                'ctlClass' => 'inline-flex h-10 min-w-36 items-center justify-between gap-1 rounded-full px-1 text-sm font-bold '.$btnClass, 'stepClass' => 'grid h-8 w-8 shrink-0 place-items-center rounded-full hover:bg-current/15'])
                        @else
                            <a href="{{ $tile['url'] }}" class="inline-flex h-10 items-center rounded-full px-5 text-sm font-bold {{ $btnClass }}" data-product-link data-quick="{{ $tile['pid'] }}">{{ __('اختر الخيارات') }}</a>
                        @endif
                    </div>
                @endforeach
            </div>
            <button type="button" class="grid h-11 w-11 shrink-0 place-items-center rounded-full border border-current/25 transition hover:bg-current/10" data-sh-next aria-label="{{ __('المنتج التالي') }}">
                <svg class="h-5 w-5 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
            </button>
        </div>
        @if ($tiles->count() > 1)
            <div class="mt-4 flex justify-center gap-1.5">
                @foreach ($tiles as $i => $tile)<button type="button" class="sh-dot" data-sh-dot="{{ $i }}" aria-label="{{ $tile['name'] }}" aria-current="{{ $i ? 'false' : 'true' }}"></button>@endforeach
            </div>
        @endif
        @if (($bt = $t($b, 'button')) && $b['link'])
            <a href="{{ $href($b['link']) }}" @if ($external($b['link'])) target="_blank" rel="noopener" @endif class="mt-6 inline-flex h-12 items-center gap-2 rounded-full px-7 text-sm font-bold {{ $btnClass }}">{{ $bt }}
                <svg class="h-4 w-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
        @endif
    </div>
@endif
