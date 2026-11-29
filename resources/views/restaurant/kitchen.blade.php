<x-layouts.app :title="__('شاشة المطبخ')">
    <x-slot:subtitle>{{ __('تصل الطلبات من نقطة البيع فور إرسالها، وتتحدث الشاشة تلقائيًا. المس الزر لنقل الطلب إلى الخطوة التالية.') }}</x-slot:subtitle>
    <x-slot:actions>
        @if ($branches->count() > 1)
            <form method="GET" class="flex items-center gap-2">
                <label class="sr-only" for="kBranch">{{ __('الفرع') }}</label>
                <select id="kBranch" name="branch" class="input !py-1.5" onchange="this.form.submit()">
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branchId)>{{ $b->name }}</option>@endforeach
                </select>
            </form>
        @endif
        @if ($stations->isNotEmpty())
            <form method="GET" class="flex items-center gap-2">
                @if ($branches->count() > 1)<input type="hidden" name="branch" value="{{ $branchId }}">@endif
                <label class="sr-only" for="kStation">{{ __('القسم') }}</label>
                <select id="kStation" name="station" class="input !py-1.5" onchange="this.form.submit()">
                    <option value="">{{ __('كل الأقسام') }}</option>
                    @foreach ($stations as $st)<option value="{{ $st->id }}" @selected($station === $st->id)>{{ $st->name }}</option>@endforeach
                    <option value="main" @selected($station === 'main')>{{ __('المطبخ العام') }}</option>
                </select>
            </form>
        @endif
        <button type="button" class="btn btn-ghost" id="kPrint" aria-pressed="false" title="{{ __('طباعة كل تذكرة جديدة على طابعة هذا الجهاز') }}">{{ __('الطباعة التلقائية: متوقفة') }}</button>
        <button type="button" class="btn btn-ghost" id="kSound" aria-pressed="true" title="{{ __('تنبيه صوتي عند وصول طلب جديد') }}">{{ __('الصوت: يعمل') }}</button>
        <button type="button" class="btn btn-ghost" onclick="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen?.()">{{ __('ملء الشاشة') }}</button>
    </x-slot:actions>

    <div id="kStatus" class="mb-3 flex flex-wrap items-center gap-2 text-sm text-slate-500" aria-live="polite"></div>
    <div class="grid gap-4 lg:grid-cols-3">
        @foreach (['new' => 'جديد', 'preparing' => 'قيد التحضير', 'ready' => 'جاهز للتقديم'] as $st => $label)
            <section class="min-w-0" aria-labelledby="col-{{ $st }}">
                <h2 id="col-{{ $st }}" class="mb-2 flex items-center gap-2 text-base font-bold">{{ __($label) }} <span class="badge tabular-nums" data-count="{{ $st }}">0</span></h2>
                <div class="space-y-3" data-col="{{ $st }}"></div>
            </section>
        @endforeach
    </div>
    <details class="mt-6">
        <summary class="cursor-pointer text-sm font-semibold text-slate-600 dark:text-slate-300">{{ __('قُدّم مؤخرًا (آخر 10 دقائق)') }} <span class="badge tabular-nums" data-count="served">0</span></summary>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-col="served"></div>
    </details>

    <script>
    (() => {
        const FEED = @json(route('kitchen.feed', ['branch' => $branchId, 'station' => $station])), ALL = @json($station === ''), csrf = document.querySelector('meta[name=csrf-token]').content;
        const LABEL = {new: __('بدء التحضير'), preparing: __('جاهز'), ready: __('تم التقديم')}, BACK = {preparing: 'new', ready: 'preparing', served: 'ready'};
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
        const qty = n => String(Math.round(n * 1000) / 1000);
        let seen = null, sound = localStorage.getItem('kitchen.sound') !== 'off', skew = 0, list = [];
        const sBtn = document.getElementById('kSound');
        const paintSound = () => { sBtn.textContent = sound ? __('الصوت: يعمل') : __('الصوت: متوقف'); sBtn.setAttribute('aria-pressed', sound); };
        sBtn.addEventListener('click', () => { sound = !sound; localStorage.setItem('kitchen.sound', sound ? 'on' : 'off'); paintSound(); }); paintSound();
        // الطباعة التلقائية لكل جهاز وقسم: جهاز قسم المشويات يطبع تذاكر المشويات على طابعته
        const PK = 'kitchen.print.' + @json($branchId . ':' . $station), pBtn = document.getElementById('kPrint');
        let autoPrint = localStorage.getItem(PK) === 'on', queue = [];
        const paintPrint = () => { pBtn.textContent = autoPrint ? __('الطباعة التلقائية: تعمل') : __('الطباعة التلقائية: متوقفة'); pBtn.setAttribute('aria-pressed', autoPrint); };
        pBtn.addEventListener('click', () => { autoPrint = !autoPrint; localStorage.setItem(PK, autoPrint ? 'on' : 'off'); paintPrint(); }); paintPrint();
        const printNext = () => { const u = queue.shift(); if (!u) return; window.printFrame ? printFrame(u) : open(u, '_blank'); if (queue.length) setTimeout(printNext, 2500); };
        function beep() {
            if (!sound) return;
            try { const a = new (window.AudioContext || window.webkitAudioContext)(); [0, .25].forEach(t => { const o = a.createOscillator(), g = a.createGain(); o.frequency.value = 988; g.gain.setValueAtTime(.2, a.currentTime + t); g.gain.exponentialRampToValueAtTime(.001, a.currentTime + t + .2); o.connect(g).connect(a.destination); o.start(a.currentTime + t); o.stop(a.currentTime + t + .2); }); } catch {}
        }
        const mins = iso => Math.max(0, Math.floor((Date.now() - skew - new Date(iso)) / 60000));
        const card = t => {
            const m = mins(t.at), late = t.status !== 'served' && m >= 15;
            return `<article class="card !p-0 overflow-hidden ${late ? 'ring-2 ring-slate-900 dark:ring-white' : ''}" data-id="${t.id}">
                <header class="flex items-start justify-between gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                    <div class="min-w-0"><div class="text-2xl font-extrabold leading-none tabular-nums">#${t.number}</div>
                        <div class="mt-1 truncate font-semibold">${esc(t.place)}${t.guests ? ` · ${__(':n أشخاص').replace(':n', t.guests)}` : ''}${ALL && t.station ? ` <span class="badge">${esc(t.station)}</span>` : ''}${t.seq > 1 ? ` <span class="badge">${__('إضافة :n').replace(':n', t.seq - 1)}</span>` : ''}${t.order_status === 'cancelled' ? ` <span class="badge badge-bad">${__('الطلب ملغى')}</span>` : ''}</div></div>
                    <div class="shrink-0 text-end"><div class="text-lg font-bold tabular-nums ${late ? 'underline decoration-2 underline-offset-4' : ''}" data-at="${esc(t.at)}">${m} ${__('د')}</div><div class="text-xs text-slate-500">${esc(t.by || '')}</div></div>
                </header>
                <ul class="space-y-1.5 px-4 py-3 text-base">${t.items.map(i => `<li class="flex gap-2 ${i.void ? 'text-slate-400 line-through' : ''}"><b class="w-10 shrink-0 tabular-nums" dir="ltr">${qty(i.qty)}×</b><span class="min-w-0"><span class="font-semibold">${esc(i.name)}</span>${i.void ? ` <span class="badge badge-bad no-underline">${__('ملغى')}</span>` : ''}${i.mods ? `<span class="block text-sm font-semibold">+ ${esc(i.mods)}</span>` : ''}${i.note ? `<span class="block text-sm font-medium text-slate-600 dark:text-slate-300">← ${esc(i.note)}</span>` : ''}</span></li>`).join('')}</ul>
                ${t.notes ? `<p class="border-t border-dashed border-slate-200 px-4 py-2 text-sm dark:border-slate-700"><b>${__('ملاحظة:')}</b> ${esc(t.notes)}</p>` : ''}
                <footer class="flex gap-2 border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                    ${LABEL[t.status] ? `<button type="button" class="btn btn-primary flex-1 py-2.5" data-go="${t.id}">${LABEL[t.status]}</button>` : ''}
                    ${BACK[t.status] ? `<button type="button" class="btn btn-ghost" data-back="${t.id}" title="${__('رجوع خطوة')}">${__('تراجع')}</button>` : ''}
                    <button type="button" class="btn btn-ghost" data-print="${esc(t.print_url)}" title="${__('طباعة التذكرة')}">${__('طباعة')}</button>
                </footer>
            </article>`;
        };
        function paint() {
            for (const st of ['new', 'preparing', 'ready', 'served']) {
                const rows = list.filter(t => t.status === st);
                document.querySelector(`[data-col="${st}"]`).innerHTML = rows.length ? rows.map(card).join('') : `<p class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-sm text-slate-500 dark:border-slate-700">${st === 'new' ? __('لا توجد طلبات جديدة.') : __('لا شيء هنا.')}</p>`;
                document.querySelector(`[data-count="${st}"]`).textContent = rows.length;
            }
        }
        async function load() {
            try {
                const r = await fetch(FEED, {headers: {Accept: 'application/json'}, cache: 'no-store'});
                if (!r.ok) throw 0;
                const d = await r.json();
                skew = Date.now() - new Date(d.now);
                const fresh = seen ? d.tickets.filter(t => t.status === 'new' && !seen.has(t.id)) : [];
                seen = new Set(d.tickets.map(t => t.id)); list = d.tickets; paint();
                if (fresh.length) beep();
                if (fresh.length && autoPrint) { const idle = !queue.length; queue.push(...fresh.map(t => t.print_url)); if (idle) printNext(); }
                document.getElementById('kStatus').textContent = __('آخر تحديث :t').replace(':t', new Date().toLocaleTimeString('en-GB', {hour: '2-digit', minute: '2-digit', second: '2-digit'}));
            } catch { document.getElementById('kStatus').textContent = __('تعذّر التحديث — نعيد المحاولة تلقائيًا.'); }
        }
        async function move(id, status) {
            const t = list.find(x => x.id === id); if (!t) return;
            const r = await fetch(t.update_url, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(status ? {status} : {})});
            if (r.ok) { t.status = (await r.json()).status; paint(); }
            load();
        }
        document.addEventListener('click', e => {
            const go = e.target.closest('[data-go]'), back = e.target.closest('[data-back]'), pr = e.target.closest('[data-print]');
            if (go) move(+go.dataset.go);
            if (back) move(+back.dataset.back, BACK[list.find(x => x.id === +back.dataset.back)?.status]);
            if (pr) window.printFrame ? printFrame(pr.dataset.print) : open(pr.dataset.print, '_blank');
        });
        load(); setInterval(() => document.hidden || load(), 7000);
        setInterval(() => document.querySelectorAll('[data-at]').forEach(el => el.textContent = mins(el.dataset.at) + ' ' + __('د')), 30000);
    })();
    </script>
</x-layouts.app>
