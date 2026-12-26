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
    // TAS-2870: العنصر الذي انتقل إلى الزر الأوسط لا يتكرر بين العناصر، والسلة فيه تتبع مكانها في الجوال (في الأعلى = الشعار)
    $bnavCenter = \App\Models\OnlineStore::navCenterKey($bnav);
    if ($bnavCenter === 'cart' && ! ($cartInBnav ?? true)) {
        $bnavCenter = null;
    }
    $bnavItems = collect($bnav['items'])->where('on')->filter(fn ($i) => $i['key'] !== $bnavCenter && match ($i['key']) {
        'categories' => $navCats->isNotEmpty(),
        'cart' => $cartInBnav ?? true,
        'account', 'orders' => $customer || $loginOn,
        'branches' => $mapsOn,
        default => true,
    })->values();
    // TAS-2835: الزر الأوسط عنصرًا إضافيًا، والألوان والارتفاع والاستدارة متغيرات CSS (store.bnav-css)
    $bnavLogo = $bnav['logo'] !== 'none';
    if ($bnavLogo) {
        $bnavItems->splice(intdiv($bnavItems->count(), 2), 0, [['key' => 'logo', 'action' => $bnavCenter]]);
    }
    $bnavH = ['compact' => 3.5, 'normal' => 4, 'tall' => 4.75][$bnav['height']];
    $bnavVars = '--bn-h:'.$bnavH.'rem;--bn-r:'.$bnav['radius'].'px;--bn-op:'.$bnav['opacity'].'%';
    if ($bnav['bg']) {
        $fg = \App\Support\CustomTheme::onColor($bnav['bg']);
        $bnavVars .= ';--bn-base:'.$bnav['bg'].';--bn-fg:color-mix(in srgb,'.$fg.' 68%,transparent);--bn-line:color-mix(in srgb,'.$fg.' 14%,transparent)';
        $bnavVars .= $bnav['accent'] ? '' : ';--bn-active:'.$fg.';--bn-on:'.$bnav['bg'];
    }
    if ($bnav['accent'] === 'secondary') {
        // TAS-2864: النشط باللون الثانوي من هوية المتجر (فاتح وداكن)
        $bnavVars .= ';--bn-active:var(--color-accent-600);--bn-on:var(--color-on-accent)';
    } elseif ($bnav['accent']) {
        $bnavVars .= ';--bn-active:'.$bnav['accent'].';--bn-on:'.\App\Support\CustomTheme::onColor($bnav['accent']);
    }
    // TAS-2870: لون الأيقونات وحجمها والمسافة من الحواف، وموضع الانحناء عند عمود الزر الأوسط (من اليسار، والعربية تبدأ من اليمين)
    if ($bnav['fg']) {
        $bnavVars .= ';--bn-fg:'.$bnav['fg'];
    }
    if ($bnav['icon_size'] !== 'md') {
        $bnavVars .= ';--bn-ic:'.['sm' => '1.25rem', 'lg' => '1.75rem'][$bnav['icon_size']];
    }
    if ($bnav['inset'] !== 12) {
        $bnavVars .= ';--bn-in:'.$bnav['inset'].'px';
    }
    // أعمدة الشريط: متساوية، والكبسولة بعرض ثابت، ومع الزر الأوسط يبقى في منتصف الشاشة تمامًا (نصفان متساويان بالكسور ولو اختلف عدد العناصر)
    $bnavCols = 'repeat('.$bnavItems->count().', '.($bnav['style'] === 'island' ? 'var(--bn-cell)' : 'minmax(0, 1fr)').')';
    if ($bnavLogo && $bnav['style'] !== 'island') {
        $a = intdiv($bnavItems->count() - 1, 2);
        $b = $bnavItems->count() - 1 - $a;
        $bnavCols = trim(($a ? 'repeat('.$a.', minmax(0, '.max($b, 1).'fr)) ' : '').'var(--bn-cw)'.($b ? ' repeat('.$b.', minmax(0, '.max($a, 1).'fr))' : ''));
    }
    $bnavEdge = in_array($bnav['style'], ['docked', 'notch'], true);
    $bnavLink = fn (string $key) => match ($key) {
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
@if ($bnavItems->isNotEmpty())
{{-- ما فوق الشريط يرتفع بقدره (الصفحة وزر واتساب وشريط الشراء والتنبيه) --}}
{{-- --bb-gap: المسافة بين شريط الشراء وشريط التنقل العائم (طلب حسن #56)؛ الملتصق بالحافة يلاصقه --}}
<style>body:has(> [data-bnav]) { --bnav-h: calc({{ $bnavH }}rem {{ $bnavEdge ? '+ 1px' : '+ '.($bnav['inset'] === 12 ? '.75rem' : $bnav['inset'].'px').' + 2px' }} + env(safe-area-inset-bottom)); --bb-gap: {{ $bnavEdge ? '0px' : '.625rem' }}; }</style>
<nav @class(['store-bnav sticky bottom-0 z-30 lg:hidden', 'store-bnav-'.$bnav['style'], 'store-bnav-ind-'.$bnav['active'], 'store-bnav-raised' => $bnav['logo'] === 'raised', 'store-bnav-icons' => ! $bnav['labels'] && $bnav['active'] !== 'expand', 'store-bnav-shadow-'.$bnav['shadow'], 'store-bnav-noborder' => ! $bnav['border']]) style="{{ $bnavVars }}" aria-label="{{ __('التنقل') }}" data-bnav data-bnav-style="{{ $bnav['style'] }}">
    <ul class="store-bnav-bar grid" style="grid-template-columns: {{ $bnavCols }}">
        @foreach ($bnavItems as $i)
            @if ($i['key'] === 'logo')
                @if ($i['action'])
                    {{-- TAS-2870: الزر الأوسط بأيقونة عنصر (السلة بعددها) بدل الشعار --}}
                    @php [$tag, $attrs] = $bnavLink($i['action']); $label = \App\Models\OnlineStore::navLabel(collect($bnav['items'])->firstWhere('key', $i['action'])); @endphp
                    <li class="min-w-0"><{{ $tag }} @foreach ($attrs as $k => $v) {{ $k }}="{{ $v }}" @endforeach @if ($bnavActive === $i['action']) aria-current="page" @endif class="store-bnav-item store-bnav-logo store-bnav-center" aria-label="{{ $label }}" data-bnav-item="{{ $i['action'] }}"><b>@include('store.nav-icon', ['icon' => $i['action'] === 'cart' && isset($ic) ? $ic['cart'] : collect($bnav['items'])->firstWhere('key', $i['action'])['icon'], 'class' => 'h-6 w-6'])@if ($i['action'] === 'cart')<span data-cart-count class="absolute -top-1 -end-1 hidden min-w-[1.125rem] rounded-full bg-slate-900 px-1 text-center text-[10px] font-bold leading-[1.125rem] text-white tabular-nums ring-2 ring-white dark:bg-white dark:text-slate-900 dark:ring-slate-900">0</span>@endif</b></{{ $tag }}></li>
                @else
                <li class="min-w-0"><a href="{{ $home }}" class="store-bnav-item store-bnav-logo" aria-label="{{ $store->title() }}" data-bnav-item="logo"><b>@if ($logo)<img src="{{ $logo }}" alt="" @class(['logo-img', ...array_filter([$est->logoTone()])])>@else<span>{{ mb_substr($store->title(), 0, 1) }}</span>@endif</b></a></li>
                @endif
                @continue
            @endif
            @php
                $label = \App\Models\OnlineStore::navLabel($i);
                $on = $bnavActive === $i['key'];
                [$tag, $attrs] = $bnavLink($i['key']);
            @endphp
            <li class="min-w-0">
                <{{ $tag }} @foreach ($attrs as $k => $v) {{ $k }}="{{ $v }}" @endforeach @if ($on) aria-current="page" @endif @if (! $bnav['labels'] && $bnav['active'] !== 'expand') aria-label="{{ $label }}" @endif class="store-bnav-item" data-bnav-item="{{ $i['key'] }}">
                    <span class="relative">
                        @include('store.nav-icon', ['icon' => $i['key'] === 'cart' && isset($ic) ? $ic['cart'] : $i['icon'], 'class' => 'h-6 w-6'])
                        @if ($i['key'] === 'cart')<span data-cart-count class="absolute -top-1.5 -end-2 hidden min-w-[1.125rem] rounded-full bg-brand-600 px-1 text-center text-[10px] font-bold leading-[1.125rem] text-on-brand tabular-nums">0</span>@endif
                        @if ($i['key'] === 'favorites')<span data-fav-count class="absolute -top-1.5 -end-2 hidden min-w-[1.125rem] rounded-full bg-slate-900 px-1 text-center text-[10px] font-bold leading-[1.125rem] text-white tabular-nums dark:bg-white dark:text-slate-900">0</span>@endif
                    </span>
                    @if ($bnav['labels'] || $bnav['active'] === 'expand')<span class="store-bnav-label">{{ $label }}</span>@endif
                </{{ $tag }}>
            </li>
        @endforeach
    </ul>
</nav>
@endif
