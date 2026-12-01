{{-- النوافذ المنبثقة (TAS-2833): واحدة على الأكثر في كل صفحة، أول نافذة تنطبق على الجهاز ولم يحن تكرارها.
     لا تظهر في إتمام الطلب أو الدفع (StorePopups::pageKind)، ولا فوق نافذة أخرى مفتوحة، والإغلاق بالزر أو Esc أو خارجها.
     زر «إعادة الفتح» في الرأس يظهر بعد إغلاقها إن كتب له التاجر نصًا. --}}
@foreach ($popups as $p)
    <dialog id="pp-{{ $p['id'] }}" aria-labelledby="pp-{{ $p['id'] }}-t" class="store-popup m-auto w-[min(26rem,calc(100%-2rem))] overflow-hidden rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100" data-popup="{{ $p['id'] }}">
        <button type="button" class="absolute end-3 top-3 z-10 grid size-9 place-items-center rounded-full bg-white/90 text-slate-700 shadow hover:bg-white dark:bg-slate-800/90 dark:text-slate-200" data-pp-close aria-label="{{ __('إغلاق') }}"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        @if ($p['image'])<img src="{{ $p['image'] }}" alt="" class="aspect-[16/10] w-full object-cover" loading="lazy">@endif
        <div @class(['space-y-3 p-6 text-center', 'pt-12' => ! $p['image']])>
            @if ($p['title'])<h2 id="pp-{{ $p['id'] }}-t" class="text-xl font-bold leading-snug">{{ $p['title'] }}</h2>@endif
            @if ($p['body'])<p class="whitespace-pre-line text-sm leading-relaxed text-slate-600 dark:text-slate-300">{{ $p['body'] }}</p>@endif
            @switch($p['action'])
                @case('subscribe')
                    <form class="space-y-2 pt-1 text-start" data-pp-subscribe novalidate>
                        <label class="label" for="pp-{{ $p['id'] }}-phone">{{ __('رقم الجوال') }}</label>
                        @include('store.phone-input', ['id' => 'pp-'.$p['id'].'-phone', 'required' => true])
                        <p class="hidden text-sm text-rose-600" role="alert" data-pp-error></p>
                        <button type="submit" class="btn btn-primary w-full !py-3">{{ $p['button'] }}</button>
                        <p class="text-center text-xs text-slate-500">{{ __('بالاشتراك توافق على تلقي العروض على واتساب، ويمكنك إلغاؤه متى شئت.') }}</p>
                    </form>
                    <p class="hidden rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300" role="status" data-pp-done>{{ __('تم اشتراكك — ستصلك عروضنا على واتساب.') }}</p>
                    @break
                @case('coupon')
                    <div class="flex items-center justify-between gap-3 rounded-xl border-2 border-dashed border-slate-300 px-4 py-3 dark:border-slate-600">
                        <span class="font-mono text-lg font-bold tracking-widest" dir="ltr" data-pp-code>{{ $p['coupon'] }}</span>
                        <button type="button" class="btn btn-primary !py-2" data-pp-copy="{{ $p['coupon'] }}">{{ $p['button'] }}</button>
                    </div>
                    @break
                @case('link')
                    <a href="{{ $p['link'] }}" class="btn btn-primary w-full !py-3" data-pp-link @if (str_starts_with((string) $p['link'], 'http')) target="_blank" rel="noopener" @endif>{{ $p['button'] }}</a>
                    @break
                @default
                    <button type="button" class="btn btn-primary w-full !py-3" data-pp-close>{{ $p['button'] }}</button>
            @endswitch
            @if ($p['note'])<p class="text-xs text-slate-500">{{ $p['note'] }}</p>@endif
        </div>
    </dialog>
@endforeach

<script>
    // متى تظهر: الجهاز، والتكرار (مرة / كل X يوم / كل زيارة) بنسخة المحتوى، ثم المشغّل (الدخول / بعد ثوانٍ / المغادرة)
    window.StorePopups = (() => {
        const LIST = @json($popups), KEY = 'store.pp.' + @json($store->slug), URL = @json(\App\Support\StoreDomain::route('store.subscribe', $store->slug));
        const PROMO = 'store.promo.' + @json($store->slug);
        const read = () => { try { return JSON.parse(localStorage.getItem(KEY)) || {}; } catch { return {}; } };
        const save = (id, v) => { const s = read(); s[id] = {...(s[id] || {}), ...v}; localStorage.setItem(KEY, JSON.stringify(s)); };
        const wide = () => matchMedia('(min-width: 1024px)').matches;
        const fits = p => p.devices === 'all' || (p.devices === 'desktop') === wide();
        function due(p) {
            const s = read()[p.id];
            if (s?.done === p.ver) return false; // اشترك أو نسخ الكود
            if (p.repeat === 'visit') return sessionStorage.getItem(KEY + '.' + p.id) !== p.ver;
            if (!s || s.v !== p.ver) return true;
            return p.repeat === 'days' && Date.now() - s.t > p.days * 864e5;
        }
        const dlg = p => document.getElementById('pp-' + p.id);
        function open(p, tries = 0) {
            if (!dlg(p)) return;
            if (document.querySelector('dialog[open]')) { if (tries < 20) setTimeout(() => open(p, tries + 1), 3000); return; }
            dlg(p).showModal();
            save(p.id, {v: p.ver, t: Date.now()}); sessionStorage.setItem(KEY + '.' + p.id, p.ver);
            reopenBtns(false);
        }
        function reopenBtns(show) {
            document.querySelectorAll('[data-pp-reopen]').forEach(b => {
                const p = LIST.find(x => x.id === b.dataset.ppReopen), s = p && read()[p.id];
                b.hidden = !(show && p && fits(p) && s && s.v === p.ver && s.done !== p.ver && !dlg(p).open);
            });
        }
        function arm(p) {
            if (p.trigger === 'exit') {
                // سطح المكتب: المؤشر يخرج من أعلى الصفحة. الجوال: تمرير سريع إلى الأعلى بعد قراءة جزء من الصفحة
                let fired = false, lastY = scrollY, lastT = Date.now(), deep = false;
                const fire = () => { if (!fired) { fired = true; open(p); } };
                document.addEventListener('mouseout', e => { if (!e.relatedTarget && e.clientY <= 0) fire(); });
                addEventListener('scroll', () => {
                    const now = Date.now(), dy = scrollY - lastY;
                    if (scrollY > 600) deep = true;
                    if (deep && dy < -120 && now - lastT < 250) fire();
                    lastY = scrollY; lastT = now;
                }, {passive: true});
                return;
            }
            setTimeout(() => open(p), p.trigger === 'enter' ? 800 : p.delay * 1000);
        }
        const first = LIST.find(p => fits(p) && due(p));
        if (first) arm(first);
        reopenBtns(true);

        document.addEventListener('click', e => {
            const r = e.target.closest('[data-pp-reopen]');
            if (r) { const p = LIST.find(x => x.id === r.dataset.ppReopen); p && open(p); return; }
            const d = e.target.closest('dialog[data-popup]');
            if (!d) return;
            if (e.target === d || e.target.closest('[data-pp-close]')) { d.close(); return; }
            const c = e.target.closest('[data-pp-copy]');
            if (c) {
                // الكود يُنسخ ويُحفظ ليُطبّق في إتمام الطلب
                navigator.clipboard?.writeText(c.dataset.ppCopy).catch(() => {});
                sessionStorage.setItem(PROMO, c.dataset.ppCopy);
                save(d.dataset.popup, {done: LIST.find(x => x.id === d.dataset.popup).ver});
                c.textContent = __('نُسخ ✓');
                window.Cart?.toast?.(__('نُسخ الكود — يُطبّق تلقائيًا عند إتمام الطلب'));
            }
        });
        document.querySelectorAll('dialog[data-popup]').forEach(d => d.addEventListener('close', () => reopenBtns(true)));
        document.querySelectorAll('[data-pp-subscribe]').forEach(f => f.addEventListener('submit', async e => {
            e.preventDefault();
            const d = f.closest('dialog'), id = d.dataset.popup, err = f.querySelector('[data-pp-error]'), input = f.querySelector('input[inputmode=tel]');
            const phone = phoneVal(input);
            if (!phone) { err.textContent = __('اكتب رقم جوالك.'); err.classList.remove('hidden'); input.focus(); return; }
            const btn = f.querySelector('[type=submit]'); btn.disabled = true; err.classList.add('hidden');
            try {
                const r = await fetch(URL, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}, body: JSON.stringify({popup: id, phone})});
                const j = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(j.errors ? Object.values(j.errors)[0][0] : (r.status === 429 ? __('طلبات كثيرة — حاول بعد قليل.') : __('تعذّر الحفظ — حاول مرة أخرى')));
                save(id, {done: LIST.find(x => x.id === id).ver});
                f.hidden = true; d.querySelector('[data-pp-done]').classList.remove('hidden');
            } catch (x) { err.textContent = x.message; err.classList.remove('hidden'); }
            btn.disabled = false;
        }));
        return {open: id => { const p = LIST.find(x => x.id === id); p && open(p); }};
    })();
</script>
