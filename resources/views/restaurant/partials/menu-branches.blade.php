{{-- نافذة الفروع (TAS-3958): كل فرع بعنوانه وحالته الآن والاتجاهات، والبحث للسلاسل الكبيرة، و«الأقرب إليّ» يرتبها بالمسافة من موقع العميل ولا يُطلب الموقع إلا بضغطه --}}
<dialog id="mBranches" class="m-auto flex max-h-[min(40rem,90dvh)] w-full max-w-md flex-col overflow-hidden rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/50 max-sm:mb-0 max-sm:max-w-none max-sm:rounded-b-none dark:bg-slate-900 dark:text-slate-100 [&:not([open])]:hidden" aria-labelledby="mBranchesT" data-branches>
    <div class="flex items-center gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
        <h2 id="mBranchesT" class="flex-1 text-base font-bold">{{ __('اختر الفرع') }}</h2>
        <button type="button" onclick="this.closest('dialog').close()" class="grid size-9 place-items-center rounded-full hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="{{ __('إغلاق') }}"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
    </div>
    <div class="space-y-2 px-4 pt-3">
        @if (count($switch) > 4)
            <label class="sr-only" for="mBranchQ">{{ __('ابحث عن فرع') }}</label>
            <input id="mBranchQ" type="search" class="input w-full" placeholder="{{ __('ابحث عن فرع أو حي') }}" autocomplete="off" data-branch-q>
        @endif
        @if (collect($switch)->whereNotNull('lat')->count() > 1)
            <button type="button" class="flex items-center gap-1.5 text-sm font-semibold underline-offset-4 hover:underline" data-branch-near>
                <svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="6.5"/><circle cx="12" cy="12" r="2"/></svg>
                <span data-near-label>{{ __('رتّبها بالأقرب إليّ') }}</span>
            </button>
        @endif
    </div>
    <ul class="min-h-0 flex-1 space-y-2 overflow-y-auto p-4 pb-[max(1rem,env(safe-area-inset-bottom))]" data-branch-list>
        @foreach ($switch as $b)
            <li data-branch-row data-q="{{ mb_strtolower($b['name'].' '.($b['address'] ?? '')) }}" @if ($b['lat'] !== null) data-lat="{{ $b['lat'] }}" data-lng="{{ $b['lng'] }}" @endif
                @class(['flex items-start gap-3 rounded-xl border p-3', 'border-slate-900 bg-slate-50 dark:border-white dark:bg-slate-800/60' => $b['current'], 'border-slate-200 dark:border-slate-700' => ! $b['current']])>
                <a href="{{ $b['url'] }}" class="min-w-0 flex-1" @if ($b['current']) aria-current="page" @endif>
                    <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <b class="text-sm">{{ $b['name'] }}</b>
                        @if ($b['open'] === true)<span class="rounded-full bg-emerald-100 px-2 text-[11px] font-bold leading-5 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200" data-branch-open>{{ __('مفتوح الآن') }}</span>
                        @elseif ($b['open'] === false)<span class="rounded-full bg-slate-200 px-2 text-[11px] font-bold leading-5 text-slate-700 dark:bg-slate-700 dark:text-slate-200" data-branch-closed>{{ __('مغلق الآن') }}</span>@endif
                        @if ($b['current'])<span class="text-[11px] font-bold text-slate-500 dark:text-slate-400">{{ __('الفرع الحالي') }}</span>@endif
                    </span>
                    @if ($b['address'])<span class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">{{ $b['address'] }}</span>@endif
                    <span class="mt-0.5 hidden text-xs font-semibold tabular-nums" data-branch-km></span>
                </a>
                @if ($b['map'])
                    <a href="{{ $b['map'] }}" target="_blank" rel="noopener" class="grid size-9 shrink-0 place-items-center rounded-full border border-slate-300 hover:bg-slate-100 dark:border-slate-600 dark:hover:bg-slate-800" aria-label="{{ __('الاتجاهات إلى :n', ['n' => $b['name']]) }}"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0114 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg></a>
                @endif
            </li>
        @endforeach
        <li class="hidden py-6 text-center text-sm text-slate-500" data-branch-none>{{ __('لا يوجد فرع بهذا الاسم.') }}</li>
    </ul>
    <script>
        (() => {
            const d = document.getElementById('mBranches'), list = d.querySelector('[data-branch-list]'), rows = [...d.querySelectorAll('[data-branch-row]')];
            const q = d.querySelector('[data-branch-q]'), near = d.querySelector('[data-branch-near]'), none = d.querySelector('[data-branch-none]');
            const T = @js(['km' => __('على بعد :n كم'), 'm' => __('على بعد :n م'), 'wait' => __('نحدد موقعك…'), 'denied' => __('لم نصل إلى موقعك. اسمح للمتصفح بالموقع ثم أعد المحاولة.'), 'sorted' => __('مرتبة بالأقرب إليك')]);
            d.addEventListener('click', e => { if (e.target === d) d.close(); });
            q?.addEventListener('input', () => {
                const s = q.value.trim().toLowerCase(); let n = 0;
                rows.forEach(r => { const on = !s || r.dataset.q.includes(s); r.hidden = !on; n += on; });
                none.classList.toggle('hidden', n > 0);
            });
            const km = (a, b, c, e) => { const R = 6371, r = x => x * Math.PI / 180, h = Math.sin(r(c - a) / 2) ** 2 + Math.cos(r(a)) * Math.cos(r(c)) * Math.sin(r(e - b) / 2) ** 2; return 2 * R * Math.asin(Math.sqrt(h)); };
            near?.addEventListener('click', () => {
                const label = near.querySelector('[data-near-label]');
                if (!navigator.geolocation) { label.textContent = T.denied; return; }
                label.textContent = T.wait;
                navigator.geolocation.getCurrentPosition(p => {
                    const {latitude: la, longitude: lo} = p.coords;
                    rows.forEach(r => {
                        const el = r.querySelector('[data-branch-km]');
                        if (!r.dataset.lat) { r.dataset.d = 1e9; return; }
                        const dist = km(la, lo, +r.dataset.lat, +r.dataset.lng); r.dataset.d = dist;
                        el.textContent = dist < 1 ? T.m.replace(':n', Math.round(dist * 1000 / 10) * 10) : T.km.replace(':n', dist.toFixed(dist < 10 ? 1 : 0));
                        el.classList.remove('hidden'); el.classList.add('block');
                    });
                    rows.sort((a, b) => a.dataset.d - b.dataset.d).forEach(r => list.insertBefore(r, none));
                    label.textContent = T.sorted;
                }, () => { label.textContent = T.denied; }, {enableHighAccuracy: false, timeout: 10000, maximumAge: 300000});
            });
        })();
    </script>
</dialog>
