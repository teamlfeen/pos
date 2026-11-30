@extends('store.layout')
@php
    $f = fn ($v) => number_format((float) $v, 2);
    $minFee = $zones->min(fn ($z) => (float) $z->fee);
    $deliveryFrom = $zones->isEmpty() ? '' : ($minFee > 0 ? ($zones->max(fn ($z) => (float) $z->fee) > $minFee ? 'من '.$f($minFee).' ⃁' : $f($minFee).' ⃁') : 'مجاني لبعض المناطق');
@endphp
@section('title', 'إتمام الطلب — '.$store->title())

@section('content')
    <h1 class="mb-5 text-2xl font-bold">إتمام الطلب</h1>
    @if (! $store->is_active)
        <div class="card text-center"><div class="text-lg font-bold">المتجر لا يستقبل طلبات الآن</div></div>
    @else
    <form id="checkout" class="grid gap-6 lg:grid-cols-3" onsubmit="CO.submit(event)" novalidate>
        <div class="space-y-5 lg:col-span-2">
            <section class="card" data-step="customer">
                <h2 class="mb-3 flex items-center gap-2 text-lg font-bold"><span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-600 text-sm text-on-brand">1</span> بيانات العميل</h2>
                @if ($customer)
                    <div class="flex flex-wrap items-center justify-between gap-2 text-sm" data-customer>
                        <div><div class="font-bold">{{ $customer->name }}</div><div class="text-slate-500" dir="ltr">{{ $customer->phone }}</div></div>
                        <button type="button" class="text-xs text-slate-500 underline" onclick="document.getElementById('logoutForm').submit()">لست أنت؟ تسجيل الخروج</button>
                    </div>
                @else
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="c-name">الاسم</label><input id="c-name" name="name" class="input" required minlength="2" maxlength="120" autocomplete="name"></div>
                        <div><label class="label" for="c-phone">الجوال</label><input id="c-phone" name="phone" class="input" required inputmode="tel" dir="ltr" placeholder="05xxxxxxxx" autocomplete="tel"></div>
                    </div>
                    @if ($loginOn)<p class="mt-2 text-xs text-slate-500">لديك حساب؟ <a class="underline" href="{{ \App\Support\StoreDomain::route('store.login', [$store->slug, 'next' => 'checkout']) }}">سجّل الدخول برقم جوالك</a> لمتابعة طلباتك.</p>@endif
                @endif
            </section>

            <section class="card" data-step="fulfilment">
                <h2 class="mb-3 flex items-center gap-2 text-lg font-bold"><span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-600 text-sm text-on-brand">2</span> الاستلام أو التوصيل</h2>
                <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="طريقة الاستلام">
                    @if ($store->pickup)<label class="ff flex cursor-pointer flex-col rounded-xl border p-3 text-sm"><input type="radio" name="fulfilment" value="pickup" class="sr-only" @checked($store->pickup && ! $last)><b>استلام من الفرع</b><span class="text-xs text-slate-500">من الفرع الذي تختاره · خلال {{ $store->prep_minutes }} دقيقة تقريبًا</span></label>@endif
                    @if ($store->delivery)<label class="ff flex cursor-pointer flex-col rounded-xl border p-3 text-sm"><input type="radio" name="fulfilment" value="delivery" class="sr-only" @checked(! $store->pickup || $last)><b>توصيل</b><span class="text-xs text-slate-500">{{ ! $ownDelivery ? 'بشركة شحن' : ($zones->isNotEmpty() ? $deliveryFrom : ((float) $store->delivery_fee ? $f($store->delivery_fee).' ⃁' : 'مجاني')) }}</span></label>@endif
                </div>
                @if ($store->pickup)<div id="pickBox" class="mt-3 hidden">@include('store.pickup-row', ['id' => 'pickupRow', 'split' => true])</div>@endif
                @if ($carriers->isNotEmpty())
                <div id="shipBox" class="mt-3 hidden"><div class="label">طريقة التوصيل</div>
                    <div class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="طريقة التوصيل">
                        @if ($ownDelivery)<label class="ff flex cursor-pointer flex-col rounded-xl border p-3 text-sm"><input type="radio" name="carrier_id" value="" class="sr-only" @checked(! $last?->shipping_carrier_id)><b>مندوب المتجر</b><span class="text-xs text-slate-500" data-fee="">{{ $zones->isNotEmpty() ? $deliveryFrom : ((float) $store->delivery_fee ? $f($store->delivery_fee).' ⃁' : 'مجاني') }}</span></label>@endif
                        @foreach ($carriers as $c)
                            <label class="ff flex cursor-pointer flex-col rounded-xl border p-3 text-sm"><input type="radio" name="carrier_id" value="{{ $c->id }}" class="sr-only" @checked($last?->shipping_carrier_id === $c->id || (! $ownDelivery && $loop->first && ! $last?->shipping_carrier_id))><b>{{ $c->displayName() }}</b><span class="text-xs text-slate-500"><span data-fee="{{ $c->id }}">{{ (float) $c->base_fee ? $f($c->base_fee).' ⃁' : 'مجاني' }}</span>@if ($c->eta) · {{ $c->eta }}@endif</span></label>
                        @endforeach
                    </div>
                    <div id="cityBox" class="mt-3 hidden"><label class="label" for="c-city">المدينة</label><input id="c-city" name="city" class="input" maxlength="80" autocomplete="address-level2" value="{{ $last?->city }}" placeholder="مثال: جدة"></div>
                </div>
                @endif
                @if ($zones->isNotEmpty() && $ownDelivery)
                <div id="zoneBox" class="mt-3 hidden"><label class="label" for="c-zone">منطقة التوصيل</label>
                    <select id="c-zone" name="zone_id" class="input"><option value="">اختر منطقتك</option>@foreach ($zones as $z)<option value="{{ $z->id }}" @selected($last?->zone_id === $z->id)>{{ $z->name }} — {{ (float) $z->fee ? $f($z->fee).' ⃁' : 'مجاني' }}@if ($z->eta_minutes) · {{ $z->eta_minutes }} د@endif</option>@endforeach</select>
                    <div id="zoneInfo" class="mt-1 hidden text-xs text-slate-500"></div>
                </div>
                @endif
                <div id="addrBox" class="mt-3 hidden"><label class="label" for="c-addr">عنوان التوصيل</label><textarea id="c-addr" name="address" rows="2" class="input" maxlength="500" placeholder="الحي، الشارع، رقم المبنى، أقرب معلم — أو الصق رابط موقعك">{{ $last?->address }}</textarea>
                    <input type="hidden" name="lat" id="c-lat" value="{{ $last?->lat }}"><input type="hidden" name="lng" id="c-lng" value="{{ $last?->lng }}">
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <button type="button" id="locBtn" class="btn btn-ghost text-sm" onclick="CO.locate()"><x-pin /> <span id="locTxt">استخدم موقعي</span></button>
                        <span id="locInfo" class="text-xs text-slate-500">يساعد المندوب على الوصول إليك بدقة.</span>
                        <button type="button" id="locClear" class="hidden text-xs text-slate-500 underline" onclick="CO.clearLoc()">إلغاء الموقع</button>
                    </div>
                </div>
                <div class="mt-3"><label class="label" for="c-notes">ملاحظات (اختياري)</label><input id="c-notes" name="notes" class="input" maxlength="500" placeholder="مثال: تغليف هدية"></div>
            </section>

            <section class="card" data-step="payment">
                <h2 class="mb-3 flex items-center gap-2 text-lg font-bold"><span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-600 text-sm text-on-brand">3</span> الدفع</h2>
                <label class="ff flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm"><input type="radio" name="payment" value="on_delivery" class="sr-only" checked><span><b>الدفع عند الاستلام</b><span class="block text-xs text-slate-500">نقدًا أو بالشبكة (مدى والبطاقات) عند الاستلام</span></span></label>
            </section>
        </div>

        <aside class="h-fit rounded-2xl border border-slate-200 bg-white p-5 lg:sticky lg:top-32 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-lg font-bold">طلبك</h2>
            <div id="lines" class="mt-3 max-h-72 divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800"></div>
            <div id="noLines" class="hidden py-4 text-center text-sm text-slate-500">السلة فارغة. <a class="underline" href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}">تسوّق الآن</a></div>
            @if ($hasCodes)
                <div class="mt-3"><label class="label" for="c-code">كود الخصم</label>
                    <div class="flex gap-2"><input id="c-code" class="input font-mono uppercase tracking-wider" dir="ltr" maxlength="40" autocomplete="off" placeholder="WINTER25"><button type="button" id="codeBtn" class="btn btn-ghost shrink-0">تطبيق</button></div>
                    <p id="codeMsg" class="mt-1 hidden text-xs" role="status" aria-live="polite"></p>
                </div>
            @endif
            <dl class="mt-4 space-y-1.5 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                <div class="flex justify-between"><dt class="text-slate-500">المنتجات</dt><dd id="tSub" class="tabular-nums">0.00</dd></div>
                <div id="tSaveRow" class="hidden justify-between text-emerald-700 dark:text-emerald-400"><dt>وفّرت بالعروض</dt><dd id="tSave" class="tabular-nums"></dd></div>
                <div id="tDelRow" class="hidden justify-between"><dt class="text-slate-500">التوصيل</dt><dd id="tDel" class="tabular-nums"></dd></div>
                <div class="flex justify-between text-lg font-bold"><dt>الإجمالي</dt><dd><span id="tTotal" class="tabular-nums">0.00</span> <span class="text-xs font-normal text-slate-500">⃁ شامل الضريبة</span></dd></div>
                <div id="tHint" class="hidden text-xs text-slate-500"></div>
            </dl>
            <input name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
            <label class="mt-4 flex items-start gap-2 text-xs"><input type="checkbox" name="consent" value="1" class="mt-0.5" required> <span>أوافق على أن يستخدم {{ $store->title() }} اسمي وجوالي وعنواني لتنفيذ الطلب والتواصل بشأنه فقط. <a class="underline" href="{{ route('privacy') }}" target="_blank">سياسة الخصوصية</a></span></label>
            <div id="err" class="mt-3 hidden rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" role="alert"></div>
            <button id="sendBtn" class="btn btn-primary mt-4 w-full !py-3 text-base">تأكيد الطلب</button>
        </aside>
    </form>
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
    const products = {{ Illuminate\Support\Js::from(collect($products)->map(fn ($p) => \Illuminate\Support\Arr::only($p, ['id', 'name', 'group', 'variant', 'thumb', 'price', 'stock']))) }};
    const ZONES = {{ Illuminate\Support\Js::from($zones->map->payload()->values()) }};
    const PROMO = 'store.promo.' + @json($store->slug), ME = 'store.me';
    const $ = id => document.getElementById(id), money = v => (+v).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
    const csrf = () => document.querySelector('meta[name=csrf-token]').content;
    let quote = null, timer = null, promo = sessionStorage.getItem(PROMO) || null, pk = null;
    const pickup = $('pickupRow') ? Pickup.bind($('pickupRow'), {list: [], need: {}, hint: 'التوفر لكل منتجات سلتك بكمياتها'}) : null;
    if ($('c-code') && promo) $('c-code').value = promo;
    const cart = () => Cart.read();
    const fulfilment = () => document.querySelector('[name=fulfilment]:checked')?.value || 'pickup';
    const carrier = () => fulfilment() === 'delivery' ? (document.querySelector('[name=carrier_id]:checked')?.value || '') : '';

    function render() {
        const c = cart(), ids = Object.keys(c).filter(id => products.some(p => p.id === +id));
        $('lines').innerHTML = ids.map(id => {
            const p = products.find(x => x.id === +id), l = quote?.lines.find(x => x.product_id === +id);
            return `<div class="flex items-center gap-2 py-2 text-sm">${p.thumb ? `<img src="${esc(p.thumb)}" alt="" class="h-10 w-10 shrink-0 rounded-lg bg-white object-contain ring-1 ring-slate-200 dark:ring-slate-700">` : ''}<div class="min-w-0 flex-1"><div class="truncate font-medium">${esc(p.group || p.name)}</div><div class="text-xs text-slate-500 tabular-nums">${p.variant ? esc(p.variant) + ' · ' : ''}× ${c[id]}</div>${l?.promo ? `<div class="text-xs text-emerald-700 dark:text-emerald-400">${esc(l.promo)}</div>` : ''}</div><div class="font-semibold tabular-nums">${money(l ? l.total : p.price * c[id])}</div></div>`;
        }).join('');
        $('noLines').classList.toggle('hidden', ids.length > 0);
        const local = ids.reduce((s, id) => s + products.find(p => p.id === +id).price * c[id], 0);
        const sub = quote ? quote.subtotal : local, total = quote ? quote.total : local, save = quote ? quote.lines.reduce((s, l) => s + (+l.saving || 0), 0) : 0;
        $('tSub').textContent = money(sub + save); $('tTotal').textContent = money(total);
        $('tSave').textContent = '−' + money(save); $('tSaveRow').classList.toggle('hidden', !(save > 0)); $('tSaveRow').classList.toggle('flex', save > 0);
        const del = fulfilment() === 'delivery', needZone = del && !!quote?.zone_required;
        // فرع الاستلام وتغطيته لأصناف السلة المخزنية
        if (pickup) {
            $('pickBox').classList.toggle('hidden', del || !quote?.pickup?.length);
            if (quote) pk = pickup.update({list: quote.pickup || [], need: Object.fromEntries(ids.filter(id => products.find(p => p.id === +id).stock !== null).map(id => [id, c[id]]))});
        }
        $('tDelRow').classList.toggle('hidden', !del); $('tDelRow').classList.toggle('flex', del);
        $('tDel').textContent = needZone ? 'اختر المنطقة' : quote && quote.delivery > 0 ? money(quote.delivery) : 'مجاني';
        (quote?.carriers || []).forEach(c => { const el = document.querySelector(`[data-fee="${c.id}"]`); if (el) el.textContent = c.fee > 0 ? money(c.fee) + ' ⃁' : 'مجاني'; });
        const hints = [];
        if (quote && quote.min_order > sub) hints.push(`أقل طلب ${money(quote.min_order)} ⃁ — أضف ${money(quote.min_order - sub)}`);
        if (del && quote?.free_over && quote.delivery > 0) hints.push(`أضف ${money(quote.free_over - sub)} والتوصيل مجاني`);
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
                body: JSON.stringify({fulfilment: fulfilment(), zone_id: $('c-zone')?.value || null, carrier_id: carrier() || null, promo_code: promo, items: Object.entries(c).map(([id, q]) => ({product_id: +id, quantity: q}))})}).catch(() => null);
            if (res?.ok) { quote = await res.json(); render(); }
        }, 200);
    }
    function syncFulfilment() {
        const del = fulfilment() === 'delivery';
        $('addrBox').classList.toggle('hidden', !del); $('c-addr').required = del && !$('c-lat')?.value;
        const ship = !!carrier();
        if ($('shipBox')) { $('shipBox').classList.toggle('hidden', !del); $('cityBox').classList.toggle('hidden', !ship); $('c-city').required = ship; }
        if ($('zoneBox')) { $('zoneBox').classList.toggle('hidden', !del || ship); $('c-zone').required = del && !ship; }
        $('locInfo') && !$('c-lat')?.value && ($('locInfo').textContent = ship ? 'اكتب العنوان كاملًا لشركة الشحن.' : 'يساعد المندوب على الوصول إليك بدقة.');
    }
    function zoneInfo() {
        const z = ZONES.find(x => x.id === +$('c-zone')?.value), box = $('zoneInfo');
        if (!box) return;
        const bits = z ? [z.areas, z.eta ? `التوصيل خلال ${z.eta} دقيقة بعد التجهيز` : '', z.min_order > 0 ? `أقل طلب ${money(z.min_order)} ⃁` : '', z.free_over && z.fee > 0 ? `مجاني فوق ${money(z.free_over)} ⃁` : ''].filter(Boolean) : [];
        box.textContent = bits.join(' · '); box.classList.toggle('hidden', !bits.length);
    }
    document.querySelectorAll('[name=fulfilment]').forEach(r => r.addEventListener('change', () => { syncFulfilment(); refresh(); }));
    $('c-zone')?.addEventListener('change', () => { zoneInfo(); refresh(); });
    document.querySelectorAll('[name=carrier_id]').forEach(r => r.addEventListener('change', () => { syncFulfilment(); refresh(); }));
    $('codeBtn')?.addEventListener('click', () => { promo = $('c-code').value.replace(/\s+/g, '').toUpperCase() || null; promo ? sessionStorage.setItem(PROMO, promo) : sessionStorage.removeItem(PROMO); refresh(); });
    $('c-code')?.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('codeBtn').click(); } });
    // الضيف: بياناته تُحفظ على جهازه للطلب القادم
    try { const me = JSON.parse(localStorage.getItem(ME) || '{}'); ['name', 'phone', 'address', 'zone_id', 'lat', 'lng', 'city'].forEach(k => { const el = document.querySelector(`#checkout [name=${k}]`); if (el && !el.value && me[k]) el.value = me[k]; }); } catch {}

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

    async function submit(e) {
        e.preventDefault();
        const form = e.target, btn = $('sendBtn');
        if (!form.reportValidity()) return;
        const body = Object.fromEntries(new FormData(form).entries());
        if (body.fulfilment !== 'delivery' || !body.lat) { delete body.lat; delete body.lng; }
        if (!body.carrier_id) { delete body.carrier_id; delete body.city; } else delete body.zone_id;
        delete body.split;
        if (body.fulfilment === 'pickup' && pk) {
            body.pickup_branch_id = pk.branch.id;
            body.split = !pk.ok && !!document.querySelector('#pickupRow [name=split]')?.checked;
            if (!pk.ok && !body.split) { $('err').textContent = 'فرع الاستلام لا يغطي طلبك كله: اختر فرعًا آخر، أو وافق على تجهيز طلبك من أكثر من فرع.'; $('err').classList.remove('hidden'); $('pickupRow').scrollIntoView({block: 'center', behavior: 'smooth'}); return; }
        }
        body.items = Object.entries(cart()).map(([id, q]) => ({product_id: +id, quantity: q}));
        if (quote?.code?.ok) body.promo_code = promo;
        btn.disabled = true; btn.textContent = 'جارٍ الإرسال…'; $('err').classList.add('hidden');
        try {
            const res = await fetch({{ Illuminate\Support\Js::from(route('store.order', $store->slug, false)) }}, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf()}, body: JSON.stringify(body)});
            const data = await res.json().catch(() => ({}));
            if (res.status === 401 && data.login) { location.href = data.login; return; }
            if (!res.ok) throw new Error(res.status === 429 ? 'طلبات كثيرة — انتظر دقيقة وحاول مرة أخرى.' : res.status === 419 ? 'انتهت الجلسة — حدّث الصفحة.' : Object.values(data.errors || {}).flat().join(' ') || data.message || 'تعذر إرسال الطلب.');
            localStorage.setItem(ME, JSON.stringify({name: body.name || '', phone: body.phone || '', address: body.address || '', zone_id: body.zone_id || '', lat: body.lat || '', lng: body.lng || '', city: body.city || ''}));
            Cart.clear(); sessionStorage.removeItem(PROMO);
            location.href = data.url;
        } catch (err) {
            $('err').textContent = err.message || 'تعذر الاتصال — تحقق من الإنترنت.'; $('err').classList.remove('hidden');
            btn.disabled = false; btn.textContent = 'تأكيد الطلب';
        }
    }
    showLoc(); zoneInfo(); syncFulfilment(); refresh();
    return {submit, locate, clearLoc};
})();
</script>
@endpush
