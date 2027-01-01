{{-- تبويبات نمط التطبيقات (TAS-3157): الرئيسية، وطلباتي، والنقاط، والمزيد (TAS-3408) — بترتيب التاجر وأيقوناته (TAS-3166).
     وشكل الشريط (TAS-3412) بخيارات شريط المتجر الإلكتروني وأنماطه (store.bnav-css): ملتصق، أو عائم، أو زجاجي، أو منحنٍ، أو كبسولة،
     ومؤشر النشط، والألوان، والزر الأوسط (السلة أو الشعار)، والأسماء التي كتبها التاجر --}}
@php
    $tStyle = $d['tabs_style']; $bn = $d['bottomnav'];
    $navLabels = $tStyle !== 'icons' || $bn['active'] === 'expand';
    // الزر الأوسط: السلة حين الطلب مفعّل، أو الشعار يعيد إلى الرئيسية
    $navCenter = match ($bn['center']) { 'cart' => $ordering ? 'cart' : null, 'logo' => 'logo', default => null };
    if (! $navCenter && $bn['style'] === 'notch') { $navCenter = 'logo'; }
    $navItems = collect($tabs)->map(fn ($t) => ['key' => $t]);
    if ($navCenter) { $navItems->splice(intdiv($navItems->count(), 2), 0, [['key' => 'center']]); }
    $navVars = '--bn-h:'.\App\Support\MenuDesign::NAV_HEIGHT_REM[$bn['height']].'rem;--bn-r:'.$bn['radius'].'px;--bn-op:'.$bn['opacity'].'%;--bn-in:'.$bn['inset'].'px';
    if ($bn['bg']) {
        $fg = \App\Support\CustomTheme::onColor($bn['bg']);
        $navVars .= ';--bn-base:'.$bn['bg'].';--bn-fg:color-mix(in srgb,'.$fg.' 68%,transparent);--bn-line:color-mix(in srgb,'.$fg.' 14%,transparent)'.($bn['accent'] ? '' : ';--bn-active:'.$fg.';--bn-on:'.$bn['bg']);
    }
    if ($bn['accent']) { $navVars .= ';--bn-active:'.$bn['accent'].';--bn-on:'.\App\Support\CustomTheme::onColor($bn['accent']); }
    if ($bn['fg']) { $navVars .= ';--bn-fg:'.$bn['fg']; }
    if ($bn['icon_size'] !== 'md') { $navVars .= ';--bn-ic:'.['sm' => '1.25rem', 'lg' => '1.75rem'][$bn['icon_size']]; }
    // أعمدة متساوية، والزر الأوسط في منتصف الشاشة تمامًا ولو اختلف عدد العناصر على جانبيه، والكبسولة بعرض ثابت
    $n = $navItems->count();
    $navCols = 'repeat('.$n.', '.($bn['style'] === 'island' ? 'var(--bn-cell)' : 'minmax(0, 1fr)').')';
    if ($navCenter && $bn['style'] !== 'island') {
        $a = intdiv($n - 1, 2); $b = $n - 1 - $a;
        $navCols = trim(($a ? 'repeat('.$a.', minmax(0, '.max($b, 1).'fr)) ' : '').'var(--bn-cw)'.($b ? ' repeat('.$b.', minmax(0, '.max($a, 1).'fr))' : ''));
    }
    $navEdge = in_array($bn['style'], ['docked', 'notch'], true);
@endphp
@include('store.bnav-css')
<nav @class(['store-bnav fixed inset-x-0 bottom-0 z-30', 'store-bnav-'.$bn['style'], 'store-bnav-ind-'.$bn['active'], 'store-bnav-raised' => $navCenter && $bn['raised'], 'store-bnav-icons' => ! $navLabels, 'store-bnav-shadow-'.$bn['shadow'], 'store-bnav-noborder' => ! $bn['border']])
     style="{{ $navVars }}" aria-label="{{ __('التبويبات') }}" data-app-tabs data-tabs-style="{{ $tStyle }}" data-bnav="{{ $bn['style'] }}">
    <ul @class(['store-bnav-bar grid', 'mx-auto max-w-xl' => ! $navEdge]) style="grid-template-columns: {{ $navCols }};{{ $navEdge ? ' padding-inline: max(.25rem, calc((100% - 36rem) / 2))' : '' }}">
        @foreach ($navItems as $i)
            @if ($i['key'] === 'center')
                <li class="min-w-0">
                    @if ($navCenter === 'cart')
                        <button type="button" onclick="M.cart()" class="store-bnav-item store-bnav-logo store-bnav-center" aria-label="{{ __('السلة') }}" data-bnav-center="cart">
                            <b><svg fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2l2.4 11.2a1 1 0 001 .8h9.2a1 1 0 001-.8L20 8H6.2"/><circle cx="9" cy="20" r="1.3"/><circle cx="17" cy="20" r="1.3"/></svg>
                                <span data-cart-n data-cart-count class="absolute -end-1 -top-1 hidden min-w-5 rounded-full bg-rose-600 px-1 text-center text-[11px] font-bold leading-5 text-white tabular-nums">0</span></b>
                        </button>
                    @else
                        <button type="button" onclick="M.tab('home')" class="store-bnav-item store-bnav-logo" aria-label="{{ $brand }}" data-bnav-center="logo">
                            <b>@if ($logo)<img src="{{ $logo }}" alt="">@else<span>{{ mb_substr($brand, 0, 1) }}</span>@endif</b>
                        </button>
                    @endif
                </li>
                @continue
            @endif
            @php $t = $i['key']; $label = \App\Support\MenuDesign::tabLabel($d, $t); @endphp
            <li class="min-w-0">
                <button type="button" data-tab="{{ $t }}" @if ($t === 'home') aria-current="page" @endif onclick="M.tab('{{ $t }}')" @if (! $navLabels) aria-label="{{ $label }}" @endif class="store-bnav-item">
                    @if ($tStyle !== 'labels' || $bn['active'] === 'expand')<span class="relative">{{ \App\Support\MenuArt::icon($d['tab_icons'][$t], 'size-6') }}</span>@endif
                    @if ($navLabels)<span @class(['store-bnav-label', 'text-sm font-bold' => $tStyle === 'labels'])>{{ $label }}</span>@endif
                </button>
            </li>
        @endforeach
    </ul>
</nav>
