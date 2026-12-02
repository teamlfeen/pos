@extends('store.layout')
@php
    $logo = $est->logoUrl();
    $n = count($branches);
@endphp
@section('title', __('مواقع الفروع').' — '.$store->title())

@section('content')
    <nav class="mb-3 text-xs text-slate-500" aria-label="{{ __('مسار التنقل') }}"><a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a> / <span>{{ __('مواقع الفروع') }}</span></nav>
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ __('مواقع الفروع') }}</h1>
            <p class="mt-1 text-sm text-slate-500 tabular-nums">{{ app()->isLocale('en') ? $n.' '.($n === 1 ? 'branch' : 'branches') : ($n === 1 ? 'فرع واحد' : ($n === 2 ? 'فرعان' : $n.' '.($n <= 10 ? 'فروع' : 'فرعًا'))) }}</p>
        </div>
        @if (count($branches) > 1)
            <button type="button" class="btn btn-ghost gap-2 text-sm" data-nearest>
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2.5"/></svg>{{ __('الأقرب إليّ') }}
            </button>
        @endif
    </div>

    <div @class(['grid gap-4', 'lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]' => $mapsKey])>
        @if ($mapsKey)
            {{-- الخريطة: فوق القائمة على الجوال، وبجانبها على الشاشات الواسعة --}}
            {{-- التثبيت على الغلاف: Google تضع position: relative على حاوية الخريطة --}}
            {{-- الجوال (TAS-2803): الخريطة ثابتة تحت الرأس والقائمة تمر تحتها، فيبقى الفرع المحدد ظاهرًا على الخريطة --}}
            <div class="sticky top-[calc(4rem+var(--closed-h,0px))] z-10 -mx-4 bg-slate-50 px-4 pb-3 lg:top-[calc(6rem+var(--closed-h,0px))] lg:order-last lg:mx-0 lg:self-start lg:bg-transparent lg:p-0 dark:bg-slate-950 lg:dark:bg-transparent" data-map-wrap>
                <div id="branchMap" class="h-56 overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 sm:h-80 lg:h-[calc(100vh-8rem)] dark:border-slate-800 dark:bg-slate-900" role="region" aria-label="{{ __('خريطة الفروع') }}"></div>
            </div>
        @endif
        <ul @class(['space-y-3', 'grid gap-3 space-y-0 sm:grid-cols-2 xl:grid-cols-3' => ! $mapsKey]) data-branch-list>
            @foreach ($branches as $b)
                <li class="card cursor-pointer !p-4 transition @if ($mapsKey) max-lg:scroll-mt-[19rem] sm:max-lg:scroll-mt-[25rem] @endif lg:scroll-mt-24 hover:border-slate-400 aria-selected:border-slate-900 aria-selected:ring-1 aria-selected:ring-slate-900 dark:hover:border-slate-600 dark:aria-selected:border-white dark:aria-selected:ring-white" data-branch="{{ $b['id'] }}" aria-selected="false" tabindex="0">
                    <div class="flex items-start gap-3">
                        <span class="grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-full border border-slate-200 bg-white dark:border-slate-700">
                            @if ($logo)<img src="{{ $logo }}" alt="" class="h-full w-full object-contain p-1">@else<span class="text-sm font-bold text-slate-900">{{ mb_substr(trim($store->title()), 0, 1) }}</span>@endif
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-bold">{{ $b['name'] }}</h2>
                                @if ($b['store'])<span class="rounded-full bg-slate-900 px-2 py-0.5 text-[11px] font-semibold text-white dark:bg-white dark:text-slate-900">{{ __('الفرع الرئيسي للمتجر') }}</span>@endif
                            </div>
                            @if ($b['address'])<p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $b['address'] }}</p>@endif
                            @if ($b['phone'])<a href="tel:{{ $b['phone'] }}" class="mt-1 inline-block text-sm text-slate-500 underline-offset-4 hover:underline" dir="ltr">{{ $b['phone'] }}</a>@endif
                        </div>
                        {{-- المسافة ثم زر الاتجاهات تحتها في عمود الطرف (طلب حسن #133) --}}
                        <div class="flex shrink-0 flex-col items-end gap-2 self-stretch">
                            <span class="hidden text-xs font-semibold tabular-nums text-slate-500" data-distance></span>
                            @if ($b['map'])<a href="{{ $b['map'] }}" target="_blank" rel="noopener" class="btn btn-ghost mt-auto !px-3 !py-1.5 text-sm" data-directions>{{ __('الاتجاهات') }}</a>@endif
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
@endsection

@push('scripts')
@if ($mapsKey)
{{-- أزرار نمط الخريطة: تُضاف داخل الخريطة كعنصر تحكم، بألوان الوضعين --}}
<template id="mapTypes">
    <div class="m-2.5 flex rounded-xl bg-white p-0.5 text-xs font-semibold shadow-md ring-1 ring-black/5 dark:bg-slate-900 dark:ring-white/10" role="group" aria-label="{{ __('نمط الخريطة') }}" data-map-types>
        @foreach (['roadmap' => __('خريطة'), 'satellite' => __('قمر صناعي'), 'terrain' => __('تضاريس'), 'hybrid' => __('مختلط')] as $k => $label)
            <button type="button" class="rounded-lg px-2.5 py-1.5 text-slate-600 hover:text-slate-900 aria-pressed:bg-slate-900 aria-pressed:text-white dark:text-slate-300 dark:hover:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-map-type="{{ $k }}" aria-pressed="false">{{ $label }}</button>
        @endforeach
    </div>
</template>
@endif
<script>
(() => {
    const B = {{ Illuminate\Support\Js::from(collect($branches)->map(fn ($b) => ['id' => $b['id'], 'name' => $b['name'], 'address' => $b['address'], 'city' => $b['city'], 'map' => $b['map'], 'lat' => $b['lat'], 'lng' => $b['lng']])) }};
    const LOGO = @json($logo), INITIAL = @json(mb_substr(trim($store->title()), 0, 1)), BRAND = @json(filled($est->brand_name) ? $est->displayBrand() : null);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
    const items = id => document.querySelector(`[data-branch="${id}"]`);
    let map = null, markers = {}, me = null;

    function select(id, pan = true) {
        document.querySelectorAll('[data-branch]').forEach(li => li.setAttribute('aria-selected', +li.dataset.branch === id ? 'true' : 'false'));
        Object.entries(markers).forEach(([k, m]) => m.active(+k === id));
        const b = B.find(x => x.id === id);
        // من البطاقة: الخريطة تتحرك إلى الفرع وتنبض علامته
        if (map && pan && b?.lat != null) { map.panTo({lat: b.lat, lng: b.lng}); if (map.getZoom() < 14) map.setZoom(15); markers[id]?.pulse(); }
    }
    document.querySelectorAll('[data-branch]').forEach(li => {
        const go = e => { if (e.target.closest('a')) return; select(+li.dataset.branch); };
        li.addEventListener('click', go); li.addEventListener('keydown', e => (e.key === 'Enter' || e.key === ' ') && (e.preventDefault(), go(e)));
    });

    // الأقرب إليّ: المسافة لكل فرع له موقع في بطاقته وعلامته على الخريطة، وترتيب القائمة بها (#121)
    const km = (a, b) => { const r = x => x * Math.PI / 180, d = Math.sin(r(b.lat - a.lat) / 2) ** 2 + Math.cos(r(a.lat)) * Math.cos(r(b.lat)) * Math.sin(r(b.lng - a.lng) / 2) ** 2; return 12742 * Math.asin(Math.sqrt(d)); };
    const dist = d => d < 1 ? Math.round(d * 1000) + ' ' + __('م') : d.toFixed(d < 10 ? 1 : 0) + ' ' + __('كم');
    let meMarker = null;
    function placed(selectFirst) {
        if (!me) return;
        const list = document.querySelector('[data-branch-list]');
        B.filter(b => b.lat != null).map(b => ({b, d: km(me, b)})).sort((x, y) => x.d - y.d).reverse().forEach(({b, d}) => {
            const li = items(b.id), el = li.querySelector('[data-distance]');
            el.textContent = dist(d); el.classList.remove('hidden');
            markers[b.id]?.km(dist(d));
            list.prepend(li);
        });
        if (selectFirst) { const first = list.querySelector('[data-branch]'); if (first) select(+first.dataset.branch); }
        if (map && !meMarker) meMarker = new google.maps.Marker({map, position: me, title: __('موقعي'), icon: {path: google.maps.SymbolPath.CIRCLE, scale: 7, fillColor: '#2563eb', fillOpacity: 1, strokeColor: '#fff', strokeWeight: 2}});
    }
    function locate(btn, selectFirst) {
        if (!navigator.geolocation) return btn && Cart.toast(__('المتصفح لا يدعم تحديد الموقع'));
        if (btn) btn.disabled = true;
        navigator.geolocation.getCurrentPosition(p => {
            if (btn) btn.disabled = false;
            me = {lat: p.coords.latitude, lng: p.coords.longitude}; placed(selectFirst);
        }, () => { if (btn) { btn.disabled = false; Cart.toast(__('تعذّر تحديد موقعك — اسمح للمتصفح بالوصول إلى الموقع')); } }, {enableHighAccuracy: true, timeout: 10000, maximumAge: 300000});
    }
    document.querySelector('[data-nearest]')?.addEventListener('click', e => locate(e.currentTarget, true));
    // المسافة تظهر من أول فتح: الموقع بلا سؤال إن سمح به العميل من قبل، وإلا يسأله المتصفح مرة
    if (B.some(b => b.lat != null || b.address)) {
        navigator.permissions?.query({name: 'geolocation'}).then(st => st.state !== 'denied' && locate(null, false)).catch(() => locate(null, false)) ?? locate(null, false);
    }

    @if ($mapsKey)
    // خريطة Google: علامة لكل فرع بشعار المنشأة واسم الفرع، والنقر عليها يحدد بطاقته
    const DARK = [{elementType: 'geometry', stylers: [{color: '#1f2937'}]}, {elementType: 'labels.text.fill', stylers: [{color: '#cbd5e1'}]}, {elementType: 'labels.text.stroke', stylers: [{color: '#0f172a'}]},
        {featureType: 'road', elementType: 'geometry', stylers: [{color: '#334155'}]}, {featureType: 'water', elementType: 'geometry', stylers: [{color: '#0f172a'}]}, {featureType: 'poi', stylers: [{visibility: 'off'}]}];
    window.initBranchMap = async () => {
        class Pin extends google.maps.OverlayView {
            constructor(b) {
                super(); this.b = b; this.el = document.createElement('button'); this.el.type = 'button';
                this.el.className = 'branch-pin'; this.el.setAttribute('aria-label', b.name);
                // الشعار، ثم العلامة التجارية (إن وُجدت) واسم الفرع، ثم المسافة حين يُعرف موقع العميل (#121)
                this.el.innerHTML = `<span class="branch-pin__logo">${LOGO ? `<img src="${esc(LOGO)}" alt="">` : esc(INITIAL)}</span><span class="branch-pin__name">${BRAND ? `<b>${esc(BRAND)}</b> ` : ''}${esc(b.name)}</span><span class="branch-pin__km" hidden></span>`;
                // من العلامة: تُحدد البطاقة وتُمرر إلى مكانها (تحت الخريطة الثابتة في الجوال)
                this.el.addEventListener('click', e => { e.stopPropagation(); select(b.id, false); items(b.id).scrollIntoView({behavior: 'smooth', block: innerWidth < 1024 ? 'start' : 'center'}); items(b.id).focus({preventScroll: true}); });
            }
            onAdd() { this.getPanes().overlayMouseTarget.appendChild(this.el); }
            draw() { const p = this.getProjection().fromLatLngToDivPixel(new google.maps.LatLng(this.b.lat, this.b.lng)); if (p) { this.el.style.left = p.x + 'px'; this.el.style.top = p.y + 'px'; } }
            onRemove() { this.el.remove(); }
            km(text) { const el = this.el.querySelector('.branch-pin__km'); el.textContent = text; el.hidden = false; }
            active(on) { this.el.classList.toggle('is-active', on); this.el.style.zIndex = on ? 10 : ''; this.el.setAttribute('aria-pressed', on ? 'true' : 'false'); }
            pulse() { this.el.classList.remove('is-pulse'); void this.el.offsetWidth; this.el.classList.add('is-pulse'); }
        }
        const dark = document.documentElement.classList.contains('dark');
        // نمط الخريطة (TAS-2803): خريطة، وقمر صناعي، وتضاريس، ومختلط، ويُحفظ اختيار العميل
        const TYPES = ['roadmap', 'satellite', 'terrain', 'hybrid'];
        let type = TYPES.includes(localStorage.getItem('store.mapType')) ? localStorage.getItem('store.mapType') : 'roadmap';
        map = new google.maps.Map(document.getElementById('branchMap'), {center: {lat: 24.7136, lng: 46.6753}, zoom: 6, mapTypeId: type, styles: dark ? DARK : null, mapTypeControl: false, streetViewControl: false, fullscreenControl: true, clickableIcons: false});
        const types = document.getElementById('mapTypes').content.firstElementChild.cloneNode(true);
        const mark = () => types.querySelectorAll('[data-map-type]').forEach(b => b.setAttribute('aria-pressed', b.dataset.mapType === type ? 'true' : 'false'));
        types.addEventListener('click', e => {
            const b = e.target.closest('[data-map-type]'); if (!b) return;
            type = b.dataset.mapType; map.setMapTypeId(type); localStorage.setItem('store.mapType', type); mark();
        });
        mark(); map.controls[google.maps.ControlPosition.TOP_LEFT].push(types);
        // الفرع بلا إحداثيات: يُبحث عن عنوانه (للعرض فقط)
        const geocoder = new google.maps.Geocoder();
        await Promise.all(B.filter(b => b.lat == null && b.address).map(b => geocoder.geocode({address: b.address + '، ' + (b.city || '') + '، السعودية'}).then(r => { const l = r.results[0]?.geometry.location; if (l) { b.lat = l.lat(); b.lng = l.lng(); } }).catch(() => {})));
        const bounds = new google.maps.LatLngBounds();
        B.filter(b => b.lat != null).forEach(b => { const m = new Pin(b); m.setMap(map); markers[b.id] = m; bounds.extend({lat: b.lat, lng: b.lng}); });
        const n = Object.keys(markers).length;
        if (n > 1) map.fitBounds(bounds, {top: 70, bottom: 30, left: 110, right: 110}); else if (n === 1) { map.setCenter(bounds.getCenter()); map.setZoom(15); }
        if (n) select(B.find(b => markers[b.id]).id, false);
        placed(false);
    };
    const s = document.createElement('script');
    s.src = 'https://maps.googleapis.com/maps/api/js?' + new URLSearchParams({key: @json($mapsKey), callback: 'initBranchMap', language: LANG, region: 'SA', loading: 'async'});
    s.async = true; document.head.appendChild(s);
    @endif
})();
</script>
<style>
    .branch-pin { position: absolute; transform: translate(-50%, -100%); display: flex; align-items: center; gap: .375rem; padding: .25rem .625rem .25rem .25rem; border-radius: 9999px; background: #fff; color: #0f172a; font: 600 12px/1.2 inherit; white-space: nowrap; box-shadow: 0 2px 10px rgb(0 0 0 / .22); border: 0; cursor: pointer; }
    [dir=rtl] .branch-pin { padding: .25rem .25rem .25rem .625rem; }
    .branch-pin::after { content: ''; position: absolute; inset-inline-start: 50%; bottom: -6px; width: 10px; height: 10px; background: inherit; transform: translateX(-50%) rotate(45deg); }
    [dir=rtl] .branch-pin::after { transform: translateX(50%) rotate(45deg); }
    .branch-pin__logo { display: grid; place-items: center; width: 28px; height: 28px; border-radius: 9999px; overflow: hidden; background: #fff; color: #0f172a; font-size: 13px; }
    .branch-pin__logo img { width: 100%; height: 100%; object-fit: contain; padding: 2px; }
    .branch-pin__name b { font-weight: 800; }
    .branch-pin__km { font-weight: 500; opacity: .7; font-variant-numeric: tabular-nums; }
    .branch-pin__km::before { content: '· '; }
    .branch-pin.is-active { background: #0f172a; color: #fff; }
    .branch-pin.is-pulse { animation: branch-pin-pulse .9s ease-out 2; }
    @keyframes branch-pin-pulse { 0% { box-shadow: 0 0 0 0 rgb(15 23 42 / .55); } 100% { box-shadow: 0 0 0 16px rgb(15 23 42 / 0); } }
    .dark .branch-pin.is-pulse { animation-name: branch-pin-pulse-dark; }
    @keyframes branch-pin-pulse-dark { 0% { box-shadow: 0 0 0 0 rgb(255 255 255 / .6); } 100% { box-shadow: 0 0 0 16px rgb(255 255 255 / 0); } }
    @media (prefers-reduced-motion: reduce) { .branch-pin.is-pulse { animation: none; } }
    .dark .branch-pin.is-active { background: #fff; color: #0f172a; }
</style>
@endpush
