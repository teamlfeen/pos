@php
    $logo = $est->logoUrl();
    $home = $store->url();
    $r = fn ($name, $params = []) => \App\Support\StoreDomain::route('store.'.$name, [$store->slug, ...$params]);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $store->title())</title>
    <meta name="description" content="@yield('description', $store->tagline ?: 'اطلب من '.$store->title().' واستلم من الفرع'.($store->delivery ? ' أو بالتوصيل' : ''))">
    @hasSection('og')
        @yield('og')
    @else
        <meta property="og:type" content="website">
        <meta property="og:title" content="{{ $store->title() }}">
        <meta property="og:url" content="{{ $home }}">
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
    @include('partials.surface-theme', ['surface' => 'store'])
</head>
<body class="flex min-h-screen flex-col bg-slate-50 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    @yield('announcement')
    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
        <div class="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3">
            <a href="{{ $home }}" class="flex min-w-0 items-center gap-2.5" data-store-home>
                @if ($logo)<img src="{{ $logo }}" alt="{{ $store->title() }}" class="h-11 w-auto max-w-32 shrink-0 object-contain">@endif
                <span class="min-w-0 truncate text-lg font-extrabold tracking-tight sm:text-xl" data-store-title>{{ $store->title() }}</span>
            </a>
            <form action="{{ $r('products') }}" method="get" class="mx-auto hidden w-full max-w-md md:block" role="search">
                <label class="relative block">
                    <span class="sr-only">بحث</span>
                    <input name="q" value="{{ request('q') }}" class="input !rounded-full !ps-10" placeholder="ابحث عن منتج…" autocomplete="off">
                    <svg class="pointer-events-none absolute start-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                </label>
            </form>
            <div class="ms-auto flex items-center gap-1 md:ms-0">
                <a href="{{ $r('products') }}" class="icon-btn md:hidden" aria-label="بحث"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg></a>
                <button type="button" class="icon-btn" onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'" aria-label="الوضع الداكن"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg></button>
                @if ($customer)
                    {{-- قائمة الحساب: الاسم والجوال، وطلباتي، وبياناتي، والخروج --}}
                    <details class="relative" data-account>
                        <summary class="icon-btn cursor-pointer list-none gap-1.5 [&::-webkit-details-marker]:hidden" aria-label="حسابي">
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
                                <a href="{{ $r('orders') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800"><svg class="h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>طلباتي</a>
                                <a href="{{ $r('orders') }}#profile" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800"><svg class="h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>بياناتي</a>
                                <form method="post" action="{{ $r('logout') }}" class="mt-1 border-t border-slate-100 pt-1 dark:border-slate-800">@csrf
                                    <button class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start text-red-600 hover:bg-slate-100 dark:text-red-400 dark:hover:bg-slate-800"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 3h3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-3M10 17l-5-5 5-5M5 12h11"/></svg>تسجيل الخروج</button>
                                </form>
                            </nav>
                        </div>
                    </details>
                @elseif ($loginOn)
                    <a href="{{ $r('login') }}" class="icon-btn gap-1.5" data-account aria-label="تسجيل الدخول">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>
                        <span class="hidden text-sm font-medium lg:inline">دخول</span>
                    </a>
                @endif
                <a href="{{ $r('cart') }}" class="icon-btn relative" aria-label="السلة" data-cart-link>
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
                    <span data-cart-count class="absolute -top-0.5 -end-0.5 hidden min-w-5 rounded-full bg-brand-600 px-1 text-center text-[11px] font-bold leading-5 text-on-brand tabular-nums">0</span>
                </a>
            </div>
        </div>
        @if (count($cats))
        <nav class="border-t border-slate-100 dark:border-slate-800" aria-label="التصنيفات">
            <div class="mx-auto flex max-w-7xl gap-1 overflow-x-auto px-4 py-1.5 text-sm [scrollbar-width:none]">
                <a href="{{ $r('products') }}" class="shrink-0 rounded-full px-3 py-1.5 font-medium hover:bg-slate-100 dark:hover:bg-slate-800 {{ request()->routeIs('store.products') && ! request('c') ? 'bg-slate-100 dark:bg-slate-800' : '' }}">كل المنتجات</a>
                @foreach ($cats as $c)
                    <a href="{{ $r('products', ['c' => $c['cat']]) }}" class="shrink-0 rounded-full px-3 py-1.5 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 {{ request('c') === $c['cat'] && $c['cat'] !== '' ? 'bg-slate-100 font-medium text-slate-900 dark:bg-slate-800 dark:text-white' : '' }}">{{ $c['name'] }}</a>
                @endforeach
            </div>
        </nav>
        @endif
    </header>

    @if (session('status'))<div class="mx-auto mt-4 w-full max-w-7xl px-4"><div class="rounded-xl border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900">{{ session('status') }}</div></div>@endif

    <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6">
        @yield('content')
    </main>

    <footer class="mt-10 border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900" data-store-footer>
        <div class="mx-auto grid max-w-7xl gap-8 px-4 py-10 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <div class="text-base font-bold">{{ $store->title() }}</div>
                <p class="mt-2 leading-6 text-slate-500">{{ $store->tagline ?: 'تسوّق بسهولة واستلم طلبك من الفرع'.($store->delivery ? ' أو بالتوصيل' : '').'.' }}</p>
                @if ($store->pickup)<div class="mt-3 flex flex-wrap gap-4">@include('partials.branch-location', ['url' => $store->branch->directionsUrl(), 'title' => $store->title().' — '.$store->branch->name, 'class' => 'inline-flex items-center gap-1 font-medium underline-offset-4 hover:underline'])</div>@endif
            </div>
            <div>
                <div class="font-bold">تسوّق</div>
                <ul class="mt-2 space-y-1.5 text-slate-600 dark:text-slate-300">
                    <li><a class="hover:underline" href="{{ $home }}">الرئيسية</a></li>
                    <li><a class="hover:underline" href="{{ $r('products') }}">كل المنتجات</a></li>
                    <li><a class="hover:underline" href="{{ $r('cart') }}">السلة</a></li>
                    @if ($loginOn || $customer)<li><a class="hover:underline" href="{{ $r('orders') }}">طلباتي</a></li>@endif
                </ul>
            </div>
            <div>
                <div class="font-bold">السياسات</div>
                <ul class="mt-2 space-y-1.5 text-slate-600 dark:text-slate-300">
                    <li><a class="hover:underline" href="{{ route('privacy') }}">سياسة الخصوصية</a></li>
                    <li><a class="hover:underline" href="{{ route('terms') }}">الشروط والأحكام</a></li>
                    <li>الإلغاء قبل بدء التجهيز من صفحة تتبع الطلب</li>
                </ul>
            </div>
            <div>
                <div class="font-bold">الدفع والتواصل</div>
                <div class="mt-2 flex flex-wrap gap-1.5" data-payment-methods>
                    <span class="rounded-md border border-slate-300 px-2 py-1 text-xs dark:border-slate-700">الدفع عند الاستلام</span>
                    <span class="rounded-md border border-slate-300 px-2 py-1 text-xs dark:border-slate-700">نقدًا</span>
                    <span class="rounded-md border border-slate-300 px-2 py-1 text-xs dark:border-slate-700">مدى والبطاقات</span>
                </div>
                @if ($store->phone)<div class="mt-3 text-slate-600 dark:text-slate-300">جوال: <a href="tel:{{ $store->phone }}" class="underline" dir="ltr">{{ $store->phone }}</a> · <a href="https://wa.me/966{{ substr($store->phone, 1) }}" class="underline" target="_blank" rel="noopener">واتساب</a></div>@endif
            </div>
        </div>
        <div class="border-t border-slate-100 py-4 text-center text-xs text-slate-500 dark:border-slate-800">
            © {{ now()->year }} {{ $store->title() }}@if ($est->vat_number) · الرقم الضريبي <span dir="ltr">{{ $est->vat_number }}</span>@endif
        </div>
    </footer>

    <div id="storeToast" role="status" aria-live="polite" class="pointer-events-none fixed inset-x-0 bottom-4 z-50 hidden justify-center px-4">
        <div class="pointer-events-auto flex items-center gap-3 rounded-xl bg-slate-900 px-4 py-3 text-sm text-white shadow-2xl dark:bg-white dark:text-slate-900"><span data-text></span><a href="{{ $r('cart') }}" class="font-bold underline">عرض السلة</a></div>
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
            if (stock !== null && next > stock) { toast(stock > 0 ? `المتوفر ${stock} فقط` : 'نفدت الكمية'); return false; }
            c[id] = next; write(c); toast('أُضيف إلى السلة'); return true;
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
    </script>
    @stack('scripts')
</body>
</html>
