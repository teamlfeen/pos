{{-- المحرر المرئي للمتجر (TAS-3757): شريط علوي (الثيم وحالته، والصفحة، والجهاز، والمعاينة، والنشر)، وشريط أيقونات ولوحة جانبية،
     ومعاينة حية للمتجر الحقيقي تتحدث قبل الحفظ: الأنماط تُرسل إلى الإطار فورًا، والترتيب والمحتوى يعيدان رسم الصفحة بالمسودة --}}
@php
    $T = [
        'saved' => __('حُفظت التغييرات.'), 'saveFail' => __('تعذّر الحفظ — حاول مرة أخرى'), 'published' => __('منشور'), 'draft' => __('مسودة'),
        'unpublished' => __('تعديلات غير منشورة'), 'unsaved' => __('تعديلات غير محفوظة'), 'leave' => __('لديك تعديلات لم تُحفظ.'),
        'confirmDelete' => __('حذف هذا العنصر من الصفحة؟'), 'confirmPublish' => __('نشر هذا الثيم ليراه عملاؤك الآن؟'), 'confirmRestore' => __('استعادة هذه النسخة؟ تحل محل نسخة العمل الحالية.'),
        'confirmSwitch' => __('لديك تعديلات لم تُحفظ. هل تريد المغادرة دون حفظ؟'),
        'onlyOnce' => __('هذا القسم يظهر مرة واحدة في الصفحة.'), 'hidden' => __('مخفي'), 'show' => __('إظهار'), 'hide' => __('إخفاء'), 'edit' => __('تعديل'),
        'up' => __('نقل لأعلى'), 'down' => __('نقل لأسفل'), 'dup' => __('تكرار'), 'del' => __('حذف'), 'add' => __('إضافة عنصر هنا'), 'drag' => __('اسحب لتغيير الترتيب'),
        'customizing' => __('أنت الآن تخصص'), 'back' => __('رجوع'), 'visible' => __('ظاهر في الصفحة'),
        'title' => __('العنوان'), 'titleEn' => __('العنوان بالإنجليزية'), 'subtitle' => __('العنوان الفرعي'), 'subtitleEn' => __('العنوان الفرعي بالإنجليزية'),
        'defaultTitle' => __('اتركه فارغًا للعنوان الافتراضي: :t'), 'advanced' => __('إعدادات القسم الكاملة'), 'advancedHint' => __('تفتح في صفحة التصميم، وما يُحفظ هناك يصل إلى التصميم المنشور مباشرة وإلى هذا الثيم إن كان منشورًا.'),
        'mainHint' => __('محتوى الصفحة نفسه ثابت، وتضيف الأقسام قبله أو بعده. واسحبه لتغيير مكانه بين الأقسام.'), 'mainSettings' => __('إعدادات هذه الصفحة'),
        'noResults' => __('لا نتائج'), 'readd' => __('أقسام محذوفة'), 'newBlocks' => __('أقسام جديدة'),
        'ownOrder' => __('لهذا الجهاز ترتيب خاص'), 'sharedOrder' => __('الترتيب مشترك بين الجهازين'), 'makeOwn' => __('ترتيب خاص لهذا الجهاز'), 'useShared' => __('العودة إلى الترتيب المشترك'),
        'removedCss' => __('حُذف من CSS للأمان: :list'), 'restored' => __('استُعيدت النسخة.'), 'noVersions' => __('لا نسخ منشورة بعد.'),
        'items' => __('العناصر: :n'), 'arabic' => 'العربية', 'english' => 'English', 'auto' => __('تلقائي'),
        'previewFail' => __('تعذّر تحديث المعاينة.'), 'loading' => __('جارٍ التحديث…'), 'settings' => __('الإعدادات'), 'preview' => __('المعاينة'),
        'presetApply' => __('تطبيق «:n» على هذا الثيم؟ تتغير الألوان والخطوط والشكل والحركة، وتبقى أقسام الصفحة ومحتواها كما هي. ويمكنك التراجع بعدم الحفظ.'),
        'presetDone' => __('طُبّق «:n». عدّل ما تريد ثم احفظ.'), 'suggested' => __('مقترح لنشاطك'),
        'pageSettings' => ['product' => route('online-stores.design', [$store, 'device' => 'desktop', 'tab' => 'product']), 'category' => route('online-stores.design', [$store, 'device' => 'desktop', 'tab' => 'listing']), 'cart' => route('online-stores.design', [$store, 'device' => 'general', 'tab' => 'cart'])],
    ];
    $rail = [
        'sections' => [__('عناصر الصفحة'), 'M4 5h16M4 12h16M4 19h10'],
        'presets' => [__('ثيمات جاهزة'), 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM16.5 13l3.5 3.5-3.5 3.5-3.5-3.5z'],
        'identity' => [__('هوية المتجر'), 'M12 3a9 9 0 000 18c1 0 1.5-.7 1.5-1.5 0-.4-.2-.8-.4-1.1-.3-.3-.4-.6-.4-1 0-.8.7-1.4 1.5-1.4H16a5 5 0 005-5c0-4.4-4-8-9-8zM7.5 12h.01M9.5 8h.01M14.5 8h.01'],
        'options' => [__('خيارات التصميم'), 'M12 15a3 3 0 100-6 3 3 0 000 6zM19 12a7 7 0 00-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 00-2-1.2L14 3h-4l-.5 2.6a7 7 0 00-2 1.2l-2.4-1-2 3.4 2 1.6a7 7 0 000 2.4l-2 1.6 2 3.4 2.4-1a7 7 0 002 1.2L10 21h4l.5-2.6a7 7 0 002-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2z'],
        'footer' => [__('قوائم التذييل'), 'M4 6h16M4 10h10M4 14h16M4 18h7'],
        'code' => [__('تخصيص متقدم'), 'M8 8l-4 4 4 4M16 8l4 4-4 4M14 4l-4 16'],
        'versions' => [__('الإصدارات والثيمات'), 'M12 8v4l3 2M3 12a9 9 0 109-9 9 9 0 00-6.4 2.6L3 8M3 3v5h5'],
    ];
    $storeOrigin = preg_replace('#^(https?://[^/]+).*$#', '$1', $store->url());
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('تخصيص الثيم') }} — {{ $theme->name }}</title>
    @include('partials.tab-icon', ['est' => auth()->user()->establishment])
    <script>
        window.PREFS = {{ \Illuminate\Support\Js::from(\Illuminate\Support\Arr::only(\App\Support\UserPrefs::get(auth()->user()), ['theme', 'date_format', 'time_format', 'digits'])) }};
        (() => { const t = window.PREFS.theme; if (t === 'dark' || (t === 'system' && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark'); })();
    </script>
    <script>window.I18N = {{ Js::from(\App\Support\JsLang::current()) }}; window.__ ??= (s) => (window.I18N && window.I18N[s]) || s;</script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full overflow-hidden bg-slate-100 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100" data-home="{{ route('dashboard', [], false) }}" data-store-editor="{{ $theme->public_id }}">
@include('partials.toasts', ['withErrors' => true])
<div class="flex h-full flex-col">
    {{-- الشريط العلوي --}}
    <header class="flex h-14 shrink-0 items-center gap-2 border-b border-slate-200 bg-white px-2 sm:px-3 dark:border-slate-800 dark:bg-slate-900">
        <a href="{{ route('online-stores.themes.index', $store) }}" class="icon-btn grid size-9 shrink-0 place-items-center rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="{{ __('الثيمات') }}" title="{{ __('الثيمات') }}" data-ed-back>
            <svg class="size-5 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <div class="flex min-w-0 items-center gap-2">
            <button type="button" class="max-w-[9rem] truncate text-sm font-bold sm:max-w-[14rem] sm:text-base" onclick="document.getElementById('edRename').showModal()" title="{{ __('تغيير الاسم') }}" data-ed-name>{{ $theme->name }}</button>
            <span class="badge {{ $theme->isPublished() ? 'badge-good' : '' }} shrink-0" data-ed-status="{{ $theme->status }}">{{ __(\App\Models\StoreTheme::STATUSES[$theme->status]) }}</span>
            <span class="badge badge-warn hidden shrink-0 max-md:!hidden" data-ed-unpublished>{{ $T['unpublished'] }}</span>
        </div>
        <span class="mx-1 hidden h-6 w-px bg-slate-200 md:block dark:bg-slate-700"></span>
        <label class="sr-only" for="edPage">{{ __('الصفحة') }}</label>
        <select id="edPage" class="input !h-9 !w-auto max-w-[11rem] !py-1 text-sm" data-ed-page>
            @foreach (\App\Services\StoreThemes::PAGES as $k => $label)
                <option value="{{ $k }}" @disabled(! $pages[$k])>{{ __($label) }}{{ $pages[$k] ? '' : ' ('.__('لا منتجات بعد').')' }}</option>
            @endforeach
        </select>
        <div class="ms-auto flex items-center gap-1.5">
            <div class="hidden rounded-lg bg-slate-100 p-0.5 sm:inline-flex dark:bg-slate-800" role="group" aria-label="{{ __('الجهاز') }}" data-ed-devices>
                @foreach (['desktop' => ['M3 5h18v11H3zM8 20h8M12 16v4', __('سطح المكتب')], 'mobile' => ['M8 2h8a2 2 0 012 2v16a2 2 0 01-2 2H8a2 2 0 01-2-2V4a2 2 0 012-2zM11 18h2', __('الجوال')]] as $d => [$path, $label])
                    <button type="button" class="grid size-8 place-items-center rounded-md aria-pressed:bg-white aria-pressed:shadow-sm dark:aria-pressed:bg-slate-700" data-device="{{ $d }}" aria-pressed="false" aria-label="{{ $label }}" title="{{ $label }}"><svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg></button>
                @endforeach
            </div>
            <span class="hidden text-xs text-slate-500 lg:inline" data-ed-dirty hidden>{{ $T['unsaved'] }}</span>
            <a href="#" target="_blank" rel="noopener" class="btn btn-ghost !h-9 !px-3 text-sm max-md:!px-2" data-ed-open title="{{ __('معاينة في نافذة جديدة') }}">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 01-1 1H5a1 1 0 01-1-1V7a1 1 0 011-1h5"/></svg>
                <span class="max-md:sr-only">{{ __('معاينة في نافذة جديدة') }}</span>
            </a>
            <button type="button" class="btn btn-primary !h-9 !px-4 text-sm" data-ed-publish>{{ __('نشر') }}</button>
        </div>
    </header>

    <div class="relative flex min-h-0 flex-1">
        {{-- شريط الأيقونات --}}
        <nav class="z-30 flex w-14 shrink-0 flex-col items-center gap-1 border-e border-slate-200 bg-white py-2 dark:border-slate-800 dark:bg-slate-900" aria-label="{{ __('لوحات المحرر') }}" data-ed-rail>
            @foreach ($rail as $k => [$label, $path])
                <button type="button" class="relative grid size-10 place-items-center rounded-xl text-slate-500 hover:bg-slate-100 hover:text-slate-900 aria-pressed:bg-slate-900 aria-pressed:text-white dark:hover:bg-slate-800 dark:hover:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-rail="{{ $k }}" aria-pressed="false" aria-label="{{ $label }}" title="{{ $label }}">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
                    @if ($k === 'code' && ($state['code']['css'] !== '' || $state['code']['js_on']))<span class="absolute end-1.5 top-1.5 size-1.5 rounded-full bg-current" aria-hidden="true"></span>@endif
                </button>
            @endforeach
        </nav>

        {{-- اللوحة الجانبية: على الشاشات الضيقة تغطي المعاينة وتُغلق بزر --}}
        <aside class="flex w-[23rem] shrink-0 flex-col border-e border-slate-200 bg-white max-lg:fixed max-lg:inset-y-0 max-lg:start-14 max-lg:end-0 max-lg:top-14 max-lg:z-20 max-lg:w-auto max-lg:data-[closed]:hidden dark:border-slate-800 dark:bg-slate-900" data-ed-panel>
            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain" data-ed-scroll>
                {{-- عناصر الصفحة --}}
                <section data-panel="sections" class="p-4">
                    <div data-sec-list>
                        <div class="mb-3 flex items-center gap-2">
                            <h2 class="flex-1 text-base font-bold">{{ __('عناصر الصفحة') }}</h2>
                            <button type="button" class="icon-btn grid size-8 place-items-center rounded-lg hover:bg-slate-100 lg:hidden dark:hover:bg-slate-800" data-ed-close aria-label="{{ $T['preview'] }}">✕</button>
                        </div>
                        <div class="relative mb-3">
                            <input type="search" class="input !py-1.5 ps-9 text-sm" placeholder="{{ __('ابحث في عناصر الصفحة…') }}" aria-label="{{ __('ابحث في عناصر الصفحة') }}" data-sec-search>
                            <svg class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                        </div>
                        <div class="mb-3 hidden items-center gap-2 rounded-lg bg-slate-100 px-3 py-2 text-xs dark:bg-slate-800" data-sec-device></div>
                        <button type="button" class="mb-2 flex w-full items-center gap-3 rounded-xl border border-dashed border-slate-300 px-3 py-2.5 text-start text-sm hover:border-slate-900 dark:border-slate-700 dark:hover:border-white" data-open-fixed="@header">
                            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="4" width="18" height="5" rx="1"/><path d="M3 13h18M3 17h12"/></svg>
                            <span class="flex-1 font-semibold">{{ __('رأس الصفحة') }}</span><span class="text-xs text-slate-500">{{ __('الألوان') }}</span>
                        </button>
                        <ol class="flex flex-col" data-sec-items aria-live="polite"></ol>
                        <button type="button" class="mt-2 flex w-full items-center justify-center gap-2 rounded-xl border border-dashed border-slate-300 px-3 py-2.5 text-sm font-semibold hover:border-slate-900 dark:border-slate-700 dark:hover:border-white" data-add-at="end">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>{{ __('إضافة عنصر جديد') }}
                        </button>
                        <button type="button" class="mt-2 flex w-full items-center gap-3 rounded-xl border border-dashed border-slate-300 px-3 py-2.5 text-start text-sm hover:border-slate-900 dark:border-slate-700 dark:hover:border-white" data-open-fixed="@footer">
                            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="15" width="18" height="5" rx="1"/><path d="M3 7h18M3 11h12"/></svg>
                            <span class="flex-1 font-semibold">{{ __('تذييل الصفحة') }}</span><span class="text-xs text-slate-500">{{ __('القوائم') }}</span>
                        </button>
                        <p class="mt-3 text-xs leading-6 text-slate-500">{{ __('اسحب العنصر من مقبضه لتغيير مكانه، أو استعمل Alt مع السهمين. وانقر أي قسم في المعاينة لتفتح إعداداته.') }}</p>
                    </div>
                    {{-- إعدادات العنصر المختار --}}
                    <div hidden data-sec-detail>
                        <div class="mb-4 flex items-center gap-3 border-b border-slate-200 pb-3 dark:border-slate-800">
                            <button type="button" class="icon-btn grid size-9 shrink-0 place-items-center rounded-full border border-slate-200 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" data-detail-back aria-label="{{ $T['back'] }}"><svg class="size-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></button>
                            <div class="min-w-0"><div class="text-xs text-slate-500">{{ $T['customizing'] }}</div><div class="truncate font-bold" data-detail-title></div></div>
                        </div>
                        <div class="grid gap-3" data-detail-body></div>
                    </div>
                </section>

                {{-- ثيمات جاهزة حسب النشاط (TAS-4277) --}}
                <section data-panel="presets" class="space-y-4 p-4" hidden>
                    <div>
                        <h2 class="text-base font-bold">{{ __('ثيمات جاهزة') }}</h2>
                        <p class="mt-1 text-xs leading-6 text-slate-500">{{ __('ابدأ من ثيم مصمم لنشاطك، ثم عدّل ألوانه وخطوطه وشكله كما تريد واحفظه. ولتجربة أكثر من ثيم، أنشئ نسخة من «الإصدارات والثيمات».') }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-3" data-presets></div>
                </section>

                {{-- هوية المتجر --}}
                <section data-panel="identity" class="space-y-5 p-4" hidden>
                    <div>
                        <h2 class="text-base font-bold">{{ __('هوية المتجر') }}</h2>
                        <p class="mt-1 text-xs leading-6 text-slate-500">{{ __('ألوان متجرك وخطه. الحقل «تلقائي» يأخذ قيمته من «الألوان والخط» في تخصيص المظهر.') }}</p>
                    </div>
                    <details class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                        <summary class="cursor-pointer text-sm font-semibold">{{ __('بيانات المتجر') }}</summary>
                        <p class="mt-2 text-xs leading-6 text-slate-500">{{ __('اسم المتجر ووصفه وشعاره من إعدادات المتجر والمنشأة، وتظهر في كل الثيمات.') }}</p>
                        <div class="mt-2 flex flex-wrap gap-2 text-xs"><a href="{{ route('online-stores.index') }}" target="_blank" class="btn btn-ghost !h-8 !px-3">{{ __('إعدادات المتجر') }}</a><a href="{{ route('structure') }}" target="_blank" class="btn btn-ghost !h-8 !px-3">{{ __('الشعار وبيانات المنشأة') }}</a></div>
                    </details>
                    <div class="space-y-3" data-identity-colors></div>
                    <div class="space-y-3" id="edHeader" data-identity-header></div>
                    <div class="space-y-3" data-identity-font></div>
                    <div class="space-y-3" data-identity-shape></div>
                    <div class="space-y-3" data-identity-motion></div>
                </section>

                {{-- خيارات التصميم --}}
                <section data-panel="options" class="space-y-4 p-4" hidden>
                    <div>
                        <h2 class="text-base font-bold">{{ __('خيارات التصميم') }}</h2>
                        <p class="mt-1 text-xs leading-6 text-slate-500">{{ __('سلوك عناصر المتجر الأساسية في كل صفحاته.') }}</p>
                    </div>
                    <div class="divide-y divide-slate-100 dark:divide-slate-800" data-options-list></div>
                    <div class="space-y-3 border-t border-slate-200 pt-4 dark:border-slate-800" data-look-card></div>
                    <div class="space-y-3 border-t border-slate-200 pt-4 dark:border-slate-800" data-look-header></div>
                    <div class="space-y-3 border-t border-slate-200 pt-4 dark:border-slate-800" data-look-nav></div>
                    <div class="space-y-3 border-t border-slate-200 pt-4 dark:border-slate-800" data-look-pdp></div>
                </section>

                {{-- قوائم التذييل: مجموعات الروابط نفسها في صفحة التصميم --}}
                <section data-panel="footer" class="p-4" hidden>
                    <h2 class="text-base font-bold">{{ __('قوائم التذييل') }}</h2>
                    <p class="mt-1 text-xs leading-6 text-slate-500">{{ __('مجموعات الروابط في تذييل كل صفحات المتجر، مثل «روابط مهمة». اترك الاسم فارغًا ليظهر اسم الصفحة.') }}</p>
                    <div data-footer-groups>
                        @include('online-store-footer-groups', ['groups' => $state['footer_groups'], 'linkData' => $linkData, 'form' => null])
                    </div>
                    <a href="{{ route('online-stores.design', [$store, 'device' => 'general', 'tab' => 'footer']) }}" target="_blank" class="mt-4 inline-block text-xs font-semibold underline underline-offset-4">{{ __('النبذة والتواصل والحسابات والشارات') }} ↗</a>
                </section>

                {{-- تخصيص متقدم --}}
                <section data-panel="code" class="space-y-4 p-4" hidden>
                    <div>
                        <h2 class="text-base font-bold">{{ __('تخصيص متقدم') }}</h2>
                        <p class="mt-1 text-xs leading-6 text-slate-500">{{ __('تحكّم في مظهر متجرك وسلوكه بكود خاص (CSS أو JavaScript).') }} <a href="{{ $codeHelp }}" target="_blank" rel="noopener" class="font-semibold underline underline-offset-4">{{ __('اطلع على الدليل') }}</a></p>
                    </div>
                    @if ($canCode)
                        <div>
                            <div class="flex items-center justify-between"><label class="label !mb-0" for="edCss">{{ __('CSS خاص بالمتجر') }}</label><span class="text-xs tabular-nums text-slate-500" data-count="css"></span></div>
                            <textarea id="edCss" dir="ltr" rows="10" spellcheck="false" class="input mt-1 text-left font-mono text-xs" maxlength="{{ \App\Services\StoreThemes::CSS_MAX }}" placeholder=".store-card { border-radius: 1rem; }" data-code="css"></textarea>
                            <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('يعمل في صفحات المتجر فقط، ويظهر أثره في المعاينة فورًا. ويُحذف عند الحفظ ما قد يشغّل كودًا (مثل @import من مصدر غير https وexpression()).') }}</p>
                        </div>
                        <div class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs leading-6 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100" role="note">
                            <strong>{{ __('انتبه قبل إضافة JavaScript:') }}</strong> {{ __('يعمل الكود في متصفح كل عميل يزور متجرك. وكود من مصدر غير موثوق قد يسرق بيانات عملائك أو يبطئ متجرك أو يعطّله. لا يعمل في إتمام الطلب ولا الدفع ولا حساب العميل.') }}
                        </div>
                        <label class="flex items-center justify-between gap-3 text-sm font-semibold"><span>{{ __('تشغيل كود JavaScript') }}</span><input type="checkbox" class="peer sr-only" data-code="js_on"><span class="relative h-6 w-11 shrink-0 rounded-full bg-slate-300 transition after:absolute after:start-0.5 after:top-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:bg-slate-900 peer-checked:after:translate-x-5 rtl:peer-checked:after:-translate-x-5 peer-focus-visible:ring-2 peer-focus-visible:ring-slate-400 dark:peer-checked:bg-white dark:peer-checked:after:bg-slate-900" aria-hidden="true"></span></label>
                        <div>
                            <div class="flex items-center justify-between"><label class="label !mb-0" for="edJs">{{ __('JavaScript خاص بالمتجر') }}</label><span class="text-xs tabular-nums text-slate-500" data-count="js"></span></div>
                            <textarea id="edJs" dir="ltr" rows="10" spellcheck="false" class="input mt-1 text-left font-mono text-xs" maxlength="{{ \App\Services\StoreThemes::JS_MAX }}" placeholder="document.addEventListener('DOMContentLoaded', () => { … });" data-code="js"></textarea>
                            <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('إن تعطّل المتجر بعد الكود فأطفئ التشغيل واحفظ وانشر، فيتوقف فورًا ويبقى محفوظًا.') }}</p>
                        </div>
                    @else
                        <p class="rounded-xl bg-slate-100 p-3 text-sm leading-6 dark:bg-slate-800" data-code-locked>{{ __('تعديل الكود الخاص يحتاج صلاحية «الكود الخاص في المتجر». اطلبها من مالك الحساب.') }}</p>
                    @endif
                </section>

                {{-- الإصدارات والثيمات --}}
                <section data-panel="versions" class="space-y-4 p-4" hidden>
                    <div>
                        <h2 class="text-base font-bold">{{ __('الإصدارات') }}</h2>
                        <p class="mt-1 text-xs leading-6 text-slate-500">{{ __('كل نشر يحفظ نسخة. الاستعادة تضعها في نسخة العمل، وتنشرها فورًا إن كان الثيم منشورًا.') }}</p>
                    </div>
                    <ol class="space-y-2" data-versions></ol>
                    <div class="border-t border-slate-200 pt-4 dark:border-slate-800">
                        <label class="label" for="edTheme">{{ __('تحرير ثيم آخر') }}</label>
                        <select id="edTheme" class="input" data-ed-theme>
                            @foreach ($themes as $th)<option value="{{ route('online-stores.editor', [$store, $th]) }}" @selected($th->id === $theme->id)>{{ $th->name }} — {{ __(\App\Models\StoreTheme::STATUSES[$th->status]) }}</option>@endforeach
                        </select>
                        <a href="{{ route('online-stores.themes.index', $store) }}" class="mt-3 inline-block text-xs font-semibold underline underline-offset-4">{{ __('إدارة الثيمات') }}</a>
                        <a href="{{ route('online-stores.design', $store) }}" class="ms-3 mt-3 inline-block text-xs font-semibold underline underline-offset-4">{{ __('صفحة التصميم المفصّلة') }}</a>
                    </div>
                </section>
            </div>
            {{-- الحفظ ثابت أسفل كل لوحة --}}
            <div class="shrink-0 border-t border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                <button type="button" class="btn btn-primary w-full" data-ed-save disabled>{{ __('حفظ التغييرات') }}</button>
            </div>
        </aside>

        {{-- المعاينة --}}
        <main class="relative min-w-0 flex-1 overflow-hidden bg-slate-200/70 p-2 sm:p-4 dark:bg-slate-950" data-ed-stage-wrap>
            <div class="relative mx-auto h-full overflow-hidden rounded-xl bg-white shadow-sm transition-[width] data-[device=mobile]:w-[390px] data-[device=mobile]:max-w-full data-[device=mobile]:rounded-[2rem] data-[device=mobile]:border-[6px] data-[device=mobile]:border-slate-900 dark:bg-slate-900 dark:data-[device=mobile]:border-slate-700" data-ed-stage data-device="desktop">
                <iframe title="{{ __('معاينة المتجر') }}" class="absolute inset-0 h-full w-full border-0 bg-white" data-ed-frame></iframe>
                <div class="pointer-events-none absolute inset-x-0 top-0 hidden h-0.5 animate-pulse bg-slate-900 dark:bg-white" data-ed-loading></div>
            </div>
            <button type="button" class="btn btn-primary absolute bottom-4 start-1/2 -translate-x-1/2 shadow-lg lg:hidden rtl:translate-x-1/2" data-ed-toggle>{{ $T['settings'] }}</button>
        </main>
    </div>
</div>

{{-- إضافة عنصر: بحث في الأقسام الجديدة والأقسام المحذوفة --}}
<dialog id="edAdd" class="m-auto w-[min(34rem,calc(100%-2rem))] rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100" aria-label="{{ __('إضافة عنصر جديد') }}">
    <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800"><h2 class="font-bold">{{ __('إضافة عنصر جديد') }}</h2><button type="button" class="icon-btn" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
    <div class="p-4">
        <input type="search" class="input mb-3" placeholder="{{ __('ابحث: صور، منتجات، أسئلة…') }}" aria-label="{{ __('ابحث في الأقسام') }}" data-add-search>
        <div class="max-h-[60vh] space-y-4 overflow-y-auto" data-add-list></div>
    </div>
</dialog>

<dialog id="edRename" class="m-auto w-[min(26rem,calc(100%-2rem))] rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100" aria-label="{{ __('اسم الثيم') }}">
    <form class="p-5" data-rename>
        <label class="label" for="edRenameIn">{{ __('اسم الثيم') }}</label>
        <input id="edRenameIn" class="input" maxlength="80" required value="{{ $theme->name }}">
        <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
    </form>
</dialog>

@include('partials.block-fields')
<script>
(() => {
    let S = {{ \Illuminate\Support\Js::from($state) }};
    const O = {{ \Illuminate\Support\Js::from($opts) }}, BO = {{ \Illuminate\Support\Js::from($blockOptions) }}, BL = {{ \Illuminate\Support\Js::from($blockLabels) }}, T = {{ \Illuminate\Support\Js::from($T) }}, PAGES = {{ \Illuminate\Support\Js::from($pages) }}, URLS = {{ \Illuminate\Support\Js::from($urls) }}, TOKEN = {{ \Illuminate\Support\Js::from($token) }};
    const STORE = {{ \Illuminate\Support\Js::from($storeOrigin) }}, CAN_CODE = {{ \Illuminate\Support\Js::from($canCode) }}, PUBLISHED = {{ \Illuminate\Support\Js::from($theme->isPublished()) }};
    let versions = {{ \Illuminate\Support\Js::from($versions) }}, unpublished = {{ \Illuminate\Support\Js::from($unpublished) }};
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
    let page = 'home', device = ['mobile', 'desktop'].includes(localStorage.edDevice) ? localStorage.edDevice : (innerWidth < 768 ? 'mobile' : 'desktop'), panel = 'sections', openKey = null, lang = 'ar', dirty = false, currentPath = null, lastY = 0;
    const BF = blockFields({ O: BO, L: BL, lang: () => lang, imgUrl: (p) => p ? BO.base + '/pg/' + p.split('/').pop() : null });
    const esc = BF.esc, clone = (o) => JSON.parse(JSON.stringify(o));
    // وجهات روابط الأقسام (صفحات المتجر وأقسامه) كما في محرر الصفحات
    const dl = document.createElement('datalist'); dl.id = 'pgLinks'; dl.innerHTML = BO.links.map(([v, t]) => `<option value="${esc(v)}">${esc(t)}</option>`).join(''); document.body.append(dl);
    const ICON = { banners: 'M3 5h18v14H3zM3 15l5-5 4 4 3-3 6 6', promos: 'M3 11l15-6v14L3 13zM7 13v5', categories: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z', featured: 'M12 3l2.6 5.6 6 .7-4.5 4.1 1.2 6L12 16.5 6.7 19.4l1.2-6L3.4 9.3l6-.7z',
        best: 'M3 17l6-6 4 4 8-8M15 7h6v6', new: 'M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5L18 18M6 18l2.5-2.5M15.5 8.5L18 6', all: 'M6 7h12l-1 13H7zM9 7a3 3 0 016 0', payments: 'M3 6h18v12H3zM3 10h18M7 15h3', steps: 'M5 5h2v2H5zM5 11h2v2H5zM5 17h2v2H5zM10 6h9M10 12h9M10 18h9', announcement: 'M6 8a6 6 0 1112 0c0 7 3 8 3 8H3s3-1 3-8M10.3 21a1.9 1.9 0 003.4 0',
        hero: 'M3 5h18v14H3zM7 13h10M9 10h6', rich: 'M4 6h16M4 10h16M4 14h10M4 18h12', image_text: 'M3 5h8v14H3zM14 8h7M14 12h7M14 16h5', gallery: 'M3 3h8v8H3zM13 3h8v8h-8zM3 13h8v8H3zM13 13h8v8h-8z', products: 'M6 7h12l-1 13H7zM9 7a3 3 0 016 0', features: 'M9 12l2 2 4-4M12 3l2.4 1.8 3-.2.9 2.9 2.4 1.8-1 2.8 1 2.8-2.4 1.8-.9 2.9-3-.2L12 21l-2.4-1.8-3 .2-.9-2.9L3.3 15l1-2.8-1-2.8 2.4-1.8.9-2.9 3 .2z',
        faq: 'M9.1 9a3 3 0 015.8 1c0 2-3 3-3 3M12 17h.01M12 21a9 9 0 100-18 9 9 0 000 18z', cta: 'M9 9l10 4-4 2-2 4zM4 4l3 3', stats: 'M4 20V10M10 20V4M16 20v-7M22 20H2', testimonials: 'M7 7h4v4c0 3-2 5-4 5M14 7h4v4c0 3-2 5-4 5', loyalty: 'M20 12v9H4v-9M2 7h20v5H2zM12 21V7M12 7a3 3 0 10-3-3c0 1.7 3 3 3 3zm0 0a3 3 0 113-3c0 1.7-3 3-3 3z', divider: 'M4 12h16', main: 'M5 3h14v18H5zM9 7h6M9 11h6M9 15h4' };
    const svg = (k, cls = 'size-4') => `<svg class="${cls} shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${ICON[k] || ICON.main}"/></svg>`;

    // ─── القوائم ───
    const listKey = () => page === 'home' ? (S.sections[device] ? device : 'base') : null;
    const items = () => page === 'home' ? S.sections[listKey()] : S.layouts[page];
    const find = (key) => items().find(e => e.key === key);
    const typeOf = (e) => e.key === 'main' ? 'main' : e.block ? e.block.type : e.key;
    const label = (e) => e.key === 'main' ? O.main[page] : e.block ? O.blockTypes[e.block.type][0] : O.sections[e.key];
    const sub = (e) => e.key === 'main' ? '' : e.block ? (BF.summary(e.block) === BL.untitled ? '' : BF.summary(e.block)) : (e.title || '');
    const visible = () => items().filter(e => !e.removed);

    function renderList() {
        const q = $('[data-sec-search]').value.trim().toLowerCase();
        const ol = $('[data-sec-items]'), list = visible();
        ol.innerHTML = '';
        list.forEach((e, i) => {
            const name = label(e), s = sub(e), fixed = e.key === 'main';
            if (q && !(name + ' ' + s).toLowerCase().includes(q)) return;
            const li = document.createElement('li');
            li.className = 'group relative';
            li.dataset.key = e.key;
            li.innerHTML = `${q ? '' : `<button type="button" class="absolute inset-x-6 -top-1.5 z-10 hidden h-3 items-center justify-center group-hover:flex focus-visible:flex" data-add-at="${i}" aria-label="${esc(T.add)}" title="${esc(T.add)}"><span class="h-px flex-1 bg-slate-300 dark:bg-slate-600"></span><span class="grid size-5 place-items-center rounded-full bg-slate-900 text-xs text-white dark:bg-white dark:text-slate-900">+</span><span class="h-px flex-1 bg-slate-300 dark:bg-slate-600"></span></button>`}
                <div class="flex items-center gap-1 rounded-xl px-1 py-1 hover:bg-slate-50 dark:hover:bg-slate-800/60 ${openKey === e.key ? 'bg-slate-100 dark:bg-slate-800' : ''}">
                    <span class="grid size-7 shrink-0 cursor-grab place-items-center rounded text-slate-400 active:cursor-grabbing" data-drag title="${esc(T.drag)}" aria-hidden="true"><svg class="size-4" viewBox="0 0 24 24" fill="currentColor"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg></span>
                    <button type="button" class="flex min-w-0 flex-1 items-center gap-2.5 rounded-lg px-1.5 py-1.5 text-start ${e.on === false ? 'opacity-50' : ''}" data-open="${esc(e.key)}" aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown">
                        ${svg(typeOf(e))}<span class="min-w-0"><span class="block truncate text-sm font-medium">${esc(name)}</span>${s ? `<span class="block truncate text-xs text-slate-500">${esc(s)}</span>` : ''}</span>
                        ${e.on === false ? `<span class="badge ms-auto shrink-0">${esc(T.hidden)}</span>` : ''}
                    </button>
                    ${fixed ? '' : `<span class="flex shrink-0 items-center opacity-0 transition group-hover:opacity-100 group-focus-within:opacity-100 max-lg:opacity-100">
                        <button type="button" class="grid size-7 place-items-center rounded hover:bg-slate-200 dark:hover:bg-slate-700" data-act="hide" data-key="${esc(e.key)}" aria-label="${esc(e.on === false ? T.show : T.hide)}" title="${esc(e.on === false ? T.show : T.hide)}"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">${e.on === false ? '<path d="M3 3l18 18M10.6 10.6a2 2 0 002.8 2.8M9.9 5.1A9.9 9.9 0 0112 5c5 0 9 5 9 7a11 11 0 01-2.6 3.4M6.6 6.6C4.4 8 3 10.3 3 12c0 2 4 7 9 7a9.6 9.6 0 004.4-1.1"/>' : '<path d="M3 12s3.5-7 9-7 9 7 9 7-3.5 7-9 7-9-7-9-7z"/><circle cx="12" cy="12" r="3"/>'}</svg></button>
                        <button type="button" class="grid size-7 place-items-center rounded hover:bg-slate-200 dark:hover:bg-slate-700" data-act="dup" data-key="${esc(e.key)}" aria-label="${esc(T.dup)}" title="${esc(T.dup)}"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M8 8h11v11H8zM5 16V5h11"/></svg></button>
                        <button type="button" class="grid size-7 place-items-center rounded text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950" data-act="del" data-key="${esc(e.key)}" aria-label="${esc(T.del)}" title="${esc(T.del)}"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg></button>
                    </span>`}
                </div>`;
            li.draggable = !q;
            ol.append(li);
        });
        if (!ol.children.length) ol.innerHTML = `<li class="py-6 text-center text-sm text-slate-500">${esc(T.noResults)}</li>`;
        // ترتيب الجهاز (الرئيسية فقط): مشترك أو خاص
        const box = $('[data-sec-device]');
        box.classList.toggle('hidden', page !== 'home'); box.classList.toggle('flex', page === 'home');
        if (page === 'home') {
            const own = !!S.sections[device];
            box.innerHTML = `<span class="flex-1">${esc(own ? T.ownOrder : T.sharedOrder)} · ${esc(O.devices[device])}</span><button type="button" class="font-semibold underline underline-offset-2" data-own-order>${esc(own ? T.useShared : T.makeOwn)}</button>`;
        }
        sendNames();
    }

    // ─── الإجراءات على عنصر ───
    const SOURCE = { best: 'best', new: 'newest', all: 'newest', featured: 'picked' };
    function act(key, a) {
        const list = items(), e = list.find(x => x.key === key);
        if (!e) return;
        const vis = visible(), vi = vis.indexOf(e);
        if (a === 'edit') return openItem(key);
        if (e.key === 'main' && a !== 'up' && a !== 'down') return;
        if (a === 'hide') e.on = e.on === false;
        else if (a === 'up' || a === 'down') {
            const other = vis[vi + (a === 'up' ? -1 : 1)]; if (!other) return;
            const i = list.indexOf(e), j = list.indexOf(other); [list[i], list[j]] = [list[j], list[i]];
        } else if (a === 'dup') {
            let c;
            if (e.block) { c = { key: '', on: true, block: { ...clone(e.block), id: BF.rid() } }; }
            else if (SOURCE[e.key]) { const b = BF.fresh('products'); Object.assign(b, { source: SOURCE[e.key], title: e.title || O.sections[e.key], title_en: e.title_en || null, limit: e.key === 'all' ? 12 : 8, products: e.key === 'featured' ? O.featured.slice(0, 12) : [] }); c = { key: '', on: true, block: b }; }
            else return window.toast(T.onlyOnce, 'warning');
            c.key = 'b:' + c.block.id; list.splice(list.indexOf(e) + 1, 0, c); openKey = c.key;
        } else if (a === 'add') { return openAdd(vi + 1); }
        else if (a === 'del') {
            if (!confirm(T.confirmDelete)) return;
            if (e.block) list.splice(list.indexOf(e), 1); else { e.removed = true; e.on = false; }
            if (openKey === key) openKey = null;
        }
        changed(true); renderList();
        if (openKey && openKey !== key && a === 'dup') openItem(openKey); else if (openKey === key) openItem(key); else closeItem();
    }
    // إدراج بعد ترتيب ظاهر (الأقسام المحذوفة لا تظهر في القائمة)
    function insertAt(vi, entry) {
        const list = items(), vis = visible(), anchor = vis[vi];
        anchor ? list.splice(list.indexOf(anchor), 0, entry) : list.push(entry);
    }

    // ─── إضافة عنصر ───
    let addAt = null;
    function openAdd(vi) {
        addAt = vi; $('[data-add-search]').value = ''; renderAdd(); $('#edAdd').showModal(); $('[data-add-search]').focus();
    }
    function renderAdd() {
        const q = $('[data-add-search]').value.trim().toLowerCase(), box = $('[data-add-list]');
        const removed = page === 'home' ? items().filter(e => e.removed) : [];
        const blocks = Object.entries(O.blockTypes).filter(([k, [n, h]]) => !q || (n + ' ' + h).toLowerCase().includes(q));
        const back = removed.filter(e => !q || O.sections[e.key].toLowerCase().includes(q));
        const card = (attr, icon, name, hint) => `<button type="button" class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-start hover:border-slate-900 focus-visible:border-slate-900 dark:border-slate-700 dark:hover:border-white" ${attr}>${svg(icon, 'mt-0.5 size-5')}<span><span class="block text-sm font-semibold">${esc(name)}</span>${hint ? `<span class="mt-0.5 block text-xs text-slate-500">${esc(hint)}</span>` : ''}</span></button>`;
        box.innerHTML = (back.length ? `<div><div class="mb-2 text-xs font-semibold text-slate-500">${esc(T.readd)}</div><div class="grid gap-2 sm:grid-cols-2">${back.map(e => card(`data-readd="${e.key}"`, e.key, O.sections[e.key], '')).join('')}</div></div>` : '')
            + (blocks.length ? `<div><div class="mb-2 text-xs font-semibold text-slate-500">${esc(T.newBlocks)}</div><div class="grid gap-2 sm:grid-cols-2">${blocks.map(([k, [n, h]]) => card(`data-new="${k}"`, k, n, h)).join('')}</div></div>` : '')
            || `<p class="py-6 text-center text-sm text-slate-500">${esc(T.noResults)}</p>`;
    }
    $('[data-add-search]').addEventListener('input', renderAdd);
    $('[data-add-list]').addEventListener('click', (ev) => {
        const b = ev.target.closest('button'); if (!b) return;
        let key;
        if (b.dataset.readd) { const list = items(), e = list.find(x => x.key === b.dataset.readd); list.splice(list.indexOf(e), 1); e.removed = false; e.on = true; insertAt(addAt ?? visible().length, e); key = e.key; }
        else { const blk = BF.fresh(b.dataset.new), e = { key: 'b:' + blk.id, on: true, block: blk }; insertAt(addAt ?? visible().length, e); key = e.key; }
        $('#edAdd').close(); changed(true); openItem(key);
    });

    // ─── إعدادات العنصر ───
    const detail = $('[data-sec-detail]'), dbody = $('[data-detail-body]');
    function openItem(key) {
        if (key === '@header') { showPanel('identity'); $('#edHeader').scrollIntoView({ block: 'start' }); post({ type: 'select', key }); return; }
        if (key === '@footer') { showPanel('footer'); post({ type: 'select', key }); return; }
        const e = find(key); if (!e) return;
        openKey = key; showPanel('sections', true);
        $('[data-sec-list]').hidden = true; detail.hidden = false;
        $('[data-detail-title]').textContent = label(e);
        renderDetail(e); renderList(); post({ type: 'select', key });
    }
    function closeItem() { openKey = null; detail.hidden = true; $('[data-sec-list]').hidden = false; renderList(); post({ type: 'select', key: null }); }
    $('[data-detail-back]').addEventListener('click', closeItem);
    const toggleRow = (attrs, text, on) => `<label class="flex items-center justify-between gap-3 text-sm font-medium"><span>${esc(text)}</span><input type="checkbox" class="peer sr-only" ${attrs} ${on ? 'checked' : ''}><span class="relative h-6 w-11 shrink-0 rounded-full bg-slate-300 transition after:absolute after:start-0.5 after:top-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:bg-slate-900 peer-checked:after:translate-x-5 rtl:peer-checked:after:-translate-x-5 peer-focus-visible:ring-2 peer-focus-visible:ring-slate-400 dark:bg-slate-600 dark:peer-checked:bg-white dark:peer-checked:after:bg-slate-900" aria-hidden="true"></span></label>`;
    function renderDetail(e) {
        if (e.key === 'main') {
            dbody.innerHTML = `<p class="rounded-xl bg-slate-100 p-3 text-xs leading-6 dark:bg-slate-800">${esc(T.mainHint)}</p><a href="${T.pageSettings[page]}" target="_blank" class="btn btn-ghost">${esc(T.mainSettings)} ↗</a>`;
            return;
        }
        if (!e.block) {
            const noTitle = ['announcement', 'banners', 'promos'].includes(e.key);
            dbody.innerHTML = toggleRow('data-item-on', T.visible, e.on !== false)
                + (noTitle ? '' : `<div><label class="label" for="dTitle">${esc(T.title)}</label><input id="dTitle" class="input" maxlength="60" data-item="title" value="${esc(e.title || '')}" placeholder="${esc(O.sections[e.key])}"><p class="mt-1 text-xs text-slate-500">${esc(T.defaultTitle.replace(':t', O.sections[e.key]))}</p></div>
                   <div><label class="label" for="dTitleEn">${esc(T.titleEn)}</label><input id="dTitleEn" class="input" dir="ltr" maxlength="60" data-item="title_en" value="${esc(e.title_en || '')}"></div>
                   <div><label class="label" for="dSub">${esc(T.subtitle)}</label><input id="dSub" class="input" maxlength="120" data-item="subtitle" value="${esc(e.subtitle || '')}"></div>
                   <div><label class="label" for="dSubEn">${esc(T.subtitleEn)}</label><input id="dSubEn" class="input" dir="ltr" maxlength="120" data-item="subtitle_en" value="${esc(e.subtitle_en || '')}"></div>`)
                + (O.advanced[e.key] ? `<div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700"><a href="${O.advanced[e.key]}" target="_blank" class="text-sm font-semibold underline underline-offset-4">${esc(T.advanced)} ↗</a><p class="mt-1 text-xs leading-5 text-slate-500">${esc(T.advancedHint)}</p></div>` : '');
            return;
        }
        const b = e.block, f = BF.F[b.type], itemsDef = f.find(x => x[1] === 'items' && (!x[3] || x[3](b)));
        dbody.innerHTML = toggleRow('data-item-on', T.visible, e.on !== false)
            + `<div class="inline-flex self-start rounded-full border border-slate-200 p-0.5 text-xs dark:border-slate-700" role="group" data-blang>${['ar', 'en'].map(l => `<button type="button" class="rounded-full px-3 py-1 font-semibold ${lang === l ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : ''}" data-blang-set="${l}" aria-pressed="${lang === l}">${l === 'ar' ? T.arabic : T.english}</button>`).join('')}</div>`
            + `<div class="grid gap-3" data-bfields>${f.filter(x => x[1] !== 'items').map(x => BF.field('b', x, b)).join('')}
                ${itemsDef ? `<div><div class="label">${esc(BL.items)}</div><ol class="flex flex-col gap-2">${(b.items || []).map((it, j) => `<li class="grid gap-2 rounded-lg border border-slate-200 p-2 dark:border-slate-700">${itemsDef[2].map(x => BF.field('b.items.' + j, x, it)).join('')}<div class="flex gap-3 text-xs">${j ? `<button type="button" class="underline" data-item-move="${j},-1">${esc(BL.up)}</button>` : ''}<button type="button" class="text-rose-600 underline" data-item-remove="${j}">${esc(BL.remove)}</button></div></li>`).join('')}</ol>${(b.items || []).length < 12 ? `<button type="button" class="btn btn-ghost mt-2 h-8 px-3 text-xs" data-item-add>${esc(BL.addItem)}</button>` : ''}</div>` : ''}
                ${b.type === 'divider' ? '' : BF.styleFields(b, 'b').replace('sm:col-span-2 sm:grid-cols-2', '')}</div>`;
    }
    const target = (path, b) => path.split('.').slice(1).reduce((o, k) => o[k], b);
    dbody.addEventListener('input', (ev) => {
        const el = ev.target, e = find(openKey); if (!e) return;
        if (el.dataset.filterFor) { const q = el.value.trim().toLowerCase(); [...document.getElementById(el.dataset.filterFor).options].forEach(o => o.hidden = q && !o.text.toLowerCase().includes(q)); return; }
        if (el.dataset.item !== undefined) { e[el.dataset.item] = el.value.trim() || null; changed(true); renderList(); return; }
        if (el.dataset.path === undefined || el.dataset.upload !== undefined) return;
        const obj = target(el.dataset.path, e.block);
        obj[el.dataset.key] = el.dataset.multi !== undefined ? [...el.selectedOptions].map(o => o.value) : el.type === 'checkbox' ? el.checked : el.value;
        if (['bg', 'source', 'icon', 'after', 'tone', 'anim', 'product'].includes(el.dataset.key) || el.dataset.multi !== undefined) renderDetail(e);
        changed(true); if (['title', 'title_en'].includes(el.dataset.key)) renderList();
    });
    dbody.addEventListener('change', async (ev) => {
        const el = ev.target, e = find(openKey); if (!e) return;
        if (el.matches('[data-item-on]')) { e.on = el.checked; changed(true); renderList(); return; }
        if (el.dataset.colorToggle !== undefined) { const s = e.block.style; s.color = el.checked ? (s.color || '#111827') : null; renderDetail(e); changed(true); return; }
        if (el.dataset.upload === undefined || !el.files[0]) return;
        if (el.dataset.scene !== undefined) return window.sceneUpload(el, target(el.dataset.path, e.block), { url: URLS.frames, csrf, L: BL, max: BO.scene.max, done: () => { renderDetail(e); changed(true); } });
        const fd = new FormData(); fd.append('image', el.files[0]);
        el.closest('label').firstChild.textContent = BL.uploading;
        const r = await fetch(URLS.upload, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } });
        if (!r.ok) { window.toast(BL.uploadFail, 'error'); renderDetail(e); return; }
        target(el.dataset.path, e.block)[el.dataset.key] = (await r.json()).path;
        renderDetail(e); changed(true);
    });
    dbody.addEventListener('click', (ev) => {
        const b = ev.target.closest('button'), e = find(openKey); if (!b || !e) return;
        const d = b.dataset, blk = e.block;
        if (d.blangSet) { lang = d.blangSet; renderDetail(e); return; }
        if (!blk) return;
        if (BF.spot(blk, ev, b)) { if (b.dataset.spotArm !== undefined) { renderDetail(e); return; } }
        else if (d.itemAdd !== undefined) (blk.items ||= []).push(blk.type === 'testimonials' ? { rating: 5 } : {});
        else if (d.itemRemove !== undefined) blk.items.splice(+d.itemRemove, 1);
        else if (d.itemMove) { const [j, s] = d.itemMove.split(',').map(Number); [blk.items[j], blk.items[j + s]] = [blk.items[j + s], blk.items[j]]; }
        else if (d.clear) { target(d.clear, blk)[d.clearKey] = null; }
        else return;
        renderDetail(e); changed(true);
    });

    // ─── القائمة: فتح، وإجراءات، وسحب وإفلات، ولوحة المفاتيح ───
    const listEl = $('[data-sec-items]');
    $('[data-sec-search]').addEventListener('input', renderList);
    $('[data-panel="sections"]').addEventListener('click', (ev) => {
        const b = ev.target.closest('button'); if (!b) return;
        if (b.dataset.open) openItem(b.dataset.open);
        else if (b.dataset.act) act(b.dataset.key, b.dataset.act);
        else if (b.dataset.addAt !== undefined) openAdd(b.dataset.addAt === 'end' ? visible().length : +b.dataset.addAt);
        else if (b.dataset.openFixed) openItem(b.dataset.openFixed);
        else if (b.dataset.ownOrder !== undefined) { S.sections[device] = S.sections[device] ? null : clone(S.sections.base); changed(true); renderList(); }
    });
    listEl.addEventListener('keydown', (ev) => {
        const li = ev.target.closest('li[data-key]');
        if (!li || !ev.altKey || !['ArrowUp', 'ArrowDown'].includes(ev.key)) return;
        ev.preventDefault(); act(li.dataset.key, ev.key === 'ArrowUp' ? 'up' : 'down');
        listEl.querySelector(`li[data-key="${CSS.escape(li.dataset.key)}"] [data-open]`)?.focus();
    });
    let dragKey = null;
    listEl.addEventListener('dragstart', (ev) => { const li = ev.target.closest('li[data-key]'); if (!li) return; dragKey = li.dataset.key; ev.dataTransfer.effectAllowed = 'move'; ev.dataTransfer.setData('text/plain', dragKey); li.classList.add('opacity-40'); });
    listEl.addEventListener('dragend', (ev) => { ev.target.closest('li')?.classList.remove('opacity-40'); $$('li', listEl).forEach(l => l.style.boxShadow = ''); });
    listEl.addEventListener('dragover', (ev) => {
        const li = ev.target.closest('li[data-key]'); if (!li || !dragKey) return;
        ev.preventDefault(); const r = li.getBoundingClientRect(), after = ev.clientY > r.top + r.height / 2;
        $$('li', listEl).forEach(l => l.style.boxShadow = ''); li.style.boxShadow = after ? 'inset 0 -2px 0 currentColor' : 'inset 0 2px 0 currentColor';
    });
    listEl.addEventListener('drop', (ev) => {
        const li = ev.target.closest('li[data-key]'); if (!li || !dragKey || li.dataset.key === dragKey) return;
        ev.preventDefault();
        const list = items(), from = list.findIndex(e => e.key === dragKey), moved = list.splice(from, 1)[0];
        const r = li.getBoundingClientRect(), after = ev.clientY > r.top + r.height / 2;
        let to = list.findIndex(e => e.key === li.dataset.key) + (after ? 1 : 0);
        list.splice(to, 0, moved); dragKey = null; changed(true); renderList();
    });

    // ─── هوية المتجر ───
    const colorField = (group, key, text) => {
        const v = S[group][key];
        return `<div class="flex items-center justify-between gap-3"><span class="text-sm">${esc(text)}</span><span class="flex items-center gap-2"><label class="flex items-center gap-1 text-xs text-slate-500"><input type="checkbox" data-auto="${group}.${key}" ${v ? '' : 'checked'}>${esc(T.auto)}</label><input type="color" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-200 disabled:opacity-30 dark:border-slate-700" data-color="${group}.${key}" value="${v || '#0f172a'}" ${v ? '' : 'disabled'} aria-label="${esc(text)}"></span></div>`;
    };
    const selectField = (path, text, opts, v) => `<div><label class="label">${esc(text)}</label><select class="input" data-sel="${path}">${Object.entries(opts).map(([k, t]) => `<option value="${k}" ${String(v) === k ? 'selected' : ''}>${esc(t)}</option>`).join('')}</select></div>`;
    function renderIdentity() {
        $('[data-identity-colors]').innerHTML = `<h3 class="text-sm font-bold">{{ __('لون المتجر') }}</h3>`
            + colorField('brand', 'primary', {{ \Illuminate\Support\Js::from(__('اللون الأساسي (الأزرار والعناصر المختارة)')) }}) + colorField('brand', 'secondary', {{ \Illuminate\Support\Js::from(__('اللون الثانوي (الخصومات والروابط البارزة)')) }})
            + colorField('brand', 'primary_dark', {{ \Illuminate\Support\Js::from(__('اللون الأساسي في الوضع الداكن')) }}) + colorField('brand', 'secondary_dark', {{ \Illuminate\Support\Js::from(__('اللون الثانوي في الوضع الداكن')) }})
            + colorField('style', 'bg', {{ \Illuminate\Support\Js::from(__('خلفية الصفحات')) }}) + colorField('style', 'bg_dark', {{ \Illuminate\Support\Js::from(__('خلفية الصفحات في الوضع الداكن')) }});
        $('[data-identity-header]').innerHTML = `<h3 class="text-sm font-bold">{{ __('رأس الصفحة') }}</h3>`
            + colorField('header', 'bg', {{ \Illuminate\Support\Js::from(__('خلفية الرأس')) }}) + colorField('header', 'fg', {{ \Illuminate\Support\Js::from(__('نص الرأس')) }}) + colorField('header', 'bg_dark', {{ \Illuminate\Support\Js::from(__('خلفية الرأس في الوضع الداكن')) }}) + colorField('header', 'fg_dark', {{ \Illuminate\Support\Js::from(__('نص الرأس في الوضع الداكن')) }});
        const fonts = { '': {{ \Illuminate\Support\Js::from(__('خط «الألوان والخط»')) }}, ...O.fonts, ...(S.own_font ? { custom: {{ \Illuminate\Support\Js::from(__('الخط الذي رفعته')) }} } : {}) };
        $('[data-identity-font]').innerHTML = `<h3 class="text-sm font-bold">{{ __('خط المتجر') }}</h3>`
            + selectField('style.font', {{ \Illuminate\Support\Js::from(__('خط النص')) }}, fonts, S.style.font ?? '')
            + selectField('style.font_head', {{ \Illuminate\Support\Js::from(__('خط العناوين')) }}, { ...fonts, '': {{ \Illuminate\Support\Js::from(__('مثل خط النص')) }} }, S.style.font_head ?? '')
            + selectField('style.weight', {{ \Illuminate\Support\Js::from(__('وزن العناوين')) }}, O.weights, S.style.weight) + selectField('style.scale', {{ \Illuminate\Support\Js::from(__('حجم النص')) }}, O.scales, S.style.scale)
            + selectField('style.heading', {{ \Illuminate\Support\Js::from(__('حجم عناوين الأقسام')) }}, O.headings, S.style.heading) + selectField('style.head_align', {{ \Illuminate\Support\Js::from(__('محاذاة عناوين الأقسام')) }}, O.headAligns, S.style.head_align)
            + selectField('style.mode', {{ \Illuminate\Support\Js::from(__('وضع العرض')) }}, O.modes, S.style.mode);
        // الشكل العام (TAS-4277): الاستدارة والظل والمسافات والتدرج
        $('[data-identity-shape]').innerHTML = `<h3 class="text-sm font-bold">{{ __('الشكل') }}</h3>`
            + selectField('style.radius', {{ \Illuminate\Support\Js::from(__('استدارة الأزرار والحقول')) }}, O.radii, S.style.radius) + selectField('style.shadow', {{ \Illuminate\Support\Js::from(__('ظل الأزرار والرأس')) }}, O.shadows, S.style.shadow)
            + selectField('style.space', {{ \Illuminate\Support\Js::from(__('المسافة بين الأقسام')) }}, O.spaces, S.style.space) + selectField('style.gradient', {{ \Illuminate\Support\Js::from(__('التدرج اللوني')) }}, O.gradients, S.style.gradient);
        // حركة الواجهة (TAS-4256)
        $('[data-identity-motion]').innerHTML = `<h3 class="text-sm font-bold">{{ __('الحركة') }}</h3>`
            + selectField('style.reveal', {{ \Illuminate\Support\Js::from(__('ظهور الأقسام مع التمرير')) }}, O.reveals, S.style.reveal) + selectField('style.motion', {{ \Illuminate\Support\Js::from(__('شدة الحركة')) }}, O.motions, S.style.motion) + selectField('style.cursor', {{ \Illuminate\Support\Js::from(__('المؤشر على سطح المكتب')) }}, O.cursors, S.style.cursor)
            + selectField('style.counter', {{ \Illuminate\Support\Js::from(__('عدّاد الأقسام')) }}, O.counters, S.style.counter);
    }
    const identity = $('[data-panel="identity"]');
    identity.addEventListener('input', (ev) => {
        const el = ev.target;
        if (el.dataset.color) { const [g, k] = el.dataset.color.split('.'); S[g][k] = el.value; changed(false); }
    });
    identity.addEventListener('change', (ev) => {
        const el = ev.target;
        if (el.dataset.auto) { const [g, k] = el.dataset.auto.split('.'); const c = identity.querySelector(`[data-color="${el.dataset.auto}"]`); c.disabled = el.checked; S[g][k] = el.checked ? null : c.value; changed(false); }
        else if (el.dataset.sel) { const [g, k] = el.dataset.sel.split('.'); S[g][k] = el.value || null; changed(['mode', 'head_align', 'reveal', 'cursor', 'counter'].includes(k)); }
    });

    // ─── خيارات التصميم ───
    function renderOptions() {
        $('[data-options-list]').innerHTML = Object.entries(O.options).map(([k, [t, h]]) => `<div class="py-3">${toggleRow(`data-opt="${k}"`, t, S.options[k])}<p class="mt-1 text-xs leading-5 text-slate-500">${esc(h)}</p></div>`).join('');
        // شكل البطاقة والرأس والشريط وصفحة المنتج (TAS-4277): تعيد رسم المعاينة لأنها تغيّر بنية الصفحة
        const CARD_L = {{ \Illuminate\Support\Js::from(['ratio' => __('نسبة الصورة'), 'fit' => __('عرض صورة المنتج'), 'radius' => __('زوايا البطاقة'), 'frame' => __('إطار البطاقة'), 'shadow' => __('ظل البطاقة'), 'cart' => __('موضع زر السلة'), 'align' => __('محاذاة الاسم والسعر'), 'actions' => __('أزرار المفضلة والمقارنة'), 'btn' => __('نمط زر السلة'), 'btn_shape' => __('شكل زر السلة')]) }};
        const HEAD_L = {{ \Illuminate\Support\Js::from(['logo' => __('حجم الشعار'), 'logo_at' => __('موضع الشعار'), 'name_size' => __('حجم اسم المتجر'), 'account' => __('زر الحساب')]) }};
        $('[data-look-card]').innerHTML = `<h3 class="text-sm font-bold">{{ __('بطاقة المنتج') }}</h3>` + Object.keys(CARD_L).map(k => selectField('card.' + k, CARD_L[k], O.card[k], S.card[k])).join('');
        $('[data-look-header]').innerHTML = `<h3 class="text-sm font-bold">{{ __('شكل رأس الصفحة') }}</h3>` + Object.keys(HEAD_L).map(k => selectField('header.' + k, HEAD_L[k], O.header[k], S.header[k])).join('');
        $('[data-look-nav]').innerHTML = `<h3 class="text-sm font-bold">{{ __('شريط التنقل في الجوال') }}</h3>` + selectField('nav.style', {{ \Illuminate\Support\Js::from(__('شكل الشريط')) }}, O.navStyles, S.nav.style)
            + toggleRow('data-look-bool="nav.labels"', {{ \Illuminate\Support\Js::from(__('أسماء الأزرار تحت الأيقونات')) }}, S.nav.labels);
        $('[data-look-pdp]').innerHTML = `<h3 class="text-sm font-bold">{{ __('صفحة المنتج') }}</h3>` + selectField('pdp.open', {{ \Illuminate\Support\Js::from(__('يفتح المنتج في')) }}, O.pdpOpen, S.pdp.open)
            + toggleRow('data-look-bool="pdp.zoom"', {{ \Illuminate\Support\Js::from(__('تكبير الصورة عند مرور المؤشر')) }}, S.pdp.zoom) + toggleRow('data-look-bool="pdp.lightbox"', {{ \Illuminate\Support\Js::from(__('فتح الصور بملء الشاشة')) }}, S.pdp.lightbox);
    }
    $('[data-panel="options"]').addEventListener('change', (ev) => {
        const el = ev.target;
        if (el.dataset.opt) { S.options[el.dataset.opt] = el.checked; changed(false); }
        else if (el.dataset.sel) { const [g, k] = el.dataset.sel.split('.'); S[g][k] = el.value; if (g === 'card' && k === 'fit') S.fit = el.value; changed(!(g === 'card' && k === 'fit')); }
        else if (el.dataset.lookBool) { const [g, k] = el.dataset.lookBool.split('.'); S[g][k] = el.checked; changed(true); }
    });

    // ─── الثيمات الجاهزة (TAS-4277) ───
    const PRESETS = {{ \Illuminate\Support\Js::from($presets) }};
    function renderPresets() {
        const sw = (c) => c ? `<span class="size-5 rounded-full border border-black/10" style="background:${esc(c)}"></span>` : '';
        $('[data-presets]').innerHTML = PRESETS.map(p => {
            const rad = { none: '0', sm: '.25rem', md: '.4rem', lg: '.6rem', pill: '9999px' }[p.style.radius] || '9999px';
            return `<button type="button" class="flex flex-col gap-2 rounded-xl border border-slate-200 p-2.5 text-start hover:border-slate-900 dark:border-slate-700 dark:hover:border-white" data-preset="${esc(p.key)}">
                <span class="flex h-16 w-full flex-col justify-between overflow-hidden rounded-lg border border-black/10 p-2" style="background:${esc(p.style.bg || '#ffffff')}">
                    <span class="h-2 w-10 rounded-full" style="background:${esc(p.header.fg || p.brand.primary)}"></span>
                    <span class="flex items-end justify-between gap-1"><span class="h-5 w-12" style="border-radius:${rad};background:${esc(p.brand.primary)}"></span><span class="flex gap-0.5">${sw(p.brand.secondary)}${sw(p.brand.primary_dark)}</span></span>
                </span>
                <span class="text-sm font-semibold">${esc(p.name)}</span>
                ${p.suggested ? `<span class="badge badge-good self-start">${esc(T.suggested)}</span>` : ''}
            </button>`;
        }).join('');
    }
    $('[data-presets]').addEventListener('click', (ev) => {
        const b = ev.target.closest('[data-preset]'); if (!b) return;
        const p = PRESETS.find(x => x.key === b.dataset.preset);
        if (!p || !confirm(T.presetApply.replace(':n', p.name))) return;
        S.brand = { ...S.brand, ...p.brand }; S.style = { ...S.style, ...p.style }; S.header = { ...S.header, ...p.header };
        S.card = { ...S.card, ...p.card }; S.fit = p.card.fit; S.nav = { ...S.nav, ...p.nav };
        renderIdentity(); renderOptions(); changed(true);
        window.toast(T.presetDone.replace(':n', p.name), 'success');
    });

    // ─── الكود ───
    function renderCode() {
        if (!CAN_CODE) return;
        $('[data-code="css"]').value = S.code.css; $('[data-code="js"]').value = S.code.js; $('[data-code="js_on"]').checked = S.code.js_on; counts();
    }
    const counts = () => ['css', 'js'].forEach(k => { const el = $(`[data-count="${k}"]`); if (el) el.textContent = (new Blob([S.code[k]]).size / 1024).toFixed(1) + ' / 50 KB'; });
    $('[data-panel="code"]').addEventListener('input', (ev) => {
        const k = ev.target.dataset.code; if (!k || k === 'js_on') return;
        S.code[k] = ev.target.value; counts(); changed(k === 'js', k === 'js' ? 900 : 250);
    });
    $('[data-panel="code"]').addEventListener('change', (ev) => { if (ev.target.dataset.code === 'js_on') { S.code.js_on = ev.target.checked; changed(true); } });

    // ─── التذييل ───
    const groupsBox = document.getElementById('ftGroups');
    const groups = () => groupsBox?.ftValue ? groupsBox.ftValue() : S.footer_groups;
    let footerTimer;
    ['input', 'change', 'click'].forEach(t => groupsBox?.addEventListener(t, (ev) => { if (t === 'click' && !ev.target.closest('button')) return; clearTimeout(footerTimer); footerTimer = setTimeout(() => changed(true), t === 'input' ? 500 : 0); }));
    $('#ftAddGroup')?.addEventListener('click', () => setTimeout(() => changed(true), 0));

    // ─── الإصدارات ───
    function renderVersions() {
        const ol = $('[data-versions]');
        ol.innerHTML = versions.length ? versions.map((v, i) => `<li class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700"><span class="min-w-0 flex-1"><span class="block text-sm font-semibold">${esc(v.note)}${i === 0 && PUBLISHED ? ` <span class="badge badge-good">${esc(T.published)}</span>` : ''}</span><span class="block text-xs text-slate-500" dir="ltr">${esc(v.at)}${v.by ? ' · ' + esc(v.by) : ''}</span></span>${i === 0 && PUBLISHED ? '' : `<button type="button" class="btn btn-ghost !h-8 !px-3 text-xs" data-restore="${v.id}">{{ __('استعادة') }}</button>`}</li>`).join('') : `<li class="text-sm text-slate-500">${esc(T.noVersions)}</li>`;
    }
    $('[data-versions]').addEventListener('click', async (ev) => {
        const b = ev.target.closest('[data-restore]'); if (!b || !confirm(T.confirmRestore)) return;
        const j = await call(URLS.restore.replace('/versions/0/', `/versions/${b.dataset.restore}/`), 'POST', {});
        if (!j) return;
        dirty = false; window.toast(j.message, 'success'); setTimeout(() => location.reload(), 700);
    });
    $('[data-ed-theme]').addEventListener('change', (ev) => { if (dirty && !confirm(T.confirmSwitch)) { ev.target.value = location.href; return; } dirty = false; location.href = ev.target.value; });

    // ─── اللوحات ───
    function showPanel(p, keepDetail) {
        panel = p;
        $$('[data-panel]').forEach(s => s.hidden = s.dataset.panel !== p);
        $$('[data-rail]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.rail === p)));
        if (p === 'sections' && !keepDetail && openKey) { /* يبقى العنصر المفتوح */ }
        openPanel(true);
    }
    $$('[data-rail]').forEach(b => b.addEventListener('click', () => { if (panel === b.dataset.rail && innerWidth < 1024 && !$('[data-ed-panel]').hasAttribute('data-closed')) return openPanel(false); showPanel(b.dataset.rail); if (b.dataset.rail === 'sections' && openKey) closeItem(); }));
    const openPanel = (on) => { $('[data-ed-panel]').toggleAttribute('data-closed', !on); $('[data-ed-toggle]').textContent = on ? T.preview : T.settings; };
    $('[data-ed-toggle]').addEventListener('click', () => openPanel($('[data-ed-panel]').hasAttribute('data-closed')));
    $$('[data-ed-close]').forEach(b => b.addEventListener('click', () => openPanel(false)));

    // ─── الحفظ والمسودة والنشر ───
    const payload = (forDraft) => {
        const st = clone(S); delete st.footer_groups; delete st.own_font;
        if (!CAN_CODE) delete st.code;
        let g = groups();
        // في المعاينة يُتجاوز الرابط الذي لم تُختر وجهته بعد، وعند الحفظ يظهر خطؤه
        if (forDraft) g = g.map(x => ({ ...x, links: (x.links || []).filter(l => !['page', 'category', 'product', 'url'].includes(l.kind) || l.target) }));
        return { state: st, footer: { groups: g }, device };
    };
    async function call(url, method, body) {
        try {
            const r = await fetch(url, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) });
            const j = await r.json().catch(() => ({}));
            if (!r.ok) { window.toast(j.errors ? Object.values(j.errors)[0][0] : (j.message || T.saveFail), 'error'); return null; }
            return j;
        } catch (e) { window.toast(T.saveFail, 'error'); return null; }
    }
    const setDirty = (on) => { dirty = on; $('[data-ed-save]').disabled = !on; $('[data-ed-dirty]').hidden = !on; $('[data-ed-unpublished]').classList.toggle('hidden', !(unpublished || on) || !PUBLISHED); };
    let draftTimer, needReload = false, seq = 0;
    function changed(reload, wait) {
        setDirty(true); needReload ||= reload;
        clearTimeout(draftTimer); draftTimer = setTimeout(pushDraft, wait ?? (reload ? 350 : 120));
    }
    async function pushDraft() {
        const mine = ++seq, reload = needReload; needReload = false;
        loading(true);
        const j = await call(URLS.draft, 'POST', payload(true));
        if (mine !== seq) return;
        if (!j) { loading(false); return; }
        if (reload) reloadPreview(); else { post({ type: 'css', parts: j.css, attrs: { 'data-opt-digits': S.options.arabic_digits, 'data-opt-protect': S.options.protect } }); loading(false); }
    }
    async function save() {
        clearTimeout(draftTimer);
        const btn = $('[data-ed-save]'); btn.disabled = true;
        const j = await call(URLS.save, 'PUT', payload(false));
        if (!j) { btn.disabled = false; return false; }
        S = j.state; unpublished = j.unpublished; setDirty(false); refreshAll(true);
        window.toast(j.message, 'success');
        if (j.css_removed?.length) window.toast(T.removedCss.replace(':list', j.css_removed.join('، ')), 'warning');
        return true;
    }
    $('[data-ed-save]').addEventListener('click', save);
    $('[data-ed-publish]').addEventListener('click', async () => {
        if (!confirm(T.confirmPublish)) return;
        if (dirty && !(await save())) return;
        const j = await call(URLS.publish, 'POST', {});
        if (!j) return;
        versions = j.versions; unpublished = false; renderVersions(); setDirty(false);
        const badge = $('[data-ed-status]'); badge.textContent = T.published; badge.classList.add('badge-good'); badge.dataset.edStatus = 'published';
        window.toast(j.message, 'success'); setTimeout(() => location.reload(), 900);
    });
    $('[data-rename]').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const j = await call(URLS.rename, 'PUT', { name: $('#edRenameIn').value });
        if (!j) return;
        $('[data-ed-name]').textContent = j.name; document.title = document.title.replace(/—.*$/, '— ' + j.name); $('#edRename').close(); window.toast(j.message, 'success');
    });
    addEventListener('beforeunload', (ev) => { if (dirty) { ev.preventDefault(); ev.returnValue = T.leave; } });
    addEventListener('keydown', (ev) => { if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 's') { ev.preventDefault(); if (dirty) save(); } });

    // ─── المعاينة: إطار احتياطي يُحمَّل خلف الظاهر ثم يحل محله، فلا وميض ويبقى مكان التمرير ───
    const stage = $('[data-ed-stage]');
    let frame = $('[data-ed-frame]'), pending = null, pendingTimer;
    const loading = (on) => $('[data-ed-loading]').classList.toggle('hidden', !on);
    const withToken = (url) => { const u = new URL(url, STORE); u.searchParams.set('editor', TOKEN); u.searchParams.set('device', device); return u.toString(); };
    const pageUrl = () => withToken(PAGES[page]);
    function post(m) { try { frame.contentWindow.postMessage({ src: 'lfeen-editor-host', ...m }, STORE); } catch (e) {} }
    function reloadPreview(url) {
        loading(true);
        pending?.remove(); clearTimeout(pendingTimer);
        const f = frame.cloneNode(); f.removeAttribute('src'); f.style.visibility = 'hidden'; f.dataset.pending = '1';
        f.src = url || (currentPath ? withToken(currentPath) : pageUrl());
        stage.insertBefore(f, frame); pending = f; fit();
        pendingTimer = setTimeout(() => swap(f), 10000);
    }
    function swap(f) {
        if (pending !== f) return;
        clearTimeout(pendingTimer); f.style.visibility = ''; delete f.dataset.pending;
        frame.remove(); frame = f; pending = null; loading(false);
    }
    const sendNames = () => post({ type: 'names', names: Object.fromEntries(items().map(e => [e.key, label(e)])) });
    addEventListener('message', (ev) => {
        if (ev.origin !== STORE || ev.data?.src !== 'lfeen-editor') return;
        const m = ev.data, fromPending = pending && ev.source === pending.contentWindow;
        if (!fromPending && ev.source !== frame.contentWindow) return;
        if (m.type === 'ready') {
            currentPath = m.path;
            if (fromPending) { pending.contentWindow.postMessage({ src: 'lfeen-editor-host', type: 'scrollTo', y: lastY }, STORE); swap(pending); }
            else loading(false);
            sendNames(); if (openKey) post({ type: 'select', key: openKey });
        } else if (m.type === 'scroll') lastY = m.y;
        else if (m.type === 'select') { m.key === '@header' || m.key === '@footer' || find(m.key) ? openItem(m.key) : null; }
        else if (m.type === 'action') { if (m.key === '@header' || m.key === '@footer') openItem(m.key); else act(m.key, m.act); }
    });
    // معاينة الكمبيوتر بعرض حقيقي (1280) مصغّرة لتسع المساحة، حتى لا يظهر للمتجر تخطيط الجهاز اللوحي في شاشة ضيقة
    const DESKTOP_W = 1280;
    function fit() {
        const w = stage.clientWidth, h = stage.clientHeight, scale = w / DESKTOP_W;
        stage.querySelectorAll('iframe').forEach(f => {
            const on = device === 'desktop' && w > 0 && w < DESKTOP_W;
            Object.assign(f.style, on
                ? { width: DESKTOP_W + 'px', height: (h / scale) + 'px', left: '0', right: 'auto', transform: `scale(${scale})`, transformOrigin: 'top left' }
                : { width: '', height: '', left: '', right: '', transform: '', transformOrigin: '' });
        });
    }
    new ResizeObserver(fit).observe(stage);
    function setDevice(d) {
        device = d; localStorage.edDevice = d; stage.dataset.device = d;
        $$('[data-device]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.device === d)));
        $('[data-ed-open]').href = pageUrl(); renderList(); fit();
    }
    $$('[data-device]').forEach(b => b.addEventListener('click', () => { setDevice(b.dataset.device); lastY = 0; reloadPreview(); }));
    $('[data-ed-page]').addEventListener('change', (ev) => {
        page = ev.target.value; currentPath = null; lastY = 0; openKey = null; detail.hidden = true; $('[data-sec-list]').hidden = false;
        $('[data-ed-open]').href = pageUrl(); renderList(); showPanel('sections'); reloadPreview(pageUrl());
    });
    $('[data-ed-open]').addEventListener('click', async () => { if (dirty) { clearTimeout(draftTimer); await call(URLS.draft, 'POST', payload(true)); } });

    function refreshAll(keepOpen) {
        renderIdentity(); renderOptions(); renderPresets(); renderCode(); renderVersions(); renderList();
        if (keepOpen && openKey && find(openKey)) renderDetail(find(openKey)); else if (!keepOpen) closeItem();
    }
    setDevice(device); refreshAll(); showPanel('sections'); setDirty(false);
    if (innerWidth < 1024) openPanel(false);
    frame.src = pageUrl();
})();
</script>
</body>
</html>
