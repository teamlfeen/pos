{{-- بطاقة المنتج كما يصممها التاجر (TAS-2841): التقييم، والمبيعات، والشارات، والشحن المجاني، وموضع زر السلة،
     والصورة الثانية عند المرور، والخيارات على البطاقة (دوائر ألوان أو أزرار مقاسات تغيّر الصورة والسعر) --}}
@php
    $c = $card ?? \App\Models\OnlineStore::cardDesign([]);
    $out = $t['stock'] !== null && $t['stock'] <= 0;
    $money = fn ($v) => number_format((float) $v, 2);
    $offer = $t['offer'] ?? null;
    $price = $offer ?? $t['price'];
    $was = $offer !== null && $t['price'] > $offer ? $t['price'] : null;
    $pct = $was ? (int) round((1 - $offer / $was) * 100) : 0;
    $isNew = ($t['created'] ?? 0) >= now()->subDays(\App\Models\OnlineStore::CARD_NEW_DAYS)->timestamp;
    $rated = $c['rating'] && ($reviewsOn ?? false) && ($t['rating_count'] ?? 0) > 0;
    $sold = $c['sold'] && ($t['sold'] ?? 0) >= $c['sold_min'];
    $free = $c['free_ship'] && ($freeOver ?? null) !== null && $price >= $freeOver && ! $out;
    $from = $c['from'] && $t['price_max'] > $t['price'];
    $center = $c['align'] === 'center';
    $radius = ['none' => 'rounded-none', 'md' => 'rounded-lg', 'lg' => 'rounded-2xl'][$c['radius']];
    $shadow = ['none' => '', 'hover' => 'hover:shadow-lg', 'always' => 'shadow-md hover:shadow-lg'][$c['shadow']];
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

    $pre = $t['pre'] ?? null; // طلب مسبق (TAS-2878)
    $cartLabel = $out ? __('نبّهني عند التوفر') : ($t['add'] ? ($pre ? __('اطلب مسبقًا') : __('أضف للسلة')) : __('اختر الخيارات'));
    $cartIcon = '<svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6.2"/><circle cx="10" cy="20.5" r="1"/><circle cx="17" cy="20.5" r="1"/></svg>';
    $bellIcon = '<svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10.3 21a1.9 1.9 0 0 0 3.4 0"/></svg>';
@endphp
<article @class(['store-card group relative flex flex-col overflow-hidden border border-slate-200 bg-white transition dark:border-slate-800 dark:bg-slate-900', $radius, $shadow]) data-tile="{{ $t['key'] }}" data-cart="{{ $c['cart'] }}"
    @if ($swatches->isNotEmpty()) data-card-variants="{{ json_encode($variants->map(fn ($v) => ['id' => $v['id'], 'img' => $v['img'], 'price' => $money($v['offer'] ?? $v['price']), 'was' => ($v['offer'] ?? null) !== null && $v['price'] > $v['offer'] ? $money($v['price']) : null, 'stock' => $v['stock'], 'url' => $v['url'], 'add' => $oneOption ? $v['add'] : null])->keyBy('id'), JSON_UNESCAPED_UNICODE) }}" @endif>
    <div @class(['store-card-media relative bg-white dark:bg-slate-800', $ratio])>
        <a href="{{ $t['url'] }}" class="absolute inset-0 block overflow-hidden" tabindex="-1" aria-hidden="true">
            @if ($t['img'])
                <img src="{{ $t['img'] }}" alt="" loading="lazy" @class(['store-card-img h-full w-full object-contain p-3 transition duration-300', 'group-hover:scale-105' => ! $img2, 'group-hover:opacity-0' => $img2]) data-card-img>
                @if ($img2)<img src="{{ $img2 }}" alt="" loading="lazy" class="store-card-img2 absolute inset-0 h-full w-full object-contain p-3 opacity-0 transition duration-300 group-hover:opacity-100" data-card-img2>@endif
            @else
                <span class="store-card-ph flex h-full w-full items-center justify-center text-5xl font-bold text-slate-200 dark:text-slate-700">{{ mb_substr(trim($t['name']), 0, 1) }}</span>
            @endif
        </a>
        <div class="pointer-events-none absolute start-2 top-2 flex flex-col items-start gap-1" data-card-badges>
            @if ($out)
                @if ($c['badge_out'])<span class="rounded-full bg-slate-900/80 px-2 py-0.5 text-[11px] font-medium text-white">{{ __('نفدت الكمية') }}</span>@endif
            @else
                @if ($pre)<span class="rounded-full bg-slate-900 px-2 py-0.5 text-[11px] font-semibold text-white dark:bg-white dark:text-slate-900" data-badge="preorder">{{ __('طلب مسبق') }}@if ($pre['eta_label']) · {{ $pre['eta_label'] }}@endif</span>@endif
                @if ($c['badge_sale'] && $pct > 0)<span class="rounded-full bg-accent-600 px-2 py-0.5 text-[11px] font-bold text-on-accent tabular-nums" data-badge="sale">{{ __('خصم :n٪', ['n' => $pct]) }}</span>@endif
                @if ($c['badge_new'] && $isNew)<span class="rounded-full bg-slate-900 px-2 py-0.5 text-[11px] font-medium text-white dark:bg-white dark:text-slate-900" data-badge="new">{{ __('جديد') }}</span>@endif
                @if (! $pre && $t['stock'] !== null && $t['stock'] <= 5)<span class="rounded-full bg-white/90 px-2 py-0.5 text-[11px] font-medium text-slate-700 ring-1 ring-slate-200 dark:bg-slate-900/90 dark:text-slate-200 dark:ring-slate-700">{{ __('كمية محدودة') }}</span>@endif
            @endif
        </div>
        @if ($c['cart'] === 'image')
            {{-- زر السلة على أسفل الصورة بعرضها --}}
            <div class="store-card-overlay absolute inset-x-2 bottom-2">
                @if ($out)
                    <button type="button" class="btn btn-ghost w-full !bg-white/95 !py-2 text-sm backdrop-blur dark:!bg-slate-900/95" data-notify="{{ $t['pid'] }}" data-notify-short aria-pressed="false">{{ $cartLabel }}</button>
                @elseif ($t['add'])
                    <button type="button" class="btn btn-primary w-full !py-2 text-sm" data-add="{{ $t['add'] }}" data-stock="{{ $t['stock'] }}" data-card-cart><span data-card-cart-label>{{ $cartLabel }}</span></button>
                @else
                    <a href="{{ $t['url'] }}" class="btn btn-primary w-full !py-2 text-sm" data-card-cart><span data-card-cart-label>{{ $cartLabel }}</span></a>
                @endif
            </div>
        @endif
    </div>
    @if (isset($t['pid']) && ($c['fav'] || ($quickView ?? false)))
        <div class="absolute end-2 top-2 z-[1] flex flex-col gap-1.5">
            @if ($c['fav'])
                <button type="button" data-fav="{{ $t['pid'] }}" aria-pressed="false" aria-label="{{ __('أضف إلى المفضلة') }}" class="fav-btn grid h-9 w-9 place-items-center rounded-full bg-white/90 text-slate-500 shadow-sm ring-1 ring-slate-200 backdrop-blur transition hover:text-slate-900 dark:bg-slate-900/90 dark:text-slate-400 dark:ring-slate-700 dark:hover:text-white">
                    <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20s-7-4.4-9.2-8.6C1.2 8.3 3 4.5 6.6 4.5c2.1 0 3.5 1.2 5.4 3.2 1.9-2 3.3-3.2 5.4-3.2 3.6 0 5.4 3.8 3.8 6.9C19 15.6 12 20 12 20z"/></svg>
                </button>
            @endif
            @if ($quickView ?? false)
                {{-- العرض السريع (TAS-2817): بيانات المنتج وخياراته في نافذة تُحمَّل عند الضغط --}}
                <button type="button" data-quick="{{ $t['pid'] }}" class="grid h-9 w-9 place-items-center rounded-full bg-white/90 text-slate-500 shadow-sm ring-1 ring-slate-200 backdrop-blur transition hover:text-slate-900 dark:bg-slate-900/90 dark:text-slate-400 dark:ring-slate-700 dark:hover:text-white" aria-label="{{ __('عرض سريع: :name', ['name' => $t['name']]) }}" title="{{ __('عرض سريع') }}" aria-haspopup="dialog">
                    <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/></svg>
                </button>
            @endif
        </div>
    @endif
    <div @class(['store-card-body flex flex-1 flex-col p-3', 'items-center text-center' => $center])>
        @if ($t['brand'])<div class="max-w-full truncate text-[11px] uppercase tracking-wide text-slate-500">{{ $t['brand'] }}</div>@endif
        <a href="{{ $t['url'] }}" class="line-clamp-2 min-h-10 text-sm font-medium leading-5 hover:underline">{{ $t['name'] }}</a>
        @if ($rated)
            {{-- نجمة والمتوسط من 5 وبجوارها عدد التقييمات --}}
            <div class="mt-1 flex items-center gap-1 text-xs" data-card-rating aria-label="{{ __('التقييم :n من 5', ['n' => number_format($t['rating_avg'], 1)]) }}{{ $c['rating_count'] ? ' — '.__(':n تقييم', ['n' => $t['rating_count']]) : '' }}">
                <svg class="h-3.5 w-3.5 text-amber-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L10 14.8l-5.2 2.8 1-5.8L1.5 7.7l5.9-.8z"/></svg>
                <span class="font-semibold tabular-nums" aria-hidden="true">{{ number_format($t['rating_avg'], 1) }}</span>
                @if ($c['rating_count'])<span class="text-slate-500 tabular-nums" aria-hidden="true">({{ $t['rating_count'] }})</span>@endif
            </div>
        @endif
        @if ($swatches->isNotEmpty())
            <div @class(['mt-2 flex flex-wrap items-center gap-1.5', 'justify-center' => $center]) role="radiogroup" aria-label="{{ $optName }}" data-card-swatches>
                @foreach ($swatches->take(5) as $s)
                    @php $sOut = $s['v']['stock'] !== null && $s['v']['stock'] <= 0; @endphp
                    @if (! $s['color'] && $imgSwatch && $s['v']['img'])
                        {{-- لون بلا اسم معروف وله صورة: مصغرة الصورة في الدائرة --}}
                        <button type="button" role="radio" aria-checked="false" data-swatch="{{ $s['v']['id'] }}" title="{{ $s['val'] }}" aria-label="{{ $s['val'] }}{{ $sOut ? ' — '.__('نفدت الكمية') : '' }}"
                            @class(['store-swatch h-6 w-6 overflow-hidden rounded-full bg-white ring-1 ring-slate-300 ring-offset-2 ring-offset-white transition aria-checked:ring-2 aria-checked:ring-slate-900 dark:ring-slate-600 dark:ring-offset-slate-900 dark:aria-checked:ring-white', 'opacity-40' => $sOut])><img src="{{ $s['v']['img'] }}" alt="" loading="lazy" class="h-full w-full object-cover"></button>
                    @elseif ($s['color'])
                        <button type="button" role="radio" aria-checked="false" data-swatch="{{ $s['v']['id'] }}" title="{{ $s['val'] }}" aria-label="{{ $s['val'] }}{{ $sOut ? ' — '.__('نفدت الكمية') : '' }}"
                            @class(['store-swatch h-5 w-5 rounded-full ring-1 ring-slate-300 ring-offset-2 ring-offset-white transition aria-checked:ring-2 aria-checked:ring-slate-900 dark:ring-slate-600 dark:ring-offset-slate-900 dark:aria-checked:ring-white', 'opacity-40' => $sOut]) style="background: {{ $s['color'] }}"></button>
                    @else
                        <button type="button" role="radio" aria-checked="false" data-swatch="{{ $s['v']['id'] }}" @class(['min-w-8 rounded-md border border-slate-300 px-1.5 py-0.5 text-[11px] font-medium transition aria-checked:border-slate-900 aria-checked:bg-slate-900 aria-checked:text-white dark:border-slate-600 dark:aria-checked:border-white dark:aria-checked:bg-white dark:aria-checked:text-slate-900', 'text-slate-400 line-through' => $sOut])>{{ $s['val'] }}</button>
                    @endif
                @endforeach
                @if ($swatches->count() > 5)<a href="{{ $t['url'] }}" class="text-[11px] font-semibold text-slate-500 hover:underline" aria-label="{{ __('خيارات أخرى: :n', ['n' => $swatches->count() - 5]) }}"><bdi dir="ltr">+{{ $swatches->count() - 5 }}</bdi></a>@endif
            </div>
        @endif
        <div @class(['mt-2 flex w-full items-center gap-2', 'justify-center' => $center && $c['cart'] !== 'icon'])>
            <div class="min-w-0 flex-1 font-bold tabular-nums" data-card-price-row>
                @if ($from)<span class="text-xs font-normal text-slate-500" data-card-from>{{ __('يبدأ من') }} </span>@endif<span data-card-price>{{ $money($price) }}</span> <span class="text-xs font-normal text-slate-500">{{ $cur }}</span>
                <s @class(['ms-1 text-xs font-normal text-slate-400', 'hidden' => ! $was]) data-card-was>{{ $was ? $money($was) : '' }}</s>
            </div>
            @if ($c['cart'] === 'icon')
                @if ($out)
                    <button type="button" class="grid h-9 w-9 shrink-0 place-items-center rounded-full border border-slate-300 text-slate-600 hover:border-slate-500 dark:border-slate-600 dark:text-slate-300" data-notify="{{ $t['pid'] }}" data-notify-short aria-pressed="false" aria-label="{{ $cartLabel }}" title="{{ $cartLabel }}">{!! $bellIcon !!}</button>
                @elseif ($t['add'])
                    <button type="button" class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-slate-900 text-white hover:opacity-90 dark:bg-white dark:text-slate-900" data-add="{{ $t['add'] }}" data-stock="{{ $t['stock'] }}" aria-label="{{ $cartLabel }}" title="{{ $cartLabel }}" data-card-cart>{!! $cartIcon !!}</button>
                @else
                    <a href="{{ $t['url'] }}" class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-slate-900 text-white hover:opacity-90 dark:bg-white dark:text-slate-900" aria-label="{{ $cartLabel }}" title="{{ $cartLabel }}" data-card-cart>{!! $cartIcon !!}</a>
                @endif
            @endif
        </div>
        @if ($sold || $free)
            <div @class(['mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-slate-500', 'justify-center' => $center])>
                @if ($sold)<span data-card-sold>{{ match (true) { $t['sold'] === 1 => __('تم شراؤه مرة واحدة'), $t['sold'] === 2 => __('تم شراؤه مرتين'), $t['sold'] <= 10 => __('تم شراؤه :n مرات', ['n' => $t['sold']]), default => __('تم شراؤه :n مرة', ['n' => number_format($t['sold'])]) } }}</span>@endif
                @if ($free)<span class="inline-flex items-center gap-1 font-medium text-emerald-700 dark:text-emerald-400" data-card-free><svg class="h-3.5 w-3.5 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h11v9H3zM14 9h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.5"/><circle cx="17" cy="17.5" r="1.5"/></svg>{{ __('شحن مجاني') }}</span>@endif
            </div>
        @endif
        @if ($c['cart'] !== 'icon')
            {{-- مع «أسفل الصورة» يظهر هذا الصف في عرض القائمة فقط، لأن الصورة فيه صغيرة --}}
            <div @class(['store-card-actions mt-auto w-full pt-3', 'hidden' => $c['cart'] === 'image'])>
                @if ($out)
                    <button type="button" class="btn btn-ghost w-full !py-2 text-sm" data-notify="{{ $t['pid'] }}" data-notify-short aria-pressed="false">{{ $cartLabel }}</button>
                @elseif ($t['add'])
                    <button type="button" class="btn btn-primary w-full !py-2 text-sm" data-add="{{ $t['add'] }}" data-stock="{{ $t['stock'] }}" data-card-cart><span data-card-cart-label>{{ $cartLabel }}</span></button>
                @else
                    <a href="{{ $t['url'] }}" class="btn btn-ghost w-full !py-2 text-sm" data-card-cart><span data-card-cart-label>{{ $cartLabel }}</span></a>
                @endif
            </div>
        @endif
    </div>
</article>
