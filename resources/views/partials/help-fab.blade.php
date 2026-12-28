{{-- زر «تحتاج مساعدة؟» العائم (TAS-3634): كبسولة في الزاوية تنكمش إلى دائرة عند التمرير، وتفتح صندوق الدعم (TAS-3767، على نمط سلة):
     أربعة تبويبات في أسفله — الرئيسية (التحية وشرح الشاشة والبحث ومركز المساعدة)، والرسائل (مساعد لفين والمحادثة الفورية مع دعم لفين)،
     والأخبار، والتذاكر. يملأ الشاشة على الجوال، ويخفيه المستخدم من الرئيسية أو من التفضيلات --}}
@php $badge = \App\Support\HelpPanel::badge(auth()->user()); @endphp
@php $bot = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 3v2.5"/><circle cx="12" cy="2.6" r=".9" fill="currentColor" stroke="none"/><rect x="4" y="6" width="16" height="13" rx="4.5"/><circle cx="9.2" cy="12" r="1.3" fill="currentColor" stroke="none"/><circle cx="14.8" cy="12" r="1.3" fill="currentColor" stroke="none"/><path stroke-linecap="round" d="M9.5 15.6c1.5 1 3.5 1 5 0M2.5 11v3M21.5 11v3"/></svg>'; @endphp
<button type="button" id="helpFab" class="help-fab group fixed bottom-5 end-5 z-40 flex items-center gap-2.5 rounded-full border border-slate-200 bg-white/95 p-1.5 pe-5 text-slate-900 shadow-[0_10px_30px_-8px_rgb(0_0_0/0.35)] ring-1 ring-black/5 backdrop-blur transition-all duration-300 hover:-translate-y-0.5 hover:shadow-[0_16px_36px_-8px_rgb(0_0_0/0.4)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900 print:hidden dark:border-slate-700 dark:bg-slate-900/95 dark:text-white dark:ring-white/10 dark:focus-visible:outline-white"
        style="margin-bottom: env(safe-area-inset-bottom)" aria-haspopup="dialog" aria-controls="helpPanel" aria-label="{{ __('تحتاج مساعدة؟') }}">
    <span class="relative grid size-11 shrink-0 place-items-center rounded-full bg-slate-900 text-white transition-transform duration-300 group-hover:rotate-[-8deg] dark:bg-white dark:text-slate-900">
        <span class="help-fab-ping absolute inset-0 rounded-full bg-slate-900/30 dark:bg-white/30"></span>
        <span class="relative size-6">{!! $bot !!}</span>
        <span class="absolute -top-1 -end-1 grid min-w-5 place-items-center rounded-full border-2 border-white bg-red-600 px-1 text-[11px] font-bold leading-4 text-white dark:border-slate-900" data-help-badge @if ($badge < 1) hidden @endif>{{ $badge > 9 ? '9+' : $badge }}</span>
    </span>
    <span class="help-fab-label whitespace-nowrap text-[15px] font-bold transition-all duration-300">{{ __('تحتاج مساعدة؟') }}</span>
</button>

<dialog id="helpPanel" class="help-panel m-0 ms-auto h-dvh max-h-dvh w-full max-w-md overflow-hidden border-s border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/40 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-950 dark:text-slate-100" aria-labelledby="helpPanelTitle"
        data-hidden-msg="{{ __('أخفيت زر المساعدة. يمكنك إظهاره من التفضيلات.') }}">
    @php
        $tabs = [
            'home' => [__('الرئيسية'), 'M3 11l9-7 9 7M5 9.5V20h5v-5h4v5h5V9.5', __('مركز المساعدة')],
            'messages' => [__('الرسائل'), 'M4 5h16v11H9l-5 4V5z', __('الرسائل')],
            'news' => [__('الأخبار'), 'M4 5h13v14H6a2 2 0 01-2-2zM17 9h3v8a2 2 0 01-2 2M8 9h5M8 13h5', __('جديد لفين')],
            'tickets' => [__('التذاكر'), 'M4 7a2 2 0 012-2h12a2 2 0 012 2v2a2 2 0 000 4v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2a2 2 0 000-4zM10 5v12', __('تذاكر الدعم')],
        ];
    @endphp
    <div class="flex h-full flex-col">
        <header class="flex shrink-0 items-center gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800" style="padding-top: max(.75rem, env(safe-area-inset-top))" data-box-header>
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-slate-900 text-white dark:bg-white dark:text-slate-900"><span class="size-5">{!! $bot !!}</span></span>
            <h2 id="helpPanelTitle" class="min-w-0 flex-1 truncate text-base font-bold text-slate-900 dark:text-white" data-box-title>{{ __('مركز المساعدة') }}</h2>
            <button type="button" class="-m-1 rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200" aria-label="{{ __('إغلاق') }}" data-help-close>
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 py-5" data-box-scroll>
            <div data-help-body>
                <div class="space-y-3" data-help-loading>
                    <div class="h-36 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-900"></div>
                    <div class="grid grid-cols-2 gap-3"><div class="h-28 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-900"></div><div class="h-28 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-900"></div></div>
                    <div class="h-64 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-900"></div>
                </div>
            </div>
            <button type="button" class="mx-auto mt-5 block text-xs text-slate-400 underline-offset-4 hover:text-slate-700 hover:underline dark:hover:text-slate-200" data-help-hide>{{ __('إخفاء زر المساعدة') }}</button>
        </div>

        <nav class="grid shrink-0 grid-cols-4 border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-950" style="padding-bottom: env(safe-area-inset-bottom)" role="tablist" aria-label="{{ __('صندوق الدعم') }}" data-box-nav>
            @foreach ($tabs as $key => [$label, $path, $title])
                <button type="button" role="tab" aria-selected="{{ $key === 'home' ? 'true' : 'false' }}" data-box-tab="{{ $key }}" data-title="{{ $title }}"
                        class="group/tab relative flex flex-col items-center gap-1 py-2.5 text-[11px] font-semibold text-slate-400 aria-selected:text-slate-950 dark:aria-selected:text-white">
                    <span class="relative">
                        <svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>
                        <span class="absolute -top-1.5 -end-2.5 grid min-w-4 place-items-center rounded-full bg-red-600 px-1 text-[10px] font-bold leading-4 text-white" data-box-tab-badge="{{ $key }}" hidden></span>
                    </span>
                    {{ $label }}
                    <span class="absolute inset-x-6 top-0 h-0.5 rounded-full bg-slate-950 opacity-0 group-aria-selected/tab:opacity-100 dark:bg-white"></span>
                </button>
            @endforeach
        </nav>
    </div>
</dialog>
@php
    $boxAi = \App\Support\AiSupport::on();
    $boxText = [
        // المساعد الذكي باشتراك المنصة (TAS-4069) يحاور التاجر، وإلا يجيب من الشرح والمقالات
        'assistant' => __('مساعد لفين'), 'assistantSub' => $boxAi ? __('مساعد ذكي يجيبك فورًا، ويحوّلك إلى فريق الدعم عند الحاجة') : __('يجيب فورًا من شرح النظام ومقالات مركز المساعدة'),
        'assistantHello' => $boxAi
            ? __('أهلًا :name، أنا مساعد لفين الذكي. اسألني عن أي شاشة أو عملية، وإن احتجت فريق الدعم حوّلتك إليه مع ما دار بيننا.', ['name' => \App\Support\SupportBox::firstName(auth()->user())])
            : __('أهلًا :name، أنا مساعد لفين. اكتب سؤالك عن أي شاشة أو عملية، وسأدلّك على الشرح المناسب.', ['name' => \App\Support\SupportBox::firstName(auth()->user())]),
        'support' => __('دعم لفين'), 'supportSub' => __('يرد الفريق هنا مباشرة، وتصلك الردود في التنبيهات أيضًا'),
        'supportHello' => __('اكتب سؤالك أو مشكلتك، وأرفق صورة الشاشة إن أمكن. يصلك رد الفريق هنا فور كتابته.'),
        'toTeam' => __('تحدّث مع فريق الدعم'), 'handedOff' => __('حوّلتك إلى فريق الدعم مع المحادثة، وسيرد عليك هنا.'), 'read' => __('اقرأ المقالة'), 'openScreen' => __('فتح الشاشة'), 'you' => __('أنت'), 'sending' => __('يُرسل…'),
        'failed' => __('تعذّر الإرسال. حاول مرة أخرى.'), 'thinking' => $boxAi ? __('يكتب…') : __('أبحث في الشرح…'), 'file' => __('مرفق'), 'remove' => __('إزالة'),
        'askPlaceholder' => __('اسأل: كيف أعمل مرتجعًا؟'), 'msgPlaceholder' => __('اكتب رسالتك…'),
        'offline' => __('لم يصلني سؤالك الآن. اختر موضوعًا مما يلي، أو أعد إرسال سؤالك بعد قليل، أو تحدّث مع فريق الدعم:'),
        'choices' => auth()->check() ? \App\Support\SupportBox::choices(auth()->user()) : [],
    ];
@endphp
<script>
    (() => {
        const fab = document.getElementById('helpFab'), panel = document.getElementById('helpPanel');
        if (!fab || !panel) return;
        const T = @json($boxText);
        const URLS = {panel: @json(route('me.help', ['screen' => request()->route()?->getName()])), chat: @json(route('me.help.chat')), send: @json(route('me.help.chat.send')),
            poll: @json(route('me.help.poll')), ask: @json(route('me.help.ask')), handoff: @json(route('me.help.handoff')), read: @json(route('me.help.news.read'))};
        const csrf = () => document.querySelector('meta[name=csrf-token]')?.content;
        const body = panel.querySelector('[data-help-body]'), scroller = panel.querySelector('[data-box-scroll]'), title = panel.querySelector('[data-box-title]');
        const fabBadge = fab.querySelector('[data-help-badge]');
        const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };

        // ===== البحث في الرئيسية: يتسامح مع الهمزات والتشكيل والتاء المربوطة والألف المقصورة =====
        const norm = (s) => s.toLowerCase().normalize('NFKD').replace(/[ً-ٰٟـ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي');
        let topics = [], search = null;
        const filter = () => {
            if (!topics.length || !search) return;
            const words = norm(search.value.trim()).split(/\s+/).filter(Boolean);
            let shown = 0;
            topics.forEach(t => { const on = words.every(w => t.dataset.norm.includes(w)); t.hidden = !on; t.open = on && words.length > 0 && shown < 1; shown += on ? 1 : 0; });
            body.querySelector('[data-help-list]').hidden = shown === 0;
            body.querySelector('[data-help-empty]').classList.toggle('hidden', shown > 0);
            body.querySelectorAll('[data-help-now],[data-help-actions],[data-help-screen-articles],[data-box-shortcuts],[data-box-hero]').forEach(x => x.toggleAttribute('hidden', words.length > 0));
            body.querySelector('[data-help-count]').textContent = words.length ? shown + ' / ' + topics.length : '';
        };

        // ===== العدّادات: الزر والتبويبات =====
        const setCounts = (counts, badge) => {
            if (badge != null) { fabBadge.hidden = badge < 1; fabBadge.textContent = badge > 9 ? '9+' : badge; }
            Object.entries(counts || {}).forEach(([k, n]) => {
                const b = panel.querySelector(`[data-box-tab-badge="${k}"]`);
                if (b) { b.hidden = !(n > 0) || (k === tab && k === 'news'); b.textContent = n > 9 ? '9+' : n; }
            });
        };
        const getJson = (url, opts = {}) => fetch(url, {headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': csrf(), ...(opts.headers || {})}, ...opts})
            .then(r => { if (!r.ok) throw r; return r.json(); });

        // ===== التبويبات =====
        let tab = 'home', thread = null;
        const setTab = (t) => {
            tab = t;
            panel.querySelectorAll('[data-box-tab]').forEach(b => b.setAttribute('aria-selected', b.dataset.boxTab === t ? 'true' : 'false'));
            body.querySelectorAll('[data-box-pane]').forEach(p => p.hidden = p.dataset.boxPane !== t);
            title.textContent = panel.querySelector(`[data-box-tab="${t}"]`).dataset.title;
            panel.querySelector('[data-help-hide]').hidden = t !== 'home';
            if (t !== 'messages') closeThread();
            if (t === 'news') {
                panel.querySelector('[data-box-tab-badge="news"]').hidden = true;
                getJson(URLS.read, {method: 'POST'}).then(d => setCounts(d.counts, d.badge)).catch(() => {});
            }
            scroller.scrollTop = 0;
        };
        panel.querySelectorAll('[data-box-tab]').forEach(b => b.addEventListener('click', () => { if (loaded) setTab(b.dataset.boxTab); }));

        // ===== المحادثات =====
        let lastId = 0, timer = null, files = [], hist = []; // hist: المحادثة مع المساعد الذكي تُرسل مع كل سؤال وعند التحويل
        const log = () => body.querySelector('[data-box-log]'), input = () => body.querySelector('[data-box-input]');
        const toBottom = () => requestAnimationFrame(() => scroller.scrollTop = scroller.scrollHeight);
        const bubble = (mine, name, text, time) => {
            const row = el('div', 'flex ' + (mine ? 'justify-end' : 'justify-start'));
            const b = el('div', 'max-w-[85%] rounded-2xl px-3.5 py-2.5 text-sm leading-6 ' + (mine ? 'rounded-ee-md bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'rounded-es-md bg-slate-100 dark:bg-slate-800/80'));
            if (!mine && name) b.append(el('p', 'mb-0.5 text-xs font-bold opacity-70', name));
            if (text) { const t = el('p', 'whitespace-pre-line break-words text-start', text); t.dir = 'auto'; b.append(t); }
            if (time) b.append(el('p', 'mt-1 text-[10px] opacity-60', time));
            row.append(b); log().append(row);
            return b;
        };
        const addMessage = (m) => {
            if (m.id <= lastId) return;
            lastId = m.id;
            const b = bubble(m.mine, m.name, m.body, m.time);
            m.files.forEach(f => {
                const a = el('a', 'mt-1.5 block'); a.href = f.url; a.target = '_blank'; a.rel = 'noopener';
                if (f.image) { const img = el('img', 'max-h-40 rounded-lg'); img.src = f.url; img.alt = f.name; img.loading = 'lazy'; a.append(img); }
                else a.append(el('span', 'underline underline-offset-4', '📎 ' + f.name));
                b.insertBefore(a, b.lastChild);
            });
        };
        const pull = () => getJson(URLS.chat + '?after=' + lastId).then(d => {
            const before = lastId; (d.messages || []).forEach(addMessage); setCounts(d.counts, d.badge);
            if (lastId > before) toBottom();
        }).catch(() => {});
        const stopPoll = () => { clearInterval(timer); timer = null; };
        const openThread = (kind) => {
            if (tab !== 'messages') setTab('messages');
            thread = kind; lastId = 0; files = []; renderFiles();
            if (kind === 'assistant') hist = [];
            const pane = body.querySelector('[data-box-pane="messages"]');
            pane.querySelector('[data-box-threads]').hidden = true;
            pane.querySelector('[data-box-thread]').hidden = false;
            pane.querySelector('[data-box-thread-title]').textContent = T[kind];
            pane.querySelector('[data-box-thread-sub]').textContent = T[kind + 'Sub'];
            pane.querySelector('[data-box-attach]').hidden = kind !== 'support';
            input().placeholder = kind === 'support' ? T.msgPlaceholder : T.askPlaceholder;
            log().innerHTML = '';
            bubble(false, T[kind], T[kind + 'Hello']);
            if (kind === 'support') { pull().then(toBottom); stopPoll(); timer = setInterval(() => { if (!document.hidden && panel.open) pull(); }, {{ \App\Support\SupportBox::POLL_OPEN }} * 1000); }
            if (matchMedia('(pointer: fine)').matches) input().focus();
        };
        function closeThread() {
            stopPoll(); thread = null;
            const pane = body.querySelector('[data-box-pane="messages"]');
            if (!pane) return;
            pane.querySelector('[data-box-threads]').hidden = false;
            pane.querySelector('[data-box-thread]').hidden = true;
        }
        const renderFiles = () => {
            const list = body.querySelector('[data-box-files-list]');
            if (!list) return;
            list.innerHTML = '';
            files.forEach((f, i) => {
                const chip = el('span', 'inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-1 text-xs dark:bg-slate-800', f.name);
                const x = el('button', 'font-bold opacity-60 hover:opacity-100', '×'); x.type = 'button'; x.setAttribute('aria-label', T.remove);
                x.addEventListener('click', () => { files.splice(i, 1); renderFiles(); });
                chip.append(x); list.append(chip);
            });
        };
        const answer = (d, q) => {
            const b = bubble(false, T.assistant, d.text);
            d.links.forEach(l => {
                const card = el(l.url ? 'a' : 'div', 'mt-2 block rounded-xl border border-slate-200 bg-white p-2.5 text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100' + (l.url ? ' hover:border-slate-900 dark:hover:border-white' : ''));
                if (l.url) { card.href = l.url; card.target = '_blank'; card.rel = 'noopener'; }
                card.append(el('span', 'block text-sm font-bold', l.title));
                if (l.text) card.append(el('span', 'mt-0.5 line-clamp-3 block text-xs leading-5 opacity-75', l.text));
                if (l.url) card.append(el('span', 'mt-1 block text-xs font-bold underline underline-offset-4', l.kind === 'topic' ? T.openScreen : T.read)); // شرح الشاشة يفتح شاشته (مراجعة TAS-3767)
                b.append(card);
            });
            // الرد الآلي حين لا يجد المساعد جوابًا: مواضيع يختار منها التاجر، وكل خيار يُرسل سؤالًا
            if (d.choices?.length) {
                const row = el('div', 'mt-2.5 flex flex-wrap gap-1.5');
                d.choices.forEach(c => {
                    const ch = el('button', 'rounded-full border border-slate-300 bg-white px-3 py-1 text-xs font-bold text-slate-800 hover:border-slate-900 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100 dark:hover:border-white', c);
                    ch.type = 'button'; ch.dataset.boxChoice = c;
                    ch.addEventListener('click', () => ask(c));
                    row.append(ch);
                });
                b.append(row);
            }
            if (d.escalate) {
                const go = el('button', 'mt-2.5 rounded-full border px-3 py-1 text-xs font-bold ' + (d.handoff ? 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' : 'border-current'), T.toTeam); go.type = 'button';
                go.dataset.boxHandoff = d.handoff ? '1' : '0';
                // مع المساعد الذكي تنتقل المحادثة كلها إلى الفريق (TAS-4069)، وإلا يُنقل السؤال إلى خانة الرسالة
                go.addEventListener('click', () => {
                    if (!d.ai || !hist.length) { openThread('support'); input().value = q; return; }
                    go.disabled = true;
                    getJson(URLS.handoff, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({history: hist})})
                        .then(() => { openThread('support'); window.toast?.(T.handedOff, 'success'); })
                        .catch(() => { go.disabled = false; window.toast?.(T.failed, 'error'); });
                });
                b.append(go);
            }
            toBottom();
        };

        // سؤال المساعد: إن تعذّر الاتصال يرد في المحادثة نفسها بالخيارات وزر الفريق، لا بتنبيه خطأ
        const ask = (text) => {
            bubble(true, null, text); toBottom();
            const wait = bubble(false, T.assistant, T.thinking);
            return getJson(URLS.ask, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({q: text, history: hist})})
                .then(d => {
                    wait.parentElement.remove(); answer(d, text);
                    if (d.ai) hist = [...hist, {role: 'user', text}, {role: 'assistant', text: d.text}].slice(-{{ \App\Support\AiSupport::HISTORY * 2 }});
                })
                .catch(() => { wait.parentElement.remove(); answer({text: T.offline, links: [], choices: T.choices, escalate: !!body.querySelector('[data-box-go="support"]')}, text); });
        };

        // ===== تحميل المحتوى عند أول فتح، وربط عناصره =====
        let loading = null, loaded = false;
        const bind = () => {
            search = body.querySelector('[data-help-search]');
            topics = [...body.querySelectorAll('[data-help-topic]')];
            topics.forEach(t => t.dataset.norm = norm(t.dataset.search));
            search?.addEventListener('input', filter);
            const c = body.querySelector('[data-box-counts]');
            if (c) setCounts(JSON.parse(c.dataset.boxCounts), +c.dataset.boxBadge);
            body.querySelectorAll('[data-box-go]').forEach(b => b.addEventListener('click', () => {
                const k = b.dataset.boxGo;
                if (k === 'ticket') { setTab('tickets'); const d = body.querySelector('[data-box-new-ticket]'); if (d) { d.open = true; d.querySelector('input')?.focus(); } }
                else openThread(k);
            }));
            body.querySelectorAll('[data-box-tab-link]').forEach(b => b.addEventListener('click', () => setTab(b.dataset.boxTabLink)));
            body.querySelector('[data-box-back]')?.addEventListener('click', closeThread);
            body.querySelector('[data-box-files]')?.addEventListener('change', (e) => { files = [...files, ...e.target.files].slice(0, 5); e.target.value = ''; renderFiles(); });
            const inp = input();
            inp?.addEventListener('input', () => { inp.style.height = 'auto'; inp.style.height = Math.min(inp.scrollHeight, 144) + 'px'; });
            inp?.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); inp.form.requestSubmit(); } });
            body.querySelector('[data-box-compose]')?.addEventListener('submit', (e) => {
                e.preventDefault();
                const text = inp.value.trim(), btn = body.querySelector('[data-box-send]');
                if (!text && !files.length) return;
                btn.disabled = true;
                if (thread === 'assistant') {
                    inp.value = '';
                    ask(text).finally(() => btn.disabled = false);
                    return;
                }
                const fd = new FormData(); fd.append('body', text); fd.append('after', lastId); files.forEach(f => fd.append('files[]', f));
                getJson(URLS.send, {method: 'POST', body: fd})
                    .then(d => { inp.value = ''; inp.style.height = ''; files = []; renderFiles(); (d.messages || []).forEach(addMessage); setCounts(d.counts, d.badge); toBottom(); })
                    .catch(async (r) => { let m = T.failed; try { const j = await r.json(); m = Object.values(j.errors || {})[0]?.[0] || m; } catch {} window.toast?.(m, 'error'); })
                    .finally(() => btn.disabled = false);
            });
        };
        const load = () => loading ??= fetch(URLS.panel, {headers: {'Accept': 'text/html'}})
            .then(r => { if (!r.ok) throw r; return r.text(); })
            .then(html => { body.innerHTML = html; loaded = true; bind(); setTab(tab); })
            .catch(() => { loading = null; body.innerHTML = ''; body.append(el('p', 'rounded-2xl border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500 dark:border-slate-700', @json(__('تعذّر تحميل المساعدة. أغلق اللوحة وافتحها مرة أخرى.')))); });
        const open = () => { panel.showModal(); load().then(() => { if (tab === 'home' && search && matchMedia('(pointer: fine)').matches) search.focus(); if (thread === 'support') pull(); }); };
        fab.addEventListener('click', open);
        panel.querySelector('[data-help-close]').addEventListener('click', () => panel.close());
        panel.addEventListener('click', (e) => { if (e.target === panel) panel.close(); }); // النقر على الخلفية
        // «?» يفتح اللوحة من أي مكان خارج حقول الكتابة
        document.addEventListener('keydown', (e) => {
            if (e.key === '?' && !e.ctrlKey && !e.metaKey && !e.altKey && !e.target.closest('input,textarea,select,[contenteditable]') && !document.querySelector('dialog[open]')) { e.preventDefault(); open(); }
        });
        // والنافذة مغلقة: تتحدث شارة الزر دوريًا (POLL_IDLE) والصفحة ظاهرة، فيعرف التاجر برد الفريق دون تحديث الصفحة
        setInterval(() => { if (!document.hidden && !panel.open) getJson(URLS.poll).then(d => setCounts(d.counts, d.badge)).catch(() => {}); }, {{ \App\Support\SupportBox::POLL_IDLE }} * 1000);
        // لا يغطي أزرار شريط ثابت أسفل الصفحة (مثل «حفظ التصميم»، TAS-3771): يرتفع فوقها ما دامت تحته، ويعود حين تبتعد
        let liftFrame = 0;
        const lift = () => {
            cancelAnimationFrame(liftFrame);
            liftFrame = requestAnimationFrame(() => {
                // الموضع الأصلي بلا الإزاحة الحالية (offset لا يتأثر بـ translate ولا بحركته)
                const f = {left: fab.offsetLeft, top: fab.offsetTop, right: fab.offsetLeft + fab.offsetWidth, bottom: fab.offsetTop + fab.offsetHeight};
                let up = 0;
                document.querySelectorAll('main [class*="sticky"][class*="bottom-"], [data-fab-avoid]').forEach((bar) => {
                    if (getComputedStyle(bar).position === 'static') return;
                    bar.querySelectorAll('button, a, input, select').forEach((el) => {
                        const r = el.getBoundingClientRect();
                        if (r.width && r.height && r.left < f.right && r.right > f.left && r.top < f.bottom && r.bottom > f.top) up = Math.max(up, f.bottom - r.top + 12);
                    });
                });
                fab.style.translate = up ? `0 -${Math.round(up)}px` : '';
                fab.classList.toggle('is-lifted', up > 0); // دائرة بلا النص وهو مرفوع، فيغطي أقل
            });
        };
        addEventListener('resize', lift);
        document.addEventListener('scroll', lift, {capture: true, passive: true});
        addEventListener('load', lift); lift();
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
            fetch(@json(route('me.preferences')), {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf()}, body: JSON.stringify({help_fab: false})})
                .then(r => { if (!r.ok) throw r; panel.close(); fab.remove(); window.toast?.(panel.dataset.hiddenMsg, 'success'); })
                .catch(() => window.toast?.(@json(__('تعذّر الحفظ. حاول مرة أخرى.')), 'error'));
        });
    })();
</script>
