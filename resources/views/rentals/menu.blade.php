{{-- منيو التأجير الإلكتروني (TAS-3005): المدة ثم المعدات، ثم بيانات العميل والاستلام أو التوصيل وخدمات التجهيز، والطلب يصل إلى نقطة التأجير --}}
@php
    $en = app()->getLocale() === 'en';
    $f = fn ($v) => number_format((float) $v, 2);
    $cats = collect($items)->pluck('cat')->filter()->unique()->values();
    // بلا صورة لأي معدة تظهر البطاقات بلا مساحة الصورة (كبطاقات نقطة البيع)
    $anyImg = collect($items)->contains(fn ($i) => $i['image']);
    $names = collect($items)->pluck('name', 'id');
    $info = collect($items)->keyBy('id')->map(fn ($i) => collect($i)->only(['name', 'cat', 'gallery', 'description', 'specs', 'prices', 'deposit', 'accessories']));
    $both = $s['pickup'] && $s['delivery'];
    $jsT = [
            'items' => __(':n معدة'), 'hours' => __('المدة :d'), 'rent' => __('الإيجار'), 'delivery' => __('التوصيل'), 'setup' => __('خدمات التجهيز'),
            'total' => __('الإجمالي التقديري'), 'deposit' => __('التأمين المسترد'), 'sent' => __('وصل طلبك :n. يتواصل معك الفرع لتأكيده.'),
            'status' => __('طلب :n'), 'err' => __('تعذّر الإرسال. حاول مرة أخرى.'), 'pick' => __('اختر معدة واحدة على الأقل.'), 'day' => __('يوم'), 'hour' => __('ساعة'), 'free' => __('متاح :n'), 'add' => __('أضف إلى الطلب'), 'added' => __('أضف قطعة أخرى · في الطلب :n'), 'deposit_each' => __('تأمين مسترد :amount للقطعة'), 'with' => __('يُستأجر معها عادة'),
        ];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ $brand }} — {{ __('تأجير المعدات') }}</title>
    <meta name="description" content="{{ __('اختر المعدات والمدة، واطلب الاستلام أو التوصيل والتجهيز.') }}">
    <meta property="og:title" content="{{ $brand }} — {{ __('تأجير المعدات') }}">
    @if ($logo)<meta property="og:image" content="{{ $logo }}"><link rel="icon" href="{{ $logo }}">@endif
    <script>if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');</script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @include('partials.surface-theme', ['surface' => 'menu'])
    @if (! empty($branchCss))<style id="branch-brand">{!! $branchCss !!}</style>@endif
</head>
<body class="min-h-dvh bg-slate-50 font-sans text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
    <header class="sticky top-0 z-20 border-b border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
        <div class="mx-auto flex max-w-5xl items-center gap-3 px-4 py-3">
            @if ($logo)
                <img src="{{ $logo }}" alt="" class="size-10 shrink-0 rounded-xl bg-white object-contain p-0.5">
            @else
                <div class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-900 text-lg font-bold text-white dark:bg-white dark:text-slate-900">{{ mb_substr($brand, 0, 1) }}</div>
            @endif
            <div class="min-w-0 flex-1">
                <h1 class="truncate text-lg font-bold leading-6">{{ $brand }}</h1>
                <div class="truncate text-xs text-slate-500">{{ __('تأجير المعدات') }} · {{ __($branch->name) }}</div>
            </div>
            <a href="{{ request()->url() }}?lang={{ $en ? 'ar' : 'en' }}" class="btn btn-ghost !px-3 text-sm font-bold" lang="{{ $en ? 'ar' : 'en' }}">{{ $en ? 'عربي' : 'EN' }}</a>
            <button type="button" class="btn btn-ghost !px-3" onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'" aria-label="{{ __('الوضع الداكن') }}">◐</button>
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 pb-32 pt-4">
        <div id="mTrack" class="mb-4 hidden space-y-2" aria-live="polite"></div>

        {{-- المدة وطريقة الاستلام --}}
        <section class="card mb-4" aria-labelledby="mPeriodT">
            <h2 id="mPeriodT" class="mb-3 font-bold">{{ __('مدة الإيجار') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="mFrom">{{ __('الاستلام') }}</label><input id="mFrom" type="datetime-local" class="input" dir="ltr" value="{{ $from }}" min="{{ $min }}"></div>
                <div><label class="label" for="mTo">{{ __('الإرجاع') }}</label><input id="mTo" type="datetime-local" class="input" dir="ltr" value="{{ $to }}" min="{{ $min }}"></div>
            </div>
            <p id="mSpan" class="mt-2 text-xs text-slate-500" aria-live="polite"></p>
            @if ($both)
                <div class="mt-3 grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800" role="radiogroup" aria-label="{{ __('طريقة الاستلام') }}" id="mWay">
                    <button type="button" role="radio" data-way="pickup" class="rounded-lg px-3 py-2 text-sm font-semibold">{{ __('أستلمها من الفرع') }}</button>
                    <button type="button" role="radio" data-way="delivery" class="rounded-lg px-3 py-2 text-sm font-semibold">{{ __('توصيل إلى موقعي') }}@if ($s['delivery_fee'] > 0) <span class="font-normal text-slate-500">(+{{ $f($s['delivery_fee']) }})</span>@endif</button>
                </div>
            @else
                <p class="mt-3 text-sm text-slate-600 dark:text-slate-400">{{ $s['delivery'] ? __('نوصل المعدات إلى موقعك.') : __('تُستلم المعدات من الفرع.') }}@if ($s['delivery'] && $s['delivery_fee'] > 0) {{ __('رسوم التوصيل :fee.', ['fee' => $f($s['delivery_fee'])]) }}@endif</p>
            @endif
            @if ($s['note'])<p class="mt-3 whitespace-pre-line rounded-xl bg-slate-100 p-3 text-sm dark:bg-slate-800">{{ $s['note'] }}</p>@endif
        </section>

        {{-- المعدات --}}
        <section aria-labelledby="mItemsT">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 id="mItemsT" class="font-bold">{{ __('المعدات') }}</h2>
                <input id="mQ" type="text" inputmode="search" class="input !w-auto min-w-0 flex-1 !rounded-full !py-2 sm:max-w-xs" placeholder="{{ __('ابحث عن معدة') }}" autocomplete="off" aria-label="{{ __('ابحث عن معدة') }}">
            </div>
            @if ($cats->count() > 1)
                <nav class="mb-3 flex gap-2 overflow-x-auto pb-1" aria-label="{{ __('التصنيفات') }}" id="mCats">
                    <button type="button" class="chip chip-on" data-cat="">{{ __('الكل') }}</button>
                    @foreach ($cats as $c)<button type="button" class="chip" data-cat="{{ $c }}">{{ $c }}</button>@endforeach
                </nav>
            @endif
            @if (! $items)
                <x-empty icon="box" :filtered="false">{{ __('لا توجد معدات متاحة للتأجير الآن.') }}</x-empty>
            @endif
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" id="mItems">
                @foreach ($items as $it)
                    {{-- بطاقة المعدة (TAS-3019): الصورة والوصف من بطاقة الصنف، و«التفاصيل» تفتح المعرض والمواصفات، والملحقات تُقترح بعد الإضافة --}}
                    <article class="card flex flex-col overflow-hidden !p-0 ring-slate-900 dark:ring-white" data-item="{{ $it['id'] }}" data-cat="{{ $it['cat'] }}" data-name="{{ mb_strtolower($it['name']) }}">
                        @if ($anyImg)
                            <button type="button" class="relative block aspect-[4/3] w-full overflow-hidden bg-slate-100 dark:bg-slate-800" data-info aria-label="{{ __('تفاصيل :name', ['name' => $it['name']]) }}">
                                @if ($it['image'])
                                    <img src="{{ $it['image'] }}" alt="" loading="lazy" class="size-full object-cover">
                                @else
                                    <span class="grid size-full place-items-center text-slate-300 dark:text-slate-600"><x-icon name="box" class="size-12" /></span>
                                @endif
                                @if (count($it['gallery']) > 1)<span class="absolute bottom-2 start-2 rounded-full bg-black/60 px-2 py-0.5 text-xs text-white tabular-nums">{{ __(':n صور', ['n' => count($it['gallery'])]) }}</span>@endif
                            </button>
                        @endif
                        <div class="flex flex-1 flex-col p-4">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 class="font-bold leading-6">{{ $it['name'] }}</h3>
                                    @if ($it['cat'])<div class="text-xs text-slate-500">{{ $it['cat'] }}</div>@endif
                                </div>
                                <span class="badge shrink-0" data-free>{{ __('متاح :n', ['n' => $it['fleet']]) }}</span>
                            </div>
                            @if ($it['description'])<p class="mt-2 line-clamp-2 text-sm text-slate-600 dark:text-slate-400">{{ $it['description'] }}</p>@endif
                            @if ($it['specs'])
                                <dl class="mt-2 flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-slate-500">
                                    @foreach (array_slice($it['specs'], 0, 3) as [$k, $v])<div><dt class="inline">{{ $k }}:</dt> <dd class="inline font-medium text-slate-700 dark:text-slate-300">{{ $v }}</dd></div>@endforeach
                                </dl>
                            @endif
                            @if ($it['description'] || $it['specs'] || count($it['gallery']) > 1)
                                <button type="button" class="mt-1.5 self-start text-sm font-medium underline underline-offset-4" data-info>{{ __('التفاصيل والمواصفات') }}</button>
                            @endif
                            <dl class="mt-3 flex flex-wrap gap-1.5 text-sm">
                                @foreach ($it['prices'] as $p)
                                    <div class="rounded-lg border border-slate-200 px-2 py-1 dark:border-slate-700"><dt class="inline text-slate-500">{{ $p['label'] }}</dt> <dd class="inline font-semibold tabular-nums">{{ $f($p['price']) }}</dd></div>
                                @endforeach
                            </dl>
                            @if ($it['deposit'] > 0)<p class="mt-2 text-xs text-slate-500">{{ __('تأمين مسترد :amount للقطعة', ['amount' => $f($it['deposit'])]) }}</p>@endif
                            <div class="mt-auto flex items-center justify-between gap-2 pt-3">
                                <span class="text-sm"><span class="text-slate-500">{{ __('للمدة') }}</span> <b class="tabular-nums" data-price>—</b></span>
                                <div class="flex items-center gap-1" data-qtybox>
                                    <button type="button" class="btn btn-ghost !size-9 !p-0 text-lg" data-dec aria-label="{{ __('إنقاص') }}">−</button>
                                    <span class="w-7 text-center font-bold tabular-nums" data-qty>0</span>
                                    <button type="button" class="btn btn-primary !size-9 !p-0 text-lg" data-inc aria-label="{{ __('إضافة') }}">+</button>
                                </div>
                            </div>
                            @if ($it['accessories'])
                                <div class="mt-3 hidden rounded-xl bg-slate-50 p-2.5 dark:bg-slate-800/60" data-acc>
                                    <div class="mb-1.5 text-xs font-medium text-slate-500">{{ __('يُستأجر معها عادة') }}</div>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($it['accessories'] as $aid)<button type="button" class="chip" data-add="{{ $aid }}">+ {{ $names[$aid] }}</button>@endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        <footer class="mt-8 space-y-1 text-center text-sm text-slate-500">
            @if ($address)<div>{{ $address }}@if ($map) · <a href="{{ $map }}" target="_blank" rel="noopener" class="underline">{{ __('الموقع على الخريطة') }}</a>@endif</div>@endif
            @if ($phone)<div><a href="tel:{{ $phone }}" dir="ltr" class="underline">{{ $phone }}</a></div>@endif
            <x-made-with-lfeen :est="$est" :cta="false" />
        </footer>
    </main>

    {{-- شريط الطلب --}}
    <div id="mBar" class="fixed inset-x-3 bottom-3 z-30 mx-auto hidden max-w-5xl items-center gap-3 rounded-2xl bg-slate-900 p-2 ps-4 text-white shadow-lg dark:bg-white dark:text-slate-900">
        <span class="min-w-0 flex-1 text-sm"><span id="mBarCount"></span><b class="block text-lg tabular-nums"><span id="mBarTotal">0.00</span> <x-sar class="text-[0.8em]" /></b></span>
        <button type="button" class="btn bg-white !px-5 !py-3 font-bold text-slate-900 dark:bg-slate-900 dark:text-white" onclick="RM.checkout()">{{ __('متابعة الطلب') }}</button>
    </div>

    {{-- إتمام الطلب --}}
    <dialog id="mDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mDlgT">
        <form id="mForm" class="max-h-[90dvh] space-y-4 overflow-y-auto p-5" novalidate>
            <div class="flex items-center justify-between"><h3 id="mDlgT" class="text-lg font-bold">{{ __('إتمام الطلب') }}</h3><button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <ul id="mSum" class="divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-700 dark:border-slate-700"></ul>

            <fieldset class="space-y-3">
                <legend class="mb-2 text-sm font-bold">{{ __('بياناتك') }}</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="mName">{{ __('الاسم') }}</label><input id="mName" class="input" maxlength="120" autocomplete="name" required></div>
                    <div><label class="label" for="mPhone">{{ __('الجوال') }}</label><input id="mPhone" class="input" dir="ltr" inputmode="tel" maxlength="16" autocomplete="tel" placeholder="05xxxxxxxx" required></div>
                </div>
                <div id="mAddrRow" class="hidden"><label class="label" for="mAddr">{{ __('موقع التوصيل') }}</label><input id="mAddr" class="input" maxlength="500" autocomplete="street-address" placeholder="{{ __('الحي، الشارع، أقرب معلم') }}" required></div>
            </fieldset>

            @if ($services)
                <fieldset>
                    <legend class="mb-2 text-sm font-bold">{{ __('خدمات التجهيز') }}</legend>
                    <div class="grid gap-2">
                        @foreach ($services as $x)
                            <label class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700"><input type="checkbox" name="svc" value="{{ $x['key'] }}" data-price="{{ $x['price'] }}">
                                <span class="flex-1">{{ $x['name'] }}</span><span class="tabular-nums text-slate-500">{{ $x['price'] > 0 ? '+'.$f($x['price']) : __('مجانًا') }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
            @endif

            @if ($identity)
                <fieldset>
                    <legend class="mb-1 text-sm font-bold">{{ __('بيانات الهوية للعقد') }}</legend>
                    <p class="mb-2 text-xs text-slate-500">{{ __('تُستخدم في عقد الإيجار فقط.') }}</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($identity as $fd)
                            <div>
                                <label class="label" for="mId-{{ $fd['key'] }}">{{ $fd['label'] }}</label>
                                @if ($fd['type'] === 'select')
                                    <select id="mId-{{ $fd['key'] }}" data-id="{{ $fd['key'] }}" class="input" @required($fd['required'])><option value="">—</option>@foreach ($fd['options'] as $i => $o)<option value="{{ $fd['values'][$i] }}">{{ $o }}</option>@endforeach</select>
                                @else
                                    <input id="mId-{{ $fd['key'] }}" data-id="{{ $fd['key'] }}" class="input" type="{{ $fd['type'] === 'date' ? 'date' : 'text' }}" @if ($fd['type'] === 'number') inputmode="numeric" dir="ltr" @endif @if ($fd['type'] === 'date') dir="ltr" @endif maxlength="150" @required($fd['required'])>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </fieldset>
            @endif

            <div><label class="label" for="mNotes">{{ __('ملاحظات') }}</label><textarea id="mNotes" class="input" rows="2" maxlength="500" placeholder="{{ __('مثال: موعد التركيب، أو تفاصيل الموقع') }}"></textarea></div>

            <div class="space-y-1 rounded-xl bg-slate-100 p-3 text-sm dark:bg-slate-800" id="mTotals"></div>
            <p class="text-xs text-slate-500">{{ __('السعر تقديري شامل الخدمات، والضريبة والتأمين المسترد يُحسبان في العقد. يتواصل معك الفرع لتأكيد الطلب.') }}</p>
            <div id="mErr" class="hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300" role="alert"></div>
            <button id="mSend" class="btn btn-primary w-full py-3 text-base">{{ __('إرسال الطلب') }}</button>
        </form>
    </dialog>

    {{-- تفاصيل المعدة (TAS-3019): معرض الصور بالسحب، والوصف، وجدول المواصفات، والأسعار، والملحقات المقترحة --}}
    <dialog id="mInfo" class="m-auto w-full max-w-lg overflow-hidden rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mInfoT">
        <div class="flex max-h-[90dvh] flex-col">
            <div class="relative">
                <div id="mInfoGal" class="flex snap-x snap-mandatory overflow-x-auto bg-slate-100 [scrollbar-width:none] dark:bg-slate-800"></div>
                <div id="mInfoDots" class="pointer-events-none absolute inset-x-0 bottom-2 flex justify-center gap-1.5"></div>
                <button type="button" class="absolute top-2 end-2 grid size-9 place-items-center rounded-full bg-white/90 text-slate-700 shadow hover:bg-white dark:bg-slate-900/90 dark:text-slate-200" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <div class="space-y-4 overflow-y-auto p-5">
                <div class="pe-10"><h3 id="mInfoT" class="text-lg font-bold leading-7"></h3><div id="mInfoCat" class="text-xs text-slate-500"></div></div>
                <p id="mInfoDesc" class="whitespace-pre-line text-sm leading-6 text-slate-700 dark:text-slate-300"></p>
                <section id="mInfoSpecsBox"><h4 class="mb-1.5 text-sm font-bold">{{ __('المواصفات') }}</h4><dl id="mInfoSpecs" class="divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-700 dark:border-slate-700"></dl></section>
                <section><h4 class="mb-1.5 text-sm font-bold">{{ __('الأسعار') }}</h4><dl id="mInfoPrices" class="flex flex-wrap gap-1.5 text-sm"></dl><p id="mInfoDep" class="mt-2 text-xs text-slate-500"></p></section>
                <section id="mInfoAccBox"><h4 class="mb-1.5 text-sm font-bold">{{ __('يُستأجر معها عادة') }}</h4><div id="mInfoAcc" class="flex flex-wrap gap-1.5"></div></section>
            </div>
            <div class="border-t border-slate-200 p-4 dark:border-slate-700"><button type="button" id="mInfoAdd" class="btn btn-primary w-full py-3 text-base"></button></div>
        </div>
    </dialog>

    <script>
    window.RM = (() => {
        const $ = (id) => document.getElementById(id);
        const T = @json($jsT);
        const base = @json(route('rental.menu', $token, false));
        const csrf = document.querySelector('meta[name=csrf-token]').content;
        const fmt = (n) => (+n || 0).toFixed(2);
        const INFO = @json($info);
        const NAMES = @json($names);
        const cart = {};
        let way = @json($s['delivery'] && ! $s['pickup'] ? 'delivery' : 'pickup'), last = null, timer = null;

        const body = (extra = {}) => ({starts_at: $('mFrom').value, ends_at: $('mTo').value, fulfilment: way,
            items: Object.entries(cart).filter(([, q]) => q > 0).map(([id, q]) => ({item_id: +id, quantity: q})),
            services: [...document.querySelectorAll('input[name=svc]:checked')].map((c) => c.value), ...extra});
        const post = (url, data) => fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(data)});

        function span() {
            const h = Math.ceil((new Date($('mTo').value) - new Date($('mFrom').value)) / 36e5);
            $('mSpan').textContent = h > 0 ? T.hours.replace(':d', h >= 24 ? (Math.floor(h / 24) + ' ' + T.day + (h % 24 ? ' + ' + (h % 24) + ' ' + T.hour : '')) : h + ' ' + T.hour) : '';
        }
        async function quote() {
            span();
            // سعر كل معدة للمدة (قطعة واحدة) ثم السلة
            const all = [...document.querySelectorAll('[data-item]')].map((a) => ({item_id: +a.dataset.item, quantity: Math.max(1, cart[a.dataset.item] || 1)}));
            if (!all.length) return;
            const r = await post(base + '/quote', body({items: all}));
            const j = await r.json().catch(() => ({}));
            if (!r.ok) { document.querySelectorAll('[data-price]').forEach((e) => e.textContent = '—'); $('mSpan').textContent = j.error || j.message || ''; last = null; bar(); return; }
            j.lines.forEach((l) => {
                const a = document.querySelector(`[data-item="${l.item_id}"]`); if (!a) return;
                a.querySelector('[data-price]').textContent = fmt(l.unit_rent);
                a.querySelector('[data-price]').title = l.breakdown;
                const fb = a.querySelector('[data-free]'); fb.textContent = T.free.replace(':n', l.free);
                fb.classList.toggle('badge-bad', l.free < 1);
                a.querySelector('[data-inc]').disabled = (cart[l.item_id] || 0) >= l.free;
            });
            last = j; bar();
        }
        const requote = () => { clearTimeout(timer); timer = setTimeout(quote, 250); };
        function picked() { return last ? last.lines.filter((l) => (cart[l.item_id] || 0) > 0).map((l) => ({...l, quantity: cart[l.item_id], amount: +(l.unit_rent * cart[l.item_id]).toFixed(2)})) : []; }
        function sums() {
            const lines = picked();
            const rent = lines.reduce((s, l) => s + l.amount, 0);
            const del = way === 'delivery' ? @json((float) $s['delivery_fee']) : 0;
            const setup = [...document.querySelectorAll('input[name=svc]:checked')].reduce((s, c) => s + (+c.dataset.price || 0), 0);
            const dep = lines.reduce((s, l) => s + (l.deposit / Math.max(1, l.quantity || 1)) * cart[l.item_id], 0);
            return {lines, rent, del, setup, dep, total: rent + del + setup};
        }
        function bar() {
            const n = Object.values(cart).reduce((s, q) => s + q, 0);
            $('mBar').classList.toggle('hidden', !n); $('mBar').classList.toggle('flex', !!n);
            $('mBarCount').textContent = T.items.replace(':n', n);
            $('mBarTotal').textContent = fmt(sums().total);
            document.querySelectorAll('[data-item]').forEach((a) => {
                const q = cart[a.dataset.item] || 0;
                a.querySelector('[data-qty]').textContent = q; a.classList.toggle('ring-2', q > 0);
                a.querySelector('[data-acc]')?.classList.toggle('hidden', !q);
                a.querySelectorAll('[data-add]').forEach((c) => c.classList.toggle('chip-on', (cart[c.dataset.add] || 0) > 0));
            });
            if ($('mDlg').open) summary();
        }
        function summary() {
            const s = sums();
            $('mSum').innerHTML = s.lines.map((l) => `<li class="flex justify-between gap-2 px-3 py-2"><span>${l.quantity} × ${esc(l.name)}<span class="block text-xs text-slate-500">${esc(l.breakdown)}</span></span><span class="tabular-nums">${fmt(l.amount)}</span></li>`).join('');
            const row = (k, v, b) => `<div class="flex justify-between ${b ? 'text-base font-bold' : ''}"><span>${k}</span><span class="tabular-nums">${fmt(v)}</span></div>`;
            $('mTotals').innerHTML = row(T.rent, s.rent) + (s.del ? row(T.delivery, s.del) : '') + (s.setup ? row(T.setup, s.setup) : '') + row(T.total, s.total, true) + (s.dep ? `<div class="flex justify-between text-xs text-slate-500"><span>${T.deposit}</span><span class="tabular-nums">${fmt(s.dep)}</span></div>` : '');
            $('mAddrRow').classList.toggle('hidden', way !== 'delivery');
        }
        const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
        function setWay(w) {
            way = w;
            document.querySelectorAll('#mWay [data-way]').forEach((b) => { const on = b.dataset.way === w; b.setAttribute('aria-checked', on); b.classList.toggle('bg-white', on); b.classList.toggle('shadow', on); b.classList.toggle('dark:bg-slate-900', on); });
            bar();
        }
        function checkout() {
            if (!picked().length) { alert(T.pick); return; }
            const saved = JSON.parse(localStorage.getItem('rentMe') || '{}');
            if (!$('mName').value) $('mName').value = saved.name || '';
            if (!$('mPhone').value) $('mPhone').value = saved.phone || '';
            $('mErr').classList.add('hidden'); summary(); $('mDlg').showModal();
        }
        async function send(e) {
            e.preventDefault();
            const identity = {}; document.querySelectorAll('[data-id]').forEach((i) => identity[i.dataset.id] = i.value);
            $('mSend').disabled = true;
            const r = await post(base, body({name: $('mName').value, phone: $('mPhone').value, address: $('mAddr').value, notes: $('mNotes').value, identity}));
            const j = await r.json().catch(() => ({}));
            $('mSend').disabled = false;
            if (!r.ok) { $('mErr').textContent = j.errors ? Object.values(j.errors).flat().join(' ') : (j.message || T.err); $('mErr').classList.remove('hidden'); return; }
            localStorage.setItem('rentMe', JSON.stringify({name: $('mName').value, phone: $('mPhone').value}));
            const ids = [j.id, ...JSON.parse(localStorage.getItem('rentReq:' + base) || '[]')].slice(0, 5);
            localStorage.setItem('rentReq:' + base, JSON.stringify(ids));
            Object.keys(cart).forEach((k) => delete cart[k]);
            $('mDlg').close(); bar(); track(); quote();
            window.scrollTo({top: 0, behavior: 'smooth'});
        }
        async function track() {
            const ids = JSON.parse(localStorage.getItem('rentReq:' + base) || '[]');
            if (!ids.length) return;
            const j = await fetch(base + '/status?ids=' + ids.join(','), {headers: {Accept: 'application/json'}}).then((r) => r.json()).catch(() => null);
            if (!j) return;
            $('mTrack').innerHTML = j.requests.filter((x) => x.status !== 'done' || ids[0] === x.id).map((x) => `<div class="card flex items-center justify-between gap-3 !p-3 text-sm"><span><b dir="ltr">${T.status.replace(':n', x.id)}</b><span class="block text-xs text-slate-500" dir="ltr">${x.from} · ${fmt(x.total)}</span></span><span class="badge ${x.status === 'rejected' ? 'badge-bad' : (x.status === 'pending' ? '' : 'badge-good')}">${esc(x.label)}</span></div>`).join('');
            $('mTrack').classList.toggle('hidden', !$('mTrack').innerHTML);
        }

        // إضافة قطعة: من البطاقة أو من الملحقات المقترحة أو من نافذة التفاصيل، في حدود المتاح للمدة
        function addOne(id) {
            const inc = document.querySelector(`[data-item="${id}"] [data-inc]`);
            if (!inc || inc.disabled) return false;
            cart[id] = (cart[id] || 0) + 1; bar(); requote(); return true;
        }
        function info(id) {
            const it = INFO[id]; if (!it) return;
            $('mInfoT').textContent = it.name; $('mInfoCat').textContent = it.cat || '';
            $('mInfoGal').innerHTML = it.gallery.map((u) => `<img src="${esc(u)}" alt="" loading="lazy" class="aspect-[4/3] w-full shrink-0 snap-center object-cover">`).join('');
            $('mInfoGal').hidden = !it.gallery.length; $('mInfoGal').scrollLeft = 0;
            $('mInfoDots').innerHTML = it.gallery.length > 1 ? it.gallery.map((_, i) => `<span class="size-1.5 rounded-full ${i ? 'bg-white/50' : 'bg-white'}"></span>`).join('') : '';
            $('mInfoDesc').textContent = it.description || ''; $('mInfoDesc').hidden = !it.description;
            $('mInfoSpecs').innerHTML = it.specs.map(([k, v]) => `<div class="flex justify-between gap-4 px-3 py-2"><dt class="text-slate-500">${esc(k)}</dt><dd class="text-end font-medium">${esc(v)}</dd></div>`).join('');
            $('mInfoSpecsBox').hidden = !it.specs.length;
            $('mInfoPrices').innerHTML = it.prices.map((p) => `<div class="rounded-lg border border-slate-200 px-2 py-1 dark:border-slate-700"><dt class="inline text-slate-500">${esc(p.label)}</dt> <dd class="inline font-semibold tabular-nums">${fmt(p.price)}</dd></div>`).join('');
            $('mInfoDep').textContent = it.deposit > 0 ? T.deposit_each.replace(':amount', fmt(it.deposit)) : '';
            $('mInfoAcc').innerHTML = it.accessories.map((a) => `<button type="button" class="chip ${cart[a] ? 'chip-on' : ''}" data-add="${a}">+ ${esc(NAMES[a])}</button>`).join('');
            $('mInfoAccBox').hidden = !it.accessories.length;
            const sync = () => { $('mInfoAdd').textContent = cart[id] ? T.added.replace(':n', cart[id]) : T.add; };
            sync();
            $('mInfoAdd').onclick = () => { addOne(id); sync(); };
            $('mInfo').showModal();
        }
        $('mInfoGal').addEventListener('scroll', () => {
            const g = $('mInfoGal'), i = Math.round(Math.abs(g.scrollLeft) / Math.max(1, g.clientWidth));
            [...$('mInfoDots').children].forEach((d, k) => d.className = `size-1.5 rounded-full ${k === i ? 'bg-white' : 'bg-white/50'}`);
        }, {passive: true});
        document.addEventListener('click', (e) => {
            const b = e.target.closest('[data-add]');
            if (b && addOne(b.dataset.add)) b.classList.add('chip-on');
        });
        document.querySelectorAll('[data-item]').forEach((a) => {
            const id = a.dataset.item;
            a.querySelectorAll('[data-info]').forEach((b) => b.onclick = () => info(id));
            a.querySelector('[data-inc]').onclick = () => addOne(id);
            a.querySelector('[data-dec]').onclick = () => { cart[id] = Math.max(0, (cart[id] || 0) - 1); bar(); requote(); };
        });
        document.querySelectorAll('#mCats [data-cat]').forEach((b) => b.onclick = () => {
            document.querySelectorAll('#mCats [data-cat]').forEach((x) => x.classList.toggle('chip-on', x === b));
            document.querySelectorAll('[data-item]').forEach((a) => a.hidden = b.dataset.cat !== '' && a.dataset.cat !== b.dataset.cat);
        });
        $('mQ').addEventListener('input', () => { const q = $('mQ').value.trim().toLowerCase(); document.querySelectorAll('[data-item]').forEach((a) => a.hidden = q && !a.dataset.name.includes(q)); });
        document.querySelectorAll('#mWay [data-way]').forEach((b) => b.onclick = () => setWay(b.dataset.way));
        ['mFrom', 'mTo'].forEach((i) => $(i).addEventListener('change', requote));
        document.querySelectorAll('input[name=svc]').forEach((c) => c.addEventListener('change', bar));
        $('mForm').addEventListener('submit', send);
        setWay(way); quote(); track();
        return {checkout};
    })();
    </script>
</body>
</html>
