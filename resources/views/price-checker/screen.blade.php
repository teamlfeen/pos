<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="robots" content="noindex">
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <title>{{ $brandName }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @if ($brandCss)<style>{!! $brandCss !!}</style>@endif
</head>
{{-- شاشة معاينة الأسعار على الجهاز المربوط (TAS-2902): ترحيب يخصصه التاجر، ثم نتيجة المسح (الاسم والصورة والسعر بعد الضريبة والعرض والتوفر)، ثم العودة للترحيب.
     قارئ الباركود يكتب في الحقل ثم Enter، والحقل يبقى مركّزًا. اللغة تتبدل من الزر وتُحفظ في الجهاز --}}
<body class="flex min-h-dvh flex-col bg-slate-50 font-sans text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100" data-pc-screen>
<header class="flex items-center gap-3 px-6 py-4 sm:px-10">
    @if ($hasLogo)
        <img src="{{ route('pc.logo', $device->secret) }}" alt="" class="h-12 w-auto max-w-40 object-contain {{ $hasDarkLogo ? 'dark:hidden' : '' }}">
        @if ($hasDarkLogo)<img src="{{ route('pc.logo', [$device->secret, 'dark' => 1]) }}" alt="" class="hidden h-12 w-auto max-w-40 object-contain dark:block">@endif
    @endif
    <div class="min-w-0">
        <div class="truncate text-xl font-bold">{{ $brandName }}</div>
        <div class="truncate text-sm text-slate-500">{{ $device->branch->name }}</div>
    </div>
    <div class="ms-auto flex items-center gap-2">
        <span class="text-lg tabular-nums text-slate-500" dir="ltr" data-clock></span>
        <button type="button" class="btn btn-ghost border border-slate-300 !px-3 !py-1.5 text-sm dark:border-slate-700" data-lang-toggle>English</button>
    </div>
</header>

<main class="flex flex-1 items-center justify-center px-6 pb-6 sm:px-10">
    {{-- الترحيب --}}
    <section class="w-full max-w-4xl text-center" data-state="welcome">
        <svg class="mx-auto size-28 text-slate-400 sm:size-36" fill="none" stroke="currentColor" stroke-width="1.2" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M20 17v2a1 1 0 0 1-1 1h-2M7 20H5a1 1 0 0 1-1-1v-2M7 8v8M10 8v8M13 8v8M16 8v8"/></svg>
        <h1 class="mt-6 text-3xl font-black leading-tight sm:text-5xl" data-t-message>{{ $settings['message_ar'] }}</h1>
        <p class="mt-3 text-lg text-slate-500" data-t="hint"></p>
        <div class="mt-10 hidden" data-offers>
            <div class="text-sm font-bold uppercase tracking-wide text-slate-500" data-t="offers"></div>
            <div class="mt-3 flex flex-wrap justify-center gap-2" data-offers-list></div>
        </div>
    </section>

    {{-- نتيجة المسح --}}
    <section class="hidden w-full max-w-5xl" data-state="item">
        <div class="grid items-center gap-8 rounded-[2rem] border border-slate-200 bg-white p-6 shadow-sm sm:p-10 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] dark:border-slate-800 dark:bg-slate-900">
            <div class="grid aspect-square place-items-center overflow-hidden rounded-3xl bg-slate-100 dark:bg-slate-800">
                <img alt="" class="size-full object-contain" data-i-image>
                <svg class="size-24 text-slate-300 dark:text-slate-600" fill="none" stroke="currentColor" stroke-width="1.2" viewBox="0 0 24 24" aria-hidden="true" data-i-noimage><path d="M4 7l8-4 8 4-8 4zM4 7v10l8 4 8-4V7M12 11v10"/></svg>
            </div>
            <div class="min-w-0">
                <h2 class="text-3xl font-black leading-tight sm:text-4xl" data-i-name></h2>
                <div class="mt-1 text-lg text-slate-500" data-i-unit></div>
                <div class="mt-6 flex flex-wrap items-end gap-x-4 gap-y-1">
                    <div class="text-6xl font-black tabular-nums sm:text-7xl" dir="ltr"><span data-i-price></span> <span class="text-3xl font-bold">⃁</span></div>
                    <div class="text-2xl tabular-nums text-slate-400 line-through" dir="ltr" data-i-was></div>
                </div>
                <div class="mt-1 text-sm text-slate-500" data-i-vat></div>
                <div class="mt-3 hidden text-lg" data-i-weight></div>
                <div class="mt-5 hidden items-center gap-2 rounded-2xl border-2 border-current px-4 py-2 text-lg font-bold" data-i-offer></div>
                <div class="mt-5"><span class="badge !px-4 !py-1.5 !text-base" data-i-stock></span></div>
            </div>
        </div>
        <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div class="h-full w-full origin-[inline-start] bg-slate-900 dark:bg-white" data-countdown></div></div>
    </section>

    {{-- غير موجود --}}
    <section class="hidden w-full max-w-xl text-center" data-state="missing">
        <svg class="mx-auto size-24 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5M8.5 8.5l5 5M13.5 8.5l-5 5"/></svg>
        <h2 class="mt-5 text-3xl font-black" data-t="missing"></h2>
        <p class="mt-2 text-lg text-slate-500" data-t="ask"></p>
    </section>
</main>

<footer class="px-6 pb-6 sm:px-10">
    <form class="mx-auto flex max-w-md items-center gap-2" data-scan-form autocomplete="off">
        <input class="input text-center font-mono text-lg" dir="ltr" inputmode="numeric" maxlength="64" data-scan aria-label="Barcode">
        <button class="btn btn-primary shrink-0" data-t="check"></button>
    </form>
</footer>

<script>
    (() => {
        const T = {
            ar: {hint: 'أو اكتب رقم الباركود في الأسفل', offers: 'عروض هذا الأسبوع', missing: 'لم نجد هذا المنتج', ask: 'اسأل أحد موظفينا وسيساعدك.', check: 'اعرف السعر',
                vat: 'السعر شامل ضريبة القيمة المضافة', noVat: 'السعر النهائي', available: 'متوفر في الفرع', low: 'كمية محدودة', out: 'غير متوفر حاليًا', save: 'وفّر', perUnit: 'للكيلو',
                weight: 'الوزن :w كجم — الإجمالي :t ⃁', until: 'حتى :d', lang: 'English', offerOnly: 'عليه عرض: :name'},
            en: {hint: 'Or type the barcode number below', offers: 'This week’s offers', missing: 'Product not found', ask: 'Please ask one of our staff for help.', check: 'Check price',
                vat: 'Price includes VAT', noVat: 'Final price', available: 'In stock at this branch', low: 'Limited stock', out: 'Out of stock', save: 'Save', perUnit: 'per kg',
                weight: 'Weight :w kg — total :t ⃁', until: 'until :d', lang: 'العربية', offerOnly: 'On offer: :name'},
        };
        const MSG = {ar: @json($settings['message_ar']), en: @json($settings['message_en'])};
        const URLS = {lookup: @json(route('pc.lookup', $device->secret)), ping: @json(route('pc.ping', $device->secret))};
        const SECONDS = {{ (int) $settings['seconds'] }};
        let lang = localStorage.pcLang === 'en' ? 'en' : 'ar', offers = @json($offers), item = null, timer = null;
        const $ = (s) => document.querySelector(s), $$ = (s) => [...document.querySelectorAll(s)];
        const money = (n) => Number(n).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        const t = (k, r = {}) => Object.entries(r).reduce((s, [a, b]) => s.replace(':' + a, b), T[lang][k]);
        const show = (state) => $$('[data-state]').forEach((s) => s.classList.toggle('hidden', s.dataset.state !== state));
        const renderOffers = () => {
            $('[data-offers]').classList.toggle('hidden', !offers.length);
            $('[data-offers-list]').innerHTML = offers.map((o) => `<span class="chip !px-4 !py-2 !text-base">${String(o.name).replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c])}${o.ends ? ` <span class="text-xs opacity-70" dir="ltr">${t('until', {d: o.ends})}</span>` : ''}</span>`).join('');
        };
        const renderItem = () => {
            if (!item) return;
            $('[data-i-name]').textContent = lang === 'en' && item.name_en ? item.name_en : item.name;
            $('[data-i-unit]').textContent = item.weight ? t('perUnit') : (item.unit || '');
            const img = $('[data-i-image]');
            img.hidden = !item.image; $('[data-i-noimage]').classList.toggle('hidden', !!item.image); if (item.image) img.src = item.image;
            const o = item.offer, discounted = o && o.price !== null;
            $('[data-i-price]').textContent = money(discounted ? o.price : item.price);
            $('[data-i-was]').textContent = discounted ? money(item.price) : '';
            $('[data-i-vat]').textContent = item.vat_included ? t('vat') : t('noVat');
            const w = $('[data-i-weight]'); w.classList.toggle('hidden', !item.weight); if (item.weight) w.textContent = t('weight', {w: item.weight, t: money(item.total)});
            const of = $('[data-i-offer]'); of.classList.toggle('hidden', !o); of.classList.toggle('flex', !!o);
            if (o) of.textContent = discounted ? `${o.name} — ${t('save')} ${money(o.saving)} ⃁` : t('offerOnly', {name: o.name});
            const st = $('[data-i-stock]'); st.textContent = t(item.stock); st.className = 'badge !px-4 !py-1.5 !text-base ' + ({available: 'badge-good', low: 'badge-warn', out: 'badge-bad'})[item.stock];
        };
        const applyLang = () => {
            document.documentElement.lang = lang; document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr';
            $$('[data-t]').forEach((e) => e.textContent = t(e.dataset.t));
            $('[data-t-message]').textContent = MSG[lang]; $('[data-lang-toggle]').textContent = t('lang');
            renderOffers(); renderItem();
        };
        const back = (secs) => {
            clearTimeout(timer);
            const bar = $('[data-countdown]'); bar.style.transition = 'none'; bar.style.transform = 'scaleX(1)';
            requestAnimationFrame(() => { bar.style.transition = `transform ${secs}s linear`; bar.style.transform = 'scaleX(0)'; });
            timer = setTimeout(() => { item = null; show('welcome'); }, secs * 1000);
        };
        const scan = async (code) => {
            code = code.replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).trim(); if (!code) return;
            try {
                const r = await fetch(URLS.lookup + '?code=' + encodeURIComponent(code), {headers: {Accept: 'application/json'}});
                if (r.status === 410) return location.reload();
                if (!r.ok) { item = null; show('missing'); return back(Math.min(SECONDS, 5)); }
                item = await r.json(); renderItem(); show('item'); back(SECONDS);
            } catch { show('missing'); back(4); }
        };
        const input = $('[data-scan]');
        $('[data-scan-form]').addEventListener('submit', (e) => { e.preventDefault(); scan(input.value); input.value = ''; });
        // يبقى الحقل مركّزًا ليكتب فيه قارئ الباركود
        const focus = () => { if (document.activeElement !== input) input.focus({preventScroll: true}); };
        setInterval(focus, 1500); document.addEventListener('click', (e) => { if (!e.target.closest('button')) focus(); });
        $('[data-lang-toggle]').addEventListener('click', () => { lang = lang === 'ar' ? 'en' : 'ar'; localStorage.pcLang = lang; applyLang(); focus(); });
        const clock = () => $('[data-clock]').textContent = new Intl.DateTimeFormat('en-GB', {hour: '2-digit', minute: '2-digit', timeZone: @json(config('app.display_timezone'))}).format(new Date());
        clock(); setInterval(clock, 15000);
        // نبض كل دقيقة: آخر اتصال، وتحديث العروض، وفك الربط
        setInterval(async () => {
            try { const r = await fetch(URLS.ping, {headers: {Accept: 'application/json'}}); if (r.status === 410) return location.reload(); if (r.ok) { offers = (await r.json()).offers || []; renderOffers(); } } catch {}
        }, 60000);
        applyLang(); show('welcome'); focus();
    })();
</script>
</body>
</html>
