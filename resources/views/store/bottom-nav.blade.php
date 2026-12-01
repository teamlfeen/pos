{{-- شريط التنقل السفلي في الجوال (TAS-2804): عناصره وترتيبها وأسماؤها وأيقوناتها وشكله من «تصميم المتجر ← شريط التنقل».
     العنصر الذي لا يصلح للمتجر يسقط (الأقسام بلا أقسام، والحساب بلا دخول، والفروع بلا خريطة)، والنشط بلون المتجر --}}
@php
    $bnavActive = match (true) {
        request()->routeIs('store.show') => 'home',
        request()->routeIs('store.products', 'store.product') => 'categories',
        request()->routeIs('store.cart', 'store.checkout') => 'cart',
        request()->routeIs('store.favorites') => 'favorites',
        request()->routeIs('store.branches') => 'branches',
        request()->routeIs('store.orders', 'store.login', 'store.digital') => request()->routeIs('store.orders') && ! collect($bnav['items'])->firstWhere('key', 'account')['on'] ? 'orders' : 'account',
        default => null,
    };
    $bnavItems = collect($bnav['items'])->where('on')->filter(fn ($i) => match ($i['key']) {
        'categories' => $navCats->isNotEmpty(),
        'account', 'orders' => $customer || $loginOn,
        'branches' => $mapsOn,
        default => true,
    })->values();
@endphp
@if ($bnavItems->isNotEmpty())
<nav @class(['store-bnav fixed inset-x-0 bottom-0 z-30 lg:hidden', 'store-bnav-floating' => $bnav['style'] === 'floating', 'store-bnav-docked' => $bnav['style'] !== 'floating', 'store-bnav-icons' => ! $bnav['labels']]) aria-label="{{ __('التنقل') }}" data-bnav data-bnav-style="{{ $bnav['style'] }}">
    <ul class="store-bnav-bar grid" style="grid-template-columns: repeat({{ $bnavItems->count() }}, minmax(0, 1fr))">
        @foreach ($bnavItems as $i)
            @php
                $label = \App\Models\OnlineStore::navLabel($i);
                $on = $bnavActive === $i['key'];
                [$tag, $attrs] = match ($i['key']) {
                    'home' => ['a', ['href' => $home]],
                    'categories' => ['button', ['type' => 'button', 'data-menu-open' => '', 'aria-controls' => 'storeMenu']],
                    'search' => ['button', ['type' => 'button', 'data-search-open' => '', 'aria-controls' => 'storeSearch']],
                    'cart' => ['a', ['href' => $r('cart')]],
                    'favorites' => ['a', ['href' => $r('favorites')]],
                    'branches' => ['a', ['href' => $r('branches')]],
                    'orders' => ['a', ['href' => $r('orders')] + ($customer ? [] : ['data-login' => $r('orders')])],
                    'account' => ['a', $customer ? ['href' => $r('orders').'#profile'] : ['href' => $r('login'), 'data-login' => '']],
                };
            @endphp
            <li class="min-w-0">
                <{{ $tag }} @foreach ($attrs as $k => $v) {{ $k }}="{{ $v }}" @endforeach @if ($on) aria-current="page" @endif @if (! $bnav['labels']) aria-label="{{ $label }}" @endif class="store-bnav-item" data-bnav-item="{{ $i['key'] }}">
                    <span class="relative">
                        @include('store.nav-icon', ['icon' => $i['icon'], 'class' => 'h-6 w-6'])
                        @if ($i['key'] === 'cart')<span data-cart-count class="absolute -top-1.5 -end-2 hidden min-w-[1.125rem] rounded-full bg-brand-600 px-1 text-center text-[10px] font-bold leading-[1.125rem] text-on-brand tabular-nums">0</span>@endif
                        @if ($i['key'] === 'favorites')<span data-fav-count class="absolute -top-1.5 -end-2 hidden min-w-[1.125rem] rounded-full bg-slate-900 px-1 text-center text-[10px] font-bold leading-[1.125rem] text-white tabular-nums dark:bg-white dark:text-slate-900">0</span>@endif
                    </span>
                    @if ($bnav['labels'])<span class="store-bnav-label">{{ $label }}</span>@endif
                </{{ $tag }}>
            </li>
        @endforeach
    </ul>
</nav>
@endif
