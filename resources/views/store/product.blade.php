@extends('store.layout')
@php
    $f = fn ($v) => number_format((float) $v, 2);
    $desc = trim((string) $head->description);
    $img = $images[$selected['id']][0] ?? null;
    $url = \App\Support\StoreDomain::route('store.product', [$store->slug, $head->public_id]);
    $sel = $selected;
    $price = $sel['offer']['price'] ?? $sel['price'];
@endphp
@section('title', $name.' — '.$store->title())
@section('description', \Illuminate\Support\Str::limit($desc ?: $name.' من '.$store->title(), 160))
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
    <nav class="mb-4 text-xs text-slate-500" aria-label="مسار التنقل">
        <a href="{{ $store->url() }}" class="hover:underline">الرئيسية</a> /
        <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug, 'c' => $sel['cat']]) }}" class="hover:underline">{{ $sel['category'] }}</a> /
        <span>{{ $name }}</span>
    </nav>

    <div class="grid gap-8 lg:grid-cols-2" data-product="{{ $head->public_id }}">
        {{-- معرض الصور --}}
        <div>
            <div class="relative overflow-hidden rounded-3xl border border-slate-200 bg-white dark:border-slate-800">
                <img id="mainImg" src="{{ $img }}" alt="{{ $name }}" class="aspect-square w-full object-contain p-6 {{ $img ? '' : 'hidden' }}">
                <div id="noImg" class="aspect-square items-center justify-center text-8xl font-bold text-slate-200 {{ $img ? 'hidden' : 'flex' }}">{{ mb_substr(trim($name), 0, 1) }}</div>
                <span id="offerBadge" class="absolute start-4 top-4 rounded-full bg-brand-600 px-3 py-1 text-xs font-bold text-on-brand {{ $sel['offer'] ? '' : 'hidden' }}">عرض</span>
            </div>
            <div id="thumbs" class="mt-3 flex gap-2 overflow-x-auto"></div>
        </div>

        {{-- البيانات والشراء --}}
        <div>
            @if ($head->brand?->name)<div class="text-sm uppercase tracking-wide text-slate-500">{{ $head->brand->name }}</div>@endif
            <h1 class="mt-1 text-2xl font-bold leading-9 sm:text-3xl">{{ $name }}</h1>
            <div class="mt-4 flex flex-wrap items-baseline gap-3">
                <span class="text-3xl font-bold tabular-nums" id="price">{{ $f($price) }}</span><span class="text-sm text-slate-500">⃁ شامل الضريبة</span>
                <span id="was" class="text-lg text-slate-400 line-through tabular-nums {{ $sel['offer'] ? '' : 'hidden' }}">{{ $f($sel['price']) }}</span>
            </div>
            <div id="offerName" class="mt-1 text-sm font-medium text-emerald-700 dark:text-emerald-400 {{ $sel['offer'] ? '' : 'hidden' }}">{{ $sel['offer']['name'] ?? '' }}</div>
            <div id="stockMsg" class="mt-3 text-sm font-medium"></div>

            @if ($variants->count() > 1)
                <fieldset class="mt-6">
                    <legend class="mb-2 text-sm font-bold">الخيارات</legend>
                    <div class="flex flex-wrap gap-2" id="variants" role="radiogroup">
                        @foreach ($variants as $v)
                            <button type="button" role="radio" data-variant="{{ $v['id'] }}" aria-checked="{{ $v['id'] === $sel['id'] ? 'true' : 'false' }}"
                                class="rounded-xl border px-4 py-2 text-sm font-medium transition aria-checked:border-slate-900 aria-checked:bg-slate-900 aria-checked:text-white dark:border-slate-700 dark:aria-checked:border-white dark:aria-checked:bg-white dark:aria-checked:text-slate-900 {{ $v['stock'] !== null && $v['stock'] <= 0 ? 'text-slate-400 line-through' : 'border-slate-300' }}">{{ $v['variant'] ?: $v['name'] }}</button>
                        @endforeach
                    </div>
                </fieldset>
            @endif

            <div class="mt-6 flex flex-wrap items-stretch gap-3">
                <div class="flex items-center rounded-xl border border-slate-300 dark:border-slate-700" aria-label="الكمية">
                    <button type="button" class="h-12 w-12 text-xl" id="qMinus" aria-label="إنقاص">−</button>
                    <input id="qty" type="number" min="1" value="1" inputmode="numeric" class="h-12 w-14 border-0 bg-transparent text-center text-lg font-bold tabular-nums [appearance:textfield] focus:ring-0" aria-label="الكمية">
                    <button type="button" class="h-12 w-12 text-xl" id="qPlus" aria-label="زيادة">+</button>
                </div>
                <button type="button" id="addBtn" class="btn btn-primary min-w-40 flex-1 !py-3 text-base">أضف للسلة</button>
                <button type="button" id="buyBtn" class="btn btn-ghost min-w-32 !py-3 text-base">اشترِ الآن</button>
            </div>
            <div class="mt-4 flex flex-wrap gap-2 text-sm">
                <button type="button" class="inline-flex items-center gap-1.5 rounded-full border border-slate-300 px-3 py-1.5 dark:border-slate-700" id="shareBtn" data-share-url="{{ $url }}">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg>مشاركة
                </button>
                <a href="https://wa.me/?text={{ rawurlencode($name.' '.$url) }}" target="_blank" rel="noopener" class="inline-flex items-center rounded-full border border-slate-300 px-3 py-1.5 dark:border-slate-700">واتساب</a>
            </div>
            <ul class="mt-6 space-y-2 rounded-2xl bg-white p-4 text-sm text-slate-600 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-800">
                @if ($store->pickup)<li>✓ استلام من {{ $store->branch->name }} خلال {{ $store->prep_minutes }} دقيقة تقريبًا</li>@endif
                @if ($store->delivery)<li>✓ توصيل {{ $zones->isNotEmpty() ? 'لمناطق محددة' : ((float) $store->delivery_fee ? 'برسوم '.$f($store->delivery_fee).' ⃁' : 'مجاني') }}</li>@endif
                <li>✓ الدفع عند الاستلام: نقدًا أو بالشبكة</li>
            </ul>
        </div>
    </div>

    <div class="mt-10 grid items-start gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2" data-section="details">
            <details class="card group" open>
                <summary class="flex cursor-pointer list-none items-center justify-between text-lg font-bold">الوصف <span class="text-slate-400 transition group-open:rotate-180" aria-hidden="true">⌄</span></summary>
                <div class="mt-3 whitespace-pre-line text-sm leading-7 text-slate-600 dark:text-slate-300">{{ $desc ?: 'لا يوجد وصف لهذا المنتج.' }}</div>
            </details>
            @if ($specs)
                <details class="card group" open>
                    <summary class="flex cursor-pointer list-none items-center justify-between text-lg font-bold">المواصفات <span class="text-slate-400 transition group-open:rotate-180" aria-hidden="true">⌄</span></summary>
                    <dl class="mt-3 divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800" data-specs>
                        @foreach ($specs as $k => $v)<div class="grid grid-cols-3 gap-3 px-3 py-2.5"><dt class="text-slate-500">{{ $k }}</dt><dd class="col-span-2 font-medium">{{ $v }}</dd></div>@endforeach
                    </dl>
                </details>
            @endif
            <details class="card group" data-shipping>
                <summary class="flex cursor-pointer list-none items-center justify-between text-lg font-bold">الشحن والاسترجاع <span class="text-slate-400 transition group-open:rotate-180" aria-hidden="true">⌄</span></summary>
                <ul class="mt-3 list-disc space-y-1.5 ps-5 text-sm leading-6 text-slate-600 dark:text-slate-300">
                    @if ($store->pickup)<li>الاستلام من {{ $store->branch->name }} بعد التجهيز خلال {{ $store->prep_minutes }} دقيقة تقريبًا.</li>@endif
                    @if ($store->delivery)<li>التوصيل {{ $zones->isNotEmpty() ? 'لمناطق محددة تظهر رسومها ومدتها عند إتمام الطلب' : ((float) $store->delivery_fee ? 'برسوم '.$f($store->delivery_fee).' ⃁' : 'مجاني') }}@if ($store->free_delivery_over !== null && (float) $store->delivery_fee)، ومجاني للطلبات فوق {{ $f($store->free_delivery_over) }} ⃁@endif.</li>@endif
                    <li>يمكن إلغاء الطلب من صفحة تتبعه قبل أن يبدأ الفرع تجهيزه.</li>
                    <li>الاسترجاع والاستبدال من الفرع بالفاتورة وفق سياسة المتجر.@if ($store->phone) للاستفسار: <a href="tel:{{ $store->phone }}" class="underline" dir="ltr">{{ $store->phone }}</a>@endif</li>
                </ul>
            </details>
        </div>
        @if ($branches)
            <section class="card" data-section="branches">
                <h2 class="text-lg font-bold">التوفر في الفروع</h2>
                <ul id="branchList" class="mt-2 divide-y divide-slate-100 text-sm dark:divide-slate-800"></ul>
            </section>
        @endif
    </div>

    @if ($similar->isNotEmpty())
        <section class="mt-10" data-section="similar">
            <h2 class="mb-4 text-xl font-bold">منتجات مشابهة</h2>
            <div class="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2 sm:mx-0 sm:grid sm:grid-cols-3 sm:overflow-visible sm:px-0 lg:grid-cols-4">
                @foreach ($similar->take(4) as $t)<div class="w-44 shrink-0 snap-start sm:w-auto">@include('store.card', ['t' => $t])</div>@endforeach
            </div>
        </section>
    @endif

    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white/95 p-3 backdrop-blur lg:hidden dark:border-slate-800 dark:bg-slate-900/95">
        <button type="button" class="btn btn-primary w-full !py-3 text-base" onclick="document.getElementById('addBtn').click()"><span id="barPrice" class="tabular-nums">{{ $f($price) }}</span>&nbsp;⃁ — أضف للسلة</button>
    </div>
    <div class="h-16 lg:hidden"></div>
@endsection

@push('scripts')
<script>
(() => {
    const V = {{ Illuminate\Support\Js::from($variants->map(fn ($v) => ['id' => $v['id'], 'pid' => $v['pid'], 'price' => $v['price'], 'offer' => $v['offer'], 'stock' => $v['stock']])) }};
    const IMG = {{ Illuminate\Support\Js::from($images) }}, BR = {{ Illuminate\Support\Js::from($branches) }};
    const CHECKOUT = {{ Illuminate\Support\Js::from(\App\Support\StoreDomain::route('store.cart', $store->slug)) }}, STORE_BRANCH = {{ (int) $store->branch_id }};
    const $ = id => document.getElementById(id), money = v => (+v).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
    let cur = V.find(v => v.id === {{ $sel['id'] }}) || V[0];

    function images() {
        const list = IMG[cur.id] || [];
        $('mainImg').classList.toggle('hidden', !list.length); $('noImg').classList.toggle('hidden', !!list.length); $('noImg').classList.toggle('flex', !list.length);
        if (list.length) $('mainImg').src = list[0];
        $('thumbs').innerHTML = list.length > 1 ? list.map((u, i) => `<button type="button" data-img="${esc(u)}" class="h-20 w-20 shrink-0 overflow-hidden rounded-xl border-2 bg-white ${i ? 'border-transparent' : 'border-slate-900 dark:border-white'}"><img src="${esc(u)}" alt="" class="h-full w-full object-contain p-1"></button>`).join('') : '';
    }
    function branches() {
        if (!BR.branches || !$('branchList')) return;
        const q = BR.qty[cur.id] || {};
        $('branchList').innerHTML = BR.branches.map(b => {
            const n = +(q[b.id] || 0), label = n <= 0 ? ['غير متوفر', 'text-slate-400'] : n <= 5 ? ['كمية محدودة', 'text-amber-600'] : ['متوفر', 'text-emerald-700 dark:text-emerald-400'];
            return `<li class="flex items-center justify-between gap-2 py-2.5"><span><span class="font-medium">${esc(b.name)}</span>${b.city ? ` <span class="text-xs text-slate-500">· ${esc(b.city)}</span>` : ''}${b.id === STORE_BRANCH ? ' <span class="text-xs text-slate-500">(فرع المتجر)</span>' : ''}${b.map ? ` · <a class="text-xs underline" href="${esc(b.map)}" target="_blank" rel="noopener">الاتجاهات</a>` : ''}</span><span class="text-xs font-semibold ${label[1]}" data-branch-status="${b.id}">${label[0]}</span></li>`;
        }).join('');
    }
    function render() {
        const out = cur.stock !== null && cur.stock <= 0, price = cur.offer ? cur.offer.price : cur.price;
        $('price').textContent = money(price); $('barPrice').textContent = money(price);
        $('was').textContent = money(cur.price); $('was').classList.toggle('hidden', !cur.offer); $('offerBadge').classList.toggle('hidden', !cur.offer);
        $('offerName').textContent = cur.offer?.name || ''; $('offerName').classList.toggle('hidden', !cur.offer);
        $('stockMsg').textContent = cur.stock === null ? 'متوفر' : out ? 'نفدت الكمية في فرع المتجر' : cur.stock <= 5 ? `بقي ${cur.stock} فقط` : 'متوفر';
        $('stockMsg').className = 'mt-3 text-sm font-medium ' + (out ? 'text-rose-600' : cur.stock !== null && cur.stock <= 5 ? 'text-amber-600' : 'text-emerald-700 dark:text-emerald-400');
        ['addBtn', 'buyBtn'].forEach(id => $(id).disabled = out);
        $('addBtn').textContent = out ? 'غير متوفر' : 'أضف للسلة';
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
    $('qMinus').onclick = () => { $('qty').value = Math.max(1, qty() - 1); };
    $('qPlus').onclick = () => { $('qty').value = cur.stock !== null ? Math.min(cur.stock, qty() + 1) : qty() + 1; };
    $('addBtn').onclick = () => Cart.add(cur.id, qty(), cur.stock);
    $('buyBtn').onclick = () => { if (Cart.add(cur.id, qty(), cur.stock)) location.href = CHECKOUT; };
    $('shareBtn').onclick = async () => {
        const url = $('shareBtn').dataset.shareUrl + location.search;
        if (navigator.share) { try { await navigator.share({title: document.title, url}); } catch {} return; }
        try { await navigator.clipboard.writeText(url); Cart.toast('نُسخ رابط المنتج'); } catch { prompt('انسخ الرابط', url); }
    };
    render();
})();
</script>
@endpush
