{{-- طلب صيانة منزلية (TAS-3953): الجهاز والخدمات والعدد (بخصم العدد)، ثم الموقع على الخريطة داخل مناطق الخدمة، ثم الموعد والبيانات،
     والسعر يُحسب من الخادم (‎/services/quote) قبل الإرسال، والإرسال يفتح أمر شغل ويحوّل إلى صفحة تتبعه --}}
@extends('store.layout')
@section('title', __('طلب صيانة').' — '.$store->title())

@section('content')
    @vite('resources/js/menu-map.js')
    @php
        $tz = config('app.display_timezone');
        $dayName = fn ($d) => \Carbon\Carbon::parse($d, $tz)->locale(app()->getLocale())->translatedFormat('l');
        $f = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    @endphp
    <nav class="mb-3 text-xs text-slate-500" aria-label="{{ __('مسار التنقل') }}"><a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a> / <span>{{ __('طلب صيانة') }}</span></nav>
    <h1 class="text-2xl font-bold">{{ __('طلب صيانة منزلية') }}</h1>
    <p class="mt-1 text-sm text-slate-500">{{ __('اختر الجهاز والخدمة والعدد، وحدد موقعك وموعدك، وترى السعر قبل الإرسال.') }}@if ($minVisit > 0) {{ __('أقل مبلغ للزيارة :min.', ['min' => $f($minVisit).' '.$cur]) }}@endif</p>

    <form id="hs" class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start" novalidate>
        <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
        <div class="min-w-0 space-y-4">
            {{-- 1. الأجهزة والخدمات --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="font-bold">1. {{ __('الأجهزة والخدمات') }}</h2>
                <p class="mb-3 text-sm text-slate-500">{{ __('بلا خدمة مختارة نضيف الخدمة الأساسية للجهاز.') }}</p>
                <div class="space-y-3">
                    @foreach ($catalog as $d)
                        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-dev="{{ $d['id'] }}">
                            <div class="flex items-center gap-3">
                                @if ($d['image'])<img src="{{ $d['image'] }}" alt="" class="size-12 shrink-0 rounded-lg object-cover">@endif
                                <label class="flex min-w-0 flex-1 items-center gap-2 font-semibold"><input type="checkbox" class="size-5" data-dev-on> {{ $d['name'] }}</label>
                                <div class="flex shrink-0 items-center gap-1" dir="ltr" aria-label="{{ __('عدد الوحدات') }}">
                                    <button type="button" class="grid size-9 place-items-center rounded-lg border border-slate-300 text-lg dark:border-slate-700" data-step="-1" aria-label="{{ __('أقل') }}">−</button>
                                    <input type="number" min="1" max="{{ \App\Services\HomeServices::MAX_UNITS }}" value="1" class="input !w-14 text-center tabular-nums" data-units aria-label="{{ __('عدد الوحدات') }}">
                                    <button type="button" class="grid size-9 place-items-center rounded-lg border border-slate-300 text-lg dark:border-slate-700" data-step="1" aria-label="{{ __('أكثر') }}">+</button>
                                </div>
                            </div>
                            <div class="mt-3 hidden grid gap-2 sm:grid-cols-2" data-svcs>
                                @foreach ($d['services'] as $s)
                                    <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-slate-200 p-2.5 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white">
                                        <input type="checkbox" value="{{ $s['id'] }}" class="mt-0.5 size-4" data-svc @checked($s['id'] === $d['base'])>
                                        <span class="min-w-0 flex-1">
                                            <span class="block font-semibold">{{ $s['name'] }}@if ($s['id'] === $d['base']) <span class="text-xs font-normal text-slate-500">· {{ __('الأساسية') }}</span>@endif</span>
                                            @if ($s['desc'])<span class="block text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($s['desc'], 90) }}</span>@endif
                                            @if ($s['warranty_months'])<span class="block text-xs text-slate-500">{{ __('ضمان :n شهر', ['n' => $s['warranty_months']]) }}</span>@endif
                                            @if ($tiers[$s['id']] ?? null)<span class="mt-1 inline-block rounded-full bg-slate-900 px-2 py-0.5 text-[11px] text-white dark:bg-white dark:text-slate-900">{{ $tiers[$s['id']] }}</span>@endif
                                        </span>
                                        <span class="shrink-0 font-semibold tabular-nums">{{ $f($s['price']) }} <x-sar class="text-[0.7em] opacity-70" /></span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                <label class="mt-3 block"><span class="label">{{ __('صف العطل أو الطلب (اختياري)') }}</span><textarea name="problem" rows="2" maxlength="2000" class="input" placeholder="{{ __('مثال: المكيف لا يبرد ويصدر صوتًا') }}"></textarea></label>
            </section>

            {{-- 2. الموقع --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="font-bold">2. {{ __('موقع الزيارة') }}</h2>
                <p class="mb-2 text-sm text-slate-500">{{ __('ابحث عن حيك أو انقر موقعك على الخريطة، أو اضغط «موقعي».') }}</p>
                <div class="mb-2">@include('partials.map-search')</div>
                <div id="hsMap" class="isolate h-72 overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800"></div>
                <p id="hsWhere" class="mt-2 text-sm text-slate-500" role="status">{{ __('لم تحدد موقعك بعد.') }}</p>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <label><span class="label">{{ __('المدينة') }}</span><input name="address[city]" class="input" maxlength="100"></label>
                    <label><span class="label">{{ __('الحي') }}</span><input name="address[district]" class="input" maxlength="100" required></label>
                    <label><span class="label">{{ __('الشارع') }}</span><input name="address[street]" class="input" maxlength="150"></label>
                    <label><span class="label">{{ __('رقم المبنى أو الشقة') }}</span><input name="address[building]" class="input" maxlength="40"></label>
                    <label class="sm:col-span-2"><span class="label">{{ __('علامة مميزة (اختياري)') }}</span><input name="address[notes]" class="input" maxlength="300"></label>
                </div>
            </section>

            {{-- 3. الموعد --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="font-bold">3. {{ __('موعد الزيارة') }}</h2>
                @if ($days)
                    <div class="mt-2 flex gap-2 overflow-x-auto pb-1" role="radiogroup" aria-label="{{ __('اليوم') }}">
                        @foreach ($days as $date => $slots)
                            <label class="relative shrink-0 cursor-pointer rounded-xl border border-slate-200 px-3 py-2 text-center text-sm has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900">
                                <input type="radio" name="date" value="{{ $date }}" class="sr-only" @checked($loop->first)>
                                <span class="block font-semibold">{{ $dayName($date) }}</span><span class="block text-xs tabular-nums opacity-80" dir="ltr">{{ \Carbon\Carbon::parse($date)->format('d/m') }}</span>
                            </label>
                        @endforeach
                    </div>
                    @foreach ($days as $date => $slots)
                        <div class="mt-3 flex flex-wrap gap-2" data-slots="{{ $date }}" @unless ($loop->first) hidden @endunless>
                            @foreach ($slots as $t => $left)
                                <label class="relative cursor-pointer rounded-lg border border-slate-200 px-3 py-1.5 text-sm tabular-nums has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900" dir="ltr">
                                    <input type="radio" name="time" value="{{ $t }}" data-day="{{ $date }}" class="sr-only"> {{ $t }}
                                </label>
                            @endforeach
                        </div>
                    @endforeach
                @else
                    <p class="mt-2 text-sm text-slate-500">{{ __('لا مواعيد متاحة في الأيام القادمة. تواصل معنا.') }}</p>
                @endif
            </section>

            {{-- 4. البيانات --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="font-bold">4. {{ __('بياناتك') }}</h2>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    <label><span class="label">{{ __('الاسم') }}</span><input name="name" class="input" required minlength="2" maxlength="120" autocomplete="name" value="{{ $customer?->name }}"></label>
                    <label><span class="label">{{ __('رقم الجوال') }}</span><input name="phone" class="input" required dir="ltr" inputmode="tel" autocomplete="tel" placeholder="05xxxxxxxx" value="{{ $customer?->phone }}"></label>
                </div>
            </section>
        </div>

        {{-- الملخص: السعر من الخادم --}}
        <aside class="rounded-2xl border border-slate-200 bg-white p-4 lg:sticky lg:top-4 dark:border-slate-800 dark:bg-slate-900" aria-live="polite">
            <h2 class="font-bold">{{ __('السعر') }}</h2>
            <div id="hsLines" class="mt-2 space-y-2 text-sm"><p class="text-slate-500">{{ __('اختر جهازًا لترى السعر.') }}</p></div>
            <dl class="mt-3 space-y-1 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                <div class="flex justify-between" id="hsDiscRow" hidden><dt>{{ __('خصم العدد') }}</dt><dd class="tabular-nums" id="hsDisc"></dd></div>
                <div class="flex justify-between" id="hsVisitRow" hidden><dt>{{ __('رسوم الزيارة') }} <span id="hsZone" class="text-slate-500"></span></dt><dd class="tabular-nums" id="hsVisit"></dd></div>
                <div class="flex justify-between" id="hsTopRow" hidden><dt>{{ __('تكملة أقل مبلغ للزيارة') }}</dt><dd class="tabular-nums" id="hsTop"></dd></div>
                <div class="flex justify-between text-base font-bold"><dt>{{ __('الإجمالي') }}</dt><dd class="tabular-nums"><span id="hsTotal">0</span> <x-sar class="text-[0.7em] opacity-70" /></dd></div>
                <p class="text-xs text-slate-500">{{ __('شامل الضريبة. قطع الغيار إن احتاجها الجهاز تُضاف بعد موافقتك.') }}</p>
            </dl>
            <p id="hsErr" class="mt-3 hidden text-sm font-semibold text-rose-600" role="alert"></p>
            <button id="hsSend" class="btn btn-primary mt-3 w-full !py-3 text-base disabled:cursor-not-allowed disabled:opacity-50" disabled>{{ __('إرسال الطلب') }}</button>
        </aside>
    </form>

    @php $T = ['none' => __('اختر جهازًا لترى السعر.'), 'out' => __('موقعك خارج منطقة الخدمة.'), 'where' => __('حدد موقعك على الخريطة لنعرف هل نصل إليك.'),
        'in' => __('داخل منطقة الخدمة'), 'zone' => __('منطقة :z'), 'sending' => __('جارٍ الإرسال…'), 'send' => __('إرسال الطلب'), 'fail' => __('تعذّر الإرسال. حاول مرة أخرى.'),
        'time' => __('اختر موعد الزيارة.'), 'units' => __('× :n')]; @endphp
    <script>
        (() => {
            const T = @json($T), MAP = @json($map), QUOTE = @json(route('store.services.quote', $store->slug)), SEND = @json(route('store.services.store', $store->slug));
            const form = document.getElementById('hs'), $ = (id) => document.getElementById(id), csrf = document.querySelector('meta[name=csrf-token]')?.content;
            const money = (v) => (Math.round(v * 100) / 100).toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 2});
            const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
            let pin = null, quote = null, timer = null;
            const devices = () => [...form.querySelectorAll('[data-dev]')].filter((d) => d.querySelector('[data-dev-on]').checked).map((d) => ({
                id: +d.dataset.dev, units: Math.max(1, +d.querySelector('[data-units]').value || 1), services: [...d.querySelectorAll('[data-svc]:checked')].map((c) => +c.value)}));
            async function price() {
                const devs = devices();
                if (!devs.length) { quote = null; $('hsLines').innerHTML = `<p class="text-slate-500">${T.none}</p>`; ['hsDiscRow', 'hsVisitRow', 'hsTopRow'].forEach((r) => $(r).hidden = true); $('hsTotal').textContent = '0'; state(); return; }
                const r = await fetch(QUOTE, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify({devices: devs, lat: pin?.[0], lng: pin?.[1]})});
                if (!r.ok) return;
                quote = await r.json();
                $('hsLines').innerHTML = quote.lines.filter((l) => l.kind === 'service').map((l) => `<div class="flex justify-between gap-2"><span class="min-w-0">${esc(l.name)} <span class="text-slate-500 tabular-nums">${T.units.replace(':n', l.quantity)}</span>${l.promotion ? `<span class="block text-xs text-slate-500">${esc(l.promotion)}</span>` : ''}</span><span class="shrink-0 tabular-nums">${l.discount > 0 ? `<s class="text-slate-400">${money(l.price * l.quantity)}</s> ` : ''}${money(l.total)}</span></div>`).join('');
                $('hsDiscRow').hidden = !(quote.discount > 0); $('hsDisc').textContent = '−' + money(quote.discount);
                $('hsVisitRow').hidden = !(quote.visit > 0); $('hsVisit').textContent = money(quote.visit); $('hsZone').textContent = quote.zone ? `(${quote.zone})` : '';
                $('hsTopRow').hidden = !(quote.topup > 0); $('hsTop').textContent = money(quote.topup);
                $('hsTotal').textContent = money(quote.total);
                $('hsWhere').textContent = !quote.located ? T.where : (quote.covered ? (quote.zone ? T.zone.replace(':z', quote.zone) : T.in) : T.out);
                $('hsWhere').classList.toggle('text-rose-600', quote.located && !quote.covered);
                state();
            }
            const later = () => { clearTimeout(timer); timer = setTimeout(price, 250); };
            function state() { $('hsSend').disabled = !quote || !quote.covered || !form.querySelector('[name=time]:checked'); }
            form.querySelectorAll('[data-dev]').forEach((d) => {
                const on = d.querySelector('[data-dev-on]'), units = d.querySelector('[data-units]');
                on.addEventListener('change', () => { d.querySelector('[data-svcs]').classList.toggle('hidden', !on.checked); later(); });
                d.querySelectorAll('[data-step]').forEach((b) => b.addEventListener('click', () => { units.value = Math.min(+units.max, Math.max(1, (+units.value || 1) + +b.dataset.step)); if (!on.checked) { on.checked = true; on.dispatchEvent(new Event('change')); } else later(); }));
                units.addEventListener('input', later);
                d.querySelectorAll('[data-svc]').forEach((c) => c.addEventListener('change', later));
            });
            form.querySelectorAll('[name=date]').forEach((r) => r.addEventListener('change', () => {
                form.querySelectorAll('[data-slots]').forEach((s) => s.hidden = s.dataset.slots !== r.value);
                form.querySelectorAll('[name=time]:checked').forEach((t) => t.checked = false); state();
            }));
            form.querySelectorAll('[name=time]').forEach((r) => r.addEventListener('change', state));
            // الخريطة: Google بمفتاح المنصة أو OpenStreetMap، ومناطق الخدمة مرسومة، والتحقق النهائي من الخادم
            const start = () => window.menuMap ? window.menuMap($('hsMap'), {shop: MAP.shop, zones: MAP.zones, search: document.querySelector('#hs [data-map-search]')}, (lat, lng) => { pin = [lat, lng]; later(); }) : setTimeout(start, 100);
            start();
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const err = $('hsErr'); err.classList.add('hidden');
                if (!form.querySelector('[name=time]:checked')) { err.textContent = T.time; err.classList.remove('hidden'); return; }
                const fd = new FormData(form), body = {devices: devices(), lat: pin?.[0], lng: pin?.[1], address: {}};
                for (const [k, v] of fd) { const m = k.match(/^address\[(\w+)\]$/); if (m) body.address[m[1]] = v; else body[k] = v; }
                $('hsSend').disabled = true; $('hsSend').textContent = T.sending;
                try {
                    const r = await fetch(SEND, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body)});
                    const j = await r.json().catch(() => ({}));
                    if (r.ok && j.track) { location.href = j.track; return; }
                    err.textContent = j.errors ? Object.values(j.errors).flat()[0] : (j.message || T.fail); err.classList.remove('hidden');
                } catch { err.textContent = T.fail; err.classList.remove('hidden'); }
                $('hsSend').textContent = T.send; state();
            });
        })();
    </script>
@endsection
