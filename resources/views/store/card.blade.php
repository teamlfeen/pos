{{-- بطاقة المنتج كما يصممها التاجر (TAS-2841): التقييم، والمبيعات، والشارات، والشحن المجاني، وموضع زر السلة،
     والصورة الثانية عند المرور، والخيارات على البطاقة (دوائر ألوان أو أزرار مقاسات تغيّر الصورة والسعر) --}}
@php
    $c = $card ?? \App\Models\OnlineStore::cardDesign([]);
    $out = $t['stock'] !== null && $t['stock'] <= 0;
    // السيارة (TAS-3952): السعر بلا كسور، وبوضع «طلب شراء» يفتح الزر صفحتها، وما لا يتوفر يُطلب من الوكيل
    $car = $t['car'] ?? null;
    $carReq = (bool) ($car['req'] ?? false);
    $money = fn ($v) => number_format((float) $v, $car ? 0 : 2);
    $offer = $t['offer'] ?? null;
    $price = $offer ?? $t['price'];
    // المشطوب: السعر قبل العرض التلقائي، وإلا «السعر قبل الخصم» الذي يضعه التاجر (TAS-3771)
    $was = $offer !== null ? ($t['price'] > $offer ? $t['price'] : null) : ($t['was'] ?? null);
    $pct = $was ? (int) round((1 - $price / $was) * 100) : 0;
    $isNew = ($t['created'] ?? 0) >= now()->subDays(\App\Models\OnlineStore::CARD_NEW_DAYS)->timestamp;
    $rated = $c['rating'] && ($reviewsOn ?? false) && ($t['rating_count'] ?? 0) > 0;
    $sold = $c['sold'] && ($t['sold'] ?? 0) >= $c['sold_min'];
    $free = $c['free_ship'] && ($freeOver ?? null) !== null && $price >= $freeOver && ! $out;
    $from = $c['from'] && $t['price_max'] > $t['price'];
    $center = $c['align'] === 'center';
    $radius = ['none' => 'rounded-none', 'md' => 'rounded-lg', 'lg' => 'rounded-2xl'][$c['radius']];
    $shadow = ['none' => '', 'hover' => 'hover:shadow-lg', 'always' => 'shadow-md hover:shadow-lg'][$c['shadow']];
    // إطار البطاقة (TAS-2935): خط، أو بلا إطار (الصورة بحوافها والنص على خلفية الصفحة)، أو ظل ناعم بلا خط
    $frame = $c['frame'] ?? 'line';
    $frameCls = ['line' => 'overflow-hidden border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900', 'none' => 'store-card-bare',
        'shadow' => 'overflow-hidden bg-white shadow-[0_6px_24px_-8px_rgb(15_23_42/.18)] hover:shadow-[0_10px_30px_-8px_rgb(15_23_42/.28)] dark:bg-slate-900 dark:shadow-[0_6px_24px_-8px_rgb(0_0_0/.7)]'][$frame];
    $ratio = ['square' => 'aspect-square', 'portrait' => 'aspect-[3/4]', 'landscape' => 'aspect-[4/3]'][$c['ratio']];
    $img2 = $c['hover'] && $t['img'] ? ($t['img2'] ?? null) : null;

    // الخيارات على البطاقة: قيم أول خيار (اللون مثلًا)، ولكل قيمة أول متغير متوفر بها. حتى 5 ثم +N
    $variants = collect($t['variants'] ?? []);
    // الدوائر على خيار الصور إن حدده التاجر (TAS-2871)، وإلا أول خيار
    $optName = $c['swatches'] && $variants->count() > 1 ? (isset($t['opts'][$t['img_opt'] ?? '']) ? $t['img_opt'] : array_key_first($t['opts'] ?? [])) : null;
    $imgSwatch = $optName !== null && $optName === ($t['img_opt'] ?? null);
    $swatches = $optName ? collect($t['opts'][$optName])->map(function ($val) use ($variants, $optName) {
        $of = $variants->filter(fn ($v) => (string) ($v['vals'][$optName] ?? '') === (string) $val);
        $v = $of->first(fn ($v) => $v['stock'] === null || $v['stock'] > 0) ?? $of->first();

        return $v ? ['val' => (string) $val, 'v' => $v, 'color' => \App\Support\ColorNames::isColorOption($optName) ? \App\Support\ColorNames::css((string) $val) : null] : null;
    })->filter()->values() : collect();
    $oneOption = count($t['opts'] ?? []) === 1; // بخيار واحد يُضاف المتغير المختار إلى السلة من البطاقة مباشرة
    // شكل الخيارات وحجمها وموضعها وحدها وطريقة التبديل (TAS-2936)
    $swMax = $c['sw_max'] ?? 5;
    $swAt = ($c['sw_place'] ?? 'below') === 'image' ? 'image' : 'below';
    $swThumb = ($c['sw_shape'] ?? 'dot') === 'thumb';
    $swSize = $c['sw_size'] ?? 'md';
    $dotCls = ['sm' => 'h-4 w-4', 'md' => 'h-5 w-5', 'lg' => 'h-7 w-7'][$swSize];
    $thumbCls = ['sm' => 'h-6 w-6', 'md' => 'h-8 w-8', 'lg' => 'h-11 w-11'][$swSize];
    $textCls = ['sm' => 'min-w-7 px-1 py-0 text-[10px]', 'md' => 'min-w-8 px-1.5 py-0.5 text-[11px]', 'lg' => 'min-w-9 px-2 py-1 text-xs'][$swSize];
    // المقارنة (TAS-2936): قسم المقارنة الذي ينتمي إليه المنتج، وnull = لا يُقارن
    $cmpGroup = isset($t['pid']) ? \App\Services\StoreCompare::group($compare ?? null, $t['cats'] ?? []) : null;

    // زرا المفضلة والعرض السريع ومكانهما (TAS-2925)
    $favBtn = isset($t['pid']) && $c['fav'] && $c['actions'] !== 'off';
    $quickBtn = isset($t['pid']) && ($quickView ?? false) && $c['actions'] !== 'off';
    $actsAt = $favBtn || $quickBtn ? $c['actions'] : null;

    $pre = $t['pre'] ?? null; // طلب مسبق (TAS-2878)
    $cartLabel = $carReq ? __('طلب شراء') : ($out ? __('نبّهني عند التوفر') : ($t['add'] ? ($pre ? __('اطلب مسبقًا') : __('أضف للسلة')) : __('اختر الخيارات')));
    $cartIcon = '<svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6.2"/><circle cx="10" cy="20.5" r="1"/><circle cx="17" cy="20.5" r="1"/></svg>';
    $bellIcon = '<svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10.3 21a1.9 1.9 0 0 0 3.4 0"/></svg>';
@endphp
<article @class(['store-card group relative flex flex-col transition', $frameCls, $radius => $frame !== 'none', $shadow => $frame === 'line']) data-frame="{{ $frame }}" data-tile="{{ $t['key'] }}" data-ti="{{ json_encode(['id' => $t['pid'] ?? null, 'n' => $t['add'] ?? null, 'name' => $t['name'], 'price' => round((float) $price, 2)]) }}" data-cart="{{ $c['cart'] }}" @if ($actsAt) data-acts="{{ $actsAt }}" @endif
    @if ($swatches->isNotEmpty()) data-card-variants="{{ json_encode($variants->map(fn ($v) => ['id' => $v['id'], 'img' => $v['img'], 'price' => $money($v['offer'] ?? $v['price']), 'was' => ($v['offer'] ?? null) !== null ? ($v['price'] > $v['offer'] ? $money($v['price']) : null) : (($v['was'] ?? null) ? $money($v['was']) : null), 'stock' => $v['stock'], 'url' => $v['url'], 'add' => $oneOption ? $v['add'] : null])->keyBy('id'), JSON_UNESCAPED_UNICODE) }}" @endif>
    <div @class(['store-card-media relative bg-white dark:bg-slate-800', $ratio, 'overflow-hidden '.$radius => $frame === 'none'])>
        <a href="{{ $t['url'] }}" class="absolute inset-0 block overflow-hidden" tabindex="-1" aria-hidden="true" data-product-link>
            @if ($t['img'])
                <img src="{{ $t['img'] }}" alt="" loading="lazy" @class(['store-card-img h-full w-full object-contain p-3 transition duration-300', 'group-hover:scale-105' => ! $img2, 'group-hover:opacity-0' => $img2]) data-card-img data-fb="{{ mb_substr(trim($t['name']), 0, 1) }}" data-fb-class="store-card-ph flex h-full w-full items-center justify-center text-5xl font-bold text-slate-200 dark:text-slate-700">
                @if ($img2)<img src="{{ $img2 }}" alt="" loading="lazy" class="store-card-img2 absolute inset-0 h-full w-full object-contain p-3 opacity-0 transition duration-300 group-hover:opacity-100" data-card-img2>@endif
            @else
                <span class="store-card-ph flex h-full w-full items-center justify-center text-5xl font-bold text-slate-200 dark:text-slate-700">{{ mb_substr(trim($t['name']), 0, 1) }}</span>
            @endif
        </a>
        <div class="pointer-events-none absolute start-2 top-2 flex flex-col items-start gap-1" data-card-badges>
            @if ($out)
                @if ($c['badge_out'])<span class="rounded-full bg-slate-900/80 px-2 py-0.5 text-[11px] font-medium text-white">{{ $car ? __('بالطلب') : __('نفدت الكمية') }}</span>@endif
            @else
                @if ($pre)<span class="rounded-full bg-slate-900 px-2 py-0.5 text-[11px] font-semibold text-white dark:bg-white dark:text-slate-900" data-badge="preorder">{{ __('طلب مسبق') }}@if ($pre['eta_label']) · {{ $pre['eta_label'] }}@endif</span>@endif
                @if ($c['badge_sale'] && $pct > 0)<span class="rounded-full bg-accent-600 px-2 py-0.5 text-[11px] font-bold text-on-accent tabular-nums" data-badge="sale">{{ __('خصم :n٪', ['n' => $pct]) }}</span>@endif
                @if ($c['badge_sale'] && ($t['gift'] ?? null))<span class="rounded-full bg-accent-600 px-2 py-0.5 text-[11px] font-bold text-on-accent" data-badge="gift">{{ __(':buy+:get مجانًا', ['buy' => $t['gift'][0], 'get' => $t['gift'][1]]) }}</span>@endif
                {{-- عرض الكمية (TAS-3959): «2 بـ 159» --}}
                @if ($c['badge_sale'] && ! ($t['gift'] ?? null) && ($t['deal'] ?? null))<span class="rounded-full bg-accent-600 px-2 py-0.5 text-[11px] font-bold text-on-accent tabular-nums" data-badge="deal">{{ __(':qty بـ :total', ['qty' => $t['deal'][0], 'total' => rtrim(rtrim(number_format((float) $t['deal'][1], 2, '.', ','), '0'), '.')]) }}</span>@endif
                @if ($c['badge_new'] && $isNew)<span class="rounded-full bg-slate-900 px-2 py-0.5 text-[11px] font-medium text-white dark:bg-white dark:text-slate-900" data-badge="new">{{ __('جديد') }}</span>@endif
                @if (! $pre && ! $car && $t['stock'] !== null && $t['stock'] <= 5)<span class="rounded-full bg-white/90 px-2 py-0.5 text-[11px] font-medium text-slate-700 ring-1 ring-slate-200 dark:bg-slate-900/90 dark:text-slate-200 dark:ring-slate-700">{{ __('كمية محدودة') }}</span>@endif
            @endif
        </div>
        @if ($swatches->isNotEmpty() && $swAt === 'image')
            {{-- الخيارات على الصورة: شريط صغير أسفلها (فوق زر السلة إن كان هناك) --}}
            <div @class(['absolute inset-x-2 z-[1] flex justify-center', 'bottom-14' => $c['cart'] === 'image', 'bottom-2' => $c['cart'] !== 'image'])>
                <div class="max-w-full rounded-full bg-white/90 px-2 py-1 shadow-sm ring-1 ring-black/5 backdrop-blur dark:bg-slate-900/90 dark:ring-white/10">@include('store.card-swatches', ['onImage' => true])</div>
            </div>
        @endif
        @if ($actsAt === 'image')
            <div class="store-card-acts absolute end-2 top-2 z-[1] flex flex-col gap-1.5">@include('store.card-actions', ['t' => $t, 'fav' => $favBtn, 'quick' => $quickBtn])</div>
        @endif
        @if ($c['cart'] === 'image')
            {{-- زر السلة على أسفل الصورة بعرضها --}}
            <div class="store-card-overlay absolute inset-x-2 bottom-2">
                @if ($out && ! $carReq)
                    <button type="button" class="btn btn-ghost w-full !bg-white/95 !py-2 text-sm backdrop-blur dark:!bg-slate-900/95" data-notify="{{ $t['pid'] }}" data-notify-short aria-pressed="false">{{ $cartLabel }}</button>
                @elseif ($t['add'] && ! $carReq)
                    @include('store.stepper', ['id' => $t['add'], 'stock' => $t['stock'], 'label' => $cartLabel, 'attrs' => 'data-card-cart', 'addClass' => 'btn btn-primary w-full !py-2 text-sm',
                        'ctlClass' => 'btn btn-primary w-full justify-between !px-1 !py-1 text-sm', 'stepClass' => 'grid h-8 w-8 shrink-0 place-items-center rounded-full hover:bg-current/15'])
                @elseif ($t['add'])
                    <button type="button" class="btn btn-primary w-full !py-2 text-sm" data-add="{{ $t['add'] }}" data-stock="{{ $t['stock'] }}" data-card-cart><span data-card-cart-label>{{ $cartLabel }}</span></button>
                @else
                    <a href="{{ $t['url'] }}" class="btn btn-primary w-full !py-2 text-sm" data-card-cart data-product-link data-quick="{{ $t['pid'] }}"><span data-card-cart-label>{{ $cartLabel }}</span></a>
                @endif
            </div>
        @endif
    </div>
    <div @class(['store-card-body relative flex flex-1 flex-col p-3', 'items-center text-center' => $center])>
        @if ($actsAt === 'image')
            {{-- في عرض الصفوف ينتقل الزران إلى زاوية البطاقة الفارغة فلا يغطيان الاسم (BUG-5310) --}}
            <div class="store-card-acts store-card-acts-row absolute end-2 top-2 hidden gap-1">@include('store.card-actions', ['t' => $t, 'fav' => $favBtn, 'quick' => $quickBtn, 'inline' => true])</div>
        @endif
        @if ($t['brand'])<div class="max-w-full truncate text-[11px] uppercase tracking-wide text-slate-500">{{ $t['brand_label'] ?? $t['brand'] }}</div>@endif
        @if ($actsAt === 'name')
            <div class="flex w-full items-start gap-2">
                <a href="{{ $t['url'] }}" class="line-clamp-2 min-h-10 min-w-0 flex-1 {{ $center ? 'text-center' : 'text-start' }} text-sm font-medium leading-5 hover:underline" data-product-link>{{ $t['name'] }}</a>
                <div class="store-card-acts -mt-0.5 flex shrink-0 gap-1">@include('store.card-actions', ['t' => $t, 'fav' => $favBtn, 'quick' => $quickBtn, 'inline' => true])</div>
            </div>
        @else
            <a href="{{ $t['url'] }}" class="line-clamp-2 min-h-10 text-sm font-medium leading-5 hover:underline" data-product-link>{{ $t['name'] }}</a>
        @endif
        @if ($car && $car['specs'])
            <ul class="mt-1.5 flex flex-wrap gap-1 {{ $center ? 'justify-center' : '' }}" data-card-car>
                @foreach ($car['specs'] as $sp)<li class="inline-flex items-center gap-1 rounded-md bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-600 dark:bg-slate-800 dark:text-slate-300" title="{{ $sp['label'] }}">@include('vehicles._icon', ['i' => $sp['icon'], 'class' => 'h-3 w-3 shrink-0'])<span class="max-w-24 truncate">{{ $sp['value'] }}</span></li>@endforeach
            </ul>
        @endif
        {{-- عرض له تاريخ انتهاء (TAS-2976) --}}
        @if ($c['badge_limited'] && $was && ($t['offer_ends'] ?? null))<div class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-accent-600 dark:text-accent-400" data-badge="limited" title="{{ __('ينتهي :date', ['date' => \Illuminate\Support\Carbon::createFromTimestamp($t['offer_ends'], 'Asia/Riyadh')->translatedFormat('j F')]) }}">@include('store.icon', ['icon' => 'clock', 'class' => 'h-3.5 w-3.5'])<span>{{ __('خصم لفترة محدودة') }}</span></div>@endif
        @if ($rated)
            {{-- نجمة والمتوسط من 5 وبجوارها عدد التقييمات --}}
            <div class="mt-1 flex items-center gap-1 text-xs" data-card-rating aria-label="{{ __('التقييم :n من 5', ['n' => number_format($t['rating_avg'], 1)]) }}{{ $c['rating_count'] ? ' — '.__(':n تقييم', ['n' => $t['rating_count']]) : '' }}">
                <svg class="h-3.5 w-3.5 text-amber-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L10 14.8l-5.2 2.8 1-5.8L1.5 7.7l5.9-.8z"/></svg>
                <span class="font-semibold tabular-nums" aria-hidden="true">{{ number_format($t['rating_avg'], 1) }}</span>
                @if ($c['rating_count'])<span class="text-slate-500 tabular-nums" aria-hidden="true">({{ $t['rating_count'] }})</span>@endif
            </div>
        @endif
        @if ($swatches->isNotEmpty() && $swAt === 'below')
            @include('store.card-swatches')
        @endif
        <div @class(['mt-2 flex w-full items-center gap-2', 'justify-center' => $center && $c['cart'] !== 'icon'])>
            <div class="min-w-0 flex-1 font-bold tabular-nums" data-card-price-row>
                @if ($from)<span class="text-xs font-normal text-slate-500" data-card-from>{{ __('يبدأ من') }} </span>@endif<span data-card-price>{{ $money($price) }}</span> <span class="text-xs font-normal text-slate-500">{{ $cur }}</span>
                <s @class(['ms-1 text-xs font-normal text-slate-400', 'hidden' => ! $was]) data-card-was>{{ $was ? $money($was) : '' }}</s>
            </div>
            @if ($c['cart'] === 'icon')
                @if ($out && ! $carReq)
                    <button type="button" class="grid h-9 w-9 shrink-0 place-items-center rounded-full border border-slate-300 text-slate-600 hover:border-slate-500 dark:border-slate-600 dark:text-slate-300" data-notify="{{ $t['pid'] }}" data-notify-short aria-pressed="false" aria-label="{{ $cartLabel }}" title="{{ $cartLabel }}">{!! $bellIcon !!}</button>
                @elseif ($t['add'] && ! $carReq)
                    @include('store.stepper', ['id' => $t['add'], 'stock' => $t['stock'], 'label' => null, 'icon' => $cartIcon, 'aria' => $cartLabel, 'attrs' => 'data-card-cart',
                        'addClass' => 'grid h-9 w-9 shrink-0 place-items-center rounded-full bg-slate-900 text-white hover:opacity-90 dark:bg-white dark:text-slate-900',
                        'ctlClass' => 'inline-flex h-9 shrink-0 items-center rounded-full bg-slate-900 text-white dark:bg-white dark:text-slate-900', 'stepClass' => 'grid h-9 w-7 shrink-0 place-items-center rounded-full hover:bg-current/15'])
                @elseif ($t['add'])
                    <button type="button" class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-slate-900 text-white hover:opacity-90 dark:bg-white dark:text-slate-900" data-add="{{ $t['add'] }}" data-stock="{{ $t['stock'] }}" aria-label="{{ $cartLabel }}" title="{{ $cartLabel }}" data-card-cart>{!! $cartIcon !!}</button>
                @else
                    <a href="{{ $t['url'] }}" class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-slate-900 text-white hover:opacity-90 dark:bg-white dark:text-slate-900" aria-label="{{ $cartLabel }}" title="{{ $cartLabel }}" data-card-cart data-product-link data-quick="{{ $t['pid'] }}">{!! $cartIcon !!}</a>
                @endif
            @endif
        </div>
        @if ($sold || $free)
            <div @class(['mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-slate-500', 'justify-center' => $center])>
                @if ($sold)<span data-card-sold>{{ match (true) { $t['sold'] === 1 => __('تم شراؤه مرة واحدة'), $t['sold'] === 2 => __('تم شراؤه مرتين'), $t['sold'] <= 10 => __('تم شراؤه :n مرات', ['n' => $t['sold']]), default => __('تم شراؤه :n مرة', ['n' => number_format($t['sold'])]) } }}</span>@endif
                @if ($free)<span class="inline-flex items-center gap-1 font-medium text-emerald-700 dark:text-emerald-400" data-card-free><svg class="h-3.5 w-3.5 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h11v9H3zM14 9h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.5"/><circle cx="17" cy="17.5" r="1.5"/></svg>{{ __('شحن مجاني') }}</span>@endif
            </div>
        @endif
        @if ($cmpGroup)
            <label @class(['store-cmp mt-2 inline-flex w-fit cursor-pointer select-none items-center gap-1.5 text-xs text-slate-600 dark:text-slate-300', 'self-center' => $center])>
                <input type="checkbox" class="size-3.5 accent-slate-900 dark:accent-white" data-cmp="{{ $t['pid'] }}" data-cmp-g="{{ $cmpGroup }}" data-cmp-name="{{ $t['name'] }}" data-cmp-img="{{ $t['img'] }}">{{ __('قارن') }}
            </label>
        @endif
        @if ($c['cart'] !== 'icon')
            {{-- مع «أسفل الصورة» يظهر هذا الصف في عرض القائمة فقط، لأن الصورة فيه صغيرة --}}
            <div @class(['store-card-actions mt-auto w-full pt-3', 'hidden' => $c['cart'] === 'image'])>
                @if ($out && ! $carReq)
                    <button type="button" class="btn btn-ghost w-full !py-2 text-sm" data-notify="{{ $t['pid'] }}" data-notify-short aria-pressed="false">{{ $cartLabel }}</button>
                @elseif ($t['add'] && ! $carReq)
                    @include('store.stepper', ['id' => $t['add'], 'stock' => $t['stock'], 'label' => $cartLabel, 'attrs' => 'data-card-cart', 'addClass' => 'btn btn-primary w-full !py-2 text-sm',
                        'ctlClass' => 'btn btn-primary w-full justify-between !px-1 !py-1 text-sm', 'stepClass' => 'grid h-8 w-8 shrink-0 place-items-center rounded-full hover:bg-current/15'])
                @elseif ($t['add'])
                    <button type="button" class="btn btn-primary w-full !py-2 text-sm" data-add="{{ $t['add'] }}" data-stock="{{ $t['stock'] }}" data-card-cart><span data-card-cart-label>{{ $cartLabel }}</span></button>
                @else
                    <a href="{{ $t['url'] }}" class="btn {{ $carReq ? 'btn-primary' : 'btn-ghost' }} w-full !py-2 text-sm" data-card-cart data-product-link data-quick="{{ $t['pid'] }}"><span data-card-cart-label>{{ $cartLabel }}</span></a>
                @endif
            </div>
        @endif
    </div>
</article>
