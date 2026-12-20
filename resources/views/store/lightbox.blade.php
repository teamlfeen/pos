{{-- معرض الصور بملء الشاشة (TAS-2842) لصفحة المنتج والعرض السريع: Lightbox.open(قائمة الروابط، رقم الصورة، الاسم).
     التنقل بالأزرار والأسهم والسحب، والصور المصغرة أسفل الشاشة، والعدّاد، والنقر المزدوج يكبّر ويحرّك الصورة مع المؤشر. يغلق بـ Esc أو ×.
     وProof.update يحدّث نقاط الولاء وقسط تابي وتمارا مع السعر والكمية --}}
<dialog id="lbDlg" aria-label="{{ __('معرض الصور') }}" class="lb m-0 h-dvh max-h-none w-screen max-w-none bg-black p-0 text-white backdrop:bg-black">
    <div class="flex h-full flex-col">
        <div class="flex items-center justify-between gap-3 px-4 py-3">
            <span class="text-sm tabular-nums text-white/80" data-lb-count aria-live="polite"></span>
            <button type="button" class="grid h-11 w-11 place-items-center rounded-full bg-white/10 text-2xl transition hover:bg-white/20" data-lb-close aria-label="{{ __('إغلاق') }}">×</button>
        </div>
        <div class="relative min-h-0 flex-1 touch-pan-y select-none overflow-hidden" data-lb-stage>
            <img alt="" class="absolute inset-0 m-auto h-full w-full object-contain px-2 transition-transform duration-200 will-change-transform" data-lb-img draggable="false">
            <button type="button" class="absolute start-3 top-1/2 grid h-12 w-12 -translate-y-1/2 place-items-center rounded-full bg-white/10 text-2xl transition hover:bg-white/25 max-sm:hidden" data-lb-step="-1" aria-label="{{ __('السابق') }}"><span class="rtl:rotate-180" aria-hidden="true">‹</span></button>
            <button type="button" class="absolute end-3 top-1/2 grid h-12 w-12 -translate-y-1/2 place-items-center rounded-full bg-white/10 text-2xl transition hover:bg-white/25 max-sm:hidden" data-lb-step="1" aria-label="{{ __('التالي') }}"><span class="rtl:rotate-180" aria-hidden="true">›</span></button>
        </div>
        <div class="flex justify-center gap-2 overflow-x-auto px-4 py-3 [scrollbar-width:none]" data-lb-thumbs></div>
    </div>
</dialog>
<style>
    dialog.lb[open] { animation: lb-in .18s ease-out; }
    @keyframes lb-in { from { opacity: 0; } }
    [data-zoom] { cursor: zoom-in; }
    [data-zoom] img { transition: transform .2s ease-out; }
    @media (hover: hover) and (pointer: fine) { [data-zoom]:hover img.is-zoom { transform: scale(2); } }
</style>
<script>
    window.Lightbox = (() => {
        const dlg = document.getElementById('lbDlg'), q = s => dlg.querySelector(s), img = q('[data-lb-img]'), stage = q('[data-lb-stage]');
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
        const rtl = () => document.documentElement.dir === 'rtl';
        let list = [], i = 0, zoom = false, x0 = null;
        function show() {
            zoom = false; img.style.transform = ''; img.style.transformOrigin = '';
            img.src = list[i]; q('[data-lb-count]').textContent = list.length > 1 ? `${i + 1} / ${list.length}` : '';
            q('[data-lb-thumbs]').querySelectorAll('[data-lb-to]').forEach((b, n) => { b.classList.toggle('ring-2', n === i); b.classList.toggle('opacity-50', n !== i); if (n === i) b.scrollIntoView({block: 'nearest', inline: 'center'}); });
            dlg.querySelectorAll('[data-lb-step]').forEach(b => b.hidden = list.length < 2);
        }
        const step = d => { if (list.length > 1) { i = (i + d + list.length) % list.length; show(); } };
        function open(urls, at = 0, alt = '') {
            list = (urls || []).filter(Boolean); if (!list.length) return;
            i = Math.min(Math.max(0, at), list.length - 1); img.alt = alt || '';
            q('[data-lb-thumbs]').innerHTML = list.length > 1 ? list.map((u, n) => `<button type="button" class="h-14 w-14 shrink-0 overflow-hidden rounded-lg bg-white ring-white transition" data-lb-to="${n}" aria-label="${n + 1}"><img src="${esc(u)}" alt="" class="h-full w-full object-contain p-0.5" loading="lazy"></button>`).join('') : '';
            dlg.showModal(); show();
        }
        q('[data-lb-close]').onclick = () => dlg.close();
        dlg.addEventListener('click', e => {
            const s = e.target.closest('[data-lb-step]'); if (s) step(+s.dataset.lbStep);
            const t = e.target.closest('[data-lb-to]'); if (t) { i = +t.dataset.lbTo; show(); }
        });
        dlg.addEventListener('keydown', e => { if (e.key === 'ArrowRight') step(rtl() ? -1 : 1); if (e.key === 'ArrowLeft') step(rtl() ? 1 : -1); });
        // السحب يمينًا أو يسارًا ينتقل بين الصور (باتجاه القراءة)، والنقر المزدوج يكبّر
        stage.addEventListener('pointerdown', e => { x0 = zoom ? null : e.clientX; });
        stage.addEventListener('pointerup', e => { if (x0 === null) return; const dx = e.clientX - x0; x0 = null; if (Math.abs(dx) > 40) step((dx < 0 ? 1 : -1) * (rtl() ? -1 : 1)); });
        stage.addEventListener('dblclick', e => { zoom = !zoom; const r = img.getBoundingClientRect(); img.style.transformOrigin = `${e.clientX - r.left}px ${e.clientY - r.top}px`; img.style.transform = zoom ? 'scale(2.2)' : ''; });
        stage.addEventListener('pointermove', e => { if (!zoom) return; const r = stage.getBoundingClientRect(); img.style.transformOrigin = `${(e.clientX - r.left) / r.width * 100}% ${(e.clientY - r.top) / r.height * 100}%`; });
        // تكبير الصورة الرئيسية عند مرور المؤشر: [data-zoom] حولها
        document.addEventListener('pointermove', e => { const box = e.target.closest?.('[data-zoom]'), im = box?.querySelector('img'); if (!im) return; const r = box.getBoundingClientRect(); im.style.transformOrigin = `${(e.clientX - r.left) / r.width * 100}% ${(e.clientY - r.top) / r.height * 100}%`; im.classList.add('is-zoom'); });
        document.addEventListener('pointerout', e => { const box = e.target.closest?.('[data-zoom]'); if (box && !box.contains(e.relatedTarget)) box.querySelector('img')?.classList.remove('is-zoom'); });
        return {open};
    })();
    window.Proof = {
        // سعر الوحدة بعد العرض والإضافات × الكمية: النقاط بأرضية الضرب في معدل الكسب، والقسط = الإجمالي ÷ عدد الدفعات
        update(root, unit, qty) {
            const box = root?.querySelector('[data-proof]'); if (!box) return;
            const total = unit * qty, money = v => (+v).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            const pts = box.querySelector('[data-proof-points]');
            if (pts) { const n = Math.floor(Math.round(total * +box.dataset.rate * 1e4) / 1e4); pts.textContent = '+' + n.toLocaleString('en'); box.querySelector('[data-proof-loyalty]').classList.toggle('hidden', n < 1); }
            box.querySelectorAll('[data-proof-part]').forEach(s => s.textContent = money(total / +(s.dataset.parts || box.dataset.parts)));
            box.querySelectorAll('tamara-widget').forEach(w => { const a = (+total).toFixed(2); if (w.getAttribute('amount') !== a) { w.setAttribute('amount', a); window.TamaraWidgetV2?.refresh?.(); } });
            box.querySelectorAll('[data-tabby]').forEach(w => w.dataset.price = (+total).toFixed(2)); window.tabbyRender?.(box);
        },
    };
</script>
