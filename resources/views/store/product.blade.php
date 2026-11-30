@extends('store.layout')
@php
    $f = fn ($v) => number_format((float) $v, 2);
    $desc = trim((string) $head->descriptionLabel());
    $img = $images[$selected['id']][0] ?? null;
    $url = \App\Support\StoreDomain::route('store.product', [$store->slug, $head->public_id]);
    $sel = $selected;
    $price = $sel['offer']['price'] ?? $sel['price'];
@endphp
@section('title', $name.' — '.$store->title())
@section('description', \Illuminate\Support\Str::limit($desc ?: __(':name من :store', ['name' => $name, 'store' => $store->title()]), 160))
@section('og')
    <meta property="og:type" content="product">
    <meta property="og:title" content="{{ $name }}">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit($desc ?: $store->title(), 200) }}">
    <meta property="og:url" content="{{ $url }}">
    @if ($img)<meta property="og:image" content="{{ $img }}">@endif
    <meta property="product:price:amount" content="{{ number_format($price, 2, '.', '') }}">
    <meta property="product:price:currency" content="SAR">
    <link rel="canonical" href="{{ $url }}">
@endsection

@section('content')
    <nav class="mb-4 text-xs text-slate-500" aria-label="{{ __('مسار التنقل') }}">
        <a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a> /
        <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug, 'c' => $sel['cat']]) }}" class="hover:underline">{{ $sel['category'] }}</a> /
        <span>{{ $name }}</span>
    </nav>

    <div class="grid gap-8 lg:grid-cols-2" data-product="{{ $head->public_id }}">
        {{-- معرض الصور --}}
        <div>
            <div class="relative overflow-hidden rounded-3xl border border-slate-200 bg-white dark:border-slate-800">
                <img id="mainImg" src="{{ $img }}" alt="{{ $name }}" class="aspect-square w-full object-contain p-6 {{ $img ? '' : 'hidden' }}">
                <div id="noImg" class="aspect-square items-center justify-center text-8xl font-bold text-slate-200 {{ $img ? 'hidden' : 'flex' }}">{{ mb_substr(trim($name), 0, 1) }}</div>
                <span id="offerBadge" class="absolute start-4 top-4 rounded-full bg-brand-600 px-3 py-1 text-xs font-bold text-on-brand {{ $sel['offer'] ? '' : 'hidden' }}">{{ __('Sale') }}</span>
            </div>
            <div id="thumbs" class="mt-3 flex gap-2 overflow-x-auto"></div>
        </div>

        {{-- البيانات والشراء --}}
        <div>
            @if ($head->brand?->name)<div class="text-sm uppercase tracking-wide text-slate-500">{{ $head->brand->name }}</div>@endif
            {{-- العنوان، وبجانبه المشاركة وواتساب والمفضلة (TAS-2776) --}}
            <div class="mt-1 flex items-start justify-between gap-3">
                <h1 class="text-2xl font-bold leading-9 sm:text-3xl">{{ $name }}</h1>
                <div class="flex shrink-0 items-center gap-1.5 pt-0.5" data-product-actions>
                    <button type="button" id="shareBtn" data-share-url="{{ $url }}" class="grid h-10 w-10 shrink-0 place-items-center rounded-full border border-slate-200 text-slate-600 transition hover:border-slate-400 hover:text-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:border-slate-500 dark:hover:text-white" aria-label="{{ __('مشاركة') }}" title="{{ __('مشاركة') }}">
                        <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg>
                    </button>
                    <a href="https://wa.me/?text={{ rawurlencode($name.' '.$url) }}" id="waBtn" target="_blank" rel="noopener" class="grid h-10 w-10 shrink-0 place-items-center rounded-full border border-slate-200 text-slate-600 transition hover:border-slate-400 hover:text-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:border-slate-500 dark:hover:text-white" aria-label="{{ __('مشاركة عبر واتساب') }}" title="{{ __('مشاركة عبر واتساب') }}">
                        <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.5 14.4c-.3-.1-1.8-.9-2-1-.3-.1-.5-.1-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.1-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.4-.5c.1-.2.2-.3.3-.5.1-.2 0-.4 0-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.5s1.1 2.9 1.2 3.1c.1.2 2.1 3.2 5.1 4.5 2.5 1 3 .8 3.6.7.6-.1 1.8-.7 2-1.4.2-.7.2-1.3.2-1.4-.1-.2-.3-.3-.6-.4zM12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2c-1.5 0-3-.4-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2z"/></svg>
                    </a>
                    <button type="button" data-fav="{{ $head->public_id }}" aria-pressed="false" class="grid h-10 w-10 shrink-0 place-items-center rounded-full border border-slate-200 text-slate-600 transition hover:border-slate-400 hover:text-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:border-slate-500 dark:hover:text-white" aria-label="{{ __('أضف إلى المفضلة') }}">
                        <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20s-7-4.4-9.2-8.6C1.2 8.3 3 4.5 6.6 4.5c2.1 0 3.5 1.2 5.4 3.2 1.9-2 3.3-3.2 5.4-3.2 3.6 0 5.4 3.8 3.8 6.9C19 15.6 12 20 12 20z"/></svg>
                    </button>
                </div>
            </div>
            {{-- السعر والكمية في سطر واحد --}}
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <span class="text-3xl font-bold tabular-nums" id="price">{{ $f($price) }}</span><span class="text-sm text-slate-500">{{ $cur }} {{ __('شامل الضريبة') }}</span>
                    <span id="was" class="text-lg text-slate-400 line-through tabular-nums {{ $sel['offer'] ? '' : 'hidden' }}">{{ $f($sel['price']) }}</span>
                </div>
                <div class="flex items-center rounded-xl border border-slate-300 dark:border-slate-700" aria-label="{{ __('الكمية') }}">
                    <button type="button" class="h-11 w-11 text-xl" id="qMinus" aria-label="{{ __('إنقاص') }}">−</button>
                    <input id="qty" type="number" min="1" value="1" inputmode="numeric" class="h-11 w-12 border-0 bg-transparent text-center text-lg font-bold tabular-nums [appearance:textfield] focus:ring-0" aria-label="{{ __('الكمية') }}">
                    <button type="button" class="h-11 w-11 text-xl" id="qPlus" aria-label="{{ __('زيادة') }}">+</button>
                </div>
            </div>
            <div id="offerName" dir="auto" class="mt-1 text-sm font-medium text-emerald-700 dark:text-emerald-400 {{ $sel['offer'] ? '' : 'hidden' }}">{{ $sel['offer']['name'] ?? '' }}</div>

            @if ($variants->count() > 1)
                <fieldset class="mt-6">
                    <legend class="mb-2 text-sm font-bold">{{ __('الخيارات') }}</legend>
                    <div class="flex flex-wrap gap-2" id="variants" role="radiogroup">
                        @foreach ($variants as $v)
                            <button type="button" role="radio" data-variant="{{ $v['id'] }}" aria-checked="{{ $v['id'] === $sel['id'] ? 'true' : 'false' }}"
                                class="rounded-xl border px-4 py-2 text-sm font-medium transition aria-checked:border-slate-900 aria-checked:bg-slate-900 aria-checked:text-white dark:border-slate-700 dark:aria-checked:border-white dark:aria-checked:bg-white dark:aria-checked:text-slate-900 {{ $v['stock'] !== null && $v['stock'] <= 0 ? 'text-slate-400 line-through' : 'border-slate-300' }}">{{ $v['variant'] ?: $v['name'] }}</button>
                        @endforeach
                    </div>
                </fieldset>
            @endif

            {{-- التوفر فوق أزرار الشراء: فرع الاستلام وتغييره، أو حالة المخزون للتوصيل فقط --}}
            <div class="mt-6">
                @if ($branches)
                    @include('store.pickup-row', ['id' => 'pickupRow'])
                @else
                    <div id="stockMsg" class="text-sm font-medium"></div>
                @endif
            </div>
            <div class="mt-3 grid grid-cols-2 gap-3">
                <button type="button" id="addBtn" class="btn btn-primary !py-3 text-base">{{ __('أضف للسلة') }}</button>
                <button type="button" id="buyBtn" class="btn btn-ghost !py-3 text-base">{{ __('اشترِ الآن') }}</button>
            </div>
            <ul class="mt-6 space-y-2 rounded-2xl bg-white p-4 text-sm text-slate-600 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-800">
                @if ($store->pickup)<li>✓ {{ __('الاستلام من الفرع الذي تختاره خلال :n دقيقة تقريبًا', ['n' => $store->prep_minutes]) }}</li>@endif
                @if ($store->delivery)<li>✓ {{ $zones->isNotEmpty() ? __('توصيل لمناطق محددة') : ((float) $store->delivery_fee ? __('توصيل برسوم :fee', ['fee' => $f($store->delivery_fee).' '.$cur]) : __('توصيل مجاني')) }}</li>@endif
                <li>✓ {{ __('الدفع عند الاستلام: نقدًا أو بالشبكة') }}</li>
            </ul>
        </div>
    </div>

    <div class="mt-10 max-w-none space-y-3" data-section="details">
            <details class="card group" open>
                <summary class="flex cursor-pointer list-none items-center justify-between text-lg font-bold">{{ __('الوصف') }} <span class="text-slate-400 transition group-open:rotate-180" aria-hidden="true">⌄</span></summary>
                <div class="mt-3 whitespace-pre-line text-sm leading-7 text-slate-600 dark:text-slate-300">{{ $desc ?: __('لا يوجد وصف لهذا المنتج.') }}</div>
            </details>
            @if ($specs)
                <details class="card group" open>
                    <summary class="flex cursor-pointer list-none items-center justify-between text-lg font-bold">{{ __('المواصفات') }} <span class="text-slate-400 transition group-open:rotate-180" aria-hidden="true">⌄</span></summary>
                    <dl class="mt-3 divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800" data-specs>
                        @foreach ($specs as $k => $v)<div class="grid grid-cols-3 gap-3 px-3 py-2.5"><dt class="text-slate-500">{{ $k }}</dt><dd class="col-span-2 font-medium">{{ $v }}</dd></div>@endforeach
                    </dl>
                </details>
            @endif
            <details class="card group" data-shipping>
                <summary class="flex cursor-pointer list-none items-center justify-between text-lg font-bold">{{ __('الشحن والاسترجاع') }} <span class="text-slate-400 transition group-open:rotate-180" aria-hidden="true">⌄</span></summary>
                <ul class="mt-3 list-disc space-y-1.5 ps-5 text-sm leading-6 text-slate-600 dark:text-slate-300">
                    @if ($store->pickup)<li>{{ __('الاستلام من الفرع الذي تختاره بعد التجهيز خلال :n دقيقة تقريبًا.', ['n' => $store->prep_minutes]) }}</li>@endif
                    @if ($store->delivery)<li>{{ $zones->isNotEmpty() ? __('التوصيل لمناطق محددة تظهر رسومها ومدتها عند إتمام الطلب') : ((float) $store->delivery_fee ? __('التوصيل برسوم :fee', ['fee' => $f($store->delivery_fee).' '.$cur]) : __('التوصيل مجاني')) }}@if ($store->free_delivery_over !== null && (float) $store->delivery_fee){{ __('، ومجاني للطلبات فوق :amount', ['amount' => $f($store->free_delivery_over).' '.$cur]) }}@endif.</li>@endif
                    <li>{{ __('يمكن إلغاء الطلب من صفحة تتبعه قبل أن يبدأ الفرع تجهيزه.') }}</li>
                    <li>{{ __('الاسترجاع والاستبدال من الفرع بالفاتورة وفق سياسة المتجر.') }}@if ($store->phone) {{ __('للاستفسار:') }} <a href="tel:{{ $store->phone }}" class="underline" dir="ltr">{{ $store->phone }}</a>@endif</li>
                </ul>
            </details>
    </div>

    @if ($similar->isNotEmpty())
        <section class="mt-10" data-section="similar">
            <h2 class="mb-4 text-xl font-bold">{{ __('منتجات مشابهة') }}</h2>
            <div class="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2 sm:mx-0 sm:grid sm:grid-cols-3 sm:overflow-visible sm:px-0 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6">
                @foreach ($similar->take(4) as $t)<div class="w-44 shrink-0 snap-start sm:w-auto">@include('store.card', ['t' => $t])</div>@endforeach
            </div>
        </section>
    @endif

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white/95 p-3 backdrop-blur lg:hidden dark:border-slate-800 dark:bg-slate-900/95">
        <button type="button" class="btn btn-primary w-full !py-3 text-base" onclick="document.getElementById('addBtn').click()"><span id="barLead"><span id="barPrice" class="tabular-nums">{{ $f($price) }}</span>&nbsp;{{ $cur }} — </span><span id="barLabel">{{ __('أضف للسلة') }}</span></button>
    </div>
    <div class="h-16 lg:hidden"></div>
@endsection

@push('scripts')
<script>
(() => {
    const V = {{ Illuminate\Support\Js::from($variants->map(fn ($v) => ['id' => $v['id'], 'pid' => $v['pid'], 'price' => $v['price'], 'offer' => $v['offer'], 'stock' => $v['stock']])) }};
    const IMG = {{ Illuminate\Support\Js::from($images) }}, BR = {{ Illuminate\Support\Js::from($branches) }};
    const CHECKOUT = {{ Illuminate\Support\Js::from(\App\Support\StoreDomain::route('store.cart', $store->slug)) }};
    const $ = id => document.getElementById(id), money = v => (+v).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
    let cur = V.find(v => v.id === {{ $sel['id'] }}) || V[0];

    function images() {
        const list = IMG[cur.id] || [];
        $('mainImg').classList.toggle('hidden', !list.length); $('noImg').classList.toggle('hidden', !!list.length); $('noImg').classList.toggle('flex', !list.length);
        if (list.length) $('mainImg').src = list[0];
        $('thumbs').innerHTML = list.length > 1 ? list.map((u, i) => `<button type="button" data-img="${esc(u)}" class="h-20 w-20 shrink-0 overflow-hidden rounded-xl border-2 bg-white ${i ? 'border-transparent' : 'border-slate-900 dark:border-white'}"><img src="${esc(u)}" alt="" class="h-full w-full object-contain p-1"></button>`).join('') : '';
    }
    // فرع الاستلام: التوفر للخيار المختار بالكمية المطلوبة
    const pickup = $('pickupRow') ? Pickup.bind($('pickupRow'), {list: BR, need: {}}) : null;
    function branches() {
        if (!pickup) return;
        const out = cur.stock !== null && cur.stock <= 0;
        pickup.update({need: cur.stock === null ? {} : {[cur.id]: qty()}, out: () => out ? __('نفدت الكمية') : '', hint: `${__('التوفر الآن لـ«:name»').replace(':name', document.querySelector('h1').textContent.trim())}${V.length > 1 ? ' — ' + (document.querySelector(`[data-variant="${cur.id}"]`)?.textContent.trim() || '') : ''}`});
    }
    function render() {
        const out = cur.stock !== null && cur.stock <= 0, price = cur.offer ? cur.offer.price : cur.price;
        $('price').textContent = money(price); $('barPrice').textContent = money(price);
        $('was').textContent = money(cur.price); $('was').classList.toggle('hidden', !cur.offer); $('offerBadge').classList.toggle('hidden', !cur.offer);
        $('offerName').textContent = cur.offer?.name || ''; $('offerName').classList.toggle('hidden', !cur.offer);
        if ($('stockMsg')) $('stockMsg').textContent = cur.stock === null ? __('متوفر') : out ? __('نفدت الكمية') : cur.stock <= 5 ? __('بقي :n فقط').replace(':n', cur.stock) : __('متوفر');
        if ($('stockMsg')) $('stockMsg').className = 'text-sm font-medium ' + (out ? 'text-rose-600' : cur.stock !== null && cur.stock <= 5 ? 'text-amber-600' : 'text-emerald-700 dark:text-emerald-400');
        // النافد: زر «نبّهني عند التوفر» للخيار المختار بدل الإضافة (TAS-2781)
        $('buyBtn').disabled = out;
        if (out) $('addBtn').dataset.notify = cur.pid; else { delete $('addBtn').dataset.notify; $('addBtn').removeAttribute('aria-pressed'); $('addBtn').textContent = __('أضف للسلة'); }
        $('barLead').classList.toggle('hidden', out);
        Notify.paint();
        $('barLabel').textContent = $('addBtn').textContent;
        document.querySelectorAll('[data-variant]').forEach(b => b.setAttribute('aria-checked', +b.dataset.variant === cur.id ? 'true' : 'false'));
        const q = $('qty'); if (cur.stock !== null) q.max = Math.max(1, cur.stock); if (cur.stock !== null && +q.value > cur.stock) q.value = Math.max(1, cur.stock);
        images(); branches();
    }
    document.addEventListener('click', e => {
        const v = e.target.closest('[data-variant]');
        if (v) { cur = V.find(x => x.id === +v.dataset.variant); history.replaceState(null, '', '?v=' + cur.pid); render(); }
        const t = e.target.closest('[data-img]');
        if (t) { $('mainImg').src = t.dataset.img; document.querySelectorAll('[data-img]').forEach(b => { b.classList.toggle('border-transparent', b !== t); b.classList.toggle('border-slate-900', b === t); b.classList.toggle('dark:border-white', b === t); }); }
    });
    const qty = () => Math.max(1, parseInt($('qty').value, 10) || 1);
    $('qMinus').onclick = () => { $('qty').value = Math.max(1, qty() - 1); branches(); };
    $('qPlus').onclick = () => { $('qty').value = cur.stock !== null ? Math.min(cur.stock, qty() + 1) : qty() + 1; branches(); };
    $('qty').addEventListener('input', branches);
    $('addBtn').onclick = () => { if (!$('addBtn').dataset.notify) Cart.add(cur.id, qty(), cur.stock); };
    document.addEventListener('notify:change', () => $('barLabel').textContent = $('addBtn').textContent);
    $('buyBtn').onclick = () => { if (Cart.add(cur.id, qty(), cur.stock)) location.href = CHECKOUT; };
    $('shareBtn').onclick = async () => {
        const url = $('shareBtn').dataset.shareUrl + location.search;
        if (navigator.share) { try { await navigator.share({title: document.title, url}); } catch {} return; }
        try { await navigator.clipboard.writeText(url); Cart.toast(__('نُسخ رابط المنتج')); } catch { prompt(__('انسخ الرابط'), url); }
    };
    render();
})();
</script>
@endpush
