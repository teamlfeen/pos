@php
    $f = fn ($v) => number_format((float) $v, 2);
    $cats = collect($products)->pluck('category')->unique()->values();
    $minFee = $zones->min(fn ($z) => (float) $z->fee);
    $deliveryFrom = $zones->isEmpty() ? '' : ($minFee > 0 ? ($zones->max(fn ($z) => (float) $z->fee) > $minFee ? 'من '.$f($minFee).' ⃁' : $f($minFee).' ⃁') : 'مجاني لبعض المناطق');
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $store->name }} — اطلب عبر الإنترنت</title>
    <meta name="description" content="{{ $store->tagline ?: 'اطلب من '.$store->name.' واستلم من الفرع'.($store->delivery ? ' أو بالتوصيل' : '') }}">
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @include('partials.surface-theme', ['surface' => 'store'])
</head>
<body class="min-h-screen bg-slate-100 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <header class="sticky top-0 z-20 border-b border-slate-200 bg-white/90 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
        <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-600 text-lg font-bold text-on-brand">{{ mb_substr($store->name, 0, 1) }}</div>
            <div class="min-w-0 flex-1">
                <h1 class="truncate text-lg font-bold leading-6">{{ $store->name }}</h1>
                <div class="truncate text-xs text-slate-500">{{ $est->displayBrand() }} · {{ $store->branch->name }}</div>
            </div>
            <button type="button" class="btn btn-ghost !px-3" onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'" aria-label="الوضع الداكن">◐</button>
            <button type="button" id="cartBtn" class="btn btn-primary relative lg:hidden" onclick="S.openCart()">السلة <span id="cartCount" class="tabular-nums">0</span></button>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-5">
        <div class="mb-4 rounded-2xl bg-slate-900 p-5 text-white dark:bg-white dark:text-slate-900">
            <div class="text-xl font-bold">{{ $store->tagline ?: 'اطلب الآن واستلم بسهولة' }}</div>
            <div class="mt-2 flex flex-wrap gap-2 text-xs">
                @if ($store->pickup)<span class="rounded-full border border-current px-2.5 py-1 opacity-80">استلام من الفرع</span>@endif
                @if ($store->delivery && $zones->isNotEmpty())<span class="rounded-full border border-current px-2.5 py-1 opacity-80">توصيل لـ {{ $zones->count() }} {{ $zones->count() > 2 ? 'مناطق' : 'منطقة' }} · {{ $deliveryFrom }}</span>
                @elseif ($store->delivery)<span class="rounded-full border border-current px-2.5 py-1 opacity-80">توصيل {{ (float) $store->delivery_fee ? $f($store->delivery_fee).' ⃁' : 'مجاني' }}@if ($store->free_delivery_over !== null && (float) $store->delivery_fee) · مجاني فوق {{ $f($store->free_delivery_over) }}@endif</span>@endif
                <span class="rounded-full border border-current px-2.5 py-1 opacity-80">التجهيز خلال {{ $store->prep_minutes }} دقيقة تقريبًا</span>
                <span class="rounded-full border border-current px-2.5 py-1 opacity-80">الدفع عند الاستلام</span>
                @if ($store->pickup)@include('partials.branch-location', ['url' => $store->branch->directionsUrl(), 'title' => $store->name.' — '.$store->branch->name, 'class' => 'rounded-full border border-current px-2.5 py-1 font-semibold hover:bg-white/10 dark:hover:bg-slate-900/10'])@endif
                @if ((float) $store->min_order)<span class="rounded-full border border-current px-2.5 py-1 opacity-80">أقل طلب {{ $f($store->min_order) }} ⃁</span>@endif
            </div>
            @if ($store->notice)<div class="mt-3 text-sm opacity-80">{{ $store->notice }}</div>@endif
        </div>

        @if (! $store->is_active)
            <div class="card text-center"><div class="text-lg font-bold">المتجر مغلق حاليًا</div><div class="mt-1 text-sm text-slate-500">نستقبل الطلبات قريبًا.@if ($store->phone) للتواصل: <a href="tel:{{ $store->phone }}" class="underline" dir="ltr">{{ $store->phone }}</a>@endif</div></div>
        @else
        <div class="grid gap-5 lg:grid-cols-3">
            <section class="lg:col-span-2">
                <div class="mb-3"><input id="q" class="input text-base" placeholder="ابحث عن صنف…" autocomplete="off" aria-label="بحث"></div>
                <div id="cats" class="mb-4 flex gap-2 overflow-x-auto pb-1">
                    <button type="button" data-cat="" class="chip shrink-0 rounded-full border px-3 py-1.5 text-sm">الكل</button>
                    @foreach ($cats as $c)<button type="button" data-cat="{{ $c }}" class="chip shrink-0 rounded-full border px-3 py-1.5 text-sm">{{ $c }}</button>@endforeach
                </div>
                <div id="grid" class="grid grid-cols-2 gap-3 sm:grid-cols-3"></div>
                <div id="empty" class="card hidden text-center text-slate-500">لا توجد أصناف تطابق البحث.</div>
            </section>

            <aside id="cartPanel" class="fixed inset-0 z-30 hidden bg-black/50 lg:static lg:block lg:bg-transparent" onclick="if (event.target === this) S.closeCart()">
                <div class="absolute inset-x-0 bottom-0 max-h-[92vh] overflow-y-auto rounded-t-2xl bg-white p-5 dark:bg-slate-900 lg:sticky lg:inset-auto lg:top-20 lg:max-h-none lg:rounded-2xl lg:border lg:border-slate-200 lg:dark:border-slate-800">
                    <div class="mb-3 flex items-center justify-between"><h2 class="text-lg font-bold">سلتك</h2><button type="button" class="text-slate-400 lg:hidden" onclick="S.closeCart()" aria-label="إغلاق">✕</button></div>
                    <div id="lines" class="divide-y divide-slate-100 dark:divide-slate-800"></div>
                    <div id="noLines" class="py-6 text-center text-sm text-slate-500">السلة فارغة — أضف أصنافًا من القائمة.</div>

                    <form id="checkout" class="mt-4 hidden space-y-3" onsubmit="S.submit(event)">
                        <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="طريقة الاستلام">
                            @if ($store->pickup)<label class="ff flex cursor-pointer flex-col rounded-xl border p-3 text-sm"><input type="radio" name="fulfilment" value="pickup" class="sr-only" @checked($store->pickup)><b>استلام من الفرع</b><span class="text-xs text-slate-500">{{ $store->branch->name }}</span></label>@endif
                            @if ($store->delivery)<label class="ff flex cursor-pointer flex-col rounded-xl border p-3 text-sm"><input type="radio" name="fulfilment" value="delivery" class="sr-only" @checked(! $store->pickup)><b>توصيل</b><span class="text-xs text-slate-500">{{ $zones->isNotEmpty() ? $deliveryFrom : ((float) $store->delivery_fee ? $f($store->delivery_fee).' ⃁' : 'مجاني') }}</span></label>@endif
                        </div>
                        <div><label class="label" for="c-name">الاسم</label><input id="c-name" name="name" class="input" required minlength="2" maxlength="120" autocomplete="name"></div>
                        <div><label class="label" for="c-phone">الجوال</label><input id="c-phone" name="phone" class="input" required inputmode="tel" dir="ltr" placeholder="05xxxxxxxx" autocomplete="tel"></div>
                        @if ($zones->isNotEmpty())
                        <div id="zoneBox" class="hidden"><label class="label" for="c-zone">منطقة التوصيل</label>
                            <select id="c-zone" name="zone_id" class="input"><option value="">اختر منطقتك</option>@foreach ($zones as $z)<option value="{{ $z->id }}">{{ $z->name }} — {{ (float) $z->fee ? $f($z->fee).' ⃁' : 'مجاني' }}@if ($z->eta_minutes) · {{ $z->eta_minutes }} د@endif</option>@endforeach</select>
                            <div id="zoneInfo" class="mt-1 hidden text-xs text-slate-500"></div>
                        </div>
                        @endif
                        <div id="addrBox" class="hidden"><label class="label" for="c-addr">عنوان التوصيل</label><textarea id="c-addr" name="address" rows="2" class="input" maxlength="500" placeholder="الحي، الشارع، رقم المبنى، أقرب معلم — أو الصق رابط موقعك"></textarea>
                            <input type="hidden" name="lat" id="c-lat"><input type="hidden" name="lng" id="c-lng">
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <button type="button" id="locBtn" class="btn btn-ghost text-sm" onclick="S.locate()"><x-pin /> <span id="locTxt">استخدم موقعي</span></button>
                                <span id="locInfo" class="text-xs text-slate-500">يساعد المندوب على الوصول إليك بدقة.</span>
                                <button type="button" id="locClear" class="hidden text-xs text-slate-500 underline" onclick="S.clearLoc()">إلغاء الموقع</button>
                            </div>
                        </div>
                        <div><label class="label" for="c-notes">ملاحظات (اختياري)</label><input id="c-notes" name="notes" class="input" maxlength="500" placeholder="مثال: تغليف هدية"></div>
                        @if ($hasCodes ?? false)
                        <div><label class="label" for="c-code">كود الخصم (اختياري)</label>
                            <div class="flex gap-2"><input id="c-code" class="input font-mono uppercase tracking-wider" dir="ltr" maxlength="40" autocomplete="off" placeholder="WINTER25"><button type="button" id="codeBtn" class="btn btn-ghost shrink-0">تطبيق</button></div>
                            <p id="codeMsg" class="mt-1 hidden text-xs" role="status" aria-live="polite"></p>
                        </div>
                        @endif
                        <input name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
                        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="consent" value="1" class="mt-1" required> <span>أوافق على أن يستخدم {{ $store->name }} اسمي وجوالي وعنواني لتنفيذ الطلب والتواصل بشأنه فقط. <a class="underline" href="{{ route('privacy') }}" target="_blank">سياسة الخصوصية</a></span></label>

                        <dl class="space-y-1 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                            <div class="flex justify-between"><dt class="text-slate-500">الأصناف</dt><dd id="tSub" class="tabular-nums">0.00</dd></div>
                            <div id="tSaveRow" class="hidden justify-between text-emerald-700 dark:text-emerald-400"><dt>وفّرت بالعروض</dt><dd id="tSave" class="tabular-nums"></dd></div>
                            <div id="tDelRow" class="hidden justify-between"><dt class="text-slate-500">التوصيل</dt><dd id="tDel" class="tabular-nums"></dd></div>
                            <div class="flex justify-between text-lg font-bold"><dt>الإجمالي</dt><dd><span id="tTotal" class="tabular-nums">0.00</span> <span class="text-xs font-normal text-slate-500">⃁ شامل الضريبة</span></dd></div>
                            <div id="tHint" class="hidden text-xs text-slate-500"></div>
                        </dl>
                        <div id="err" class="hidden rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300"></div>
                        <button id="sendBtn" class="btn btn-primary w-full py-3 text-base">إرسال الطلب — الدفع عند الاستلام</button>
                    </form>
                </div>
            </aside>
        </div>
        @endif
    </main>

    <footer class="mx-auto max-w-6xl px-4 pb-24 pt-4 text-center text-xs text-slate-500 lg:pb-8">
        {{ $est->displayName() }}@if ($est->vat_number) · الرقم الضريبي <span dir="ltr">{{ $est->vat_number }}</span>@endif @if ($store->phone) · <a href="tel:{{ $store->phone }}" class="underline" dir="ltr">{{ $store->phone }}</a>@endif
    </footer>

    <dialog id="vDlg" class="m-auto w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <div class="p-5">
            <div class="mb-2 flex items-center justify-between"><h3 id="vTitle" class="text-lg font-bold"></h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button></div>
            <div id="vList" class="max-h-[60vh] divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800"></div>
            <button type="button" class="btn btn-primary mt-3 w-full" onclick="this.closest('dialog').close()">تم</button>
        </div>
    </dialog>

    <div id="mobileBar" class="fixed inset-x-3 bottom-3 z-20 hidden lg:hidden">
        <button type="button" class="btn btn-primary flex w-full justify-between py-3 text-base shadow-xl" onclick="S.openCart()"><span>عرض السلة (<span id="mbCount">0</span>)</span><span class="tabular-nums" id="mbTotal">0.00</span></button>
    </div>

    <style>
        .chip { border-color: var(--color-slate-300, rgb(203 213 225)); }
        .chip.on { background: var(--color-brand-600); color: var(--color-on-brand); border-color: transparent; }
        .dark .chip { border-color: var(--color-slate-700, rgb(51 65 85)); }
        .ff { border-color: rgb(203 213 225); }
        .ff:has(input:checked) { border-color: currentColor; box-shadow: inset 0 0 0 1px currentColor; }
        .dark .ff { border-color: rgb(51 65 85); }
        .dark .ff:has(input:checked) { border-color: #fff; }
    </style>
    <script>
    const S = (() => {
        const products = {{ Illuminate\Support\Js::from($products) }};
        const ZONES = {{ Illuminate\Support\Js::from($zones->map->payload()->values()) }};
        const SLUG = @json($store->slug), KEY = 'store.cart.' + SLUG, ME = 'store.me';
        const $ = id => document.getElementById(id);
        const money = v => (+v).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
        const csrf = () => document.querySelector('meta[name=csrf-token]').content;
        let cart = {}, cat = '', quote = null, timer = null, promo = null; // promo = كود الخصم المُدخل
        try { cart = JSON.parse(localStorage.getItem(KEY) || '{}'); } catch {}
        // أصناف انحذفت أو نفدت من آخر زيارة
        Object.keys(cart).forEach(id => { const p = products.find(x => x.id === +id); if (!p) delete cart[id]; else if (p.stock !== null) cart[id] = Math.min(cart[id], p.stock); if (cart[id] <= 0) delete cart[id]; });
        const save = () => localStorage.setItem(KEY, JSON.stringify(cart));
        const count = () => Object.values(cart).reduce((s, q) => s + q, 0);
        const localTotal = () => Object.entries(cart).reduce((s, [id, q]) => s + (products.find(p => p.id === +id)?.price || 0) * q, 0);

        function card(p) {
            const q = cart[p.id] || 0, out = p.stock !== null && p.stock <= 0, low = p.stock !== null && p.stock > 0 && p.stock <= 5;
            const name = p.group ? `${esc(p.group)} <span class="text-slate-500">· ${esc(p.variant)}</span>` : esc(p.name);
            return `<div class="card flex flex-col !p-3 ${out ? 'opacity-60' : ''}">
                ${p.img ? `<img src="${esc(p.img)}" alt="${esc(p.name)}" loading="lazy" class="mb-2 aspect-[4/3] w-full rounded-xl bg-white object-contain">` : `<div class="mb-2 flex aspect-[4/3] items-center justify-center rounded-xl bg-slate-100 text-3xl font-bold text-slate-300 dark:bg-slate-800 dark:text-slate-600">${esc((p.group || p.name).trim().charAt(0))}</div>`}
                <div class="min-h-10 text-sm font-medium leading-5">${name}</div>
                <div class="mt-1 flex items-baseline justify-between gap-1"><span class="font-bold tabular-nums">${money(p.price)} <span class="text-xs font-normal text-slate-500">⃁</span></span><span class="text-[11px] text-slate-500">${esc(p.unit)}</span></div>
                <div class="mt-0.5 h-4 text-[11px] ${out ? 'text-rose-600' : 'text-amber-600'}">${out ? 'نفدت الكمية' : low ? `بقي ${p.stock} فقط` : ''}</div>
                <div class="mt-2">${out ? '<button class="btn btn-ghost w-full" disabled>غير متوفر</button>' : q
                    ? `<div class="flex items-center gap-1"><button type="button" class="btn btn-ghost !px-3" data-d="${p.id}" data-v="-1" aria-label="إنقاص">−</button><span class="flex-1 text-center font-bold tabular-nums">${q}</span><button type="button" class="btn btn-ghost !px-3" data-d="${p.id}" data-v="1" aria-label="زيادة" ${p.stock !== null && q >= p.stock ? 'disabled' : ''}>+</button></div>`
                    : `<button type="button" class="btn btn-primary w-full" data-d="${p.id}" data-v="1">أضف للسلة</button>`}</div>
            </div>`;
        }
        // المتغيرات (لون/مقاس) كرت واحد لصنفها، والاختيار من نافذة
        function groupCard(g) {
            const vs = products.filter(p => p.parent_id === g), first = vs[0], prices = vs.map(p => p.price), inCart = vs.reduce((s, p) => s + (cart[p.id] || 0), 0);
            const stock = vs.some(p => p.stock === null) ? null : vs.reduce((s, p) => s + p.stock, 0), out = stock !== null && stock <= 0, img = vs.find(p => p.img)?.img;
            const min = Math.min(...prices), max = Math.max(...prices);
            return `<div class="card flex flex-col !p-3 ${out ? 'opacity-60' : ''}">
                ${img ? `<img src="${esc(img)}" alt="${esc(first.group)}" loading="lazy" class="mb-2 aspect-[4/3] w-full rounded-xl bg-white object-contain">` : `<div class="mb-2 flex aspect-[4/3] items-center justify-center rounded-xl bg-slate-100 text-3xl font-bold text-slate-300 dark:bg-slate-800 dark:text-slate-600">${esc(first.group.trim().charAt(0))}</div>`}
                <div class="min-h-10 text-sm font-medium leading-5">${esc(first.group)}</div>
                <div class="mt-1 flex items-baseline justify-between gap-1"><span class="font-bold tabular-nums">${min === max ? '' : 'من '}${money(min)} <span class="text-xs font-normal text-slate-500">⃁</span></span><span class="text-[11px] text-slate-500">${vs.length} خيار</span></div>
                <div class="mt-0.5 h-4 text-[11px] ${out ? 'text-rose-600' : 'text-slate-500'}">${out ? 'نفدت الكمية' : inCart ? `في السلة ${inCart}` : ''}</div>
                <div class="mt-2">${out ? '<button class="btn btn-ghost w-full" disabled>غير متوفر</button>' : `<button type="button" class="btn ${inCart ? 'btn-ghost' : 'btn-primary'} w-full" data-g="${g}">اختر</button>`}</div>
            </div>`;
        }
        let vOpen = null;
        function renderVariants() {
            if (!vOpen) return;
            const vs = products.filter(p => p.parent_id === vOpen);
            $('vTitle').textContent = vs[0]?.group || '';
            $('vList').innerHTML = vs.map(p => {
                const q = cart[p.id] || 0, out = p.stock !== null && p.stock <= 0;
                return `<div class="flex items-center gap-3 py-2.5 text-sm ${out ? 'opacity-50' : ''}"><div class="min-w-0 flex-1"><div class="font-medium">${esc(p.variant)}</div><div class="text-xs text-slate-500 tabular-nums">${money(p.price)} ⃁${out ? ' · نفد' : p.stock !== null && p.stock <= 5 ? ` · بقي ${p.stock}` : ''}</div></div>
                    ${out ? '' : q ? `<div class="flex items-center gap-1"><button type="button" class="btn btn-ghost !px-3" data-d="${p.id}" data-v="-1" aria-label="إنقاص">−</button><span class="w-6 text-center font-bold tabular-nums">${q}</span><button type="button" class="btn btn-ghost !px-3" data-d="${p.id}" data-v="1" aria-label="زيادة" ${p.stock !== null && q >= p.stock ? 'disabled' : ''}>+</button></div>` : `<button type="button" class="btn btn-primary !py-1.5" data-d="${p.id}" data-v="1">أضف</button>`}</div>`;
            }).join('');
        }
        function renderGrid() {
            const q = $('q')?.value.trim().toLowerCase() || '';
            const hits = products.filter(p => (!cat || p.category === cat) && (!q || (p.name + ' ' + (p.group || '')).toLowerCase().includes(q)));
            const seen = new Set(), html = [];
            hits.forEach(p => { if (!p.parent_id) return html.push(card(p)); if (seen.has(p.parent_id)) return; seen.add(p.parent_id); html.push(groupCard(p.parent_id)); });
            const list = html;
            $('grid').innerHTML = html.join('');
            renderVariants();
            $('empty').classList.toggle('hidden', list.length > 0);
            document.querySelectorAll('.chip').forEach(c => c.classList.toggle('on', c.dataset.cat === cat));
        }
        function renderCart() {
            const ids = Object.keys(cart), n = count();
            $('lines').innerHTML = ids.map(id => {
                const p = products.find(x => x.id === +id), l = quote?.lines.find(x => x.product_id === +id);
                return `<div class="flex items-center gap-2 py-2.5 text-sm">${p.img ? `<img src="${esc(p.img)}" alt="" class="h-10 w-10 shrink-0 rounded-lg bg-white object-contain">` : ''}<div class="min-w-0 flex-1"><div class="truncate font-medium">${esc(p.group || p.name)}</div>
                    <div class="text-xs text-slate-500 tabular-nums">${p.variant ? esc(p.variant) + ' · ' : ''}${money(p.price)} × ${cart[id]}</div>${l?.promo ? `<div class="text-xs text-emerald-700 dark:text-emerald-400">🏷 ${esc(l.promo)} −${money(l.saving)}</div>` : ''}</div>
                    <div class="flex items-center gap-1"><button type="button" class="btn btn-ghost !px-2 !py-0.5" data-d="${id}" data-v="-1" aria-label="إنقاص">−</button><span class="w-6 text-center tabular-nums">${cart[id]}</span><button type="button" class="btn btn-ghost !px-2 !py-0.5" data-d="${id}" data-v="1" aria-label="زيادة" ${p.stock !== null && cart[id] >= p.stock ? 'disabled' : ''}>+</button></div>
                    <div class="w-20 text-end font-semibold tabular-nums">${money(l ? l.total : p.price * cart[id])}</div></div>`;
            }).join('');
            $('noLines').classList.toggle('hidden', ids.length > 0);
            $('checkout')?.classList.toggle('hidden', !ids.length);
            $('cartCount').textContent = n; $('mbCount').textContent = n;
            $('mbTotal').textContent = money(quote ? quote.total : localTotal());
            $('mobileBar').classList.toggle('hidden', !n || !$('cartPanel').classList.contains('hidden'));
            const total = quote ? quote.total : localTotal(), sub = quote ? quote.subtotal : localTotal(), save = quote ? quote.lines.reduce((s, l) => s + (+l.saving || 0), 0) : 0;
            $('tSub').textContent = money(sub); $('tTotal').textContent = money(total);
            $('tSave').textContent = '−' + money(save); $('tSaveRow').classList.toggle('hidden', !(save > 0)); $('tSaveRow').classList.toggle('flex', save > 0);
            const del = fulfilment() === 'delivery';
            $('tDelRow').classList.toggle('hidden', !del); $('tDelRow').classList.toggle('flex', del);
            const needZone = del && !!quote?.zone_required;
            $('tDel').textContent = needZone ? 'اختر المنطقة' : quote && quote.delivery > 0 ? money(quote.delivery) : 'مجاني';
            const hints = [];
            if (quote && quote.min_order > sub) hints.push(`أقل طلب ${money(quote.min_order)} ⃁ — أضف ${money(quote.min_order - sub)}`);
            if (del && quote?.free_over && quote.delivery > 0) hints.push(`أضف ${money(quote.free_over - sub)} والتوصيل مجاني`);
            $('tHint').textContent = hints.join(' · '); $('tHint').classList.toggle('hidden', !hints.length);
            $('sendBtn').disabled = !!(quote && quote.min_order > sub) || needZone;
        }
        const fulfilment = () => document.querySelector('[name=fulfilment]:checked')?.value || 'pickup';
        function refresh() {
            clearTimeout(timer);
            if (!count()) { quote = null; return renderCart(); }
            timer = setTimeout(async () => {
                const res = await fetch(`{{ route('store.quote', $store->slug) }}`, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf()},
                    body: JSON.stringify({fulfilment: fulfilment(), zone_id: $('c-zone')?.value || null, promo_code: promo, items: Object.entries(cart).map(([id, q]) => ({product_id: +id, quantity: q}))})}).catch(() => null);
                if (res?.ok) { quote = await res.json(); renderCart(); codeMsg(); }
            }, 250);
            renderCart();
        }
        function bump(id, d) {
            const p = products.find(x => x.id === +id), q = Math.max(0, (cart[id] || 0) + d);
            if (p.stock !== null && q > p.stock) return;
            if (q) cart[id] = q; else delete cart[id];
            save(); quote = null; renderGrid(); refresh();
        }
        document.addEventListener('click', e => {
            const b = e.target.closest('[data-d]'); if (b && !b.disabled) return bump(b.dataset.d, +b.dataset.v);
            const g = e.target.closest('[data-g]'); if (g) { vOpen = +g.dataset.g; renderVariants(); $('vDlg').showModal(); }
        });
        $('vDlg')?.addEventListener('close', () => { vOpen = null; });
        document.querySelectorAll('.chip').forEach(c => c.addEventListener('click', () => { cat = c.dataset.cat; renderGrid(); }));
        $('q')?.addEventListener('input', renderGrid);
        // التوصيل: المنطقة (لو للمتجر مناطق) والعنوان إلزاميين
        function syncFulfilment() {
            const del = fulfilment() === 'delivery';
            $('addrBox').classList.toggle('hidden', !del); $('c-addr').required = del && !$('c-lat')?.value;
            if ($('zoneBox')) { $('zoneBox').classList.toggle('hidden', !del); $('c-zone').required = del; }
        }
        function zoneInfo() {
            const z = ZONES.find(x => x.id === +$('c-zone')?.value), box = $('zoneInfo');
            if (!box) return;
            const bits = z ? [z.areas, z.eta ? `التوصيل خلال ${z.eta} دقيقة بعد التجهيز` : '', z.min_order > 0 ? `أقل طلب ${money(z.min_order)} ⃁` : '', z.free_over && z.fee > 0 ? `مجاني فوق ${money(z.free_over)} ⃁` : ''].filter(Boolean) : [];
            box.textContent = bits.join(' · '); box.classList.toggle('hidden', !bits.length);
        }
        document.querySelectorAll('[name=fulfilment]').forEach(r => r.addEventListener('change', () => { syncFulfilment(); refresh(); }));
        $('c-zone')?.addEventListener('change', () => { zoneInfo(); refresh(); });
        function codeMsg() {
            const m = $('codeMsg'), c = quote?.code;
            if (!m) return;
            m.classList.toggle('hidden', !c); if (!c) return;
            m.textContent = c.message; m.className = 'mt-1 text-xs ' + (c.ok ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600');
        }
        $('codeBtn')?.addEventListener('click', () => { promo = $('c-code').value.replace(/\s+/g, '').toUpperCase() || null; refresh(); });
        $('c-code')?.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('codeBtn').click(); } });

        // بيانات العميل تنحفظ على جهازه للطلب الجاي
        try { const me = JSON.parse(localStorage.getItem(ME) || '{}'); ['name', 'phone', 'address', 'zone_id', 'lat', 'lng'].forEach(k => { const el = document.querySelector(`#checkout [name=${k}]`); if (el && me[k]) el.value = me[k]; }); } catch {}

        // الموقع الدقيق: GPS الجهاز (يحتاج https) — والبديل لصق رابط الموقع في العنوان
        function showLoc() {
            const lat = $('c-lat')?.value, lng = $('c-lng')?.value;
            if (!$('locInfo')) return;
            $('locClear').classList.toggle('hidden', !lat); syncFulfilment();
            $('locTxt').textContent = lat ? 'تحديث موقعي' : 'استخدم موقعي';
            $('locInfo').innerHTML = lat ? `✓ تم تحديد موقعك — <a class="underline" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=${lat},${lng}">تأكد على الخريطة</a>` : 'يساعد المندوب على الوصول إليك بدقة.';
        }
        function locate() {
            const fail = msg => { $('locInfo').textContent = msg; $('locBtn').disabled = false; };
            if (!window.isSecureContext || !navigator.geolocation) return fail('المتصفح لا يسمح بتحديد الموقع هنا — الصق رابط موقعك من خرائط Google في خانة العنوان.');
            $('locBtn').disabled = true; $('locInfo').textContent = 'جارٍ تحديد موقعك…';
            navigator.geolocation.getCurrentPosition(p => {
                $('c-lat').value = p.coords.latitude.toFixed(7); $('c-lng').value = p.coords.longitude.toFixed(7);
                $('locBtn').disabled = false; showLoc();
            }, err => fail(err.code === 1 ? 'رفضت إذن الموقع — فعّله من إعدادات المتصفح أو الصق رابط موقعك في العنوان.' : 'تعذر تحديد الموقع — حاول مرة أخرى أو اكتب العنوان.'), {enableHighAccuracy: true, timeout: 15000, maximumAge: 60000});
        }
        function clearLoc() { $('c-lat').value = ''; $('c-lng').value = ''; showLoc(); }
        showLoc();
        if ($('c-zone') && !ZONES.some(z => z.id === +$('c-zone').value)) $('c-zone').value = '';
        zoneInfo();

        async function submit(e) {
            e.preventDefault();
            const form = e.target, fd = new FormData(form), btn = $('sendBtn');
            const body = Object.fromEntries(fd.entries());
            if (body.fulfilment !== 'delivery' || !body.lat) { delete body.lat; delete body.lng; }
            body.items = Object.entries(cart).map(([id, q]) => ({product_id: +id, quantity: q}));
            if (quote?.code?.ok) body.promo_code = promo; // الكود غير الصالح لا يُرسل (رسالته ظاهرة تحت الخانة)
            btn.disabled = true; btn.textContent = 'جارٍ الإرسال…'; $('err').classList.add('hidden');
            try {
                const res = await fetch(`{{ route('store.order', $store->slug) }}`, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf()}, body: JSON.stringify(body)});
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(res.status === 429 ? 'طلبات كثيرة — انتظر دقيقة وحاول مرة أخرى.' : res.status === 419 ? 'انتهت الجلسة — حدّث الصفحة.' : Object.values(data.errors || {}).flat().join(' ') || data.message || 'تعذر إرسال الطلب.');
                localStorage.setItem(ME, JSON.stringify({name: body.name, phone: body.phone, address: body.address || '', zone_id: body.zone_id || '', lat: body.lat || '', lng: body.lng || ''}));
                localStorage.removeItem(KEY);
                location.href = data.url;
            } catch (err) {
                $('err').textContent = err.message || 'تعذر الاتصال — تحقق من الإنترنت.'; $('err').classList.remove('hidden');
                btn.disabled = false; btn.textContent = 'إرسال الطلب — الدفع عند الاستلام';
            }
        }
        const openCart = () => { $('cartPanel').classList.remove('hidden'); $('mobileBar').classList.add('hidden'); };
        const closeCart = () => { $('cartPanel').classList.add('hidden'); renderCart(); };
        if ($('grid')) { syncFulfilment(); renderGrid(); refresh(); }

        return {submit, openCart, closeCart, locate, clearLoc};
    })();
    </script>
</body>
</html>
