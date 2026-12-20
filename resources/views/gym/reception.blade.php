{{-- شاشة الاستقبال (TAS-3615): قارئ الباركود أو الكاميرا يقرأ رمز المشترك (المتجدد من البوابة أو رقم بطاقة المحفظة)، فتظهر بطاقة خضراء أو حمراء
     بالاسم والباقة والمتبقي وسبب الرفض، وتُسجَّل المحاولة. وأي نص آخر (الاسم، الجوال، رقم العضوية أو الهوية) بحث يختار منه الموظف (TAS-3619) --}}
@php $tz = config('app.display_timezone'); @endphp
<x-layouts.app :title="__('الاستقبال والدخول')">
    <x-slot:actions>
        @if ($branches->count() > 1)
            <form method="GET" class="flex items-center gap-2">
                <label class="text-sm text-slate-500" for="rc-branch">{{ __('الفرع') }}</label>
                <select id="rc-branch" name="branch" class="input !w-auto" onchange="this.form.submit()">@foreach ($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branch)>{{ $b->label() }}</option>@endforeach</select>
            </form>
        @endif
        {{-- مرفق نقطة الاستقبال (TAS-3621): بوابة المسبح أو الساونا تتحقق من أن الباقة تشمله --}}
        @if ($facilities)
            <form method="GET" class="flex items-center gap-2">
                <label class="text-sm text-slate-500" for="rc-facility">{{ __('المرفق') }}</label>
                <select id="rc-facility" name="facility" class="input !w-auto" onchange="this.form.submit()"><option value="">{{ __('الدخول العام') }}</option>@foreach ($facilities as $k => $f)<option value="{{ $k }}" @selected($k === $facility)>{{ \App\Services\GymMemberships::localized($f, 'name') }}</option>@endforeach</select>
            </form>
        @endif
    </x-slot:actions>
    @include('gym._nav')

    <div class="grid gap-4 lg:grid-cols-[1fr_22rem]">
        <div class="space-y-4">
            <form id="rc-form" class="card" autocomplete="off">
                <label class="label" for="rc-code">{{ __('امسح رمز المشترك أو ابحث عنه') }}</label>
                <div class="relative">
                    <input id="rc-code" name="code" class="input !py-3 text-lg tabular-nums" dir="auto" autofocus required maxlength="200" data-cam-scan
                        placeholder="{{ __('الاسم أو الجوال أو رقم العضوية') }}">
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ __('قارئ الباركود يكتب الرمز ويضغط Enter. وعلى الجوال والتابلت زر الكاميرا داخل الحقل.') }}</p>
            </form>

            <div id="rc-matches" class="card !p-0 hidden">
                <div id="rc-matches-title" class="border-b border-slate-200 px-5 py-3 text-sm font-bold dark:border-slate-800"></div>
                <div id="rc-matches-list"></div>
            </div>

            <div id="rc-result" class="card hidden" aria-live="assertive">
                <div class="flex items-center gap-4">
                    {{-- صورة الوجه ليطابق الموظف الداخل بصاحب العضوية (TAS-3620) --}}
                    <img id="rc-photo" alt="" class="hidden size-24 shrink-0 rounded-2xl object-cover ring-4 ring-white dark:ring-slate-900">
                    <div id="rc-icon" class="grid size-16 shrink-0 place-items-center rounded-full"></div>
                    <div class="min-w-0 flex-1">
                        <div id="rc-title" class="text-2xl font-bold"></div>
                        <div id="rc-name" class="mt-0.5 text-lg"></div>
                        <div id="rc-meta" class="mt-1 flex flex-wrap gap-x-3 text-sm text-slate-500"></div>
                    </div>
                    <a id="rc-link" class="btn btn-ghost hidden">{{ __('ملف المشترك') }}</a>
                </div>
                <div id="rc-waiver" class="mt-4 hidden flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-400 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200">
                    <span>{{ __('لم يوافق العضو على إقرار التنازل وإخلاء المسؤولية بعد.') }}</span>
                    <button type="button" class="btn btn-primary" id="rc-waiver-open">{{ __('اعرض الإقرار عليه') }}</button>
                </div>
            </div>
            @if ($waiver['body'] !== '')
                <dialog id="dlg-waiver" class="fd m-auto w-full max-w-2xl overflow-clip rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                    <div class="flex max-h-[90vh] flex-col">
                        <div class="border-b border-slate-200 px-6 py-4 text-lg font-bold dark:border-slate-800">{{ __('إقرار التنازل وإخلاء المسؤولية') }}</div>
                        <div class="space-y-4 overflow-y-auto px-6 py-4 leading-relaxed">
                            <p class="whitespace-pre-line">{{ $waiver['body'] }}</p>
                            @if ($waiver['body_en'] !== '')<p class="whitespace-pre-line border-t border-slate-200 pt-4 dark:border-slate-800" dir="ltr">{{ $waiver['body_en'] }}</p>@endif
                        </div>
                        <div class="flex gap-2 border-t border-slate-200 px-6 py-4 dark:border-slate-800">
                            <button type="button" class="btn btn-primary flex-1" id="rc-waiver-accept">{{ __('قرأ العضو الإقرار ووافق عليه') }}</button>
                            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                        </div>
                    </div>
                </dialog>
            @endif

            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-stat :label="__('زيارات اليوم')" :value="number_format($stats['today'])" :href="route('gym.checkins')" data-today />
                <x-stat :label="__('العضويات النشطة')" :value="number_format($stats['active'])" :href="route('gym.index', ['state' => 'active'])" />
                <x-stat :label="__('تنتهي خلال 7 أيام')" :value="number_format($stats['expiring'])" :tone="$stats['expiring'] ? 'warn' : null" :href="route('gym.index', ['state' => 'expiring'])" />
                <x-stat :label="__('مجمّدة الآن')" :value="number_format($stats['frozen'])" :href="route('gym.index', ['state' => 'frozen'])" />
            </div>
        </div>

        <div class="card !p-0 h-fit">
            <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('دخول اليوم') }}</div>
            <div id="rc-recent">
                @forelse ($recent as $c)
                    <a href="{{ $c->membership ? route('gym.show', $c->membership) : '#' }}" class="flex items-center gap-3 border-b border-slate-100 px-5 py-2 text-sm last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50">
                        <span @class(['size-2 shrink-0 rounded-full', 'bg-emerald-500' => $c->allowed, 'bg-rose-500' => ! $c->allowed])></span>
                        <span class="min-w-0 flex-1 truncate">{{ $c->membership?->holderName() ?? __('رمز غير معروف') }}</span>
                        <span class="tabular-nums text-slate-500" dir="ltr">{{ $c->created_at->timezone($tz)->format('H:i') }}</span>
                    </a>
                @empty
                    <p class="px-5 py-6 text-center text-sm text-slate-500" data-empty>{{ __('لا دخول اليوم بعد.') }}</p>
                @endforelse
            </div>
        </div>
    </div>

    <script>
        (() => {
            const form = document.getElementById('rc-form'), input = document.getElementById('rc-code'), box = document.getElementById('rc-result');
            const ok = '<svg class="size-9" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>';
            const no = '<svg class="size-9" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
            const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
            let busy = false;
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const code = input.value.trim();
                if (!code || busy) return;
                busy = true;
                try {
                    const d = await post(@json(route('gym.scan')), {code});
                    d.matches ? matches(d.matches, code) : show(d);
                } catch (err) {
                    window.toast?.(@json(__('تعذّر التحقق، حاول مرة أخرى.')), 'error');
                } finally {
                    busy = false;
                    input.value = '';
                    input.focus();
                }
            });
            const mBox = document.getElementById('rc-matches'), mList = document.getElementById('rc-matches-list');
            async function post(url, body) {
                const r = await fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}, body: JSON.stringify(body || {})});
                const d = await r.json();
                if (!r.ok) throw new Error(d.message || r.status);
                return d;
            }
            // نتائج البحث: صف لكل عضوية بحالتها، وزر «تسجيل الدخول» يتحقق منها كالدخول اليدوي
            function matches(list, q) {
                box.classList.add('hidden');
                mBox.classList.remove('hidden');
                document.getElementById('rc-matches-title').textContent = list.length ? @json(__('نتائج البحث عن «:q»')).replace(':q', q) : @json(__('لا يوجد مشترك يطابق «:q»')).replace(':q', q);
                mList.innerHTML = list.map((m, i) => `<div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 dark:border-slate-800">
                    <div class="min-w-0 flex-1"><a href="${esc(m.url)}" class="font-semibold hover:underline">${esc(m.name)}</a>
                    <div class="mt-0.5 flex flex-wrap gap-x-3 text-xs text-slate-500"><span dir="ltr" class="tabular-nums">${esc(m.number)}</span>${m.phone ? `<span dir="ltr" class="tabular-nums">${esc(m.phone)}</span>` : ''}${[m.category, m.plan, m.state, m.days_label].filter(Boolean).map((t) => `<span>${esc(t)}</span>`).join('')}</div></div>
                    <button type="button" class="btn btn-primary" data-i="${i}">${@json(__('سجّل دخوله'))}</button></div>`).join('');
                mList.querySelectorAll('[data-i]').forEach((b) => b.addEventListener('click', async () => {
                    b.disabled = true;
                    try {
                        show(await post(list[b.dataset.i].checkin));
                        mBox.classList.add('hidden');
                    } catch (err) {
                        window.toast?.(@json(__('تعذّر التحقق، حاول مرة أخرى.')), 'error');
                        b.disabled = false;
                    }
                    input.focus();
                }));
            }
            // إقرار التنازل عند الاستقبال: يقرؤه العضو على الشاشة ويوافق، ويُسجَّل باسم الموظف
            document.getElementById('rc-waiver-open')?.addEventListener('click', () => document.getElementById('dlg-waiver')?.showModal());
            document.getElementById('rc-waiver-accept')?.addEventListener('click', async (e) => {
                const wv = document.getElementById('rc-waiver');
                e.target.disabled = true;
                try {
                    await post(wv.dataset.url);
                    wv.classList.add('hidden');
                    wv.classList.remove('flex');
                    document.getElementById('dlg-waiver').close();
                    window.toast?.(@json(__('سُجّلت موافقة العضو على الإقرار.')), 'success');
                } catch (err) {
                    window.toast?.(err.message || @json(__('تعذّر التسجيل، حاول مرة أخرى.')), 'error');
                }
                e.target.disabled = false;
            });
            function show(d) {
                const m = d.member;
                if (d.today !== undefined) document.querySelector('[data-today] .font-extrabold').textContent = Number(d.today).toLocaleString('en-US');
                mBox.classList.add('hidden');
                box.classList.remove('hidden');
                box.className = 'card border-2 ' + (d.allowed ? 'border-emerald-600 bg-emerald-50 dark:bg-emerald-950/40' : 'border-rose-600 bg-rose-50 dark:bg-rose-950/40');
                const icon = document.getElementById('rc-icon');
                icon.className = 'grid size-16 shrink-0 place-items-center rounded-full text-white ' + (d.allowed ? 'bg-emerald-600' : 'bg-rose-600');
                icon.innerHTML = d.allowed ? ok : no;
                document.getElementById('rc-title').textContent = d.allowed ? (d.counted ? @json(__('مرحبًا، تفضّل بالدخول')) : @json(__('دخول متكرر اليوم'))) : d.reason;
                document.getElementById('rc-name').textContent = m ? m.name : '';
                const photo = document.getElementById('rc-photo');
                photo.classList.toggle('hidden', !(m && m.photo));
                if (m && m.photo) photo.src = m.photo;
                const wv = document.getElementById('rc-waiver');
                wv.classList.toggle('hidden', !(m && m.waiver === false));
                wv.classList.toggle('flex', !!(m && m.waiver === false));
                wv.dataset.url = m ? m.waiver_url : '';
                document.getElementById('rc-meta').innerHTML = m ? [m.category, m.plan, m.state, m.days_label, m.visits_left !== null ? @json(__('الزيارات المتبقية: :n')).replace(':n', m.visits_left) : null]
                    .filter(Boolean).map((t) => `<span>${esc(t)}</span>`).join('') : '';
                const link = document.getElementById('rc-link');
                link.classList.toggle('hidden', !m);
                if (m) link.href = m.url;
                const list = document.getElementById('rc-recent');
                list.querySelector('[data-empty]')?.remove();
                const row = document.createElement('a');
                row.href = m ? m.url : '#';
                row.className = 'flex items-center gap-3 border-b border-slate-100 px-5 py-2 text-sm last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50';
                row.innerHTML = `<span class="size-2 shrink-0 rounded-full ${d.allowed ? 'bg-emerald-500' : 'bg-rose-500'}"></span><span class="min-w-0 flex-1 truncate">${esc(m ? m.name : @json(__('رمز غير معروف')))}</span><span class="tabular-nums text-slate-500" dir="ltr">${esc(d.time)}</span>`;
                list.prepend(row);
            }
        })();
    </script>
</x-layouts.app>
