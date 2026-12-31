{{-- اصنع طلبك (TAS-4258، فكرة ريل «اسحب المفضلة إلى العلبة»): رف منتجات، ووعاء بالشكل الذي اختاره التاجر (علبة بخانات، أو طبق دائري، أو كيس يمتلئ)،
     وعرض للمجموع (آلة كاشير، أو فاتورة تُطبع، أو شريط بسيط)، وزر يضيف الوعاء كله إلى السلة بملاحظة باسم القسم.
     يضع العميل المنتج بالضغط أو بالسحب (بالفأرة مباشرة، وباللمس بعد ضغطة مطوّلة كي لا يتعطل التمرير)، ويزيله بالضغط على خانته.
     المدخلات: $b القسم بعد التجهيز (tiles من الكتالوج، كلها تُضاف مباشرة)، و$title و$T و$h و$muted و$money و$cur --}}
@php
    $tiles = $b['tiles'];
    $n = $b['slots'];
    $cols = [3 => 3, 4 => 2, 6 => 3, 8 => 4, 9 => 3, 12 => 4][$n] ?? 3;
    $shapeName = __(\App\Services\StorePageBlocks::BUILDER_SHAPES[$b['shape']]);
    $note = __('ضمن «:name»', ['name' => $title ?: $shapeName]);
    $btn = $t($b, 'button') ?: ($b['shape'] === 'box' ? __('أضف العلبة إلى السلة') : ($b['shape'] === 'plate' ? __('أضف الطبق إلى السلة') : __('أضف الكيس إلى السلة')));
    $words = [
        'add' => __('ضع :name في الطلب'), 'remove' => __('أزل :name'), 'empty' => __('خانة فارغة'),
        'full' => ['box' => __('امتلأت العلبة'), 'plate' => __('امتلأ الطبق'), 'bag' => __('امتلأ الكيس')][$b['shape']],
        'left' => __('بقي :n'), 'done' => ['box' => __('أُضيفت العلبة إلى السلة'), 'plate' => __('أُضيف الطبق إلى السلة'), 'bag' => __('أُضيف الكيس إلى السلة')][$b['shape']],
        'stock' => __('المتوفر :n فقط'), 'ready' => ['box' => __('العلبة جاهزة'), 'plate' => __('الطبق جاهز'), 'bag' => __('الكيس جاهز')][$b['shape']],
    ];
    $initial = fn (string $s) => mb_substr(trim($s), 0, 1);
@endphp
@once
<style>
    /* الرف: صف يتمرر أفقيًا في الجوال، وشبكة على الشاشات الواسعة */
    .bk-item { -webkit-touch-callout: none; user-select: none; -webkit-user-select: none; touch-action: manipulation; transition: transform .2s ease, border-color .2s ease, box-shadow .2s ease }
    .bk-item:hover:not(:disabled) { transform: translateY(-3px); box-shadow: 0 12px 24px -12px rgba(15, 23, 42, .35) }
    .bk-item:active:not(:disabled) { transform: scale(.97) }
    .bk-item img { pointer-events: none; -webkit-user-drag: none }
    .bk-item.is-lift { opacity: .45; transform: scale(.95) }
    .bk-ghost { position: fixed; z-index: 2147483001; width: 4.5rem; height: 4.5rem; margin: -2.25rem 0 0 -2.25rem; border-radius: 9999px; overflow: hidden; pointer-events: none; box-shadow: 0 18px 40px -10px rgba(0, 0, 0, .45); transform: rotate(-6deg) scale(1.08); background: #fff }
    .bk-ghost img, .bk-fly img { width: 100%; height: 100%; object-fit: cover }
    .bk-fly { position: fixed; z-index: 2147483001; border-radius: 9999px; overflow: hidden; pointer-events: none; background: #fff; box-shadow: 0 14px 30px -10px rgba(0, 0, 0, .45) }
    .bk-init { display: grid; place-items: center; width: 100%; height: 100%; font-weight: 800; font-size: 1.4em; background: var(--color-brand-600); color: var(--color-on-brand, #fff) }
    /* الوعاء: الخانة الفارغة إطار متقطع، والممتلئة صورة المنتج تقفز إليها */
    .bk-slot { position: relative; display: grid; place-items: center; border-radius: 1rem; transition: background .2s ease, box-shadow .2s ease }
    .bk-slot:empty::after { content: ''; width: 34%; aspect-ratio: 1; border-radius: 9999px; border: 2px dashed currentColor; opacity: .22 }
    .bk-slot > .bk-in { width: 82%; aspect-ratio: 1; border-radius: 9999px; overflow: hidden; background: #fff; box-shadow: 0 8px 18px -8px rgba(0, 0, 0, .5); animation: bk-pop .45s cubic-bezier(.3, 1.6, .5, 1) }
    .bk-slot > .bk-in img { width: 100%; height: 100%; object-fit: cover; pointer-events: none }
    .bk-slot.is-out > .bk-in { animation: bk-out .25s ease forwards }
    @keyframes bk-pop { 0% { transform: scale(.3) translateY(-40%); opacity: 0 } 100% { transform: none; opacity: 1 } }
    @keyframes bk-out { to { transform: scale(.2); opacity: 0 } }
    [data-builder].is-over [data-bk-box] { outline: 3px dashed var(--color-brand-600); outline-offset: 6px }
    [data-bk-box] { transition: outline-color .2s ease, transform .5s cubic-bezier(.2, .8, .2, 1), opacity .4s ease }
    [data-builder].is-ship [data-bk-box] { transform: translateY(-1.5rem) scale(.92); opacity: 0 }
    /* العلبة: جدران بلون المتجر وبطانة ورقية، ومنظور خفيف على سطح المكتب */
    .bk-box { border-radius: 1.25rem; padding: .7rem; background: var(--color-brand-600); box-shadow: inset 0 -10px 0 rgba(0, 0, 0, .18), 0 24px 40px -24px rgba(0, 0, 0, .55) }
    .bk-box .bk-slot { aspect-ratio: 1; background: #f5efe6; color: #6b5a45; box-shadow: inset 0 3px 10px rgba(0, 0, 0, .16) }
    .dark .bk-box .bk-slot { background: #2b2620; color: #d9c8b0 }
    @media (min-width: 1024px) { .bk-box { transform: perspective(1100px) rotateX(14deg) } [data-builder].is-ship .bk-box { transform: perspective(1100px) rotateX(14deg) translateY(-1.5rem) scale(.92) } }
    .bk-box.is-full { animation: bk-wiggle .6s ease }
    @keyframes bk-wiggle { 30% { transform: perspective(1100px) rotateX(14deg) rotate(-1.2deg) } 60% { transform: perspective(1100px) rotateX(14deg) rotate(1deg) } }
    /* الطبق: حافة دائرية والخانات على محيطه */
    .bk-plate { position: relative; width: min(100%, 22rem); aspect-ratio: 1; margin-inline: auto; border-radius: 9999px; background: radial-gradient(circle at 50% 45%, #fff 0 52%, #f1f5f9 53% 62%, #e2e8f0 63% 100%); box-shadow: 0 24px 40px -20px rgba(0, 0, 0, .45), inset 0 0 0 6px rgba(255, 255, 255, .6) }
    .dark .bk-plate { background: radial-gradient(circle at 50% 45%, #1e293b 0 52%, #0f172a 53% 62%, #111827 63% 100%); box-shadow: 0 24px 40px -20px rgba(0, 0, 0, .8), inset 0 0 0 6px rgba(255, 255, 255, .06) }
    .bk-plate .bk-slot { position: absolute; width: var(--s); aspect-ratio: 1; left: var(--x); top: var(--y); margin: calc(var(--s) / -2) 0 0 calc(var(--s) / -2); border-radius: 9999px; color: #64748b }
    .bk-plate .bk-slot > .bk-in { width: 100% }
    .bk-plate-mid { position: absolute; inset: 37%; display: grid; place-items: center; text-align: center; border-radius: 9999px; font-size: .75rem; font-weight: 700; color: #64748b }
    .bk-plate.is-full { animation: bk-spin .9s cubic-bezier(.2, .8, .2, 1) }
    @keyframes bk-spin { from { transform: rotate(-24deg) } to { transform: none } }
    /* الكيس: كيس ورقي بلون المتجر بمقبض، والمنتجات تسقط فيه من الأعلى وتتكدس */
    .bk-bag { position: relative; width: min(100%, 19rem); margin: 2.25rem auto 0 }
    .bk-bag::before { content: ''; position: absolute; left: 30%; right: 30%; top: -2rem; height: 3rem; border: 6px solid var(--color-brand-700, #27272a); border-bottom: 0; border-radius: 9999px 9999px 0 0 }
    .bk-bag-body { position: relative; display: grid; align-content: end; gap: .4rem; min-height: 15rem; padding: 1rem 1.1rem 1.3rem; background: var(--color-brand-600); color: var(--color-on-brand, #fff); clip-path: polygon(4% 0, 96% 0, 100% 100%, 0 100%); border-radius: .4rem; box-shadow: inset 0 14px 0 rgba(0, 0, 0, .18) }
    .bk-bag .bk-slot { aspect-ratio: 1; border-radius: 9999px } .bk-bag .bk-slot:empty::after { content: none }
    .bk-bag .bk-slot > .bk-in { width: 100%; animation: bk-drop .6s cubic-bezier(.3, 1.4, .5, 1) }
    @keyframes bk-drop { 0% { transform: translateY(-260%) rotate(-25deg); opacity: 0 } 60% { opacity: 1 } 100% { transform: none } }
    .bk-bag-tag { position: absolute; inset-inline: 0; top: 1.4rem; text-align: center; font-weight: 800; letter-spacing: .04em; opacity: .9 }
    .bk-bag.is-full .bk-bag-body { animation: bk-bounce .5s ease }
    @keyframes bk-bounce { 40% { transform: translateY(-6px) } 70% { transform: translateY(2px) } }
    /* آلة الكاشير: الشاشة تومض وتخرج الفاتورة من أعلاها، والدرج ينفتح مع كل منتج */
    .bk-reg { display: flex; flex-direction: column; width: min(100%, 19rem); margin: 1.2rem auto 0 }
    .bk-reg-paper { align-self: center; width: 56%; height: calc(.9rem + var(--lines, 0) * .95rem); max-height: 4.7rem; margin-bottom: -.6rem; overflow: hidden; padding: .3rem .5rem .6rem; background: #fff; color: #334155; border-radius: .3rem .3rem 0 0; font: 600 .62rem/1rem ui-monospace, SFMono-Regular, Menlo, monospace; box-shadow: 0 -2px 8px rgba(0, 0, 0, .12); transition: height .4s cubic-bezier(.2, .8, .2, 1); display: flex; flex-direction: column; justify-content: flex-end }
    .bk-reg-paper span { display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis }
    .bk-reg-body { position: relative; z-index: 1; border-radius: 1.4rem 1.4rem .8rem .8rem; padding: .8rem; background: var(--color-brand-600); color: var(--color-on-brand, #fff); box-shadow: inset 0 -8px 0 rgba(0, 0, 0, .2), 0 18px 30px -18px rgba(0, 0, 0, .6) }
    .bk-reg-screen { display: flex; align-items: baseline; justify-content: space-between; gap: .5rem; border-radius: .7rem; padding: .55rem .8rem; background: #0b0f0c; color: #e5f9e7; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; box-shadow: inset 0 2px 8px rgba(0, 0, 0, .8); transition: background .15s ease }
    .bk-reg.is-ring .bk-reg-screen { background: #1d3b23 }
    .bk-reg-keys { display: grid; grid-template-columns: repeat(6, 1fr); gap: .35rem; margin-top: .65rem }
    .bk-reg-keys i { height: .75rem; border-radius: .3rem; background: color-mix(in srgb, var(--color-on-brand, #fff) 85%, transparent); box-shadow: 0 2px 0 rgba(0, 0, 0, .25) }
    .bk-reg.is-ring .bk-reg-keys i:nth-child(3n+1) { transform: translateY(2px); box-shadow: none }
    .bk-reg-drawer { position: relative; height: 1.4rem; margin: 0 .6rem; border-radius: 0 0 .7rem .7rem; background: var(--color-brand-700, #27272a); box-shadow: 0 10px 18px -10px rgba(0, 0, 0, .6) }
    .bk-reg-drawer::after { content: ''; position: absolute; left: 42%; right: 42%; top: .5rem; height: .3rem; border-radius: 9999px; background: rgba(255, 255, 255, .5) }
    .bk-reg.is-ring .bk-reg-drawer { animation: bk-drawer .7s cubic-bezier(.2, .8, .2, 1) }
    @keyframes bk-drawer { 35% { transform: translateY(.7rem) } }
    /* الفاتورة: ورقة بحافة مسننة، وكل سطر جديد يُطبع من الأعلى */
    .bk-rcpt { position: relative; width: min(100%, 19rem); margin: 1rem auto 0; padding: 1rem 1.1rem 1.6rem; background: #fffdf8; color: #1e293b; font: 500 .8rem/1.4rem ui-monospace, SFMono-Regular, Menlo, monospace;
        -webkit-mask: conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) 50% / 14px 100%; mask: conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) 50% / 14px 100%; filter: drop-shadow(0 10px 14px rgba(0, 0, 0, .18)) }
    .bk-rcpt-line { display: flex; gap: .5rem; animation: bk-print .4s ease } .bk-rcpt-line b { margin-inline-start: auto; font-weight: 700; white-space: nowrap }
    .bk-rcpt-line span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
    @keyframes bk-print { from { transform: translateY(-.6rem); opacity: 0 } }
    .bk-rcpt hr { border: 0; border-top: 1.5px dashed #94a3b8; margin: .5rem 0 }
    .bk-go:not(:disabled) { animation: bk-glow 1.8s ease-in-out infinite }
    @keyframes bk-glow { 50% { box-shadow: 0 0 0 6px color-mix(in srgb, var(--color-brand-600) 22%, transparent) } }
    @media (prefers-reduced-motion: reduce) {
        .bk-slot > .bk-in, .bk-bag .bk-slot > .bk-in, .bk-rcpt-line, .bk-go:not(:disabled), .bk-box.is-full, .bk-plate.is-full, .bk-bag.is-full .bk-bag-body, .bk-reg.is-ring .bk-reg-drawer { animation: none }
        .bk-item, [data-bk-box], .bk-reg-paper { transition: none }
        @media (min-width: 1024px) { .bk-box, [data-builder].is-ship .bk-box { transform: none } }
    }
</style>
<script>
    window.storeBuilder ??= (() => {
        const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
        const fmt = v => (+v).toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
        const thumb = it => it.img ? `<img src="${esc(it.img)}" alt="">` : `<span class="bk-init">${esc(it.init)}</span>`;
        const say = (box, text) => { const live = box.querySelector('[data-bk-live]'); if (live) live.textContent = text; window.Cart?.toast(text); };
        const state = new WeakMap();

        function boot(box) {
            if (state.has(box)) return state.get(box);
            const W = JSON.parse(box.dataset.bkT), n = +box.dataset.slots, full = box.dataset.fill === 'full';
            const items = {}; box.querySelectorAll('[data-bk-item]').forEach(b => { items[b.dataset.bkItem] = { id: b.dataset.bkItem, name: b.dataset.name, price: +b.dataset.price, stock: b.dataset.stock === '' ? null : +b.dataset.stock, img: b.dataset.img || '', init: b.dataset.init }; });
            const KEY = 'bk.' + box.dataset.builder;
            let slots = Array(n).fill(null), shown = 0;
            try { const saved = JSON.parse(sessionStorage.getItem(KEY) || 'null'); if (Array.isArray(saved) && saved.length === n) slots = saved.map(id => items[id] ? id : null); } catch {}
            const st = { box, W, n, full, items, get slots() { return slots; } };

            const qtyOf = id => slots.filter(s => s === id).length;
            const inCart = id => window.Cart ? window.Cart.ofProduct(window.Cart.read(), id) : 0;
            const total = () => slots.reduce((s, id) => s + (id ? items[id].price : 0), 0);
            const count = () => slots.filter(Boolean).length;
            const save = () => { try { sessionStorage.setItem(KEY, JSON.stringify(slots)); } catch {} };

            function tween(el, to) {
                const from = +el.dataset.v || 0; el.dataset.v = to;
                if (reduce || from === to) { el.textContent = fmt(to); return; }
                const t0 = performance.now(), step = now => { const p = Math.min(1, (now - t0) / 420), e = 1 - Math.pow(1 - p, 3); el.textContent = fmt(from + (to - from) * e); if (p < 1) requestAnimationFrame(step); };
                requestAnimationFrame(step);
            }
            function paint(added) {
                box.querySelectorAll('[data-bk-slot]').forEach((el, i) => {
                    const id = slots[i], has = el.firstElementChild?.dataset.id;
                    if (id === has || (! id && ! has)) return;
                    el.innerHTML = id ? `<span class="bk-in" data-id="${id}">${thumb(items[id])}</span>` : '';
                    el.setAttribute('aria-label', id ? W.remove.replace(':name', items[id].name) : W.empty);
                });
                const c = count(), sum = total();
                box.querySelectorAll('[data-bk-total]').forEach(el => tween(el, sum));
                box.querySelectorAll('[data-bk-count]').forEach(el => { el.textContent = c; });
                box.querySelectorAll('[data-bk-bar]').forEach(el => { el.style.transform = `scaleX(${c / n})`; });
                box.querySelectorAll('[data-bk-left]').forEach(el => { el.textContent = c >= n ? W.ready : W.left.replace(':n', n - c); });
                Object.values(items).forEach(it => { const b = box.querySelector(`[data-bk-item="${it.id}"] [data-bk-n]`); if (b) { const q = qtyOf(it.id); b.textContent = '×' + q; b.hidden = ! q; } });
                // الفاتورة وورقة آلة الكاشير: سطر لكل منتج بكميته
                const lines = Object.values(items).filter(it => qtyOf(it.id)).map(it => ({ it, q: qtyOf(it.id) }));
                box.querySelectorAll('[data-bk-lines]').forEach(el => {
                    el.innerHTML = lines.map(({ it, q }) => `<div class="bk-rcpt-line" data-l="${it.id}-${q}"><span><bdi>${q}×</bdi> ${esc(it.name)}</span><b>${fmt(it.price * q)}</b></div>`).join('') || `<div class="opacity-50">${esc(W.empty)}</div>`;
                });
                box.querySelectorAll('[data-bk-paper]').forEach(el => { el.style.setProperty('--lines', Math.min(4, lines.length)); el.innerHTML = lines.slice(-4).map(({ it, q }) => `<span><bdi>${q}×</bdi> ${esc(it.name)}</span>`).join(''); });
                const go = box.querySelector('[data-bk-go]'); go.disabled = full ? c < n : c < 1;
                box.querySelectorAll('[data-bk-clear]').forEach(el => { el.hidden = ! c; });
                const vessel = box.querySelector('[data-bk-box]');
                if (added && c === n && shown !== c) { vessel.classList.remove('is-full'); void vessel.offsetWidth; vessel.classList.add('is-full'); say(box, W.full); }
                if (added) { const reg = box.querySelector('.bk-reg'); if (reg) { reg.classList.remove('is-ring'); void reg.offsetWidth; reg.classList.add('is-ring'); } }
                shown = c; save();
            }
            // يطير المنتج من الرف إلى خانته (بلا حركة: يظهر فيها مباشرة)
            function fly(fromEl, slotEl, it, done) {
                if (reduce || ! fromEl || ! slotEl.animate) { done(); return; }
                const a = fromEl.getBoundingClientRect(), b = slotEl.getBoundingClientRect(), size = Math.max(36, Math.min(a.width, 88));
                const g = document.createElement('span'); g.className = 'bk-fly'; g.innerHTML = thumb(it);
                Object.assign(g.style, { width: size + 'px', height: size + 'px', left: a.left + a.width / 2 - size / 2 + 'px', top: a.top + a.height / 2 - size / 2 + 'px' });
                document.body.appendChild(g);
                const dx = b.left + b.width / 2 - (a.left + a.width / 2), dy = b.top + b.height / 2 - (a.top + a.height / 2), k = Math.min(1, b.width * .82 / size);
                g.animate([{ transform: 'translate(0,0) scale(1)' }, { transform: `translate(${dx * .5}px,${dy * .5 - 80}px) scale(1.1) rotate(-12deg)`, offset: .45 }, { transform: `translate(${dx}px,${dy}px) scale(${k})` }],
                    { duration: 620, easing: 'cubic-bezier(.45,.05,.3,1)' }).onfinish = () => { g.remove(); done(); };
            }
            function put(id, at = null, fromEl = null) {
                const it = items[id]; if (! it) return false;
                let i = at !== null && slots[at] === null ? at : slots.indexOf(null);
                if (i < 0) { say(box, W.full); return false; }
                if (it.stock !== null && inCart(id) + qtyOf(id) + 1 > it.stock) { say(box, W.stock.replace(':n', Math.max(0, it.stock - inCart(id)))); return false; }
                slots[i] = id;
                const slotEl = box.querySelectorAll('[data-bk-slot]')[i];
                fly(fromEl, slotEl, it, () => paint(true));
                return true;
            }
            function take(i) {
                const el = box.querySelectorAll('[data-bk-slot]')[i]; if (! slots[i]) return;
                slots[i] = null;
                if (reduce) { paint(); return; }
                el.classList.add('is-out'); setTimeout(() => { el.classList.remove('is-out'); paint(); }, 230);
            }
            function send() {
                const c = count(); if (full ? c < n : ! c) return;
                const q = {}; slots.forEach(id => { if (id) q[id] = (q[id] || 0) + 1; });
                for (const [id, k] of Object.entries(q)) { const it = items[id]; if (it.stock !== null && inCart(id) + k > it.stock) { say(box, W.stock.replace(':n', Math.max(0, it.stock - inCart(id)))); return; } }
                Object.entries(q).forEach(([id, k]) => window.Cart.add(+id, k, items[id].stock, { note: box.dataset.note }));
                window.Cart.toast(W.done);
                box.classList.add('is-ship');
                setTimeout(() => { slots = Array(n).fill(null); paint(); box.classList.remove('is-ship'); }, reduce ? 0 : 520);
            }
            Object.assign(st, { put, take, send, paint });
            state.set(box, st);
            paint();
            return st;
        }

        // السحب: بالفأرة يبدأ بعد حركة قصيرة، وباللمس بعد ضغطة مطوّلة (فيبقى تمرير الرف والصفحة كما هو)
        let drag = null, press = null;
        const ghostAt = (x, y) => { drag.g.style.left = x + 'px'; drag.g.style.top = y + 'px'; const over = document.elementFromPoint(x, y)?.closest('[data-bk-box]'); drag.box.classList.toggle('is-over', !! over && drag.box.contains(over)); };
        const startDrag = (btn, x, y) => {
            const box = btn.closest('[data-builder]'), st = boot(box), it = st.items[btn.dataset.bkItem];
            const g = document.createElement('span'); g.className = 'bk-ghost'; g.innerHTML = thumb(it); document.body.appendChild(g);
            btn.classList.add('is-lift'); drag = { btn, box, st, g, id: it.id }; ghostAt(x, y);
            navigator.vibrate?.(8);
        };
        const endDrag = (x, y) => {
            if (! drag) return;
            const { btn, box, st, g, id } = drag; drag = null;
            g.remove(); btn.classList.remove('is-lift'); box.classList.remove('is-over');
            const hit = document.elementFromPoint(x, y), vessel = hit?.closest('[data-bk-box]');
            if (vessel && box.contains(vessel)) { const slot = hit.closest('[data-bk-slot]'); st.put(id, slot ? [...box.querySelectorAll('[data-bk-slot]')].indexOf(slot) : null); }
            btn.dataset.dragged = '1'; setTimeout(() => delete btn.dataset.dragged, 400);
        };
        document.addEventListener('pointerdown', e => {
            const btn = e.target.closest('[data-builder] [data-bk-item]'); if (! btn || btn.disabled || e.button > 0) return;
            if (e.pointerType === 'touch') { press = { btn, x: e.clientX, y: e.clientY, t: setTimeout(() => { startDrag(btn, press.x, press.y); }, 320) }; return; }
            press = { btn, x: e.clientX, y: e.clientY, t: null };
        });
        document.addEventListener('pointermove', e => {
            if (drag && e.pointerType !== 'touch') { ghostAt(e.clientX, e.clientY); return; }
            if (! press) return;
            const far = Math.hypot(e.clientX - press.x, e.clientY - press.y) > 8;
            if (e.pointerType === 'touch') { if (far && ! drag) { clearTimeout(press.t); press = null; } return; }
            if (far) { startDrag(press.btn, e.clientX, e.clientY); press = null; }
        });
        document.addEventListener('pointerup', e => { if (press) { clearTimeout(press.t); press = null; } if (drag && e.pointerType !== 'touch') endDrag(e.clientX, e.clientY); });
        document.addEventListener('pointercancel', () => { if (press) { clearTimeout(press.t); press = null; } });
        // اللمس بعد الضغطة المطوّلة: نمنع التمرير ما دام المنتج مسحوبًا
        document.addEventListener('touchmove', e => { if (! drag) return; e.preventDefault(); const p = e.touches[0]; ghostAt(p.clientX, p.clientY); }, { passive: false });
        document.addEventListener('touchend', e => { if (! drag) return; const p = e.changedTouches[0]; endDrag(p.clientX, p.clientY); });
        document.addEventListener('contextmenu', e => { if (e.target.closest('[data-bk-item]')) e.preventDefault(); });
        document.addEventListener('click', e => {
            const box = e.target.closest('[data-builder]'); if (! box) return;
            const st = boot(box), item = e.target.closest('[data-bk-item]'), slot = e.target.closest('[data-bk-slot]');
            if (item) { e.preventDefault(); if (! item.dataset.dragged && ! item.disabled) st.put(item.dataset.bkItem, null, item); return; }
            if (slot) { st.take([...box.querySelectorAll('[data-bk-slot]')].indexOf(slot)); return; }
            if (e.target.closest('[data-bk-go]')) { st.send(); return; }
            if (e.target.closest('[data-bk-clear]')) { st.slots.fill(null); st.paint(); }
        });
        const init = () => document.querySelectorAll('[data-builder]').forEach(boot);
        document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', init) : init();
        return { boot, init };
    })();
</script>
@endonce
@if ($title)<{{ $h }} class="mb-2 text-xl font-bold sm:text-3xl">{{ $T }}</{{ $h }}>@endif
@if ($x = $t($b, 'text'))<p class="mx-auto mb-6 max-w-2xl {{ $muted }}">{{ $x }}</p>@endif
@if ($tiles->isEmpty())
    @if ($preview || \App\Services\StoreThemes::editing())<div class="rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('اختر منتجات تُضاف مباشرة (بلا خيارات إجبارية) لتظهر على الرف.') }}</div>@endif
@else
    <div class="grid gap-6 text-start lg:grid-cols-[minmax(0,1fr)_minmax(0,25rem)] lg:items-start lg:gap-10" data-builder="{{ $b['id'] }}" data-slots="{{ $n }}" data-fill="{{ $b['fill'] }}" data-shape="{{ $b['shape'] }}" data-note="{{ $note }}" data-bk-t="{{ json_encode($words, JSON_UNESCAPED_UNICODE) }}">
        {{-- الرف --}}
        {{-- بلا هوامش سالبة: القسم overflow-hidden، فالرف الأعرض منه يجعله قابلًا للتمرير جانبيًا ويُزيح محتواه عند التركيز على منتج --}}
        <div class="flex min-w-0 snap-x gap-3 overflow-x-auto pb-2 lg:grid lg:grid-cols-3 lg:overflow-visible lg:pb-0" data-bk-shelf>
            @foreach ($tiles as $tile)
                @php
                    $price = $tile['offer'] ?? $tile['price'];
                    $out = $tile['stock'] !== null && $tile['stock'] <= 0;
                @endphp
                <button type="button" @class(['bk-item relative flex w-28 shrink-0 snap-start flex-col items-center gap-2 rounded-2xl border border-slate-200 bg-white p-3 text-center text-slate-900 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100 sm:w-36 lg:w-auto', 'cursor-grab' => ! $out, 'opacity-50' => $out])
                    data-bk-item="{{ $tile['add'] }}" data-name="{{ $tile['name'] }}" data-price="{{ $price }}" data-stock="{{ $tile['stock'] }}" data-img="{{ $tile['img'] }}" data-init="{{ $initial($tile['name']) }}"
                    aria-label="{{ str_replace(':name', $tile['name'], $words['add']) }}" @disabled($out)>
                    <span class="block aspect-square w-full overflow-hidden rounded-full bg-slate-100 shadow-sm dark:bg-slate-800">@if ($tile['img'])<img src="{{ $tile['img'] }}" alt="" class="h-full w-full object-cover" loading="lazy" draggable="false">@else<span class="bk-init">{{ $initial($tile['name']) }}</span>@endif</span>
                    <span class="line-clamp-2 text-sm font-bold leading-5">{{ $tile['name'] }}</span>
                    <span class="text-sm font-extrabold tabular-nums">{{ $out ? __('نفدت الكمية') : $money($price).' '.$cur }}</span>
                    <span class="absolute end-2 top-2 rounded-full bg-brand-600 px-2 py-0.5 text-xs font-bold text-on-brand tabular-nums" data-bk-n hidden></span>
                </button>
            @endforeach
        </div>
        {{-- الوعاء والمجموع والزر --}}
        <div>
            <p class="mb-3 text-center text-sm font-semibold {{ $muted }}">{{ ['box' => __('اسحب ما تحب إلى العلبة، أو اضغط عليه.'), 'plate' => __('اسحب ما تحب إلى الطبق، أو اضغط عليه.'), 'bag' => __('اسحب ما تحب إلى الكيس، أو اضغط عليه.')][$b['shape']] }}</p>
            @if ($b['shape'] === 'box')
                <div class="bk-box grid gap-2" style="grid-template-columns:repeat({{ $cols }},minmax(0,1fr))" data-bk-box>
                    @for ($i = 0; $i < $n; $i++)<button type="button" class="bk-slot" data-bk-slot aria-label="{{ $words['empty'] }}"></button>@endfor
                </div>
            @elseif ($b['shape'] === 'plate')
                @php $size = $n <= 4 ? 30 : ($n <= 6 ? 26 : ($n <= 9 ? 21 : 17)); $r = 50 - $size / 2 - 7; @endphp
                <div class="bk-plate" data-bk-box>
                    @for ($i = 0; $i < $n; $i++)
                        @php $a = deg2rad(-90 + 360 * $i / $n); @endphp
                        <button type="button" class="bk-slot" style="--s:{{ $size }}%;--x:{{ round(50 + $r * cos($a), 2) }}%;--y:{{ round(50 + $r * sin($a), 2) }}%" data-bk-slot aria-label="{{ $words['empty'] }}"></button>
                    @endfor
                    <span class="bk-plate-mid" data-bk-left>{{ str_replace(':n', $n, $words['left']) }}</span>
                </div>
            @else
                <div class="bk-bag" data-bk-box>
                    <div class="bk-bag-body" style="grid-template-columns:repeat({{ $n <= 4 ? 2 : ($n <= 9 ? 3 : 4) }},minmax(0,1fr));direction:ltr">
                        <span class="bk-bag-tag tabular-nums"><span data-bk-count>0</span> / {{ $n }}</span>
                        {{-- الخانات من الأسفل إلى الأعلى: المنتج الأول يستقر في قاع الكيس --}}
                        @for ($i = 0; $i < $n; $i++)<button type="button" class="bk-slot" style="order:{{ $n - $i }}" data-bk-slot aria-label="{{ $words['empty'] }}"></button>@endfor
                    </div>
                </div>
            @endif
            @if ($b['till'] === 'register')
                <div class="bk-reg">
                    <div class="bk-reg-paper" data-bk-paper aria-hidden="true"></div>
                    <div class="bk-reg-body">
                        <div class="bk-reg-screen" dir="ltr"><span class="text-[11px] opacity-70 tabular-nums"><span data-bk-count>0</span>/{{ $n }}</span><span class="text-2xl font-bold tabular-nums"><span data-bk-total>0.00</span> <span class="text-sm">{{ $cur }}</span></span></div>
                        <div class="bk-reg-keys" aria-hidden="true">@for ($i = 0; $i < 12; $i++)<i></i>@endfor</div>
                    </div>
                    <div class="bk-reg-drawer" aria-hidden="true"></div>
                </div>
            @elseif ($b['till'] === 'receipt')
                <div class="bk-rcpt">
                    <div class="text-center text-xs font-bold uppercase tracking-[.2em] opacity-70">{{ $title ?: $shapeName }}</div>
                    <hr>
                    <div data-bk-lines></div>
                    <hr>
                    <div class="flex items-baseline justify-between text-base font-extrabold"><span>{{ __('المجموع') }}</span><span class="tabular-nums" dir="ltr"><span data-bk-total>0.00</span> {{ $cur }}</span></div>
                </div>
            @else
                <div class="mt-5 rounded-2xl border border-slate-200 bg-white p-4 text-slate-900 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                    <div class="flex items-baseline justify-between gap-3 text-sm"><span class="font-semibold tabular-nums"><span data-bk-count>0</span> / {{ $n }}</span><span class="text-lg font-extrabold tabular-nums" dir="ltr"><span data-bk-total>0.00</span> {{ $cur }}</span></div>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full origin-left bg-brand-600 transition-transform duration-500 rtl:origin-right" style="transform:scaleX(0)" data-bk-bar></div></div>
                </div>
            @endif
            <button type="button" class="bk-go mt-5 inline-flex h-12 w-full items-center justify-center gap-2 rounded-full bg-brand-600 px-6 text-sm font-bold text-on-brand shadow-sm transition hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-40" data-bk-go disabled>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6h15l-1.5 9h-12z"/><path d="M6 6 5 3H2"/><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/></svg>{{ $btn }}
            </button>
            <p class="mt-2 text-center text-xs {{ $muted }}">@if ($b['fill'] === 'full'){{ __('املأ الخانات كلها (:n) لتضيفها إلى السلة.', ['n' => $n]) }}@else{{ __('أضف منتجًا واحدًا أو أكثر (حتى :n).', ['n' => $n]) }}@endif <button type="button" class="font-semibold underline underline-offset-4" data-bk-clear hidden>{{ __('إفراغ') }}</button></p>
            <span class="sr-only" aria-live="polite" data-bk-live></span>
        </div>
    </div>
@endif
