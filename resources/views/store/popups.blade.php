{{-- النوافذ المنبثقة (TAS-2833): واحدة على الأكثر في كل صفحة، أول نافذة تنطبق على الجهاز ولم يحن تكرارها.
     لا تظهر في إتمام الطلب أو الدفع (StorePopups::pageKind)، ولا فوق نافذة أخرى مفتوحة، والإغلاق بالزر أو Esc أو خارجها.
     زر «إعادة الفتح» في الرأس يظهر بعد إغلاقها إن كتب له التاجر نصًا. --}}
{{-- الشكل (TAS-2976): في الوسط، أو شريط سفلي لا يغطي الصفحة (يُفتح بلا خلفية معتمة)، أو صفحة كاملة بصورتها خلفيةً --}}
@foreach ($popups as $p)
    @php $shape = $p['shape'] ?? 'center'; $full = $shape === 'full' && $p['image']; @endphp
    <dialog id="pp-{{ $p['id'] }}" aria-labelledby="pp-{{ $p['id'] }}-t" @class([
        'store-popup overflow-hidden bg-white p-0 text-slate-900 shadow-2xl dark:bg-slate-900 dark:text-slate-100',
        'm-auto w-[min(26rem,calc(100%-2rem))] rounded-2xl backdrop:bg-black/50' => $shape === 'center',
        'fixed inset-x-0 bottom-[var(--bnav-h,0px)] top-auto z-50 m-0 max-h-[70dvh] w-full max-w-none overflow-y-auto rounded-t-2xl border-t border-slate-200 dark:border-slate-800 sm:inset-x-auto sm:bottom-4 sm:start-4 sm:w-[26rem] sm:rounded-2xl sm:border' => $shape === 'sheet',
        'm-0 h-dvh max-h-none w-full max-w-none rounded-none backdrop:bg-black/60' => $shape === 'full',
        'text-white dark:text-white' => $full,
    ]) data-popup="{{ $p['id'] }}" data-shape="{{ $shape }}">
        <button type="button" class="absolute end-3 top-3 z-10 grid size-9 place-items-center rounded-full bg-white/90 text-slate-700 shadow hover:bg-white dark:bg-slate-800/90 dark:text-slate-200" data-pp-close aria-label="{{ __('إغلاق') }}"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        @if ($full)
            <img src="{{ $p['image'] }}" alt="" class="absolute inset-0 h-full w-full object-cover" loading="lazy"><span class="absolute inset-0 bg-black/55" aria-hidden="true"></span>
        @elseif ($p['image'] && $shape !== 'sheet')<img src="{{ $p['image'] }}" alt="" @class(['w-full object-cover', 'aspect-[16/10]' => $shape === 'center', 'h-[45dvh]' => $shape === 'full']) loading="lazy">@endif
        <div @class(['relative space-y-3 p-6 text-center', 'pt-12' => ! $p['image'] || $shape === 'sheet', 'mx-auto flex max-w-xl flex-col justify-center sm:p-10' => $shape === 'full', 'min-h-full' => $shape === 'full', '[&_p]:!text-white/85' => $full])>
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
                @case('signup')
                    {{-- الكود يظهر بعد الدخول (StorePopups::live يعيد النافذة نفسها بالكود) --}}
                    <a href="{{ \App\Support\StoreDomain::route('store.login', $store->slug) }}?next={{ urlencode(request()->getRequestUri()) }}" class="btn btn-primary w-full !py-3" data-pp-signup data-login="{{ request()->fullUrl() }}">{{ $p['button'] }}</a>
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
        // الإحصاءات (TAS-2976): ظهور ونقرة وتحويل
        const EV = @json(\App\Support\StoreDomain::route('store.popup-event', $store->slug));
        const track = (id, event) => fetch(EV, {method: 'POST', keepalive: true, headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}, body: JSON.stringify({popup: id, event})}).catch(() => {});
        function open(p, tries = 0) {
            if (!dlg(p)) return;
            if (document.querySelector('dialog[open]')) { if (tries < 20) setTimeout(() => open(p, tries + 1), 3000); return; }
            if (p.shape === 'sheet') dlg(p).show(); else dlg(p).showModal();
            track(p.id, 'view');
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
            if (e.target.closest('[data-pp-link], [data-pp-copy], [data-pp-signup], .btn[data-pp-close]')) track(d.dataset.popup, 'click');
            if (e.target.closest('[data-pp-signup]')) { d.close(); return; }
            if (e.target === d || e.target.closest('[data-pp-close]')) { d.close(); return; }
            const c = e.target.closest('[data-pp-copy]');
            if (c) {
                // الكود يُنسخ ويُحفظ ليُطبّق في إتمام الطلب
                navigator.clipboard?.writeText(c.dataset.ppCopy).catch(() => {});
                sessionStorage.setItem(PROMO, c.dataset.ppCopy);
                save(d.dataset.popup, {done: LIST.find(x => x.id === d.dataset.popup).ver});
                track(d.dataset.popup, 'convert');
                c.textContent = __('نُسخ ✓');
                window.Cart?.toast?.(__('نُسخ الكود — يُطبّق تلقائيًا عند إتمام الطلب'));
            }
        });
        document.querySelectorAll('dialog[data-popup]').forEach(d => d.addEventListener('close', () => reopenBtns(true)));
        // الشريط السفلي يُفتح بلا خلفية معتمة، فيُغلق بـ Esc هنا
        document.addEventListener('keydown', e => { if (e.key === 'Escape') document.querySelectorAll('dialog[data-shape="sheet"][open]').forEach(d => d.close()); });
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
                track(id, 'convert');
                f.hidden = true; d.querySelector('[data-pp-done]').classList.remove('hidden');
            } catch (x) { err.textContent = x.message; err.classList.remove('hidden'); }
            btn.disabled = false;
        }));
        return {open: id => { const p = LIST.find(x => x.id === id); p && open(p); }};
    })();
</script>
