{{-- زر «تحتاج مساعدة؟» العائم (TAS-3634): كبسولة في الزاوية تنكمش إلى دائرة عند التمرير، وتفتح لوحة جانبية فيها
     شرح الشاشة الحالية والبحث في شرح النظام، والمساعد الذكي، ومحادثات الدعم. يخفيه المستخدم من اللوحة نفسها أو من التفضيلات --}}
@php $help = \App\Support\HelpPanel::for(auth()->user()); $arrow = \App\Support\Locales::dir() === 'rtl' ? '←' : '→'; $now = collect($help['topics'])->firstWhere('key', $help['current']); @endphp
@php $bot = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 3v2.5"/><circle cx="12" cy="2.6" r=".9" fill="currentColor" stroke="none"/><rect x="4" y="6" width="16" height="13" rx="4.5"/><circle cx="9.2" cy="12" r="1.3" fill="currentColor" stroke="none"/><circle cx="14.8" cy="12" r="1.3" fill="currentColor" stroke="none"/><path stroke-linecap="round" d="M9.5 15.6c1.5 1 3.5 1 5 0M2.5 11v3M21.5 11v3"/></svg>'; @endphp
<button type="button" id="helpFab" class="help-fab group fixed bottom-5 end-5 z-40 flex items-center gap-2.5 rounded-full border border-slate-200 bg-white/95 p-1.5 pe-5 text-slate-900 shadow-[0_10px_30px_-8px_rgb(0_0_0/0.35)] ring-1 ring-black/5 backdrop-blur transition-all duration-300 hover:-translate-y-0.5 hover:shadow-[0_16px_36px_-8px_rgb(0_0_0/0.4)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900 print:hidden dark:border-slate-700 dark:bg-slate-900/95 dark:text-white dark:ring-white/10 dark:focus-visible:outline-white"
        style="margin-bottom: env(safe-area-inset-bottom)" aria-haspopup="dialog" aria-controls="helpPanel" aria-label="{{ __('تحتاج مساعدة؟') }}">
    <span class="relative grid size-11 shrink-0 place-items-center rounded-full bg-slate-900 text-white transition-transform duration-300 group-hover:rotate-[-8deg] dark:bg-white dark:text-slate-900">
        <span class="help-fab-ping absolute inset-0 rounded-full bg-slate-900/30 dark:bg-white/30"></span>
        <span class="relative size-6">{!! $bot !!}</span>
        @if ($help['badge'] > 0)
            <span class="absolute -top-1 -end-1 grid min-w-5 place-items-center rounded-full border-2 border-white bg-red-600 px-1 text-[11px] font-bold leading-4 text-white dark:border-slate-900">{{ $help['badge'] > 9 ? '9+' : $help['badge'] }}</span>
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
            @if ($now)
                <section class="rounded-2xl border border-slate-900 p-4 dark:border-white" data-help-now>
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('عن هذه الشاشة') }}</p>
                    <h3 class="mt-1 font-bold text-slate-900 dark:text-white">{{ $now['title'] }}</h3>
                    <p class="mt-2 text-sm leading-7 text-slate-600 dark:text-slate-300">{{ $now['text'] }}</p>
                </section>
            @endif

            @if ($help['assistant'] || $help['support'])
                <section class="grid gap-3 {{ $help['assistant'] && $help['support'] ? 'sm:grid-cols-2' : '' }}" data-help-actions>
                    @if ($a = $help['assistant'])
                        <a href="{{ $a['url'] }}" class="group/card flex flex-col rounded-2xl border border-slate-200 p-4 transition hover:border-slate-900 hover:shadow-md dark:border-slate-800 dark:hover:border-white">
                            <span class="flex items-center justify-between gap-2">
                                <span class="grid size-9 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linejoin="round" d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3zM18 15l.8 2.2L21 18l-2.2.8L18 21l-.8-2.2L15 18l2.2-.8L18 15z"/></svg></span>
                                @if ($a['pending'])
                                    <span class="rounded-full bg-slate-900 px-2 py-0.5 text-xs font-bold text-white dark:bg-white dark:text-slate-900">{{ trans_choice('{1} تغيير ينتظرك|{2} تغييران ينتظرانك|[3,10] :count تغييرات تنتظرك|[11,*] :count تغييرًا ينتظرك', $a['pending'], ['count' => $a['pending']]) }}</span>
                                @endif
                            </span>
                            <span class="mt-3 font-bold text-slate-900 dark:text-white">{{ \App\Support\Brand::assistant() }}</span>
                            <span class="mt-1 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ $a['connected'] ? trans_choice('{1} مربوط بمساعد واحد.|{2} مربوط بمساعدَين.|[3,10] مربوط بـ :count مساعدات.|[11,*] مربوط بـ :count مساعدًا.', $a['connected'], ['count' => $a['connected']]).' '.__('راجع ما ينتظر موافقتك وما نفّذه.') : __('اربطه بـ Claude أو ChatGPT ليضيف الأصناف ويعدّل الأسعار ويحاسب بموافقتك.') }}</span>
                            <span class="mt-3 text-sm font-bold underline-offset-4 group-hover/card:underline">{{ $a['connected'] ? __('فتح المساعدات') : __('اربط مساعدك') }} {{ $arrow }}</span>
                        </a>
                    @endif
                    @if ($s = $help['support'])
                        <div class="flex flex-col rounded-2xl border border-slate-200 p-4 dark:border-slate-800">
                            <span class="grid size-9 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linejoin="round" d="M4 5h16v11H9l-5 4V5z"/><path stroke-linecap="round" d="M8 9.5h8M8 12.5h5"/></svg></span>
                            <span class="mt-3 font-bold text-slate-900 dark:text-white">{{ __('تحدّث مع فريق الدعم') }}</span>
                            @forelse ($s['open'] as $c)
                                <a href="{{ $c['url'] }}" class="mt-2 flex items-center gap-2 rounded-lg bg-slate-50 px-2.5 py-1.5 text-sm hover:bg-slate-100 dark:bg-slate-900 dark:hover:bg-slate-800">
                                    <span class="min-w-0 flex-1 truncate">{{ $c['subject'] }}</span>
                                    @if ($c['unread'])<span class="grid min-w-5 place-items-center rounded-full bg-red-600 px-1 text-[11px] font-bold leading-5 text-white">{{ $c['unread'] }}</span>@endif
                                </a>
                            @empty
                                <span class="mt-1 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('اكتب مشكلتك أو سؤالك، ويرد عليك الفريق هنا وفي التنبيهات.') }}</span>
                            @endforelse
                            @if ($s['new'])<a href="{{ $s['new'] }}" class="btn btn-primary mt-3 !py-2 text-sm">{{ __('تذكرة جديدة') }}</a>@else<a href="{{ $s['url'] }}" class="btn btn-ghost mt-3 !py-2 text-sm">{{ __('دعم المنصة') }}</a>@endif
                        </div>
                    @endif
                </section>
            @endif

            <section>
                <h3 class="mb-2 flex items-center justify-between text-sm font-bold text-slate-900 dark:text-white">
                    <span>{{ __('شرح النظام') }}</span>
                    <span class="text-xs font-normal text-slate-500" data-help-count></span>
                </h3>
                <div class="divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800" data-help-list>
                    @foreach ($help['topics'] as $t)
                        <details class="group/t" data-help-topic data-search="{{ $t['title'].' '.$t['text'] }}">
                            <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-slate-900 [&::-webkit-details-marker]:hidden">
                                <span class="min-w-0 flex-1">{{ $t['title'] }}</span>
                                <svg class="size-4 shrink-0 text-slate-400 transition group-open/t:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                            </summary>
                            <div class="px-4 pb-4">
                                <p class="text-sm leading-7 text-slate-600 dark:text-slate-300">{{ $t['text'] }}</p>
                                @if ($t['url'] && $t['key'] !== $help['current'])<a href="{{ $t['url'] }}" class="mt-2 inline-block text-sm font-bold underline underline-offset-4">{{ __('افتح الشاشة') }} {{ $arrow }}</a>@endif
                            </div>
                        </details>
                    @endforeach
                </div>
                <p class="hidden rounded-2xl border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500 dark:border-slate-700" data-help-empty>
                    {{ __('لا يوجد شرح بهذه الكلمات.') }}
                    @if ($help['support']['new'] ?? null)<a href="{{ $help['support']['new'] }}" class="font-bold underline underline-offset-4">{{ __('اسأل فريق الدعم') }}</a>@endif
                </p>
            </section>

            <button type="button" class="mx-auto block text-xs text-slate-400 underline-offset-4 hover:text-slate-700 hover:underline dark:hover:text-slate-200" data-help-hide>{{ __('إخفاء زر المساعدة') }}</button>
        </div>
    </div>
</dialog>
<script>
    (() => {
        const fab = document.getElementById('helpFab'), panel = document.getElementById('helpPanel');
        if (!fab || !panel) return;
        const search = panel.querySelector('[data-help-search]'), topics = [...panel.querySelectorAll('[data-help-topic]')];
        // بحث يتسامح مع الهمزات والتشكيل والتاء المربوطة والألف المقصورة
        const norm = (s) => s.toLowerCase().normalize('NFKD').replace(/[ً-ٰٟـ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي');
        topics.forEach(t => t.dataset.norm = norm(t.dataset.search));
        const filter = () => {
            const words = norm(search.value.trim()).split(/\s+/).filter(Boolean);
            let shown = 0;
            topics.forEach(t => { const on = words.every(w => t.dataset.norm.includes(w)); t.hidden = !on; t.open = on && words.length > 0 && shown < 1; shown += on ? 1 : 0; });
            panel.querySelector('[data-help-list]').hidden = shown === 0;
            panel.querySelector('[data-help-empty]').classList.toggle('hidden', shown > 0);
            panel.querySelector('[data-help-now]')?.toggleAttribute('hidden', words.length > 0);
            panel.querySelector('[data-help-actions]')?.toggleAttribute('hidden', words.length > 0);
            panel.querySelector('[data-help-count]').textContent = words.length ? shown + ' / ' + topics.length : '';
        };
        search.addEventListener('input', filter);
        const open = () => { panel.showModal(); if (matchMedia('(pointer: fine)').matches) search.focus(); };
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
