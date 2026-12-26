<x-layouts.app :title="__('شاشة المطبخ')">
    <x-slot:subtitle>{{ \App\Platform\PosControls::words(__('تصل الطلبات من نقطة البيع فور إرسالها، وتتحدث الشاشة تلقائيًا. المس الزر لنقل الطلب إلى الخطوة التالية.'), __('تصل الطلبات فور إرسالها، وتتحدث الشاشة تلقائيًا. المس الزر لنقل الطلب إلى الخطوة التالية.')) }}</x-slot:subtitle>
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
        <button type="button" class="btn btn-ghost" id="kOutBtn" title="{{ __('تعليم صنف نفد من المطبخ: لا يُطلب في الفرع حتى نهاية اليوم') }}">{{ __('الأصناف النافدة') }} <span class="badge badge-warn hidden tabular-nums" id="kOutCount">0</span></button>
        <button type="button" class="btn btn-ghost" id="kPrint" aria-pressed="false" title="{{ __('طباعة كل تذكرة جديدة على طابعة هذا الجهاز') }}">{{ __('الطباعة التلقائية: متوقفة') }}</button>
        @if ($labels['on'])<button type="button" class="btn btn-ghost" id="kLabels" aria-pressed="false" title="{{ __('طباعة ملصق لكل كوب وعلبة في كل تذكرة جديدة على طابعة هذا الجهاز') }}">{{ __('الملصقات التلقائية: متوقفة') }}</button>@endif
        <button type="button" class="btn btn-ghost" id="kSound" aria-pressed="true" title="{{ __('تنبيه صوتي عند وصول طلب جديد') }}">{{ __('الصوت: يعمل') }}</button>
        <button type="button" class="btn btn-ghost" onclick="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen?.()">{{ __('ملء الشاشة') }}</button>
    </x-slot:actions>

    <div id="kStatus" class="mb-3 flex flex-wrap items-center gap-2 text-sm text-slate-500" aria-live="polite"></div>
    {{-- طلبات مدفوعة من أيام سابقة لم تُحرَّك تذاكرها (TAS-3934): منفصلة عن طابور اليوم، وتُغلق «قُدّم» دفعة واحدة --}}
    <section id="kStale" class="card mb-4 !p-4" aria-labelledby="kStaleTitle" hidden>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 id="kStaleTitle" class="flex items-center gap-2 text-base font-bold">{{ __('من أيام سابقة') }} <span class="badge badge-warn tabular-nums" data-count="stale">0</span></h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('طلبات مدفوعة من أيام سابقة لم تُحرَّك تذاكرها، والغالب أنها سُلّمت. أغلقها «قُدّم» إن كانت سُلّمت، ولا ترفضها إلا إن لم تُسلَّم.') }}</p>
            </div>
            <button type="button" class="btn btn-primary shrink-0" id="kStaleClose">{{ __('قُدّمت كلها') }}</button>
        </div>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-col="stale"></div>
    </section>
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

    <dialog id="kCxDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="kCxTitle">
        <form id="kCxForm" method="dialog">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <h3 id="kCxTitle" class="text-lg font-bold">{{ __('إلغاء الطلب') }}</h3>
                <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <div class="space-y-3 px-5 py-4">
                <p id="kCxInfo" class="text-sm text-slate-600 dark:text-slate-300"></p>
                <p id="kCxWarn" class="rounded-lg border-2 border-slate-900 px-3 py-2 text-sm font-semibold dark:border-white" role="alert" hidden></p>
                <div><label class="label" for="kCxReason" id="kCxReasonLabel">{{ __('سبب الإلغاء') }}</label>
                    <select id="kCxReason" class="input w-full" required>
                        <option value="">{{ __('اختر السبب') }}</option>
                        @foreach (['نفد أحد الأصناف', 'طلب العميل الإلغاء', 'تأخر التحضير', 'طلب مكرر', 'خطأ في الطلب'] as $r)<option>{{ __($r) }}</option>@endforeach
                        <option value="other">{{ __('سبب آخر') }}</option>
                    </select></div>
                <div id="kCxOtherWrap" hidden><label class="label" for="kCxOther">{{ __('اكتب السبب') }}</label><input id="kCxOther" class="input w-full" maxlength="200"></div>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('رجوع') }}</button>
                <button type="submit" class="btn btn-primary" id="kCxGo">{{ __('إلغاء الطلب') }}</button>
            </div>
        </form>
    </dialog>
    <dialog id="kOutDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="kOutTitle">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
            <h3 id="kOutTitle" class="text-lg font-bold">{{ __('الأصناف النافدة') }}</h3>
            <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <div class="px-5 py-4">
            <label class="sr-only" for="kOutQ">{{ __('بحث') }}</label>
            <input id="kOutQ" type="search" class="input w-full" placeholder="{{ __('ابحث عن صنف…') }}" autocomplete="off">
            <p class="mt-2 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('الصنف النافد يظهر معطّلًا في نقطة البيع وتطبيق النادل، ولا يُطلب في هذا الفرع حتى نهاية اليوم، ثم يعود متاحًا تلقائيًا.'), __('الصنف النافد يظهر معطّلًا في المنيو والمتجر، ولا يُطلب في هذا الفرع حتى نهاية اليوم، ثم يعود متاحًا تلقائيًا.')) }}</p>
            <ul id="kOutList" class="mt-2 max-h-[55vh] divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800"></ul>
        </div>
    </dialog>

    <script>window.PRINT_CFG = {{ \Illuminate\Support\Js::from($printCfg) }};</script>
    <script>
    (() => {
        const FEED = @json(route('kitchen.feed', ['branch' => $branchId, 'station' => $station])), STALE_URL = @json(route('kitchen.stale.close')), ALL = @json($station === ''), csrf = document.querySelector('meta[name=csrf-token]').content;
        const LABEL = {new: __('بدء التحضير'), preparing: __('جاهز'), ready: __('تم التقديم')}, BACK = {preparing: 'new', ready: 'preparing', served: 'ready'};
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
        const qty = n => String(Math.round(n * 1000) / 1000);
        let seen = null, sound = localStorage.getItem('kitchen.sound') !== 'off', skew = 0, list = [];
        const sBtn = document.getElementById('kSound');
        const paintSound = () => { sBtn.textContent = sound ? __('الصوت: يعمل') : __('الصوت: متوقف'); sBtn.setAttribute('aria-pressed', sound); };
        sBtn.addEventListener('click', () => { sound = !sound; localStorage.setItem('kitchen.sound', sound ? 'on' : 'off'); paintSound(); }); paintSound();
        // الطباعة التلقائية لكل جهاز وقسم: جهاز قسم المشويات يطبع تذاكر المشويات على طابعته
        const PK = 'kitchen.print.' + @json($branchId . ':' . $station), pBtn = document.getElementById('kPrint');
        let autoPrint = (localStorage.getItem(PK) ?? @json($flow === 'printer' ? 'on' : 'off')) === 'on', queue = [];
        const paintPrint = () => { pBtn.textContent = autoPrint ? __('الطباعة التلقائية: تعمل') : __('الطباعة التلقائية: متوقفة'); pBtn.setAttribute('aria-pressed', autoPrint); };
        pBtn.addEventListener('click', () => { autoPrint = !autoPrint; localStorage.setItem(PK, autoPrint ? 'on' : 'off'); paintPrint(); }); paintPrint();
        // الملصقات التلقائية لكل جهاز وقسم (TAS-3948)، والافتراضي من إعداد المنشأة
        const LK = 'kitchen.labels.' + @json($branchId . ':' . $station), lBtn = document.getElementById('kLabels');
        let autoLabels = !!lBtn && (localStorage.getItem(LK) ?? @json($labels['kitchen_auto'] ? 'on' : 'off')) === 'on';
        const paintLabels = () => { if (!lBtn) return; lBtn.textContent = autoLabels ? __('الملصقات التلقائية: تعمل') : __('الملصقات التلقائية: متوقفة'); lBtn.setAttribute('aria-pressed', autoLabels); };
        lBtn?.addEventListener('click', () => { autoLabels = !autoLabels; localStorage.setItem(LK, autoLabels ? 'on' : 'off'); paintLabels(); }); paintLabels();
        const printNext = () => { const u = queue.shift(); if (!u) return; window.printFrame ? printFrame(u) : open(u, '_blank'); if (queue.length) setTimeout(printNext, 2500); };
        function beep() {
            if (!sound) return;
            try { const a = new (window.AudioContext || window.webkitAudioContext)(); [0, .25].forEach(t => { const o = a.createOscillator(), g = a.createGain(); o.frequency.value = 988; g.gain.setValueAtTime(.2, a.currentTime + t); g.gain.exponentialRampToValueAtTime(.001, a.currentTime + t + .2); o.connect(g).connect(a.destination); o.start(a.currentTime + t); o.stop(a.currentTime + t + .2); }); } catch {}
        }
        const mins = iso => Math.max(0, Math.floor((Date.now() - skew - new Date(iso)) / 60000));
        // مدة الانتظار (BUG-4956): ثوانٍ قبل الدقيقة، ثم دقائق، ثم ساعات ودقائق بعد الساعة، ثم أيام وساعات بعد اليوم («ساعة و5 دقائق»، «17 يومًا و5 ساعات»)
        const secs = iso => Math.max(0, Math.floor((Date.now() - skew - new Date(iso)) / 1000));
        const AR = document.documentElement.lang === 'ar';
        const count = (n, f) => {
            if (!AR) return `${n} ${n === 1 ? f[4] : f[5]}`;
            const r = n % 100;
            return n === 1 ? f[0] : n === 2 ? f[1] : `${n} ${r >= 3 && r <= 10 ? f[2] : r >= 11 ? f[3] : f[0]}`;
        };
        const SEC = ['ثانية', 'ثانيتان', 'ثوانٍ', 'ثانية', 'sec', 'sec'], MIN = ['دقيقة', 'دقيقتان', 'دقائق', 'دقيقة', 'min', 'min'], HR = ['ساعة', 'ساعتان', 'ساعات', 'ساعة', 'hr', 'hr'], DAY = ['يوم', 'يومان', 'أيام', 'يومًا', 'day', 'days'];
        const duration = s => {
            const m = Math.floor(s / 60);
            const [big, bigUnit, small, smallUnit] = s < 60 ? [s, SEC, 0, null] : m < 60 ? [m, MIN, 0, null] : m < 1440 ? [Math.floor(m / 60), HR, m % 60, MIN] : [Math.floor(m / 1440), DAY, Math.floor(m % 1440 / 60), HR];
            if (!big) return __('الآن');
            return small ? `${count(big, bigUnit)}${AR ? ' و' : ' '}${count(small, smallUnit)}` : count(big, bigUnit);
        };
        // بعد يوم كامل (TAS-3929): وقت الطلب نفسه ثابتًا بالتاريخ والثواني بدل مدة تكبر («09/12/2026 23:15:01»)
        const p2 = n => String(n).padStart(2, '0');
        const stamp = iso => { const d = new Date(iso); return `\u2066${p2(d.getDate())}/${p2(d.getMonth() + 1)}/${d.getFullYear()} ${p2(d.getHours())}:${p2(d.getMinutes())}:${p2(d.getSeconds())}\u2069`; };
        const age = iso => { const s = secs(iso); return s < 86400 ? duration(s) : stamp(iso); };
        const card = t => {
            const m = mins(t.at), late = t.status !== 'served' && !t.void_slip && m >= 15;
            return `<article class="card !p-0 overflow-hidden ${late ? 'ring-2 ring-slate-900 dark:ring-white' : ''} ${t.void_slip ? 'border-2 border-dashed !border-slate-900 dark:!border-white' : ''}" data-id="${t.id}">
                <header class="flex items-start justify-between gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                    <div class="min-w-0"><div class="text-2xl font-extrabold leading-none tabular-nums">#${t.number}</div>
                        <div class="mt-1 truncate font-semibold">${esc(t.place)}${t.guests ? ` · ${__(':n أشخاص').replace(':n', t.guests)}` : ''}${ALL && t.station ? ` <span class="badge">${esc(t.station)}</span>` : ''}${t.seq > 1 && !t.void_slip ? ` <span class="badge">${__('إضافة :n').replace(':n', t.seq - 1)}</span>` : ''}${t.void_slip ? ` <span class="badge badge-bad">${t.order_status === 'cancelled' ? __('أُلغي الطلب — أوقف تحضيره') : __('أصناف أُلغيت — أوقف تحضيرها')}</span>` : ''}</div></div>
                    <div class="shrink-0 text-end"><div class="text-lg font-bold tabular-nums ${late ? 'underline decoration-2 underline-offset-4' : ''}" data-at="${esc(t.at)}">${age(t.at)}</div><div class="text-xs text-slate-500">${esc(t.by || '')}</div></div>
                </header>
                ${/* رقم الفاتورة أو طلب القناة، وتاريخ الطلب وآخر تحديث (TAS-3931) */''}
                <dl class="grid grid-cols-[auto_1fr] gap-x-2 gap-y-0.5 border-b border-slate-200 px-4 py-2 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400" data-ticket-meta>
                    ${(t.refs || []).map(([l, v]) => `<dt>${esc(l)}</dt><dd class="font-semibold text-slate-900 tabular-nums dark:text-white" dir="ltr" style="text-align:start">${esc(v)}</dd>`).join('')}
                    <dt>${__('تاريخ الطلب')}</dt><dd class="tabular-nums">${stamp(t.ordered_at)}</dd>
                    <dt>${__('آخر تحديث')}</dt><dd class="tabular-nums">${stamp(t.updated_at)}</dd>
                </dl>
                <ul class="space-y-1.5 px-4 py-3 text-base">${t.items.map((i, n) => `${'station' in i && (n === 0 || t.items[n - 1].station !== i.station) ? `<li class="pt-1 text-xs font-bold uppercase tracking-wide text-slate-500 ${n ? 'border-t border-dashed border-slate-200 pt-2 dark:border-slate-700' : ''}">${esc(i.station || __('المطبخ العام'))}</li>` : ''}<li class="flex gap-2 ${i.void ? 'text-slate-400 line-through' : ''}"><b class="w-10 shrink-0 tabular-nums" dir="ltr">${qty(i.qty)}×</b><span class="min-w-0"><span class="font-semibold">${esc(i.name)}</span>${i.void ? ` <span class="badge badge-bad no-underline">${__('ملغى')}</span>` : ''}${i.mods ? `<span class="block text-sm font-semibold">+ ${esc(i.mods)}</span>` : ''}${i.note ? `<span class="block text-sm font-medium text-slate-600 dark:text-slate-300">← ${esc(i.note)}</span>` : ''}</span></li>`).join('')}</ul>
                ${t.notes ? `<p class="border-t border-dashed border-slate-200 px-4 py-2 text-sm dark:border-slate-700"><b>${__('ملاحظة:')}</b> ${esc(t.notes)}</p>` : ''}
                <footer class="flex gap-2 border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                    ${t.void_slip ? (t.status !== 'served' ? `<button type="button" class="btn btn-primary flex-1 py-2.5" data-ack="${t.id}">${__('تم الاطلاع')}</button>` : '') : LABEL[t.status] ? `<button type="button" class="btn btn-primary flex-1 py-2.5" data-go="${t.id}">${LABEL[t.status]}</button>` : ''}
                    ${t.can_cancel ? `<button type="button" class="btn btn-ghost" data-cancel="${t.id}">${t.status === 'new' ? __('رفض') : __('إلغاء الطلب')}</button>` : ''}
                    ${BACK[t.status] && !t.void_slip ? `<button type="button" class="btn btn-ghost" data-back="${t.id}" title="${__('رجوع خطوة')}">${__('تراجع')}</button>` : ''}
                    <button type="button" class="btn btn-ghost" data-print="${esc(t.print_url)}" title="${__('طباعة التذكرة')}">${__('طباعة')}</button>
                    ${t.labels_url && !t.void_slip ? `<button type="button" class="btn btn-ghost" data-print="${esc(t.labels_url)}" title="${__('ملصق لكل كوب وعلبة في التذكرة')}">${__('الملصقات')}</button>` : ''}
                </footer>
            </article>`;
        };
        function paint() {
            const stale = list.filter(t => t.stale);
            $k('kStale').hidden = !stale.length;
            document.querySelector('[data-col="stale"]').innerHTML = stale.map(card).join('');
            document.querySelector('[data-count="stale"]').textContent = stale.length;
            for (const st of ['new', 'preparing', 'ready', 'served']) {
                const rows = list.filter(t => t.status === st && !t.stale);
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
                seen = new Set(d.tickets.map(t => t.id)); list = d.tickets; paint(); setOut(d.sold_out);
                if (fresh.length) beep();
                // تذاكر الأقسام التي تستلم على طابعة يطبعها طابور الفرع، فلا تُطبع هنا مرة ثانية
                const mine = fresh.filter(t => !t.queued);
                if (mine.length && autoPrint) { const idle = !queue.length; queue.push(...mine.map(t => t.print_url)); if (idle) printNext(); }
                const lab = fresh.filter(t => t.labels_url && !t.void_slip);
                if (lab.length && autoLabels) { const idle = !queue.length; queue.push(...lab.map(t => t.labels_url)); if (idle) printNext(); }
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
            const go = e.target.closest('[data-go]'), back = e.target.closest('[data-back]'), pr = e.target.closest('[data-print]'), ack = e.target.closest('[data-ack]'), cx = e.target.closest('[data-cancel]');
            if (go) move(+go.dataset.go);
            if (ack) move(+ack.dataset.ack, 'served');
            if (cx) askCancel(list.find(x => x.id === +cx.dataset.cancel));
            if (back) move(+back.dataset.back, BACK[list.find(x => x.id === +back.dataset.back)?.status]);
            if (pr) window.printFrame ? printFrame(pr.dataset.print) : open(pr.dataset.print, '_blank');
        });
        // «نفد» للفرع من المطبخ (الحالة نفسها التي يراها الكاشير)
        const MENU = @json($menu), OUT_URL = @json($soldOutUrl), BRANCH = @json($branchId);
        let out = new Set();
        const fold = v => String(v || '').toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[\u064B-\u0652]/g, '');
        const $k = id => document.getElementById(id);
        function setOut(ids) {
            out = new Set(ids || []);
            $k('kOutCount').textContent = out.size; $k('kOutCount').classList.toggle('hidden', !out.size);
            if ($k('kOutDlg').open) paintOut();
        }
        function paintOut() {
            const q = fold($k('kOutQ').value.trim());
            const rows = MENU.filter(p => !q || fold(p.name).includes(q)).sort((a, b) => (out.has(b.id) ? 1 : 0) - (out.has(a.id) ? 1 : 0) || a.name.localeCompare(b.name, 'ar')).slice(0, 80);
            $k('kOutList').innerHTML = rows.map(p => { const o = out.has(p.id); return `<li class="flex items-center justify-between gap-3 py-2">
                <span class="min-w-0"><span class="block truncate font-semibold">${esc(p.name)}</span>${p.category ? `<span class="block text-xs text-slate-500">${esc(p.category)}</span>` : ''}</span>
                <button type="button" data-out="${p.id}" aria-pressed="${o}" class="btn shrink-0 !px-3 !py-1 text-xs ${o ? 'btn-primary' : 'btn-ghost'}">${o ? __('نفد — أعده متاحًا') : __('نفد')}</button></li>`; }).join('')
                || `<li class="py-6 text-center text-sm text-slate-500">${__('لا توجد أصناف')}</li>`;
        }
        $k('kOutBtn').addEventListener('click', () => { $k('kOutQ').value = ''; paintOut(); $k('kOutDlg').showModal(); $k('kOutQ').focus(); });
        $k('kOutQ').addEventListener('input', paintOut);
        $k('kOutList').addEventListener('click', async e => {
            const b = e.target.closest('[data-out]'); if (!b) return;
            const id = +b.dataset.out; b.disabled = true;
            try {
                const r = await fetch(OUT_URL, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify({branch: BRANCH, product_id: id, sold_out: !out.has(id)})});
                if (!r.ok) throw 0;
                setOut((await r.json()).sold_out);
            } catch { window.toast ? toast(__('تعذّر الحفظ. أعد المحاولة.'), 'error') : alert(__('تعذّر الحفظ. أعد المحاولة.')); b.disabled = false; }
        });

        // إلغاء الطلب من المطبخ (TAS-3928): بصلاحية الاعتماد وسبب، ويُلغى من مصدره (المنيو أو المتجر أو نقطة البيع) كأنه أُلغي هناك
        let cxTicket = null;
        function askCancel(t) {
            if (!t) return; cxTicket = t;
            const reject = t.status === 'new';
            $k('kCxTitle').textContent = $k('kCxGo').textContent = reject ? __('رفض الطلب') : __('إلغاء الطلب');
            $k('kCxReasonLabel').textContent = reject ? __('سبب الرفض') : __('سبب الإلغاء');
            $k('kCxInfo').textContent = (t.paid
                ? __('الطلب رقم :n — :p مدفوع وفاتورته صادرة. تخرج تذاكره من المطبخ ويُسجَّل السبب في سجل الطلب، ثم تُفتح الفاتورة لإصدار المرتجع ورد المبلغ.')
                : __('الطلب رقم :n — :p. تخرج تذاكره من المطبخ، ويُرد المبلغ إن كان مدفوعًا، ويُسجَّل السبب في سجل الطلب.')).replace(':n', t.number).replace(':p', t.place || '');
            // المدفوع من يوم سابق (TAS-3934): الغالب أنه سُلّم، فرفضه يضعه بانتظار مرتجع لا داعي له
            $k('kCxWarn').hidden = !t.stale;
            if (t.stale) $k('kCxWarn').textContent = __('تنبيه: هذا الطلب من :d، وقد يكون سُلّم للعميل. إن كان سُلّم فاختر «تم التقديم» بدل الرفض، فالرفض ينقله إلى المرتجعة بانتظار رد المبلغ.').replace(':d', stamp(t.ordered_at));
            $k('kCxReason').value = ''; $k('kCxOther').value = ''; $k('kCxOtherWrap').hidden = true; $k('kCxDlg').showModal();
        }
        $k('kCxReason').addEventListener('change', () => { const o = $k('kCxReason').value === 'other'; $k('kCxOtherWrap').hidden = !o; $k('kCxOther').required = o; });
        $k('kCxForm').addEventListener('submit', async e => {
            e.preventDefault(); if (!cxTicket) return;
            const reason = $k('kCxReason').value === 'other' ? $k('kCxOther').value.trim() : $k('kCxReason').value;
            $k('kCxGo').disabled = true;
            const win = cxTicket.paid ? window.open('', '_blank') : null; // يُفتح الآن مع اللمسة، فلا يحجبه المتصفح بعد انتظار الرد
            try {
                const r = await fetch(cxTicket.cancel_url, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify({reason})});
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw d.message || __('تعذّر الإلغاء. أعد المحاولة.');
                $k('kCxDlg').close(); window.toast && toast(d.message, d.return_url ? 'warning' : 'success'); load();
                if (win) d.return_url ? (win.location = d.return_url) : win.close(); // ردّ مبلغ المدفوع بمرتجع كامل من فاتورته
            } catch (m) { win?.close(); window.toast ? toast(String(m), 'error') : alert(m); } finally { $k('kCxGo').disabled = false; }
        });

        // «قُدّمت كلها» لتذاكر الأيام السابقة (TAS-3934)
        $k('kStaleClose').addEventListener('click', async e => {
            const n = list.filter(t => t.stale).length;
            if (!n || !confirm(__('إغلاق :n تذكرة من أيام سابقة «قُدّم»؟ اختر هذا إن كانت الطلبات سُلّمت.').replace(':n', n))) return;
            e.currentTarget.disabled = true;
            try {
                const r = await fetch(STALE_URL, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify({branch: BRANCH, station: @json($station)})});
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw d.message || __('تعذّر الحفظ. أعد المحاولة.');
                window.toast && toast(d.message, 'success'); load();
            } catch (m) { window.toast ? toast(String(m), 'error') : alert(m); } finally { $k('kStaleClose').disabled = false; }
        });

        // مسح باركود ملصق الطلب (TAS-3948): القارئ يكتب «O<رقم>» سريعًا ثم Enter، فتصير تذاكر الطلب «جاهز»، والجاهزة «قُدّم»
        const SCAN_URL = @json(route('kitchen.scan'));
        let scanBuf = '', scanAt = 0;
        document.addEventListener('keydown', async e => {
            if (e.target.closest?.('input, textarea, select, [contenteditable]')) return;
            const now = Date.now();
            if (now - scanAt > 80) scanBuf = '';
            scanAt = now;
            if (e.key !== 'Enter') { if (e.key.length === 1) scanBuf += e.key; return; }
            const code = scanBuf.trim(); scanBuf = '';
            if (!/^O\d+$/i.test(code)) return;
            e.preventDefault();
            const r = await fetch(SCAN_URL, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify({code, station: @json((string) $station)})});
            const d = await r.json().catch(() => ({}));
            window.toast?.(r.ok ? (d.status === 'ready' ? __('الطلب رقم :n جاهز.') : __('سُلّم الطلب رقم :n.')).replace(':n', d.number) : __('لا يوجد طلب مفتوح بهذا الرمز في هذه الشاشة.'), r.ok ? 'success' : 'error');
            load();
        });

        load(); setInterval(() => document.hidden || load(), 7000);
        setInterval(() => document.querySelectorAll('[data-at]').forEach(el => el.textContent = age(el.dataset.at)), 1000);
    })();
    </script>
</x-layouts.app>
