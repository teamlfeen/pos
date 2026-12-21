{{-- زر «تحتاج مساعدة؟» العائم (TAS-3634): كبسولة في الزاوية تنكمش إلى دائرة عند التمرير، وتفتح لوحة جانبية فيها
     شرح الشاشة الحالية والبحث في شرح النظام، والمساعد الذكي، ومحادثات الدعم. يخفيه المستخدم من اللوحة نفسها أو من التفضيلات --}}
@php $badge = \App\Support\HelpPanel::badge(auth()->user()); @endphp
@php $bot = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 3v2.5"/><circle cx="12" cy="2.6" r=".9" fill="currentColor" stroke="none"/><rect x="4" y="6" width="16" height="13" rx="4.5"/><circle cx="9.2" cy="12" r="1.3" fill="currentColor" stroke="none"/><circle cx="14.8" cy="12" r="1.3" fill="currentColor" stroke="none"/><path stroke-linecap="round" d="M9.5 15.6c1.5 1 3.5 1 5 0M2.5 11v3M21.5 11v3"/></svg>'; @endphp
<button type="button" id="helpFab" class="help-fab group fixed bottom-5 end-5 z-40 flex items-center gap-2.5 rounded-full border border-slate-200 bg-white/95 p-1.5 pe-5 text-slate-900 shadow-[0_10px_30px_-8px_rgb(0_0_0/0.35)] ring-1 ring-black/5 backdrop-blur transition-all duration-300 hover:-translate-y-0.5 hover:shadow-[0_16px_36px_-8px_rgb(0_0_0/0.4)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900 print:hidden dark:border-slate-700 dark:bg-slate-900/95 dark:text-white dark:ring-white/10 dark:focus-visible:outline-white"
        style="margin-bottom: env(safe-area-inset-bottom)" aria-haspopup="dialog" aria-controls="helpPanel" aria-label="{{ __('تحتاج مساعدة؟') }}">
    <span class="relative grid size-11 shrink-0 place-items-center rounded-full bg-slate-900 text-white transition-transform duration-300 group-hover:rotate-[-8deg] dark:bg-white dark:text-slate-900">
        <span class="help-fab-ping absolute inset-0 rounded-full bg-slate-900/30 dark:bg-white/30"></span>
        <span class="relative size-6">{!! $bot !!}</span>
        @if ($badge > 0)
            <span class="absolute -top-1 -end-1 grid min-w-5 place-items-center rounded-full border-2 border-white bg-red-600 px-1 text-[11px] font-bold leading-4 text-white dark:border-slate-900">{{ $badge > 9 ? '9+' : $badge }}</span>
        @endif
    </span>
    <span class="help-fab-label whitespace-nowrap text-[15px] font-bold transition-all duration-300">{{ __('تحتاج مساعدة؟') }}</span>
</button>

<dialog id="helpPanel" class="help-panel m-0 ms-auto h-dvh max-h-dvh w-full max-w-md overflow-hidden border-s border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/40 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-950 dark:text-slate-100" aria-labelledby="helpPanelTitle"
        data-hidden-msg="{{ __('أخفيت زر المساعدة. يمكنك إظهاره من التفضيلات.') }}">
    <div class="flex h-full flex-col">
        <header class="shrink-0 border-b border-slate-200 bg-slate-50 px-5 pb-4 pt-5 dark:border-slate-800 dark:bg-slate-900" style="padding-top: max(1.25rem, env(safe-area-inset-top))">
            <div class="flex items-start gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-slate-900 text-white dark:bg-white dark:text-slate-900"><span class="size-6">{!! $bot !!}</span></span>
                <div class="min-w-0 flex-1">
                    <h2 id="helpPanelTitle" class="text-lg font-bold text-slate-900 dark:text-white">{{ __('مركز المساعدة') }}</h2>
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('اشرح لي الشاشة، ابحث في النظام، أو تحدّث مع الفريق.') }}</p>
                </div>
                <button type="button" class="-m-1 rounded-lg p-1.5 text-slate-400 hover:bg-slate-200 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200" aria-label="{{ __('إغلاق') }}" data-help-close>
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <label class="relative mt-4 block">
                <span class="sr-only">{{ __('ابحث في الشرح') }}</span>
                <svg class="pointer-events-none absolute start-3 top-1/2 size-5 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/></svg>
                <input type="search" class="input !ps-10" placeholder="{{ __('ابحث: المرتجع، الجرد، الضريبة…') }}" autocomplete="off" data-help-search>
            </label>
        </header>

        <div class="min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-contain px-5 py-5" style="padding-bottom: max(1.25rem, env(safe-area-inset-bottom))">
            <div class="space-y-5" data-help-body aria-live="polite">
                <div class="space-y-3" data-help-loading>
                    <div class="h-24 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-900"></div>
                    <div class="h-40 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-900"></div>
                    <div class="h-64 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-900"></div>
                </div>
            </div>
            <button type="button" class="mx-auto block text-xs text-slate-400 underline-offset-4 hover:text-slate-700 hover:underline dark:hover:text-slate-200" data-help-hide>{{ __('إخفاء زر المساعدة') }}</button>
        </div>
    </div>
</dialog>
<script>
    (() => {
        const fab = document.getElementById('helpFab'), panel = document.getElementById('helpPanel');
        if (!fab || !panel) return;
        const search = panel.querySelector('[data-help-search]'), body = panel.querySelector('[data-help-body]');
        // بحث يتسامح مع الهمزات والتشكيل والتاء المربوطة والألف المقصورة
        const norm = (s) => s.toLowerCase().normalize('NFKD').replace(/[ً-ٰٟـ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي');
        let topics = [];
        const filter = () => {
            if (!topics.length) return;
            const words = norm(search.value.trim()).split(/\s+/).filter(Boolean);
            let shown = 0;
            topics.forEach(t => { const on = words.every(w => t.dataset.norm.includes(w)); t.hidden = !on; t.open = on && words.length > 0 && shown < 1; shown += on ? 1 : 0; });
            panel.querySelector('[data-help-list]').hidden = shown === 0;
            panel.querySelector('[data-help-empty]').classList.toggle('hidden', shown > 0);
            panel.querySelector('[data-help-now]')?.toggleAttribute('hidden', words.length > 0);
            panel.querySelector('[data-help-actions]')?.toggleAttribute('hidden', words.length > 0);
            panel.querySelector('[data-help-screen-articles]')?.toggleAttribute('hidden', words.length > 0);
            panel.querySelector('[data-help-count]').textContent = words.length ? shown + ' / ' + topics.length : '';
        };
        search.addEventListener('input', filter);
        // المحتوى يُحمَّل عند أول فتح (شرح هذه الشاشة، والمساعد، والدعم، والمواضيع)، ويُعاد طلبه بعد خطأ
        let loading = null;
        const load = () => loading ??= fetch(@json(route('me.help', ['screen' => request()->route()?->getName()])), {headers: {'Accept': 'text/html'}})
            .then(r => { if (!r.ok) throw r; return r.text(); })
            .then(html => {
                body.innerHTML = html;
                topics = [...body.querySelectorAll('[data-help-topic]')];
                topics.forEach(t => t.dataset.norm = norm(t.dataset.search));
                filter();
            })
            .catch(() => { loading = null; body.innerHTML = ''; const p = document.createElement('p'); p.className = 'rounded-2xl border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500 dark:border-slate-700'; p.textContent = @json(__('تعذّر تحميل المساعدة. أغلق اللوحة وافتحها مرة أخرى.')); body.append(p); });
        const open = () => { panel.showModal(); load(); if (matchMedia('(pointer: fine)').matches) search.focus(); };
        fab.addEventListener('click', open);
        panel.querySelector('[data-help-close]').addEventListener('click', () => panel.close());
        panel.addEventListener('click', (e) => { if (e.target === panel) panel.close(); }); // النقر على الخلفية
        // «?» يفتح اللوحة من أي مكان خارج حقول الكتابة
        document.addEventListener('keydown', (e) => {
            if (e.key === '?' && !e.ctrlKey && !e.metaKey && !e.altKey && !e.target.closest('input,textarea,select,[contenteditable]') && !document.querySelector('dialog[open]')) { e.preventDefault(); open(); }
        });
        // تنكمش الكبسولة إلى دائرة أثناء النزول في الصفحة، وتعود عند الصعود أو التوقف في الأعلى
        // التمرير قد يكون في النافذة أو في عنصر داخلي: نسمعه كله ونتجاهل العناصر الصغيرة (الجداول والقوائم)
        let last = 0;
        document.addEventListener('scroll', (e) => {
            const el = e.target === document ? document.scrollingElement : e.target;
            if (!el || el.closest?.('#helpPanel') || el.clientHeight < innerHeight / 2) return;
            const y = el.scrollTop;
            fab.classList.toggle('is-compact', y > 80 && y > last);
            last = y;
        }, {capture: true, passive: true});
        panel.querySelector('[data-help-hide]').addEventListener('click', () => {
            fetch(@json(route('me.preferences')), {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content}, body: JSON.stringify({help_fab: false})})
                .then(r => { if (!r.ok) throw r; panel.close(); fab.remove(); window.toast?.(panel.dataset.hiddenMsg, 'success'); })
                .catch(() => window.toast?.(@json(__('تعذّر الحفظ. حاول مرة أخرى.')), 'error'));
        });
    })();
</script>
