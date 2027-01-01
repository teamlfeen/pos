{{-- موقع التوصيل داخل تطبيق الموظف (TAS-3695): خريطة نقطة البيع نفسها (Google بمفتاح المنصة أو Leaflet) مع مناطق توصيل الفرع،
     والبحث بالحي أو المعلم، والعنوان من الموقع. «تأكيد الموقع» يرسل {lat,lng,address,zone} إلى قناة LfeenMap في التطبيق،
     و«موقعي» يطلبه التطبيق من الجهاز ثم يستدعي window.mapGo(lat, lng) --}}
<x-layouts.app :title="__('موقع التوصيل')">
    @vite('resources/js/menu-map.js')
    <div class="fixed inset-0 z-50 flex flex-col gap-2 bg-white p-3 dark:bg-slate-950">
        <form id="mpFind" class="flex gap-1.5" role="search">
            <label class="sr-only" for="mpQ">{{ __('ابحث عن حي أو شارع أو معلم') }}</label>
            <input id="mpQ" type="search" class="input min-w-0 flex-1" autocomplete="off" placeholder="{{ __('ابحث عن حي أو شارع أو معلم') }}">
            <button class="btn btn-ghost shrink-0 border border-slate-300 dark:border-slate-700">{{ __('بحث') }}</button>
            <button type="button" id="mpMe" class="btn btn-ghost shrink-0 border border-slate-300 dark:border-slate-700">{{ __('موقعي') }}</button>
        </form>
        <div id="mpBox" class="min-h-0 w-full flex-1 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700"></div>
        <div class="flex items-center gap-3">
            <p id="mpInfo" class="min-h-10 min-w-0 flex-1 text-sm text-slate-600 dark:text-slate-300" role="status">{{ __('انقر موقع العميل على الخريطة أو اسحب العلامة.') }}</p>
            <button type="button" id="mpOk" class="btn btn-primary shrink-0 px-6 py-3 text-base" disabled>{{ __('تأكيد الموقع') }}</button>
        </div>
    </div>
    @php $t = ['wait' => __('جارٍ جلب العنوان…'), 'noStreet' => __('لم يُعثر على اسم الشارع، اكتبه في العنوان.'), 'out' => __('الموقع خارج مناطق توصيل الفرع.'),
                'zone' => __('منطقة :z'), 'search' => __('جارٍ البحث…'), 'none' => __('لا نتائج. جرّب اسم الحي أو انقر الموقع على الخريطة.'), 'fail' => __('تعذّر البحث الآن. انقر الموقع على الخريطة.'), 'noMap' => __('تعذّر تحميل الخريطة. حدّث الصفحة وحاول مرة أخرى.')]; @endphp
    <script>
        (() => {
            const MAP = @json($map), START = @json($start), LANG = document.documentElement.lang || 'ar', NOMI = 'https://nominatim.openstreetmap.org';
            const T = @json($t);
            const $ = id => document.getElementById(id), esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
            const zoneOf = (lat, lng) => window.menuZone ? window.menuZone(MAP.shop, MAP.zones, lat, lng) : null;
            let ui = null, pin = null;
            async function reverse(lat, lng) {
                $('mpInfo').textContent = T.wait;
                const z = zoneOf(lat, lng), out = (MAP.zones || []).length && !z;
                let addr = '';
                try {
                    const a = (await (await fetch(`${NOMI}/reverse?format=jsonv2&addressdetails=1&zoom=18&accept-language=${LANG}&lat=${lat}&lon=${lng}`)).json()).address || {};
                    addr = [a.suburb || a.neighbourhood || a.quarter || a.city_district, a.road, a.house_number, a.city || a.town || a.village].filter(Boolean).join(LANG === 'ar' ? '، ' : ', ');
                } catch { /* بلا خدمة العناوين يبقى الموقع ويُكتب العنوان يدويًا */ }
                if (pin?.lat !== lat || pin?.lng !== lng) return;
                pin.addr = addr; pin.zone = z?.name || null;
                $('mpInfo').innerHTML = `<b class="block">${esc(addr || T.noStreet)}</b><span class="${out ? 'font-semibold text-slate-900 dark:text-white' : 'text-slate-500'}">${esc(out ? T.out : z ? T.zone.replace(':z', z.name) : '')}</span>`;
                $('mpOk').disabled = !!out;
            }
            const onPick = (lat, lng) => { pin = {lat: +lat.toFixed(6), lng: +lng.toFixed(6)}; $('mpOk').disabled = true; reverse(pin.lat, pin.lng); };
            window.mapGo = (lat, lng) => ui?.go(+lat, +lng);
            addEventListener('load', () => {
                if (!window.menuMap) { $('mpInfo').textContent = T.noMap; return; }
                ui = window.menuMap($('mpBox'), {shop: MAP.shop, zones: MAP.zones, start: START}, onPick);
                setTimeout(() => ui.resize(), 60);
                if (START) { pin = {lat: START[0], lng: START[1]}; reverse(START[0], START[1]); }
            });
            $('mpFind').addEventListener('submit', async e => {
                e.preventDefault(); const q = $('mpQ').value.trim(); if (!q || !ui) return;
                $('mpInfo').textContent = T.search;
                try {
                    const r = (await (await fetch(`${NOMI}/search?format=jsonv2&limit=1&countrycodes=sa&accept-language=${LANG}&q=${encodeURIComponent(q)}`)).json())[0];
                    r ? ui.go(+r.lat, +r.lon) : $('mpInfo').textContent = T.none;
                } catch { $('mpInfo').textContent = T.fail; }
            });
            // داخل التطبيق يحدد التطبيق موقع الجهاز (إذن الموقع للتطبيق لا للصفحة)، وفي المتصفح من المتصفح نفسه
            $('mpMe').addEventListener('click', () => window.LfeenMap ? LfeenMap.postMessage(JSON.stringify({me: true}))
                : navigator.geolocation?.getCurrentPosition(p => ui?.go(p.coords.latitude, p.coords.longitude), () => {}, {enableHighAccuracy: true, timeout: 10000}));
            $('mpOk').addEventListener('click', () => {
                if (!pin) return;
                const res = {lat: pin.lat, lng: pin.lng, address: pin.addr || null, zone: pin.zone || null};
                window.LfeenMap ? LfeenMap.postMessage(JSON.stringify(res)) : history.back();
            });
        })();
    </script>
</x-layouts.app>
