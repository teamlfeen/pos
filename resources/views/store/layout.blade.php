@php
    $logo = $est->logoUrl();
    $home = $store->url();
    $r = fn ($name, $params = []) => \App\Support\StoreDomain::route('store.'.$name, [$store->slug, ...$params]);
    $lang = app()->getLocale();
    $other = $lang === 'ar' ? 'en' : 'ar';
    $switch = request()->fullUrlWithQuery(['lang' => $other]);
    $cur ??= \App\Support\Currency::symbol($est->currency);
    $curCode = \App\Support\Currency::code($est->currency);
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $store->title())</title>
    <meta name="description" content="@yield('description', $store->tagline ?: ($store->delivery ? __('اطلب من :store واستلم من الفرع أو بالتوصيل', ['store' => $store->title()]) : __('اطلب من :store واستلم من الفرع', ['store' => $store->title()])))">
    <link rel="alternate" hreflang="{{ $other }}" href="{{ $switch }}">
    @hasSection('og')
        @yield('og')
    @else
        <meta property="og:type" content="website">
        <meta property="og:title" content="{{ $store->title() }}">
        <meta property="og:url" content="{{ $home }}">
        <meta property="og:locale" content="{{ $lang === 'ar' ? 'ar_SA' : 'en_US' }}">
        @if ($logo)<meta property="og:image" content="{{ $logo }}">@endif
    @endif
    @if ($logo)<link rel="icon" href="{{ $est->tabIconUrl('light') }}">@endif
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    <script>window.I18N = {{ Js::from(\App\Support\JsLang::current()) }}; window.__ ??= (s) => (window.I18N && window.I18N[s]) || s; window.LANG = @json($lang); window.CUR = @json($cur);</script>
    @include('partials.surface-theme', ['surface' => 'store'])
</head>
<body class="flex min-h-screen flex-col bg-slate-50 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    @yield('announcement')
    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
        <div class="mx-auto flex max-w-none items-center gap-3 px-4 lg:px-8 2xl:px-12 py-3">
            <a href="{{ $home }}" class="flex min-w-0 items-center gap-2.5" data-store-home>
                @if ($logo)<img src="{{ $logo }}" alt="{{ $store->title() }}" class="h-11 w-auto max-w-32 shrink-0 object-contain">@endif
                <span class="min-w-0 truncate text-lg font-extrabold tracking-tight sm:text-xl" data-store-title>{{ $store->title() }}</span>
            </a>
            <form action="{{ $r('products') }}" method="get" class="mx-auto hidden w-full max-w-md md:block" role="search">
                <label class="relative block">
                    <span class="sr-only">{{ __('بحث') }}</span>
                    <input name="q" value="{{ request('q') }}" class="input !rounded-full !ps-10" placeholder="{{ __('ابحث عن منتج…') }}" autocomplete="off">
                    <svg class="pointer-events-none absolute start-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                </label>
            </form>
            <div class="ms-auto flex items-center gap-1 md:ms-0">
                <a href="{{ $r('products') }}" class="icon-btn md:hidden" aria-label="{{ __('بحث') }}"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg></a>
                <button type="button" class="icon-btn" onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'" aria-label="{{ __('الوضع الداكن') }}"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg></button>
                {{-- اللغة والعملة (TAS-2760): الزر يحفظ الاختيار في الجلسة ويعود إلى الصفحة نفسها --}}
                <a href="{{ $switch }}" hreflang="{{ $other }}" lang="{{ $other }}" class="icon-btn gap-1 text-sm font-semibold" data-lang-switch title="{{ $other === 'en' ? 'English' : 'العربية' }}"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg><span class="hidden sm:inline">{{ $other === 'en' ? 'English' : 'العربية' }}</span><span class="sm:hidden">{{ $other === 'en' ? 'EN' : 'ع' }}</span></a>
                <span class="hidden h-8 items-center gap-1 rounded-full border border-slate-200 px-2.5 text-xs font-semibold text-slate-600 sm:inline-flex dark:border-slate-700 dark:text-slate-300" data-currency title="{{ \App\Support\Currency::name($curCode) }}"><span class="text-sm">{{ $cur }}</span><span dir="ltr">{{ $curCode }}</span></span>
                @if ($customer)
                    {{-- قائمة الحساب: الاسم والجوال، وطلباتي، وبياناتي، والخروج --}}
                    <details class="relative" data-account>
                        <summary class="icon-btn cursor-pointer list-none gap-1.5 [&::-webkit-details-marker]:hidden" aria-label="{{ __('حسابي') }}">
                            <span class="grid h-7 w-7 place-items-center rounded-full bg-slate-900 text-xs font-bold text-white dark:bg-white dark:text-slate-900">{{ mb_substr(trim($customer->name), 0, 1) }}</span>
                            <span class="hidden max-w-28 truncate text-sm font-medium sm:inline">{{ \Illuminate\Support\Str::of($customer->name)->trim()->explode(' ')->first() }}</span>
                            <svg class="hidden h-4 w-4 text-slate-400 sm:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                        </summary>
                        <div class="absolute end-0 top-full z-40 mt-2 w-64 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl dark:border-slate-800 dark:bg-slate-900">
                            <div class="border-b border-slate-100 p-4 dark:border-slate-800">
                                <div class="truncate font-bold">{{ $customer->name }}</div>
                                <div class="mt-0.5 text-sm text-slate-500"><span dir="ltr">{{ $customer->phone }}</span></div>
                            </div>
                            <nav class="p-1.5 text-sm">
                                <a href="{{ $r('orders') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800"><svg class="h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>{{ __('طلباتي') }}</a>
                                <a href="{{ $r('orders') }}#profile" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800"><svg class="h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>{{ __('بياناتي') }}</a>
                                <form method="post" action="{{ $r('logout') }}" class="mt-1 border-t border-slate-100 pt-1 dark:border-slate-800">@csrf
                                    <button class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start text-red-600 hover:bg-slate-100 dark:text-red-400 dark:hover:bg-slate-800"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 3h3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-3M10 17l-5-5 5-5M5 12h11"/></svg>{{ __('تسجيل الخروج') }}</button>
                                </form>
                            </nav>
                        </div>
                    </details>
                @elseif ($loginOn)
                    <a href="{{ $r('login') }}" class="icon-btn gap-1.5" data-account aria-label="{{ __('تسجيل الدخول') }}">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>
                        <span class="hidden text-sm font-medium lg:inline">{{ __('دخول') }}</span>
                    </a>
                @endif
                <a href="{{ $r('cart') }}" class="icon-btn relative" aria-label="{{ __('السلة') }}" data-cart-link>
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
                    <span data-cart-count class="absolute -top-0.5 -end-0.5 hidden min-w-5 rounded-full bg-brand-600 px-1 text-center text-[11px] font-bold leading-5 text-on-brand tabular-nums">0</span>
                </a>
            </div>
        </div>
        @if (count($cats))
        <nav class="border-t border-slate-100 dark:border-slate-800" aria-label="{{ __('التصنيفات') }}">
            <div class="mx-auto flex max-w-none gap-1 overflow-x-auto px-4 lg:px-8 2xl:px-12 py-1.5 text-sm [scrollbar-width:none]">
                <a href="{{ $r('products') }}" class="shrink-0 rounded-full px-3 py-1.5 font-medium hover:bg-slate-100 dark:hover:bg-slate-800 {{ request()->routeIs('store.products') && ! request('c') ? 'bg-slate-100 dark:bg-slate-800' : '' }}">{{ __('كل المنتجات') }}</a>
                @foreach ($cats as $c)
                    <a href="{{ $r('products', ['c' => $c['cat']]) }}" class="shrink-0 rounded-full px-3 py-1.5 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 {{ request('c') === $c['cat'] && $c['cat'] !== '' ? 'bg-slate-100 font-medium text-slate-900 dark:bg-slate-800 dark:text-white' : '' }}">{{ $c['name'] }}</a>
                @endforeach
            </div>
        </nav>
        @endif
    </header>

    @if (session('status'))<div class="mx-auto mt-4 w-full max-w-none px-4 lg:px-8 2xl:px-12"><div class="rounded-xl border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900">{{ session('status') }}</div></div>@endif

    <main class="mx-auto w-full max-w-none flex-1 px-4 lg:px-8 2xl:px-12 py-6">
        @yield('content')
    </main>

    <footer class="mt-10 border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900" data-store-footer>
        <div class="mx-auto grid max-w-none gap-8 px-4 lg:px-8 2xl:px-12 py-10 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <div class="text-base font-bold">{{ $store->title() }}</div>
                <p class="mt-2 leading-6 text-slate-500">{{ $store->tagline ?: ($store->delivery ? __('تسوّق بسهولة واستلم طلبك من الفرع أو بالتوصيل.') : __('تسوّق بسهولة واستلم طلبك من الفرع.')) }}</p>
                @if ($store->pickup)<div class="mt-3 flex flex-wrap gap-4">@include('partials.branch-location', ['url' => $store->branch->directionsUrl(), 'title' => $store->title().' — '.$store->branch->name, 'class' => 'inline-flex items-center gap-1 font-medium underline-offset-4 hover:underline'])</div>@endif
            </div>
            <div>
                <div class="font-bold">{{ __('تسوّق') }}</div>
                <ul class="mt-2 space-y-1.5 text-slate-600 dark:text-slate-300">
                    <li><a class="hover:underline" href="{{ $home }}">{{ __('الرئيسية') }}</a></li>
                    <li><a class="hover:underline" href="{{ $r('products') }}">{{ __('كل المنتجات') }}</a></li>
                    <li><a class="hover:underline" href="{{ $r('cart') }}">{{ __('السلة') }}</a></li>
                    @if ($loginOn || $customer)<li><a class="hover:underline" href="{{ $r('orders') }}">{{ __('طلباتي') }}</a></li>@endif
                </ul>
            </div>
            <div>
                <div class="font-bold">{{ __('السياسات') }}</div>
                <ul class="mt-2 space-y-1.5 text-slate-600 dark:text-slate-300">
                    @if (\App\Support\SalesPolicy::for($est)['store']['show'])<li><a class="hover:underline" href="{{ $r('policies') }}" data-store-policies>{{ __('سياسات المتجر') }}</a></li>@endif
                    <li><a class="hover:underline" href="{{ route('privacy') }}">{{ __('سياسة الخصوصية') }}</a></li>
                    <li><a class="hover:underline" href="{{ route('terms') }}">{{ __('الشروط والأحكام') }}</a></li>
                    <li>{{ __('الإلغاء قبل بدء التجهيز من صفحة تتبع الطلب') }}</li>
                </ul>
            </div>
            <div>
                <div class="font-bold">{{ __('الدفع والتواصل') }}</div>
                <div class="mt-2 flex flex-wrap gap-1.5" data-payment-methods>
                    <span class="rounded-md border border-slate-300 px-2 py-1 text-xs dark:border-slate-700">{{ __('الدفع عند الاستلام') }}</span>
                    <span class="rounded-md border border-slate-300 px-2 py-1 text-xs dark:border-slate-700">{{ __('نقدًا') }}</span>
                    <span class="rounded-md border border-slate-300 px-2 py-1 text-xs dark:border-slate-700">{{ __('مدى والبطاقات') }}</span>
                </div>
                @if ($store->phone)<div class="mt-3 text-slate-600 dark:text-slate-300">{{ __('جوال:') }} <a href="tel:{{ $store->phone }}" class="underline" dir="ltr">{{ $store->phone }}</a> · <a href="https://wa.me/966{{ substr($store->phone, 1) }}" class="underline" target="_blank" rel="noopener">{{ __('واتساب') }}</a></div>@endif
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2 border-t border-slate-100 px-4 lg:px-8 2xl:px-12 py-4 text-center text-xs text-slate-500 dark:border-slate-800">
            <span>© {{ now()->year }} {{ $store->title() }}@if ($est->vat_number) · {{ __('الرقم الضريبي') }} <span dir="ltr">{{ $est->vat_number }}</span>@endif</span>
            <span class="inline-flex items-center gap-3"><a href="{{ $switch }}" hreflang="{{ $other }}" lang="{{ $other }}" class="font-medium underline-offset-4 hover:underline" data-lang-switch>{{ $other === 'en' ? 'English' : 'العربية' }}</a><span data-currency>{{ __('العملة:') }} {{ \App\Support\Currency::name($curCode) }} <span class="text-sm">{{ $cur }}</span></span></span>
        </div>
    </footer>

    @if ($store->pickup)
        <dialog id="pickupDlg" aria-labelledby="pickupTitle" class="m-auto w-[min(30rem,calc(100%-2rem))] rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div><h2 id="pickupTitle" class="text-lg font-bold">{{ __('اختر فرع الاستلام') }}</h2><p data-pk-hint class="text-xs text-slate-500"></p></div>
                <button type="button" class="icon-btn text-xl" data-pk-close aria-label="{{ __('إغلاق') }}">×</button>
            </div>
            <ul data-pk-list class="max-h-[65vh] space-y-2 overflow-y-auto p-4"></ul>
        </dialog>
    @endif

    <div id="storeToast" role="status" aria-live="polite" class="pointer-events-none fixed inset-x-0 bottom-4 z-50 hidden justify-center px-4">
        <div class="pointer-events-auto flex items-center gap-3 rounded-xl bg-slate-900 px-4 lg:px-8 2xl:px-12 py-3 text-sm text-white shadow-2xl dark:bg-white dark:text-slate-900"><span data-text></span><a href="{{ $r('cart') }}" class="font-bold underline">{{ __('عرض السلة') }}</a></div>
    </div>

    <style>
        .icon-btn { display: inline-flex; align-items: center; justify-content: center; min-width: 2.5rem; height: 2.5rem; padding: 0 .5rem; border-radius: .75rem; }
        .icon-btn:hover { background: rgb(241 245 249); }
        .dark .icon-btn:hover { background: rgb(30 41 59); }
    </style>
    <script>
        // قائمة الحساب تُغلق بالنقر خارجها أو بـ Esc
        document.addEventListener('click', e => document.querySelectorAll('details[data-account][open]').forEach(d => d.contains(e.target) || d.removeAttribute('open')));
        document.addEventListener('keydown', e => e.key === 'Escape' && document.querySelectorAll('details[data-account][open]').forEach(d => d.removeAttribute('open')));
    // السلة على جهاز العميل: {رقم الصنف: الكمية}، والأسعار تُحسب على الخادم عند العرض والطلب
    window.Cart = (() => {
        const KEY = 'store.cart.' + @json($store->slug);
        const read = () => { try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch { return {}; } };
        const write = c => { localStorage.setItem(KEY, JSON.stringify(c)); badge(); };
        const count = () => Object.values(read()).reduce((s, q) => s + (+q || 0), 0);
        function badge() {
            const n = count();
            document.querySelectorAll('[data-cart-count]').forEach(b => { b.textContent = n; b.classList.toggle('hidden', !n); });
        }
        function add(id, qty = 1, stock = null) {
            const c = read(), next = (c[id] || 0) + qty;
            if (stock !== null && next > stock) { toast(stock > 0 ? __('المتوفر :n فقط').replace(':n', stock) : __('نفدت الكمية')); return false; }
            c[id] = next; write(c); toast(__('أُضيف إلى السلة')); return true;
        }
        function set(id, qty) { const c = read(); if (qty > 0) c[id] = qty; else delete c[id]; write(c); }
        let t = null;
        function toast(text) {
            const el = document.getElementById('storeToast');
            el.querySelector('[data-text]').textContent = text; el.classList.remove('hidden'); el.classList.add('flex');
            clearTimeout(t); t = setTimeout(() => { el.classList.add('hidden'); el.classList.remove('flex'); }, 2600);
        }
        document.addEventListener('click', e => {
            const b = e.target.closest('[data-add]');
            if (b) { e.preventDefault(); add(+b.dataset.add, 1, b.dataset.stock === '' || b.dataset.stock === undefined ? null : +b.dataset.stock); }
        });
        badge();
        return {read, write, add, set, count, badge, clear: () => { localStorage.removeItem(KEY); badge(); }, toast};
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
        // brief: سطر الصفحة («متوفر»)، وبدونه النافذة (مع الكمية المتاحة)
        function status(b, need, brief = false) {
            const ids = Object.keys(need), miss = short(b, need), one = ids.length === 1 && b.qty[ids[0]] !== undefined ? +b.qty[ids[0]] : null;
            if (!miss.length) return {ok: true, tone: GOOD, text: one !== null && !brief ? __('متوفر · :n').replace(':n', num(one)) : ids.length > 1 && !brief ? __('يغطي السلة كلها') : __('متوفر')};
            if (one !== null) return {ok: false, tone: one > 0 ? WARN : 'text-slate-400', text: one > 0 ? __('المتوفر :n فقط').replace(':n', num(one)) : __('غير متوفر')};
            return {ok: false, tone: WARN, text: __('ينقصه :items').replace(':items', items(miss.length))};
        }
        const current = list => list.find(b => b.id === +localStorage.getItem(KEY)) || list.find(b => b.store) || list[0] || null;
        function open(list, need, hint, pick) {
            const d = dlg(), cur = current(list);
            const rows = list.map(b => ({b, s: status(b, need)})).sort((x, y) => y.s.ok - x.s.ok);
            d.querySelector('[data-pk-hint]').textContent = hint || '';
            // الصف كله قابل للاختيار (والرابط داخله يفتح الخريطة فقط)
            d.querySelector('[data-pk-list]').innerHTML = rows.map(({b, s}) => `<li role="radio" tabindex="0" aria-checked="${b === cur}" data-pk-pick="${b.id}" class="flex cursor-pointer items-center gap-3 rounded-xl border p-3 transition hover:border-slate-400 dark:hover:border-slate-500 ${b === cur ? 'border-slate-900 ring-1 ring-slate-900 dark:border-white dark:ring-white' : 'border-slate-200 dark:border-slate-700'}">
                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2 ${b === cur ? 'border-slate-900 dark:border-white' : 'border-slate-300 dark:border-slate-600'}">${b === cur ? '<span class="h-2.5 w-2.5 rounded-full bg-slate-900 dark:bg-white"></span>' : ''}</span>
                <span class="min-w-0 flex-1">
                    <span class="flex flex-wrap items-center gap-x-2 gap-y-1"><span class="font-medium">${esc(b.name)}</span>${b.store ? '<span class="whitespace-nowrap rounded-full bg-slate-100 px-2 py-0.5 text-[11px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">' + __('فرع المتجر') + '</span>' : ''}</span>
                    ${b.address || b.city || b.map ? `<span class="mt-0.5 block text-xs text-slate-500">${esc(b.address || b.city || '')}${(b.address || b.city) && b.map ? ' · ' : ''}${b.map ? `<a href="${esc(b.map)}" target="_blank" rel="noopener" class="underline hover:text-slate-800 dark:hover:text-slate-200">${__('الاتجاهات')}</a>` : ''}</span>` : ''}
                </span>
                <span class="shrink-0 text-xs font-semibold ${s.tone}" data-pk-state="${b.id}">${s.text}</span>
            </li>`).join('');
            const choose = li => { localStorage.setItem(KEY, li.dataset.pkPick); d.close(); pick(); };
            d.querySelector('[data-pk-list]').onclick = e => { const li = e.target.closest('[data-pk-pick]'); if (li && !e.target.closest('a')) choose(li); };
            d.querySelector('[data-pk-list]').onkeydown = e => { const li = e.target.closest('[data-pk-pick]'); if (li && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); choose(li); } };
            d.querySelector('[data-pk-close]').onclick = () => d.close();
            d.onclick = e => e.target === d && d.close();
            d.showModal();
        }
        // سطر «الاستلام من» في صفحة: opts = {list, need, hint, onChange}
        function bind(row, opts) {
            let o = opts;
            function render() {
                const list = o.list || [], b = current(list);
                row.hidden = !b;
                if (!b) return null;
                const s = status(b, o.need, true), others = list.filter(x => x !== b && status(x, o.need).ok).length, out = o.out?.();
                row.querySelector('[data-pk-name]').textContent = b.name;
                const addr = row.querySelector('[data-pk-addr]');
                addr.textContent = b.address || b.city || ''; addr.classList.toggle('hidden', !addr.textContent);
                const st = row.querySelector('[data-pk-status]');
                st.textContent = out || s.text; st.className = 'font-semibold ' + (out ? 'text-rose-600' : s.tone);
                const note = row.querySelector('[data-pk-note]');
                note.textContent = out || s.ok ? '' : others ? __('متوفر في :branches — غيّر الفرع، أو يُجهَّز طلبك من أكثر من فرع.').replace(':branches', branches(others)) : __('لا يكفي فرع واحد لطلبك — يُجهَّز من أكثر من فرع، وقد يتأخر التجهيز قليلًا.');
                note.classList.toggle('hidden', !note.textContent);
                row.querySelector('[data-pk-split]')?.classList.toggle('hidden', !!out || s.ok);
                row.querySelector('[data-pk-split]')?.classList.toggle('flex', !out && !s.ok);
                return {branch: b, ok: s.ok};
            }
            // «تغيير» أو النقر على السطر يفتح الفروع وتوفرها (ولو كان فرعًا واحدًا)
            row.querySelector('[data-pk-open]').onclick = () => open(o.list || [], o.need, o.hint, () => { render(); o.onChange?.(); });
            return {render, update: next => { o = {...o, ...next}; return render(); }};
        }
        return {bind, current, status};
    })();
    </script>
    @stack('scripts')
</body>
</html>
