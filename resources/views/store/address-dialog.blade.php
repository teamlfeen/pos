{{--
    نافذة العنوان (TAS-2772): خريطة Google بدبوس في المنتصف وبحث يقبل العنوان الوطني المختصر و«موقعي الحالي»،
    وحقول العنوان الوطني تُعبّأ من الخريطة مع إمكان تعديلها. العميل المسجّل يُحفظ عنوانه في دفتره،
    والضيف يعود العنوان إلى صفحة الإتمام فقط. الاستخدام: AddrDlg.open(address|null, (address, addresses) => …)
--}}
@php
    $adR = fn ($name, $params = []) => route($name, [$store->slug, ...$params], false);
@endphp
{{-- سفاري iOS 26 يطفو شريطه السفلي فوق الصفحة و100dvh يشمل ما تحته: على الجوال النافذة من الأعلى وبارتفاع svh مع مسافة للشريط، فيبقى زر الحفظ ظاهرًا --}}
<dialog id="addrDlg" aria-labelledby="addrTitle" class="mx-auto mt-3 mb-auto max-h-[calc(100svh-6rem)] sm:m-auto sm:max-h-[calc(100dvh-1.5rem)] w-[min(44rem,calc(100%-1.5rem))] overflow-hidden rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100">
    <form class="flex max-h-[calc(100svh-6rem)] flex-col sm:max-h-[calc(100dvh-1.5rem)]" novalidate>
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <h2 id="addrTitle" class="text-lg font-bold">{{ __('إضافة عنوان جديد') }}</h2>
            <button type="button" class="icon-btn text-xl" data-ad-close aria-label="{{ __('إغلاق') }}">×</button>
        </div>
        <div class="flex-1 space-y-4 overflow-y-auto p-5">
            <div class="relative overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700" data-ad-mapbox>
                @if ($mapsKey)
                    <div id="adMap" class="h-64 w-full bg-slate-100 sm:h-80 dark:bg-slate-800"></div>
                    {{-- الدبوس ثابت في منتصف الخريطة، والعميل يحرّك الخريطة تحته --}}
                    <svg class="pointer-events-none absolute start-1/2 top-1/2 h-10 w-10 -translate-y-full text-slate-900 drop-shadow-md ltr:-translate-x-1/2 rtl:translate-x-1/2 dark:text-white" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7Z"/><circle cx="12" cy="9" r="2.6" class="fill-white dark:fill-slate-900"/></svg>
                    <div class="absolute inset-x-3 top-3 rounded-xl bg-white/90 p-2 shadow backdrop-blur dark:bg-slate-900/90">
                        <input data-ad-search type="search" class="input !py-2" placeholder="{{ __('ابحث عن عنوان') }}" autocomplete="off" aria-label="{{ __('ابحث عن عنوان') }}" enterkeyhint="search">
                        <p class="mt-1 text-xs text-slate-500" data-ad-hint>{{ __('الحي أو الشارع، أو العنوان المختصر: 4 أحرف متبوعة بـ 4 أرقام، مثل ABCD1234.') }}</p>
                        {{-- نتائج البحث: يختار العميل منها فيتحرك الدبوس (#84)، لا تحديد تلقائي --}}
                        <ul class="mt-1 max-h-44 overflow-y-auto border-t sm:max-h-56 border-slate-200 pt-1 dark:border-slate-700" role="listbox" aria-label="{{ __('نتائج البحث') }}" data-ad-results hidden></ul>
                    </div>
                    <button type="button" class="absolute bottom-3 end-3 flex items-center gap-1.5 rounded-lg bg-white px-3 py-2 text-sm font-medium shadow dark:bg-slate-800" data-ad-locate>
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="7"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>
                        {{ __('موقعي الحالي') }}
                    </button>
                    <button type="button" class="btn btn-primary absolute bottom-3 start-3 !py-2 text-sm shadow" data-ad-confirm>{{ __('تأكيد الموقع') }}</button>
                @else
                    <div class="flex flex-wrap items-center gap-3 p-3">
                        <button type="button" class="btn btn-ghost text-sm" data-ad-locate><x-pin /> {{ __('موقعي الحالي') }}</button>
                        <span class="text-xs text-slate-500" data-ad-hint>{{ __('يساعد المندوب على الوصول إليك بدقة.') }}</span>
                    </div>
                @endif
            </div>
            <p class="hidden text-xs text-slate-500" data-ad-status role="status" aria-live="polite"></p>
            <input type="hidden" name="lat"><input type="hidden" name="lng">
            {{-- حقول العنوان تظهر بعد تحديد الموقع (TAS-2772 #62)، أو مباشرة حين لا توجد خريطة أو عند التعديل --}}
            <div class="space-y-4" data-ad-fields>

            <div>
                <label class="label" for="ad-label">{{ __('اسم العنوان') }}</label>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach ([__('المنزل'), __('المكتب'), __('أخرى')] as $chip)
                        <button type="button" class="rounded-full border border-slate-300 px-3 py-1 text-sm aria-pressed:border-slate-900 aria-pressed:bg-slate-900 aria-pressed:text-white dark:border-slate-600 dark:aria-pressed:border-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-ad-chip="{{ $chip }}" aria-pressed="false">{{ $chip }}</button>
                    @endforeach
                    <input id="ad-label" name="label" class="input min-w-0 flex-1 !py-1.5" maxlength="40" required placeholder="{{ __('مثال: بيت العائلة') }}" aria-label="{{ __('اسم العنوان') }}" data-ad-own>
                </div>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="ad-short">{{ __('العنوان المختصر') }}</label><input id="ad-short" name="short_address" class="input font-mono uppercase tracking-wider" dir="ltr" maxlength="8" placeholder="ABCD1234" autocomplete="off" pattern="[A-Za-z]{4}[0-9]{4}"></div>
                <div><label class="label" for="ad-region">{{ __('المنطقة') }}</label><input id="ad-region" name="region" class="input" maxlength="60" autocomplete="address-level1"></div>
                <div><label class="label" for="ad-city">{{ __('المدينة') }}</label><input id="ad-city" name="city" class="input" maxlength="100" required autocomplete="address-level2"></div>
                <div><label class="label" for="ad-district">{{ __('الحي') }}</label><input id="ad-district" name="district" class="input" maxlength="100" autocomplete="address-level3"></div>
                <div class="sm:col-span-2"><label class="label" for="ad-street">{{ __('الشارع') }}</label><input id="ad-street" name="street" class="input" maxlength="150" autocomplete="address-line1"></div>
                <div class="grid grid-cols-3 gap-3 sm:col-span-2">
                    <div><label class="label" for="ad-building">{{ __('رقم المبنى') }}</label><input id="ad-building" name="building" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="20"></div>
                    <div><label class="label" for="ad-extra">{{ __('الرقم الإضافي') }}</label><input id="ad-extra" name="additional_number" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="4" pattern="[0-9]{4}"></div>
                    <div><label class="label" for="ad-postal">{{ __('الرمز البريدي') }}</label><input id="ad-postal" name="postal_code" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="5" pattern="[0-9]{5}" autocomplete="postal-code"></div>
                </div>
                <div class="sm:col-span-2"><label class="label" for="ad-details">{{ __('وصف المبنى') }} <span class="font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="ad-details" name="details" class="input" maxlength="255" placeholder="{{ __('مثال: عمارة بيضاء، الدور الثاني، شقة 4') }}"></div>
            </div>
            @if ($customer)
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_default" value="1"> {{ __('العنوان الافتراضي') }}</label>
            @endif
            </div>
            <div class="hidden rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" data-ad-err role="alert"></div>
        </div>
        {{-- التذييل يظهر مع الحقول فقط، فلا تبقى مساحة فارغة تحت الخريطة (#69)، والإغلاق قبلها من × --}}
        <div class="flex shrink-0 justify-end gap-2 border-t border-slate-200 px-5 pt-3 pb-[max(.75rem,env(safe-area-inset-bottom))] dark:border-slate-800" data-ad-fields>
            <button class="btn btn-primary flex-1 sm:flex-none" data-ad-save>{{ __('حفظ العنوان') }}</button>
            <button type="button" class="btn btn-ghost" data-ad-close>{{ __('إلغاء') }}</button>
        </div>
    </form>
</dialog>

@push('scripts')
<script>
window.AddrDlg = (() => {
    const dlg = document.getElementById('addrDlg'), form = dlg.querySelector('form'), q = s => dlg.querySelector(s), el = n => form.elements[n];
    const LOGGED = @json((bool) $customer), KEY = @json($mapsKey), LOOKUP = {{ Illuminate\Support\Js::from($adR('store.address-lookup')) }};
    const URL_NEW = {{ Illuminate\Support\Js::from($customer ? $adR('store.addresses.store') : null) }}, URL_EDIT = {{ Illuminate\Support\Js::from($customer ? $adR('store.addresses.update', ['__ID__']) : null) }};
    const FIELDS = ['label', 'short_address', 'region', 'city', 'district', 'street', 'building', 'additional_number', 'postal_code', 'details', 'lat', 'lng'];
    const SHORT = /^[A-Za-z]{4}\d{4}$/, HOME = {lat: 24.7136, lng: 46.6753};
    let done = null, editId = null, map = null, geocoder = null, ready = null;

    const status = t => { const s = q('[data-ad-status]'); s.textContent = t || ''; s.classList.toggle('hidden', !t); };
    const error = t => { const s = q('[data-ad-err]'); s.textContent = t || ''; s.classList.toggle('hidden', !t); };
    const OTHER = __('أخرى'), PRESET = [__('المنزل'), __('المكتب')];
    let other = false;
    // «أخرى» تُظهر حقل الاسم، والمنزل والمكتب اسمان جاهزان (TAS-2772 #61)
    const chips = () => {
        dlg.querySelectorAll('[data-ad-chip]').forEach(c => c.setAttribute('aria-pressed', String(c.dataset.adChip === OTHER ? other : !other && c.dataset.adChip === el('label').value.trim())));
        el('label').hidden = !other; el('label').required = other;
    };
    const showFields = on => dlg.querySelectorAll('[data-ad-fields]').forEach(f => { f.hidden = !on; });
    let typing = null, token = null;
    const pin = () => el('lat').value ? {lat: +el('lat').value, lng: +el('lng').value} : null;

    function fill(a) {
        FIELDS.forEach(k => { el(k).value = a?.[k] ?? ''; });
        other = !!a?.label && !PRESET.includes(a.label);
        if (el('is_default')) { el('is_default').checked = !!a?.is_default; el('is_default').disabled = !!a?.is_default; }
        chips();
    }
    function open(a, cb) {
        done = cb; editId = a?.id && a.id !== 'guest' ? a.id : null;
        q('#addrTitle').textContent = a ? __('تعديل العنوان') : __('إضافة عنوان جديد');
        fill(a || {label: __('المنزل')}); error(''); status(a?.lat ? '' : (KEY ? __('حرّك الخريطة حتى يقع الدبوس على موقعك.') : ''));
        if (q('[data-ad-search]')) { q('[data-ad-search]').value = ''; closeList(); }
        showFields(!KEY || !!a);
        dlg.showModal();
        if (KEY) load().then(() => { google.maps.event.trigger(map, 'resize'); map.setCenter(pin() || HOME); map.setZoom(pin() ? 17 : 11); }).catch(() => status(__('تعذّر تحميل الخريطة — اكتب العنوان في الحقول.')));
    }

    // خريطة Google تُحمَّل عند أول فتح للنافذة فقط
    function load() {
        return ready ??= new Promise((resolve, reject) => {
            window.addrMapInit = () => {
                const dark = document.documentElement.classList.contains('dark');
                map = new google.maps.Map(document.getElementById('adMap'), {center: HOME, zoom: 11, mapTypeControl: false, streetViewControl: false, fullscreenControl: false, clickableIcons: false, gestureHandling: 'greedy',
                    styles: dark ? [{elementType: 'geometry', stylers: [{color: '#1f2937'}]}, {elementType: 'labels.text.fill', stylers: [{color: '#cbd5e1'}]}, {elementType: 'labels.text.stroke', stylers: [{color: '#0f172a'}]}, {featureType: 'road', elementType: 'geometry', stylers: [{color: '#334155'}]}, {featureType: 'water', elementType: 'geometry', stylers: [{color: '#0f172a'}]}] : null});
                geocoder = new google.maps.Geocoder();
                map.addListener('dragend', () => { const c = map.getCenter(); place(c.lat(), c.lng(), true); });
                resolve();
            };
            const s = document.createElement('script');
            s.src = 'https://maps.googleapis.com/maps/api/js?' + new URLSearchParams({key: KEY, callback: 'addrMapInit', language: LANG, region: 'SA', loading: 'async', libraries: 'places'});
            s.async = true; s.onerror = reject; document.head.appendChild(s);
        });
    }

    // مكوّنات عنوان Google إلى حقول العنوان الوطني (الحقول التي لم تُعرف تبقى كما كتبها العميل)
    function apply(results) {
        const get = (...types) => { for (const r of results) for (const c of r.address_components || []) if (types.some(t => c.types.includes(t))) return c.long_name; return ''; };
        const v = {region: get('administrative_area_level_1').replace(/^منطقة\s+/, '').replace(/\s+(Province|Region)$/i, ''), city: get('locality', 'administrative_area_level_2'),
            district: get('sublocality_level_1', 'sublocality', 'neighborhood').replace(/^حي\s+/, ''), street: get('route'), building: get('street_number'), postal_code: get('postal_code')};
        // Google تكتب العنوان الوطني في النص المنسّق: «GAUA2384، 2384 فراس ابن نضر، 6805 حي الاراك، جيزان 82635، السعودية»:
        // العنوان المختصر 4 أحرف و4 أرقام، والرقم الإضافي 4 أرقام في أول مقطع الحي (ليست رقم المبنى ولا الرمز البريدي) — #91/#92
        const toLatin = t => t.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d));
        // نتائج القراءة العكسية متعددة (معلم، طريق، حي…): يُقدَّم النص الذي فيه العنوان المختصر
        const texts = results.map(r => r.formatted_address || '').filter(Boolean);
        const text = texts.find(t => /(^|[،,]\s*)[A-Za-z]{4}\s?\d{4}\s*([،,]|$)/.test(toLatin(t))) || texts[0] || '';
        const segs = toLatin(text).split(/[،,]/).map(x => x.trim());
        const short = segs.map(x => x.match(/^([A-Za-z]{4})\s?(\d{4})$/)).find(Boolean);
        if (short) v.short_address = (short[1] + short[2]).toUpperCase();
        const extra = segs.map(x => x.match(/^(\d{4})\s+\D/)?.[1]).find(n => n && n !== toLatin(v.building || '') && n !== toLatin(v.postal_code || ''));
        if (extra) v.additional_number = extra;
        // موقع جديد = عنوان وطني جديد: ما يخص المبنى يُستبدل أو يُفرَّغ ولا يبقى من الموقع السابق (#99)، والمدينة والمنطقة تبقى إن لم تُعرف
        ['short_address', 'additional_number', 'building', 'street', 'postal_code', 'district'].forEach(k => { v[k] ??= ''; });
        Object.entries(v).forEach(([k, val]) => { if (val || ['short_address', 'additional_number', 'building', 'street', 'postal_code', 'district'].includes(k)) el(k).value = val || ''; });
    }
    async function place(lat, lng, reverse) {
        el('lat').value = (+lat).toFixed(7); el('lng').value = (+lng).toFixed(7);
        if (map) map.setCenter({lat: +lat, lng: +lng});
        showFields(true);
        national(lat, lng);
        if (!reverse || !geocoder) return status(__('تم تحديد موقعك.'));
        status(__('جارٍ قراءة العنوان…'));
        try { const r = await geocoder.geocode({location: {lat: +lat, lng: +lng}}); apply(r.results || []); status(__('عُبّئ العنوان من الخريطة — راجعه وعدّل ما يلزم.')); }
        catch { status(__('حُدّد الموقع — اكتب بقية العنوان في الحقول.')); }
    }
    // العنوان المختصر والرقم الإضافي من العنوان الوطني على الخادم (TAS-2772 #64)؛ ما يعرفه سُبل أدق من Google فيُقدَّم
    async function national(lat, lng) {
        try {
            const res = await fetch(LOOKUP + '?' + new URLSearchParams({lat, lng}), {headers: {Accept: 'application/json'}});
            const a = (await res.json()).address;
            if (!a) return;
            // ما لا تعرفه Google يُكتب دائمًا، والباقي يملأ الفارغ فقط
            Object.entries(a).forEach(([k, v]) => { if (v && el(k) && (['short_address', 'additional_number', 'postal_code', 'building'].includes(k) || !el(k).value)) el(k).value = v; });
        } catch {}
    }
    // اقتراحات أثناء الكتابة: Google Places (الإصدار الجديد) ثم نتائج Geocoder إن لم تكن Places مفعّلة في المفتاح
    let picks = [], hi = -1, seq = 0, placesOff = false; // placesOff: Places غير مفعّلة في المفتاح، فلا تُجرَّب مع كل حرف
    const list = () => q('[data-ad-results]');
    // القائمة مفتوحة: تُخفى أزرار الخريطة والتلميح فلا تتداخل معها على الجوال
    const listing = on => dlg.querySelectorAll('[data-ad-mapbox] [data-ad-locate], [data-ad-confirm], [data-ad-mapbox] [data-ad-hint]').forEach(b => { b.hidden = on; });
    function closeList() { list().hidden = true; list().innerHTML = ''; picks = []; hi = -1; listing(false); }
    function render(items) {
        picks = items; hi = -1;
        const ul = list(); ul.innerHTML = '';
        if (!items.length) { ul.hidden = true; listing(false); return; }
        items.forEach((it, i) => {
            const li = document.createElement('li');
            li.innerHTML = '<button type="button" role="option" class="flex w-full items-start gap-2 rounded-lg px-2 py-2 text-start hover:bg-slate-100 aria-selected:bg-slate-100 dark:hover:bg-slate-800 dark:aria-selected:bg-slate-800"><svg class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg><span class="min-w-0"><span class="block truncate text-sm font-medium"></span><span class="block truncate text-xs text-slate-500"></span></span></button>';
            const [main, sub] = li.querySelectorAll('span span');
            main.textContent = it.main; sub.textContent = it.sub || '';
            li.firstChild.addEventListener('click', () => choose(i));
            ul.appendChild(li);
        });
        ul.hidden = false; listing(true);
    }
    function mark(i) { hi = i; list().querySelectorAll('[role=option]').forEach((b, j) => { b.setAttribute('aria-selected', j === i ? 'true' : 'false'); if (j === i) b.scrollIntoView({block: 'nearest'}); }); }
    async function choose(i) {
        const it = picks[i]; if (!it) return;
        const typed = q('[data-ad-search]').value.trim(); // العنوان المختصر الذي كتبه العميل يبقى إن لم تعده Google
        q('[data-ad-search]').value = it.main; closeList(); status(__('جارٍ تحديد الموقع…'));
        try {
            const {lat, lng, parts, text} = await it.loc(); map.setZoom(17);
            // مكوّنات النتيجة نفسها أدق من القراءة العكسية للإحداثيات (رقم المبنى والشارع)، فلا قراءة عكسية حين تتوفر
            await place(lat, lng, !parts?.length);
            if (parts?.length) { apply([{address_components: parts, formatted_address: text}]); status(__('عُبّئ العنوان من الخريطة — راجعه وعدّل ما يلزم.')); }
            if (SHORT.test(typed) && !el('short_address').value) el('short_address').value = typed.toUpperCase();
        }
        catch { status(__('تعذّر تحديد هذا الموقع — اختر غيره أو حرّك الخريطة.')); }
    }
    async function find() {
        const text = q('[data-ad-search]').value.trim(), my = ++seq;
        if (text.length < 3 || !geocoder) return closeList();
        if (SHORT.test(text)) el('short_address').value = text.toUpperCase();
        let items = [];
        try {
            const P = google.maps.places?.AutocompleteSuggestion;
            if (!P || placesOff || SHORT.test(text)) throw 0;
            token ??= new google.maps.places.AutocompleteSessionToken();
            const {suggestions} = await P.fetchAutocompleteSuggestions({input: text, includedRegionCodes: ['sa'], language: LANG, region: 'sa', sessionToken: token, locationBias: map.getCenter()});
            items = suggestions.filter(s => s.placePrediction).slice(0, 6).map(({placePrediction: pp}) => ({main: pp.mainText?.text || pp.text.text, sub: pp.secondaryText?.text,
                loc: async () => { const pl = pp.toPlace(); await pl.fetchFields({fields: ['location', 'addressComponents', 'formattedAddress']}); token = null;
                    return {lat: pl.location.lat(), lng: pl.location.lng(), text: pl.formattedAddress, parts: (pl.addressComponents || []).map(c => ({long_name: c.longText, types: c.types}))}; }}));
        } catch (e) {
            if (e) placesOff = true; // خطأ من Places نفسها (غير مفعّلة أو مرفوضة)، لا التخطي المقصود
            try {
                const r = await geocoder.geocode({address: text, region: 'SA', componentRestrictions: {country: 'SA'}});
                items = (r.results || []).slice(0, 6).map(g => { const [main, ...rest] = (g.formatted_address || text).split(/[،,]\s*/); return {main, sub: rest.join('، '), loc: async () => ({lat: g.geometry.location.lat(), lng: g.geometry.location.lng(), text: g.formatted_address, parts: g.address_components})}; });
            } catch {}
        }
        if (my !== seq) return; // نتيجة بحث أقدم
        render(items);
        status(items.length ? __('اختر موقعك من النتائج.') : SHORT.test(text) ? __('حفظنا العنوان المختصر — حرّك الخريطة حتى يقع الدبوس على موقعك.') : __('لم نجد هذا العنوان — جرّب اسم الحي أو حرّك الخريطة.'));
    }
    function locate() {
        if (!window.isSecureContext || !navigator.geolocation) return status(__('المتصفح لا يسمح بتحديد الموقع هنا — حرّك الخريطة أو اكتب العنوان.'));
        status(__('جارٍ تحديد موقعك…'));
        navigator.geolocation.getCurrentPosition(p => { map?.setZoom(17); place(p.coords.latitude, p.coords.longitude, true); },
            e => status(e.code === 1 ? __('رفضت إذن الموقع — فعّله من إعدادات المتصفح أو حرّك الخريطة.') : __('تعذّر تحديد الموقع — حاول مرة أخرى.')), {enableHighAccuracy: true, timeout: 15000, maximumAge: 60000});
    }

    async function save(e) {
        e.preventDefault(); error('');
        el('short_address').value = el('short_address').value.trim().toUpperCase();
        if (!form.reportValidity()) return;
        const a = Object.fromEntries(FIELDS.map(k => [k, el(k).value.trim() || null]));
        if (!a.district && !a.lat) return error(__('اكتب الحي أو حدّد الموقع على الخريطة.'));
        if (!LOGGED) { a.id = 'guest'; a.line = [a.city, a.district, a.street, a.building && __('مبنى') + ' ' + a.building, a.short_address].filter(Boolean).join('، '); dlg.close(); done?.(a, null); return; }
        if (el('is_default')?.checked) a.is_default = true;
        const btn = q('[data-ad-save]'); btn.disabled = true;
        try {
            const res = await fetch(editId ? URL_EDIT.replace('__ID__', editId) : URL_NEW, {method: editId ? 'PUT' : 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}, body: JSON.stringify(a)});
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(res.status === 419 ? __('انتهت الجلسة — حدّث الصفحة.') : Object.values(data.errors || {}).flat().join(' ') || data.message || __('تعذّر الحفظ — حاول مرة أخرى'));
            dlg.close(); done?.(data.address, data.addresses);
        } catch (err) { error(err.message); }
        finally { btn.disabled = false; }
    }

    form.addEventListener('submit', save);
    dlg.querySelectorAll('[data-ad-close]').forEach(b => b.addEventListener('click', () => dlg.close()));
    dlg.querySelectorAll('[data-ad-chip]').forEach(c => c.addEventListener('click', () => {
        other = c.dataset.adChip === OTHER;
        el('label').value = other ? '' : c.dataset.adChip; chips();
        if (other) el('label').focus();
    }));
    q('[data-ad-locate]').addEventListener('click', locate);
    // البحث أثناء الكتابة بلا زر (TAS-2772 #60)
    q('[data-ad-search]')?.addEventListener('input', () => { clearTimeout(typing); typing = setTimeout(find, 250); });
    q('[data-ad-search]')?.addEventListener('keydown', e => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { if (!picks.length) return; e.preventDefault(); mark((hi + (e.key === 'ArrowDown' ? 1 : picks.length - 1)) % picks.length); }
        else if (e.key === 'Enter') { e.preventDefault(); clearTimeout(typing); hi >= 0 ? choose(hi) : find(); }
        else if (e.key === 'Escape' && picks.length) { e.preventDefault(); closeList(); }
    });
    q('[data-ad-confirm]')?.addEventListener('click', () => { const c = map?.getCenter(); if (c) place(c.lat(), c.lng(), true); });
    return {open};
})();
</script>
@endpush
