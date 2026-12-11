<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}"{!! ($htmlClass = \App\Support\UserPrefs::htmlClasses(auth()->user(), request()->routeIs('pos', 'rentals.pos'))) ? ' class="'.e($htmlClass).'"' : '' !!}>
<head>
    {{-- أيقونة التبويب وشعار القائمة: شعار المنشأة إن رُفع، وإلا الحرف الأول من اسمها (لا شعار المنصة) --}}
    @php
        $estLogo = auth()->user()?->establishment?->logoUrl();
        $estLogoMono = $estLogo && auth()->user()->establishment->logoMono();
    @endphp
    @include('partials.tab-icon', ['est' => auth()->user()?->establishment])
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if (auth()->user()?->can('stock') && data_get(auth()->user()->establishment?->settings, 'product_libraries'))<meta name="product-library" content="{{ route('products.library.search') }}">@endif
    {{-- مفتاح خرائط Google للمتصفح (نافذة الموقع في عناوين العملاء، resources/js/geo-picker.js) --}}
    @if ($mapsKey = \App\Support\GoogleMaps::key())<meta name="maps-key" content="{{ $mapsKey }}">@endif
    {{-- عنوان التبويب باسم العلامة التجارية للمنشأة (أو اسمها)، لا باسم المنصة --}}
    @php $storeName = auth()->user()?->establishment?->displayBrand() ?? \App\Support\Brand::name(); @endphp
    <title>{{ $storeName }}</title>
    {{-- تفضيلات المستخدم (TAS-2768، UserPrefs): الوضع، والقائمة المطوية وطريقة توسعها، وحجم الخط والكثافة، وتنسيق التاريخ والأرقام — قبل الرسم فلا يومض شيء --}}
    @php $prefsJs = \Illuminate\Support\Arr::only(\App\Support\UserPrefs::get(auth()->user()), ['theme', 'nav_collapsed', 'nav_expand', 'date_format', 'time_format', 'digits', 'bell_sound', 'pos_sounds']); @endphp
    <script>
        window.PREFS = @json($prefsJs);
        (() => {
            const P = window.PREFS, h = document.documentElement;
            // اختيار قديم محفوظ في المتصفح قبل التفضيلات: يُعتمد مرة ويُنقل إلى الحساب (app.js)
            if (P.theme === 'system' && localStorage.theme && !localStorage.themeSynced) { P.theme = localStorage.theme; P.migrateTheme = true; }
            if (P.theme === 'dark' || (P.theme === 'system' && matchMedia('(prefers-color-scheme: dark)').matches)) h.classList.add('dark');
            // نسخة في المتصفح للصفحات العامة (المتجر، والدخول…) على الجهاز نفسه
            if (P.theme === 'system') localStorage.removeItem('theme'); else localStorage.theme = P.theme;
            localStorage.removeItem('navRail');
            // داخل نافذة منبثقة من شاشة أخرى للنظام نفسه (مثل «العقود» في نقطة التأجير، TAS-3039): الصفحة وحدها بلا قائمة جانبية ولا رأس ولا تابات عمل
            try { if (self !== top && top.location.origin === location.origin) h.classList.add('in-frame'); } catch (e) {}
        })();
    </script>
    <script>window.I18N = {{ Js::from(\App\Support\JsLang::current()) }}; window.__ ??= (s) => (window.I18N && window.I18N[s]) || s;</script>
    @auth<script>window.TABLE_COLS = {{ Js::from((object) (auth()->user()->ui_prefs['cols'] ?? [])) }};</script>@endauth
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- تخصيص مظهر المنشأة (TAS-2724): بعد ملفات النظام ليغلبها، ومنقّى في CustomTheme. ?nocss=1 يعطله للجلسة و?nocss=0 يعيده --}}
    @php
        $cssOff = \App\Support\CustomTheme::off(request());
        $customCss = $cssOff ? null : \App\Support\CustomTheme::css(auth()->user()?->establishment);
    @endphp
    @if ($customCss)<style id="est-custom-css">{!! $customCss !!}</style>@endif
</head>
<body data-home="{{ route('dashboard', [], false) }}" data-print-config="{{ route('print-jobs.config', [], false) }}" data-prefs-url="{{ route('me.preferences', [], false) }}" data-route="{{ request()->route()?->getName() }}" class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
@include('partials.brand-loader', ['est' => auth()->user()?->establishment])
@if ($cssOff && ! empty(auth()->user()?->establishment?->settings['theme']))
    <div id="nocssBar" class="print:hidden flex flex-wrap items-center justify-center gap-x-3 gap-y-1 border-b border-amber-300 bg-amber-50 px-4 py-2 text-center text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
        <span>{{ __('تخصيص المظهر معطّل مؤقتًا في هذه الجلسة، فتظهر الواجهة بمظهر النظام الافتراضي.') }}</span>
        <a href="{{ request()->fullUrlWithQuery(['nocss' => 0]) }}" class="font-semibold underline">{{ __('إعادة التفعيل') }}</a>
        @can('settings')<a href="{{ route('appearance.index') }}" class="underline">{{ __('تعديل التخصيص') }}</a>@endcan
    </div>
@endif
@php
    $u = auth()->user();
    $inSettings = request()->is('settings', 'settings/*');
    $canSettings = $u->can('settings-area');
    // شاشات المطعم تظهر للمنشأة التي لها نشاط «مطاعم» فعّال (والإضافة مفعّلة)
    $cars = \App\Support\Vehicles::on($u->establishment); // قسم السيارات لمعرض السيارات (TAS-2931)
    $gifts = \App\Support\Gifting::on($u->establishment); // محل الهدايا والورد (TAS-2934)
    $food = \App\Models\Activity::query()->where(['establishment_id' => $u->establishment_id, 'mode' => 'restaurant', 'is_active' => true])->exists();
    // [route, label, icon, visible, params?]، و[null, label] عنوان فرعي داخل القسم
    $storeCtx = $inSettings && \App\Support\Addons::on($u->establishment, 'online_store') ? \App\Support\StoreNav::current($u) : null;
    // بلا رقم ضريبي لا تظهر الضرائب ولا الفوترة الإلكترونية (طلب حسن #120): تظهران بعد إضافته في بيانات المنشأة
    $hasVat = filled($u->establishment?->vat_number);
    $groups = $inSettings ? [
        '' => [
            ['settings.home', 'نظرة عامة', 'M4 5h7v7H4zM13 5h7v4h-7zM13 11h7v8h-7zM4 14h7v5H4z', true],
            // الإضافات مستقلة في الأعلى: تتحكم بما يظهر في القائمة كلها، لا بإعدادات المنشأة
            ['addons.index', 'الإضافات', 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM16.5 13v7M13 16.5h7', $u->can('settings')],
            // خدمات المنصة (TAS-3147): الإعلان والترويج بدفعة واحدة
            ['platform-services.index', 'الخدمات', 'M3 11l15-6v14L3 13zM7 12.5V18a2 2 0 004 0v-4', $u->can('settings')],
        ],
        // أقسام الإعدادات (طلب حسن #115): كل قسم بعناصره بدل جمعها كلها تحت «المنشأة»
        'المنشأة' => [
            ['structure', 'بيانات المنشأة', 'M4 21V5a2 2 0 012-2h8l6 6v12M9 21v-6h6v6', $u->can('settings')],
            ['branches.index', 'الفروع', 'M3 21h18M5 21V10l7-5 7 5v11M9 21v-5h6v5M9 12h.01M15 12h.01', $u->can('settings')],
            ['branches-page-settings.index', 'صفحة الفروع', 'M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z', $u->can('settings')],
            ['domains.index', 'النطاقات', 'M4 5h16v6H4zM4 13h16v6H4zM8 8h.01M8 16h.01', $u->can('settings')],
            ['domain-ownership.index', 'إثبات ملكية النطاق', 'M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6zM9 12l2 2 4-4', $u->can('settings')],
            ['subscription.show', 'الاشتراك', 'M3 6h18v12H3zM3 10h18M7 15h3', $u->isOwner()],
            ['message-credits.show', 'رصيد الرسائل', 'M4 5h16v11H8l-4 4zM9 10h6', $u->can('settings')],
        ],
        'البيع والمدفوعات' => [
            ['sales-policies.index', 'البيع والسياسات', 'M9 12l2 2 4-4M7 3h10l2 2v16H5V5z', $u->can('settings')],
            ['registers', 'الصناديق وأجهزة الشبكة', 'M3 7h18v10H3zM7 11h4M15 15h2', $u->can('settings')],
            ['accounts', 'طرق الدفع', 'M3 6h18v12H3zM3 10h18M7 15h3', $u->can('settings')],
            // الدفع الإلكتروني قسم مستقل للمنشأة كلها لا تابع للمتجر الإلكتروني (TAS-3233)
            ['online-payments.index', 'الدفع الإلكتروني', 'M2.5 7.5h19v10h-19zM2.5 11h19M6 15h3M15.5 4.5l3 3-3 3', $u->can('settings')],
            ['taxes.index', 'الضرائب', 'M19 5L5 19M7.5 8a1.5 1.5 0 100-3 1.5 1.5 0 000 3zm9 11a1.5 1.5 0 100-3 1.5 1.5 0 000 3z', $u->can('settings') && $hasVat],
            ['zatca.index', 'الفوترة الإلكترونية', 'M7 3h10l2 2v16l-3-2-2 2-2-2-2 2-2-2-3 2V5zM9 9h6M9 13h6', $u->can('settings') && $hasVat],
            ['loyalty.index', 'برنامج الولاء', 'M12 3l2.7 5.5 6 .9-4.4 4.2 1 6L12 16.8 6.7 19.6l1-6L3.3 9.4l6-.9z', $u->can('settings')],
            ['tourist.index', 'وضع السائح', 'M12 21a9 9 0 100-18 9 9 0 000 18zM3.6 9h16.8M3.6 15h16.8M12 3a14 14 0 010 18M12 3a14 14 0 000 18', $u->can('settings')],
        ],
        'المطعم والمنيو' => [
            ['menu-settings.index', 'المنيو الإلكتروني', 'M6 3h12v18H6zM9 7h6M9 11h6M9 15h3', $u->can('settings')],
            ['menu-settings.design', 'تصميم المنيو', 'M4 20l4-1 11-11-3-3L5 16zM14 6l3 3M4 4h6M4 8h3', $food && $u->can('settings')],
            ['restaurant.tables.index', 'الطاولات', 'M4 10h16M6 10v10M18 10v10M8 6h8', $food && $u->can('settings')],
            ['restaurant.stations.index', 'أقسام المطبخ', 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h16v7H4z', $food && $u->can('settings')],
            ['restaurant.modifiers.index', 'إضافات الأصناف', 'M12 5v14M5 12h14M4 4h4M16 20h4', $food && $u->can('settings')],
            ['restaurant.delivery-apps.index', 'تطبيقات التوصيل', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z', $food && $u->can('settings')],
        ],
        // المتجر الإلكتروني قسم مستقل بعناوينه الفرعية (TAS-2954)، وروابطه على المتجر الحالي
        'المتجر الإلكتروني' => \App\Support\StoreNav::sidebar($u, $storeCtx),
        'الطباعة والتواصل' => [
            ['print-templates.index', 'الطباعة والقوالب', 'M6 9V3h12v6M6 18H4a1 1 0 01-1-1v-6a2 2 0 012-2h14a2 2 0 012 2v6a1 1 0 01-1 1h-2M6 14h12v7H6z', $u->can('settings')],
            ['printers.index', 'الطابعات', 'M6 9V3h12v6M6 18H4a1 1 0 01-1-1v-6a2 2 0 012-2h14a2 2 0 012 2v6a1 1 0 01-1 1h-2M6 14h12v7H6zM17 12h.01', $u->can('settings')],
            ['mail-accounts.index', 'البريد الإلكتروني', 'M3 6h18v12H3zM3 7l9 6 9-6', $u->can('settings')],
        ],
        'التخصيص' => [
            ['appearance.index', 'تخصيص المظهر', 'M12 3a9 9 0 000 18c1 0 1.5-.7 1.5-1.5 0-.4-.2-.8-.4-1.1-.3-.3-.4-.6-.4-1 0-.8.7-1.4 1.5-1.4H16a5 5 0 005-5c0-4.4-4-8-9-8zM7.5 12h.01M9.5 8h.01M14.5 8h.01', $u->can('settings')],
            ['custom-fields.index', 'الحقول الإضافية', 'M4 6h16M4 12h10M4 18h7m9-3v6m-3-3h6', $u->can('settings')],
        ],
        'الربط والذكاء' => [
            ['integrations.index', 'ربط زد وسلة', 'M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1', $u->can('settings')],
            ['developers.index', 'الواجهة البرمجية', 'M8 9l-4 3 4 3M16 9l4 3-4 3M14 5l-4 14', $u->can('settings')],
            ['ai-assistants.index', 'المساعدات الذكية', 'M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z', $u->can('settings')],
        ],
        'الوصول' => [
            ['users.index', 'المستخدمين', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1', $u->can('users')],
            ['roles.index', 'الأدوار والصلاحيات', 'M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z', $u->can('users')],
        ],
    ] : [
        '' => [
            ['dashboard', 'لوحة التحكم', 'M3 12l9-9 9 9M5 10v10h14V10', true],
            ['reports.index', 'التقارير', 'M4 20V10M10 20V4M16 20v-7M22 20H2', $u->can('reports')],
            ['support.index', 'دعم المنصة', 'M12 21a9 9 0 100-18 9 9 0 000 18zM9.5 9.5a2.5 2.5 0 114 2c-.9.5-1.5 1-1.5 2M12 16.5h.01', $u->can('support.view')],
        ],
        'المبيعات' => [
            ['pos', 'نقطة البيع', 'M3 3h18v4H3zM5 7v13h14V7M9 11h6', $u->can('sell')],
            ['desktop-app', 'تطبيق سطح المكتب', 'M3 4h18v12H3zM8 20h8M12 7v6m-3-3l3 3 3-3', $u->can('sell')],
            ['kitchen.index', 'شاشة المطبخ', 'M7 3v8a2 2 0 002 2v8M5 3v5a2 2 0 002 2M9 3v5a2 2 0 01-2 2M17 21V3c-2 0-4 2-4 6v5h4', $food && $u->can('kitchen')],
            ['restaurant.delivery.index', 'طلبات التطبيقات', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z', $food && $u->can('sell')],
            ['menu-settings.index', 'المنيو الإلكتروني', 'M6 3h12v18H6zM9 7h6M9 11h6M9 15h3', $food && $u->can('settings')],
            ['invoices.index', 'الفواتير والمرتجعات', 'M7 3h10l2 2v16l-3-2-2 2-2-2-2 2-2-2-3 2V5z', $u->can('sell') || $u->can('reports')],
            ['quotations.index', 'عروض الأسعار والطلبات', 'M9 5h6M9 3h6v4H9zM6 5H5v16h14V5h-1M8 12h8M8 16h5', $u->can('quote')],
            ['deposits.index', 'العربون والدفعات المقدمة', 'M12 8c-2 0-3 .9-3 2s1 2 3 2 3 .9 3 2-1 2-3 2m0-8V6m0 10v2M3 6h18v12H3z', $u->can('sell') || $u->can('manage-cash')],
            ['gift-cards.index', 'بطاقات الهدايا والقسائم', 'M3 8h18v4H3zM5 12v8h14v-8M12 8v12M12 8c-1.5-3-5-3.5-5-1s3.5 1 5 1c1.5 0 5 1.5 5-1s-3.5-2-5 1', $u->can('sell') || $u->can('manage-cash')],
        ],
        'الطلبات' => [
            ['online-orders.index', 'طلبات المتجر الإلكتروني', 'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5', $u->can('sell')],
            ['invoice-requests.index', 'طلبات الفواتير', 'M8 10h8M8 14h5M5 4h14v16H5z', $u->can('request-invoice')],
            ['transfer-requests.index', 'طلبات التحويل', 'M4 7h12l-3-3M20 17H8l3 3M9 12h6', $u->can('stock') || $u->can('request-purchase')],
            ['purchase-requests.index', 'طلبات الشراء الداخلية', 'M9 5h6M9 3h6v4H9zM6 5H5v16h14V5h-1M12 11v6M9 14h6', $u->can('purchase') || $u->can('request-purchase')],
        ],
        'العملاء والعروض' => [
            ['customers', 'العملاء', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1', $u->can('sell') || $u->can('reports') || $u->can('manage-cash')],
            ['price-lists.index', 'قوائم الأسعار والمجموعات', 'M4 6h16M4 12h10M4 18h7M17 15l2 2 4-4', $u->can('settings')],
            ['promotions.index', 'العروض الترويجية', 'M7 7h.01M3 11V4a1 1 0 011-1h7l10 10-8 8L3 11z', $u->can('settings')],
            ['promotions.slow-stock', 'المخزون الراكد', 'M4 7l8-4 8 4v10l-8 4-8-4zM4 7l8 4 8-4M12 11v10', $u->can('settings')],
            ['influencers.index', 'المؤثرون والتسويق بالعمولة', 'M11 5L6 9H3v6h3l5 4zM15.5 8.5a5 5 0 010 7M18.5 5.5a9 9 0 010 13', $u->can('settings')],
            ['inbox.index', 'رسائل العملاء', 'M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12zM8 10h8M8 14h5', $u->can('inbox.view')],
            ['mail.index', 'البريد الإلكتروني', 'M3 6h18v12H3zM3 7l9 6 9-6', $u->can('mail.view')],
        ],
        'معرض السيارات' => [
            ['vehicles.index', 'سيارات المعرض', 'M5 17h14M5 17a2 2 0 104 0M15 17a2 2 0 104 0M3 17v-5l2-5h14l2 5v5M3 12h18', $cars && $u->can('stock')],
            ['vehicles.leads', 'طلبات السيارات', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zM9 16l2 2 4-4', $cars && $u->can('stock')],
            ['vehicles.settings', 'المواصفات والتمويل', 'M4 6h16M4 12h10M4 18h7M17 15l2 2 4-4', $cars && $u->can('settings')],
        ],
        'الهدايا والورد' => [
            ['gifting.index', 'جدول التوصيل', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zM12 14v3l2 1', $gifts && $u->can('sell')],
            ['restaurant.modifiers.index', 'تصميم الباقات والإضافات', 'M12 3c2 3 5 4 5 8a5 5 0 01-10 0c0-4 3-5 5-8zM12 16v5M9 21h6', $gifts && $u->can('settings')],
            ['gifting.settings', 'إعدادات الهدايا والمناسبات', 'M3 8h18v4H3zM5 12v9h14v-9M12 8v13M12 8S10.5 3 8 4s0 4 4 4zm0 0s1.5-5 4-4 0 4-4 4z', $gifts && $u->can('settings')],
        ],
        'المواعيد' => [
            ['appointments.index', 'تقويم المواعيد', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zM9 15l2 2 4-4', $u->can('sell')],
            ['appointments.setup', 'الخدمات ومقدموها', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1M19 8v6M16 11h6', $u->can('settings')],
        ],
        'لفين الطبي' => [
            ['medical.index', 'الاستقبال والزيارات', 'M12 21s-7-4.4-7-10a4 4 0 017-2.6A4 4 0 0119 11c0 5.6-7 10-7 10zM12 9v4M10 11h4', $u->can('sell')],
            ['medical.patients.index', 'ملفات المرضى', 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z', $u->can('sell')],
            ['medical.claims.index', 'مطالبات التأمين', 'M9 12h6M9 16h6M7 3h7l5 5v12a1 1 0 01-1 1H7a1 1 0 01-1-1V4a1 1 0 011-1z', $u->can('manage-cash') || $u->can('reports')],
            ['medical.setup.index', 'العيادات والتأمين', 'M10.3 4.3a1.7 1.7 0 013.4 0 1.7 1.7 0 002.6 1.1 1.7 1.7 0 012.4 2.4 1.7 1.7 0 001 2.6 1.7 1.7 0 010 3.4 1.7 1.7 0 00-1 2.6 1.7 1.7 0 01-2.4 2.4 1.7 1.7 0 00-2.6 1 1.7 1.7 0 01-3.4 0 1.7 1.7 0 00-2.6-1 1.7 1.7 0 01-2.4-2.4 1.7 1.7 0 00-1-2.6 1.7 1.7 0 010-3.4 1.7 1.7 0 001-2.6 1.7 1.7 0 012.4-2.4 1.7 1.7 0 002.6-1.1zM12 15a3 3 0 100-6 3 3 0 000 6z', $u->can('settings')],
        ],
        'المختبر والأشعة' => [
            ['lab.index', 'طلبات الفحص', 'M9 3h6M10 3v6L4.5 18.5A2 2 0 006.2 21h11.6a2 2 0 001.7-2.5L14 9V3M7 15h10', $u->can('sell')],
            ['lab.catalog.index', 'دليل الفحوص', 'M4 6h16M4 12h16M4 18h10', $u->can('settings')],
        ],
        'بطاقات الخصم' => [
            ['discount-cards.index', 'البطاقات', 'M3 7a2 2 0 012-2h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2zM3 10h18M7 15h3', $u->can('sell')],
            ['discount-cards.network.index', 'شبكة الشركاء', 'M12 21s-6-5.3-6-10a6 6 0 0112 0c0 4.7-6 10-6 10zM12 13a2 2 0 100-4 2 2 0 000 4z', $u->can('settings')],
            ['discount-cards.report', 'تقرير البطاقات', 'M4 20V10M10 20V4M16 20v-7M22 20H2', $u->can('reports')],
        ],
        // شركة الشحن والتوصيل (TAS-3370)
        'الشحن والتوصيل' => [
            ['courier.shipments.index', 'الشحنات', 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8M7.5 5.5l9 5', $u->can('deliver')],
            ['courier.scan', 'المسح في المحطات', 'M4 7V5a1 1 0 011-1h2M17 4h2a1 1 0 011 1v2M20 17v2a1 1 0 01-1 1h-2M7 20H5a1 1 0 01-1-1v-2M8 8v8M11 8v8M14 8v8M17 8v8', $u->can('stock') || $u->can('deliver')],
            ['courier.manifests.index', 'كشوف التحميل', 'M9 5h6M9 3h6a1 1 0 011 1v1h2a1 1 0 011 1v14a1 1 0 01-1 1H6a1 1 0 01-1-1V6a1 1 0 011-1h2V4a1 1 0 011-1zM9 12h6M9 16h4', $u->can('stock') || $u->can('deliver')],
            ['courier.runs.index', 'جولات المندوبين', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z', $u->can('deliver')],
            ['courier.network.index', 'الشبكة والخزائن', 'M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z', $u->can('settings')],
            ['courier.types.index', 'أنواع الشحن', 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8', $u->can('settings')],
            ['courier.merchants.index', 'التجار', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1', $u->can('settings')],
            ['courier.remittances.index', 'تسوية التجار', 'M4 7h16v10H4zM12 14a2 2 0 100-4 2 2 0 000 4zM4 10h2M18 14h2', $u->can('settings')],
            ['courier.rates.index', 'قوائم الأسعار', 'M7 7h.01M3 11V3h8l10 10-8 8z', $u->can('settings')],
        ],
        'إيجار المعدات' => [
            ['rentals.pos', 'نقطة التأجير', 'M3 7h18v12H3zM3 11h18M7 15h2M16 3H8l-2 4h12z', $u->can('sell')],
            ['rentals.index', 'عقود الإيجار', 'M3 21h18M5 21V10l7-5 7 5v11M9 21v-6h6v6', $u->can('sell')],
            ['rentals.calendar', 'تقويم التوفر', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z', $u->can('sell')],
            ['rentals.items', 'المعدات وأسعارها', 'M4 7l8-4 8 4-8 4zM4 7v10l8 4 8-4V7', $u->can('stock') || $u->can('settings')],
        ],
        'الصيانة والضمان' => [
            ['work-orders.index', 'أوامر الشغل', 'M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z', $u->can('sell') || $u->can('request-invoice')],
            ['warranty.index', 'الضمانات', 'M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7zM9 12l2 2 4-4', $u->can('sell') || $u->can('stock')],
            ['warranty.agents', 'الوكلاء ومراكز الصيانة', 'M12 21s-7-6-7-11a7 7 0 0114 0c0 5-7 11-7 11zM12 12a2 2 0 100-4 2 2 0 000 4z', $u->can('stock') || $u->can('sell')],
        ],
        'المخزون' => [
            ['products', 'الأصناف والمخزون', 'M20 7l-8-4-8 4m16 0v10l-8 4m8-14l-8 4m0 10L4 17V7m8 14V11', true],
            ['stock-counts.index', 'جرد المخزون', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4', $u->can('stock-count')],
            ['transfers.index', 'تحويل المخزون', 'M7 7h13l-3-3M17 17H4l3 3', $u->can('stock-transfer')],
            ['stock-orders.index', 'التعبئة والإنتاج والإتلاف', 'M4 7l8-4 8 4-8 4zM4 7v10l8 4 8-4V7M12 11v10', $u->can('stock-orders')],
            ['labels.index', 'ملصقات الباركود', 'M4 6v12M7 6v12M10 6v12M13 6v12M17 6v12M20 6v12', $u->can('stock') || $u->can('purchase')],
            ['serials.index', 'الأرقام التسلسلية', 'M8 3h8a1 1 0 011 1v16a1 1 0 01-1 1H8a1 1 0 01-1-1V4a1 1 0 011-1zm2 15h4M10 7h4m-4 3h4', $u->can('stock') || $u->can('sell')],
            ['digital.index', 'المنتجات الرقمية', 'M12 4v11m0 0l-4-4m4 4l4-4M5 19h14', $u->can('stock') || $u->can('sell')],
            ['batches.index', 'الدفعات والصلاحية', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zm7 9v3m0-3h.01', $u->can('stock')],
            ['recalls.index', 'استدعاء المنتجات', 'M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z', $u->can('stock') || $u->can('sell')],
        ],
        'المشتريات' => [
            ['purchase-orders.index', 'أوامر الشراء', 'M9 5h6M9 3h6v4H9zM6 5H5v16h14V5h-1M9 12h6M9 16h4', $u->can('purchase')],
            ['purchases.index', 'فواتير المشتريات', 'M3 3h2l2 12h11l2-8H6M9 20a1 1 0 100-2 1 1 0 000 2zm9 0a1 1 0 100-2 1 1 0 000 2z', $u->can('purchase')],
            ['suppliers', 'الموردين', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zm10 0a2 2 0 100-4 2 2 0 000 4z', $u->can('purchase') || $u->can('reports') || $u->can('manage-cash')],
            ['smart-reorder.index', 'الطلبيات الذكية', 'M13 2L4 14h7l-1 8 9-12h-7z', $u->can('purchase')],
            ['seasonality.index', 'موسمية المبيعات', 'M3 3v18h18M7 15l4-4 3 3 5-6', $u->can('purchase') || $u->can('stock')],
        ],
        'الصندوق' => [
            ['sessions.index', 'الورديات', 'M12 8v4l3 2M12 21a9 9 0 110-18 9 9 0 010 18z', $u->can('manage-cash')],
            ['cash.index', 'حركة الصندوق', 'M12 4v16m-6-6l6 6 6-6', $u->can('manage-cash')],
            ['vouchers.index', 'سندات القبض والصرف', 'M7 3h10l2 2v16H5V5zM9 9h6M9 13h6M9 17h3', $u->can('manage-cash') || $u->can('reports')],
            ['cheques.index', 'الشيكات', 'M3 6h18v12H3zM7 10h6M7 14h3M15 14h3', $u->can('manage-cash') || $u->can('reports')],
            ['account-transfers.index', 'التحويل بين الحسابات', 'M4 7h14l-3-3M20 17H6l3 3', $u->can('manage-cash')],
        ],
        'المحاسبة' => [
            ['accounting.home', 'نظرة محاسبية', 'M9 7h6m-6 4h6m-6 4h3M5 3h14v18H5z', $u->can('accounting')],
            ['accounting.journal', 'دفتر اليومية', 'M4 5a2 2 0 012-2h12v16H6a2 2 0 00-2 2zm0 0v16M8 7h6', $u->can('accounting')],
            ['accounting.chart', 'دليل الحسابات', 'M4 4h6v6H4zM14 14h6v6h-6zM7 10v7h7M17 4v10', $u->can('accounting')],
            ['accounting.income', 'القوائم المالية', 'M4 20V10M10 20V4M16 20v-7M22 20H2', $u->can('accounting')],
        ],
        'الموارد البشرية' => [
            ['hr.index', 'الموظفين', 'M17 20h5v-1a4 4 0 00-5-3.9M9 20H2v-1a5 5 0 0110 0v1M12 7a3 3 0 11-6 0 3 3 0 016 0zm8 2a2 2 0 11-4 0 2 2 0 014 0z', $u->can('hr')],
            ['hr.attendance', 'الحضور والانصراف', 'M12 8v4l3 2M12 21a9 9 0 110-18 9 9 0 010 18z', $u->can('hr-attendance')],
            ['hr.leaves', 'الإجازات', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z', $u->can('hr-leaves')],
            ['hr.advances', 'السلف', 'M12 8c-2 0-3 .9-3 2s1 2 3 2 3 .9 3 2-1 2-3 2m0-8V6m0 10v2M4 4h16v16H4z', $u->can('hr-advances')],
            ['hr.eos', 'نهاية الخدمة', 'M9 12l2 2 4-4M7 3h10l4 4v14H3V3h4z', $u->can('hr-eos')],
            ['hr.payroll', 'مسيرات الرواتب', 'M3 6h18v12H3zM3 10h18M7 15h3', $u->can('hr-payroll')],
        ],
    ];
    // أيقونة رأس كل قسم (تظهر لوحدها في السايد بار المختصر على التابلت)
    $groupIcons = [
        'المتجر الإلكتروني' => 'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5',
        'المبيعات' => 'M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4zM3 6h18M16 10a4 4 0 01-8 0',
        'العملاء والعروض' => 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1M17 3l4 4M21 3l-4 4',
        'الصيانة والضمان' => 'M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z',
        'الطلبات' => 'M9 5h6M9 3h6v4H9zM6 5H5v16h14V5h-1M9 12l2 2 4-4',
        'المشتريات' => 'M4 4h16v4H4zM5 8v12h14V8M10 12h4',
        'الصندوق' => 'M3 7h18v12H3zM3 11h18M7 15h2M16 3H8l-2 4h12z',
        'المحاسبة' => 'M5 3h14v18H5zM8 7h8M8 11h2M12 11h2M8 15h2M12 15h2M16 11v6',
        'الموارد البشرية' => 'M4 7h16v13H4zM9 7V4h6v3M12 13a2 2 0 100-4 2 2 0 000 4zM8 18a4 4 0 018 0',
        'المخزون' => 'M3 21V8l9-5 9 5v13M7 21v-8h10v8M7 17h10',
        'المنشأة' => 'M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6',
        'البيع والمدفوعات' => 'M3 6h18v12H3zM3 10h18M7 15h3',
        'المطعم والمنيو' => 'M6 3h12v18H6zM9 7h6M9 11h6M9 15h3',
        'الطباعة والتواصل' => 'M6 9V3h12v6M6 18H4a1 1 0 01-1-1v-6a2 2 0 012-2h14a2 2 0 012 2v6a1 1 0 01-1 1h-2M6 14h12v7H6z',
        'التخصيص' => 'M4 6h16M4 12h10M4 18h7m9-3v6m-3-3h6',
        'الربط والذكاء' => 'M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1',
        'الوصول' => 'M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z',
    ];
    // بوابة لفين الطبي (TAS-3064): قائمتها أقسام الطبي والمختبر والمواعيد وحدها، وحين يكون لها نطاق يخرج القسم الطبي والمختبر من قائمة pos
    if (! $inSettings && \App\Support\Brand::host('med')) {
        $groups = \App\Support\Brand::onMed() ? array_filter(array_map(fn ($g) => $groups[$g] ?? null, array_combine(\App\Support\Brand::MED_GROUPS, \App\Support\Brand::MED_GROUPS)))
            : array_diff_key($groups, array_flip(\App\Support\Brand::MED_ONLY_GROUPS));
    }
    // الإضافات غير المفعّلة لا تظهر شاشاتها (قسم «الإضافات» في الإعدادات يفعّلها)، ولا الصفحات التي لا يملك الدور عرضها
    $groups = array_filter(array_map(fn ($items) => array_values(array_filter($items, fn ($i) => $i[0] === null || ($i[3] && $u->canRoute($i[0]) && \App\Support\Addons::routeOn($u->establishment, $i[0])))), $groups));
    // العنوان الفرعي يبقى فقط إن تبعه رابط، والقسم الذي فيه عناوين بلا روابط يُحذف
    $groups = array_filter(array_map(fn ($items) => array_values(array_filter($items, fn ($i, $k) => $i[0] !== null || (($items[$k + 1][0] ?? null) !== null), ARRAY_FILTER_USE_BOTH)), $groups));
    $navHref = fn (array $i) => route($i[0], $i[4] ?? []);
    // الرابط النشط = أدق تطابق (hr.eos.voucher → «نهاية الخدمة» مو «الموظفين» hr.*)
    $current = (string) request()->route()?->getName();
    // صفحات بلا عنصر خاص تتبع أقرب عنصر: محرر صفحات المتجر يتبع «تصميم المتجر»
    $current = ['online-stores.pages.edit' => 'online-stores.design'][$current] ?? $current;
    $activeRoute = collect($groups)->flatten(1)->pluck(0)->filter()->map(fn ($r) => [$r, $current === $r ? 1000 : (str_starts_with($current, ($base = str_replace('.index', '', $r)).'.') || $current === $base ? strlen($base) : -1)])
        ->filter(fn ($x) => $x[1] >= 0)->sortByDesc(1)->first()[0] ?? null;
    $isActive = fn ($route) => $route !== null && $route === $activeRoute;
    // عدد ما ينتظر الإجراء بجانب عنصر القائمة (من التنبيهات المخزنة 20 ثانية)، ومجموعه على القسم
    $navCounts = collect(\App\Support\Alerts::for($u))->pluck('count', 'key');
    $navCount = fn ($route) => (int) ($navCounts[['online-orders.index' => 'online_new', 'invoice-requests.index' => 'requests', 'transfer-requests.index' => 'trq_pending', 'purchase-requests.index' => 'pr_pending'][$route] ?? ''] ?? 0);
    $navBadge = fn (int $n) => $n ? '<span class="nav-count" aria-label="'.e(trans_choice('{1} طلب واحد بانتظار الإجراء|{2} طلبان بانتظار الإجراء|[3,10] :count طلبات بانتظار الإجراء|[11,*] :count طلبًا بانتظار الإجراء', $n)).'">'.($n > 99 ? '99+' : $n).'</span>' : '';
@endphp
<div class="flex min-h-screen">
    {{-- التابلت الأفقي (1024–1279): السايد بار أيقونات بس ويتوسع فوق المحتوى بالماوس (side-rail في app.css) --}}
    <div class="side-rail shrink-0 print:hidden">
    <aside tabindex="-1" class="app-side print:!hidden sticky top-0 hidden h-screen w-72 outline-none shrink-0 flex-col border-e border-slate-200 bg-white p-4 lg:flex dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-5 flex items-center gap-3 px-2">
            @if ($estLogo)<img src="{{ $estLogo }}" alt="" class="logo-img {{ $estLogoMono ? 'logo-mono' : '' }} h-12 w-14 shrink-0 object-contain">@endif
            <div class="rail-text min-w-0">
                <div class="truncate font-bold">{{ $storeName }}</div>
                @if ($estSub = \App\Support\Brand::onMed() ? \App\Support\Brand::name() : $u->establishment?->displaySubtitle())<div class="truncate text-xs text-slate-500">{{ $estSub }}</div>@endif
            </div>
        </div>
        @if ($inSettings)
            <div class="rail-text mb-3 rounded-xl bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('الإعدادات') }}</div>
        @endif
        {{-- أقسام السايد بار أكورديون: الضغط على القسم يفتحه ويقفل الثاني، وقسم الصفحة الحالية مفتوح (app.js: data-nav-toggle) --}}
        <nav class="-mx-1 flex-1 space-y-1 overflow-y-auto px-1" aria-label="{{ __('القائمة') }}">
            @foreach ($groups as $group => $items)
                @php $open = ! $group || collect($items)->contains(fn ($i) => $isActive($i[0])); @endphp
                <div @class(['space-y-1', 'pb-2' => ! $group]) data-nav-group>
                    @if ($group)
                        <button type="button" class="nav-group" data-nav-toggle aria-expanded="{{ $open ? 'true' : 'false' }}" title="{{ __($group) }}">
                            <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $groupIcons[$group] ?? $items[0][2] }}"/></svg>
                            <span class="rail-text flex-1 truncate text-start">{{ __($group) }}</span>
                            {!! $navBadge(collect($items)->sum(fn ($i) => $navCount($i[0]))) !!}
                            @if (collect($items)->contains(fn ($i) => $isActive($i[0])))<span class="rail-text size-1.5 rounded-full bg-current" aria-hidden="true"></span>@endif
                            <svg class="nav-chev rail-text size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                    @endif
                    <div @class(['space-y-0.5', 'nav-items' => (bool) $group]) data-nav-items @if (! $open) hidden @endif>
                        @foreach ($items as $item)
                            @php [$route, $label, $icon] = $item + [2 => null]; @endphp
                            @if ($route === null)<div class="nav-sub rail-text px-3 pb-0.5 pt-2 text-[11px] font-semibold text-slate-400 dark:text-slate-500">{{ __($label) }}</div>@continue @endif
                            <a href="{{ $navHref($item) }}" @class(['nav-link', 'active' => $isActive($route)]) title="{{ __($label) }}" @if ($isActive($route)) aria-current="page" @endif>
                                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                                <span class="rail-text flex-1 truncate">{{ __($label) }}</span>
                                {!! $navBadge($navCount($route)) !!}
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>
    </aside>
    </div>

    <div class="flex min-w-0 flex-1 flex-col">
        {{-- الرأس وتابات العمل والشريط الثاني ثابتة فوق عند التمرير --}}
        <div id="topBar" class="print:hidden sticky top-0 z-30">
        @if ($u?->establishment?->is_demo)
            {{-- حساب التجربة (TAS-3043، TAS-3182): وفي جلسة رابط التجربة زر الاشتراك (برابط المسوّق إن أنشأه مسوّق) --}}
            @php $pvLink = ($pvId = session(\App\Http\Controllers\Auth\PreviewLoginController::SESSION)) ? \App\Models\PreviewLink::with('marketer')->find($pvId) : null; @endphp
            <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1.5 border-b border-dashed border-slate-300 bg-slate-50 px-3 py-1.5 text-center text-xs text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300" data-demo-bar>
                <span><span class="badge badge-warn me-1.5">{{ __('حساب تجربة') }}</span>{{ __('لا تُرسل منه رسائل حقيقية، وكل رمز تحقق فيه 111111، والدفع الإلكتروني فيه تجريبي.') }}</span>
                @if ($pvLink)<a href="{{ \App\Platform\PreviewLinks::signupUrl($pvLink) }}" class="btn btn-primary !px-3 !py-1 text-xs" data-demo-signup>{{ __('ابدأ اشتراكك') }}</a>@endif
            </div>
        @endif
        <header class="app-top relative z-10 flex items-center justify-between gap-2 border-b border-slate-200 bg-white px-3 py-3 sm:gap-4 sm:px-6 dark:border-slate-800 dark:bg-slate-900">
            {{-- طيّ السايد بار وفتحه (الشاشات الكبيرة) --}}
            <button type="button" id="navRailToggle" class="hidden size-10 shrink-0 place-items-center rounded-xl text-slate-500 hover:bg-slate-100 hover:text-slate-900 xl:grid dark:hover:bg-slate-800 dark:hover:text-white" title="{{ __('طيّ القائمة الجانبية أو فتحها') }}" aria-label="{{ __('طيّ القائمة الجانبية أو فتحها') }}"
                onclick="toggleNavRail(this)">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            {{-- الجوال (TAS-2849): شعار المنشأة أو اسمها المختصر، ثم قائمة الشاشات بدل صف التبويبات. الشاشات الأكبر: تابات العمل — ws في app.js --}}
            <a href="{{ route('dashboard') }}" id="mBrand" class="flex h-10 max-w-[5.5rem] shrink-0 items-center sm:hidden" title="{{ $storeName }}" aria-label="{{ $storeName }}">
                @if ($estLogo)
                    <img src="{{ $estLogo }}" alt="" class="logo-img {{ $estLogoMono ? 'logo-mono' : '' }} max-h-9 max-w-full object-contain">
                @else
                    <span class="truncate text-sm font-extrabold leading-tight">{{ $u->establishment?->shortBrand() ?? \App\Support\Brand::name() }}</span>
                @endif
            </a>
            @php
                $activeItem = collect($groups)->flatten(1)->first(fn ($i) => $isActive($i[0]));
                $menuCount = collect($groups)->flatten(1)->sum(fn ($i) => $navCount($i[0]));
            @endphp
            <details id="mMenu" class="min-w-0 flex-1 sm:hidden" data-dropdown>
                <summary class="flex h-10 cursor-pointer list-none items-center gap-1.5 rounded-full border border-slate-200 px-3 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" aria-label="{{ __('القائمة') }}">
                    <svg class="size-4 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    <span class="min-w-0 flex-1 truncate">{{ $activeItem ? __($activeItem[1]) : ($inSettings ? __('الإعدادات') : __('القائمة')) }}</span>
                    @if ($menuCount)<span class="size-2 shrink-0 rounded-full bg-rose-600" aria-label="{{ __('طلبات بانتظار الإجراء') }}"></span>@endif
                    <svg class="size-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                </summary>
                <nav class="fixed inset-x-3 top-16 z-20 max-h-[75vh] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900" aria-label="{{ __('القائمة') }}">
                    @foreach ($groups as $group => $items)
                        @if ($group)<div class="px-3 pb-1 pt-3 text-xs font-semibold text-slate-500 dark:text-slate-400">{{ __($group) }}</div>@endif
                        @foreach ($items as $item)
                            @php [$route, $label, $icon] = $item + [2 => null]; @endphp
                            @if ($route === null)<div class="px-3 pb-0.5 pt-2 text-[11px] font-semibold text-slate-400 dark:text-slate-500">{{ __($label) }}</div>@continue @endif
                            <a href="{{ $navHref($item) }}" @class(['nav-link', 'active' => $isActive($route)]) @if ($isActive($route)) aria-current="page" @endif>
                                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                                <span class="flex-1 truncate">{{ __($label) }}</span>
                                {!! $navBadge($navCount($route)) !!}
                            </a>
                        @endforeach
                    @endforeach
                    @if ($canSettings)
                        <div class="my-1 border-t border-slate-100 dark:border-slate-800"></div>
                        <a href="{{ $inSettings ? route('dashboard') : route('settings.home') }}" class="nav-link">
                            <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $inSettings ? 'M4 4h6.5v6.5H4zM13.5 4H20v6.5h-6.5zM4 13.5h6.5V20H4zM13.5 13.5H20V20h-6.5z' : 'M10.3 4.3c.4-1.7 3-1.7 3.4 0a1.7 1.7 0 002.6 1.1c1.5-.9 3.3.8 2.4 2.4a1.7 1.7 0 001 2.5c1.8.5 1.8 3 0 3.5a1.7 1.7 0 00-1 2.5c.9 1.6-.9 3.3-2.4 2.4a1.7 1.7 0 00-2.6 1.1c-.4 1.7-3 1.7-3.4 0a1.7 1.7 0 00-2.6-1.1c-1.5.9-3.3-.8-2.4-2.4a1.7 1.7 0 00-1-2.5c-1.8-.5-1.8-3 0-3.5a1.7 1.7 0 001-2.5c-.9-1.6.9-3.3 2.4-2.4a1.7 1.7 0 002.6-1.1zM15 12a3 3 0 11-6 0 3 3 0 016 0z' }}"/></svg>
                            <span class="flex-1 truncate">{{ $inSettings ? __('لوحة التحكم') : __('الإعدادات') }}</span>
                        </a>
                    @endif
                </nav>
            </details>
            <div id="wsBar" class="hidden min-w-0 flex-1 items-center gap-1 sm:flex" role="tablist" aria-label="{{ __('الشاشات المفتوحة') }}">
                <div id="wsTabs" class="flex min-w-0 items-center gap-1 overflow-x-auto [scrollbar-width:none]"></div>
                <button type="button" id="wsNew" class="grid size-8 shrink-0 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" title="{{ __('تبويب جديد') }} (Alt+T)" aria-label="{{ __('تبويب جديد') }}">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                </button>
            </div>
            <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
                {{-- زر واحد للتنقل: من لوحة التحكم إلى الإعدادات، ومن الإعدادات إلى لوحة التحكم --}}
                @if ($canSettings)
                    @if ($inSettings)
                        {{-- نص وأيقونة بلا تعبئة (#90): لا يطغى على الشريط بلون داكن --}}
                        <a href="{{ route('dashboard') }}" class="hidden h-10 items-center gap-2 rounded-full px-3 text-sm font-medium hover:bg-slate-100 sm:flex sm:px-4 dark:hover:bg-slate-800" title="{{ __('لوحة التحكم') }}" data-to-dashboard>
                            <svg class="size-5 text-slate-500 dark:text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="6.5" height="6.5" rx="2"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="2"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="2"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="2"/></svg><span class="hidden sm:inline">{{ __('لوحة التحكم') }}</span>
                        </a>
                    @else
                        <a href="{{ route('settings.home') }}" class="hidden h-10 items-center gap-2 rounded-full px-3 text-sm font-medium hover:bg-slate-100 sm:flex sm:px-4 dark:hover:bg-slate-800" title="{{ __('الإعدادات') }}" data-to-settings>
                            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M10.3 4.3c.4-1.7 3-1.7 3.4 0a1.7 1.7 0 002.6 1.1c1.5-.9 3.3.8 2.4 2.4a1.7 1.7 0 001 2.5c1.8.5 1.8 3 0 3.5a1.7 1.7 0 00-1 2.5c.9 1.6-.9 3.3-2.4 2.4a1.7 1.7 0 00-2.6 1.1c-.4 1.7-3 1.7-3.4 0a1.7 1.7 0 00-2.6-1.1c-1.5.9-3.3-.8-2.4-2.4a1.7 1.7 0 00-1-2.5c-1.8-.5-1.8-3 0-3.5a1.7 1.7 0 001-2.5c-.9-1.6.9-3.3 2.4-2.4a1.7 1.7 0 002.6-1.1z"/><circle cx="12" cy="12" r="3"/></svg><span class="hidden sm:inline">{{ __('الإعدادات') }}</span>
                        </a>
                    @endif
                @endif
                {{-- الجرس: تنبيهات تحتاج إجراء حسب الصلاحية --}}
                @php $alerts = \App\Support\UserPrefs::bellAlerts($u, \App\Support\Alerts::for($u)); $urgent = collect($alerts)->whereIn('level', ['bad', 'warn'])->count(); $mine = $u->bellNotifications(); $unread = $mine->whereNull('read_at')->count(); $bell = count($alerts) + $unread; @endphp
                <details class="relative" data-dropdown>
                    <summary data-bell="{{ $bell }}" class="relative grid size-10 cursor-pointer list-none place-items-center rounded-full hover:bg-slate-100 dark:hover:bg-slate-800" title="{{ __('التنبيهات') }}" aria-label="{{ __('التنبيهات') }}">
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M6 8a6 6 0 1112 0c0 7 3 8 3 8H3s3-1 3-8M10 20a2 2 0 004 0"/></svg>
                        @if ($bell)<span @class(['absolute -end-0.5 -top-0.5 grid min-w-5 place-items-center rounded-full px-1 text-[11px] font-bold text-white tabular-nums', 'bg-rose-600' => $urgent || $unread, 'bg-slate-500' => ! $urgent && ! $unread])>{{ $bell }}</span>@endif
                    </summary>
                    <div class="fixed inset-x-3 top-16 z-20 max-h-[70vh] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-2 shadow-xl sm:absolute sm:inset-x-auto sm:end-0 sm:top-auto sm:mt-2 sm:w-96 dark:border-slate-700 dark:bg-slate-900">
                        @if ($mine->isNotEmpty())
                            <div class="flex items-center justify-between px-3 py-2"><span class="text-sm font-semibold">{{ __('إشعاراتي') }}</span>@if ($unread)<form method="POST" action="{{ route('my-notifications.read-all') }}">@csrf<button class="text-xs text-slate-500 hover:underline">{{ __('تعليم الكل كمقروء') }}</button></form>@endif</div>
                            {{-- المقروء يبقى 24 ساعة بعد فتحه بشكل باهت بلا نقطة (TAS-3235) --}}
                            @foreach ($mine as $n)
                                <a href="{{ route('my-notifications.open', $n->id) }}" @class(['flex items-start gap-3 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800', 'opacity-60' => $n->read_at]) data-notif="{{ $n->read_at ? 'read' : 'unread' }}">
                                    <span @class(['mt-1.5 size-2 shrink-0 rounded-full', 'border border-slate-300 dark:border-slate-600' => $n->read_at, 'bg-emerald-500' => ! $n->read_at && ($n->data['tone'] ?? '') === 'good', 'bg-rose-500' => ! $n->read_at && ($n->data['tone'] ?? '') === 'bad', 'bg-slate-400' => ! $n->read_at && ! in_array($n->data['tone'] ?? '', ['good', 'bad'], true)])></span>
                                    <span class="min-w-0 flex-1"><span @class(['block text-sm', 'font-medium' => ! $n->read_at])>{{ $n->data['title'] ?? '' }}</span><span class="block text-xs text-slate-500">{{ $n->data['body'] ?? '' }}</span></span>
                                    <span class="whitespace-nowrap text-[11px] text-slate-400">{{ $n->created_at->diffForHumans(short: true) }}</span>
                                </a>
                            @endforeach
                            <div class="my-1 border-t border-slate-100 dark:border-slate-800"></div>
                        @endif
                        <div class="px-3 py-2 text-sm font-semibold">{{ __('يحتاج انتباهك') }}</div>
                        @include('partials.alerts-list')
                    </div>
                </details>
                {{-- الوضع بجوار الجرس، واللغة بجوار اسم المستخدم (#95) --}}
                <button type="button" onclick="toggleTheme()" class="hidden size-10 place-items-center sm:grid rounded-full hover:bg-slate-100 dark:hover:bg-slate-800" title="{{ __('الوضع الفاتح/الداكن') }}">
                    <svg class="size-5 dark:hidden" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
                    <svg class="hidden size-5 dark:block" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.9 4.9l1.4 1.4m11.4 11.4l1.4 1.4M2 12h2m16 0h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                </button>
                {{-- اللغة: زر يبدّل بين العربية والإنجليزية، وقائمة إذا كان للمستخدم لغة جنسية (الهندية أو البنغالية) --}}
                @php $cur = app()->getLocale(); $langs = \App\Support\Locales::for($u); $others = array_values(array_diff($langs, [$cur])); @endphp
                @if (count($langs) === 2)
                    <form method="POST" action="{{ route('locale') }}" class="hidden sm:block">@csrf
                        <input type="hidden" name="locale" value="{{ $others[0] }}">
                        <button class="grid size-10 place-items-center rounded-full hover:bg-slate-100 dark:hover:bg-slate-800" title="{{ \App\Support\Locales::NAMES[$others[0]] }}" aria-label="{{ \App\Support\Locales::NAMES[$others[0]] }}" lang="{{ $others[0] }}" data-lang-btn><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h8M8 3v2m2 0c-.6 3.6-2.8 6.6-6 8.5M6.5 9c1 1.8 2.6 3.3 4.5 4.3M12.5 21l4-9 4 9m-6.8-3h5.6"/></svg></button>
                    </form>
                @else
                    <details class="relative hidden sm:block" data-dropdown>
                        <summary class="grid size-10 cursor-pointer list-none place-items-center rounded-full hover:bg-slate-100 dark:hover:bg-slate-800" title="{{ __('اللغة') }}" aria-label="{{ __('اللغة') }}" lang="{{ $cur }}" data-lang-btn><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h8M8 3v2m2 0c-.6 3.6-2.8 6.6-6 8.5M6.5 9c1 1.8 2.6 3.3 4.5 4.3M12.5 21l4-9 4 9m-6.8-3h5.6"/></svg></summary>
                        <div class="absolute end-0 mt-2 w-40 rounded-2xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                            @foreach ($langs as $l)
                                <form method="POST" action="{{ route('locale') }}">@csrf<input type="hidden" name="locale" value="{{ $l }}"><button class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800 {{ $l === $cur ? 'font-bold' : '' }}" lang="{{ $l }}" @if ($l === $cur) aria-current="true" @endif>{{ \App\Support\Locales::NAMES[$l] }}@if ($l === $cur)<span aria-hidden="true">✓</span>@endif</button></form>
                            @endforeach
                        </div>
                    </details>
                @endif
                {{-- المستخدم: الاسم والدور والخروج --}}
                <details class="relative" data-dropdown>
                    <summary class="flex cursor-pointer list-none items-center gap-2 rounded-full border border-slate-200 p-1 sm:pe-3 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">
                        <span class="grid size-8 place-items-center rounded-full bg-brand-600 text-sm font-bold text-on-brand">{{ mb_substr($u->name, 0, 1) }}</span>
                        <span class="hidden text-sm font-medium sm:block">{{ $u->name }}</span>
                        <svg class="hidden size-4 text-slate-400 sm:block" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>
                    </summary>
                    <div class="absolute end-0 mt-2 w-56 rounded-2xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                        <div class="px-3 py-2"><div class="font-semibold">{{ $u->name }}</div><div class="text-xs text-slate-500">{{ __($u->roleName()) }} · <span dir="ltr">{{ $u->email }}</span></div></div>
                        @foreach ($others as $l)
                            <form method="POST" action="{{ route('locale') }}" class="sm:hidden">@csrf<input type="hidden" name="locale" value="{{ $l }}"><button class="w-full rounded-xl px-3 py-2 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800" lang="{{ $l }}">{{ \App\Support\Locales::NAMES[$l] }}</button></form>
                        @endforeach
                        <button type="button" onclick="toggleTheme()" class="w-full rounded-xl px-3 py-2 text-start text-sm hover:bg-slate-100 sm:hidden dark:hover:bg-slate-800"><span class="dark:hidden">{{ __('الوضع الداكن') }}</span><span class="hidden dark:inline">{{ __('الوضع الفاتح') }}</span></button>
                        <a href="{{ route('me.account') }}" @class(['flex items-center gap-2 rounded-xl px-3 py-2 text-sm hover:bg-slate-100 dark:hover:bg-slate-800', 'font-semibold' => request()->routeIs('me.account')]) data-account-link>
                            <svg class="size-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6l7-3z"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4"/></svg>{{ __('حسابي وتسجيل الدخول') }}
                        </a>
                        <a href="{{ route('preferences') }}" @class(['flex items-center gap-2 rounded-xl px-3 py-2 text-sm hover:bg-slate-100 dark:hover:bg-slate-800', 'font-semibold' => request()->routeIs('preferences')]) data-prefs-link>
                            <svg class="size-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/></svg>{{ __('التفضيلات') }}
                        </a>
                        <form method="POST" action="{{ route('logout') }}" class="border-t border-slate-200 pt-1 dark:border-slate-800" onsubmit="window.caches?.delete('sabeel-pos-v1')">@csrf<button class="w-full rounded-xl px-3 py-2 text-start text-sm text-rose-600 hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('تسجيل الخروج') }}</button></form>
                    </div>
                </details>
            </div>
        </header>
        <nav id="mobileNav" class="app-top print:hidden hidden gap-1 sm:flex overflow-x-auto border-b border-slate-200 bg-white px-3 py-2 lg:hidden dark:border-slate-800 dark:bg-slate-900">
            @foreach (collect($groups)->flatten(1)->filter(fn ($i) => $i[0] !== null) as $item)
                @php [$route, $label] = $item; @endphp
                <a href="{{ $navHref($item) }}" @class(['nav-link shrink-0', 'active' => $isActive($route)])>{{ __($label) }}{!! $navBadge($navCount($route)) !!}</a>
            @endforeach
        </nav>

        {{-- شريط ثانٍ تحت الرأس (مثل تابات الفواتير في نقطة البيع) --}}
        @isset($subbar)
            <div class="print:hidden border-b border-slate-200 bg-slate-50 px-3 py-1.5 sm:px-6 dark:border-slate-800 dark:bg-slate-950">{{ $subbar }}</div>
        @endisset
        </div>

        <main class="w-full flex-1 px-6 pb-6 pt-3 2xl:px-10">
            {{-- عنوان الصفحة وأزرارها ثابتة تحت الرأس عند التمرير (الشاشات من sm؛ --stick = ارتفاع الرأس، من app.js) --}}
            {{-- العنوان والأزرار في صف واحد، والوصف تحتهما بكامل العرض (الجوال: العنوان ثم الوصف ثم الأزرار) --}}
            <div id="pageHead" @class(['-mx-6 grid items-center gap-x-4 bg-slate-50 px-6 transition-shadow print:hidden sm:grid-cols-[minmax(min(50%,24rem),1fr)_auto] 2xl:-mx-10 2xl:px-10 dark:bg-slate-950', 'mb-3 gap-y-1 py-3 sm:sticky sm:top-[var(--stick,0px)] sm:z-[25]' => ! request()->routeIs('pos'), 'mb-2 gap-y-0 py-1.5 grid-cols-[minmax(0,1fr)_auto] sm:grid-cols-[auto_1fr]' => request()->routeIs('pos')])>
                {{-- نقطة البيع: رأس مضغوط — العنوان ووصفه في عمود، والأزرار صف واحد بمحاذاتهما، بلا فراغ تحته --}}
                @php $compactHead = request()->routeIs('pos'); @endphp
                @isset($titleAside)
                    {{-- عنصر بجوار العنوان (مثل مبدّل لوحة الفروع والمتجر، طلب حسن #35) --}}
                    <div class="flex min-w-0 flex-wrap items-center justify-between gap-x-4 gap-y-2 max-sm:flex-nowrap sm:col-start-1 sm:row-start-1 sm:justify-start">
                        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $title ?? __('لوحة التحكم') }}</h1>
                        {{ $titleAside }}
                    </div>
                @else
                <h1 @class(['font-extrabold tracking-tight sm:col-start-1 sm:row-start-1', 'text-2xl sm:text-3xl' => ! $compactHead, 'col-start-1 row-start-1 text-xl leading-tight sm:self-end sm:text-2xl' => $compactHead])>{{ $title ?? __('لوحة التحكم') }}</h1>
                @endisset
                <p @class(['text-sm text-slate-500 sm:row-start-2', 'sm:col-span-2' => ! $compactHead, 'col-start-1 row-start-2 sm:self-start text-xs' => $compactHead])>{{ $subtitle ?? __('آخر تحديث: :time', ['time' => now()->timezone(config('app.display_timezone'))->translatedFormat('H:i')]) }}</p>
                {{-- نقطة البيع على الجوال: الأزرار كلها في قائمة «الإجراءات» بجانب العنوان (طلب حسن 01/12) --}}
                @isset($actions)<div @class(['flex gap-2 sm:col-start-2 sm:row-start-1 sm:justify-end', 'flex-wrap max-sm:mt-2' => ! $compactHead, 'pos-head-actions col-start-2 row-span-2 row-start-1 flex-wrap items-center justify-end gap-y-1.5 self-center max-sm:flex-nowrap min-[1400px]:flex-nowrap' => $compactHead])>{{ $actions }}</div>@endisset
            </div>
            @php $platformSub = request()->attributes->get('platform_sub') ?? \App\Models\Subscription::with('plan')->where('establishment_id', $u->establishment_id)->first(); @endphp
            {{-- حساب المعاينة (TAS-3174) لا يُعرض عليه الدفع --}}
            @if ($platformSub && in_array($platformSub->state(), ['pending', 'trial', 'grace'], true) && ! request()->routeIs('subscription.*') && ! str_ends_with(strtolower((string) $u->email), '@'.\App\Platform\DemoAccounts::DOMAIN))
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm dark:border-slate-700 dark:bg-slate-900" data-sub-banner>
                    <span>
                        @if ($platformSub->state() === 'pending')
                            {{ __('اشتراكك بانتظار الدفع: أكمل التحويل قبل :date ليستمر الدخول، ومعه ضمان استرداد كامل لمدة شهر من أول دفعة.', ['date' => $platformSub->pay_by->timezone(config('app.display_timezone'))->format('d/m/Y')]) }}
                        @elseif ($platformSub->state() === 'trial')
                            {{ __('مهلة اشتراك «:plan» قبل الدفع: المتبقي :days.', ['plan' => $platformSub->plan->name, 'days' => app()->isLocale('en') ? trans_choice(':count day|:count days', max(1, $platformSub->daysLeft()), ['count' => max(1, $platformSub->daysLeft())]) : \App\Models\Subscription::daysText($platformSub->daysLeft())]) }}
                        @else
                            {{ __('انتهت الفترة المدفوعة في :date. جدّد الاشتراك قبل إيقاف الدخول.', ['date' => $platformSub->ends_at->timezone(config('app.display_timezone'))->format('d/m/Y')]) }}
                        @endif
                    </span>
                    @if ($u->isOwner())<a href="{{ route('subscription.show') }}" class="btn btn-primary">{{ __('الاشتراك والدفع') }}</a>@endif
                </div>
            @endif
            @include('partials.toasts', ['withErrors' => ! ($inlineErrors ?? false)])
            {{ $slot }}
        </main>
    </div>
</div>
<script>
    // قائمة الجوال: نخلي الصفحة الحالية ظاهرة في الشريط
    document.querySelector('#mobileNav .active')?.scrollIntoView({inline: 'center', block: 'nearest'});
    // قائمة الجوال المنسدلة (TAS-2849): تفتح والشاشة الحالية ظاهرة فيها
    document.getElementById('mMenu')?.addEventListener('toggle', (e) => { if (e.target.open) e.target.querySelector('.active')?.scrollIntoView({block: 'center'}); });
</script>
@include('partials.open-form')
</body>
</html>
