{{--
    خرائط لفين (TAS-3206): جذر maps.lfeen.com بأسلوب خرائط Google — خريطة بملء الشاشة لكل فروع المنشآت التي نشرت صفحة فروعها،
    ولوحة جانبية (درج سفلي على الجوال) فيها البحث والفلاتر وقائمة النتائج وبطاقة الفرع. البيانات من ‎/places.json‎ (resources/js/lfeen-maps.js)،
    وقائمة المنشآت مكتوبة في الصفحة نفسها لمحركات البحث ولمن لا يعمل عنده السكربت.
--}}
@php
    $lang = app()->getLocale();
    $other = $lang === 'ar' ? 'en' : 'ar';
    $title = __('خرائط لفين — متاجر نظام لفين وفروعها على الخريطة');
    $desc = __('ابحث عن المتاجر والمطاعم التي تعمل بنظام لفين، واعرف أقرب فرع إليك، وأوقات الدوام، وطرق التواصل والاتجاهات.');
    $chip = 'inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50 aria-pressed:border-slate-900 aria-pressed:bg-slate-900 aria-pressed:text-white dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 dark:aria-pressed:border-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900';
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $desc }}">
    <link rel="canonical" href="{{ $url }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $desc }}">
    <meta property="og:url" content="{{ $url }}">
    <meta property="og:image" content="{{ asset('brand/icon-512.png') }}">
    <link rel="icon" href="/brand/favicon-32.png" sizes="32x32">
    <link rel="apple-touch-icon" href="/brand/apple-touch-icon.png">
    @include('store.theme-init', ['mode' => 'toggle'])
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preconnect" href="https://maps.googleapis.com">
    @vite(['resources/css/app.css', 'resources/js/lfeen-maps.js'])
    <script>window.I18N = {{ Js::from(\App\Support\JsLang::current()) }}; window.__ ??= (s) => (window.I18N && window.I18N[s]) || s; window.LANG = @json($lang);</script>
    <style>
        /* الدرج السفلي على الجوال: ثلاثة ارتفاعات، والرأس (البحث والفلاتر) يطفو أعلى الشاشة */
        @media (max-width: 1023.98px) {
            .lm-panel { height: var(--sheet-h); transition: height .25s ease; padding-bottom: env(safe-area-inset-bottom); }
            .lm-panel.is-dragging { transition: none; }
            body { --sheet-h: 9.5rem; }
            body:has([data-sheet=half]) { --sheet-h: 50svh; }
            body:has([data-sheet=full]) { --sheet-h: calc(100svh - 7.5rem); }
            /* متجر مختار من الخريطة: بطاقة عائمة بدل الدرج (طلب حسن 08/12) */
            .lm-panel[data-sheet=none] { height: 0 !important; background: transparent; box-shadow: none; }
            .lm-panel[data-sheet=none] > :not([data-top]) { display: none; }
            body:has([data-sheet=none]) { --sheet-h: var(--card-h, 2.25rem); } /* فوق شعار الخريطة وروابطها */
            /* زر «القائمة» يظهر حين تكون الخريطة وحدها (لا درج ولا بطاقة) */
            body:not(:has([data-sheet=none])) [data-list-open], body:has([data-card]:not(.hidden)) [data-list-open] { display: none; }
        }
        .no-scrollbar { scrollbar-width: none; } .no-scrollbar::-webkit-scrollbar { display: none; }
        .lm-pin { position: absolute; transform: translate(-50%, -100%); display: flex; align-items: center; gap: .3rem; max-width: 13rem; padding: 3px; border-radius: 9999px; background: #fff; color: #0f172a; font: 700 12px/1.2 inherit; white-space: nowrap; box-shadow: 0 2px 8px rgb(0 0 0 / .25); border: 0; cursor: pointer; }
        .lm-pin::after { content: ''; position: absolute; inset-inline-start: 50%; bottom: -5px; width: 9px; height: 9px; background: inherit; transform: translateX(-50%) rotate(45deg); z-index: -1; }
        [dir=rtl] .lm-pin::after { transform: translateX(50%) rotate(45deg); }
        .lm-pin__logo { display: grid; place-items: center; flex: none; width: 26px; height: 26px; border-radius: 9999px; overflow: hidden; background: #fff; color: #0f172a; font-size: 12px; box-shadow: inset 0 0 0 1px rgb(15 23 42 / .08); }
        .lm-pin__logo img { width: 100%; height: 100%; object-fit: contain; padding: 2px; }
        .lm-pin__name { overflow: hidden; text-overflow: ellipsis; padding-inline-end: .45rem; }
        .lm-pin:not(.has-label) .lm-pin__name { display: none; }
        .lm-pin.is-closed .lm-pin__logo { opacity: .55; }
        .lm-pin.is-active, .lm-pin:hover, .lm-pin:focus-visible { background: #0f172a; color: #fff; z-index: 5; outline: none; }
        .lm-pin.is-active .lm-pin__name, .lm-pin:hover .lm-pin__name, .lm-pin:focus-visible .lm-pin__name { display: block; }
        .dark .lm-pin.is-active, .dark .lm-pin:hover, .dark .lm-pin:focus-visible { background: #fff; color: #0f172a; }
        .lm-cluster { position: absolute; transform: translate(-50%, -50%); display: grid; place-items: center; border-radius: 9999px; background: #0f172a; color: #fff; font: 800 13px/1 inherit; font-variant-numeric: tabular-nums; border: 3px solid #fff; box-shadow: 0 0 0 4px rgb(15 23 42 / .2), 0 2px 8px rgb(0 0 0 / .25); cursor: pointer; }
        .dark .lm-cluster { background: #fff; color: #0f172a; border-color: #0f172a; box-shadow: 0 0 0 4px rgb(255 255 255 / .25); }
        .lm-icon { background: none; border: 0; }
        {{-- بلا left/top يأخذ العنصر في RTL موضعه من الحافة اليمنى فتنزاح العلامة بعرضها --}}
        .lm-icon > * { left: 0; top: 0; }
        .dark .leaflet-container { background: #0f172a; }
        .dark .leaflet-tile-pane { filter: invert(1) hue-rotate(180deg) brightness(.85) contrast(.9); }
        .leaflet-container { font-family: inherit; }
        .lm-me { position: absolute; width: 18px; height: 18px; transform: translate(-50%, -50%); border-radius: 9999px; background: #2563eb; border: 3px solid #fff; box-shadow: 0 0 0 8px rgb(37 99 235 / .2); pointer-events: none; }
    </style>
    <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => __('خرائط لفين'), 'url' => $url, 'description' => $desc, 'inLanguage' => $lang], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
</head>
<body class="h-svh overflow-hidden bg-slate-100 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100" data-lfeen-maps
    data-places="{{ route('lfeen-maps.places', [], false) }}" data-key="{{ $mapsKey }}">
    {{-- الخريطة بملء الشاشة --}}
    <div id="lmMap" class="absolute inset-0 z-0" role="region" aria-label="{{ __('الخريطة') }}"></div>

    {{-- أزرار عامة فوق الخريطة: الوضع الداكن واللغة --}}
    <div class="absolute end-3 top-3 z-20 flex items-center gap-1.5 max-lg:hidden" data-top-tools>
        <button type="button" class="grid size-10 place-items-center rounded-full bg-white shadow-md ring-1 ring-black/5 hover:bg-slate-50 dark:bg-slate-900 dark:ring-white/10 dark:hover:bg-slate-800" data-theme-toggle aria-label="{{ __('الوضع الداكن') }}">
            <svg class="h-5 w-5 dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
            <svg class="hidden h-5 w-5 dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
        </button>
        <a href="{{ request()->fullUrlWithQuery(['lang' => $other]) }}" hreflang="{{ $other }}" lang="{{ $other }}" class="grid h-10 place-items-center rounded-full bg-white px-4 text-sm font-semibold shadow-md ring-1 ring-black/5 hover:bg-slate-50 dark:bg-slate-900 dark:ring-white/10 dark:hover:bg-slate-800" data-lang>{{ $other === 'en' ? 'English' : 'العربية' }}</a>
    </div>

    {{-- اللوحة: جانبية على الشاشة العريضة، ودرج سفلي على الجوال (data-sheet: none|peek|half|full). على الجوال تبدأ الخريطة وحدها حتى يختار الزائر أو يبحث (طلب حسن 08/12) --}}
    <aside class="lm-panel absolute z-30 flex flex-col bg-white shadow-xl ring-1 ring-black/5 dark:bg-slate-900 dark:ring-white/10
        max-lg:inset-x-0 max-lg:bottom-0 max-lg:rounded-t-3xl
        lg:bottom-3 lg:start-3 lg:top-3 lg:w-[25rem] lg:rounded-3xl" data-panel data-sheet="none" aria-label="{{ __('المتاجر') }}">
        <button type="button" class="mx-auto mt-2 h-1.5 w-12 shrink-0 rounded-full bg-slate-300 lg:hidden dark:bg-slate-600" data-sheet-handle aria-label="{{ __('توسيع القائمة') }}"></button>

        {{-- الرأس والبحث والفلاتر: على الجوال تطفو أعلى الشاشة --}}
        <div class="lm-top shrink-0 max-lg:fixed max-lg:inset-x-0 max-lg:top-0 max-lg:z-40 max-lg:px-3 max-lg:pt-3 lg:px-4 lg:pt-4" data-top>
            <div class="flex items-center gap-2">
                <a href="{{ $url }}" class="flex shrink-0 items-center gap-2 max-lg:hidden" aria-label="{{ __('خرائط لفين') }}">
                    <img src="/brand/lfeen-mark.svg" alt="" class="h-8 w-8 dark:hidden"><img src="/brand/lfeen-mark-white.svg" alt="" class="hidden h-8 w-8 dark:block">
                </a>
                <form class="relative min-w-0 flex-1" role="search" data-search-form onsubmit="return false">
                    <label for="lmQ" class="sr-only">{{ __('ابحث عن متجر أو حي أو مدينة') }}</label>
                    <svg class="pointer-events-none absolute start-4 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input id="lmQ" type="search" enterkeyhint="search" autocomplete="off" data-q
                        class="h-12 w-full rounded-full border border-slate-200 bg-white pe-11 ps-12 text-[15px] shadow-md outline-none placeholder:text-slate-400 focus:border-slate-900 focus:ring-1 focus:ring-slate-900 lg:shadow-none dark:border-slate-700 dark:bg-slate-900 dark:focus:border-white dark:focus:ring-white"
                        placeholder="{{ __('ابحث في خرائط لفين') }}">
                    <button type="button" class="absolute end-2 top-1/2 hidden size-8 -translate-y-1/2 place-items-center rounded-full text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" data-q-clear aria-label="{{ __('مسح البحث') }}">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                    </button>
                </form>
                {{-- على الجوال: الوضع الداكن واللغة بجانب البحث --}}
                <button type="button" class="grid size-12 shrink-0 place-items-center rounded-full bg-white shadow-md ring-1 ring-black/5 lg:hidden dark:bg-slate-900 dark:ring-white/10" data-theme-toggle aria-label="{{ __('الوضع الداكن') }}">
                    <svg class="h-5 w-5 dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
                    <svg class="hidden h-5 w-5 dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                </button>
                <a href="{{ request()->fullUrlWithQuery(['lang' => $other]) }}" hreflang="{{ $other }}" lang="{{ $other }}" class="grid size-12 shrink-0 place-items-center rounded-full bg-white text-sm font-bold shadow-md ring-1 ring-black/5 lg:hidden dark:bg-slate-900 dark:ring-white/10" aria-label="{{ $other === 'en' ? 'English' : 'العربية' }}">{{ $other === 'en' ? 'EN' : 'ع' }}</a>
            </div>
            {{-- الفلاتر: المدينة، ونوع النشاط، ومفتوح الآن، والأقرب إليّ --}}
            <div class="no-scrollbar -mx-3 mt-2.5 flex gap-2 overflow-x-auto px-3 pb-1 lg:mx-0 lg:flex-wrap lg:overflow-visible lg:px-0" role="group" aria-label="{{ __('تصفية النتائج') }}" data-filters>
                <button type="button" class="{{ $chip }}" data-nearest aria-pressed="false">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2" fill="currentColor"/></svg>{{ __('الأقرب إليّ') }}
                </button>
                <button type="button" class="{{ $chip }}" data-open-now aria-pressed="false"><span class="size-2 rounded-full bg-emerald-500"></span>{{ __('مفتوح الآن') }}</button>
                <label class="relative shrink-0">
                    <span class="sr-only">{{ __('المدينة') }}</span>
                    <select class="{{ $chip }} appearance-none pe-8" data-city>
                        <option value="">{{ __('كل المدن') }}</option>
                        @foreach ($cities as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                    </select>
                    <svg class="pointer-events-none absolute end-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-current opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </label>
                <label class="relative shrink-0">
                    <span class="sr-only">{{ __('نوع النشاط') }}</span>
                    <select class="{{ $chip }} appearance-none pe-8" data-sector>
                        <option value="">{{ __('كل الأنشطة') }}</option>
                        @foreach ($sectors as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                    </select>
                    <svg class="pointer-events-none absolute end-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-current opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </label>
            </div>
        </div>

        {{-- النتائج --}}
        <div class="lm-body flex min-h-0 flex-1 flex-col" data-results-view>
            <div class="flex shrink-0 items-center justify-between gap-2 px-4 pb-2 pt-3 lg:border-t lg:border-slate-100 lg:pt-3 dark:lg:border-slate-800">
                <h1 class="text-sm font-bold">{{ __('المتاجر على الخريطة') }} <span class="font-semibold tabular-nums text-slate-500 dark:text-slate-400" data-count aria-live="polite">({{ $count }})</span></h1>
                <button type="button" class="hidden text-sm font-semibold text-slate-600 underline underline-offset-2 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white" data-reset>{{ __('مسح الفلاتر') }}</button>
            </div>
            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-2 pb-4" data-scroll>
                <ul class="space-y-1" data-list>
                    {{-- قبل تحميل البيانات (ولمحركات البحث): المنشآت وروابط صفحات فروعها --}}
                    @foreach ($brands as $b)
                        <li><a href="{{ $b['url'] }}" class="flex items-center gap-3 rounded-2xl p-2.5 hover:bg-slate-50 dark:hover:bg-slate-800">
                            <span class="grid size-11 shrink-0 place-items-center overflow-hidden rounded-xl bg-white ring-1 ring-slate-200 dark:ring-slate-700">@if ($b['logo'])<img src="{{ $b['logo'] }}" alt="" loading="lazy" class="h-full w-full object-contain p-1">@else<span class="font-bold">{{ mb_substr($b['name'], 0, 1) }}</span>@endif</span>
                            <span class="font-semibold">{{ $b['name'] }}</span>
                        </a></li>
                    @endforeach
                </ul>
                <div class="hidden px-6 py-10 text-center" data-empty>
                    <p class="font-semibold">{{ __('لا توجد نتائج') }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('جرّب كلمة أخرى، أو امسح الفلاتر.') }}</p>
                </div>
                <div class="h-1" data-more aria-hidden="true"></div>
            </div>
        </div>

        {{-- بطاقة الفرع المحدد --}}
        <div class="lm-body hidden min-h-0 flex-1 flex-col overflow-y-auto overscroll-contain" data-detail role="dialog" aria-labelledby="lmName" tabindex="-1"></div>

        <p class="shrink-0 border-t border-slate-100 px-4 py-2 text-center text-[11px] text-slate-500 max-lg:hidden dark:border-slate-800 dark:text-slate-400">
            {{ __('المتاجر التي تعمل بنظام لفين ونشرت صفحة فروعها.') }} <a href="{{ ($r = \App\Support\Brand::root('pos')) ? $r.'/' : url('/') }}" class="font-semibold underline underline-offset-2">{{ __('نظام لفين') }}</a>
        </p>
    </aside>

    {{-- بطاقة المتجر المختار من الخريطة على الجوال: الاسم والحالة وأزرار التواصل، و«التفاصيل» تفتح الدرج --}}
    <div class="absolute inset-x-3 bottom-[calc(0.75rem+env(safe-area-inset-bottom))] z-30 hidden rounded-3xl bg-white p-4 shadow-xl ring-1 ring-black/5 lg:!hidden dark:bg-slate-900 dark:ring-white/10" role="dialog" aria-labelledby="lmCardName" tabindex="-1" data-card></div>

    {{-- فتح قائمة المتاجر على الجوال --}}
    <button type="button" class="absolute inset-x-0 bottom-[calc(2.5rem+env(safe-area-inset-bottom))] z-20 mx-auto flex w-fit items-center gap-2 rounded-full bg-slate-900 px-5 py-3 text-sm font-bold text-white shadow-lg lg:!hidden dark:bg-white dark:text-slate-900" data-list-open>
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>
        {{ __('قائمة المتاجر') }} <span class="tabular-nums opacity-70" data-count-pill>({{ $count }})</span>
    </button>

    {{-- أزرار الخريطة: موقعي --}}
    <button type="button" class="absolute bottom-6 end-3 z-20 grid size-12 lg:bottom-32 place-items-center rounded-full bg-white shadow-md ring-1 ring-black/5 hover:bg-slate-50 max-lg:bottom-[calc(var(--sheet-h,9rem)+0.75rem)] dark:bg-slate-900 dark:ring-white/10 dark:hover:bg-slate-800" data-locate aria-label="{{ __('موقعي') }}">
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2" fill="currentColor"/></svg>
    </button>
</body>
</html>
