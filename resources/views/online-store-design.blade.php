<x-layouts.app :title="__('تصميم المتجر').' — '.$store->name" :subtitle="__('شكّل واجهة متجرك وصفحاته، والألوان والخط من «الألوان والخط».')">
    <x-slot:actions>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('المتاجر') }}</a>
        <a href="{{ route('online-stores.themes.index', $store) }}" class="btn btn-ghost" data-themes-link>{{ __('الثيمات') }}</a>
        <a href="{{ route('online-stores.editor', $store) }}" class="btn btn-primary" data-editor-link>{{ __('المحرر المرئي') }}</a>
        <a href="{{ route('online-stores.banners', $store) }}" class="btn btn-ghost">{{ __('البنرات الإعلانية') }}</a>
        @if (\App\Support\Addons::on(auth()->user()->establishment, 'online_store'))<a href="{{ route('appearance.index', ['surface' => 'store']) }}" class="btn btn-ghost">{{ __('الألوان والخط') }}</a>@endif
        <a href="{{ $store->url() }}" target="_blank" class="btn btn-ghost">{{ __('فتح المتجر') }} ↗</a>
    </x-slot:actions>

    @if ($errors->any())<div class="mb-4 rounded-xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif

    @php
        $f = $design['footer'];
        $row = $design['catrow'];
        $isDevice = $device !== 'general';
        $titles = ['home' => __('الرئيسية: الواجهة وأقسامها والبنرات وشريط الإعلان'), 'style' => __('الخلفية والخط والأحجام'), 'categories' => __('صف الأقسام'), 'listing' => __('صفحة الأقسام والبحث'), 'product' => __('صفحة المنتج وشريط الشراء'),
            'icons' => __('الرأس: ألوانه والشعار والأيقونات والشريط العلوي'), 'nav' => __('شريط التنقل السفلي'), 'featured' => __('أصناف مميزة والتوفر في الفروع'), 'footer' => __('التذييل'),
            'cart' => __('صفحة السلة'), 'checkout' => __('إتمام الطلب'), 'popups' => __('النوافذ المنبثقة'), 'pages' => __('الصفحات')];
        $sectionsNav = [
            'desktop' => [__('سطح المكتب'), __('الشاشات الكبيرة: الرأس والبنرات وترتيب الرئيسية وأعمدة المنتجات.'), 'M3 5h18v11H3zM8 20h8M12 16v4'],
            'mobile' => [__('الجوال'), __('الشاشات الصغيرة: شريط التنقل السفلي والبنرات وترتيب الرئيسية وأعمدة المنتجات.'), 'M8 2h8a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM11 18h2'],
            'general' => [__('عام'), __('للجهازين معًا: الخلفية والخط، والأصناف المميزة والتذييل والسلة وإتمام الطلب والنوافذ والصفحات.'), 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z'],
        ];
        $other = $device === 'mobile' ? 'desktop' : 'mobile';
        $own = $isDevice && $store->hasDeviceDesign($device);
        $previewUrl = $store->url().'?device='.($device === 'general' ? 'desktop' : $device);
    @endphp

    {{-- ثلاثة أقسام (TAS-2862): لكل جهاز هويته وإعداداته، والمشترك في «عام» --}}
    <nav class="mb-4 grid grid-cols-3 gap-2 sm:gap-3" aria-label="{{ __('أقسام التصميم') }}" data-design-devices>
        @foreach ($sectionsNav as $k => [$label, $hint, $icon])
            <a href="{{ route('online-stores.design', [$store, 'device' => $k]) }}" @if ($device === $k) aria-current="page" @endif
               class="flex flex-col items-center gap-2 rounded-2xl border p-3 text-center transition sm:flex-row sm:items-start sm:gap-3 sm:p-4 sm:text-start {{ $device === $k ? 'border-slate-900 bg-white ring-1 ring-slate-900 dark:border-white dark:bg-slate-900 dark:ring-white' : 'border-slate-200 bg-white/60 hover:border-slate-400 dark:border-slate-800 dark:bg-slate-900/40 dark:hover:border-slate-600' }}">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl {{ $device === $k ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' }}"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg></span>
                <span class="min-w-0">
                    <span class="flex flex-wrap items-center justify-center gap-x-2 gap-y-1 font-bold sm:justify-start">{{ $label }}
                        @if ($k !== 'general')<span class="whitespace-nowrap rounded-full px-2 py-0.5 text-[10px] font-medium sm:text-[11px] {{ $store->hasDeviceDesign($k) ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400' }}">{{ $store->hasDeviceDesign($k) ? __('إعدادات خاصة') : __('يتبع المشترك') }}</span>@endif
                    </span>
                    <span class="mt-1 hidden text-xs text-slate-500 sm:block">{{ $hint }}</span>
                </span>
            </a>
        @endforeach
    </nav>

    @if ($isDevice)
        <div class="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900" data-device-bar>
            <p class="min-w-0 flex-1 basis-full text-slate-600 sm:basis-64 dark:text-slate-300">{{ $own ? __('يرى زوار :device هذه الإعدادات، وتغييرها لا يمسّ :other.', ['device' => __(\App\Models\OnlineStore::DESIGN_DEVICES[$device]), 'other' => __(\App\Models\OnlineStore::DESIGN_DEVICES[$other])])
                : __(':device يتبع الإعدادات المشتركة الآن، وأول حفظ هنا يجعلها خاصة به دون أن يمسّ :other.', ['device' => __(\App\Models\OnlineStore::DESIGN_DEVICES[$device]), 'other' => __(\App\Models\OnlineStore::DESIGN_DEVICES[$other])]) }}</p>
            <form method="post" action="{{ route('online-stores.design.device', $store) }}" data-confirm="{{ __('ستحلّ إعدادات :other محل إعدادات :device الحالية. هل تريد المتابعة؟', ['device' => __(\App\Models\OnlineStore::DESIGN_DEVICES[$device]), 'other' => __(\App\Models\OnlineStore::DESIGN_DEVICES[$other])]) }}">
                @csrf @method('PUT')<input type="hidden" name="device" value="{{ $device }}"><input type="hidden" name="action" value="copy">
                <button class="btn btn-ghost !py-1.5 text-sm">{{ $device === 'mobile' ? __('انسخ من سطح المكتب') : __('انسخ من الجوال') }}</button>
            </form>
            {{-- المعاينة على الشاشات التي لا تتسع لها بجانب الإعدادات (TAS-3771): نافذة بالمعاينة نفسها --}}
            <button type="button" class="btn btn-ghost !py-1.5 text-sm 2xl:hidden" data-preview-open>{{ __('معاينة') }}</button>
            @if ($own)
                <form method="post" action="{{ route('online-stores.design.device', $store) }}" data-confirm="{{ __('ستُحذف إعدادات :device الخاصة ويعود إلى الإعدادات المشتركة. هل تريد المتابعة؟', ['device' => __(\App\Models\OnlineStore::DESIGN_DEVICES[$device])]) }}">
                    @csrf @method('PUT')<input type="hidden" name="device" value="{{ $device }}"><input type="hidden" name="action" value="reset">
                    <button class="btn btn-ghost !py-1.5 text-sm">{{ __('أعِده إلى المشترك') }}</button>
                </form>
            @endif
        </div>
    @endif

    {{-- فهرس القسم في شريط جانبي ثابت على الشاشات الكبيرة، وشريط أفقي على الجوال (طلب حسن #27): كل الإعدادات ظاهرة بالترتيب، والفهرس ينقل إليها --}}
    @php
        $short = ['home' => __('الرئيسية'), 'style' => __('الخلفية والخط'), 'categories' => __('صف الأقسام'), 'listing' => __('صفحة الأقسام والبحث'), 'product' => __('صفحة المنتج'),
            'icons' => __('الرأس والشعار'), 'nav' => __('الشريط السفلي'), 'featured' => __('الأصناف المميزة'), 'footer' => __('التذييل'),
            'cart' => __('صفحة السلة'), 'checkout' => __('إتمام الطلب'), 'popups' => __('النوافذ المنبثقة'), 'pages' => __('الصفحات')];
        $hints = ['home' => __('الواجهة والأقسام والبنرات وشريط الإعلان'), 'style' => __('الأحجام والمسافات'), 'product' => __('شريط الشراء وعرض المنتج'),
            'icons' => __('الألوان والأيقونات والشريط العلوي'), 'featured' => __('التوفر في الفروع'), 'cart' => __('الملخص وشريط التوصيل المجاني والاقتراحات')];
    @endphp
    <div class="items-start lg:grid lg:grid-cols-[15rem_minmax(0,1fr)] lg:gap-6">
    <nav class="sticky top-[var(--stick2,0px)] z-20 -mx-6 mb-4 flex gap-1 overflow-x-auto border-b border-slate-200 bg-slate-50 px-6 py-2 dark:border-slate-800 dark:bg-slate-950
                lg:top-[calc(var(--stick2,0px)+1rem)] lg:mx-0 lg:mb-0 lg:max-h-[calc(100vh-var(--stick2,0px)-2rem)] lg:flex-col lg:gap-0.5 lg:overflow-y-auto lg:rounded-2xl lg:border lg:bg-white lg:p-2 dark:lg:bg-slate-900"
         aria-label="{{ __('فهرس التصميم') }}" data-design-index>
        <p class="hidden px-3 pb-2 pt-1 text-xs font-semibold text-slate-500 lg:block">{{ __('أقسام :device', ['device' => $sectionsNav[$device][0]]) }}</p>
        @foreach ($panels as $k)
            <a href="#panel-{{ $k }}" title="{{ $titles[$k] }}" data-index-link="{{ $k }}"
               class="group shrink-0 rounded-full px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-200 hover:text-slate-900 aria-[current=true]:bg-slate-900 aria-[current=true]:text-white dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white dark:aria-[current=true]:bg-white dark:aria-[current=true]:text-slate-900
                      lg:flex lg:items-start lg:gap-2.5 lg:rounded-xl lg:px-3 lg:py-2">
                <span class="hidden size-6 shrink-0 place-items-center rounded-lg bg-slate-100 text-[11px] font-bold tabular-nums text-slate-500 group-aria-[current=true]:bg-white/20 group-aria-[current=true]:text-current dark:bg-slate-800 lg:grid">{{ $loop->iteration }}</span>
                <span class="min-w-0">
                    <span class="block font-medium lg:font-semibold"><span class="lg:hidden">{{ $titles[$k] }}</span><span class="hidden lg:inline">{{ $short[$k] ?? $titles[$k] }}</span></span>
                    @isset($hints[$k])<span class="mt-0.5 hidden text-xs leading-5 opacity-70 lg:block">{{ $hints[$k] }}</span>@endisset
                </span>
            </a>
        @endforeach
    </nav>

    <div class="grid min-w-0 items-start gap-5 {{ $isDevice ? '2xl:grid-cols-[minmax(0,1fr)_22rem]' : '' }}">
    <div class="min-w-0">
    <form method="post" action="{{ route('online-stores.design.update', $store) }}" enctype="multipart/form-data" id="designForm">
        @csrf @method('PUT')
        <input type="hidden" name="device" value="{{ $isDevice ? $device : '' }}">
        <input type="hidden" name="tab" value="{{ $jump }}" data-tab-field>
        @if (in_array('home', $panels, true))
        <h2 class="design-h" id="h-home">{{ $titles['home'] }}</h2>
        <div class="space-y-5" id="panel-home" data-panel="home">
            <section class="card">
                <h2 class="text-base font-bold">{{ __('أقسام الرئيسية') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('بالترتيب الذي تظهر به. غيّر العنوان أو اتركه فارغًا للعنوان الافتراضي، وأضف عنوانًا فرعيًا يظهر تحته.') }}</p>
                <ol id="sections" class="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700">
                    @foreach ($design['sections'] as $i => $s)
                        <li class="flex flex-wrap items-center gap-3 p-3" data-key="{{ $s['key'] }}">
                            <input type="hidden" data-name="key" value="{{ $s['key'] }}">
                            @if (! empty($s['removed']))<input type="hidden" data-name="removed" value="1">@endif
                            <label class="flex min-w-36 items-center gap-2 text-sm font-medium"><input type="hidden" data-name="on" value="0"><input type="checkbox" data-name="on" value="1" @checked($s['on'])> {{ $s['key'] === 'steps' ? __('الخط الزمني') : $s['default_title'] }}</label>
                            @if (isset($s['block']))
                                {{-- قسم أُضيف من المحرر المرئي (TAS-3757): يُرتَّب ويُظهر هنا، ويُحرَّر محتواه في المحرر --}}
                                <a href="{{ route('online-stores.editor', $store) }}" class="flex-1 truncate text-xs text-slate-500 underline-offset-4 hover:underline" data-editor-block>{{ $s['title'] !== $s['default_title'] ? $s['title'].' · ' : '' }}{{ __('يُحرَّر في المحرر المرئي') }}</a>
                            @elseif (! in_array($s['key'], ['announcement', 'banners'], true))
                                <input data-name="title" value="{{ $s['title_ar'] }}" class="input !w-auto flex-1 !py-1.5 text-sm" maxlength="60" dir="rtl" placeholder="{{ $s['default_title'] }}" aria-label="{{ __('عنوان القسم') }}">
                            @else
                                <span class="flex-1"></span>
                            @endif
                            <span class="flex gap-1">
                                <button type="button" class="btn btn-ghost !px-2 !py-1" data-move="-1" aria-label="{{ __('أعلى') }}">↑</button>
                                <button type="button" class="btn btn-ghost !px-2 !py-1" data-move="1" aria-label="{{ __('أسفل') }}">↓</button>
                            </span>
                            {{-- العنوان بالإنجليزية والعنوان الفرعي تحت العنوان (TAS-2976) --}}
                            @unless (in_array($s['key'], ['announcement', 'banners', 'promos'], true) || isset($s['block']))
                                <div class="grid basis-full gap-2 sm:grid-cols-3">
                                    <input data-name="title_en" value="{{ $s['title_en'] }}" class="input !py-1.5 text-sm" maxlength="60" dir="ltr" placeholder="{{ __('العنوان بالإنجليزية') }}" aria-label="{{ __('العنوان بالإنجليزية') }}">
                                    <input data-name="subtitle" value="{{ $s['subtitle_ar'] }}" class="input !py-1.5 text-sm" maxlength="120" dir="rtl" placeholder="{{ __('عنوان فرعي (اختياري)') }}" aria-label="{{ __('العنوان الفرعي') }}">
                                    <input data-name="subtitle_en" value="{{ $s['subtitle_en'] }}" class="input !py-1.5 text-sm" maxlength="120" dir="ltr" placeholder="{{ __('العنوان الفرعي بالإنجليزية') }}" aria-label="{{ __('العنوان الفرعي بالإنجليزية') }}">
                                </div>
                            @endunless
                        </li>
                    @endforeach
                </ol>
            </section>

            @include('online-store-design-splash')
            @include('online-store-design-intro')
            @include('online-store-design-hero')
            @include('online-store-design-steps')
        </div>
        @endif

        @if (in_array('featured', $panels, true))
        <h2 class="design-h" id="h-featured">{{ $titles['featured'] }}</h2>
        <div class="grid gap-5 lg:grid-cols-2" id="panel-featured" data-panel="featured">
            <section class="card">
                <input type="hidden" name="featured_form" value="1">
                <div class="flex items-center justify-between gap-2"><h2 class="text-base font-bold">{{ __('أصناف مميزة') }}</h2><span class="text-xs text-slate-500"><span id="featCount" class="tabular-nums">{{ count($design['featured']) }}</span> / {{ \App\Models\OnlineStore::MAX_FEATURED }}</span></div>
                <p class="mt-1 text-xs text-slate-500">{{ __('تظهر في قسم «أصناف مميزة» بترتيب اختيارها.') }}</p>
                <input id="featFilter" class="input mt-3 !py-1.5 text-sm" placeholder="{{ __('ابحث عن صنف…') }}" aria-label="{{ __('بحث') }}">
                <div class="mt-2 max-h-96 space-y-0.5 overflow-y-auto" id="featList">
                    @foreach ($products->sortBy(fn ($p) => ($i = array_search($p['id'], $design['featured'], true)) === false ? 999 : $i) as $p)
                        <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-50 dark:hover:bg-slate-800" data-name="{{ mb_strtolower($p['name']) }}"><input type="checkbox" name="featured[]" value="{{ $p['id'] }}" @checked(in_array($p['id'], $design['featured'], true))> {{ $p['name'] }}</label>
                    @endforeach
                </div>
            </section>
            <section class="card" data-branches-shown>
                <h2 class="text-base font-bold">{{ __('التوفر في الفروع') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('الفروع التي تظهر في صفحة المنتج مع حالة توفره (متوفر، كمية محدودة، غير متوفر) دون كشف الكمية.') }}</p>
                <input type="hidden" name="branches_form" value="1">
                <div class="mt-3 space-y-1">
                    @foreach ($branches as $b)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="branches_shown[]" value="{{ $b->id }}" @checked(! in_array($b->id, $design['hidden_branches'], true))> {{ $b->name }}</label>
                    @endforeach
                </div>
            </section>
            {{-- صفحة مواقع الفروع (TAS-2917): العرض والرسالة الجاهزة لواتساب --}}
            <section class="card lg:col-span-2" data-branches-page>
                <input type="hidden" name="branches_page_form" value="1">
                <h2 class="text-base font-bold">{{ __('صفحة مواقع الفروع') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('طريقة عرض الفروع للعملاء. مع «خريطة وقائمة» يظهر للعميل زر للتبديل بين العرضين. والخريطة تحتاج مفتاح خرائط Google من المنصة، وبدونه تظهر القائمة.') }}</p>
                <div class="mt-3 grid gap-2 sm:grid-cols-3" role="radiogroup" aria-label="{{ __('عرض الفروع') }}">
                    @foreach (\App\Models\OnlineStore::BRANCH_VIEWS as $k => $label)
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2.5 text-sm has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white"><input type="radio" name="branches_page[view]" value="{{ $k }}" @checked($design['branches_page']['view'] === $k)> {{ __($label) }}</label>
                    @endforeach
                </div>
                <label class="label mt-4" for="bpWa">{{ __('رسالة واتساب الجاهزة') }}</label>
                <textarea id="bpWa" name="branches_page[wa_text]" rows="2" maxlength="300" class="input" placeholder="{{ __(\App\Models\OnlineStore::BRANCH_WA_TEXT) }}">{{ $design['branches_page']['wa_text'] }}</textarea>
                <p class="mt-1 text-xs text-slate-500">{{ __('يكتبها العميل جاهزة عند الضغط على «واتساب» في بطاقة الفرع. استخدم {store} لاسم المتجر و{branch} لاسم الفرع، واتركها فارغة للرسالة الافتراضية. رقم واتساب الفرع من «الفروع» في الإعدادات.') }}</p>
            </section>
        </div>
        @endif

        @include('online-store-icon-picker')
        @foreach (['style' => 'style', 'categories' => 'catrow', 'listing' => 'listing', 'product' => 'product', 'icons' => 'icons', 'nav' => 'nav', 'footer' => 'footer', 'cart' => 'cart', 'checkout' => 'checkout', 'popups' => 'popups'] as $k => $view)
            @if (in_array($k, $panels, true))
                <h2 class="design-h" id="h-{{ $k }}">{{ $titles[$k] }}</h2>
                @include('online-store-design-'.$view)
            @endif
        @endforeach

        <div class="sticky bottom-4 mt-5 flex justify-end" data-save-bar><button class="btn btn-primary px-6 shadow-lg">{{ $isDevice ? __('حفظ تصميم :device', ['device' => __(\App\Models\OnlineStore::DESIGN_DEVICES[$device])]) : __('حفظ التصميم') }}</button></div>
    </form>

    @if (in_array('footer', $panels, true))@include('online-store-marks-dialogs')@endif

    @if (in_array('pages', $panels, true))
        <h2 class="design-h" id="h-pages">{{ $titles['pages'] }}</h2>
        @include('online-store-design-pages')
    @endif
    </div>

    @if ($isDevice)
        {{-- معاينة المتجر كما يراه زائر هذا الجهاز، بعد آخر حفظ --}}
        <aside class="card hidden 2xl:sticky 2xl:top-[calc(var(--stick2,0px)+1rem)] 2xl:block" data-device-preview="{{ $device }}">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-bold">{{ __('معاينة :device', ['device' => __(\App\Models\OnlineStore::DESIGN_DEVICES[$device])]) }}</h2>
                <span class="flex gap-1">
                    <button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" data-preview-reload aria-label="{{ __('تحديث المعاينة') }}">↻</button>
                    <a href="{{ $previewUrl }}" target="_blank" class="btn btn-ghost !px-2 !py-1 text-xs">{{ __('فتح') }} ↗</a>
                </span>
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('تعرض آخر ما حُفظ، وتتحدّث بعد كل حفظ.') }}</p>
            {{-- عرض الشاشة الحقيقي (TAS-3771): ما يتغير بين 1280 و1920 (مثل البنر بعرض الشاشة) أو بين جوال صغير وكبير يظهر كما هو --}}
            @php
                $screens = $device === 'mobile' ? [[360, 740], [390, 844], [430, 932]] : [[1280, 800], [1440, 900], [1920, 1080]];
                [$pw, $ph] = $screens[$device === 'mobile' ? 1 : 0];
            @endphp
            <div class="mt-2 flex flex-wrap items-center gap-1 text-xs" role="group" aria-label="{{ __('عرض الشاشة') }}" data-preview-sizes="{{ $device }}">
                @foreach ($screens as [$w, $h])
                    <button type="button" class="rounded-full border border-slate-200 px-2.5 py-1 tabular-nums aria-pressed:border-slate-900 aria-pressed:bg-slate-900 aria-pressed:text-white dark:border-slate-700 dark:aria-pressed:border-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-preview-size="{{ $w }}x{{ $h }}" aria-pressed="{{ $w === $pw ? 'true' : 'false' }}" dir="ltr">{{ $w }}px</button>
                @endforeach
                <button type="button" class="ms-auto rounded-full border border-slate-200 px-2.5 py-1 2xl:hidden dark:border-slate-700" data-preview-close>{{ __('إغلاق') }}</button>
            </div>
            <div class="mx-auto mt-3 overflow-hidden {{ $device === 'mobile' ? 'rounded-[2rem] border-[6px] border-slate-900 dark:border-slate-700' : 'rounded-lg border border-slate-200 dark:border-slate-700' }}" data-preview-box style="aspect-ratio: {{ $pw }} / {{ $ph }}">
                <iframe src="{{ $previewUrl }}" title="{{ __('معاينة') }}" loading="lazy" class="origin-top-left bg-white rtl:origin-top-right" style="width: {{ $pw }}px; height: {{ $ph }}px" data-preview-frame tabindex="-1"></iframe>
            </div>
        </aside>
    @endif
    </div>
    </div>

    <style>
        .design-h { margin: 1.75rem 0 .75rem; scroll-margin-top: calc(var(--stick2, 0px) + 3.5rem); font-size: .8125rem; font-weight: 700; color: rgb(100 116 139); }
        .design-h:first-of-type { margin-top: 0; }
        [data-panel] { scroll-margin-top: calc(var(--stick2, 0px) + 3.5rem); }
        @media (min-width: 1024px) { .design-h, [data-panel] { scroll-margin-top: calc(var(--stick2, 0px) + 1rem); } }
    </style>

    <script>
        // ترتيب الأقسام: الأسماء تُبنى عند الإرسال بالترتيب الظاهر
        const list = document.getElementById('sections');
        list?.addEventListener('click', e => {
            const b = e.target.closest('[data-move]'); if (!b) return;
            const li = b.closest('li'), to = +b.dataset.move < 0 ? li.previousElementSibling : li.nextElementSibling?.nextElementSibling;
            if (+b.dataset.move < 0 && !to) return;
            list.insertBefore(li, to || null);
        });
        const MAXF = {{ \App\Models\OnlineStore::MAX_FEATURED }};
        document.getElementById('featFilter')?.addEventListener('input', e => { const q = e.target.value.trim().toLowerCase(); document.querySelectorAll('#featList label').forEach(l => l.hidden = q && !l.dataset.name.includes(q)); });
        document.getElementById('featList')?.addEventListener('change', e => {
            const n = document.querySelectorAll('#featList input:checked').length;
            if (n > MAXF) { e.target.checked = false; window.toast(@js(__('الحد :n أصناف مميزة.', ['n' => \App\Models\OnlineStore::MAX_FEATURED])), 'warning'); }
            document.getElementById('featCount').textContent = document.querySelectorAll('#featList input:checked').length;
        });
        // الفهرس ينقل إلى عنوان الإعداد، ويُبرز ما على الشاشة الآن
        const links = [...document.querySelectorAll('[data-index-link]')];
        // النقر يُبرز القسم فورًا، ويُوقف المتابعة أثناء التمرير السلس حتى لا يقفز التحديد بين الأقسام
        let lock = 0;
        links.forEach(a => a.addEventListener('click', e => { e.preventDefault(); mark(a.dataset.indexLink); lock = Date.now() + 900; document.getElementById('h-' + a.dataset.indexLink)?.scrollIntoView({ behavior: 'smooth', block: 'start' }); }));
        const mark = k => {
            links.forEach(a => a.setAttribute('aria-current', a.dataset.indexLink === k ? 'true' : 'false')); document.querySelector('[data-tab-field]').value = k;
            const on = links.find(a => a.dataset.indexLink === k), nav = on?.parentElement;
            // يُبقي القسم الحالي ظاهرًا داخل الفهرس نفسه دون تحريك الصفحة
            if (on && nav) { const a = on.getBoundingClientRect(), b = nav.getBoundingClientRect(); nav.scrollBy({ left: (a.left + a.width / 2) - (b.left + b.width / 2), top: (a.top + a.height / 2) - (b.top + b.height / 2) }); }
        };
        const spy = new IntersectionObserver(es => es.filter(x => x.isIntersecting && Date.now() > lock).forEach(x => mark(x.target.id.slice(2))), { rootMargin: '-20% 0px -70% 0px' });
        document.querySelectorAll('.design-h').forEach(h => spy.observe(h));
        mark(@js($jump ?? $panels[0]));
        @if ($jump) document.getElementById('h-{{ $jump }}')?.scrollIntoView({ block: 'start' }); @endif
        // المعاينة: الإطار بعرض شاشة الجهاز الحقيقي مصغّرًا داخل الصندوق
        const box = document.querySelector('[data-preview-box]'), frame = document.querySelector('[data-preview-frame]');
        if (box && frame) {
            const fit = () => frame.style.transform = `scale(${box.clientWidth / frame.offsetWidth})`;
            new ResizeObserver(fit).observe(box); fit();
            document.querySelector('[data-preview-reload]').addEventListener('click', () => frame.src = frame.src);
            // عرض الشاشة (TAS-3771): يُحفظ اختياره لكل جهاز
            const sizes = document.querySelector('[data-preview-sizes]'), key = 'designPreview.' + sizes.dataset.previewSizes;
            const setSize = (v) => {
                const btn = sizes.querySelector(`[data-preview-size="${v}"]`); if (!btn) return;
                const [w, h] = v.split('x').map(Number);
                Object.assign(frame.style, { width: w + 'px', height: h + 'px' }); box.style.aspectRatio = `${w} / ${h}`;
                sizes.querySelectorAll('[data-preview-size]').forEach(b => b.setAttribute('aria-pressed', String(b === btn)));
                localStorage.setItem(key, v); fit();
            };
            sizes.addEventListener('click', e => { const b = e.target.closest('[data-preview-size]'); if (b) setSize(b.dataset.previewSize); });
            if (localStorage.getItem(key)) setSize(localStorage.getItem(key));
            // الشاشات الأصغر: المعاينة في نافذة فوق الإعدادات، وتعود إلى مكانها عند الإغلاق
            const aside = frame.closest('aside'), home = aside.parentNode, next = aside.nextSibling;
            let dlg;
            document.querySelector('[data-preview-open]')?.addEventListener('click', () => {
                if (!dlg) {
                    dlg = Object.assign(document.createElement('dialog'), { className: 'm-auto w-[min(56rem,calc(100%-1.5rem))] max-h-[92vh] overflow-y-auto rounded-2xl bg-transparent p-0 backdrop:bg-black/50' });
                    dlg.setAttribute('aria-label', aside.querySelector('h2').textContent);
                    dlg.addEventListener('close', () => { aside.classList.add('hidden'); home.insertBefore(aside, next); });
                    document.body.append(dlg);
                }
                dlg.append(aside); aside.classList.remove('hidden'); dlg.showModal(); fit();
                if (frame.getAttribute('loading') === 'lazy') { frame.removeAttribute('loading'); frame.src = frame.src; }
            });
            aside.querySelector('[data-preview-close]').addEventListener('click', () => dlg?.close());
        }
        // الألوان الاختيارية (TAS-2923): «مخصص» يُظهر منتقي اللون، وبدونه يتبع الألوان التلقائية
        document.addEventListener('change', e => {
            const on = e.target.closest('[data-color-on]'); if (!on) return;
            const f = on.closest('[data-color-field]');
            f.querySelector('[data-color-input]').hidden = !on.checked; f.querySelector('[data-color-auto]').hidden = on.checked;
        });
        document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', e => { if (!confirm(f.dataset.confirm)) e.preventDefault(); }));
        document.getElementById('designForm').addEventListener('submit', () => {
            if (list) [...list.children].forEach((li, i) => li.querySelectorAll('[data-name]').forEach(el => el.name = `sections[${i}][${el.dataset.name}]`));
            // البنرات وأشرطة الإعلان: الأسماء بالترتيب الظاهر
            [['#banners [data-banner]', 'banners'], ['#announcements [data-announce-row]', 'announcements']].forEach(([sel, key]) => document.querySelectorAll(sel).forEach((b, i) => {
                b.querySelectorAll(`[name^="${key}["]`).forEach(el => el.name = el.name.replace(/^\w+\[\d+\]/, `${key}[${i}]`));
                b.querySelectorAll('[data-n]').forEach(el => el.name = `${key}[${i}][${el.dataset.n}]`);
            }));
        });
    </script>
</x-layouts.app>
