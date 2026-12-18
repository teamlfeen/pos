{{-- رأس بوابة مشتركي النادي (TAS-3618): الشعار والاسم، وتبويبات البوابة (عضويتي، والباقات، والحجز)، واللغة والوضع والدخول أو الخروج.
     بلا سلة ولا بحث ولا أقسام، وعلى الجوال تنتقل التبويبات إلى شريط سفلي كالتطبيق. يعمل في قالب المتجر وقالب الحجز ($store = سجل البوابة) --}}
@php
    $pr = fn ($name, $params = []) => \App\Support\StoreDomain::route('store.'.$name, [$store->slug, ...$params]);
    $pLogo = $est->logoUrl();
    $member = \App\Services\StoreCustomers::current($est->id);
    $pTab = request()->routeIs('store.book', 'booking.*') ? 'book' : (request()->routeIs('store.membership.join') ? 'plans' : (request()->routeIs('store.login') ? null : 'me'));
    $pOther = app()->getLocale() === 'ar' ? 'en' : 'ar';
    $pTabs = [
        'me' => [$pr('membership'), __('عضويتي'), '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6.5 16c.6-1.3 1.5-2 2.5-2s1.9.7 2.5 2M14 10h4M14 13h3"/>'],
        'plans' => [$pr('membership').'#plans', __('باقات النادي'), '<path d="m12 3 9 5-9 5-9-5 9-5z"/><path d="m3 13 9 5 9-5"/>'],
        'book' => [$pr('book'), __('احجز'), '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18M8 14h3"/>'],
    ];
@endphp
<header class="app-top sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95" data-fit-header>
    <div class="mx-auto flex h-16 max-w-5xl items-center gap-3 px-4">
        <a href="{{ $pr('membership') }}" class="flex min-w-0 items-center gap-2.5">
            @if ($pLogo)
                <img src="{{ $pLogo }}" alt="" @class(['logo-img size-10 shrink-0 rounded-xl object-contain', 'logo-mono' => $est->logoMono()])>
            @else
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-900 text-lg font-bold text-white dark:bg-white dark:text-slate-900" aria-hidden="true">{{ mb_substr($est->displayBrand(), 0, 1) }}</span>
            @endif
            <span class="min-w-0 leading-tight"><b class="block truncate">{{ $est->displayBrand() }}</b><span class="block truncate text-xs text-slate-500">{{ __('بوابة المشتركين') }}</span></span>
        </a>
        <nav class="ms-auto flex items-center gap-1 max-md:hidden" aria-label="{{ __('بوابة المشتركين') }}">
            @foreach ($pTabs as $k => [$href, $label])
                <a href="{{ $href }}" @if ($pTab === $k) aria-current="page" @endif @class(['rounded-full px-4 py-2 text-sm font-semibold', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $pTab === $k, 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' => $pTab !== $k])>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="flex shrink-0 items-center gap-1 max-md:ms-auto">
            <a href="{{ request()->fullUrlWithQuery(['lang' => $pOther]) }}" hreflang="{{ $pOther }}" lang="{{ $pOther }}" class="inline-flex h-10 min-w-10 items-center justify-center rounded-xl px-2 text-sm font-semibold hover:bg-slate-100 dark:hover:bg-slate-800" data-lang-switch>{{ $pOther === 'en' ? 'EN' : 'ع' }}</a>
            <button type="button" class="inline-flex h-10 min-w-10 items-center justify-center rounded-xl px-2 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'" aria-label="{{ __('الوضع الداكن') }}">
                <svg class="size-5 dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
                <svg class="hidden size-5 dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
            </button>
            @if ($member)
                <form method="post" action="{{ $pr('logout') }}">@csrf
                    <button class="inline-flex h-10 min-w-10 items-center justify-center rounded-xl px-2 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="{{ __('تسجيل الخروج') }}" title="{{ __('تسجيل الخروج') }}"><svg class="size-5 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l5-5-5-5M15 12H3"/></svg></button>
                </form>
            @elseif (! request()->routeIs('store.login'))
                <a href="{{ $pr('login', ['next' => 'membership']) }}" class="btn btn-primary !px-4 !py-2 text-sm">{{ __('دخول المشتركين') }}</a>
            @endif
        </div>
    </div>
</header>
<nav class="fixed inset-x-0 bottom-0 z-30 grid grid-cols-3 border-t border-slate-200 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden dark:border-slate-800 dark:bg-slate-900/95" aria-label="{{ __('بوابة المشتركين') }}" data-fit-tabs>
    @foreach ($pTabs as $k => [$href, $label, $svg])
        <a href="{{ $href }}" @if ($pTab === $k) aria-current="page" @endif @class(['flex flex-col items-center gap-1 py-2.5 text-xs font-semibold', 'text-slate-900 dark:text-white' => $pTab === $k, 'text-slate-500' => $pTab !== $k])>
            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $pTab === $k ? 2.2 : 1.8 }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $svg !!}</svg>
            {{ $label }}
        </a>
    @endforeach
</nav>
