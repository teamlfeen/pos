@php $en = app()->getLocale() === 'en'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ \App\Support\Brand::name() }} — {{ __('نظام نقاط البيع والمخزون للمتاجر') }}</title>
    <meta name="description" content="{{ __('نظام سحابي لنقاط البيع والمخزون والمحاسبة، متوافق مع الفوترة الإلكترونية لهيئة الزكاة والضريبة والجمارك.') }}">
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="alternate" hreflang="ar" href="{{ route('welcome') }}">
    <link rel="alternate" hreflang="en" href="{{ route('welcome.en') }}">
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
@php
    $features = [
        [__('نقطة بيع سريعة'), __('شاشة لمس وباركود وميزان، وتعليق الفواتير، والدفع المجزأ نقدًا وبالشبكة، وتعمل على الجوال والجهاز اللوحي.'), 'M3 3h18v4H3zM5 7v13h14V7M9 11h6'],
        [__('الفوترة الإلكترونية'), __('فواتير ضريبية ومبسطة متوافقة مع المرحلة الثانية من هيئة الزكاة والضريبة والجمارك، مع الربط والإرسال التلقائي.'), 'M7 3h10l2 2v16l-3-2-2 2-2-2-2 2-2-2-3 2V5zM9 9h6M9 13h6'],
        [__('المخزون والمستودعات'), __('وحدات متعددة وأرقام تسلسلية ودفعات بتاريخ انتهاء، وتحويل بين الفروع، وجرد، واقتراح طلبات الشراء.'), 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10'],
        [__('المحاسبة'), __('قيود تلقائية من كل عملية، وميزان مراجعة وقائمة دخل وميزانية، وإقرار ضريبة القيمة المضافة.'), 'M4 20V10M10 20V4M16 20v-7M22 20H2'],
        [__('الموارد البشرية'), __('الموظفون والحضور والرواتب والسلف ومكافأة نهاية الخدمة وفق نظام العمل السعودي.'), 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1'],
        [__('البيع الإلكتروني'), __('متجر إلكتروني جاهز، وربط مع زد وسلة لاستيراد الطلبات ومزامنة المخزون.'), 'M3 9l1.5-5h15L21 9M3 9h18M5 12v8h14v-8M10 20v-5h4v5'],
        [__('العملاء والولاء'), __('حسابات العملاء وكشوفها، وبرنامج نقاط، وبطاقات هدايا، وعروض ترويجية بجدولة.'), 'M12 3l2.7 5.5 6 .9-4.4 4.2 1 6L12 16.8 6.7 19.6l1-6L3.3 9.4l6-.9z'],
        [__('الصلاحيات والفروع'), __('أدوار مخصصة لكل موظف، وموافقة المشرف على الخصومات، وتقارير لكل فرع وقسم وصندوق.'), 'M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z'],
    ];
    $faq = [
        [__('هل توجد تجربة مجانية؟'), __('نعم، :days مجانًا من لحظة التسجيل، بكل المزايا ودون دفع. نذكّرك قبل نهايتها بيوم، وعند نهايتها تدفع الاشتراك من صفحة «الاشتراك» لتستمر. وإن لم تدفع يتوقف الدخول، وتبقى بياناتك محفوظة.', ['days' => $trialText])],
        [__('كيف يعمل ضمان الاسترداد؟'), __('اطلب الإلغاء من صفحة الاشتراك داخل النظام، واذكر السبب، فنحوّل لك كامل رسوم الاشتراك التي دفعتها خلال :days يوم عمل. الضمان مرة واحدة لكل منشأة، وتفاصيله في الشروط والأحكام.', ['days' => $refundDays])],
        [__('هل يمكنني الإلغاء بعد انتهاء الضمان؟'), __('نعم، في أي وقت ودون رسوم. يبقى اشتراكك فعالًا حتى نهاية الفترة المدفوعة ثم يتوقف دون تجديد.')],
        [__('هل النظام متوافق مع هيئة الزكاة والضريبة والجمارك؟'), __('نعم. يصدر النظام فواتير المرحلة الثانية (الربط والتكامل) مع رمز QR، ويرسلها إلى الهيئة تلقائيًا بعد تسجيل الفرع.')],
        [__('كيف أدفع الاشتراك؟'), __('إلكترونيًا بمدى أو فيزا أو ماستركارد، عند نهاية التجربة المجانية أو قبلها، وتبدأ الفترة المدفوعة عند نهاية التجربة فلا يضيع منها شيء. ولك أن تحفظ البطاقة ليتجدد الاشتراك تلقائيًا، وتوقف التجديد متى شئت.')],
        [__('هل تبقى بياناتي إذا انتهت التجربة أو الاشتراك؟'), __('نعم. يتوقف الدخول إلى النظام فقط، وتعود بياناتك كاملة بعد الدفع.')],
    ];
    $limit = fn ($v, string $label) => __($label).': '.($v ?? __('بلا حد'));
    $to = fn (string $name, array $params = []) => route($en ? $name.'.en' : $name, $params);
@endphp

<header class="sticky top-0 z-30 border-b border-slate-200 bg-white/90 backdrop-blur dark:border-slate-800 dark:bg-slate-950/90">
    <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
        <a href="{{ $to('welcome') }}" class="flex items-center gap-2 font-bold">
            <x-lfeen-logo class="h-6 w-auto text-slate-950 sm:h-7 dark:text-white" />
            <span class="sr-only">{{ \App\Support\Brand::name() }}</span>
        </a>
        <nav class="ms-6 hidden gap-5 text-sm text-slate-600 md:flex dark:text-slate-300">
            <a href="#features" class="hover:text-slate-900 dark:hover:text-white">{{ __('المزايا') }}</a>
            <a href="#pricing" class="hover:text-slate-900 dark:hover:text-white">{{ __('الأسعار') }}</a>
            <a href="#faq" class="hover:text-slate-900 dark:hover:text-white">{{ __('الأسئلة الشائعة') }}</a>
        </nav>
        <div class="ms-auto flex items-center gap-1.5 sm:gap-2">
            <a href="{{ $en ? route('welcome') : route('welcome.en') }}" hreflang="{{ $en ? 'ar' : 'en' }}" lang="{{ $en ? 'ar' : 'en' }}" class="whitespace-nowrap rounded-full px-2 py-1.5 text-sm font-medium sm:px-3 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">{{ $en ? 'العربية' : 'English' }}</a>
            <button type="button" onclick="toggleTheme()" class="grid size-9 max-sm:hidden place-items-center rounded-full border border-slate-200 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" title="{{ __('الوضع الفاتح/الداكن') }}" aria-label="{{ __('الوضع الفاتح/الداكن') }}">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
            </button>
            @auth
                <a href="{{ route('dashboard') }}" class="btn btn-primary whitespace-nowrap">{{ __('لوحة التحكم') }}</a>
            @else
                <a href="{{ app()->getLocale() === 'en' ? route('login.en') : route('login') }}" class="btn btn-ghost whitespace-nowrap">{{ __('دخول') }}</a>
                <a href="{{ $to('signup') }}" class="btn btn-primary whitespace-nowrap max-[399px]:hidden">{{-- على أضيق الجوالات يكفي زر التجربة في أول الصفحة، فلا يتجاوز الرأس عرض الشاشة --}}{{ __('جرّب مجانًا') }}</a>
            @endauth
        </div>
    </div>
</header>

<main>
    <section class="mx-auto max-w-6xl px-4 pb-16 pt-14 text-center sm:pt-20">
        {{-- الشريط يوافق التسعير المعروض (BUG-4403): سعر واحد لكل الأنشطة، أو الخدمات، أو الباقة --}}
        <span class="badge">{{ match (true) {
            \App\Platform\ServicePricing::unified() && \App\Platform\ServicePricing::activeKeys() => __('تجربة مجانية :days · سعر واحد لكل الأنشطة · ضمان استرداد لمدة شهر', ['days' => $trialText]),
            (bool) \App\Platform\ServicePricing::activeKeys() => __('تجربة مجانية :days · ادفع مقابل ما تحتاجه · ضمان استرداد لمدة شهر', ['days' => $trialText]),
            default => __('تجربة مجانية :days · اشتراك واحد بكل المزايا · ضمان استرداد لمدة شهر', ['days' => $trialText]),
        } }}</span>
        <h1 class="mx-auto mt-5 max-w-3xl text-3xl font-extrabold leading-tight tracking-tight sm:text-5xl">{{ __('نظام واحد لإدارة متجرك: البيع والمخزون والمحاسبة') }}</h1>
        <p class="mx-auto mt-5 max-w-2xl text-base text-slate-600 sm:text-lg dark:text-slate-300">{{ __('نقطة بيع سريعة، وفواتير متوافقة مع هيئة الزكاة والضريبة والجمارك، ومخزون لكل فرع، وتقارير تعرف منها ربحك الحقيقي كل يوم.') }}</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ $to('signup') }}" class="btn btn-primary px-6 py-3 text-base" data-trial-cta>{{ __('ابدأ تجربتك المجانية :days', ['days' => $trialText]) }}</a>
            <a href="#pricing" class="btn btn-ghost px-6 py-3 text-base">{{ __('اطّلع على الأسعار') }}</a>
        </div>
        <dl class="mx-auto mt-14 grid max-w-3xl grid-cols-2 gap-4 sm:grid-cols-4">
            @foreach ([['المرحلة الثانية', 'الفوترة الإلكترونية'], ['سحابي', 'من أي جهاز'], ['عربي', 'بالكامل'], ['دعم', 'فني محلي']] as [$big, $small])
                <div class="rounded-2xl border border-slate-200 p-4 dark:border-slate-800">
                    <dt class="text-lg font-bold">{{ __($big) }}</dt>
                    <dd class="text-sm text-slate-500">{{ __($small) }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section id="features" class="scroll-mt-20 border-t border-slate-200 bg-slate-50 py-16 dark:border-slate-800 dark:bg-slate-900/40">
        <div class="mx-auto max-w-6xl px-4">
            <h2 class="text-center text-2xl font-extrabold sm:text-3xl">{{ __('كل ما يحتاجه متجرك') }}</h2>
            <p class="mt-2 text-center text-slate-500">{{ __('من أول فاتورة حتى الإقرار الضريبي، دون برامج متفرقة.') }}</p>
            <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($features as [$name, $text, $icon])
                    <div class="card">
                        <span class="grid size-10 place-items-center rounded-xl bg-slate-900 text-white dark:bg-white dark:text-slate-900">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icon }}"/></svg>
                        </span>
                        <h3 class="mt-4 font-bold">{{ $name }}</h3>
                        <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-400">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section id="pricing" class="scroll-mt-20 py-16">
        <div class="mx-auto max-w-6xl px-4">
            @if (($homeServices = \App\Platform\ServicePricing::catalog(true))->isNotEmpty())
                @include(\App\Platform\ServicePricing::unified() ? 'platform.partials.unified-pricing' : 'platform.partials.service-pricing')
            @else
            @if ($plans->count() === 1)
                <h2 class="text-center text-2xl font-extrabold sm:text-3xl">{{ __('اشتراك واحد بكل المزايا') }}</h2>
                <p class="mx-auto mt-2 max-w-2xl text-center text-slate-500">{{ __('بلا باقات ولا حدود ولا رسوم مخفية. جرّب النظام مجانًا :days، ثم اشترك، وإن لم يعجبك خلال شهر من أول دفعة استرد كامل ما دفعته.', ['days' => $trialText]) }}</p>
            @else
                <h2 class="text-center text-2xl font-extrabold sm:text-3xl">{{ __('باقات واضحة تناسب حجم متجرك') }}</h2>
                <p class="mt-2 text-center text-slate-500">{{ __('ابدأ بتجربة مجانية :days، وكل اشتراك معه ضمان استرداد كامل لمدة شهر من أول دفعة.', ['days' => $trialText]) }}</p>
            @endif
            @php
                $ref = $plans->first();
                $cycles = collect(\App\Models\Plan::CYCLE_MONTHS)->keys()->filter(fn ($c) => $plans->contains(fn ($p) => in_array($c, $p->cycles(), true)))->values();
                $defaultCycle = $cycles->contains('yearly') ? 'yearly' : $cycles->first();
                $cycleNames = ['monthly' => __('شهري'), 'yearly' => __('سنوي'), 'biennial' => __('سنتان')];
            @endphp
            <div class="mt-6 flex justify-center">
                <div class="inline-flex rounded-full border border-slate-200 p-1 text-sm dark:border-slate-700" role="tablist" data-cycle-switch data-default="{{ $defaultCycle }}">
                    @foreach ($cycles as $c)
                        <button type="button" data-cycle="{{ $c }}" class="rounded-full px-3 py-1.5 font-medium sm:px-4" aria-pressed="false">{{ $cycleNames[$c] }}@if ($ref && $ref->savingPct($c) > 0) <span class="text-xs opacity-70"><bdi dir="ltr">−{{ $ref->savingPct($c) }}%</bdi></span>@endif</button>
                    @endforeach
                </div>
            </div>
            <p class="mt-3 text-center text-sm text-slate-500">{{ __('كلما طالت المدة قلّ سعر الشهر، والضمان نفسه في كل المدد.') }}</p>
            @php $sectorTables = $plans->mapWithKeys(fn ($p) => [$p->id => \App\Platform\PlanPricing::table($p)]); @endphp
            @if ($sectorTables->filter()->isNotEmpty())
                {{-- سعر حسب فئة النشاط (TAS-3164): يظهر فقط إن حددت المنصة سعرًا خاصًا لفئة --}}
                <div class="mt-4 flex flex-wrap items-center justify-center gap-2 text-sm">
                    <label for="sector-pick" class="text-slate-500">{{ __('نشاطك') }}</label>
                    <select id="sector-pick" class="input w-auto" data-sector-pick>
                        <option value="">{{ __('كل الأنشطة') }}</option>
                        @foreach (\App\Support\ActivityCatalog::SECTORS as $key => $sector)<option value="{{ $key }}">{{ __($sector['label']) }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div @class(['mt-10 grid gap-5', 'lg:grid-cols-3' => $plans->count() > 1, 'mx-auto max-w-3xl' => $plans->count() === 1])>
                @forelse ($plans as $plan)
                    @php $single = $plans->count() === 1; @endphp
                    <div data-sector-table="{{ json_encode((object) ($sectorTables[$plan->id] ?? [])) }}" @class(['flex flex-col rounded-2xl border p-6', 'sm:p-8' => $single, 'border-slate-900 shadow-xl ring-1 ring-slate-900 dark:border-white dark:ring-white' => $plan->is_featured, 'border-slate-200 dark:border-slate-800' => ! $plan->is_featured])>
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-lg font-bold">{{ $plan->label('name') }}</h3>
                            @if ($plan->is_featured)<span class="badge">{{ __('الأكثر طلبًا') }}</span>@endif
                        </div>
                        @if ($plan->label('tagline'))<p class="mt-1 text-sm text-slate-500">{{ $plan->label('tagline') }}</p>@endif
                        @foreach ($plan->cycles() as $c)
                            @php $fmtN = fn ($v) => number_format($v, $v == floor($v) ? 0 : 2); $months = \App\Models\Plan::CYCLE_MONTHS[$c]; @endphp
                            <div class="mt-5 hidden" data-price="{{ $c }}" data-months="{{ $months }}" data-base="{{ json_encode([$plan->price($c), $plan->perMonth($c), $plan->savingPct($c), (float) $plan->price_monthly]) }}">
                                <div class="flex flex-wrap items-baseline gap-x-2">
                                    <span class="text-4xl font-extrabold"><bdi data-v="pm">{{ $fmtN($plan->perMonth($c)) }}</bdi></span>
                                    <span class="text-sm text-slate-500"><x-sar /> {{ __('/ شهريًا') }}</span>
                                    @if ($c !== 'monthly')<s @class(['text-sm text-slate-400', 'hidden' => $plan->savingPct($c) <= 0]) data-v="was-wrap"><bdi data-v="was">{{ $fmtN((float) $plan->price_monthly) }}</bdi></s><span @class(['badge', 'hidden' => $plan->savingPct($c) <= 0]) data-v="pct-wrap">{!! str_replace(':pct', '<span data-v="pct">'.$plan->savingPct($c).'</span>', e(__('وفّر :pct%'))) !!}</span>@endif
                                </div>
                                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                    @if ($c === 'monthly'){{ __('يُدفع كل شهر، وتلغي متى شئت.') }}
                                    @else{!! strtr(e(__(':total ريال تُدفع مرة واحدة :per، وتوفّر :amount ريال.', ['per' => $c === 'yearly' ? __('كل سنة') : __('كل سنتين')])), [':total' => '<bdi data-v="total">'.$fmtN($plan->price($c)).'</bdi>', ':amount' => '<bdi data-v="save">'.$fmtN($plan->price_monthly * $months - $plan->price($c)).'</bdi>']) !!}@endif
                                </p>
                                @if (($extra = \App\Platform\PlanPricing::extraUnit($plan, $c)) > 0)
                                    <p class="mt-1 text-xs text-slate-500" data-extra-activity>{{ __('النشاط الأول مشمول، وكل نشاط إضافي بـ :amount ريال :per.', ['amount' => $fmtN($extra), 'per' => ['monthly' => __('شهريًا'), 'yearly' => __('سنويًا'), 'biennial' => __('كل سنتين')][$c]]) }}</p>
                                @endif
                            </div>
                        @endforeach
                        <ul @class(['mt-5 border-y border-slate-200 py-4 text-sm dark:border-slate-800', 'flex flex-wrap gap-x-6 gap-y-1' => $single, 'space-y-1' => ! $single])>
                            <li>{{ $limit($plan->max_branches, 'الفروع') }}</li>
                            <li>{{ $limit($plan->max_users, 'المستخدمون') }}</li>
                            <li>{{ $limit($plan->max_registers, 'الصناديق') }}</li>
                        </ul>
                        <ul @class(['mt-4 flex-1 gap-x-6 gap-y-2 text-sm', 'grid sm:grid-cols-2' => $single, 'space-y-2' => ! $single])>
                            @foreach ($plan->label('features') ?? [] as $feature)
                                <li class="flex gap-2"><svg class="mt-0.5 size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12l5 5L20 7"/></svg><span>{{ $feature }}</span></li>
                            @endforeach
                        </ul>
                        <a href="{{ $to('signup', ['plan' => $plan->code]) }}" data-signup-link="{{ $plan->code }}" @class(['btn mt-6 w-full', 'btn-primary' => $plan->is_featured, 'btn-ghost border border-slate-300 dark:border-slate-700' => ! $plan->is_featured])>{{ __('ابدأ تجربتك المجانية') }}</a>
                        <div class="mt-4 flex items-start gap-3 rounded-xl bg-slate-100 p-3 text-sm dark:bg-slate-800/70" data-guarantee>
                            <svg class="mt-0.5 size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z"/><path d="M9 12l2 2 4-4"/></svg>
                            <span><b>{{ __('ضمان استرداد كامل لمدة شهر.') }}</b> {{ __('ألغِ في أي وقت، واسترد كامل ما دفعته إن ألغيت خلال شهر من أول دفعة.') }} <a href="{{ $to('terms') }}#refund" data-peek="{{ $to('terms') }}#refund" class="underline">{{ __('الشروط والأحكام') }}</a></span>
                        </div>
                    </div>
                @empty
                    <p class="text-center text-slate-500">{{ __('لا توجد باقات متاحة حاليًا.') }}</p>
                @endforelse
            </div>
            @endif
            <p class="mt-6 text-center text-xs text-slate-500">{{ __('الأسعار بالريال السعودي ولا تشمل ضريبة القيمة المضافة (15%)، ولا رسوم تأسيس أو رسوم أخرى على الاشتراك.') }}</p>
        </div>
    </section>

    <section id="faq" class="scroll-mt-20 border-t border-slate-200 bg-slate-50 py-16 dark:border-slate-800 dark:bg-slate-900/40">
        <div class="mx-auto max-w-3xl px-4">
            <h2 class="text-center text-2xl font-extrabold sm:text-3xl">{{ __('الأسئلة الشائعة') }}</h2>
            <div class="mt-8 space-y-3">
                @foreach ($faq as [$q, $a])
                    <details class="card group">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 font-bold">{{ $q }}<span class="text-slate-400 transition group-open:rotate-45">+</span></summary>
                        <p class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-400">{{ $a }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    <section class="py-16">
        <div class="mx-auto max-w-4xl rounded-3xl bg-slate-900 px-6 py-12 text-center text-white dark:bg-white dark:text-slate-900">
            <h2 class="text-2xl font-extrabold sm:text-3xl">{{ __('جاهز لتبدأ؟') }}</h2>
            <p class="mt-2 opacity-80">{{ __('سجّل متجرك في دقيقة وجرّبه مجانًا :days، وأصدر أول فاتورة اليوم. وبعد الاشتراك معك ضمان استرداد كامل لمدة شهر.', ['days' => $trialText]) }}</p>
            <a href="{{ $to('signup') }}" class="mt-6 inline-flex rounded-xl bg-white px-6 py-3 font-bold text-slate-900 hover:bg-slate-100 dark:bg-slate-900 dark:text-white dark:hover:bg-slate-800">{{ __('ابدأ تجربتك المجانية') }}</a>
        </div>
    </section>
</main>

@include('platform.partials.legal-footer')
@include('platform.partials.cookie-notice')

<script>
    // تبديل الأسعار حسب المدة (شهري/سنوي/سنتان)، وروابط التسجيل تحمل المدة المختارة
    (() => {
        const sw = document.querySelector('[data-cycle-switch]');
        if (!sw) return;
        const set = (cycle) => {
            sw.querySelectorAll('[data-cycle]').forEach(b => {
                const on = b.dataset.cycle === cycle;
                b.setAttribute('aria-pressed', on);
                b.classList.toggle('bg-slate-900', on); b.classList.toggle('text-white', on);
                b.classList.toggle('dark:bg-white', on); b.classList.toggle('dark:text-slate-900', on);
            });
            document.querySelectorAll('[data-price]').forEach(e => e.classList.toggle('hidden', e.dataset.price !== cycle));
            document.querySelectorAll('[data-signup-link]').forEach(a => {
                const u = new URL(a.href); u.searchParams.set('cycle', cycle); a.href = u;
            });
        };
        sw.addEventListener('click', e => { const b = e.target.closest('[data-cycle]'); if (b) set(b.dataset.cycle); });
        // سعر فئة النشاط المختارة (TAS-3164): الفئة بلا سعر خاص تعرض السعر الموحد
        const pick = document.querySelector('[data-sector-pick]');
        const fmt = (v) => Number(v).toLocaleString('en-US', {maximumFractionDigits: Number(v) % 1 ? 2 : 0, minimumFractionDigits: Number(v) % 1 ? 2 : 0});
        pick?.addEventListener('change', () => {
            document.querySelectorAll('[data-sector-table]').forEach(card => {
                const table = JSON.parse(card.dataset.sectorTable || '{}')[pick.value] || {};
                card.querySelectorAll('[data-price]').forEach(box => {
                    const base = JSON.parse(box.dataset.base), c = box.dataset.price, months = +box.dataset.months;
                    const [price, pm, pct] = table[c] || base, monthly = (table.monthly || [base[3]])[0];
                    const put = (k, v) => box.querySelectorAll(`[data-v="${k}"]`).forEach(e => e.textContent = v);
                    put('pm', fmt(pm)); put('total', fmt(price)); put('pct', pct); put('was', fmt(monthly)); put('save', fmt(Math.max(0, monthly * months - price)));
                    box.querySelectorAll('[data-v="was-wrap"],[data-v="pct-wrap"]').forEach(e => e.classList.toggle('hidden', pct <= 0));
                });
            });
        });
        set(sw.dataset.default || 'monthly');
    })();
</script>
</body>
</html>
