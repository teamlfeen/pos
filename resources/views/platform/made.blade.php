@php
    $en = app()->getLocale() === 'en';
    $to = fn (string $name, array $params = []) => route($en ? $name.'.en' : $name, $params);
    $signup = $to('signup', $type === 'restaurant' ? ['type' => 'restaurant'] : []);
    $features = $type === 'restaurant' ? [
        [__('منيو إلكتروني بالطلب والدفع'), __('يطلب الزبون من طاولته أو للاستلام أو للتوصيل، ويدفع من جواله، ويصل الطلب إلى المطبخ مباشرة.'), 'M4 4h16v16H4zM8 8h8M8 12h8M8 16h5'],
        [__('نقطة بيع للصالة والسفري'), __('طاولات وأعداد أشخاص، وإضافات لكل صنف، وإرسال الطلب للمطبخ بضغطة، ودفع مقسّم.'), 'M3 3h18v4H3zM5 7v13h14V7M9 11h6'],
        [__('شاشة المطبخ وأقسامه'), __('تذكرة لكل قسم، وحالة كل طلب من التحضير حتى التقديم، وطباعة تلقائية.'), 'M4 13h16M6 13V9a6 6 0 0112 0v4M5 17h14l-1 4H6z'],
        [__('الفوترة الإلكترونية'), __('فواتير متوافقة مع المرحلة الثانية من هيئة الزكاة والضريبة والجمارك، تُرسل تلقائيًا.'), 'M7 3h10l2 2v16l-3-2-2 2-2-2-2 2-2-2-3 2V5zM9 9h6M9 13h6'],
        [__('المخزون والوصفات'), __('تُخصم الخامات من المخزون مع كل صنف مبيع، فتعرف تكلفة كل طبق وربحه.'), 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10'],
        [__('تقارير تعرف منها ربحك'), __('المبيعات والأصناف الأكثر طلبًا وأوقات الذروة لكل فرع، من جوالك وفي أي وقت.'), 'M4 20V10M10 20V4M16 20v-7M22 20H2'],
    ] : [
        [__('متجر إلكتروني باسمك'), __('متجر جاهز بتصميم احترافي ونطاقك الخاص، يعمل على الجوال والكمبيوتر، ومخزونه هو مخزون محلك.'), 'M3 9l1.5-5h15L21 9M3 9h18M5 12v8h14v-8M10 20v-5h4v5'],
        [__('الدفع الإلكتروني'), __('مدى وفيزا وماستركارد مع Apple Pay، وتابي وتمارا للتقسيط، والمبلغ يصل إلى حسابك.'), 'M3 6h18v12H3zM3 10h18M7 15h3'],
        [__('نقطة بيع سريعة'), __('باركود وميزان وشاشة لمس، وتعليق الفواتير، والدفع المجزأ، وتعمل على الجوال والجهاز اللوحي.'), 'M3 3h18v4H3zM5 7v13h14V7M9 11h6'],
        [__('الفوترة الإلكترونية'), __('فواتير متوافقة مع المرحلة الثانية من هيئة الزكاة والضريبة والجمارك، تُرسل تلقائيًا.'), 'M7 3h10l2 2v16l-3-2-2 2-2-2-2 2-2-2-3 2V5zM9 9h6M9 13h6'],
        [__('المخزون والفروع'), __('مخزون واحد للمحل والمتجر الإلكتروني، وتحويل بين الفروع، وجرد، وتنبيه قبل نفاد الأصناف.'), 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10'],
        [__('العملاء والولاء'), __('حسابات العملاء، وبرنامج نقاط، وبطاقات هدايا، وكوبونات وعروض بجدولة.'), 'M12 3l2.7 5.5 6 .9-4.4 4.2 1 6L12 16.8 6.7 19.6l1-6L3.3 9.4l6-.9z'],
    ];
    $steps = [
        [__('سجّل في دقيقة'), __('اسم متجرك وجوالك وبريدك، ويصبح متجرك جاهزًا فورًا.')],
        [__('أضف أصنافك'), __('أدخلها بنفسك، أو استوردها من ملف، أو صِف نشاطك ويجهّزها لك المساعد الذكي.')],
        [__('ابدأ البيع'), $type === 'restaurant' ? __('في الصالة وعبر المنيو الإلكتروني، ومن اليوم الأول.') : __('في محلك وعلى متجرك الإلكتروني، ومن اليوم الأول.')],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('صُنع بحب في لفين') }} — {{ \App\Support\Brand::name() }}</title>
    <meta name="description" content="{{ __('ابدأ متجرك على نظام لفين: نقطة بيع ومتجر إلكتروني ومخزون وفوترة إلكترونية في اشتراك واحد.') }}">
    <meta name="robots" content="noindex">
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
<header class="sticky top-0 z-30 border-b border-slate-200 bg-white/90 backdrop-blur dark:border-slate-800 dark:bg-slate-950/90">
    <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
        <a href="{{ $to('welcome') }}" class="flex items-center gap-2 font-bold">
            <x-lfeen-logo class="h-6 w-auto text-slate-950 sm:h-7 dark:text-white" />
            <span class="sr-only">{{ \App\Support\Brand::name() }}</span>
        </a>
        <div class="ms-auto flex items-center gap-1.5 sm:gap-2">
            <a href="{{ route($en ? 'made' : 'made.en', request()->only('from', 'type')) }}" hreflang="{{ $en ? 'ar' : 'en' }}" lang="{{ $en ? 'ar' : 'en' }}" class="whitespace-nowrap rounded-full px-2 py-1.5 text-sm font-medium text-slate-600 hover:bg-slate-100 sm:px-3 dark:text-slate-300 dark:hover:bg-slate-800">{{ $en ? 'العربية' : 'English' }}</a>
            <button type="button" onclick="toggleTheme()" class="grid size-9 max-sm:hidden place-items-center rounded-full border border-slate-200 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" title="{{ __('الوضع الفاتح/الداكن') }}" aria-label="{{ __('الوضع الفاتح/الداكن') }}">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
            </button>
            <a href="{{ $signup }}" class="btn btn-primary whitespace-nowrap" data-made-cta="header">{{ __('جرّب مجانًا') }}</a>
        </div>
    </div>
</header>

<main>
    <section class="mx-auto max-w-4xl px-4 pb-14 pt-14 text-center sm:pt-20">
        <span class="inline-flex items-center gap-2 rounded-full border border-slate-200 px-3 py-1 text-sm font-medium dark:border-slate-700">
            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.6-9.3C.9 8.4 3 4.5 6.8 4.5c2.1 0 3.5 1.1 5.2 3 1.7-1.9 3.1-3 5.2-3 3.8 0 5.9 3.9 4.4 7.2C19.5 16.4 12 21 12 21z"/></svg>
            {{ __('صُنع بحب في لفين') }}
        </span>
        @if ($brand)
            <h1 class="mx-auto mt-5 max-w-3xl text-3xl font-extrabold leading-tight tracking-tight sm:text-5xl" data-made-from>{!! __('«:store» يعمل بنظام لفين، وتستطيع أن تبدأ متجرك مثله اليوم', ['store' => '<bdi>'.e($brand).'</bdi>']) !!}</h1>
        @else
            <h1 class="mx-auto mt-5 max-w-3xl text-3xl font-extrabold leading-tight tracking-tight sm:text-5xl">{{ $type === 'restaurant' ? __('مطعمك كله في نظام واحد: المنيو والطلبات والمطبخ') : __('متجرك كله في نظام واحد: المحل والمتجر الإلكتروني') }}</h1>
        @endif
        <p class="mx-auto mt-5 max-w-2xl text-base text-slate-600 sm:text-lg dark:text-slate-300">{{ $type === 'restaurant' ? __('منيو إلكتروني يطلب منه زبائنك ويدفعون، وشاشة مطبخ، ونقطة بيع، وفواتير متوافقة مع الهيئة، في اشتراك واحد.') : __('متجر إلكتروني باسمك، ونقطة بيع، ومخزون واحد، ودفع إلكتروني بالتقسيط، وفواتير متوافقة مع الهيئة، في اشتراك واحد.') }}</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ $signup }}" class="btn btn-primary px-6 py-3 text-base" data-made-cta="hero">{{ $type === 'restaurant' ? __('ابدأ مطعمك مجانًا') : __('ابدأ متجرك مجانًا') }}</a>
            <a href="{{ $to('welcome') }}#pricing" class="btn btn-ghost px-6 py-3 text-base">{{ __('اطّلع على الأسعار') }}</a>
        </div>
        <ul class="mx-auto mt-8 flex max-w-2xl flex-wrap justify-center gap-x-5 gap-y-2 text-sm text-slate-600 dark:text-slate-300">
            @foreach ([__('تجربة مجانية :days', ['days' => $trialText]), __('ضمان استرداد كامل لمدة شهر'), __('جاهز فور التسجيل'), __('تلغي متى شئت'), __('دعم فني محلي')] as $point)
                <li class="inline-flex items-center gap-1.5"><svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>{{ $point }}</li>
            @endforeach
        </ul>
    </section>

    <section class="border-t border-slate-200 bg-slate-50 py-16 dark:border-slate-800 dark:bg-slate-900/40">
        <div class="mx-auto max-w-6xl px-4">
            <h2 class="text-center text-2xl font-extrabold sm:text-3xl">{{ $type === 'restaurant' ? __('ما يحصل عليه مطعمك') : __('ما يحصل عليه متجرك') }}</h2>
            <p class="mt-2 text-center text-slate-500">{{ __('كل المزايا في اشتراك واحد، دون برامج متفرقة ولا رسوم مخفية.') }}</p>
            <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($features as [$name, $text, $icon])
                    <div class="card">
                        <span class="grid size-10 place-items-center rounded-xl bg-slate-900 text-white dark:bg-white dark:text-slate-900">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                        </span>
                        <h3 class="mt-4 font-bold">{{ $name }}</h3>
                        <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-400">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="py-16">
        <div class="mx-auto max-w-5xl px-4">
            <h2 class="text-center text-2xl font-extrabold sm:text-3xl">{{ __('ثلاث خطوات وتبدأ') }}</h2>
            <ol class="mt-10 grid gap-4 sm:grid-cols-3">
                @foreach ($steps as $i => [$name, $text])
                    <li class="rounded-2xl border border-slate-200 p-5 dark:border-slate-800">
                        <span class="grid size-9 place-items-center rounded-full border-2 border-slate-900 text-sm font-extrabold tabular-nums dark:border-white">{{ $i + 1 }}</span>
                        <h3 class="mt-3 font-bold">{{ $name }}</h3>
                        <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-400">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <section class="px-4 pb-16">
        <div class="mx-auto max-w-4xl rounded-3xl bg-slate-900 px-6 py-12 text-center text-white dark:bg-white dark:text-slate-900">
            <h2 class="text-2xl font-extrabold sm:text-3xl">{{ __('جاهز لتبدأ؟') }}</h2>
            <p class="mx-auto mt-2 max-w-xl opacity-80">{{ __('سجّل في دقيقة وجرّب النظام مجانًا :days. وإن اشتركت ولم يعجبك خلال شهر من أول دفعة، تسترد كامل ما دفعته.', ['days' => $trialText]) }}</p>
            <a href="{{ $signup }}" class="mt-6 inline-flex rounded-xl bg-white px-6 py-3 font-bold text-slate-900 hover:bg-slate-100 dark:bg-slate-900 dark:text-white dark:hover:bg-slate-800" data-made-cta="footer">{{ __('ابدأ تجربتك المجانية') }}</a>
        </div>
    </section>
</main>

@include('platform.partials.legal-footer')
@include('platform.partials.cookie-notice')
</body>
</html>
