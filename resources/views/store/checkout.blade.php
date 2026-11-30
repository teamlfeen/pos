@extends('store.layout')
@php
    $f = fn ($v) => number_format((float) $v, 2);
    $minFee = $zones->min(fn ($z) => (float) $z->fee);
    $deliveryFrom = $zones->isEmpty() ? '' : ($minFee > 0 ? ($zones->max(fn ($z) => (float) $z->fee) > $minFee ? __('من :amount', ['amount' => $f($minFee).' '.$cur]) : $f($minFee).' '.$cur) : __('مجاني لبعض المناطق'));
@endphp
@section('title', __('إتمام الطلب').' — '.$store->title())

@section('content')
    <h1 class="mb-5 text-2xl font-bold">{{ __('إتمام الطلب') }}</h1>
    @if (! $store->is_active)
        <div class="card text-center"><div class="text-lg font-bold">{{ __('المتجر لا يستقبل طلبات الآن') }}</div></div>
    @else
    <form id="checkout" class="grid gap-6 lg:grid-cols-3" onsubmit="CO.submit(event)" novalidate>
        <div class="space-y-5 lg:col-span-2">
            <section class="card" data-step="customer">
                <h2 class="mb-3 flex items-center gap-2 text-lg font-bold"><span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-600 text-sm text-on-brand">1</span> {{ __('بيانات العميل') }}</h2>
                @if ($customer)
                    <div class="flex flex-wrap items-center justify-between gap-2 text-sm" data-customer>
                        <div><div class="font-bold">{{ $customer->name }}</div><div class="text-slate-500" dir="ltr">{{ $customer->phone }}</div></div>
                        <button type="button" class="text-xs text-slate-500 underline" onclick="document.getElementById('logoutForm').submit()">{{ __('لست أنت؟ تسجيل الخروج') }}</button>
                    </div>
                @else
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="c-name">{{ __('الاسم') }}</label><input id="c-name" name="name" class="input" required minlength="2" maxlength="120" autocomplete="name"></div>
                        <div><label class="label" for="c-phone">{{ __('الجوال') }}</label><input id="c-phone" name="phone" class="input" required inputmode="tel" dir="ltr" placeholder="05xxxxxxxx" autocomplete="tel"></div>
                    </div>
                    @if ($loginOn)<p class="mt-2 text-xs text-slate-500">{{ __('لديك حساب؟') }} <a class="underline" href="{{ \App\Support\StoreDomain::route('store.login', [$store->slug, 'next' => 'checkout']) }}" data-login data-login-checkout>{{ __('سجّل الدخول برقم جوالك') }}</a> {{ __('لمتابعة طلباتك.') }}</p>@endif
                @endif
            </section>

            <section class="card" data-step="fulfilment">
                <h2 class="mb-3 flex items-center gap-2 text-lg font-bold"><span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-600 text-sm text-on-brand">2</span> {{ __('الاستلام أو التوصيل') }}</h2>
                <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="{{ __('طريقة الاستلام') }}">
                    @if ($store->pickup)<label class="ff flex cursor-pointer flex-col rounded-xl border p-3 text-sm"><input type="radio" name="fulfilment" value="pickup" class="sr-only" @checked($store->pickup && ! $last)><b>{{ __('استلام من الفرع') }}</b><span class="text-xs text-slate-500">{{ __('من الفرع الذي تختاره · خلال :n دقيقة تقريبًا', ['n' => $store->prep_minutes]) }}</span></label>@endif
                    @if ($store->delivery)<label class="ff flex cursor-pointer flex-col rounded-xl border p-3 text-sm"><input type="radio" name="fulfilment" value="delivery" class="sr-only" @checked(! $store->pickup || $last)><b>{{ __('توصيل') }}</b><span class="text-xs text-slate-500">{{ ! $ownDelivery ? __('بشركة شحن') : ($zones->isNotEmpty() ? $deliveryFrom : ((float) $store->delivery_fee ? $f($store->delivery_fee).' '.$cur : __('مجاني'))) }}</span></label>@endif
                </div>
                @if ($store->pickup)<div id="pickBox" class="mt-3 hidden">@include('store.pickup-row', ['id' => 'pickupRow', 'split' => true])</div>@endif
                @if ($carriers->isNotEmpty())
                <div id="shipBox" class="mt-3 hidden"><div class="label">{{ __('طريقة التوصيل') }}</div>
                    <div class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="{{ __('طريقة التوصيل') }}">
                        @if ($ownDelivery)<label class="ff flex cursor-pointer flex-col rounded-xl border p-3 text-sm"><input type="radio" name="carrier_id" value="" class="sr-only" @checked(! $last?->shipping_carrier_id)><b>{{ __('مندوب المتجر') }}</b><span class="text-xs text-slate-500" data-fee="">{{ $zones->isNotEmpty() ? $deliveryFrom : ((float) $store->delivery_fee ? $f($store->delivery_fee).' '.$cur : __('مجاني')) }}</span></label>@endif
                        @foreach ($carriers as $c)
                            <label class="ff flex cursor-pointer flex-col rounded-xl border p-3 text-sm"><input type="radio" name="carrier_id" value="{{ $c->id }}" class="sr-only" @checked($last?->shipping_carrier_id === $c->id || (! $ownDelivery && $loop->first && ! $last?->shipping_carrier_id))><b>{{ $c->displayName() }}</b><span class="text-xs text-slate-500"><span data-fee="{{ $c->id }}">{{ (float) $c->base_fee ? $f($c->base_fee).' '.$cur : __('مجاني') }}</span>@if ($c->eta) · {{ $c->eta }}@endif</span></label>
                        @endforeach
                    </div>
                </div>
                @endif
                {{-- عنوان التوصيل (TAS-2772): العناوين المحفوظة للاختيار، و«عنوان جديد» يفتح نافذة العنوان بالخريطة --}}
                @if ($store->delivery)
                <div id="addrBox" class="mt-3 hidden">
                    <div class="mb-1 flex items-center justify-between gap-2"><span class="label !mb-0">{{ __('عنوان التوصيل') }}</span>
                        <button type="button" id="addrAdd" class="text-sm font-medium underline" onclick="CO.newAddr()">+ {{ __('عنوان جديد') }}</button></div>
                    <div id="addrList" class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="{{ __('عنوان التوصيل') }}"></div>
                    <button type="button" id="addrEmpty" class="hidden w-full rounded-xl border-2 border-dashed border-slate-300 p-4 text-sm font-medium text-slate-600 hover:border-slate-500 dark:border-slate-700 dark:text-slate-300" onclick="CO.newAddr()">
                        <x-pin /> {{ __('أضف عنوان التوصيل') }}<span class="mt-0.5 block text-xs font-normal text-slate-500">{{ __('حدّد موقعك على الخريطة، والعنوان الوطني يُعبّأ تلقائيًا') }}</span></button>
                </div>
                @endif
                @if ($zones->isNotEmpty() && $ownDelivery)
                <div id="zoneBox" class="mt-3 hidden"><label class="label" for="c-zone">{{ __('منطقة التوصيل') }}</label>
                    <select id="c-zone" name="zone_id" class="input"><option value="">{{ __('اختر منطقتك') }}</option>@foreach ($zones as $z)<option value="{{ $z->id }}" @selected($last?->zone_id === $z->id)>{{ $z->name }} — {{ (float) $z->fee ? $f($z->fee).' '.$cur : __('مجاني') }}@if ($z->eta_minutes) · {{ __(':n د', ['n' => $z->eta_minutes]) }}@endif</option>@endforeach</select>
                    <div id="zoneInfo" class="mt-1 hidden text-xs text-slate-500"></div>
                </div>
                @endif
                <div class="mt-3"><label class="label" for="c-notes">{{ __('ملاحظات (اختياري)') }}</label><input id="c-notes" name="notes" class="input" maxlength="500" placeholder="{{ __('مثال: تغليف هدية') }}"></div>
                {{-- «أرسل كهدية» من صفحة المنتج (TAS-2786): المستلم وجواله ورسالته، ويُلغى من هنا --}}
                <div id="giftBox" class="mt-4 hidden rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-gift>
                    <div class="mb-2 flex items-center justify-between gap-2"><b class="text-sm">🎁 {{ __('هذا الطلب هدية') }}</b><button type="button" class="text-xs text-slate-500 underline" id="giftOff">{{ __('ليس هدية') }}</button></div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="g-name">{{ __('اسم المستلم') }}</label><input id="g-name" class="input" maxlength="120" autocomplete="off"></div>
                        <div><label class="label" for="g-phone">{{ __('جوال المستلم') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="g-phone" class="input" inputmode="tel" dir="ltr" placeholder="05xxxxxxxx" maxlength="20" autocomplete="off"></div>
                        <div class="sm:col-span-2"><label class="label" for="g-msg">{{ __('رسالة الإهداء') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><textarea id="g-msg" class="input" rows="2" maxlength="300"></textarea></div>
                        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" id="g-hide" class="rounded"> {{ __('إخفاء السعر عن المستلم') }}</label>
                    </div>
                </div>
            </section>

            <section class="card" data-step="payment">
                <h2 class="mb-3 flex items-center gap-2 text-lg font-bold"><span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-600 text-sm text-on-brand">3</span> {{ __('الدفع') }}</h2>
                <div class="grid gap-2" data-pay-options>
                    @if (in_array('card', $payMethods, true))
                        @php $icons = collect($cardBrands)->flatMap(fn ($b) => ['mada' => ['mada'], 'card' => ['visa', 'mastercard'], 'applepay' => ['applepay']][$b] ?? [])->all(); @endphp
                        <label class="ff flex cursor-pointer flex-wrap items-center gap-3 rounded-xl border p-3 text-sm" data-pay="card"><input type="radio" name="payment" value="card" class="sr-only" checked><span class="min-w-48 flex-1"><b>{{ __('البطاقات البنكية') }}</b><span class="block text-xs text-slate-500">{{ __('ادفع الآن بأمان، ويصل طلبك إلى المتجر فورًا.') }}</span></span>@include('store.pay-icons', ['only' => $icons])</label>
                    @endif
                    @foreach (['tabby' => 4, 'tamara' => 3] as $bnpl => $n)
                        @if (in_array($bnpl, $payMethods, true))
                            <label class="ff flex cursor-pointer flex-wrap items-center gap-3 rounded-xl border p-3 text-sm" data-pay="{{ $bnpl }}"><input type="radio" name="payment" value="{{ $bnpl }}" class="sr-only"><span class="min-w-48 flex-1"><b>{{ __('قسّمها على :n دفعات', ['n' => $n]) }}</b><span class="block text-xs text-slate-500">{{ __('بلا فوائد ولا رسوم إضافية.') }} <span data-inst="{{ $n }}" class="tabular-nums"></span></span></span>@include('store.pay-icons', ['only' => [$bnpl]])</label>
                        @endif
                    @endforeach
                    <label class="ff flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm" data-pay="on_delivery"><input type="radio" name="payment" value="on_delivery" class="sr-only" @checked(! in_array('card', $payMethods, true))><span><b>{{ __('الدفع عند الاستلام') }}</b><span class="block text-xs text-slate-500">{{ __('نقدًا أو بالشبكة (مدى والبطاقات) عند الاستلام') }}</span></span></label>
                </div>
            </section>
        </div>

        <aside class="h-fit rounded-2xl border border-slate-200 bg-white p-5 lg:sticky lg:top-32 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-lg font-bold">{{ __('طلبك') }}</h2>
            <div id="lines" class="mt-3 max-h-72 divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800"></div>
            <div id="noLines" class="hidden py-4 text-center text-sm text-slate-500">{{ __('السلة فارغة.') }} <a class="underline" href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}">{{ __('تسوّق الآن') }}</a></div>
            @if ($hasCodes)
                <div class="mt-3"><label class="label" for="c-code">{{ __('كود الخصم') }}</label>
                    <div class="flex gap-2"><input id="c-code" class="input font-mono uppercase tracking-wider" dir="ltr" maxlength="40" autocomplete="off" placeholder="WINTER25"><button type="button" id="codeBtn" class="btn btn-ghost shrink-0">{{ __('تطبيق') }}</button></div>
                    <p id="codeMsg" class="mt-1 hidden text-xs" role="status" aria-live="polite"></p>
                </div>
            @endif
            <dl class="mt-4 space-y-1.5 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                <div class="flex justify-between"><dt class="text-slate-500">{{ __('المنتجات') }}</dt><dd id="tSub" class="tabular-nums">0.00</dd></div>
                <div id="tSaveRow" class="hidden justify-between text-emerald-700 dark:text-emerald-400"><dt>{{ __('وفّرت بالعروض') }}</dt><dd id="tSave" class="tabular-nums"></dd></div>
                <div id="tDelRow" class="hidden justify-between"><dt class="text-slate-500">{{ __('التوصيل') }}</dt><dd id="tDel" class="tabular-nums"></dd></div>
                <div class="flex justify-between text-lg font-bold"><dt>{{ __('الإجمالي') }}</dt><dd><span id="tTotal" class="tabular-nums">0.00</span> <span class="text-xs font-normal text-slate-500">{{ $cur }} {{ __('شامل الضريبة') }}</span></dd></div>
                <div id="tHint" class="hidden text-xs text-slate-500"></div>
            </dl>
            <input name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
            {{-- الموافقة بالمتابعة بلا مربع اختيار (#88): الإشعار ظاهر قبل الزر، والخادم يبقى يشترطها --}}
            <input type="hidden" name="consent" value="1">
            <p class="mt-4 text-xs leading-5 text-slate-500" data-consent-note>{{ __('بإتمام الطلب، توافق على أن يستخدم :store اسمك وجوالك وعنوانك لتنفيذ الطلب والتواصل بشأنه فقط.', ['store' => $store->title()]) }} <a class="underline" href="{{ route('privacy') }}" target="_blank">{{ __('سياسة الخصوصية') }}</a></p>
            <div id="err" class="mt-3 hidden rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" role="alert"></div>
            <button id="sendBtn" class="btn btn-primary mt-4 w-full !py-3 text-base">{{ __('تأكيد الطلب') }}</button>
        </aside>
    </form>
    @if ($store->delivery)@include('store.address-dialog')@endif
    @if ($customer)<form id="logoutForm" method="post" action="{{ \App\Support\StoreDomain::route('store.logout', $store->slug) }}" class="hidden">@csrf</form>@endif
    @endif

    <style>
        .ff { border-color: rgb(203 213 225); }
        .ff:has(input:checked) { border-color: currentColor; box-shadow: inset 0 0 0 1px currentColor; }
        .dark .ff { border-color: rgb(51 65 85); }
        .dark .ff:has(input:checked) { border-color: #fff; }
    </style>
@endsection

@push('scripts')
<script>
const CO = (() => {
    const products = {{ Illuminate\Support\Js::from(collect($products)->map(fn ($p) => \Illuminate\Support\Arr::only($p, ['id', 'name', 'group', 'variant', 'thumb', 'price', 'stock', 'digital']))) }};
    const ZONES = {{ Illuminate\Support\Js::from($zones->map->payload()->values()) }};
    const PROMO = 'store.promo.' + @json($store->slug), ME = 'store.me', LOGGED = @json((bool) $customer);
    const $ = id => document.getElementById(id), money = v => (+v).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
    const csrf = () => document.querySelector('meta[name=csrf-token]').content;
    let quote = null, timer = null, promo = sessionStorage.getItem(PROMO) || null, pk = null;
    const pickup = $('pickupRow') ? Pickup.bind($('pickupRow'), {list: [], need: {}, hint: __('التوفر لكل منتجات سلتك بكمياتها')}) : null;
    if ($('c-code') && promo) $('c-code').value = promo;
    const cart = () => Cart.read();
    // السلة كلها منتجات رقمية (TAS-2775): لا استلام ولا توصيل، والتسليم بعد الدفع في صفحة الطلب وبالبريد
    const DIGITAL = (() => { const rows = Cart.lines(); return rows.length > 0 && rows.every(r => products.find(p => p.id === r.id)?.digital); })();
    // الهدية من صفحة المنتج، والشراء المباشر بـ Apple Pay يختار البطاقة وApple Pay هنا
    const GIFT = Cart.gift(), APPLE = sessionStorage.getItem('store.applepay.' + @json($store->slug)) === '1';
    if (GIFT && $('giftBox')) {
        $('giftBox').classList.remove('hidden'); $('g-name').value = GIFT.name || ''; $('g-phone').value = GIFT.phone || ''; $('g-msg').value = GIFT.message || ''; $('g-hide').checked = !!GIFT.hide_price;
        $('g-name').required = true;
        $('giftOff').onclick = () => { Cart.gift(null); $('giftBox').classList.add('hidden'); $('g-name').required = false; };
    }
    if (APPLE) { const card = document.querySelector('[name=payment][value=card]'); if (card) card.checked = true; }
    const fulfilment = () => DIGITAL ? 'digital' : (document.querySelector('[name=fulfilment]:checked')?.value || 'pickup');
    if (DIGITAL) {
        const sec = document.querySelector('[data-step=fulfilment]');
        sec.innerHTML = `<h2 class="mb-2 text-lg font-bold">${__('التسليم الرقمي')}</h2><p class="text-sm text-slate-600 dark:text-slate-300">${__('سلتك منتجات رقمية: تصلك بعد تأكيد الدفع في صفحة الطلب وفي «مشترياتي الرقمية»، وعلى بريدك إن كان مسجلًا في حسابك.')}</p>`;
        const cod = document.querySelector('[name=payment][value=on_delivery]'), other = document.querySelector('[name=payment]:not([value=on_delivery])');
        if (cod && other) { cod.closest('label')?.classList.add('hidden'); if (cod.checked) other.checked = true; }
    }
    const carrier = () => fulfilment() === 'delivery' ? (document.querySelector('[name=carrier_id]:checked')?.value || '') : '';

    function render() {
        const c = cart(), rows = Cart.lines().filter(r => products.some(p => p.id === r.id)), ids = rows.map(r => r.key);
        $('lines').innerHTML = rows.map(r => {
            const p = products.find(x => x.id === r.id), l = quote?.lines.find(x => x.key === r.key);
            return `<div class="flex items-center gap-2 py-2 text-sm">${p.thumb ? `<img src="${esc(p.thumb)}" alt="" class="h-10 w-10 shrink-0 rounded-lg bg-white object-contain ring-1 ring-slate-200 dark:ring-slate-700">` : ''}<div class="min-w-0 flex-1"><div class="truncate font-medium">${esc(p.group || p.name)}</div><div class="text-xs text-slate-500 tabular-nums">${p.variant ? esc(p.variant) + ' · ' : ''}× ${r.qty}</div>${r.label ? `<div class="truncate text-xs text-slate-500">+ ${esc(r.label)}</div>` : ''}${r.note ? `<div class="truncate text-xs text-slate-500">${__('ملاحظتك:')} ${esc(r.note)}</div>` : ''}${l?.promo ? `<div dir="auto" class="text-xs text-emerald-700 dark:text-emerald-400">${esc(l.promo)}</div>` : ''}</div><div class="font-semibold tabular-nums">${money(l ? l.total : (p.price + r.plus) * r.qty)}</div></div>`;
        }).join('');
        $('noLines').classList.toggle('hidden', ids.length > 0);
        const local = rows.reduce((s, r) => s + (products.find(p => p.id === r.id).price + r.plus) * r.qty, 0);
        const sub = quote ? quote.subtotal : local, total = quote ? quote.total : local, save = quote ? quote.lines.reduce((s, l) => s + (+l.saving || 0), 0) : 0;
        $('tSub').textContent = money(sub + save); $('tTotal').textContent = money(total);
        document.querySelectorAll('[data-inst]').forEach(el => el.textContent = total > 0 ? '· ' + __('الدفعة') + ' ' + money(total / +el.dataset.inst) + ' ' + window.CUR : '');
        $('tSave').textContent = '−' + money(save); $('tSaveRow').classList.toggle('hidden', !(save > 0)); $('tSaveRow').classList.toggle('flex', save > 0);
        const del = fulfilment() === 'delivery', needZone = del && !!quote?.zone_required;
        // فرع الاستلام وتغطيته لأصناف السلة المخزنية
        if (pickup) {
            $('pickBox').classList.toggle('hidden', del || !quote?.pickup?.length);
            if (quote) pk = pickup.update({list: quote.pickup || [], need: Object.fromEntries(rows.filter(r => products.find(p => p.id === r.id).stock !== null).map(r => [r.id, Cart.ofProduct(c, r.id)]))});
        }
        $('tDelRow').classList.toggle('hidden', !del); $('tDelRow').classList.toggle('flex', del);
        $('tDel').textContent = needZone ? __('اختر المنطقة') : quote && quote.delivery > 0 ? money(quote.delivery) : __('مجاني');
        (quote?.carriers || []).forEach(c => { const el = document.querySelector(`[data-fee="${c.id}"]`); if (el) el.textContent = c.fee > 0 ? money(c.fee) + ' ' + CUR : __('مجاني'); });
        const hints = [];
        if (quote && quote.min_order > sub) hints.push(__('أقل طلب :min — أضف :amount').replace(':min', money(quote.min_order) + ' ' + CUR).replace(':amount', money(quote.min_order - sub)));
        if (del && quote?.free_over && quote.delivery > 0) hints.push(__('أضف :amount والتوصيل مجاني').replace(':amount', money(quote.free_over - sub)));
        $('tHint').textContent = hints.join(' · '); $('tHint').classList.toggle('hidden', !hints.length);
        $('sendBtn').disabled = !ids.length || !!(quote && quote.min_order > sub) || needZone;
        const m = $('codeMsg'), cm = quote?.code;
        if (m) { m.classList.toggle('hidden', !cm); if (cm) { m.textContent = cm.message; m.className = 'mt-1 text-xs ' + (cm.ok ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600'); } }
    }
    function refresh() {
        clearTimeout(timer); render();
        const c = cart();
        if (!Object.keys(c).length) return;
        timer = setTimeout(async () => {
            const res = await fetch({{ Illuminate\Support\Js::from(route('store.quote', $store->slug, false)) }}, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf()},
                body: JSON.stringify({fulfilment: fulfilment(), zone_id: $('c-zone')?.value || null, carrier_id: carrier() || null, promo_code: promo, items: Cart.items()})}).catch(() => null);
            if (res?.ok) { quote = await res.json(); render(); }
        }, 200);
    }
    function syncFulfilment() {
        const del = fulfilment() === 'delivery';
        $('addrBox')?.classList.toggle('hidden', !del);
        const ship = !!carrier();
        if ($('shipBox')) $('shipBox').classList.toggle('hidden', !del);
        if ($('zoneBox')) { $('zoneBox').classList.toggle('hidden', !del || ship); $('c-zone').required = del && !ship; }
    }

    // دفتر العناوين: العميل المسجّل من حسابه، والضيف عنوان واحد محفوظ على جهازه
    let addrs = {{ Illuminate\Support\Js::from($addresses) }}, pick = null;
    if (!LOGGED) { try { const g = JSON.parse(localStorage.getItem(ME) || '{}').addr; if (g?.city) addrs = [g]; } catch {} }
    pick = (addrs.find(a => a.is_default) || addrs[0])?.id ?? null;
    function renderAddrs() {
        if (!$('addrList')) return;
        $('addrList').innerHTML = addrs.map(a => `<label class="ff flex cursor-pointer gap-3 rounded-xl border p-3 text-sm" data-addr="${esc(a.id)}"><input type="radio" name="address_pick" value="${esc(a.id)}" class="sr-only" ${a.id === pick ? 'checked' : ''}>
            <span class="min-w-0 flex-1"><span class="flex items-center gap-2"><b>${esc(a.label)}</b>${a.is_default ? `<span class="rounded-full bg-slate-100 px-2 text-[11px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">${__('الافتراضي')}</span>` : ''}</span>
            <span class="mt-0.5 line-clamp-2 block text-xs text-slate-500">${esc(a.line)}</span></span>
            <button type="button" class="self-start text-xs text-slate-500 underline" data-edit="${esc(a.id)}">${__('تعديل')}</button></label>`).join('');
        $('addrList').classList.toggle('hidden', !addrs.length); $('addrEmpty').classList.toggle('hidden', addrs.length > 0); $('addrAdd').classList.toggle('hidden', !addrs.length || !LOGGED);
        $('addrList').querySelectorAll('[name=address_pick]').forEach(r => r.addEventListener('change', () => { pick = r.value; autoZone(); }));
        $('addrList').querySelectorAll('[data-edit]').forEach(b => b.addEventListener('click', e => { e.preventDefault(); AddrDlg.open(addrs.find(a => a.id === b.dataset.edit), saved); }));
    }
    function saved(a, list) {
        addrs = list || [a]; pick = a.id;
        if (!LOGGED) { try { localStorage.setItem(ME, JSON.stringify({...JSON.parse(localStorage.getItem(ME) || '{}'), addr: a})); } catch {} }
        renderAddrs(); autoZone(); $('err').classList.add('hidden');
    }
    // منطقة التوصيل حسب العنوان المختار: المنطقة التي تذكر الحي أو المدينة في اسمها أو أحيائها
    function autoZone() {
        const a = addrs.find(x => x.id === pick), sel = $('c-zone');
        if (!a || !sel) return;
        const norm = t => String(t || '').replace(/^حي\s+/, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').trim().toLowerCase();
        const keys = [a.district, a.city].map(norm).filter(Boolean);
        const z = keys.map(k => ZONES.find(z => norm(z.name + ' ' + (z.areas || '')).includes(k))).find(Boolean);
        if (z && +sel.value !== z.id) { sel.value = z.id; zoneInfo(); refresh(); }
    }
    function zoneInfo() {
        const z = ZONES.find(x => x.id === +$('c-zone')?.value), box = $('zoneInfo');
        if (!box) return;
        const bits = z ? [z.areas, z.eta ? __('التوصيل خلال :n دقيقة بعد التجهيز').replace(':n', z.eta) : '', z.min_order > 0 ? __('أقل طلب :amount').replace(':amount', money(z.min_order) + ' ' + CUR) : '', z.free_over && z.fee > 0 ? __('مجاني فوق :amount').replace(':amount', money(z.free_over) + ' ' + CUR) : ''].filter(Boolean) : [];
        box.textContent = bits.join(' · '); box.classList.toggle('hidden', !bits.length);
    }
    document.querySelectorAll('[name=fulfilment]').forEach(r => r.addEventListener('change', () => { syncFulfilment(); refresh(); }));
    // الدفع الإلكتروني: الزر يصير «الانتقال إلى الدفع» (TAS-2771)
    const sendLabel = () => document.querySelector('[name=payment]:checked')?.value === 'on_delivery' ? __('تأكيد الطلب') : __('الانتقال إلى الدفع');
    document.querySelectorAll('[name=payment]').forEach(r => r.addEventListener('change', () => { $('sendBtn').textContent = sendLabel(); }));
    $('sendBtn').textContent = sendLabel();
    $('c-zone')?.addEventListener('change', () => { zoneInfo(); refresh(); });
    document.querySelectorAll('[name=carrier_id]').forEach(r => r.addEventListener('change', () => { syncFulfilment(); refresh(); }));
    $('codeBtn')?.addEventListener('click', () => { promo = $('c-code').value.replace(/\s+/g, '').toUpperCase() || null; promo ? sessionStorage.setItem(PROMO, promo) : sessionStorage.removeItem(PROMO); refresh(); });
    $('c-code')?.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('codeBtn').click(); } });
    // الضيف: بياناته تُحفظ على جهازه للطلب القادم
    try { const me = JSON.parse(localStorage.getItem(ME) || '{}'); ['name', 'phone', 'zone_id'].forEach(k => { const el = document.querySelector(`#checkout [name=${k}]`); if (el && !el.value && me[k]) el.value = me[k]; }); } catch {}

    async function submit(e) {
        e.preventDefault();
        const form = e.target, btn = $('sendBtn');
        if (!form.reportValidity()) return;
        const body = Object.fromEntries(new FormData(form).entries());
        if (DIGITAL) body.fulfilment = 'digital';
        delete body.address_pick; delete body.split;
        if (!body.carrier_id) delete body.carrier_id; else delete body.zone_id;
        if (body.fulfilment === 'delivery') {
            const a = addrs.find(x => x.id === pick);
            if (!a) { $('err').textContent = __('أضف عنوان التوصيل.'); $('err').classList.remove('hidden'); $('addrBox').scrollIntoView({block: 'center', behavior: 'smooth'}); return; }
            if (LOGGED) body.address_id = a.id; else body.addr = Object.fromEntries(['label', 'short_address', 'region', 'city', 'district', 'street', 'building', 'additional_number', 'postal_code', 'details', 'lat', 'lng'].map(k => [k, a[k] ?? null]));
        }
        if (body.fulfilment === 'pickup' && pk) {
            body.pickup_branch_id = pk.branch.id;
            body.split = !pk.ok && !!document.querySelector('#pickupRow [name=split]')?.checked;
            if (!pk.ok && !body.split) { $('err').textContent = __('فرع الاستلام لا يغطي طلبك كله: اختر فرعًا آخر، أو وافق على تجهيز طلبك من أكثر من فرع.'); $('err').classList.remove('hidden'); $('pickupRow').scrollIntoView({block: 'center', behavior: 'smooth'}); return; }
        }
        body.items = Cart.items();
        if (GIFT && !$('giftBox').classList.contains('hidden')) body.gift = {name: $('g-name').value.trim(), phone: $('g-phone').value.trim() || null, message: $('g-msg').value.trim() || null, hide_price: $('g-hide').checked};
        if (APPLE && body.payment === 'card') body.brand = 'applepay';
        if (quote?.code?.ok) body.promo_code = promo;
        btn.disabled = true; btn.textContent = __('جارٍ الإرسال…'); $('err').classList.add('hidden');
        try {
            const res = await fetch({{ Illuminate\Support\Js::from(route('store.order', $store->slug, false)) }}, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf()}, body: JSON.stringify(body)});
            const data = await res.json().catch(() => ({}));
            if (res.status === 401 && data.login) { window.StoreLogin ? StoreLogin.open('', true) : location.href = data.login; return; }
            if (!res.ok) throw new Error(res.status === 429 ? __('طلبات كثيرة — انتظر دقيقة وحاول مرة أخرى.') : res.status === 419 ? __('انتهت الجلسة — حدّث الصفحة.') : Object.values(data.errors || {}).flat().join(' ') || data.message || __('تعذر إرسال الطلب.'));
            const prev = (() => { try { return JSON.parse(localStorage.getItem(ME) || '{}'); } catch { return {}; } })();
            localStorage.setItem(ME, JSON.stringify({name: body.name || '', phone: body.phone || '', zone_id: body.zone_id || '', addr: body.addr || prev.addr || null}));
            Cart.clear(); sessionStorage.removeItem(PROMO); sessionStorage.removeItem('store.applepay.' + @json($store->slug));
            location.href = data.url;
        } catch (err) {
            $('err').textContent = err.message || __('تعذر الاتصال — تحقق من الإنترنت.'); $('err').classList.remove('hidden');
            btn.disabled = false; btn.textContent = sendLabel();
        }
    }
    renderAddrs(); autoZone(); zoneInfo(); syncFulfilment(); refresh();
    return {submit, newAddr: () => AddrDlg.open(null, saved)};
})();
</script>
@endpush
