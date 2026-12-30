@extends('store.layout')
@section('title', __('السلة').' — '.$store->title())

@section('content')
@include('store.theme-blocks', ['at' => 'before']){{-- أقسام المحرر المرئي قبل محتوى الصفحة (TAS-3757) --}}
    @php
        // تصميم صفحة السلة (TAS-2756): الافتراضي هو الصفحة كما كانت
        $cd = $cartDesign ?? $store->designed()['cart'];
        $side = $cd['layout'] === 'side';
        $notice = \App\Models\OnlineStore::localText($cd, 'notice');
        $freeBar = $cd['free_bar'] && $store->delivery && ($freeOver ?? 0) > 0;
    @endphp
    <h1 class="mb-5 text-2xl font-bold">{{ __('سلة التسوق') }}</h1>
    @if ($notice)
        <div class="ct-notice mb-5 rounded-xl border px-4 py-3 text-sm leading-6 {{ ['info' => 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-900 dark:bg-sky-950/60 dark:text-sky-100', 'warning' => 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/60 dark:text-amber-100', 'success' => 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-100'][$cd['tone']] }}" role="note" data-cart-notice dir="auto">{{ $notice }}</div>
    @endif
    @include('store.promo-banners', ['place' => 'cart', 'class' => 'mb-5'.($promos->count() > 1 ? ' sm:grid-cols-2' : '')])
    <div id="emptyCart" class="card hidden py-12 text-center">
        {{-- أيقونة السلة الفارغة يختارها التاجر من «أيقونات المتجر» --}}
        <div class="mx-auto mb-4 grid size-20 place-items-center rounded-full bg-brand-600/10 text-brand-600 dark:bg-brand-600/20" data-empty-cart-icon>@include('store.icon', ['icon' => $store->designed()['icons']['cart_empty'], 'class' => 'h-10 w-10'])</div>
        <div class="text-lg font-bold">{{ __('سلتك فارغة') }}</div>
        <p class="mt-1 text-sm text-slate-500">{{ __('تصفّح المنتجات وأضف ما يعجبك.') }}</p>
        <a href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" class="btn btn-primary mt-5">{{ __('تسوّق الآن') }}</a>
    </div>
    <div id="cartBody" class="{{ $side ? 'grid gap-6 lg:grid-cols-3' : 'mx-auto grid max-w-3xl gap-6' }}" data-cart-layout="{{ $cd['layout'] }}">
        <section @class(['lg:col-span-2' => $side])>
            <div id="lines" class="divide-y divide-slate-100 rounded-2xl border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900"></div>
            @if ($cd['continue'])<a href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" class="mt-3 inline-block text-sm font-medium hover:underline" data-cart-continue><span class="inline-block ltr:-scale-x-100" aria-hidden="true">→</span> {{ __('متابعة التسوق') }}</a>@endif
        </section>
        <aside @class(['h-fit rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900', 'lg:sticky lg:top-[calc(8rem+var(--closed-h,0px))]' => $side])>
            <h2 class="text-lg font-bold">{{ __('ملخص الطلب') }}</h2>
            @if ($freeBar)
                {{-- شريط التقدم نحو التوصيل المجاني: يتحدث مع كل تغيير في السلة --}}
                <div id="freeBar" class="ct-free mt-4" data-free-over="{{ (float) $freeOver }}">
                    <p id="freeMsg" class="text-xs font-medium" role="status" aria-live="polite"></p>
                    <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div id="freeFill" class="h-full rounded-full bg-brand-600 transition-all" style="width: 0%"></div></div>
                </div>
            @endif
            @if ($hasCodes && $cd['coupon'])
                <div class="mt-4"><label class="label" for="c-code">{{ __('كود الخصم') }}</label>
                    <div class="flex gap-2"><input id="c-code" class="input font-mono uppercase tracking-wider" dir="ltr" maxlength="40" autocomplete="off" placeholder="WINTER25"><button type="button" id="codeBtn" class="btn btn-ghost shrink-0">{{ __('تطبيق') }}</button></div>
                    <p id="codeMsg" class="mt-1 hidden text-xs" role="status" aria-live="polite"></p>
                </div>
            @endif
            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">{{ __('المنتجات') }} (<span id="tCount" class="tabular-nums">0</span>)</dt><dd id="tSub" class="tabular-nums">0.00</dd></div>
                <div id="tSaveRow" class="hidden justify-between text-emerald-700 dark:text-emerald-400"><dt>{{ __('الخصم') }}</dt><dd id="tSave" class="tabular-nums"></dd></div>
                <div class="flex justify-between text-slate-500"><dt>{{ __('التوصيل') }}</dt><dd>{{ __('يُحدد عند إتمام الطلب') }}</dd></div>
                <div class="flex justify-between border-t border-slate-200 pt-3 text-lg font-bold dark:border-slate-800"><dt>{{ __('الإجمالي') }}</dt><dd><span id="tTotal" class="tabular-nums">0.00</span> <span class="text-xs font-normal text-slate-500">{{ $cur }}@if ($store->establishment->chargesVat()) {{ __('شامل الضريبة') }}@endif</span></dd></div>
                <div id="tHint" class="hidden text-xs text-amber-700 dark:text-amber-400"></div>
            </dl>
            {{-- ودجت تابي للسلة تحت الإجمالي لكل المبالغ، ويتحدث مع كل تغيير في السلة (TAS-3071) --}}
            @if (\App\Services\StorePayments::tabbyWidget($store))<div class="mt-3 min-h-10 max-w-full overflow-hidden" data-tabby="cart" data-price="0"></div>@endif
            @if ($store->pickup)<div class="mt-4">@include('store.pickup-row', ['id' => 'pickupRow'])</div>@endif
            <a id="goCheckout" href="{{ \App\Support\StoreDomain::route('store.checkout', $store->slug) }}" @if ($loginRequired ?? false) data-login="{{ \App\Support\StoreDomain::route('store.checkout', $store->slug) }}" data-login-checkout @endif class="btn btn-primary mt-5 w-full !py-3 text-base">{{ __('متابعة الشراء') }}</a>
            @if (\App\Services\StoreCustomers::required($store) && ! $customer)<p class="mt-2 text-center text-xs text-slate-500">{{ __('ستسجّل الدخول برقم جوالك برمز تحقق قبل إتمام الطلب.') }}</p>@endif
        </aside>
    </div>
    @if (($suggest ?? collect())->isNotEmpty())
        {{-- قد يعجبك أيضًا (TAS-2756): تُخفى أصناف السلة، ويظهر أولها حتى الحد --}}
        <section class="ct-suggest mt-10 hidden" id="cartSuggest" data-max="{{ \App\Models\OnlineStore::CART_SUGGEST_MAX }}">
            <h2 class="mb-4 text-xl font-bold">{{ __('قد يعجبك أيضًا') }}</h2>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($suggest as $t)<div class="hidden" data-suggest="{{ implode(',', $t['ids']) }}">@include('store.card', ['t' => $t])</div>@endforeach
            </div>
        </section>
    @endif
@include('store.theme-blocks', ['at' => 'after']){{-- أقسام المحرر المرئي بعد محتوى الصفحة (TAS-3757) --}}
@endsection

@push('scripts')
<script>
(() => {
    const products = {{ Illuminate\Support\Js::from(collect($products)->map(fn ($p) => \Illuminate\Support\Arr::only($p, ['id', 'pid', 'name', 'group', 'variant', 'thumb', 'price', 'stock', 'url', 'category']))) }};
    // أدوات التسويق (TAS-4162): بيانات المنتجات لأحداث السلة، ثم «مشاهدة السلة»
    products.forEach(p => { window.storeItems[p.id] = {id: p.pid, name: p.name, price: p.price, category: p.category}; });
    addEventListener('load', () => { const rows = Cart.lines(); if (rows.length) window.storeTrack?.('view_cart', {items: rows.map(r => window.storeItem(r.id, r.qty))}); });
    const PROMO = 'store.promo.' + @json($store->slug), MIN = {{ (float) $store->min_order }};
    const $ = id => document.getElementById(id), money = v => (+v).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
    const pickup = $('pickupRow') ? Pickup.bind($('pickupRow'), {list: [], need: {}, hint: __('التوفر لكل منتجات سلتك بكمياتها')}) : null;
    let quote = null, timer = null, promo = sessionStorage.getItem(PROMO) || null;
    if ($('c-code') && promo) $('c-code').value = promo;

    // أصناف انحذفت أو نقص مخزونها منذ آخر زيارة
    const cart = Cart.read();
    Object.keys(cart).forEach(k => { const p = products.find(x => x.id === Cart.pid(k)); if (!p) delete cart[k]; else if (p.stock !== null) cart[k] = Math.min(cart[k], Math.max(0, p.stock - (Cart.ofProduct(cart, p.id) - cart[k]))); if (!(cart[k] > 0)) delete cart[k]; });
    Cart.write(cart);

    function render() {
        const c = Cart.read(), rows = Cart.lines(), ids = rows.map(r => r.key);
        $('emptyCart').classList.toggle('hidden', ids.length > 0); $('cartBody').classList.toggle('hidden', !ids.length);
        $('lines').innerHTML = rows.map(r => {
            const id = r.key, p = products.find(x => x.id === r.id), l = quote?.lines.find(x => x.key === id), q = r.qty, unit = p.price + r.plus, full = Cart.ofProduct(c, p.id) >= p.stock;
            return `<div class="flex gap-3 p-4" data-line="${esc(id)}">
                <a href="${esc(p.url)}" class="h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-white ring-1 ring-slate-200 dark:ring-slate-700">${p.thumb ? `<img src="${esc(p.thumb)}" alt="" class="h-full w-full object-contain p-1">` : ''}</a>
                <div class="flex min-w-0 flex-1 flex-col">
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <a href="${esc(p.url)}" class="line-clamp-2 font-medium hover:underline">${esc(p.group || p.name)}</a>
                            ${p.variant ? `<div class="text-xs text-slate-500">${esc(p.variant)}</div>` : ''}
                            ${r.label ? `<div class="text-xs text-slate-600 dark:text-slate-300" data-line-mods>+ ${esc(r.label)}</div>` : ''}
                            ${r.note ? `<div class="mt-0.5 line-clamp-2 text-xs text-slate-500" data-line-note>${__('ملاحظتك:')} ${esc(r.note)}</div>` : ''}
                            <div class="mt-0.5 text-xs text-slate-500 tabular-nums">${money(unit)} ${CUR} ${__('للوحدة')}</div>
                            ${l?.promo ? `<div class="text-xs text-emerald-700 dark:text-emerald-400"><bdi>${esc(l.promo)}</bdi> <bdi>−${money(l.saving)}</bdi></div>` : ''}
                            ${l?.next && (p.stock === null || Cart.ofProduct(c, p.id) + l.next.add <= p.stock) ? `<button type="button" class="mt-1 rounded-lg border border-dashed border-accent-600 px-2 py-1 text-start text-xs font-semibold text-accent-600 hover:bg-slate-50 dark:hover:bg-slate-800" data-q="${esc(id)}" data-v="${l.next.add}" data-line-deal>${Cart.dealText(l.next)}</button>` : ''}
                            ${+l?.gift > 0 ? `<div class="mt-1 inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400" data-line-gift>🎁 ${esc(__('+ :n هدية مجانًا').replace(':n', l.gift))}</div>` : ''}
                        </div>
                        <button type="button" class="-m-1 shrink-0 rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200" data-rm="${esc(id)}" aria-label="${__('حذف')}" title="${__('حذف')}"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg></button>
                    </div>
                    <div class="mt-auto flex items-end justify-between gap-3 pt-3">
                        <div>
                            <div class="flex items-center rounded-lg border border-slate-300 dark:border-slate-700"><button type="button" class="h-8 w-8" data-q="${esc(id)}" data-v="-1" aria-label="${__('إنقاص')}">−</button><span class="w-8 text-center text-sm font-bold tabular-nums">${q}</span><button type="button" class="h-8 w-8 disabled:opacity-30" data-q="${esc(id)}" data-v="1" aria-label="${__('زيادة')}" ${p.stock !== null && full ? 'disabled' : ''}>+</button></div>
                            ${p.stock !== null && full ? `<div class="mt-1 text-xs text-amber-700 dark:text-amber-400">${__('الكمية المتاحة :n').replace(':n', p.stock)}</div>` : ''}
                        </div>
                        <div class="text-end">
                            ${l && +l.saving > 0 ? `<div class="text-xs text-slate-400 line-through tabular-nums">${money(+l.total + +l.saving)}</div>` : ''}
                            <div class="text-base font-bold tabular-nums">${money(l ? l.total : unit * q)} <span class="text-xs font-normal text-slate-500">${CUR}</span></div>
                        </div>
                    </div>
                </div>
            </div>`;
        }).join('');
        const sub = quote ? quote.subtotal : rows.reduce((s, r) => s + ((products.find(p => p.id === r.id)?.price || 0) + r.plus) * r.qty, 0);
        const save = quote ? quote.lines.reduce((s, l) => s + (+l.saving || 0), 0) : 0;
        $('tCount').textContent = Cart.count(); $('tSub').textContent = money(sub + save); $('tTotal').textContent = money(sub);
        document.querySelectorAll('[data-tabby=cart]').forEach(w => w.dataset.price = (+sub).toFixed(2)); window.tabbyRender?.();
        $('tSave').textContent = '−' + money(save); $('tSaveRow').classList.toggle('hidden', !(save > 0)); $('tSaveRow').classList.toggle('flex', save > 0);
        const min = quote ? quote.min_order : MIN, short = min > sub + 0.004;
        $('tHint').textContent = short ? __('أقل قيمة للطلب :min — أضف :amount').replace(':min', money(min) + ' ' + CUR).replace(':amount', money(min - sub) + ' ' + CUR) : ''; $('tHint').classList.toggle('hidden', !short);
        $('goCheckout').classList.toggle('pointer-events-none', short); $('goCheckout').classList.toggle('opacity-50', short); $('goCheckout').setAttribute('aria-disabled', short);
        // فرع الاستلام: يغطي أصناف السلة المخزنية بكمياتها؟
        if (pickup && quote) pickup.update({list: quote.pickup || [], need: Object.fromEntries(rows.filter(r => products.find(p => p.id === r.id)?.stock !== null).map(r => [r.id, Cart.ofProduct(c, r.id)]))});
        const fb = $('freeBar');
        if (fb) fb.classList.toggle('hidden', rows.length > 0 && rows.every(r => products.find(p => p.id === r.id)?.digital));
        if (fb) { const over = +fb.dataset.freeOver, left = over - sub; $('freeFill').style.width = Math.min(100, Math.max(0, sub / over * 100)) + '%';
            $('freeMsg').textContent = left > 0.004 ? __('أضف :amount والتوصيل مجاني').replace(':amount', money(left) + ' ' + CUR) : __('طلبك مؤهل للتوصيل المجاني'); }
        const sg = $('cartSuggest');
        if (sg) { const inCart = new Set(rows.map(r => r.id)); let n = 0;
            sg.querySelectorAll('[data-suggest]').forEach(el => { const show = n < +sg.dataset.max && !el.dataset.suggest.split(',').some(id => inCart.has(+id)); el.classList.toggle('hidden', !show); if (show) n++; });
            sg.classList.toggle('hidden', !n); }
        const m = $('codeMsg'), cm = quote?.code;
        if (m) { m.classList.toggle('hidden', !cm); if (cm) { m.textContent = cm.message; m.className = 'mt-1 text-xs ' + (cm.ok ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600'); } }
    }
    function refresh() {
        clearTimeout(timer); render();
        const c = Cart.read();
        if (!Object.keys(c).length) return;
        timer = setTimeout(async () => {
            const res = await fetch({{ Illuminate\Support\Js::from(route('store.quote', $store->slug, false)) }}, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
                body: JSON.stringify({fulfilment: 'pickup', promo_code: promo, items: Cart.items()})}).catch(() => null);
            if (res?.ok) { quote = await res.json(); if (quote.code && !quote.code.ok) sessionStorage.removeItem(PROMO); render(); }
        }, 200);
    }
    document.addEventListener('click', e => {
        const b = e.target.closest('[data-q]');
        if (b && !b.disabled) { const c = Cart.read(); Cart.set(b.dataset.q, Math.max(0, (c[b.dataset.q] || 0) + +b.dataset.v)); quote = null; refresh(); }
        const r = e.target.closest('[data-rm]');
        if (r) { Cart.set(r.dataset.rm, 0); quote = null; refresh(); }
    });
    // الإضافة من «قد يعجبك أيضًا» أو من لوحة المنتج تحدّث السلة في مكانها
    const added = () => setTimeout(() => { quote = null; refresh(); });
    document.addEventListener('click', e => { if (e.target.closest('#cartSuggest [data-add]')) added(); });
    addEventListener('message', e => { if (e.origin === location.origin && e.data?.type === 'store:added') added(); });
    $('codeBtn')?.addEventListener('click', () => { promo = $('c-code').value.replace(/\s+/g, '').toUpperCase() || null; promo ? sessionStorage.setItem(PROMO, promo) : sessionStorage.removeItem(PROMO); refresh(); });
    $('c-code')?.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('codeBtn').click(); } });
    refresh();
})();
</script>
@endpush
