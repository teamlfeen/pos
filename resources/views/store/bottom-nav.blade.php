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
        'cart' => $cartInBnav ?? true,
        'account', 'orders' => $customer || $loginOn,
        'branches' => $mapsOn,
        default => true,
    })->values();
    // TAS-2835: الشعار في الوسط عنصرًا إضافيًا، والألوان والارتفاع والاستدارة متغيرات CSS (store.bnav-css)
    $bnavLogo = $bnav['logo'] !== 'none';
    if ($bnavLogo) {
        $bnavItems->splice(intdiv($bnavItems->count(), 2), 0, [['key' => 'logo']]);
    }
    $bnavH = ['compact' => 3.5, 'normal' => 4, 'tall' => 4.75][$bnav['height']];
    $bnavVars = '--bn-h:'.$bnavH.'rem;--bn-r:'.$bnav['radius'].'px;--bn-op:'.$bnav['opacity'].'%';
    if ($bnav['bg']) {
        $fg = \App\Support\CustomTheme::onColor($bnav['bg']);
        $bnavVars .= ';--bn-base:'.$bnav['bg'].';--bn-fg:color-mix(in srgb,'.$fg.' 68%,transparent);--bn-line:color-mix(in srgb,'.$fg.' 14%,transparent)';
        $bnavVars .= $bnav['accent'] ? '' : ';--bn-active:'.$fg;
    }
    if ($bnav['accent']) {
        $bnavVars .= ';--bn-active:'.$bnav['accent'];
    }
@endphp
@if ($bnavItems->isNotEmpty())
{{-- ما فوق الشريط يرتفع بقدره (الصفحة وزر واتساب وشريط الشراء والتنبيه) --}}
{{-- --bb-gap: المسافة بين شريط الشراء وشريط التنقل العائم (طلب حسن #56)؛ الملتصق بالحافة يلاصقه --}}
<style>body:has(> [data-bnav]) { --bnav-h: calc({{ $bnavH }}rem {{ $bnav['style'] === 'docked' ? '+ 1px' : '+ .75rem + 2px' }} + env(safe-area-inset-bottom)); --bb-gap: {{ $bnav['style'] === 'docked' ? '0px' : '.625rem' }}; }</style>
<nav @class(['store-bnav sticky bottom-0 z-30 lg:hidden', 'store-bnav-'.$bnav['style'], 'store-bnav-ind-'.$bnav['active'], 'store-bnav-raised' => $bnav['logo'] === 'raised', 'store-bnav-icons' => ! $bnav['labels']]) style="{{ $bnavVars }}" aria-label="{{ __('التنقل') }}" data-bnav data-bnav-style="{{ $bnav['style'] }}">
    <ul class="store-bnav-bar grid" style="grid-template-columns: repeat({{ $bnavItems->count() }}, minmax(0, 1fr))">
        @foreach ($bnavItems as $i)
            @if ($i['key'] === 'logo')
                <li class="min-w-0"><a href="{{ $home }}" class="store-bnav-item store-bnav-logo" aria-label="{{ $store->title() }}" data-bnav-item="logo"><b>@if ($logo)<img src="{{ $logo }}" alt="" @class(['logo-img', 'logo-mono' => $est->logoMono()])>@else<span>{{ mb_substr($store->title(), 0, 1) }}</span>@endif</b></a></li>
                @continue
            @endif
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
                        @include('store.nav-icon', ['icon' => $i['key'] === 'cart' && isset($ic) ? $ic['cart'] : $i['icon'], 'class' => 'h-6 w-6'])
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
