@php
    // متجر فرع له هوية خاصة (TAS-2971): شعار الفرع وأيقونته، وإلا شعار المنشأة
    $storeBranch = $store->branch_id ? $store->branch?->setRelation('establishment', $est) : null;
    $logo = \App\Support\BranchBrand::logoUrl($storeBranch) ?? $est->logoUrl();
    $logoMono = ! \App\Support\BranchBrand::ownLogo($storeBranch) && $est->logoMono();
    // حبر الشعار الخطّي (طلب حسن #19): يُعكس فوق رأس بلون مقارب (StoreLook::logoToneCss)
    $logoInk = $logo ? \App\Models\Establishment::logoInk(\App\Support\BranchBrand::logoPath($storeBranch, false, $est)) : null;
    $home = $store->url();
    $r = fn ($name, $params = []) => \App\Support\StoreDomain::route('store.'.$name, [$store->slug, ...$params]);
    $lang = app()->getLocale();
    // بوابة النادي (طلب حسن #19): معاينة الرابط بعبارة النادي وغلافه، لا بعبارة «اطلب واستلم من الفرع»
    if ($store->gym_portal) {
        $gymLook = \App\Services\GymMemberships::look($est);
        $gymText = \App\Services\GymMemberships::localized($gymLook, 'subline') ?: __('اشترك في :club، واحجز حصصك ومدربك، وادخل برمز عضويتك.', ['club' => $store->title()]);
        $gymImage = $gymLook['cover'] ? $r('page-image', [basename($gymLook['cover'])]) : null;
    }
    $other = $lang === 'ar' ? 'en' : 'ar';
    $switch = request()->fullUrlWithQuery(['lang' => $other]);
    $cur ??= \App\Support\Currency::symbol($est->currency);
    $curCode = \App\Support\Currency::code($est->currency);
    // حالة المتجر (TAS-2920): المغلق يُعرض بشريط رفيع ثابت أعلى الصفحة قبل الرأس، والتاجر يرى شريط المعاينة (والصيانة لا يصل إليها العميل: StoreGate)
    $storeState = $store->state();
    $storePreview = $storeState !== 'open' && \App\Http\Middleware\StoreGate::previewing($store);
    // صفحة المنتج داخل اللوحة الجانبية أو النافذة (TAS-2925): المحتوى وحده بلا رأس ولا تذييل ولا شرائط
    $embed = \App\Models\OnlineStore::embedded();
    // صفحة هبوط بلا رأس المتجر وتذييله (TAS-2977): شريط مصغّر بالشعار والسلة فقط
    // بوابة مشتركي النادي (TAS-3618): رأسها وتبويباتها وتذييلها، بلا رأس المتجر وشرائطه وسلته
    $fit = ! $embed && (bool) $store->gym_portal;
    $bare = ! $embed && ($__env->hasSection('bare') || $fit);
    $pdpOpen = $embed ? 'page' : $store->designed()['pdp']['open'];
    // محرر المتجر المرئي (TAS-3757): خيارات التصميم، ومعاينة المحرر (لا فهرسة ولا تتبع)
    $themeOpts = $store->designed()['options'];
    $themeEdit = \App\Services\StoreThemes::editing();
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}"@if ($storeState !== 'open' && ! $embed) style="--closed-h:2rem"@endif{!! $embed ? ' class="store-embed"' : '' !!}{!! ($themeOpts['arabic_digits'] && $lang === 'ar' ? ' data-opt-digits' : '').($themeOpts['protect'] ? ' data-opt-protect' : '') !!}>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($embed)<meta name="robots" content="noindex">@elseif ($themeEdit)<meta name="robots" content="noindex, nofollow">@endif
    <title>@yield('title', $store->title())</title>
    <meta name="description" content="@yield('description', $store->gym_portal ? $gymText : ($store->tagline ?: ($store->delivery ? __('اطلب من :store واستلم من الفرع أو بالتوصيل', ['store' => $store->title()]) : __('اطلب من :store واستلم من الفرع', ['store' => $store->title()]))))">
    <link rel="alternate" hreflang="{{ $other }}" href="{{ $switch }}">
    @hasSection('canonical')<link rel="canonical" href="@yield('canonical')">@endif{{-- الرابط الأساسي للصفحة (TAS-3778) --}}
    @hasSection('og')
        @yield('og')
    @else
        <meta property="og:type" content="website">
        <meta property="og:title" content="{{ $store->title() }}">
        <meta property="og:url" content="{{ $home }}">
        <meta property="og:locale" content="{{ $lang === 'ar' ? 'ar_SA' : 'en_US' }}">
        @if ($store->gym_portal)<meta property="og:description" content="{{ $gymText }}">@endif
        @if ($store->gym_portal && $gymImage)<meta property="og:image" content="{{ $gymImage }}"><meta name="twitter:card" content="summary_large_image">@elseif ($logo)<meta property="og:image" content="{{ $logo }}">@endif
    @endif
    @if (request()->routeIs('store.show') && ! $embed)
        {{-- بيانات منظمة للرئيسية (TAS-3771): المتجر وشعاره وحساباته، والبحث داخله لمحركات البحث --}}
        @php $ft = $store->designed()['footer'] ?? []; @endphp
        <script type="application/ld+json">{!! json_encode(['@'.'context' => 'https://schema.org', '@graph' => [
            array_filter(['@type' => 'OnlineStore', '@id' => $home.'#store', 'name' => $store->title(), 'url' => $home, 'logo' => $logo ?: null, 'description' => $store->tagline ?: null,
                'telephone' => ($ft['contact']['phone'] ?? null) ?: null, 'email' => ($ft['contact']['email'] ?? null) ?: null,
                'sameAs' => array_values(array_filter((array) ($ft['social'] ?? []), fn ($v) => is_string($v) && str_starts_with($v, 'https://'))) ?: null]),
            ['@type' => 'WebSite', 'name' => $store->title(), 'url' => $home, 'publisher' => ['@id' => $home.'#store'],
                'potentialAction' => ['@type' => 'SearchAction', 'target' => \App\Support\StoreDomain::route('store.products', [$store->slug]).'?q={search_term_string}', 'query-input' => 'required name=search_term_string']],
        ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endif
    @include('partials.tab-icon', ['est' => $est, 'branch' => $storeBranch])
    @include('partials.domain-verify-meta', ['est' => $est])
    @unless ($embed || $themeEdit || \App\Services\StoreCustomers::sandbox($store))@include('store.tracking')@else<script>window.storeTrack = () => {};</script>@endunless
    @php
        // وضع العرض الذي اختاره التاجر (#76): الزر لا يظهر إلا مع «زر للتبديل»، وبدونه لا يُقرأ اختيار العميل السابق
        $look = $store->designed();
        $themeMode = $look['style']['mode'];
        // بوابة النادي بمظهرها من «تصميم البوابة» (TAS-3619): الوضع واللون والخط والزوايا
        $gpTheme = $fit ? \App\Services\GymMemberships::look($est)['theme'] : null;
        if ($gpTheme) {
            $themeMode = $gpTheme['mode'];
        }
    @endphp
    @include('store.theme-init', ['mode' => $themeMode])
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @unless ($embed || $fit)@include('store.motion', ['style' => $look['style']])@endunless
    <script>window.I18N = {{ Js::from(\App\Support\JsLang::current()) }}; window.__ ??= (s) => (window.I18N && window.I18N[s]) || s; window.LANG = @json($lang); window.CUR = @json($cur);</script>
    {{-- صورة صنف أو قسم تعذّر تحميلها (ملف مفقود): يظهر البديل نفسه الذي يظهر بلا صورة، لا إطار فارغ --}}
    <script>document.addEventListener('error', (e) => { const i = e.target; if (!(i instanceof HTMLImageElement) || !i.hasAttribute('data-fb')) return; const s = document.createElement('span'); s.className = i.dataset.fbClass || ''; s.setAttribute('aria-hidden', 'true'); s.textContent = i.dataset.fb; i.parentElement?.querySelectorAll('[data-card-img2]').forEach((x) => x.remove()); i.replaceWith(s); }, true);</script>
    @include('partials.surface-theme', ['surface' => 'store'])
    {{-- خلفية المتجر والخط والأحجام وألوان الرأس والبطاقات من «تصميم المتجر» (TAS-2923)، بعد مظهر المنشأة ليغلبه --}}
    @php $lookCss = \App\Services\StoreLook::css($store->designed(), $store); @endphp
    @if ($lookCss !== '' || $themeEdit)<style id="store-look">{!! $lookCss !!}</style>@endif
    {{-- ألوان الهوية الخاصة بالمتجر وخيارات التصميم (TAS-3757)، ثم CSS الخاص بالمتجر آخرًا ليغلب. ?nocss=1 يعطّل الكود الخاص للجلسة --}}
    @php
        $themeDesign = $store->designed();
        $brandCss = \App\Services\StoreThemes::brandCss($themeDesign, $est);
        $optsCss = \App\Services\StoreThemes::optionsCss($themeDesign);
        $ownCss = \App\Support\CustomTheme::off(request()) ? '' : $themeDesign['code']['css'];
    @endphp
    @if ($brandCss !== '' || $themeEdit)<style id="store-brand">{!! $brandCss !!}</style>@endif
    @if ($optsCss !== '' || $themeEdit)<style id="store-options">{!! $optsCss !!}</style>@endif
    @if (trim($ownCss) !== '' || $themeEdit)<style id="store-custom-css">{!! str_ireplace('</style', '', $ownCss) !!}</style>@endif
    @if ($gpTheme)<style id="gym-portal-theme">{!! \App\Services\GymMemberships::themeCss($gpTheme) !!}body[data-store-body]{overflow-x:clip}.gp-bg{background-color:var(--gp-a)!important;color:var(--gp-on)!important}.gp-text{color:var(--gp-a)}.gp-border{border-color:var(--gp-a)!important}.gp-ring{box-shadow:0 0 0 2px var(--gp-a)}.gp-soft{background-color:color-mix(in srgb,var(--gp-a) 14%,transparent);color:var(--gp-a)}.gp-card{border-radius:var(--gp-r)!important}.gp-btn{border-radius:var(--gp-rb)!important}.gp-inv{background-color:var(--gp-on)!important;color:var(--gp-a)!important}.gp-glow{background:radial-gradient(60% 50% at 50% 0%,color-mix(in srgb,var(--gp-a) 22%,transparent),transparent)}</style>@endif
    @include('partials.input-clean')
</head>
<body class="flex min-h-screen flex-col bg-slate-50 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100" data-store-body>
    @includeUnless($embed, 'partials.brand-loader', ['est' => $est, 'logo' => $logo, 'name' => $store->title()])
    {{-- الشاشة الافتتاحية (TAS-3838): لا تظهر في محرر المتجر ولا في الصفحات المضمّنة --}}
    @includeWhen($store->designed()['splash']['on'] && ! $embed && ! $themeEdit && request()->isMethod('GET'), 'store.splash')
    @if ($storeState !== 'open' && ! $embed)
        <div class="sticky top-0 z-40 flex h-8 items-center justify-center gap-2 overflow-hidden bg-slate-900 px-3 text-center text-xs font-medium text-white sm:text-sm dark:bg-white dark:text-slate-900" data-store-state="{{ $storeState }}" @if ($storePreview) data-store-preview @endif>
            <span class="truncate">@if ($storePreview){{ $storeState === 'maintenance' ? __('معاينة: المتجر في الصيانة، والعملاء يرون صفحة الصيانة') : __('معاينة: المتجر مغلق للعملاء') }}@else{{ __('المتجر مغلق حاليًا، ونستقبل الطلبات قريبًا') }}@endif</span>
            @if ($storePreview && $storeState === 'maintenance')<a href="{{ $r('show') }}?maintenance=1" class="shrink-0 font-bold underline underline-offset-2" data-preview-maintenance>{{ __('صفحة الصيانة') }}</a>
            @elseif (! $storePreview && $store->phone)<a href="tel:{{ $store->phone }}" class="shrink-0 font-bold underline underline-offset-2 max-sm:hidden" dir="ltr">{{ $store->phone }}</a>@endif
        </div>
    @endif
    @unless ($embed)@yield('announcement')@endunless
    {{-- رأس المتجر بصف واحد (TAS-2773): القائمة على الجوال، والشعار، والأقسام، والبحث، ثم الوضع واللغة والعملة والحساب والسلة.
         على الجوال (TAS-2804): القائمة والشعار (بلا الاسم إن وُجد الشعار) والبحث والحساب والسلة فقط، واللغة في القائمة الجانبية --}}
    @php
        $navCats = collect($cats);
        // مكان زر «الأقسام» واختصارات أكثر الأقسام الرئيسية منتجات على الشاشات الواسعة، من «تصميم المتجر» (TAS-2788)
        $catNav = $store->designed()['catrow'];
        $topCats = $catNav['nav_top'] ? $navCats->where('parent', '')->sortByDesc('count')->take(4)->values() : collect();
        $curCat = request()->routeIs('store.products') ? (string) request('c') : null;
        // التنقل بين الأقسام (TAS-2756): زر، أو شريط تحت الرأس، أو قائمة جانبية في صفحة الأقسام والبحث (وفي غيرها يبقى الزر)
        $catMenu = $catNav['menu'];
        $openCats = [];
        for ($at = $curCat ? $navCats->firstWhere('cat', $curCat) : null; $at; $at = $at['parent'] !== '' ? $navCats->firstWhere('cat', $at['parent']) : null) {
            $openCats[] = $at['cat'];
        }
        $showCatBtn = $navCats->isNotEmpty() && ($catMenu === 'button' || ($catMenu === 'sidebar' && ! request()->routeIs('store.products')));
        // مواقع الفروع على خريطة Google حين يُضبط مفتاحها من لوحة المنصة (TAS-2777)، وإلا روابط الاتجاهات
        $mapsOn = \App\Support\GoogleMaps::enabled() && $store->showsBranches();
        // طلب الصيانة المنزلية (TAS-3953) حين يكون مركزها مفتوحًا للطلبات
        $homeSvc = \App\Services\HomeServices::open($store->establishment) !== null;
        $bnav = $store->designed()['bottomnav'];
        // أيقونات الرأس وعناصر الشريط العلوي من «تصميم المتجر» (TAS-2790)
        $ic = $store->designed()['icons'];
        $topBar = $store->topBar();
        // الصفحات التي اختار التاجر إظهارها في الشريط العلوي أو القائمة (TAS-2837)
        $topSlugs = collect($store->navPages('top'))->pluck('slug')->all();
        foreach ($store->navPages('top') as $np) {
            $topBar[] = ['icon' => null, 'label' => $np['label'], 'text' => true, 'href' => $np['href'], 'external' => false, 'devices' => 'all', 'place' => 'header', 'kind' => 'page'];
        }
        $menuPages = array_values(array_filter($store->navPages('menu'), fn ($np) => ! in_array($np['slug'], $topSlugs, true)));
        // الشريط العلوي الخفيف (TAS-2832): عناصره التي مكانها strip، واللغة والعملة تنتقلان إليه إن اختارهما التاجر
        $strip = $store->designed()['strip'];
        $stripLinks = array_values(array_filter($topBar, fn ($t) => $t['place'] === 'strip'));
        $topBar = array_values(array_filter($topBar, fn ($t) => $t['place'] !== 'strip'));
        $stripOn = $stripLinks || $strip['lang'] || $strip['currency'] || $strip['contact'];
        // النوافذ المنبثقة (TAS-2833)، وزر إعادة فتح النافذة بعد إغلاقها
        $popups = \App\Services\StorePopups::live($store);
        $reopen = collect($popups)->first(fn ($p) => filled($p['reopen']));
        $icon = fn (string $slot, string $class = 'h-5 w-5') => view('store.icon', ['icon' => $ic[$slot], 'class' => $class])->render();
        // إتمام الطلب (TAS-2789): شريط التأكيد الثابت مكان شريط التنقل
        if (request()->routeIs('store.checkout')) {
            $bnav['on'] = false;
        }
        // السلة في الجوال إما في الشريط السفلي أو في الرأس أو فيهما، بأيقونة الرأس نفسها (طلب حسن 01/12)
        // والسلة في الزر الأوسط (TAS-2870) تُحسب في الشريط
        $cartInBnav = $bnav['on'] && $bnav['cart_place'] !== 'top' && (collect($bnav['items'])->firstWhere('key', 'cart')['on'] || \App\Models\OnlineStore::navCenterKey($bnav) === 'cart');
        $menuInBnav = $bnav['on'] && (collect($bnav['items'])->firstWhere('key', 'categories')['on'] ?? false) && $navCats->isNotEmpty();
        if ($embed || $bare) {
            $stripOn = false;
            $bnav['on'] = false;
        }
    @endphp
    {{-- app-top: الشريط العلوي يأخذ لون «الشريط الجانبي والعلوي» من تخصيص المظهر كما في الكاشير والمعاينة --}}
    @if ($stripOn)
        @php
            $stripStyle = $strip['bg'] ? 'background:'.$strip['bg'].';color:'.($strip['fg'] ?? \App\Support\CustomTheme::onColor($strip['bg'])) : null;
            $contactHref = $strip['contact'] ? (str_contains($strip['contact'], '@') ? 'mailto:'.$strip['contact'] : (preg_match('/^[+\d\s-]{7,}$/', $strip['contact']) ? 'tel:'.preg_replace('/[^\d+]/', '', $strip['contact']) : null)) : null;
        @endphp
        {{-- الشريط العلوي الخفيف (TAS-2832): روابط نصية، والتواصل، واللغة والعملة --}}
        <div @class(['store-strip border-b text-xs', 'max-sm:hidden' => $strip['devices'] === 'desktop', 'max-lg:hidden' => $__env->hasSection('own_head') && $bnav['on'], 'border-slate-200 bg-white text-slate-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300' => ! $strip['bg'], 'border-black/10' => (bool) $strip['bg']]) @if ($stripStyle) style="{{ $stripStyle }}" @endif data-store-strip>
            <div class="mx-auto flex h-9 max-w-none items-center gap-4 overflow-x-auto px-4 lg:px-8 2xl:px-12 [scrollbar-width:none]">
                <nav class="flex shrink-0 items-center" aria-label="{{ __('روابط سريعة') }}">
                    @foreach ($stripLinks as $n => $t)
                        @if ($n)<span class="mx-3 h-3 w-px shrink-0 bg-current opacity-25" aria-hidden="true"></span>@endif
                        <a href="{{ $t['href'] }}" @class(['shrink-0 whitespace-nowrap hover:underline', 'max-lg:hidden' => $t['devices'] === 'desktop', 'lg:hidden' => $t['devices'] === 'mobile']) @if ($t['external']) target="_blank" rel="noopener" @endif @if ($t['kind'] === 'orders' && ! $customer && $loginOn) data-login="{{ $t['href'] }}" @endif data-strip-link="{{ $t['kind'] }}">{{ $t['label'] }}</a>
                    @endforeach
                </nav>
                <div class="ms-auto flex shrink-0 items-center gap-3">
                    @if ($strip['lang'])<a href="{{ $switch }}" hreflang="{{ $other }}" lang="{{ $other }}" class="flex items-center gap-1.5 whitespace-nowrap font-medium hover:underline" data-strip-lang>@if ($ic['lang'] === 'flag')@include('store.lang-flag', ['lang' => $other])@endif{{ $other === 'en' ? 'English' : 'العربية' }}</a>@endif
                    @if ($strip['lang'] && $strip['currency'])<span class="h-3 w-px bg-current opacity-25" aria-hidden="true"></span>@endif
                    @if ($strip['currency'])<span class="flex items-center gap-1 whitespace-nowrap" title="{{ \App\Support\Currency::name($curCode) }}" data-strip-currency>{{ \App\Support\Currency::name($curCode) }} <span class="text-sm">{{ $cur }}</span></span>@endif
                    @if ($strip['contact'])<a @if ($contactHref) href="{{ $contactHref }}" @endif class="flex items-center gap-1.5 whitespace-nowrap hover:underline" dir="ltr" data-strip-contact><svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">@if (str_contains($strip['contact'], '@'))<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>@else<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/>@endif</svg>{{ $strip['contact'] }}</a>@endif
                </div>
            </div>
        </div>
    @endif
    {{-- صفحة لها رأسها الخاص بزر رجوع (القسم والبحث، TAS-2821) تخفي الشريط العلوي على الجوال ما دام شريط التنقل السفلي ظاهرًا --}}
    @if ($fit)
    @include('store.fit-header')
    @elseif ($bare)
    <header class="app-top sticky top-[var(--closed-h,0px)] z-30 border-b border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95" data-store-header data-bare>
        <div class="mx-auto flex h-14 max-w-none items-center gap-3 px-4 lg:px-8 2xl:px-12">
            <span class="w-10 shrink-0"></span>
            <a href="{{ $home }}" class="flex min-w-0 flex-1 items-center justify-center gap-2.5" data-store-home>
                @if ($logo)<img src="{{ $logo }}" alt="{{ $store->title() }}" @class(['logo-img h-9 w-auto max-w-28 shrink-0 object-contain', 'logo-mono' => $logoMono, 'logo-ink-'.$logoInk => $logoInk && ! $logoMono])>@endif
                <span @class(['min-w-0 truncate text-lg font-extrabold tracking-tight', 'sr-only' => $logo && ! $look['header']['name']])>{{ \App\Services\StoreLook::brandName($look['header'], $store->title()) }}</span>
            </a>
            <a href="{{ $r('cart') }}" class="icon-btn relative shrink-0" aria-label="{{ __('السلة') }}" data-cart-link>
                {!! $icon('cart') !!}
                <span data-cart-count class="absolute -top-0.5 -end-0.5 hidden min-w-5 rounded-full bg-brand-600 px-1 text-center text-[11px] font-bold leading-5 text-on-brand tabular-nums">0</span>
            </a>
        </div>
    </header>
    @elseif (! $embed)
    <header @class(['app-top sticky top-[var(--closed-h,0px)] z-30 border-b border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95', 'max-lg:hidden' => $__env->hasSection('own_head') && $bnav['on']]) data-store-header>
        <div class="mx-auto flex h-16 max-w-none items-center gap-2 px-4 lg:gap-3 lg:px-8 2xl:px-12">
            {{-- موضع الشعار لكل جهاز (TAS-2976): الجوال تحت lg وسطح المكتب فوقه، بالـ CSS لا بتعرّف المتصفح (مراجعة 18/12).
                 في الوسط يأخذ الجانبان عرضًا متساويًا (زر القائمة يمينًا والأيقونات يسارًا)، وفي النهاية يأتي الشعار بعد الأيقونات،
                 وفي البداية يتقدم الشعار على زر الأقسام بالترتيب (order)، والمجموعة الأولى display:contents في غير الوسط --}}
            @php
                $logoPlaces = $store->logoPlaces(); $logoAt = $logoPlaces[\App\Models\OnlineStore::viewDevice() ?? 'desktop'] ?? $logoPlaces['desktop'];
                // [المجموعة الأولى، الشعار، الأيقونات] لكل موضع، أسماء كاملة حتى يولّدها Tailwind
                $cM = match ($logoPlaces['mobile']) {
                    'center' => ['flex min-w-0 flex-1 basis-0', 'order-none ms-0 max-w-[45%] justify-center', 'ms-0 flex-1 basis-0 justify-end'],
                    'end' => ['contents', 'order-last ms-auto max-w-none justify-start', 'ms-0 flex-none basis-auto justify-start'],
                    default => ['contents', '-order-1 ms-0 max-w-none justify-start', 'ms-auto flex-none basis-auto justify-start'],
                };
                $cD = match ($logoPlaces['desktop']) {
                    'center' => ['lg:flex lg:min-w-0 lg:flex-1 lg:basis-0', 'lg:order-none lg:ms-0 lg:max-w-[45%] lg:justify-center', 'lg:ms-0 lg:flex-1 lg:basis-0 lg:justify-end'],
                    'end' => ['lg:contents', 'lg:order-last lg:ms-auto lg:max-w-none lg:justify-start', 'lg:ms-0 lg:flex-none lg:basis-auto lg:justify-start'],
                    default => ['lg:contents', 'lg:-order-1 lg:ms-0 lg:max-w-none lg:justify-start', 'lg:ms-auto lg:flex-none lg:basis-auto lg:justify-start'],
                };
            @endphp
            <div class="{{ $cM[0] }} {{ $cD[0] }} items-center gap-2 lg:gap-3" data-head-start>
            {{-- زر «الأقسام» في الشريط السفلي يفتح القائمة نفسها، فلا يتكرر في الرأس (طلب حسن 01/12) --}}
            @unless ($menuInBnav)<button type="button" class="icon-btn -order-2 -ms-2 lg:hidden" data-menu-open aria-label="{{ __('القائمة') }}" aria-controls="storeMenu">{!! $icon('menu', 'h-6 w-6') !!}</button>@endunless
            @if ($showCatBtn && $catNav['nav'] === 'start')@include('store.cats-nav')@endif
            </div>
            <a href="{{ $home }}" class="flex min-w-0 items-center gap-2.5 lg:shrink-0 {{ $cM[1] }} {{ $cD[1] }}" data-store-home data-logo-at="{{ $logoAt }}" data-logo-m="{{ $logoPlaces['mobile'] }}" data-logo-d="{{ $logoPlaces['desktop'] }}">
                @if ($logo)<img src="{{ $logo }}" alt="{{ $store->title() }}" @class(['logo-img h-10 w-auto max-w-28 shrink-0 object-contain', 'logo-mono' => $logoMono, 'logo-ink-'.$logoInk => $logoInk && ! $logoMono])>@endif
                {{-- اسم العلامة بجوار الشعار في كل الشاشات حين يختاره التاجر (#75)، بنص مختصر لكل لغة إن وُجد --}}
                <span @class(['min-w-0 truncate text-lg font-extrabold tracking-tight sm:text-xl lg:max-w-[20rem]', 'sr-only' => $logo && ! $look['header']['name']]) data-store-title>{{ \App\Services\StoreLook::brandName($look['header'], $store->title()) }}</span>
            </a>
            {{-- البحث: أيقونة تفتح نافذة البحث السريع ( / أو Ctrl+K ) --}}
            <div class="flex shrink-0 items-center gap-0.5 {{ $cM[2] }} {{ $cD[2] }}">
                @if ($showCatBtn && $catNav['nav'] === 'end')@include('store.cats-nav')@endif
                @foreach ($topBar as $t)
                    <a href="{{ $t['href'] }}" @class(['store-top-link icon-btn shrink-0 gap-1.5 text-sm font-semibold', 'max-lg:hidden' => $t['devices'] === 'desktop', 'lg:hidden' => $t['devices'] === 'mobile']) @if (! $t['icon'] || ! $t['text']) aria-label="{{ $t['label'] }}" @endif title="{{ $t['label'] }}" @if ($t['external']) target="_blank" rel="noopener" @endif @if ($t['kind'] === 'orders' && ! $customer && $loginOn) data-login="{{ $t['href'] }}" @endif data-top-link="{{ $t['kind'] }}">@if ($t['icon'])@include('store.icon', ['icon' => $t['icon'], 'class' => 'h-5 w-5'])@endif @if (! $t['icon'] || $t['text'])<span @class(['max-w-36 truncate', 'max-lg:sr-only' => $t['icon']])>{{ $t['label'] }}</span>@endif</a>
                @endforeach
                @if ($reopen)<button type="button" class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-full border border-slate-300 px-2.5 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" data-pp-reopen="{{ $reopen['id'] }}" title="{{ $reopen['reopen'] }}" aria-label="{{ $reopen['reopen'] }}" hidden><svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M19 12v9H5v-9M7.5 8a2.5 2.5 0 010-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 010 5"/></svg><span class="max-w-40 truncate max-sm:hidden">{{ $reopen['reopen'] }}</span></button>@endif
@if ($look['header']['search'])                <button type="button" class="icon-btn" data-search-open aria-haspopup="dialog" aria-label="{{ __('بحث') }}" title="{{ __('بحث') }} ( / )" aria-controls="storeSearch">{!! $icon('search') !!}</button>@endif
                @if ($themeMode === 'toggle')<button type="button" class="icon-btn max-sm:hidden" onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'" aria-label="{{ __('الوضع الداكن') }}">@if ($ic['theme'] === 'moon'){!! $icon('theme', 'h-5 w-5 dark:hidden') !!}@include('store.icon', ['icon' => 'sun', 'class' => 'hidden h-5 w-5 dark:block'])@else{!! $icon('theme') !!}@endif</button>@endif
                {{-- اللغة والعملة (TAS-2760): الزر يحفظ الاختيار في الجلسة ويعود إلى الصفحة نفسها --}}
                @if ($strip['head_lang'] && ! ($stripOn && $strip['lang'] && $strip['devices'] === 'all'))<a href="{{ $switch }}" hreflang="{{ $other }}" lang="{{ $other }}" dir="{{ $other === 'ar' ? 'rtl' : 'ltr' }}" @class(['icon-btn lang-btn gap-2 text-sm font-semibold max-sm:hidden', 'sm:hidden' => $stripOn && $strip['lang']]) data-lang-switch title="{{ $other === 'en' ? 'English' : 'العربية' }}">@if ($ic['lang'] === 'flag')@include('store.lang-flag', ['lang' => $other])@else{!! $icon('lang') !!}@endif<span class="hidden sm:inline">{{ $other === 'en' ? 'English' : 'العربية' }}</span><span class="sm:hidden">{{ $other === 'en' ? 'EN' : 'ع' }}</span></a>@endif
                @if ($strip['head_currency'])<span @class(['hidden h-8 items-center gap-1 rounded-full border border-slate-200 px-2.5 text-xs font-semibold text-slate-600 dark:border-slate-700 dark:text-slate-300', 'sm:inline-flex' => ! ($stripOn && $strip['currency'])]) data-currency title="{{ \App\Support\Currency::name($curCode) }}"><span class="text-sm">{{ $cur }}</span><span dir="ltr">{{ $curCode }}</span></span>@endif
                @if ($customer)
                    {{-- قائمة الحساب: الاسم والجوال، وطلباتي، وبياناتي، والخروج --}}
                    <details class="relative" data-account>
                        <summary class="icon-btn cursor-pointer list-none gap-1.5 [&::-webkit-details-marker]:hidden" aria-label="{{ __('حسابي') }}">
                            {{-- شكل الزر ولونه من «الرأس» (#81) --}}
                            @php $acc = $look['header']; @endphp
                            @if ($acc['account'] === 'avatar')<span @class(['grid h-7 w-7 place-items-center rounded-full text-xs font-bold', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $acc['account_tone'] === 'dark', 'bg-brand-600 text-on-brand' => $acc['account_tone'] === 'brand', 'border-2 border-current' => $acc['account_tone'] === 'outline'])>{{ mb_substr(trim($customer->name), 0, 1) }}</span>@else{!! $icon('account') !!}@endif
                            <span @class(['max-w-28 truncate text-sm font-medium', 'hidden sm:inline' => $acc['account'] !== 'name'])>{{ \Illuminate\Support\Str::of($customer->name)->trim()->explode(' ')->first() }}</span>
                            <svg class="hidden h-4 w-4 text-slate-400 sm:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                        </summary>
                        <div class="absolute end-0 top-full z-40 mt-2 w-64 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl dark:border-slate-800 dark:bg-slate-900">
                            <div class="border-b border-slate-100 p-4 dark:border-slate-800">
                                <div class="truncate font-bold">{{ $customer->name }}</div>
                                <div class="mt-0.5 text-sm text-slate-500"><span dir="ltr">{{ $customer->phone }}</span></div>
                            </div>
                            <nav class="p-1.5 text-sm">
                                <a href="{{ $r('orders') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800">{!! $icon('orders', 'h-4 w-4 text-slate-500') !!}{{ __('طلباتي') }}</a>
                                <a href="{{ $r('favorites') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800">{!! $icon('favorites', 'h-4 w-4 text-slate-500') !!}{{ __('المفضلة') }}</a>
                                @if ($hasDigital ?? false)<a href="{{ $r('digital') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800" data-digital-link><svg class="h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 4v11m0 0l-4-4m4 4l4-4"/><path d="M5 19h14"/></svg>{{ __('مشترياتي الرقمية') }}</a>@endif
                                <a href="{{ $r('orders') }}#addresses" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800">{!! $icon('branches', 'h-4 w-4 text-slate-500') !!}{{ __('عناويني') }}</a>
                                <a href="{{ $r('orders') }}#profile" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800">{!! $icon('account', 'h-4 w-4 text-slate-500') !!}{{ __('بياناتي') }}</a>
                                <form method="post" action="{{ $r('logout') }}" class="mt-1 border-t border-slate-100 pt-1 dark:border-slate-800">@csrf
                                    <button class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start text-red-600 hover:bg-slate-100 dark:text-red-400 dark:hover:bg-slate-800"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 3h3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-3M10 17l-5-5 5-5M5 12h11"/></svg>{{ __('تسجيل الخروج') }}</button>
                                </form>
                            </nav>
                        </div>
                    </details>
                @elseif ($loginOn)
                    <a href="{{ $r('login') }}" class="icon-btn gap-1.5" data-account data-login aria-label="{{ __('تسجيل الدخول') }}">
                        {!! $icon('account') !!}
                        <span class="hidden text-sm font-medium lg:inline">{{ __('دخول') }}</span>
                    </a>
                @endif
                @if ($homeSvc)<a href="{{ $r('services') }}" class="btn btn-primary shrink-0 !px-3 !py-1.5 text-sm max-sm:hidden" data-services-link>{{ __('طلب صيانة') }}</a>@endif
                @if ($mapsOn)<a href="{{ $r('branches') }}" class="icon-btn max-lg:hidden" aria-label="{{ __('مواقع الفروع') }}" title="{{ __('مواقع الفروع') }}" data-branches-link>{!! $icon('branches') !!}</a>@endif
                <a href="{{ $r('favorites') }}" class="icon-btn relative max-sm:hidden" aria-label="{{ __('المفضلة') }}" data-fav-link>
                    {!! $icon('favorites') !!}
                    <span data-fav-count class="absolute -top-0.5 -end-0.5 hidden min-w-5 rounded-full bg-slate-900 px-1 text-center text-[11px] font-bold leading-5 text-white tabular-nums dark:bg-white dark:text-slate-900">0</span>
                </a>
                <a href="{{ $r('cart') }}" @class(['icon-btn relative', 'max-lg:hidden' => $cartInBnav && $bnav['cart_place'] === 'bottom']) aria-label="{{ __('السلة') }}" data-cart-link>
                    {!! $icon('cart') !!}
                    <span data-cart-count class="absolute -top-0.5 -end-0.5 hidden min-w-5 rounded-full bg-brand-600 px-1 text-center text-[11px] font-bold leading-5 text-on-brand tabular-nums">0</span>
                </a>
            </div>
        </div>
        @if ($catMenu === 'bar' && $navCats->isNotEmpty())@include('store.cats-bar')@endif
    </header>
    @endif

    {{-- البحث (TAS-2773، وTAS-2867): على الجوال يملأ الشاشة بزر رجوع وحقل كبير، وعلى سطح المكتب لوحة تحت الرأس بعمودين (اقتراحات ومنتجات).
         قبل الكتابة: عمليات البحث الأخيرة (في المتصفح) والأقسام بصورها والأكثر مبيعًا. أثناء الكتابة: نتائج فورية بالتمييز والأقسام والماركات المطابقة. --}}
    <dialog id="storeSearch" aria-label="{{ __('بحث') }}" class="store-search m-0 h-dvh max-h-none w-full max-w-none flex-col overflow-hidden bg-white p-0 text-slate-900 open:flex backdrop:bg-slate-950/40 backdrop:backdrop-blur-sm lg:mx-auto lg:mt-[4.5rem] lg:h-auto lg:max-h-[min(80vh,44rem)] lg:w-[min(64rem,calc(100%-4rem))] lg:rounded-2xl lg:shadow-2xl lg:ring-1 lg:ring-slate-200 dark:bg-slate-900 dark:text-slate-100 dark:lg:ring-slate-800"
        data-search-url="{{ $r('search') }}" data-recent-key="store-search:{{ $store->slug }}">
        <form action="{{ $r('products') }}" method="get" role="search" class="shrink-0 border-b border-slate-200 dark:border-slate-800" data-search-form>
            <div class="flex items-center gap-2 px-3 pt-[max(.75rem,env(safe-area-inset-top))] pb-3 lg:px-4 lg:pt-4">
                <button type="button" class="icon-btn shrink-0 lg:hidden" data-search-close aria-label="{{ __('رجوع') }}"><svg class="h-6 w-6 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
                <div class="flex h-12 min-w-0 flex-1 items-center gap-2.5 rounded-xl bg-slate-100 px-3.5 ring-brand-600 focus-within:ring-2 dark:bg-slate-800">
                    <svg class="h-5 w-5 shrink-0 text-slate-500 dark:text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <label class="sr-only" for="searchQ">{{ __('بحث') }}</label>
                    <input id="searchQ" name="q" type="search" value="{{ request()->routeIs('store.products') ? request('q') : '' }}" class="h-full min-w-0 flex-1 appearance-none border-0 bg-transparent p-0 text-base shadow-none outline-none placeholder:text-slate-500 focus:shadow-none focus:outline-none focus:ring-0 lg:text-lg dark:placeholder:text-slate-400 [&::-webkit-search-cancel-button]:appearance-none" placeholder="{{ __('ابحث عن منتج أو قسم أو ماركة…') }}" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search" data-search-q
                        role="combobox" aria-expanded="false" aria-controls="searchBody" aria-autocomplete="list">
                    <button type="button" class="grid h-7 w-7 shrink-0 place-items-center rounded-full text-slate-500 hover:bg-slate-200 dark:hover:bg-slate-700" data-search-clear aria-label="{{ __('مسح') }}" hidden><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                </div>
                <button type="button" class="hidden shrink-0 rounded-lg border border-slate-200 px-2 py-1 text-xs font-medium text-slate-500 hover:bg-slate-100 lg:block dark:border-slate-700 dark:hover:bg-slate-800" data-search-close aria-label="{{ __('إغلاق') }}">Esc</button>
            </div>
            <input type="hidden" id="searchCat" name="c" value="{{ $curCat !== '' && $navCats->contains('cat', $curCat) ? $curCat : '' }}" data-search-cat>
            @if ($navCats->isNotEmpty())
                <div class="flex gap-1.5 overflow-x-auto px-3 pb-3 [scrollbar-width:none] lg:px-4" role="group" aria-label="{{ __('القسم') }}" data-search-chips>
                    @foreach ([['cat' => '', 'name' => __('كل الأقسام')], ...$navCats->where('parent', '')] as $c)
                        <button type="button" data-chip="{{ $c['cat'] }}" aria-pressed="false" class="shrink-0 rounded-full border border-slate-200 px-3 py-1 text-sm text-slate-600 transition hover:border-slate-400 aria-pressed:border-brand-600 aria-pressed:bg-brand-600 aria-pressed:text-on-brand dark:border-slate-700 dark:text-slate-300">{{ $c['name'] }}</button>
                    @endforeach
                </div>
            @endif
        </form>
        <div id="searchBody" class="min-h-0 flex-1 overflow-y-auto overscroll-contain" data-search-body aria-live="polite" aria-busy="false"></div>
        <a href="{{ $r('products') }}" class="hidden shrink-0 items-center justify-center gap-2 border-t border-slate-200 bg-white px-4 py-3.5 pb-[max(.875rem,env(safe-area-inset-bottom))] text-sm font-bold hover:bg-slate-50 lg:pb-3.5 dark:border-slate-800 dark:bg-slate-900 dark:hover:bg-slate-800/60" data-search-all><span data-search-all-text></span><svg class="h-4 w-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></a>
    </dialog>

    {{-- قائمة الجوال: الأقسام والروابط والوضع الداكن. لوحة سفلية بمقبض سحب (TAS-3950، الافتراضي) أو قائمة جانبية، وزر التاجر البارز في أعلاها --}}
    @php
        $menuD = $store->designed()['menu'];
        $sheet = $menuD['style'] === 'sheet';
        $menuCta = $store->menuCta();
        $menuCats = $navCats->isNotEmpty();
    @endphp
    <dialog id="storeMenu" aria-label="{{ __('القائمة') }}" data-menu-style="{{ $menuD['style'] }}" @class(['overflow-y-auto overscroll-contain bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100',
        'store-sheet m-0 mt-auto h-auto max-h-[88dvh] w-full max-w-none rounded-t-3xl' => $sheet,
        'ms-0 me-auto my-0 h-dvh max-h-none w-[min(20rem,85vw)]' => ! $sheet])>
        @if ($sheet)<div class="sticky top-0 z-10 bg-white pt-2 dark:bg-slate-900" data-sheet-grab><div class="mx-auto h-1.5 w-10 rounded-full bg-slate-300 dark:bg-slate-700" aria-hidden="true"></div></div>@endif
        {{-- رأس القائمة ثابت أعلاها: زر الإغلاق ظاهر مهما مرّر العميل --}}
        <div @class(['sticky z-10 flex items-center justify-between bg-white px-4 py-3 dark:bg-slate-900', 'top-3.5' => $sheet, 'top-0 border-b border-slate-200 dark:border-slate-800' => ! $sheet]) @if ($sheet) data-sheet-grab @endif>
            {{-- شعار المتجر بجوار اسمه (طلب حسن 01/12) --}}
            <a href="{{ $home }}" class="flex min-w-0 items-center gap-2.5" data-menu-brand>@if ($logo)<img src="{{ $logo }}" alt="" @class(['logo-img h-9 w-auto max-w-20 shrink-0 object-contain', 'logo-mono' => $logoMono, 'logo-ink-'.$logoInk => $logoInk && ! $logoMono])>@endif<span class="truncate font-bold">{{ $store->title() }}</span></a>
            <button type="button" class="icon-btn" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        </div>
        <nav class="p-2 text-sm" aria-label="{{ __('الأقسام') }}">
            @if ($menuCta)
                <a href="{{ $menuCta['href'] }}" @if ($menuCta['external']) target="_blank" rel="noopener" @endif @class(['mx-1 mb-2 flex items-center gap-3 rounded-2xl px-4 py-3.5 text-base font-bold shadow-sm', 'bg-accent-600 text-on-accent' => ! $menuCta['bg']]) @if ($menuCta['bg']) style="background:{{ $menuCta['bg'] }};color:{{ $menuCta['fg'] }}" @endif data-menu-cta>
                    <span class="size-2.5 shrink-0 rounded-full bg-current opacity-70" aria-hidden="true"></span>
                    <span class="min-w-0 flex-1 truncate">{{ $menuCta['label'] }}</span>
                    <svg class="h-4 w-4 shrink-0 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </a>
            @endif
            {{-- في اللوحة السفلية تأتي الأقسام أولًا وفروعها تُفتح داخلها --}}
            @if ($sheet && $menuCats)
                <div class="store-cats-menu flex flex-col" data-menu-cats>@include('store.cat-browser')</div>
                <div class="my-2 border-t border-slate-200 dark:border-slate-800"></div>
            @endif
            <a href="{{ $home }}" class="block rounded-xl px-3 py-2.5 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('الرئيسية') }}</a>
            <a href="{{ $r('products') }}" class="block rounded-xl px-3 py-2.5 font-medium hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('كل المنتجات') }}</a>
            @if ($homeSvc)<a href="{{ $r('services') }}" class="block rounded-xl px-3 py-2.5 font-medium hover:bg-slate-100 dark:hover:bg-slate-800" data-services-link>{{ __('طلب صيانة') }}</a>@endif
            @foreach ($topBar as $t)
                <a href="{{ $t['href'] }}" class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 font-medium hover:bg-slate-100 dark:hover:bg-slate-800" @if ($t['external']) target="_blank" rel="noopener" @endif data-menu-top-link>@if ($t['icon'])@include('store.icon', ['icon' => $t['icon'], 'class' => 'h-5 w-5 text-slate-500'])@endif{{ $t['label'] }}</a>
            @endforeach
            @foreach ($menuPages as $np)
                <a href="{{ $np['href'] }}" class="block rounded-xl px-3 py-2.5 font-medium hover:bg-slate-100 dark:hover:bg-slate-800" data-menu-page="{{ $np['slug'] }}">{{ $np['label'] }}</a>
            @endforeach
            @if (! $sheet && $menuCats)
                <div class="mt-2 px-3 pb-1 text-xs font-semibold text-slate-500">{{ __('الأقسام') }}</div>
                <div class="store-cats-menu -mx-0.5 flex flex-col rounded-xl border border-slate-200 dark:border-slate-800" data-menu-cats>@include('store.cat-browser')</div>
            @endif
            <div class="mt-2 border-t border-slate-200 pt-2 dark:border-slate-800">
                @if ($mapsOn)<a href="{{ $r('branches') }}" class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800">{!! $icon('branches', 'h-5 w-5 text-slate-500') !!}{{ __('مواقع الفروع') }}</a>@endif
                <a href="{{ $r('favorites') }}" class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800">{!! $icon('favorites', 'h-5 w-5 text-slate-500') !!}<span class="flex-1">{{ __('المفضلة') }}</span><span data-fav-count class="hidden text-xs text-slate-400 tabular-nums">0</span></a>
                @if ($loginOn || $customer)<a href="{{ $r('orders') }}" @if (! $customer) data-login="{{ $r('orders') }}" @endif class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800">{!! $icon('orders', 'h-5 w-5 text-slate-500') !!}{{ __('طلباتي') }}</a>@endif
                @if ($themeMode === 'toggle')<button type="button" class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2.5 text-start hover:bg-slate-100 dark:hover:bg-slate-800" onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'">{{-- الزر يعرض الوضع الذي ينقل إليه: الداكن في الفاتح، والفاتح في الداكن --}}@if ($ic['theme'] === 'moon'){!! $icon('theme', 'h-5 w-5 text-slate-500 dark:hidden') !!}@include('store.icon', ['icon' => 'sun', 'class' => 'hidden h-5 w-5 text-slate-400 dark:block'])@else{!! $icon('theme', 'h-5 w-5 text-slate-500') !!}@endif<span class="dark:hidden">{{ __('الوضع الداكن') }}</span><span class="hidden dark:inline">{{ __('الوضع الفاتح') }}</span></button>@endif
                {{-- اللغة هنا على الجوال بدل الرأس (TAS-2804) --}}
                @if ($strip['head_lang'] || $strip['lang'])<a href="{{ $switch }}" hreflang="{{ $other }}" lang="{{ $other }}" dir="{{ $other === 'ar' ? 'rtl' : 'ltr' }}" class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800" data-menu-lang>@if ($ic['lang'] === 'flag')@include('store.lang-flag', ['lang' => $other])@else{!! $icon('lang') !!}@endif{{ $other === 'en' ? 'English' : 'العربية' }}</a>@endif
            </div>
        </nav>
    </dialog>

    @if ($navCats->isNotEmpty())
    {{-- بحث متقدم في الأقسام (TAS-2788): كل الأقسام بمسارها، والكتابة تصفّيها بالاسم أو بالمسار، والأسهم وEnter للتنقل --}}
    <dialog id="catSearch" aria-label="{{ __('بحث متقدم في الأقسام') }}" class="store-cat-search mx-auto mt-0 mb-auto flex-col w-full max-w-none overflow-hidden bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/40 backdrop:backdrop-blur-sm open:flex sm:mt-20 sm:w-[min(36rem,calc(100%-2rem))] sm:rounded-2xl dark:bg-slate-900 dark:text-slate-100">
        <div class="flex h-16 shrink-0 items-center gap-3 border-b border-slate-100 px-5 dark:border-slate-800">
            <svg class="h-5 w-5 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h10"/></svg>
            <label class="sr-only" for="catSearchQ">{{ __('ابحث في الأقسام') }}</label>
            <input id="catSearchQ" type="search" class="h-full min-w-0 flex-1 appearance-none border-0 bg-transparent p-0 text-lg shadow-none outline-none placeholder:text-slate-400 focus:shadow-none focus:outline-none focus:ring-0 [&::-webkit-search-cancel-button]:appearance-none" placeholder="{{ __('ابحث في الأقسام…') }}" autocomplete="off" role="combobox" aria-expanded="true" aria-controls="catSearchList" aria-autocomplete="list" data-cat-q>
            <button type="button" class="shrink-0 rounded-md px-2 py-1 text-xs font-medium text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}"><span class="hidden sm:inline">Esc</span><svg class="h-5 w-5 sm:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        </div>
        <ul id="catSearchList" role="listbox" class="max-h-[min(65vh,32rem)] space-y-0.5 overflow-y-auto overscroll-contain p-2" data-cat-list>
            @foreach ($navCats as $c)
                @php $trailText = \Illuminate\Support\Str::beforeLast($c['path'], ' › '); @endphp
                <li role="option" aria-selected="false" class="store-cat-result" data-cat-row data-key="{{ $c['path'] }}">
                    <a href="{{ $r('products', ['c' => $c['cat']]) }}" class="flex items-center gap-3 rounded-xl px-3 py-2 hover:bg-slate-100 dark:hover:bg-slate-800" style="padding-inline-start: {{ 0.75 + min($c['depth'], 4) * 1.25 }}rem" data-indent="{{ 0.75 + min($c['depth'], 4) * 1.25 }}">
                        @include('store.cat-thumb', ['c' => $c, 'class' => 'size-10 rounded-lg'])
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium">{{ $c['name'] }}</span>
                            @if ($c['depth'])<span class="block truncate text-xs text-slate-500" data-cat-trail hidden>{{ $trailText }}</span>@endif
                        </span>
                        @if ($c['children'])<span class="shrink-0 text-[11px] text-slate-400">{{ __('أقسام فرعية: :count', ['count' => $c['children']]) }}</span>@endif
                        <span class="w-8 shrink-0 text-end text-xs text-slate-400 tabular-nums">{{ $c['count'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        <p class="px-5 py-8 text-center text-sm text-slate-500" data-cat-empty hidden>{{ __('لا توجد أقسام تطابق بحثك.') }}</p>
    </dialog>
    <script>
        // متصفح الأقسام: السهم يفتح فروع القسم، والرجوع إلى أبيه، و«بحث متقدم» يفتح نافذة البحث في الأقسام
        (() => {
            const dlg = document.getElementById('catSearch'), q = dlg.querySelector('[data-cat-q]'), rows = [...dlg.querySelectorAll('[data-cat-row]')], none = dlg.querySelector('[data-cat-empty]');
            // تطبيع عربي: بلا تشكيل، والهمزات ألف، والتاء المربوطة هاء، والألف المقصورة ياء
            const norm = (s) => s.toLowerCase().normalize('NFKD').replace(/[\u064B-\u065F\u0670\u0640\u0300-\u036f]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي');
            const keys = rows.map((r) => norm(r.dataset.key));
            let active = -1;
            const shown = () => rows.filter((r) => !r.hidden);
            const mark = (i) => { const list = shown(); active = Math.max(-1, Math.min(list.length - 1, i)); rows.forEach((r) => { const on = r === list[active]; r.setAttribute('aria-selected', on); r.firstElementChild.classList.toggle('bg-slate-100', on); r.firstElementChild.classList.toggle('dark:bg-slate-800', on); }); list[active]?.scrollIntoView({block: 'nearest'}); };
            const filter = () => {
                const terms = norm(q.value.trim()).split(/\s+/).filter(Boolean);
                rows.forEach((r, i) => {
                    r.hidden = !terms.every((t) => keys[i].includes(t));
                    // أثناء البحث: قائمة مسطحة تُظهر مسار كل قسم، وبلا بحث: الشجرة بإزاحة كل مستوى
                    const a = r.firstElementChild; a.style.paddingInlineStart = terms.length ? '0.75rem' : a.dataset.indent + 'rem';
                    r.querySelector('[data-cat-trail]')?.toggleAttribute('hidden', !terms.length);
                });
                none.hidden = shown().length > 0; mark(terms.length ? 0 : -1);
            };
            q.addEventListener('input', filter);
            q.addEventListener('keydown', (e) => {
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); mark(active + (e.key === 'ArrowDown' ? 1 : -1)); }
                else if (e.key === 'Enter' && shown()[Math.max(active, 0)]) { e.preventDefault(); location.href = shown()[Math.max(active, 0)].firstElementChild.href; }
            });
            dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
            document.addEventListener('click', (e) => {
                const step = e.target.closest('[data-cat-open], [data-cat-back]');
                if (step) {
                    const box = step.closest('[data-cat-browser]'), to = step.dataset.catOpen ?? step.dataset.catBack;
                    box.querySelectorAll('[data-cat-panel]').forEach((p) => { p.hidden = p.dataset.catPanel !== to; });
                    box.querySelector(`[data-cat-panel="${CSS.escape(to)}"] a, [data-cat-panel="${CSS.escape(to)}"] button`)?.focus();
                    return;
                }
                if (e.target.closest('[data-cat-search-open]')) {
                    e.target.closest('details')?.removeAttribute('open'); e.target.closest('dialog')?.close();
                    q.value = ''; filter(); dlg.showModal(); q.focus();
                }
            });
            // قائمة الأقسام في الرأس تُغلق بالنقر خارجها أو Esc
            const menu = document.querySelector('[data-cats-menu]');
            if (menu) {
                document.addEventListener('click', (e) => { if (menu.open && !menu.contains(e.target)) menu.open = false; });
                menu.addEventListener('keydown', (e) => { if (e.key === 'Escape') { menu.open = false; menu.querySelector('summary').focus(); } });
            }
        })();
    </script>
    @endif
    <script>
        (() => {
            const dlg = document.getElementById('storeSearch'), menu = document.getElementById('storeMenu');
            const q = dlg.querySelector('[data-search-q]'), cat = dlg.querySelector('[data-search-cat]'), body = dlg.querySelector('[data-search-body]');
            const all = dlg.querySelector('[data-search-all]'), clear = dlg.querySelector('[data-search-clear]'), key = dlg.dataset.recentKey;
            const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
            // تمييز الكلمة المطابقة: المواضع من الخادم بالأحرف (code points) في الاسم كما كُتب
            const hl = (name, ranges) => {
                const ch = [...String(name ?? '')]; let out = '', k = 0;
                for (const [s, l] of ranges || []) { out += esc(ch.slice(k, s).join('')) + '<mark class="bg-transparent font-extrabold text-inherit underline decoration-accent-600 decoration-2 underline-offset-4">' + esc(ch.slice(s, s + l).join('')) + '</mark>'; k = s + l; }
                return out + esc(ch.slice(k).join(''));
            };
            let timer, seq = 0, active = -1, uid = 0;
            const starts = {};
            const recent = () => { try { return JSON.parse(localStorage.getItem(key)) || []; } catch { return []; } };
            const remember = (t) => { t = t.trim(); if (!t) return; try { localStorage.setItem(key, JSON.stringify([t, ...recent().filter((x) => x.toLowerCase() !== t.toLowerCase())].slice(0, 8))); } catch {} };
            const opt = 'data-opt role="option" aria-selected="false"';
            const rowCls = 'flex items-center gap-3 rounded-xl px-2 py-2 hover:bg-slate-100 aria-selected:bg-slate-100 dark:hover:bg-slate-800 dark:aria-selected:bg-slate-800';
            const section = (title, inner, extra = '') => `<section class="px-3 py-3 lg:px-4"><div class="mb-1.5 flex items-center justify-between gap-2 px-2"><h3 class="text-xs font-bold text-slate-500 dark:text-slate-400">${esc(title)}</h3>${extra}</div>${inner}</section>`;
            const thumb = (img, name, cls, icon) => `<span class="${cls} grid shrink-0 place-items-center overflow-hidden bg-slate-100 text-sm font-bold text-slate-400 dark:bg-slate-800">${img ? `<img src="${esc(img)}" alt="" loading="lazy" class="h-full w-full object-cover" onerror="this.remove()">` : icon ? `<span class="grid h-full w-full place-items-center text-slate-700 dark:text-slate-200">${icon}</span>` : esc([...String(name)][0] || '')}</span>`;
            const product = (p) => `<a href="${esc(p.url)}" id="so${++uid}" ${opt} class="${rowCls}">${thumb(p.img, p.name, 'h-14 w-14 rounded-lg')}`
                + `<span class="min-w-0 flex-1"><span class="line-clamp-2 text-sm font-medium leading-5">${hl(p.name, p.hl)}</span><span class="mt-0.5 flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400"><span class="truncate">${esc(p.category)}</span>`
                + `${p.out ? `<span class="shrink-0 rounded-full bg-red-50 px-1.5 font-semibold text-red-700 dark:bg-red-950 dark:text-red-300">${esc(__('نفد'))}</span>` : `<span class="shrink-0">· ${esc(__('متوفر'))}</span>`}</span></span>`
                + `<span class="shrink-0 text-sm font-bold tabular-nums">${esc(p.price)}</span></a>`;
            const products = (items) => `<div role="listbox" aria-label="${esc(__('المنتجات'))}" class="space-y-0.5">${items.map(product).join('')}</div>`;
            const catRow = (c) => `<a href="${esc(c.url)}" id="so${++uid}" ${opt} class="${rowCls}">${thumb(c.img, c.name, 'h-10 w-10 rounded-lg', c.icon)}<span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium">${hl(c.name, c.hl)}</span>${c.path && c.path !== c.name ? `<span class="block truncate text-xs text-slate-500">${esc(c.path)}</span>` : ''}</span><span class="shrink-0 text-xs tabular-nums text-slate-500">${esc(c.count)}</span></a>`;
            const brandRow = (b) => `<a href="${esc(b.url)}" id="so${++uid}" ${opt} class="${rowCls}"><span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-slate-100 dark:bg-slate-800"><svg class="h-5 w-5 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.6 13.4l-7.2 7.2a2 2 0 01-2.8 0L3 13V3h10l7.6 7.6a2 2 0 010 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg></span><span class="min-w-0 flex-1 truncate text-sm font-medium">${hl(b.name, b.hl)}</span><span class="shrink-0 text-xs text-slate-500">${esc(__(':n منتج').replace(':n', b.count))}</span></a>`;
            const catGrid = (cats) => `<div class="grid grid-cols-4 gap-x-2 gap-y-3 px-1 sm:grid-cols-6 lg:grid-cols-4">${cats.map((c) => `<a href="${esc(c.url)}" id="so${++uid}" ${opt} class="flex flex-col items-center gap-1.5 rounded-xl p-1.5 text-center hover:bg-slate-100 aria-selected:bg-slate-100 dark:hover:bg-slate-800 dark:aria-selected:bg-slate-800">${thumb(c.img, c.name, 'h-16 w-16 rounded-2xl', c.icon)}<span class="line-clamp-2 text-xs font-medium leading-4">${esc(c.name)}</span></a>`).join('')}</div>`;
            const showAll = (data) => {
                const on = !data.start && data.total > 0;
                all.href = data.url; all.classList.toggle('hidden', !on); all.classList.toggle('flex', on);
                dlg.querySelector('[data-search-all-text]').textContent = __('عرض كل النتائج (:n)').replace(':n', data.total);
            };
            const paintBody = (html, expanded) => { uid = 0; body.innerHTML = html; active = -1; q.setAttribute('aria-expanded', String(expanded)); q.removeAttribute('aria-activedescendant'); body.scrollTop = 0; };

            // قبل الكتابة: عمليات البحث الأخيرة، والأقسام بصورها، والأكثر مبيعًا
            function renderStart(data) {
                const r = recent();
                const recentHtml = r.length ? section(__('عمليات البحث الأخيرة'), `<div class="flex flex-wrap gap-2 px-1">${r.map((t) => `<button type="button" id="so${++uid}" ${opt} data-term="${esc(t)}" class="inline-flex max-w-full items-center gap-1.5 rounded-full border border-slate-200 px-3 py-1.5 text-sm hover:bg-slate-100 aria-selected:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800 dark:aria-selected:bg-slate-800"><svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><span class="truncate">${esc(t)}</span></button>`).join('')}</div>`,
                    `<button type="button" class="text-xs font-semibold text-slate-500 underline-offset-2 hover:underline" data-recent-clear>${esc(__('مسح'))}</button>`) : '';
                const catsHtml = !cat.value && data.cats?.length ? section(__('تسوّق حسب القسم'), catGrid(data.cats)) : '';
                const popHtml = data.items?.length ? section(cat.value ? __('من هذا القسم') : __('الأكثر مبيعًا'), products(data.items)) : '';
                const lead = recentHtml + catsHtml;
                // سطح المكتب: عمودان (البحث الأخير والأقسام، والأكثر مبيعًا)
                paintBody((lead && popHtml ? `<div class="lg:grid lg:grid-cols-2"><div class="border-slate-200 lg:border-e dark:border-slate-800">${lead}</div><div>${popHtml}</div></div>` : lead + popHtml) || `<p class="px-6 py-10 text-center text-sm text-slate-500">${esc(__('اكتب اسم المنتج أو العلامة التجارية.'))}</p>`, false);
                showAll(data);
            }
            async function start() {
                const id = ++seq, c = cat.value;
                if (!starts[c]) {
                    const url = new URL(dlg.dataset.searchUrl, location.href); if (c) url.searchParams.set('c', c);
                    try { starts[c] = await (await fetch(url, {headers: {Accept: 'application/json'}})).json(); } catch { return; }
                }
                if (id === seq) renderStart(starts[c]);
            }
            function renderResults(data, term) {
                if (!data.total) {
                    const tips = `<div class="px-6 pb-4 pt-10 text-center"><span class="mx-auto mb-3 grid h-14 w-14 place-items-center rounded-full bg-slate-100 dark:bg-slate-800"><svg class="h-7 w-7 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5M8.5 8.5l5 5M13.5 8.5l-5 5"/></svg></span>`
                        + `<p class="font-bold">${esc(__('لا توجد نتائج لـ «:q»').replace(':q', term))}</p><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">${esc(__('تأكد من الكتابة، أو جرّب كلمة أعم أو اسم الماركة.'))}</p>`
                        + (cat.value ? `<button type="button" class="mt-4 rounded-full border border-slate-300 px-4 py-1.5 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" data-chip-all>${esc(__('البحث في كل الأقسام'))}</button>` : '') + '</div>';
                    const side = (data.cats?.length ? section(__('الأقسام'), data.cats.map(catRow).join('')) : '') + (data.brands?.length ? section(__('الماركات'), data.brands.map(brandRow).join('')) : '');
                    paintBody(tips + side + (data.suggest?.length ? section(__('قد يعجبك'), products(data.suggest)) : ''), false);
                    showAll(data);
                    return;
                }
                const side = (data.cats?.length ? section(__('الأقسام'), data.cats.map(catRow).join('')) : '') + (data.brands?.length ? section(__('الماركات'), data.brands.map(brandRow).join('')) : '');
                const note = data.fuzzy ? `<p class="mx-5 mt-3 rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">${esc(__('لا توجد نتائج مطابقة تمامًا، وهذه أقرب النتائج.'))}</p>` : '';
                const main = section(__('المنتجات') + ` (${data.total})`, products(data.items));
                paintBody(side
                    ? `<div class="lg:grid lg:min-h-full lg:grid-cols-[minmax(0,20rem)_minmax(0,1fr)]"><div class="border-slate-200 max-lg:border-b lg:border-e dark:border-slate-800">${side}</div><div>${note}${main}</div></div>`
                    : note + main, true);
                showAll(data);
            }
            async function run() {
                const term = q.value.trim(); clear.hidden = !q.value;
                if (!term) return start();
                const id = ++seq;
                const url = new URL(dlg.dataset.searchUrl, location.href); url.searchParams.set('q', term); if (cat.value) url.searchParams.set('c', cat.value);
                body.setAttribute('aria-busy', 'true');
                let data; try { data = await (await fetch(url, {headers: {Accept: 'application/json'}})).json(); } catch { return; } finally { if (id === seq) body.setAttribute('aria-busy', 'false'); }
                if (id === seq) renderResults(data, term); // نتيجة طلب أقدم تُهمل
            }
            const open = () => { if (!dlg.open) dlg.showModal(); document.documentElement.classList.add('overflow-hidden'); q.focus(); q.select(); run(); };
            dlg.addEventListener('close', () => document.documentElement.classList.remove('overflow-hidden'));
            // بالتفويض: أزرار الشريط السفلي تأتي بعد هذا السكربت في آخر الصفحة
            document.addEventListener('click', (e) => {
                if (e.target.closest('[data-search-open]')) open();
                else if (e.target.closest('[data-menu-open]')) { menu.showModal(); document.documentElement.classList.add('overflow-hidden'); }
            });
            // الصفحة خلف القائمة لا تتحرك وهي مفتوحة (على iPhone كان التمرير يحرّك الصفحة فتبدو القائمة معلقة)
            menu.addEventListener('close', () => document.documentElement.classList.remove('overflow-hidden'));
            // اللوحة السفلية (TAS-3950): سحب المقبض أو الرأس إلى الأسفل يغلقها، وسحب قصير يعيدها مكانها
            if (menu.classList.contains('store-sheet')) {
                let y0 = null, dy = 0;
                menu.querySelectorAll('[data-sheet-grab]').forEach((g) => g.addEventListener('touchstart', (e) => { y0 = e.touches[0].clientY; dy = 0; menu.style.transition = 'none'; }, {passive: true}));
                menu.addEventListener('touchmove', (e) => { if (y0 === null) return; dy = Math.max(0, e.touches[0].clientY - y0); menu.style.transform = `translateY(${dy}px)`; }, {passive: true});
                menu.addEventListener('touchend', () => {
                    if (y0 === null) return; y0 = null; menu.style.transition = 'transform .2s ease';
                    if (dy > 90) { menu.style.transform = 'translateY(100%)'; setTimeout(() => { menu.close(); menu.style.transform = ''; menu.style.transition = ''; }, 200); } else menu.style.transform = '';
                });
            }
            // النقر خارج اللوحة يغلقها
            [dlg, menu].forEach((d) => d.addEventListener('click', (e) => { if (e.target === d) d.close(); }));
            dlg.querySelectorAll('[data-search-close]').forEach((b) => b.addEventListener('click', () => dlg.close()));
            clear.addEventListener('click', () => { q.value = ''; run(); q.focus(); });
            document.addEventListener('keydown', (e) => {
                const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName) || e.target.isContentEditable;
                if ((e.key === '/' && !typing) || ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k')) { e.preventDefault(); open(); }
            });
            body.addEventListener('click', (e) => {
                const t = e.target.closest('[data-term]');
                if (t) { q.value = t.dataset.term; remember(q.value); run(); q.focus(); return; }
                if (e.target.closest('[data-recent-clear]')) { try { localStorage.removeItem(key); } catch {} start(); q.focus(); return; }
                if (e.target.closest('[data-chip-all]')) { cat.value = ''; paint(); run(); q.focus(); return; }
                if (e.target.closest('a[data-opt]')) remember(q.value);
            });
            dlg.querySelector('[data-search-form]').addEventListener('submit', (e) => { if (!q.value.trim() && !cat.value) e.preventDefault(); else remember(q.value); });
            all.addEventListener('click', () => remember(q.value));
            function mark(i) {
                const rows = [...body.querySelectorAll('[data-opt]')]; if (!rows.length) return;
                active = i < 0 ? -1 : Math.min(rows.length - 1, i);
                rows.forEach((r, k) => r.setAttribute('aria-selected', String(k === active)));
                if (active < 0) { q.removeAttribute('aria-activedescendant'); return; }
                q.setAttribute('aria-activedescendant', rows[active].id); rows[active].scrollIntoView({block: 'nearest'});
            }
            q.addEventListener('input', () => { active = -1; clear.hidden = !q.value; clearTimeout(timer); timer = setTimeout(run, 160); });
            const chips = [...dlg.querySelectorAll('[data-chip]')], paint = () => chips.forEach((c) => c.setAttribute('aria-pressed', String(c.dataset.chip === cat.value)));
            chips.forEach((c) => c.addEventListener('click', () => { cat.value = c.dataset.chip; paint(); cat.dispatchEvent(new Event('change')); }));
            paint();
            cat.addEventListener('change', () => { run(); q.focus(); });
            q.addEventListener('keydown', (e) => {
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); mark(active + (e.key === 'ArrowDown' ? 1 : -1)); }
                // Enter على خيار مظلل يفتحه، وإلا يرسل النموذج إلى صفحة النتائج
                else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); body.querySelectorAll('[data-opt]')[active]?.click(); }
            });
        })();
    </script>

    @if (session('status'))<div class="mx-auto mt-4 w-full max-w-none px-4 lg:px-8 2xl:px-12"><div class="rounded-xl border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900">{{ session('status') }}</div></div>@endif

    <main @class(['mx-auto w-full max-w-none flex-1 px-4 lg:px-8 2xl:px-12', 'py-6' => ! $embed, 'pt-4 pb-6' => $embed])>
        @yield('content')
    </main>

    @unless ($embed || $bare)@include('store.footer')@endunless
    @if ($fit)@include('store.fit-footer')@endif
    {{-- شريط المقارنة و«شوهدت مؤخرًا» (TAS-2936) --}}
    @unless ($embed || $bare)@include('store.compare-tray', ['compare' => $compare ?? null])@endunless
    @if ($pdpOpen !== 'page')@include('store.product-panel', ['mode' => $pdpOpen])@endif
    {{-- آخر عنصر في الصفحة وملتصق بأسفلها (sticky): ‏fixed يرتفع إلى وسط الشاشة في Safari على iOS 26 أثناء التمرير (طلب حسن #45) --}}
    @if ($bnav['on'])@include('store.bottom-nav')@endif

    @if ($store->pickup)
        <dialog id="pickupDlg" aria-labelledby="pickupTitle" class="m-auto w-[min(30rem,calc(100%-2rem))] rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div><h2 id="pickupTitle" class="text-lg font-bold">{{ __('اختر فرع الاستلام') }}</h2><p data-pk-hint class="text-xs text-slate-500"></p></div>
                <button type="button" class="icon-btn text-xl" data-pk-close aria-label="{{ __('إغلاق') }}">×</button>
            </div>
            <ul data-pk-list class="max-h-[65vh] space-y-2 overflow-y-auto p-4"></ul>
        </dialog>
    @endif

    {{-- «نبّهني عند التوفر» للزائر (TAS-2781): جوال أو بريد --}}
    {{-- نافذة الدخول (TAS-2782): من أي صفحة بدل التحويل إلى /login، ثم يكمل العميل في مكانه --}}
    @if (($loginOn ?? false) && ! $customer && ! request()->routeIs('store.login'))
        <dialog id="loginDlg" aria-labelledby="loginTitle" class="m-auto w-[min(28rem,calc(100%-2rem))] rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100">
            <div class="relative p-6 sm:p-7">
                <button type="button" class="icon-btn absolute end-3 top-3" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                @include('store.login-card', ['dialog' => true, 'next' => ''])
            </div>
        </dialog>
    @endif

    <dialog id="notifyDlg" aria-labelledby="notifyTitle" class="m-auto w-[min(26rem,calc(100%-2rem))] rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100">
        <form method="dialog" data-notify-form class="space-y-4 p-5">
            <div class="flex items-start justify-between gap-3">
                <div><h2 id="notifyTitle" class="text-lg font-bold">{{ __('نبّهني عند التوفر') }}</h2><p class="mt-1 text-sm text-slate-500">{{ __('نرسل لك رسالة واحدة فيها رابط المنتج حين يعود متوفرًا.') }}</p></div>
                <button type="button" class="icon-btn shrink-0" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
            </div>
            <div data-via="phone"><label class="label" for="nt-phone">{{ __('رقم الجوال') }}</label>@include('store.phone-input', ['id' => 'nt-phone'])</div>
            <div data-via="email" class="hidden"><label class="label" for="nt-email">{{ __('البريد الإلكتروني') }}</label><input id="nt-email" type="email" class="input" dir="ltr" placeholder="name@example.com" autocomplete="email" maxlength="150"></div>
            <button type="button" class="text-sm underline" data-via-switch>{{ __('أفضّل البريد الإلكتروني') }}</button>
            <p data-notify-error role="alert" class="hidden text-sm text-rose-600"></p>
            <button type="submit" class="btn btn-primary w-full !py-3">{{ __('سجّل طلب التنبيه') }}</button>
        </form>
    </dialog>

    @includeWhen($popups && ! $embed && ! $fit, 'store.popups')

    <div id="storeToast" role="status" aria-live="polite" class="pointer-events-none fixed inset-x-0 bottom-4 z-50 hidden justify-center px-4">
        <div class="pointer-events-auto flex items-center gap-3 rounded-xl bg-slate-900 px-4 lg:px-8 2xl:px-12 py-3 text-sm text-white shadow-2xl dark:bg-white dark:text-slate-900"><span data-text></span><a href="{{ $r('cart') }}" class="font-bold underline">{{ __('عرض السلة') }}</a></div>
    </div>

    @include('store.bnav-css')
    <style>
        /* في طبقة components حتى تتغلب عليها أدوات Tailwind (md:hidden وmax-sm:hidden) */
        @layer components {
            .icon-btn { display: inline-flex; align-items: center; justify-content: center; min-width: 2.5rem; height: 2.5rem; padding: 0 .5rem; border-radius: .75rem; }
            /* بمتغيرات المظهر: يبقى المرور ظاهرًا على رأس بلون المنشأة (TAS-2731) */
            .icon-btn:hover { background: var(--color-slate-100); }
            .dark .icon-btn:hover { background: var(--color-slate-800); }
            /* زر اللغة يعكس لونيه عند المرور (طلب حسن 01/12) */
            .icon-btn.lang-btn { border: 1px solid transparent; transition: background-color .15s, color .15s; }
            .icon-btn.lang-btn:hover { background: var(--color-slate-900); color: var(--color-white); }
            .dark .icon-btn.lang-btn:hover { background: var(--color-white); color: var(--color-slate-900); }
        }
        /* ما فوق الشريط يرتفع بقدره: الصفحة وزر واتساب وأزرار صفحة المنتج والتنبيه */
        /* --bnav-h يكتبه شريط التنقل نفسه حسب ارتفاعه وشكله (store.bottom-nav) */
        @media (max-width: 1023.98px) {
            body:has(main [data-bottom-bar]) .store-wa-float { bottom: calc(var(--buybar-h, 4.5rem) + 1rem); }
            body:has(main [data-bottom-bar]) #storeToast { bottom: calc(var(--buybar-h, 4.5rem) + 1rem); }
            body:has(> [data-bnav]) .store-wa-float { bottom: calc(var(--bnav-h) + 1rem); }
            body:has(> [data-bnav]) [data-bottom-bar] { bottom: calc(var(--bnav-h) + var(--bb-gap, 0px)); }
            body:has(> [data-bnav]) #storeToast { bottom: calc(var(--bnav-h) + 1rem); }
            body:has(> [data-bnav]):has(main [data-bottom-bar]) :is(.store-wa-float, #storeToast) { bottom: calc(var(--bnav-h) + var(--bb-gap, 0px) + var(--buybar-h, 4.5rem) + 1rem); }
        }
        /* القلب ممتلئ حين يكون الصنف في المفضلة (خارج الطبقة ليغلب لون الأدوات) */
        [data-fav][aria-pressed="true"] { color: rgb(15 23 42); }
        .dark [data-fav][aria-pressed="true"] { color: #fff; }
        [data-fav][aria-pressed="true"] svg { fill: currentColor; }
    </style>
    <script>
        // قائمة الحساب تُغلق بالنقر خارجها أو بـ Esc
        document.addEventListener('click', e => document.querySelectorAll('details[data-account][open]').forEach(d => d.contains(e.target) || d.removeAttribute('open')));
        document.addEventListener('keydown', e => e.key === 'Escape' && document.querySelectorAll('details[data-account][open]').forEach(d => d.removeAttribute('open')));
    // السلة على جهاز العميل: {مفتاح السطر: الكمية}، والأسعار تُحسب على الخادم عند العرض والطلب.
    // المفتاح رقم الصنف، أو «رقم~بصمة» لسطر بخيارات أو ملاحظة (TAS-2786) وتفاصيله في KEY.x: {mods, note, label, plus}
    // بيانات المنتج لأحداث التسويق (TAS-4162): من [data-ti] في البطاقات والصفحة، ومن window.storeItems (السلة وإتمام الطلب)، بالمعرّف الرقمي أو العام
    window.storeItems = window.storeItems || {};
    window.storeItem = (id, qty = 1) => {
        let t = window.storeItems[id];
        if (!t) for (const el of document.querySelectorAll('[data-ti]')) { try { const x = JSON.parse(el.dataset.ti); if (String(x.n) === String(id) || x.id === String(id)) { t = x; break; } } catch (e) {} }
        return {id: String(t?.id ?? id), name: t?.name, price: t?.price, category: t?.category, qty};
    };
    window.Cart = (() => {
        const KEY = 'store.cart.' + @json($store->slug), XKEY = KEY + '.x', GKEY = KEY + '.gift', EMBED = @json($embed) && window.parent !== window;
        const json = (k, d) => { try { return JSON.parse(localStorage.getItem(k) || 'null') || d; } catch { return d; } };
        const read = () => json(KEY, {});
        const extras = () => json(XKEY, {});
        const pid = key => parseInt(key, 10);
        const write = c => {
            localStorage.setItem(KEY, JSON.stringify(c));
            const x = extras(); Object.keys(x).forEach(k => { if (!(k in c)) delete x[k]; }); localStorage.setItem(XKEY, JSON.stringify(x));
            if (!Object.keys(c).length) localStorage.removeItem(GKEY);
            badge(); sync();
        };
        // السلة المتروكة (TAS-2754): سلة العميل الداخل تُحفظ في الخادم بعد كل تغيير (مرة كل ثانيتين على الأكثر)
        const SYNC = @json(($cartSync ?? false) ? $r('cart.sync') : null);
        let st = null;
        function sync() {
            if (!SYNC) return;
            clearTimeout(st);
            st = setTimeout(() => fetch(SYNC, {method: 'POST', keepalive: true, headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
                body: JSON.stringify({items: lines().map(l => ({product_id: l.id, quantity: l.qty, key: l.key, ...(l.mods.length || l.form ? {modifiers: l.mods, label: l.label, plus: l.plus} : {}), ...(l.note ? {note: l.note} : {}), ...(l.form ? {form: l.form} : {})}))})}).catch(() => {}), 2000);
        }
        const count = () => Object.values(read()).reduce((s, q) => s + (+q || 0), 0);
        const ofProduct = (c, id) => Object.entries(c).filter(([k]) => pid(k) === +id).reduce((s, [, q]) => s + (+q || 0), 0);
        function lineKey(id, e) {
            if (!e || (!e.mods?.length && !e.note && !e.form)) return String(id);
            let h = 5381; for (const ch of JSON.stringify([[...e.mods || []].sort((a, b) => a - b), e.note || '', ...(e.form ? [e.form] : [])])) h = ((h << 5) + h + ch.charCodeAt(0)) >>> 0;
            return id + '~' + h.toString(36);
        }
        function badge() {
            const n = count();
            document.querySelectorAll('[data-cart-count]').forEach(b => { b.textContent = n; b.classList.toggle('hidden', !n); });
            // بطاقات المشهد بالتمرير: «أضف للسلة» قبل الإضافة، وبعدها حذف (أو إنقاص فوق الواحد) والعدد وزيادة (طلب حسن، chat:59834)
            const ws = document.querySelectorAll('[data-stepper]');
            if (ws.length) { const c = read(); ws.forEach(w => { const q = ofProduct(c, w.dataset.stepper); w.querySelector('[data-step-add]').hidden = !!q; w.querySelector('[data-step-ctl]').hidden = !q; w.querySelector('[data-cart-qty]').textContent = q; w.querySelector('[data-step-trash]').toggleAttribute('hidden', q > 1); w.querySelector('[data-step-minus]').toggleAttribute('hidden', q <= 1); }); }
        }
        // extra = {mods: [أرقام الخيارات], note, label: نص الخيارات, plus: زيادة السعر للوحدة}
        function add(id, qty = 1, stock = null, extra = null) {
            const c = read(), key = lineKey(id, extra);
            if (stock !== null && ofProduct(c, id) + qty > stock) { toast(stock > 0 ? __('المتوفر :n فقط').replace(':n', stock) : __('نفدت الكمية')); return false; }
            if (key !== String(id)) { const x = extras(); x[key] = {mods: extra.mods || [], note: extra.note || '', label: extra.label || '', plus: +extra.plus || 0, ...(extra.form ? {form: extra.form} : {})}; localStorage.setItem(XKEY, JSON.stringify(x)); }
            c[key] = (c[key] || 0) + qty; write(c);
            window.storeTrack?.('add_to_cart', {items: [window.storeItem(id, qty)]}); // أدوات التسويق (TAS-4162)
            // داخل اللوحة أو النافذة (TAS-2925): الصفحة الأصلية تعرض التنبيه وتغلقها
            if (EMBED) parent.postMessage({type: 'store:added', text: __('أُضيف إلى السلة')}, location.origin); else toast(__('أُضيف إلى السلة'));
            return true;
        }
        function set(key, qty) { const c = read(), was = +c[key] || 0; if (qty > 0) c[key] = qty; else delete c[key]; write(c); if (qty < was) window.storeTrack?.('remove_from_cart', {items: [window.storeItem(pid(key), was - Math.max(0, qty))]}); }
        // أسطر السلة بتفاصيلها، وجسم الطلب للخادم
        const lines = () => { const x = extras(); return Object.entries(read()).map(([key, q]) => ({key, id: pid(key), qty: +q, mods: [], note: '', label: '', plus: 0, ...(x[key] || {})})); };
        const items = () => lines().map(l => ({product_id: l.id, quantity: l.qty, key: l.key, ...(l.mods.length ? {modifiers: l.mods} : {}), ...(l.note ? {note: l.note} : {}), ...(l.form ? {form: l.form} : {})}));
        const gift = g => { if (g === undefined) return json(GKEY, null); g ? localStorage.setItem(GKEY, JSON.stringify(g)) : localStorage.removeItem(GKEY); };
        let t = null;
        function toast(text) {
            const el = document.getElementById('storeToast');
            el.querySelector('[data-text]').textContent = text; el.classList.remove('hidden'); el.classList.add('flex');
            clearTimeout(t); t = setTimeout(() => { el.classList.add('hidden'); el.classList.remove('flex'); }, 2600);
        }
        document.addEventListener('click', e => {
            const b = e.target.closest('[data-add]');
            if (b) { e.preventDefault(); add(+b.dataset.add, 1, b.dataset.stock === '' || b.dataset.stock === undefined ? null : +b.dataset.stock); }
            // إنقاص واحد من السطر البسيط للمنتج، وإلا من آخر سطر له
            const d = e.target.closest('[data-step-dec]');
            if (d) { e.preventDefault(); const c = read(), id = +d.dataset.stepDec, key = String(id) in c ? String(id) : Object.keys(c).filter(k => pid(k) === id).pop(); if (key) set(key, (+c[key] || 0) - 1); }
        });
        badge();
        // السلة تتغير من صفحة أخرى أو من اللوحة الجانبية (TAS-2925)
        addEventListener('storage', e => { if (e.key === KEY) badge(); });
        // أول صفحة بعد الدخول: ما في الجهاز يُحفظ في الحساب
        if (SYNC && count() && !sessionStorage.getItem(KEY + '.synced')) { sessionStorage.setItem(KEY + '.synced', '1'); sync(); }
        // عرض الكمية التالي لسطر السلة (TAS-3959): «أضف 1 واحصل على العرض: 2 بـ 159»، والعرض نفسه لا ينكسر بين سطرين
        const dealText = d => {
            const t = __('أضف :n واحصل على العرض: :qty بـ :total').replace(':n', d.add), i = t.indexOf(':qty'), e = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
            return e(t.slice(0, i)) + `<bdi class="whitespace-nowrap">${e(t.slice(i).replace(':qty', d.qty).replace(':total', (+d.total).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' ' + window.CUR))}</bdi>`;
        };
        return {read, write, add, set, count, badge, lines, items, gift, pid, ofProduct, dealText, clear: () => { localStorage.removeItem(KEY); localStorage.removeItem(XKEY); localStorage.removeItem(GKEY); badge(); }, toast};
    })();

    // الخيارات على البطاقة (TAS-2841): اختيار لون أو مقاس يغيّر الصورة والسعر، ومع خيار واحد يصير الزر «أضف للسلة» لذلك المتغير
    // والتبديل بمرور المؤشر حين يختاره التاجر (TAS-2936)؛ على اللمس يبقى الضغط
    const pickSwatch = sw => {
        const card = sw.closest('[data-card-variants]'), v = JSON.parse(card.dataset.cardVariants)[sw.dataset.swatch];
        if (!v) return;
        card.querySelectorAll('[data-swatch]').forEach(b => b.setAttribute('aria-checked', b === sw ? 'true' : 'false'));
        const img = card.querySelector('[data-card-img]');
        if (img && v.img) img.src = v.img;
        card.querySelector('[data-card-price]').textContent = v.price;
        card.querySelector('[data-card-from]')?.remove();
        const was = card.querySelector('[data-card-was]');
        was.textContent = v.was || ''; was.classList.toggle('hidden', !v.was);
        const out = v.stock !== null && v.stock <= 0, text = out ? __('نفدت الكمية') : v.add ? __('أضف للسلة') : __('اختر الخيارات');
        card.querySelectorAll('[data-card-cart]').forEach(b => {
            if (b.tagName === 'A') b.href = v.url;
            // العداد (TAS-4280) يتبع المنتج المختار: زر الزيادة والإنقاص والعدد
            const w = b.closest('[data-stepper]');
            if (w && v.add) { w.dataset.stepper = v.add; w.querySelector('[data-step-dec]').dataset.stepDec = v.add; w.querySelector('[data-cart-qty]').dataset.cartQty = v.add; Object.assign(w.querySelector('[data-step-inc]').dataset, {add: v.add, stock: v.stock === null ? '' : v.stock}); } else if (w) w.dataset.stepper = '0';
            if (v.add && !out) { b.dataset.add = v.add; b.dataset.stock = v.stock === null ? '' : v.stock; b.classList.replace('btn-ghost', 'btn-primary'); } else delete b.dataset.add;
            b.classList.toggle('opacity-50', out); b.classList.toggle('pointer-events-none', out);
            const label = b.querySelector('[data-card-cart-label]');
            label ? label.textContent = text : b.setAttribute('aria-label', text);
        });
        window.Cart?.badge();
    };
    document.addEventListener('click', e => { const sw = e.target.closest('[data-swatch]'); if (sw) pickSwatch(sw); });
    document.addEventListener('pointerover', e => {
        const sw = e.pointerType === 'mouse' && e.target.closest('[data-sw-hover] [data-swatch]');
        if (sw && sw.getAttribute('aria-checked') !== 'true') pickSwatch(sw);
    });

    // المفضلة (TAS-2776): للعميل في حسابه، وللزائر على جهازه ثم تُدمج في حسابه عند الدخول. الأزرار [data-fav=<معرّف الصنف>]
    window.Fav = (() => {
        const KEY = 'store.fav.' + @json($store->slug), SERVER = @json($favIds ?? null), LOGGED = SERVER !== null;
        const URL_TOGGLE = @json($r('favorite')), URL_SYNC = @json($r('favorites.sync'));
        const local = () => { try { const v = JSON.parse(localStorage.getItem(KEY) || '[]'); return Array.isArray(v) ? v : []; } catch { return []; } };
        let ids = LOGGED ? SERVER.slice() : local();
        const post = (url, body) => fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}, body: JSON.stringify(body)})
            .then(r => r.ok ? r.json() : Promise.reject(r));
        const has = pid => ids.includes(pid);
        function paint() {
            document.querySelectorAll('[data-fav]').forEach(b => {
                const on = has(b.dataset.fav);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
                b.setAttribute('aria-label', on ? __('إزالة من المفضلة') : __('أضف إلى المفضلة'));
                b.title = b.getAttribute('aria-label');
            });
            document.querySelectorAll('[data-fav-count]').forEach(c => { c.textContent = ids.length; c.classList.toggle('hidden', !ids.length); });
        }
        function set(next) { ids = next; if (!LOGGED) localStorage.setItem(KEY, JSON.stringify(ids)); paint(); document.dispatchEvent(new CustomEvent('fav:change', {detail: ids})); }
        async function toggle(pid) {
            const on = !has(pid), before = ids;
            set(on ? [pid, ...ids] : ids.filter(x => x !== pid));
            if (on) window.storeTrack?.('add_to_wishlist', {items: [window.storeItem(pid)]}); // أدوات التسويق (TAS-4162)
            Cart.toast(on ? __('أُضيف إلى المفضلة') : __('أُزيل من المفضلة'));
            if (LOGGED) { try { set((await post(URL_TOGGLE, {product: pid, on})).ids); } catch { set(before); Cart.toast(__('تعذّر الحفظ — حاول مرة أخرى')); } }
        }
        document.addEventListener('click', e => { const b = e.target.closest('[data-fav]'); if (b) { e.preventDefault(); toggle(b.dataset.fav); } });
        // اختيار منتج من قائمة (select_item، TAS-4162)
        document.addEventListener('click', e => { const a = e.target.closest('[data-product-link]'), card = a?.closest('[data-ti]'); if (card) try { const t = JSON.parse(card.dataset.ti); window.storeTrack?.('select_item', {list: document.querySelector('[data-ti-list]')?.dataset.tiList, items: [{id: t.id, name: t.name, price: t.price, qty: 1}]}); } catch (err) {} });
        // بعد الدخول: ما حُفظ على الجهاز يُدمج في الحساب ثم يُمسح من الجهاز
        if (LOGGED && local().length) post(URL_SYNC, {ids: local()}).then(d => { localStorage.removeItem(KEY); set(d.ids); }).catch(() => {});
        paint();
        return {ids: () => ids.slice(), has, toggle, logged: LOGGED, paint};
    })();

    // «نبّهني عند التوفر» (TAS-2781): أزرار [data-notify=<معرّف الصنف>]؛ العميل الداخل يُسجَّل بجواله مباشرة، والزائر يكتب جواله أو بريده
    window.Notify = (() => {
        const KEY = 'store.alert.' + @json($store->slug), CONTACT = 'store.alert.contact', SERVER = @json($alertIds ?? null), LOGGED = SERVER !== null;
        const URL = @json($r('stock-alert')), dlg = document.getElementById('notifyDlg'), form = dlg.querySelector('[data-notify-form]');
        const BELL = '<svg class="me-1.5 inline h-4 w-4 align-[-3px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>';
        const local = () => { try { const v = JSON.parse(localStorage.getItem(KEY) || '[]'); return Array.isArray(v) ? v : []; } catch { return []; } };
        let ids = LOGGED ? SERVER.slice() : local(), pending = null, via = 'phone';
        const has = pid => ids.includes(pid);
        function paint() {
            document.querySelectorAll('[data-notify]').forEach(b => {
                const on = has(b.dataset.notify);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
                // البطاقة ضيقة على الجوال: نص مختصر
                const short = b.hasAttribute('data-notify-short');
                b.innerHTML = BELL + (on ? (short ? __('سننبّهك') : __('سننبّهك عند التوفر')) : (short ? __('نبّهني بالتوفر') : __('نبّهني عند التوفر')));
            });
            document.dispatchEvent(new CustomEvent('notify:change'));
        }
        function done(pid, list) {
            ids = list || [...new Set([pid, ...ids])];
            if (!LOGGED) localStorage.setItem(KEY, JSON.stringify(ids.slice(0, 200)));
            paint(); Cart.toast(__('سجّلنا طلبك — سننبّهك حين يتوفر'));
        }
        const send = body => fetch(URL, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}, body: JSON.stringify(body)})
            .then(async r => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.errors ? Object.values(d.errors)[0][0] : (r.status === 429 ? __('طلبات كثيرة — حاول بعد قليل.') : __('تعذّر الحفظ — حاول مرة أخرى'))); return d; });
        function setVia(v) {
            via = v;
            dlg.querySelector('[data-via="phone"]').classList.toggle('hidden', v !== 'phone');
            dlg.querySelector('[data-via="email"]').classList.toggle('hidden', v !== 'email');
            dlg.querySelector('[data-via-switch]').textContent = v === 'phone' ? __('أفضّل البريد الإلكتروني') : __('أفضّل رسالة الجوال');
        }
        async function ask(pid) {
            if (has(pid)) { Cart.toast(__('طلبك مسجّل — سننبّهك حين يتوفر')); return; }
            if (LOGGED) { try { done(pid, (await send({product: pid})).ids); } catch (e) { Cart.toast(e.message); } return; }
            pending = pid;
            const saved = (() => { try { return JSON.parse(localStorage.getItem(CONTACT) || '{}') || {}; } catch { return {}; } })();
            document.getElementById('nt-phone').value = saved.phone || ''; document.getElementById('nt-email').value = saved.email || '';
            setVia(saved.email && !saved.phone ? 'email' : 'phone');
            dlg.querySelector('[data-notify-error]').classList.add('hidden');
            dlg.showModal(); document.getElementById(via === 'phone' ? 'nt-phone' : 'nt-email').focus();
        }
        dlg.querySelector('[data-via-switch]').onclick = () => setVia(via === 'phone' ? 'email' : 'phone');
        form.addEventListener('submit', async e => {
            e.preventDefault();
            const value = via === 'phone' ? phoneVal(document.getElementById('nt-phone')) : document.getElementById('nt-email').value.trim(), err = dlg.querySelector('[data-notify-error]');
            if (!value) { err.textContent = via === 'phone' ? __('اكتب رقم جوالك.') : __('اكتب بريدك الإلكتروني.'); err.classList.remove('hidden'); return; }
            const btn = form.querySelector('[type=submit]'); btn.disabled = true;
            try {
                await send({product: pending, [via]: value});
                localStorage.setItem(CONTACT, JSON.stringify({[via]: value}));
                dlg.close(); done(pending);
            } catch (x) { err.textContent = x.message; err.classList.remove('hidden'); }
            btn.disabled = false;
        });
        document.addEventListener('click', e => { const b = e.target.closest('[data-notify]'); if (b) { e.preventDefault(); ask(b.dataset.notify); } });
        paint();
        return {ask, has, paint};
    })();

    // فرع الاستلام: اختيار العميل يُحفظ على جهازه، والتوفر من الخادم لكل فرع {id,name,city,map,store,qty:{صنف: متاح}}
    window.Pickup = (() => {
        const KEY = 'store.pickup.' + @json($store->slug), dlg = () => document.getElementById('pickupDlg');
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
        const num = q => (+q).toLocaleString('en', {maximumFractionDigits: 3});
        const items = n => LANG === 'en' ? (n === 1 ? '1 item' : `${n} items`) : n === 1 ? 'منتج واحد' : n === 2 ? 'منتجان' : n <= 10 ? `${n} منتجات` : `${n} منتجًا`;
        const branches = n => LANG === 'en' ? (n === 1 ? '1 other branch' : `${n} other branches`) : n === 1 ? 'فرع آخر' : n === 2 ? 'فرعين آخرين' : n <= 10 ? `${n} فروع أخرى` : `${n} فرعًا آخر`;
        const GOOD = 'text-emerald-700 dark:text-emerald-400', WARN = 'text-amber-700 dark:text-amber-400';
        const short = (b, need) => Object.keys(need).filter(id => b.qty[id] !== undefined && +b.qty[id] + 1e-4 < need[id]);
        // هل تغطي الفروع كلها معًا الكمية؟ وإلا فلا وعد بالتجهيز من أكثر من فرع (TAS-2759)
        const coverable = (list, need) => Object.keys(need).every(id => list.reduce((t, b) => t + (b.qty[id] !== undefined ? +b.qty[id] : 0), 0) + 1e-4 >= need[id]);
        // brief: سطر الصفحة («متوفر»)، وبدونه النافذة (مع الكمية المتاحة)
        function status(b, need, brief = false) {
            const ids = Object.keys(need), miss = short(b, need), one = ids.length === 1 && b.qty[ids[0]] !== undefined ? +b.qty[ids[0]] : null;
            if (!miss.length) return {ok: true, tone: GOOD, text: one !== null && !brief ? __('متوفر · :n').replace(':n', num(one)) : ids.length > 1 && !brief ? __('يغطي السلة كلها') : __('متوفر')};
            if (one !== null) return {ok: false, tone: one > 0 ? WARN : 'text-slate-400', text: one > 0 ? __('المتوفر :n فقط').replace(':n', num(one)) : __('غير متوفر')};
            return {ok: false, tone: WARN, text: __('ينقصه :items').replace(':items', items(miss.length))};
        }
        // صف نقطة استلام قابل للاختيار كله (والرابط داخله يفتح الخريطة فقط): في النافذة وفي قائمة إتمام الطلب
        const li = (b, s, cur) => `<li role="radio" tabindex="0" aria-checked="${b === cur}" data-pk-pick="${b.id}" class="flex cursor-pointer items-center gap-3 rounded-xl border p-3 transition hover:border-slate-400 dark:hover:border-slate-500 ${b === cur ? 'border-slate-900 ring-1 ring-slate-900 dark:border-white dark:ring-white' : 'border-slate-200 dark:border-slate-700'}">
                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2 ${b === cur ? 'border-slate-900 dark:border-white' : 'border-slate-300 dark:border-slate-600'}">${b === cur ? '<span class="h-2.5 w-2.5 rounded-full bg-slate-900 dark:bg-white"></span>' : ''}</span>
                ${b.logo ? `<img src="${esc(b.logo)}" alt="" class="size-9 shrink-0 rounded-lg bg-white object-contain p-0.5 ring-1 ring-slate-200 dark:ring-slate-700" data-pk-list-logo>` : `<span class="grid size-9 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-500 dark:bg-slate-800" aria-hidden="true"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l1.5-5h15L21 9M3 9h18M3 9v1a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0V9M5 13v7h14v-7M10 20v-4h4v4"/></svg></span>`}
                <span class="min-w-0 flex-1">
                    <span class="flex flex-wrap items-center gap-x-2 gap-y-1"><span class="font-medium">${esc(b.name)}</span>${b.store ? '<span class="whitespace-nowrap rounded-full bg-slate-100 px-2 py-0.5 text-[11px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">' + __('فرع المتجر') + '</span>' : ''}</span>
                    ${b.address || b.city || b.map ? `<span class="mt-0.5 block text-xs text-slate-500">${esc(b.address || b.city || '')}${(b.address || b.city) && b.map ? ' · ' : ''}${b.map ? `<a href="${esc(b.map)}" target="_blank" rel="noopener" class="underline hover:text-slate-800 dark:hover:text-slate-200">${__('الاتجاهات')}</a>` : ''}</span>` : ''}
                </span>
                <span class="shrink-0 text-xs font-semibold ${s.tone}" data-pk-state="${b.id}">${s.text}</span>
            </li>`;
        const current = list => list.find(b => b.id === +localStorage.getItem(KEY)) || list.find(b => b.store) || list[0] || null;
        function open(list, need, hint, pick) {
            const d = dlg(), cur = current(list);
            const rows = list.map(b => ({b, s: status(b, need)})).sort((x, y) => y.s.ok - x.s.ok);
            d.querySelector('[data-pk-hint]').textContent = hint || '';
            d.querySelector('[data-pk-list]').innerHTML = rows.map(({b, s}) => li(b, s, cur)).join('');
            const choose = li => { localStorage.setItem(KEY, li.dataset.pkPick); d.close(); pick(); };
            d.querySelector('[data-pk-list]').onclick = e => { const li = e.target.closest('[data-pk-pick]'); if (li && !e.target.closest('a')) choose(li); };
            d.querySelector('[data-pk-list]').onkeydown = e => { const li = e.target.closest('[data-pk-pick]'); if (li && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); choose(li); } };
            d.querySelector('[data-pk-close]').onclick = () => d.close();
            // بأقواس: معالج onclick الذي يُرجع false يلغي النقرة، فلا تفتح روابط «الاتجاهات» داخل النافذة (#120)
            d.onclick = e => { if (e.target === d) d.close(); };
            d.showModal();
        }
        // سطر «الاستلام من» في صفحة: opts = {list, need, hint, onChange}
        function bind(row, opts) {
            let o = opts;
            const inline = row.querySelector('[data-pk-inline]');
            function render() {
                const list = o.list || [], b = current(list);
                row.hidden = !b;
                if (!b) return null;
                const s = status(b, o.need, true), others = list.filter(x => x !== b && status(x, o.need).ok).length, out = o.out?.();
                const split = !s.ok && (others || coverable(list, o.need)); // التوزيع ممكن فعلًا
                if (inline) {
                    // كل النقاط ظاهرة (TAS-3836)، فالملاحظة تكفي بلا عدّ الفروع الأخرى
                    inline.innerHTML = list.map(x => li(x, status(x, o.need), b)).join('');
                    const note = row.querySelector('[data-pk-note]');
                    note.textContent = out || (s.ok ? '' : split ? __('لا يكفي فرع واحد لطلبك — يُجهَّز من أكثر من فرع، وقد يتأخر التجهيز قليلًا.') : Object.keys(o.need).length > 1 ? __('الكمية المطلوبة أكبر من المتوفر في كل الفروع — قلّل الكمية.') : '');
                    note.classList.toggle('hidden', !note.textContent);
                    row.querySelector('[data-pk-split]')?.classList.toggle('hidden', !!out || !split || others > 0);
                    row.querySelector('[data-pk-split]')?.classList.toggle('flex', !out && split && !others);
                    return {branch: b, ok: s.ok};
                }
                row.querySelector('[data-pk-name]').textContent = b.name;
                // شعار نقطة الاستلام (TAS-3776) بدل أيقونة المتجر
                const lg = row.querySelector('[data-pk-logo]');
                if (lg) { lg.hidden = !b.logo; b.logo ? lg.src = b.logo : lg.removeAttribute('src'); row.querySelector('[data-pk-icon]')?.classList.toggle('hidden', !!b.logo); }
                const addr = row.querySelector('[data-pk-addr]');
                addr.textContent = b.address || b.city || ''; addr.classList.toggle('hidden', !addr.textContent);
                const st = row.querySelector('[data-pk-status]');
                // سلة فيها أصناف مسبقة (TAS-2878): «طلب مسبق» وموعد الوصول بدل «متوفر»
                const pre = s.ok && o.pre ? (o.pre === true ? __('طلب مسبق') : __('طلب مسبق · الوصول المتوقع :date').replace(':date', o.pre)) : '';
                st.textContent = out || pre || s.text; st.className = 'font-semibold ' + (out ? 'text-rose-600' : pre ? 'text-slate-600 dark:text-slate-300' : s.tone);
                const note = row.querySelector('[data-pk-note]');
                note.textContent = out || s.ok ? '' : others ? __('متوفر في :branches — غيّر الفرع، أو يُجهَّز طلبك من أكثر من فرع.').replace(':branches', branches(others))
                    : split ? __('لا يكفي فرع واحد لطلبك — يُجهَّز من أكثر من فرع، وقد يتأخر التجهيز قليلًا.')
                    // ولا الفروع كلها تكفي: «المتوفر N فقط» في السطر تكفي للمنتج الواحد، وللسلة تنبيه بتقليل الكمية
                    : Object.keys(o.need).length > 1 ? __('الكمية المطلوبة أكبر من المتوفر في كل الفروع — قلّل الكمية.') : '';
                note.classList.toggle('hidden', !note.textContent);
                row.querySelector('[data-pk-split]')?.classList.toggle('hidden', !!out || !split);
                row.querySelector('[data-pk-split]')?.classList.toggle('flex', !out && split);
                return {branch: b, ok: s.ok};
            }
            if (inline) {
                const choose = el => { localStorage.setItem(KEY, el.dataset.pkPick); render(); o.onChange?.(); };
                inline.onclick = e => { const el = e.target.closest('[data-pk-pick]'); if (el && !e.target.closest('a')) choose(el); };
                inline.onkeydown = e => { const el = e.target.closest('[data-pk-pick]'); if (el && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); choose(el); } };
            // «تغيير» أو النقر على السطر يفتح الفروع وتوفرها (ولو كان فرعًا واحدًا)
            } else row.querySelector('[data-pk-open]').onclick = () => open(o.list || [], o.need, o.hint, () => { render(); o.onChange?.(); });
            return {render, update: next => { o = {...o, ...next}; return render(); }};
        }
        return {bind, current, status};
    })();
    </script>
    @if (($quickView ?? false) || ($lightbox ?? false))@include('store.lightbox')@endif
    @if (($quickView ?? false) || ($picker ?? false))@include('store.variant-picker')@endif
    {{-- العرض السريع: زر «!» في البطاقات حين يفعّله التاجر، و«اختر الخيارات» يفتحه دائمًا لوحةً من أسفل الشاشة فيختار العميل ويضيف دون مغادرة الصفحة (طلب حسن IMG_6881، TAS-4280) --}}
    @unless ($embed)@include('store.quick-view')@endunless
    @if ($embed)
        {{-- داخل اللوحة أو النافذة (TAS-2925): الصورة أقصر لتظهر البيانات، والروابط تفتح في الصفحة الأصلية، وEsc يغلق اللوحة --}}
        <style>.store-embed #mainImg, .store-embed #noImg { max-height: 44vh; } .store-embed [data-product] { row-gap: 1.25rem; } .store-embed #thumbs:empty { display: none; }</style>
        <script>
            document.addEventListener('click', e => {
                if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
                const a = e.target.closest('a[href]'), href = a?.getAttribute('href') || '';
                if (!a || a.target === '_blank' || a.hasAttribute('download') || !href || href.startsWith('#') || /^(javascript|tel|mailto|sms):/i.test(href)) return;
                try { if (window.top === window || window.top.location.host !== location.host) return; } catch { return; }
                e.preventDefault(); window.top.location.href = a.href;
            });
            addEventListener('keydown', e => { if (e.key === 'Escape' && !document.querySelector('dialog[open]') && window.parent !== window) parent.postMessage({type: 'store:close'}, location.origin); });
        </script>
    @endif
    @stack('scripts')
    @include('store.theme-options')
    @if (\App\Services\StoreThemes::jsAllowed($themeDesign))
        {{-- كود JavaScript الخاص بالمتجر (TAS-3757): في صفحات التصفح فقط، لا في إتمام الطلب والدفع والحساب --}}
        <script id="store-custom-js">{!! \App\Services\StoreThemes::jsOut($themeDesign['code']['js']) !!}</script>
    @endif
    @if ($themeEdit)@include('store.theme-editor')@endif
    @if (isset($store) && ($tmw = \App\Services\StorePayments::tamaraWidget($store)))
        {{-- ودجت تمارا (TAS-3070): بلغة الموقع والمفتاح العام لبيئة الحساب --}}
        <script>window.tamaraWidgetConfig = {lang: @json(app()->getLocale() === 'en' ? 'en' : 'ar'), country: 'SA', publicKey: @json($tmw['key']), style: {fontSize: '13px', badgeRatio: 0.9}};</script>
        <script defer src="{{ $tmw['src'] }}"></script>
    @endif
    @if (isset($store) && ($tbw = \App\Services\StorePayments::tabbyWidget($store)))
        {{-- ودجت تابي (TAS-3071): TabbyPromo في صفحة المنتج والسلة وTabbyCard في خيار الدفع، بلغة الموقع والمفتاح العام ورمز التاجر --}}
        <script>
            window.tabbyRender = (root = document) => root.querySelectorAll('[data-tabby]').forEach(el => {
                const price = el.dataset.price, card = el.dataset.tabby === 'card', Ctor = card ? window.TabbyCard : window.TabbyPromo;
                if (!Ctor || !(+price > 0) || el.dataset.shown === price) return;
                el.id ||= 'tabby-' + Math.random().toString(36).slice(2, 9); el.dataset.shown = price;
                const o = {selector: '#' + el.id, currency: @json(config('hyperpay.currency', 'SAR')), lang: @json(app()->getLocale() === 'en' ? 'en' : 'ar'), price, publicKey: @json($tbw['key']), merchantCode: @json($tbw['merchant'])};
                card ? new Ctor({...o, size: 'wide', theme: 'default', header: false}) : new Ctor({...o, source: el.dataset.tabby === 'cart' ? 'cart' : 'product'});
            });
        </script>
        <script defer src="{{ \App\Payments\Tabby::PROMO_JS }}" onload="tabbyRender()"></script>
        <script defer src="{{ \App\Payments\Tabby::CARD_JS }}" onload="tabbyRender()"></script>
    @endif
</body>
</html>
