<!DOCTYPE html>
<html class="cs-fluid" lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    {{-- هوية المتجر: اسم البراند (أو اسم المنشأة) وشعاره المرفوع، وأيقونة التبويب منه --}}
    @php
        // هوية الفرع (TAS-2971): اسمه وشعاره (والداكن إن رُفع) ولونه، وإلا هوية المنشأة
        $bb = $register->branch;
        $brand = \App\Support\BranchBrand::name($bb, $establishment);
        $logoPath = \App\Support\BranchBrand::logoPath($bb, false, $establishment);
        $darkPath = \App\Support\BranchBrand::logoPath($bb, true, $establishment);
        $remote ??= null; // شاشة على جهاز مربوط (CustomerScreenController::screen): بلا دخول، فالشعار من رابطها
        $logo = $logoPath ? ($remote ? $remote['logo'].'?v='.substr(md5($logoPath), 0, 8) : \App\Support\BranchBrand::logoUrl($bb)) : null;
        $logoDark = $darkPath && $darkPath !== $logoPath ? ($remote ? $remote['logo'].'?dark=1&v='.substr(md5($darkPath), 0, 8) : \App\Support\BranchBrand::logoUrl($bb, true)) : null;
        $logoMono = $logo && ! \App\Support\BranchBrand::ownLogo($bb) && $establishment->logoMono();
        $logoTone = $logoMono ? 'logo-mono' : ($logo && \App\Models\Establishment::logoInk($logoPath) === 'light' ? 'logo-ink-light' : '');
        // تصميم التاجر (TAS-3478): القالب ولونه، والنصوص، والشرائح، وما يظهر
        $design ??= \App\Support\CustomerScreenDesign::for($bb, $establishment);
        $preview ??= null;
        $show = $design['show'];
        $fixedMode = \App\Support\CustomerScreenDesign::mode($design);
        $brandT = $design['template'] === 'brand';
        $slides = [...\App\Support\CustomerScreenDesign::slideUrls($design), ...($extraSlides ?? [])];
        $branchCss = \App\Support\CustomerScreenDesign::css($design, $bb);
    @endphp
    <link rel="icon" href="{{ $logo ?? asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ $logo ?? asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    @if ($remote)
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @include('screens.app-meta', ['manifest' => $remote['manifest']])
    @else
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @endif
    <title>{{ $brand }} — {{ __('شاشة العميل') }}</title>
    <script>
        @if ($fixedMode)
        document.documentElement.classList.toggle('dark', {{ $fixedMode === 'dark' ? 'true' : 'false' }});
        @else
        if (localStorage.theme === 'dark') {
            document.documentElement.classList.add('dark');
        }
        @endif
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @if ($branchCss)<style id="branch-brand">{!! $branchCss !!}</style>@endif
</head>
{{-- شاشة مقابل العميل: تتبع نقطة البيع على نفس الجهاز (BroadcastChannel)، أو على جهاز مربوط برمز QR بقراءة حالتها من الخادم --}}
<body @if ($remote) style="padding: env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left)" @endif class="h-dvh overflow-hidden bg-slate-50 font-sans text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
<div class="flex h-full flex-col">
    <header @class(['flex items-center justify-between gap-4 border-b px-6 py-4', 'border-transparent bg-brand-600 text-on-brand' => $brandT, 'border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900' => ! $brandT])>
        <div class="flex min-w-0 items-center gap-3">
            @if ($logo)<img src="{{ $logo }}" alt="" @class(['logo-img h-11 max-w-28 shrink-0 object-contain', $logoTone, 'dark:hidden' => $logoDark])>@endif
            @if ($logoDark)<img src="{{ $logoDark }}" alt="" class="hidden h-11 max-w-28 shrink-0 object-contain dark:block">@endif
            <div class="min-w-0">
                <div class="truncate text-lg font-bold leading-6">{{ $brand }}</div>
                <div @class(['truncate text-sm', 'opacity-80' => $brandT, 'text-slate-500' => ! $brandT])>{{ $register->branch->name }}</div>
            </div>
        </div>
        <div class="text-end">
            <div id="clock" @class(['text-2xl font-bold tabular-nums', 'hidden' => ! $show['clock']]) dir="ltr"></div>
            <div id="party" @class(['text-sm', 'opacity-80' => $brandT, 'text-slate-500' => ! $brandT])></div>
        </div>
    </header>

    {{-- الانتظار: شرائح التاجر إن رفعها، وإلا ترحيب + العروض السارية --}}
    @php
        $welcome = \App\Support\CustomerScreenDesign::text($design, 'welcome', 'أهلًا بك في');
        $tagline = $design['tagline'] ? \App\Support\CustomerScreenDesign::text($design, 'tagline', '') : null;
        $joinText = $loyaltyOn ? __('امسح الرمز وسجّل اسمك وجوالك، واكسب نقاطًا على هذه الفاتورة.') : __('امسح الرمز وسجّل اسمك وجوالك لتُحفظ فاتورتك باسمك.');
    @endphp
    @if ($slides)
    <main id="idle" class="relative flex min-h-0 flex-1 overflow-hidden bg-slate-900">
        {{-- الشرائح تتبدل بتلاشٍ، وصورة كاملة بلا قص (object-contain) فوق خلفيتها المموهة. رمز التسجيل في زاوية البداية، لأن زر ملء الشاشة في زاوية النهاية --}}
        <div id="slides" class="absolute top-0 right-0 bottom-0 left-0">
            @foreach ($slides as $i => $src)
                <div class="cs-slide absolute top-0 right-0 bottom-0 left-0 transition-opacity duration-1000 {{ $i ? 'opacity-0' : 'opacity-100' }}">
                    <img src="{{ $src }}" alt="" aria-hidden="true" class="absolute top-0 left-0 h-full w-full scale-110 object-cover opacity-60 blur-2xl">
                    <img src="{{ $src }}" alt="" class="absolute top-0 left-0 h-full w-full object-contain">
                </div>
            @endforeach
        </div>
        @if ($show['join'])
            <div class="absolute bottom-5 start-5 flex items-center gap-4 rounded-2xl bg-white/95 p-3 text-start text-slate-900 shadow-lg">
                <div class="shrink-0 rounded-xl bg-white p-1" data-join-url="{{ $joinUrl }}"><img src="{{ $joinQr }}" alt="{{ __('رمز التسجيل') }}" class="size-24"></div>
                <div class="max-w-[14rem]"><div class="text-lg font-bold">{{ __('سجّل بجوالك') }}</div><div class="text-sm text-slate-600">{{ $loyaltyOn ? __('واكسب نقاط هذه الفاتورة') : __('لتُحفظ فاتورتك باسمك') }}</div></div>
            </div>
        @endif
    </main>
    @else
    <main id="idle" @class(['flex flex-1 flex-col items-center justify-center gap-8 p-8 text-center', 'bg-brand-600 text-on-brand' => $brandT])>
        {{-- الترحيب: الشعار بلا لوح ولا إطار بجوار اسم البراند وبينهما فاصل (طلب حسن) --}}
        <div class="flex flex-col items-center">
            <div @class(['text-xl font-medium tracking-wide', 'opacity-80' => $brandT, 'text-slate-500' => ! $brandT])>{{ $welcome }}</div>
            <div class="mt-4 flex flex-wrap items-center justify-center gap-x-6 gap-y-3">
                @if ($logo)<img src="{{ $logo }}" alt="" class="logo-img {{ $logoTone }} h-28 max-w-72 object-contain lg:h-36">
                    <span @class(['h-20 w-0.5 rounded-full lg:h-24', 'bg-current opacity-40' => $brandT, 'bg-slate-300 dark:bg-slate-600' => ! $brandT]) aria-hidden="true"></span>@endif
                <div class="text-5xl font-black leading-tight lg:text-6xl">{{ $brand }}</div>
            </div>
            @if ($tagline)<div @class(['mt-4 max-w-3xl text-2xl', 'opacity-90' => $brandT, 'text-slate-600 dark:text-slate-300' => ! $brandT])>{{ $tagline }}</div>@endif
        </div>
        {{-- رمز التسجيل: يمسحه العميل بجواله فيسجّل اسمه وجواله، ونقطة البيع تختاره في الفاتورة --}}
        @if ($show['join'])
        <div class="flex items-center gap-5 rounded-3xl bg-white p-5 text-start text-slate-900 dark:bg-slate-900 dark:text-slate-100">
            <div class="shrink-0 rounded-2xl bg-white p-2" data-join-url="{{ $joinUrl }}"><img src="{{ $joinQr }}" alt="{{ __('رمز التسجيل') }}" class="size-28 sm:size-40"></div>
            <div class="max-w-xs">
                <div class="text-2xl font-bold">{{ __('سجّل بجوالك') }}</div>
                <div class="mt-1 text-slate-500">{{ $joinText }}</div>
                @if ($joinLocal)<div class="mt-2 text-xs text-amber-700 dark:text-amber-400">{{ __('افتح هذه الشاشة بعنوان الشبكة (لا localhost) ليعمل الرمز من جوال العميل.') }}</div>@endif
            </div>
        </div>
        @endif
        @if ($show['promos'] && $promotions->isNotEmpty())
            <div class="flex w-full max-w-4xl flex-wrap justify-center gap-3">
                @foreach ($promotions as $p)
                    <div class="w-72 rounded-2xl border border-slate-200 bg-white p-5 text-start text-slate-900 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                        <div class="text-xs font-semibold text-slate-500">{{ __('عرض خاص') }}</div>
                        <div class="mt-1 text-lg font-bold leading-7" dir="auto">{{ $p['name'] }}</div>
                        <div class="mt-1 text-sm text-slate-500" dir="auto">{{ $p['summary'] }}</div>
                    </div>
                @endforeach
            </div>
        @endif
    </main>
    @endif

    {{-- السلة --}}
    <main id="sale" class="hidden min-h-0 flex-1 grid-rows-[minmax(0,1fr)_auto] gap-6 p-6 landscape:grid-cols-5 landscape:grid-rows-1">
        <section class="flex min-h-0 flex-col rounded-2xl border border-slate-200 bg-white landscape:col-span-3 dark:border-slate-800 dark:bg-slate-900">
            <div class="grid grid-cols-[1fr_auto_auto] gap-2 border-b border-slate-200 px-4 sm:gap-4 sm:px-5 py-3 text-sm font-semibold text-slate-500 dark:border-slate-800">
                <span>{{ __('الصنف') }}</span><span class="w-14 text-center sm:w-28">{{ __('الكمية') }}</span><span class="w-20 text-end sm:w-28">{{ __('الإجمالي') }}</span>
            </div>
            <div id="lines" class="min-h-0 flex-1 overflow-y-auto"></div>
        </section>
        <aside class="flex min-h-0 flex-col gap-4 overflow-y-auto landscape:col-span-2">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
                <div class="space-y-2 text-lg">
                    @if ($show['vat'])
                    <div class="flex justify-between"><span class="text-slate-500">{{ __('قبل الضريبة') }}</span><span id="net" class="tabular-nums"></span></div>
                    <div class="flex justify-between"><span class="text-slate-500">{{ __('الضريبة') }}</span><span id="vat" class="tabular-nums"></span></div>
                    @endif
                    <div id="saveRow" class="flex justify-between font-semibold text-emerald-700 dark:text-emerald-400"><span>{{ __('وفّرت') }}</span><span id="save" class="tabular-nums"></span></div>
                </div>
                <div id="totalBox" class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <div class="text-sm text-slate-500">{{ __('الإجمالي') }}</div>
                    <div class="flex items-baseline justify-between gap-2"><span id="total" @class(['text-6xl font-bold tabular-nums', 'text-brand-600' => $brandT])></span><span class="text-xl text-slate-500">⃁</span></div>
                </div>
            </div>
            <div id="payBox" class="rounded-2xl border border-slate-200 bg-white p-6 text-lg dark:border-slate-800 dark:bg-slate-900">
                <div id="methods" class="mb-3 space-y-1 border-b border-slate-200 pb-3 dark:border-slate-800"></div>
                <div class="flex justify-between"><span class="text-slate-500">{{ __('المدفوع') }}</span><span id="paid" class="tabular-nums"></span></div>
                <div class="mt-2 flex justify-between text-2xl font-bold"><span id="restL"></span><span id="rest" class="tabular-nums"></span></div>
            </div>
            <div id="pts" class="hidden rounded-2xl border border-slate-200 bg-white p-4 text-center dark:border-slate-800 dark:bg-slate-900"></div>
            <div id="goalBox" class="hidden rounded-2xl border border-slate-200 bg-white p-4 text-center text-lg font-semibold dark:border-slate-800 dark:bg-slate-900"></div>
            <div id="joinBox" class="flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <div class="shrink-0 rounded-xl bg-white p-1.5"><img src="{{ $joinQr }}" alt="{{ __('رمز التسجيل') }}" class="size-24"></div>
                <div><div class="text-lg font-bold">{{ __('سجّل بجوالك') }}</div><div class="text-sm text-slate-500">{{ $loyaltyOn ? __('واكسب نقاط هذه الفاتورة') : __('لتُحفظ فاتورتك باسمك') }}</div></div>
            </div>
        </aside>
    </main>

    {{-- بعد الإصدار --}}
    <main id="done" class="hidden flex-1 items-center justify-center p-8">
        <div class="grid w-full max-w-4xl items-center gap-10 rounded-3xl border border-slate-200 bg-white p-10 {{ $show['qr'] ? 'md:grid-cols-2' : 'max-w-xl' }} dark:border-slate-800 dark:bg-slate-900">
            <div class="text-center md:text-start">
                <div @class(['text-4xl font-bold', 'text-brand-600' => $brandT])>{{ \App\Support\CustomerScreenDesign::text($design, 'thanks', 'شكرًا لك') }}</div>
                @if ($design['thanks_note'])<div class="mt-2 text-lg text-slate-600 dark:text-slate-300">{{ \App\Support\CustomerScreenDesign::text($design, 'thanks_note', '') }}</div>@endif
                <div class="mt-2 text-lg text-slate-500">{{ __('فاتورة') }} <span id="dNum" dir="ltr"></span></div>
                <div class="mt-8 text-sm text-slate-500">{{ __('الإجمالي') }}</div>
                <div id="dTotal" class="text-4xl font-bold tabular-nums"></div>
                <div id="dChangeBox" class="mt-6 rounded-2xl bg-slate-100 p-5 dark:bg-slate-800">
                    <div class="text-sm text-slate-500">{{ __('الباقي لك') }}</div>
                    <div id="dChange" class="text-5xl font-bold tabular-nums text-emerald-700 dark:text-emerald-400"></div>
                </div>
                <div id="dMethods" class="mt-4 text-lg"></div>
                <div id="dPts" class="mt-2 text-slate-500"></div>
            </div>
            <div @class(['text-center', 'hidden' => ! $show['qr']])>
                <div class="mx-auto w-fit rounded-2xl bg-white p-4"><img id="dQr" alt="{{ __('رمز الفاتورة') }}" class="size-56"></div>
                <div class="mt-3 text-slate-500">{{ __('امسح الرمز لفاتورتك الإلكترونية') }}</div>
            </div>
        </div>
    </main>
</div>

@if ($remote)
{{-- الدفع اللاتلامسي من خلف الشاشة (TAS-3614): نقطة البيع ترسل المبلغ، والعميل يقرّب بطاقته أو جواله من ظهر الجهاز --}}
<div id="tap" hidden class="fixed inset-0 z-40 flex items-center justify-center bg-slate-50/95 p-8 dark:bg-slate-950/95" role="dialog" aria-modal="true" aria-labelledby="tapTitle">
    <div class="w-full max-w-xl rounded-3xl border border-slate-200 bg-white p-10 text-center shadow-xl dark:border-slate-800 dark:bg-slate-900">
        <span id="tapIcon" class="block"><svg class="mx-auto size-20 text-slate-900 dark:text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M8.5 6.5a8 8 0 0 1 0 11M12 4a11.5 11.5 0 0 1 0 16M5 9a4.5 4.5 0 0 1 0 6"/><path d="M15.5 2a15 15 0 0 1 0 20"/></svg></span>
        {{-- نير باي (BUG-5211): تحميل فقط حتى تظهر واجهة القراءة من التطبيق --}}
        <span id="tapSpin" hidden class="mx-auto block size-16 animate-spin rounded-full border-4 border-slate-200 border-t-slate-900 dark:border-slate-700 dark:border-t-white" aria-hidden="true"></span>
        <div id="tapLabel" class="mt-6 text-sm text-slate-500">{{ __('المبلغ المطلوب') }}</div>
        <div class="text-6xl font-bold tabular-nums" dir="ltr"><span id="tapAmount"></span> <span class="text-2xl font-semibold text-slate-500">{{ __('ر.س') }}</span></div>
        <div id="tapTitle" class="mt-6 text-2xl font-bold">{{ __('قرّب بطاقتك أو جوالك من خلف الشاشة') }}</div>
        <div id="tapSt" class="mt-2 min-h-6 text-lg text-slate-500" role="status" aria-live="polite"></div>
        {{-- الإلغاء للكاشير من نقطة البيع لا للعميل (BUG-5211): الزر لا يظهر، ويبقى لإنهاء العملية من السكربت --}}
        <button type="button" id="tapCancel" hidden class="btn mt-8 border border-slate-300 px-8 py-3 text-lg dark:border-slate-600">{{ __('إلغاء الدفع') }}</button>
    </div>
</div>
{{-- جهاز مربوط: شارة انقطاع الاتصال، وزر ملء الشاشة في المتصفح (التطبيق المثبّت يفتح بملئها) --}}
<div id="dOffline" hidden role="status" class="fixed bottom-4 start-4 flex items-center gap-2 rounded-full bg-slate-900 px-4 py-2 text-sm font-medium text-white shadow-lg dark:bg-white dark:text-slate-900"><span class="size-2 animate-pulse rounded-full bg-current"></span>{{ __('جارٍ إعادة الاتصال…') }}</div>
<button type="button" id="dFull" hidden class="fixed end-4 bottom-4 rounded-full border border-slate-200 bg-white/90 p-3 text-slate-600 shadow-sm hover:text-slate-900 dark:border-slate-700 dark:bg-slate-900/90 dark:text-slate-300 dark:hover:text-white" title="{{ __('ملء الشاشة') }}" aria-label="{{ __('ملء الشاشة') }}">
    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>
</button>
@endif
<script>
(() => {
    const TZ = @json(config('app.display_timezone'));
    const $ = id => document.getElementById(id);
    const money = n => (Math.round((+n || 0) * 100) / 100).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const qty = n => (Math.round((+n || 0) * 1000) / 1000).toString();
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const show = v => ['idle', 'sale', 'done'].forEach(id => { $(id).classList.toggle('hidden', id !== v); $(id).classList.toggle(id === 'sale' ? 'grid' : 'flex', id === v); });
    let doneTimer = null;
    // تصميم التاجر: ما يظهر، ومدة «شكرًا» ثم العودة للانتظار
    const SHOW = @json($show), DONE_MS = {{ $design['done_seconds'] * 1000 }};
    const put = (id, text) => { if ($(id)) $(id).textContent = text; };

    const tick = () => $('clock').textContent = new Intl.DateTimeFormat('en-GB', {timeZone: TZ, hour: '2-digit', minute: '2-digit', hourCycle: 'h23'}).format(new Date());
    tick(); setInterval(tick, 10000);

    function cart(s) {
        if (!s.lines.length) { if (!$('done').classList.contains('hidden')) return; $('party').textContent = ''; return show('idle'); } // «شكرًا» تبقى لين يبدأ صنف جديد
        clearTimeout(doneTimer);
        show('sale');
        $('party').textContent = s.party || '';
        $('joinBox').classList.toggle('hidden', !!s.party || !SHOW.join);
        $('goalBox').textContent = s.goal || ''; $('goalBox').classList.toggle('hidden', !s.goal);
        $('lines').innerHTML = s.lines.map(l => `
            <div class="grid grid-cols-[1fr_auto_auto] items-center gap-2 border-b border-slate-100 px-4 sm:gap-4 sm:px-5 py-3 last:border-0 dark:border-slate-800/70">
                <div class="min-w-0">
                    <div class="text-lg font-semibold break-words sm:truncate">${esc(l.name)}</div>
                    <div class="text-sm text-slate-500"><span class="tabular-nums">${money(l.price)}</span> / ${esc(l.unit)}${!SHOW.save ? '' : l.promo ? ` · <span class="font-semibold text-emerald-700 dark:text-emerald-400">${esc(l.promo)} −${money(l.save)}</span>` : l.save > 0 ? ` · <span class="text-emerald-700 dark:text-emerald-400">${ {{ Js::from(__('خصم')) }} } −${money(l.save)}</span>` : ''}</div>
                </div>
                <div class="w-14 text-center text-lg tabular-nums sm:w-28">× ${qty(l.qty)}</div>
                <div class="w-20 text-end text-lg font-bold tabular-nums sm:w-28">${money(l.total)}</div>
            </div>`).join('');
        $('lines').scrollTop = $('lines').scrollHeight; // آخر صنف ممسوح ظاهر
        put('net', money(s.net)); put('vat', money(s.vat)); $('total').textContent = money(s.total);
        const saved = SHOW.save && s.save > 0;
        $('save').textContent = money(s.save); $('saveRow').classList.toggle('hidden', !saved);
        ['mt-4', 'border-t', 'pt-4'].forEach(c => $('totalBox').classList.toggle(c, SHOW.vat || saved)); // الإجمالي وحده بلا فاصل فوقه
        $('paid').textContent = money(s.paid);
        $('restL').textContent = s.rest < -0.004 ? {{ Js::from(__('الباقي لك')) }} : {{ Js::from(__('المتبقي')) }};
        $('rest').textContent = money(Math.abs(s.rest));
        const ms = s.methods || [];
        $('methods').innerHTML = ms.map(m => `<div class="flex justify-between gap-3"><span class="text-slate-500">${ {{ Js::from(__('طريقة الدفع')) }} }</span><span class="font-bold">${esc(m.name)}${ms.length > 1 && m.amount > 0 ? ` <span class="font-normal tabular-nums text-slate-500">${money(m.amount)}</span>` : ''}</span></div>`).join('');
        $('methods').classList.toggle('hidden', !ms.length);
        $('payBox').classList.toggle('hidden', !(s.paid > 0 || s.paying || ms.length));
        $('pts').classList.toggle('hidden', !s.points || !SHOW.points);
        $('pts').innerHTML = s.points ? `${ {{ Js::from(__('رصيد نقاطك')) }} } <b class="tabular-nums">${(+s.points.balance).toLocaleString('en')}</b> · ${ {{ Js::from(__('تكسب')) }} } <b class="tabular-nums">${(+s.points.earn).toLocaleString('en')}</b> ${ {{ Js::from(__('نقطة')) }} }` : '';
    }
    function done(s) {
        show('done');
        $('dNum').textContent = s.number; $('dTotal').textContent = money(s.total) + ' ⃁';
        $('dMethods').textContent = s.methods?.length ? {{ Js::from(__('طريقة الدفع')) }} + ': ' + s.methods.join({{ Js::from(__('، ')) }}) : '';
        $('dChange').textContent = money(s.change); $('dChangeBox').classList.toggle('hidden', !(s.change > 0));
        $('dQr').src = s.qr || ''; $('dQr').closest('div').classList.toggle('invisible', !s.qr);
        $('dPts').textContent = SHOW.points && s.points_earned > 0 ? {{ Js::from(__('كسبت :x نقطة · رصيدك :y')) }}.replace(':x', s.points_earned.toLocaleString('en')).replace(':y', (+s.points_balance).toLocaleString('en')) : '';
        $('party').textContent = '';
        clearTimeout(doneTimer); doneTimer = setTimeout(() => show('idle'), DONE_MS);
    }

    const take = m => { if (m?.type === 'cart') cart(m); else if (m?.type === 'done') done(m); };

    // شرائح الانتظار تتبدل كل بضع ثوانٍ ما دامت ظاهرة
    const slides = document.querySelectorAll('.cs-slide');
    if (slides.length > 1) {
        let at = 0;
        setInterval(() => {
            if ($('idle').classList.contains('hidden')) return;
            slides[at].classList.replace('opacity-100', 'opacity-0');
            at = (at + 1) % slides.length;
            slides[at].classList.replace('opacity-0', 'opacity-100');
        }, {{ $design['seconds'] * 1000 }});
    }

    const REMOTE = @json($remote), PREVIEW = @json($preview);
    if (PREVIEW) {
        // معاينة الإعدادات: حالة تجريبية ثابتة بلا نقطة بيع
        if (PREVIEW.type) take(PREVIEW);
    } else if (!REMOTE) {
        const ch = new BroadcastChannel('pos-display-{{ $register->id }}');
        ch.onmessage = e => take(e.data || {});
        ch.postMessage({type: 'hello'}); // نقطة البيع ترد بالسلة الحالية
    } else {
        // جهاز مربوط: آخر حالة من الخادم (204 = لم تتغير، و410 = فُك الربط فتظهر صفحة الربط)
        let v = 0, first = true, fails = 0, timer, busy = false;
        const offline = $('dOffline');
        const poll = async () => {
            if (busy) return;
            busy = true; clearTimeout(timer);
            try {
                // تطبيق لفين يضع قارئ البطاقات في الجهاز (window.LfeenCaps.reader: on|off|none)، فتعرف نقطة البيع «شبكة — على شاشة العميل» (TAS-4036)
                const reader = window.LfeenCaps?.reader;
                const r = await fetch(REMOTE.state + '?v=' + v + (paying ? '&pay=' + paying.uuid : '') + (reader ? '&reader=' + reader : ''), {headers: {Accept: 'application/json'}, cache: 'no-store'});
                if (r.status === 410) return location.reload();
                if (!r.ok && r.status !== 204) throw r.status;
                if (r.status === 200) {
                    const s = await r.json();
                    v = s.v;
                    // «شكرًا» قديمة عند فتح الشاشة لا تُعرض
                    if (!(first && s.state?.type === 'done')) take(s.state);
                    payState(s.pay ?? null);
                }
                first = false; fails = 0;
            } catch { fails++; }
            // بعد فشلين متتاليين تظهر «جارٍ إعادة الاتصال» حتى يعود الخادم
            offline.hidden = fails < 2; busy = false;
            timer = setTimeout(poll, document.hidden ? 5000 : (fails ? Math.min(REMOTE.interval * fails, 5000) : REMOTE.interval));
        };
        // ===== الدفع اللاتلامسي (TAS-3614) =====
        // تطبيق لفين على أندرويد يضيف الجسر LfeenSoftPos: يستدعي تطبيق SoftPOS للمزوّد بـ Intent ويرد بـ lfeenSoftPosResult.
        // بلا الجسر (متصفح، آيباد، حاسب) يُرفض الدفع فورًا فيختار الكاشير طريقة أخرى، والمحاكي يعمل في الصفحة.
        let paying = null; const settled = new Set();
        const tap = $('tap'), tapSt = $('tapSt'), T = {
            wait: {{ Js::from(__('اتبع التعليمات على الشاشة…')) }},
            sending: {{ Js::from(__('جارٍ تسجيل النتيجة…')) }},
            ok: {{ Js::from(__('تمت الموافقة. شكرًا لك')) }},
            no: {{ Js::from(__('لم تتم العملية')) }},
            noBridge: {{ Js::from(__('شاشة العميل ليست تطبيق لفين على جهاز أندرويد فيه NFC، فلا تقبل الدفع اللاتلامسي. ادفع على جهاز الشبكة.')) }},
            cancelled: {{ Js::from(__('ألغى العميل الدفع من الشاشة.')) }},
            sim: {{ Js::from(__('محاكاة: قرّب البطاقة…')) }},
            // مراحل نير باي على هذا الجهاز (TAS-4036)
            stage: {
                waiting: {{ Js::from(__('قرّب بطاقتك أو جوالك من خلف الشاشة')) }},
                reading: {{ Js::from(__('جارٍ قراءة البطاقة… لا تُبعدها')) }},
                pin: {{ Js::from(__('أدخل الرقم السري')) }},
                processing: {{ Js::from(__('بانتظار موافقة البنك…')) }},
            },
            reversed: {{ Js::from(__('لم تصل النتيجة إلى المتجر، فأُلغيت العملية على بطاقتك.')) }},
            // استرداد مرتجع إلى البطاقة نفسها (BUG-5211)
            pay: [{{ Js::from(__('المبلغ المطلوب')) }}, {{ Js::from(__('قرّب بطاقتك أو جوالك من خلف الشاشة')) }}],
            refund: [{{ Js::from(__('المبلغ المسترد إلى بطاقتك')) }}, {{ Js::from(__('قرّب البطاقة التي دفعت بها من خلف الشاشة')) }}],
            refunded: {{ Js::from(__('أُعيد المبلغ إلى بطاقتك. شكرًا لك')) }},
            loading: {{ Js::from(__('جارٍ تجهيز الدفع…')) }},
            loadingRefund: {{ Js::from(__('جارٍ تجهيز الاسترداد…')) }},
            cashierCancel: {{ Js::from(__('ألغى الكاشير العملية.')) }},
        };
        const bridge = window.LfeenSoftPos;
        // نتيجة العملية الجارية تأتي من أول ما يصل: الجسر، أو المحاكي، أو زر «إلغاء الدفع»
        let finish = null;
        const outcome = () => new Promise(ok => { finish = r => { finish = null; ok(r); }; });
        // المرحلة من تطبيق نير باي: تظهر للعميل وتصل نقطة البيع لتعرضها للكاشير
        let stageUrl = null;
        window.lfeenSoftPosStage = st => {
            if (!paying || !T.stage[st]) return;
            // نير باي تعرض تعليماتها بنفسها، فتبقى هذه الشاشة تحميلًا خلفها
            if (!paying.np) tapSt.textContent = T.stage[st];
            if (stageUrl) fetch(stageUrl, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json'}, body: JSON.stringify({stage: st})}).catch(() => {});
        };
        window.lfeenSoftPosResult = r => { let v; try { v = typeof r === 'string' ? JSON.parse(r) : r; } catch { v = {status: 'failed', message: T.no}; } finish?.(v); };
        const send = async (url, body) => {
            for (let i = 0; ; i++) {
                try {
                    const r = await fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json'}, body: JSON.stringify(body)});
                    const d = await r.json().catch(() => ({}));
                    if (!r.ok) { const e = new Error(d.message || r.status); e.final = r.status < 500; throw e; }
                    return d;
                } catch (e) { if (e.final || i >= 4) throw e; await new Promise(ok => setTimeout(ok, 1500)); }
            }
        };
        // نفس قواعد المحاكي في الخادم: هللات .13 رفض، و.99 انتهاء المهلة
        const simulate = p => setTimeout(() => {
            const c = p.minor % 100, n = d => String(Math.floor(Math.random() * 10 ** d)).padStart(d, '0');
            finish?.(c === 13 ? {status: 'declined', response_code: '51', message: 'الرصيد غير كافٍ'} : c === 99 ? {status: 'timeout', message: 'انتهت مهلة انتظار الجهاز'}
                : {status: 'approved', rrn: n(12), auth_code: n(6), card_scheme: 'mada', masked_pan: '446404******' + n(4), response_code: '00', message: 'تمت الموافقة', amount: p.amount});
        }, 2500);
        const closeTap = ms => setTimeout(() => { if (!paying) tap.hidden = true; }, ms);
        async function payState(p) {
            if (!p) { if (paying && !paying.claimed) finish?.(null); return; } // ألغاها الكاشير قبل أن تبدأ
            // ألغاها الكاشير بعد أن بدأت (BUG-5211): التطبيق يوقف القراءة فترد العملية «أُلغيت»
            if (paying?.uuid === p.uuid && p.cancel && !paying.cancel) {
                paying.cancel = true;
                if (p.provider.simulator) finish?.({status: 'cancelled', message: T.cashierCancel});
                else bridge?.postMessage(JSON.stringify({cmd: 'cancel', uuid: p.uuid, provider: p.provider}));
            }
            if (paying?.uuid === p.uuid || settled.has(p.uuid)) return;
            paying = {uuid: p.uuid, claimed: false, np: p.provider.driver === 'nearpay'};
            const refund = p.type === 'refund', words = refund ? T.refund : T.pay, np = p.provider.driver === 'nearpay';
            // نير باي (BUG-5211): تحميل فقط حتى تغطي واجهة القراءة الشاشة، بلا تعليمات مكررة ولا زر إلغاء
            $('tapIcon').hidden = np; $('tapSpin').hidden = !np;
            $('tapLabel').textContent = words[0]; $('tapTitle').textContent = np ? (refund ? T.loadingRefund : T.loading) : words[1];
            $('tapAmount').textContent = money(p.amount); tapSt.textContent = ''; tap.hidden = false;
            let r = null;
            try {
                if (!p.provider.simulator && !bridge) r = {status: 'failed', response_code: 'NO_NFC_APP', message: T.noBridge};
                else {
                    await send(p.claim_url, {nfc: bridge ? (window.LfeenCaps?.reader || 'unknown') : 'none', app: bridge ? 'lfeen' : 'browser'});
                    stageUrl = p.stage_url || null;
                    paying.claimed = true;
                    tapSt.textContent = p.provider.simulator ? T.sim : np ? '' : T.wait;
                    const out = outcome();
                    if (p.provider.simulator) simulate(p);
                    else bridge.postMessage(JSON.stringify({cmd: refund ? 'refund' : 'pay', uuid: p.uuid, refund_of: p.refund_of, amount: p.amount, minor: p.minor, currency: p.currency, reference: p.reference, provider: p.provider}));
                    r = await out;
                }
            } catch (e) { tapSt.textContent = e.message; }
            if (r) {
                // النتيجة هي العنوان، فلا يبقى «جارٍ تجهيز الدفع» ولا التعليمات
                const say = t => { $('tapTitle').textContent = t; tapSt.textContent = ''; };
                $('tapSpin').hidden = true; $('tapIcon').hidden = false; say(T.sending);
                // موافقة لم يسجّلها الخادم (لم تصل، أو وصلت بعد أن أُقفلت العملية بإلغاء الكاشير): نير باي يعكسها على البطاقة خلال دقيقة، فلا يُخصم العميل بلا فاتورة
                const reverse = () => r.status === 'approved' && !refund && p.provider.driver === 'nearpay' && bridge;
                try {
                    const d = await send(p.result_url, r);
                    if (reverse() && d.approved === false) { bridge.postMessage(JSON.stringify({cmd: 'reverse', uuid: p.uuid, provider: p.provider})); say(T.reversed); }
                    else say(r.status === 'approved' ? (refund ? T.refunded : T.ok) : (r.message || T.no));
                } catch (e) {
                    if (reverse()) { bridge.postMessage(JSON.stringify({cmd: 'reverse', uuid: p.uuid, provider: p.provider})); say(T.reversed); }
                    else say(e.message);
                }
            }
            settled.add(p.uuid); paying = null; stageUrl = null; closeTap(r ? 3500 : 0);
        }
        // الإلغاء من الشاشة قبل لمس البطاقة (تطبيق المزوّد إن فُتح يغطي الشاشة وله إلغاؤه)
        $('tapCancel').addEventListener('click', () => finish?.({status: 'cancelled', message: T.cancelled}));

        poll();
        addEventListener('online', poll);

        // الشاشة تبقى مضاءة: القفل يُطلب من جديد كلما أطلقه النظام (إخفاء الصفحة أو توفير الطاقة)
        let lock = null;
        const awake = async () => {
            if (lock || document.hidden || !navigator.wakeLock) return;
            try { lock = await navigator.wakeLock.request('screen'); lock.addEventListener('release', () => { lock = null; awake(); }); } catch { lock = null; }
        };
        awake();
        document.addEventListener('visibilitychange', () => { if (!document.hidden) { awake(); poll(); } });

        // ملء الشاشة: التطبيق المثبّت يفتح بملئها، وفي المتصفح يملؤها أول لمس أو زرها
        const full = $('dFull');
        const installed = matchMedia('(display-mode: fullscreen), (display-mode: standalone)').matches || navigator.standalone;
        const goFull = () => document.documentElement.requestFullscreen?.().catch(() => {});
        const syncFull = () => { full.hidden = installed || !document.fullscreenEnabled || !!document.fullscreenElement; };
        syncFull(); document.addEventListener('fullscreenchange', syncFull);
        full.addEventListener('click', e => { e.stopPropagation(); goFull(); });
        if (!installed) document.addEventListener('click', () => { if (!document.fullscreenElement) goFull(); }, {once: true});

        // مؤشر الفأرة يختفي بعد ثلاث ثوانٍ بلا حركة (شاشة متصلة بحاسب)
        let idle;
        const cursor = () => { document.body.classList.remove('cursor-none'); clearTimeout(idle); idle = setTimeout(() => document.body.classList.add('cursor-none'), 3000); };
        cursor(); addEventListener('mousemove', cursor);
    }
    @if (! $fixedMode)
    window.addEventListener('storage', e => { if (e.key === 'theme') document.documentElement.classList.toggle('dark', e.newValue === 'dark'); });
    @endif
})();
</script>
</body>
</html>
