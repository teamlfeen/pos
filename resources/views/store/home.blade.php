@extends('store.layout')
@php
    $sections = collect($design['sections'])->where('on', true);
    // أقسام المحرر المرئي المضافة (TAS-3757): تظهر في مكانها من الترتيب، وفي المحرر يُعرَّف كل قسم بعنصر يحيط به
    $tbHome = $themeBlocks['blocks'] ?? [];
    $tsEdit = (bool) \App\Services\StoreThemes::editing();
    $sections = $sections->filter(fn ($s) => ! isset($s['block']) || isset($tbHome[$s['key']]));
    // أشرطة الإعلان والبنرات الظاهرة الآن فقط (TAS-2802: لكل منها مدة بتوقيت الرياض)
    $bars = $sections->contains('key', 'announcement') ? $store->liveAnnouncements($design) : [];
    $rotate = $design['announce_mode'] === 'rotate' && count($bars) > 1;
    $banners = $store->liveBanners($design);
    $r = fn ($name, $params = []) => \App\Support\StoreDomain::route('store.'.$name, [$store->slug, ...$params]);
@endphp
@section('title', $store->title().($store->tagline ? ' — '.$store->tagline : ''))
@section('canonical', \App\Support\StoreDomain::route('store.show', $store->slug))

@section('announcement')
    @if ($bars)
        {{-- أشرطة الإعلان (TAS-2802): بعرض الشاشة أو حبة مستديرة، وزر دعوة لكل شريط، وإغلاق يتذكره المتصفح حتى يتغير النص (TAS-2832) --}}
        @php
            $inset = $design['announce_shape'] === 'inset';
            $anKey = 'store-an:'.$store->slug.':'.substr(md5(json_encode(array_column($bars, 'text'))), 0, 8);
        @endphp
        <div @class(['store-announce relative', 'px-2 pt-2 sm:px-4' => $inset]) data-section="announcement" data-announce-mode="{{ $rotate ? 'rotate' : 'stack' }}" data-announce-shape="{{ $design['announce_shape'] }}" @if ($design['announce_close']) data-announce-key="{{ $anKey }}" @endif>
            @if ($design['announce_close'])<script>if (localStorage.getItem(@js($anKey))) document.currentScript.parentElement.hidden = true;</script>@endif
            @foreach ($bars as $i => $a)
                @php
                    $text = app()->isLocale('en') && filled($a['text_en']) ? $a['text_en'] : $a['text'];
                    $cta = filled($a['link']) ? (app()->isLocale('en') && filled($a['cta_en'] ?? null) ? $a['cta_en'] : ($a['cta'] ?? null)) : null;
                    $fg = $a['bg'] ? ($a['fg'] ?? \App\Support\CustomTheme::onColor($a['bg'])) : null;
                @endphp
                <div @class(['store-announce__bar flex min-h-10 items-center justify-center gap-3 px-10 py-2 text-center text-sm font-medium', 'bg-brand-600 text-on-brand' => ! $a['bg'] && $a['tone'] !== 'accent', 'bg-accent-600 text-on-accent' => ! $a['bg'] && $a['tone'] === 'accent', 'rounded-2xl' => $inset, 'mt-2' => $inset && $i && ! $rotate]) @if ($a['bg']) style="background:{{ $a['bg'] }};color:{{ $fg }}" @endif data-announce="{{ $i }}" @if ($rotate && $i) hidden @endif>
                    @if ($cta)
                        <span>{{ $text }}</span>
                        <a href="{{ $a['link'] }}" @class(['shrink-0 rounded-full px-3.5 py-1 text-xs font-bold', 'bg-white text-slate-900' => ! $a['bg']]) @if ($a['bg']) style="background:{{ $fg }};color:{{ $a['bg'] }}" @endif data-announce-cta>{{ $cta }}</a>
                    @elseif (filled($a['link']))<a href="{{ $a['link'] }}" class="underline-offset-4 hover:underline">{{ $text }}</a>
                    @else{{ $text }}@endif
                </div>
            @endforeach
            @if ($design['announce_close'])
                <button type="button" @class(['absolute top-1/2 grid size-7 -translate-y-1/2 place-items-center rounded-full bg-black/20 text-white hover:bg-black/30', 'end-2' => ! $inset, 'end-4 sm:end-6 mt-1' => $inset]) aria-label="{{ __('إغلاق الإعلان') }}" data-announce-close
                    onclick="localStorage.setItem(@js($anKey), 1); this.closest('[data-section=announcement]').hidden = true">
                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            @endif
        </div>
    @endif
@endsection

@section('content')
    <div class="store-stack space-y-10">
    @foreach ($sections as $s)
        @if ($tsEdit)<div data-ts="{{ $s['key'] }}" style="display:contents">@endif
        @switch($s['key'])
            @case('banners')
                <section data-section="banners">
                    @php
                        // الواجهة الرئيسية (TAS-2923): حين لا توجد بنرات، أو دائمًا فوقها، أو مخفية
                        $intro = $design['intro'];
                        $introFirst = $intro['show'] === 'always' || ($intro['show'] === 'auto' && ! count($banners));
                        $device = \App\Models\OnlineStore::viewDevice();
                        $perks = \App\Services\StoreLook::perkTexts($store, $design['perks'], $zones, $cur);
                    @endphp
                    @if ($introFirst)@include('store.intro')@endif
                    @if (count($banners))
                        @php
                            // مقاس البنر وشكله (TAS-2802): الارتفاع لكل شاشة بمتغيرين، و«تلقائي» = نسبة الصورة نفسها بلا قص ولا فراغ (TAS-3765)
                            $hero = $design['hero'];
                            $heroH = fn ($screen) => $hero[$screen] === 'full' ? 'calc(100svh - 4rem'.($screen === 'mobile' ? ' - var(--bnav-h, 0px)' : ($design['catrow']['menu'] === 'bar' ? ' - 2.75rem - 1px' : '')).')' : \App\Models\OnlineStore::heroPx($hero, $screen).'px';
                            $heroImg = [
                                $hero['mobile'] === 'auto' ? 'h-auto' : 'h-[var(--hero-m)]',
                                $hero['desktop'] === 'auto' ? 'sm:h-auto' : 'sm:h-[var(--hero-d)]',
                                $hero['fit'] === 'contain' ? 'object-contain' : 'object-cover',
                                ['top' => 'object-top', 'center' => 'object-center', 'bottom' => 'object-bottom'][$hero['position']],
                                'bg-slate-100 dark:bg-slate-900' => $hero['fit'] === 'contain' && ! $hero['bg'],
                            ];
                            $heroVars = collect(['mobile' => '--hero-m', 'desktop' => '--hero-d'])->filter(fn ($v, $k) => $hero[$k] !== 'auto')->map(fn ($v, $k) => $v.':'.$heroH($k))->implode(';')
                                .($hero['fit'] === 'contain' && $hero['bg'] ? ';--hero-bg:'.$hero['bg'] : '');
                            // النقاط والأسهم (TAS-3771): فوق الصورة (والنص يرتفع فوق النقاط فلا تغطيه)، أو تحت البنر، أو مخفية
                            $many = count($banners) > 1;
                            $navOver = $many && $hero['dots'] === 'over';
                            $navBelow = $many && in_array('below', [$hero['dots'], $hero['arrows']], true);
                            $dotBtn = fn ($i, $tone) => '<button type="button" class="h-2 w-2 rounded-full '.$tone.' aria-[current=true]:w-5" data-dot="'.$i.'" aria-label="'.e(__('البنر :n', ['n' => $i + 1])).'"></button>';
                            $arrowBtn = fn ($dir, $cls) => '<button type="button" class="'.$cls.'" data-hero-'.$dir.' aria-label="'.e($dir === 'prev' ? __('البنر السابق') : __('البنر التالي')).'"><svg class="h-5 w-5 '.($dir === 'prev' ? 'ltr:rotate-180' : 'rtl:rotate-180').'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>';
                        @endphp
                        <div @class(['store-hero relative overflow-hidden', 'mt-3' => $introFirst, ['none' => 'rounded-none', 'sm' => 'rounded-lg', 'md' => 'rounded-2xl', 'lg' => 'rounded-3xl'][$hero['radius']], '-mx-4 lg:-mx-8 2xl:-mx-12' => $hero['width'] === 'full']) id="hero" style="{{ $heroVars }}"
                            data-hero-mobile="{{ $hero['mobile'] }}" data-hero-desktop="{{ $hero['desktop'] }}" data-hero-fit="{{ $hero['fit'] }}" data-hero-width="{{ $hero['width'] }}" data-hero-cols="{{ $hero['cols'] }}" data-hero-interval="{{ $hero['interval'] }}">
                            <div @class(['flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none]', 'gap-3' => $hero['cols'] > 1, 'items-start' => in_array('auto', [$hero['mobile'], $hero['desktop']], true)]) id="heroTrack" @if ($hero['cols'] > 1) style="--bcols:{{ $hero['cols'] }}" @endif>
                                @foreach ($banners as $i => $b)
                                    @php $tag = filled($b['link'] ?? null) ? 'a' : 'div'; @endphp
                                    <{{ $tag }} @if ($tag === 'a') href="{{ $b['link'] }}" @endif @class(['relative block w-full shrink-0', 'snap-center' => $hero['cols'] === 1, 'snap-start w-[calc((100%-(var(--bcols)-1)*0.75rem)/var(--bcols))] overflow-hidden rounded-[inherit]' => $hero['cols'] > 1, 'max-sm:!w-full' => $hero['cols'] > 1 && $device !== 'mobile'])>
                                        {{-- صورة خاصة بالجوال (TAS-3771) تختارها الشاشة الضيقة نفسها، فتعمل في أي متصفح وأي جهاز --}}
                                        <picture class="contents">
                                            @if (filled($b['mobile_image'] ?? null))<source media="(max-width: 639px)" srcset="{{ $store->bannerUrl($b['mobile_image']) }}">@endif
                                            <img src="{{ $store->bannerUrl($b['image']) }}" alt="{{ $b['title'] ?? $store->title() }}" @class(['store-hero__img block w-full', ...$heroImg]) @if ($hero['fit'] === 'contain' && $hero['bg']) style="background:var(--hero-bg)" @endif @if ($i) loading="lazy" @endif>
                                        </picture>
                                        @if (filled($b['title'] ?? null) || filled($b['subtitle'] ?? null))
                                            <span @class(['absolute inset-0 flex flex-col justify-end bg-gradient-to-t from-black/60 via-black/10 to-transparent p-5 text-white sm:p-10', 'pb-10 sm:pb-14' => $navOver])>
                                                @if (filled($b['title'] ?? null))<span class="text-2xl font-bold sm:text-4xl">{{ $b['title'] }}</span>@endif
                                                @if (filled($b['subtitle'] ?? null))<span class="mt-1 text-sm opacity-90 sm:text-lg">{{ $b['subtitle'] }}</span>@endif
                                            </span>
                                        @endif
                                    </{{ $tag }}>
                                @endforeach
                            </div>
                            @if ($navOver)
                                <div class="absolute inset-x-0 bottom-3 flex justify-center gap-1.5" data-hero-dots="over">@foreach ($banners as $i => $b){!! $dotBtn($i, 'bg-white/60 aria-[current=true]:bg-white') !!}@endforeach</div>
                            @endif
                            @if ($many && $hero['arrows'] === 'over')
                                {!! $arrowBtn('prev', 'absolute start-3 top-1/2 -translate-y-1/2 rounded-full bg-black/35 p-2 text-white backdrop-blur hover:bg-black/55') !!}
                                {!! $arrowBtn('next', 'absolute end-3 top-1/2 -translate-y-1/2 rounded-full bg-black/35 p-2 text-white backdrop-blur hover:bg-black/55') !!}
                            @endif
                        </div>
                        @if ($navBelow)
                            <div class="mt-3 flex items-center justify-center gap-3" data-hero-nav="below">
                                @if ($hero['arrows'] === 'below'){!! $arrowBtn('prev', 'rounded-full border border-slate-300 p-1.5 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800') !!}@endif
                                @if ($hero['dots'] === 'below')<div class="flex gap-1.5" data-hero-dots="below">@foreach ($banners as $i => $b){!! $dotBtn($i, 'bg-slate-300 aria-[current=true]:bg-slate-900 dark:bg-slate-700 dark:aria-[current=true]:bg-white') !!}@endforeach</div>@endif
                                @if ($hero['arrows'] === 'below'){!! $arrowBtn('next', 'rounded-full border border-slate-300 p-1.5 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800') !!}@endif
                            </div>
                        @endif
                    @endif
                    @if ($perks)
                        {{-- عبارات الخدمات (TAS-2923): عبارات التاجر ثم التلقائية التي لم يخفها --}}
                        @php $pk = $design['perks']; @endphp
                        <div @class(['mt-3 flex flex-wrap items-center gap-2 text-xs text-slate-600 dark:text-slate-300', 'justify-center' => $pk['align'] === 'center', 'justify-end' => $pk['align'] === 'end']) data-perks="{{ $pk['style'] }}">
                            @foreach ($perks as $n => $text)
                                @if ($pk['style'] === 'plain')
                                    @if ($n)<span class="h-3 w-px bg-current opacity-30" aria-hidden="true"></span>@endif<span data-perk>{{ $text }}</span>
                                @else
                                    <span class="rounded-full border border-slate-300 bg-white px-3 py-1.5 dark:border-slate-700 dark:bg-slate-900" data-perk>{{ $text }}</span>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </section>
                @break

            @case('promos')
                {{-- البنرات الإعلانية للرئيسية (TAS-2838) --}}
                @php $promos = \App\Services\StoreBanners::live($store, 'home'); @endphp
                @if ($promos->isNotEmpty())
                    <section data-section="promos">@include('store.promo-banners', ['place' => 'home', 'class' => $promos->count() > 1 ? 'sm:grid-cols-2' : ''])</section>
                @endif
                @break

            @case('categories')
                @php
                    // قسم «الأقسام» (TAS-2785 وTAS-2788): ترتيب التاجر وإظهاره، والرئيسية فقط أو مع الفروع، بقالب ولون يختارهما
                    $row = $design['catrow'];
                    $setup = collect($row['items'])->keyBy('cat');
                    $rowCats = collect($cats)->when(! $row['subs'], fn ($c) => $c->where('parent', ''))->filter(fn ($c) => $setup[$c['cat']]['on'] ?? true)
                        ->sortBy(fn ($c) => ($i = $setup->keys()->search($c['cat'])) === false ? 1000 : $i)->values();
                    $shape = ['circle' => 'rounded-full', 'rounded' => 'rounded-2xl', 'square' => 'rounded-none', 'wide' => 'rounded-xl'][$row['shape']];
                    // المستطيل (TAS-3764) أفقي 3:2 وأعرض في الصف، وباقي الأشكال مربعة
                    $wide = $row['shape'] === 'wide';
                    $layout = $row['layout'];
                    // overlay والشبكة بطاقات مستطيلة، فالدائرة فيها حواف مستديرة
                    $cardShape = $layout === 'row' || $wide ? $shape : ($row['shape'] === 'square' ? 'rounded-none' : 'rounded-2xl');
                    $width = ($wide ? ['sm' => 'w-28 sm:w-36', 'md' => 'w-36 sm:w-48', 'lg' => 'w-44 sm:w-60'] : ['sm' => 'w-20 sm:w-24', 'md' => 'w-24 sm:w-32', 'lg' => 'w-28 sm:w-40'])[$row['size']];
                    $cols = $layout === 'overlay' || $wide
                        ? ['sm' => 'grid-cols-2 sm:grid-cols-4 lg:grid-cols-6', 'md' => 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4', 'lg' => 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3'][$row['size']]
                        : ['sm' => 'grid-cols-3 sm:grid-cols-5 lg:grid-cols-8', 'md' => 'grid-cols-2 sm:grid-cols-4 lg:grid-cols-6', 'lg' => 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4'][$row['size']];
                    // لون البطاقة، ولون النص المقروء عليه حين يختاره التاجر
                    $tone = ['plain' => 'border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900', 'soft' => 'bg-slate-100 dark:bg-slate-800', 'brand' => 'bg-brand-600 text-on-brand', 'custom' => '', 'none' => 'bg-transparent'][$row['tone']];
                    $toneStyle = '';
                    if ($row['tone'] === 'custom') {
                        [$cr, $cg, $cb] = sscanf($row['color'], '#%02x%02x%02x');
                        $toneStyle = 'background-color: '.$row['color'].'; color: '.((0.299 * $cr + 0.587 * $cg + 0.114 * $cb) > 150 ? '#18181b' : '#ffffff');
                    }
                    // الصورة تملأ الشكل كله أو تظهر كاملة بهامش (TAS-2922)، وبلا صورة: الشعار مقصوصًا يملأ الشكل (بهامش إن كان عريضًا)
                    $imgFit = $row['fit'] === 'contain' ? 'object-contain p-[10%]' : 'object-cover';
                    $logoFill = $est->logoFill();
                    $countText = fn ($n) => app()->isLocale('en') ? $n.' '.($n == 1 ? 'item' : 'items') : $n.' منتج';
                @endphp
                @if ($rowCats->count() > 1)
                @php $mid = $row['align'] === 'center'; @endphp
                <section class="store-cats-section" data-section="categories" data-catrow data-layout="{{ $layout }}" data-tone="{{ $row['tone'] }}" data-align="{{ $row['align'] }}">
                    {{-- في الوسط (#76): العنوان في المنتصف والعدّاد والأسهم في طرفه --}}
                    <div @class(['mb-4 flex items-center gap-3', 'justify-between' => ! $mid, 'relative flex-col justify-center text-center sm:flex-row' => $mid])>
                        <div class="min-w-0"><h2 class="store-h text-xl font-bold">{{ $s['title'] }}</h2>@if ($s['subtitle'])<p class="mt-1 text-sm text-slate-500 dark:text-slate-400" data-sec-sub>{{ $s['subtitle'] }}</p>@endif</div>
                        @if ($row['arrows'] && $layout === 'row')
                            <div @class(['flex items-center gap-2', 'sm:absolute sm:end-0' => $mid]) data-cr-nav hidden>
                                <span class="text-xs text-slate-500 tabular-nums" data-cr-count data-tpl="{{ __(':from–:to من :total') }}" aria-live="polite"></span>
                                <button type="button" class="grid size-8 place-items-center rounded-full border border-slate-300 bg-white transition hover:border-slate-900 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-white" data-cr-step="-1" aria-label="{{ __('السابق') }}"><svg class="h-4 w-4 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
                                <button type="button" class="grid size-8 place-items-center rounded-full border border-slate-300 bg-white transition hover:border-slate-900 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-white" data-cr-step="1" aria-label="{{ __('التالي') }}"><svg class="h-4 w-4 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
                            </div>
                        @elseif ($layout !== 'row')
                            <button type="button" @class(['text-sm font-medium text-slate-500 hover:underline', 'sm:absolute sm:end-0' => $mid]) data-cat-search-open aria-haspopup="dialog" aria-controls="catSearch">{{ __('بحث متقدم في الأقسام') }}</button>
                        @endif
                    </div>
                    @if ($layout === 'chips')
                        <ul @class(['flex flex-wrap gap-2', 'justify-center' => $mid]) role="list">
                            @foreach ($rowCats as $c)
                                <li class="store-cat-card" data-cr-item><a href="{{ $r('products', ['c' => $c['cat']]) }}" class="flex items-center gap-2 rounded-full py-1.5 pe-4 ps-1.5 text-sm font-medium transition hover:opacity-85 {{ $row['tone'] === 'none' ? '' : 'hover:shadow-md' }} {{ $tone }}" @if ($toneStyle) style="{{ $toneStyle }}" @endif>
                                    @include('store.cat-thumb', ['c' => $c, 'class' => 'size-8 rounded-full', 'fit' => $row['fit']])
                                    <span class="store-cat-name">{{ $c['name'] }}</span>@if ($row['count'])<span class="store-cat-count text-xs opacity-70 tabular-nums">{{ $c['count'] }}</span>@endif
                                </a></li>
                            @endforeach
                        </ul>
                    @elseif ($layout === 'overlay')
                        <ul class="grid gap-3 sm:gap-4 {{ $cols }}" role="list">
                            @foreach ($rowCats as $c)
                                <li class="store-cat-card" data-cr-item><a href="{{ $r('products', ['c' => $c['cat']]) }}" class="group relative block aspect-[4/3] overflow-hidden {{ $cardShape }} {{ $tone }}" @if ($toneStyle) style="{{ $toneStyle }}" @endif>
                                    @if ($c['img'])<img src="{{ $c['img'] }}" alt="" loading="lazy" class="store-cat-img absolute inset-0 h-full w-full {{ $imgFit }} transition duration-300 group-hover:scale-105" data-cr-image data-fb="{{ mb_substr($c['name'], 0, 1) }}" data-fb-class="store-cat-img absolute inset-0 grid place-items-center pb-10 text-6xl font-extrabold opacity-20 sm:text-7xl">
                                    @elseif ($c['icon'])<span class="store-cat-img absolute inset-0 grid place-items-center pb-10 [&>svg]:max-h-16 [&>svg]:max-w-16" aria-hidden="true">{!! $c['icon'] !!}</span>
                                    @elseif ($logoFill)<img src="{{ $logoFill['url'] }}" alt="" loading="lazy" @class(['store-cat-img absolute inset-x-0 top-0 bottom-12 m-auto h-3/5 w-3/5 object-contain', ...array_filter([$est->logoTone()])]) data-cr-logo>
                                    @else<span class="store-cat-img absolute inset-0 grid place-items-center pb-10 text-6xl font-extrabold opacity-20 sm:text-7xl" aria-hidden="true">{{ mb_substr($c['name'], 0, 1) }}</span>@endif
                                    <span class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/75 via-black/35 to-transparent p-3 pt-10 text-white sm:p-4 sm:pt-12">
                                        <span class="store-cat-name block truncate text-base font-bold sm:text-lg">{{ $c['name'] }}</span>
                                        @if ($row['count'] || $c['children'])<span class="store-cat-count mt-0.5 block text-xs text-white/80">@if ($row['count']){{ $countText($c['count']) }}@endif @if ($c['children'] && $row['count'])·@endif @if ($c['children']){{ __('أقسام فرعية: :count', ['count' => $c['children']]) }}@endif</span>@endif
                                    </span>
                                </a></li>
                            @endforeach
                        </ul>
                    @else
                        <ul @class(['-mx-4 flex snap-x gap-4 overflow-x-auto scroll-smooth px-4 pb-2 [scrollbar-width:none] sm:mx-0 sm:gap-5 sm:px-0' => $layout === 'row', '[justify-content:safe_center]' => $mid && $layout === 'row', 'grid gap-4 sm:gap-5 '.$cols => $layout === 'grid']) @if ($layout === 'row') data-cr-track @endif role="list">
                            @foreach ($rowCats as $c)
                                <li @class(['store-cat-card', $width.' shrink-0 snap-start' => $layout === 'row']) data-cr-item>
                                    <a href="{{ $r('products', ['c' => $c['cat']]) }}" class="group flex flex-col items-center gap-2 text-center">
                                        <span class="store-cat-img flex {{ $wide ? 'aspect-[3/2]' : 'aspect-square' }} w-full items-center justify-center overflow-hidden transition {{ $row['tone'] === 'none' ? '' : 'group-hover:shadow-md' }} {{ $cardShape }} {{ $tone }}" @if ($toneStyle) style="{{ $toneStyle }}" @endif>
                                            @if ($c['img'])<img src="{{ $c['img'] }}" alt="" loading="lazy" class="h-full w-full {{ $imgFit }} transition group-hover:scale-105" data-cr-image data-fb="{{ mb_substr($c['name'], 0, 1) }}" data-fb-class="text-2xl font-bold opacity-40">
                                            @elseif ($c['icon'])<span class="grid h-full w-full place-items-center transition group-hover:scale-105" aria-hidden="true">{!! $c['icon'] !!}</span>
                                            @elseif ($logoFill)<img src="{{ $logoFill['url'] }}" alt="" loading="lazy" @class(['h-full w-full object-contain transition group-hover:scale-105', 'p-[14%]' => ! $logoFill['square'], 'p-[8%]' => $logoFill['square'] && $wide, ...array_filter([$est->logoTone()])]) data-cr-logo>
                                            @else<span class="text-2xl font-bold opacity-40">{{ mb_substr($c['name'], 0, 1) }}</span>@endif
                                        </span>
                                        <span class="store-cat-name line-clamp-2 text-sm font-medium leading-5">{{ $c['name'] }}</span>
                                        @if ($row['count'])<span class="store-cat-count -mt-1.5 text-[11px] text-slate-500 tabular-nums">{{ $countText($c['count']) }}</span>@endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
                @endif
                @break

            @case('featured')
            @case('best')
            @case('new')
                @php $list = ['featured' => $featured, 'best' => $best, 'new' => $newest][$s['key']]; @endphp
                @if ($list->isNotEmpty())
                <section data-section="{{ $s['key'] }}">
                    @include('store.section-head', ['more' => $r('products', $s['key'] === 'new' ? ['sort' => 'new'] : []), 'moreText' => __('عرض الكل')])
                    <div class="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2 [scrollbar-width:thin] sm:mx-0 sm:px-0" @if ($gs = \App\Models\OnlineStore::gridStyle($grid)) style="{{ $gs }}" @endif>
                        @foreach ($list as $t)<div class="{{ \App\Models\OnlineStore::rowItemClass($grid) }} shrink-0 snap-start">@include('store.card', ['t' => $t])</div>@endforeach
                    </div>
                    @include('store.section-head', ['part' => 'foot', 'more' => $r('products', $s['key'] === 'new' ? ['sort' => 'new'] : []), 'moreText' => __('عرض الكل')])
                </section>
                @endif
                @break

            @case('all')
                <section data-section="all">
                    @include('store.section-head', ['more' => $r('products'), 'moreText' => __('عرض الكل (:count)', ['count' => $tiles->count()])])
                    @if ($tiles->isEmpty())
                        <div class="card text-center text-slate-500">{{ __('لا توجد منتجات بعد.') }}</div>
                    @else
                        <div class="store-grid grid gap-3 {{ \App\Models\OnlineStore::gridClass($grid) }}" @if ($gs = \App\Models\OnlineStore::gridStyle($grid)) style="{{ $gs }}" @endif>
                            @foreach ($tiles->sortBy('name')->take(20) as $t)@include('store.card', ['t' => $t])@endforeach
                        </div>
                    @endif
                    @include('store.section-head', ['part' => 'foot', 'more' => $tiles->isEmpty() ? null : $r('products'), 'moreText' => __('عرض الكل (:count)', ['count' => $tiles->count()])])
                </section>
                @break

            @case('payments')
                {{-- بنر طرق الدفع (TAS-2976): الشعارات المفعّلة في المتجر، والعنوان والعنوان الفرعي من أقسام الرئيسية --}}
                @php $payLogos = $store->livePaymentLogos(); @endphp
                @if ($payLogos)
                <section class="rounded-3xl border border-slate-200 bg-white px-5 py-6 text-center dark:border-slate-800 dark:bg-slate-900 sm:py-8" data-section="payments">
                    <h2 class="store-h text-xl font-bold">{{ $s['title'] }}</h2>
                    @if ($s['subtitle'])<p class="mt-1 text-sm text-slate-500 dark:text-slate-400" data-sec-sub>{{ $s['subtitle'] }}</p>@endif
                    <div class="mt-4 flex flex-wrap items-center justify-center gap-2 [&_[data-pay-icons]>span]:h-9 [&_[data-pay-icons]>span]:min-w-14 [&_[data-pay-icons]_img]:h-5">
                        @include('store.pay-icons', ['only' => $payLogos])
                    </div>
                </section>
                @endif
                @break
            @case('steps')
                {{-- الخط الزمني (TAS-3301): خطوات التاجر لأي غرض (طريقة العمل، رحلة الطلب، قصة المتجر…) بشكل يختاره، والسطر البارز تحت العنوان --}}
                @php
                    $st = $design['steps'];
                    $stNote = app()->isLocale('en') && $st['note_en'] ? $st['note_en'] : $st['note'];
                    $stBase = rtrim(\App\Support\StoreDomain::route('store.show', [$store->slug]), '/');
                    $stItems = array_map(fn ($i) => ['link' => $i['link'] && str_starts_with($i['link'], '/') ? $stBase.($i['link'] === '/' ? '' : $i['link']) : $i['link']] + $i, \App\Services\StoreLook::stepItems($st));
                    $stMid = $st['head_align'] === 'center';
                @endphp
                <section @class(['rounded-3xl', 'border border-slate-200 bg-white px-5 py-7 dark:border-slate-800 dark:bg-slate-900 sm:px-8 sm:py-9' => $st['card'] === 'plain',
                    'bg-slate-100 px-5 py-7 dark:bg-slate-800/60 sm:px-8 sm:py-9' => $st['card'] === 'soft', 'py-2' => $st['card'] === 'none']) data-section="steps" data-card="{{ $st['card'] }}">
                    <div @class(['mb-7', 'mx-auto max-w-xl text-center' => $stMid, 'text-start' => $st['head_align'] === 'start', 'text-end' => $st['head_align'] === 'end'])>
                        <h2 class="store-h text-2xl font-extrabold">{{ $s['title'] }}</h2>
                        @if ($s['subtitle'])<p class="mt-2 text-sm leading-7 text-slate-500 dark:text-slate-400" data-sec-sub>{{ $s['subtitle'] }}</p>@endif
                        @if ($stNote)<p class="mt-4 inline-block rounded-xl bg-slate-900 px-4 py-2 text-base font-bold text-white dark:bg-white dark:text-slate-900" dir="auto" data-steps-note>{{ $stNote }}</p>@endif
                    </div>
                    <div @class(['mx-auto max-w-xl' => $st['layout'] === 'vertical', 'mx-auto max-w-4xl' => $st['layout'] === 'zigzag'])>
                        @include('store.timeline', ['items' => $stItems, 'look' => $st])
                    </div>
                </section>
                @break
            @default
                @isset($tbHome[$s['key']])
                    @include('store.block', ['b' => $tbHome[$s['key']], 'h' => 'h2', 'preview' => $tsEdit, 'loyalty' => $themeBlocks['loyalty'] ?? null])
                @endisset
        @endswitch
        @if ($tsEdit)</div>@endif
        {{-- مناسبات محل الهدايا الجارية (TAS-2934) بعد أول قسم --}}
        @if ($loop->first && ! empty($occasions))@include('store.occasions')@endif
    @endforeach
    @if ($sections->isEmpty() && ! empty($occasions))@include('store.occasions')@endif
    {{-- العلامات التجارية في الرئيسية (TAS-2962) --}}
    @php
        $mkFooter = $store->designed()['footer'];
        $mkHomeBrands = \App\Support\StoreMarks::showsIn($mkFooter, 'home') ? \App\Support\StoreMarks::brands($store) : collect();
    @endphp
    @if ($mkHomeBrands->isNotEmpty())
        @include('store.brands', ['mkBrands' => $mkHomeBrands, 'mkSet' => $mkFooter['brands'], 'mkClass' => 'mt-10'])
    @endif
    @if ($recentOn ?? false)<div data-viewed-at=""></div>@endif
    </div>
@endsection

@push('scripts')
<script>
    // البنرات: تمرير تلقائي بالمدة التي اختارها التاجر (TAS-3771، و0 = يدوي)، والنقاط تتبع البنر الظاهر، والأسهم للسابق والتالي
    (() => {
        const track = document.getElementById('heroTrack'), hero = document.getElementById('hero'), dots = [...document.querySelectorAll('[data-dot]')];
        if (!track || track.children.length < 2) return;
        // بأكثر من عمود (TAS-2923) تتبدّل صفحة بنرات كاملة، والنقاط بعدد الصفحات
        const per = () => Math.max(1, Math.round(track.clientWidth / (track.firstElementChild.offsetWidth || track.clientWidth)));
        const pages = () => Math.ceil(track.children.length / per());
        const at = () => Math.round(Math.abs(track.scrollLeft) / track.clientWidth);
        const navs = [...document.querySelectorAll('[data-hero-dots], [data-hero-nav], [data-hero-prev], [data-hero-next]')];
        const mark = () => {
            dots.forEach((d, i) => { d.setAttribute('aria-current', i === at() ? 'true' : 'false'); d.hidden = i >= pages(); });
            navs.forEach(n => n.hidden = pages() < 2);
        };
        const go = i => track.scrollTo({left: (document.dir === 'rtl' ? -1 : 1) * i * track.clientWidth, behavior: 'smooth'});
        const step = d => go((at() + d + pages()) % pages());
        dots.forEach((d, i) => d.addEventListener('click', () => go(i)));
        document.querySelectorAll('[data-hero-prev]').forEach(b => b.addEventListener('click', () => step(-1)));
        document.querySelectorAll('[data-hero-next]').forEach(b => b.addEventListener('click', () => step(1)));
        track.addEventListener('scroll', mark, {passive: true}); mark();
        addEventListener('resize', mark);
        const sec = +(hero?.dataset.heroInterval ?? 5);
        if (sec > 0) setInterval(() => { if (!document.hidden && pages() > 1) step(1); }, sec * 1000);
    })();
    // «ملء الشاشة»: الارتفاع = ما بقي من الشاشة تحت أشرطة الإعلان والرأس، وفوق شريط التنقل في الجوال
    (() => {
        const hero = document.getElementById('hero');
        if (!hero || (hero.dataset.heroMobile !== 'full' && hero.dataset.heroDesktop !== 'full')) return;
        const fit = () => {
            const desk = matchMedia('(min-width: 640px)').matches;
            if (hero.dataset[desk ? 'heroDesktop' : 'heroMobile'] !== 'full') return;
            const nav = document.querySelector('body > [data-bnav]'), below = nav && getComputedStyle(nav).display !== 'none' ? nav.offsetHeight : 0;
            const top = hero.getBoundingClientRect().top + scrollY;
            hero.style.setProperty(desk ? '--hero-d' : '--hero-m', Math.max(innerHeight - top - below, 200) + 'px');
        };
        fit(); addEventListener('resize', fit);
    })();
    // أشرطة الإعلان المتناوبة: شريط كل 5 ثوانٍ
    (() => {
        const bars = [...document.querySelectorAll('[data-announce-mode="rotate"] [data-announce]')];
        if (bars.length < 2) return;
        let at = 0;
        setInterval(() => { if (document.hidden) return; bars[at].hidden = true; at = (at + 1) % bars.length; bars[at].hidden = false; }, 5000);
    })();
    // صف الأقسام: العدّاد «1–7 من 15» والأسهم تتبع ما يظهر، والأسهم تمرر صفحة كاملة
    document.querySelectorAll('[data-catrow]').forEach(sec => {
        const track = sec.querySelector('[data-cr-track]'), nav = sec.querySelector('[data-cr-nav]');
        if (!nav) return;
        const items = [...track.querySelectorAll('[data-cr-item]')], count = nav.querySelector('[data-cr-count]'), [prev, next] = nav.querySelectorAll('[data-cr-step]');
        const rtl = getComputedStyle(track).direction === 'rtl';
        const update = () => {
            const box = track.getBoundingClientRect();
            const seen = items.map((el, i) => [el.getBoundingClientRect(), i]).filter(([r]) => r.left >= box.left - 2 && r.right <= box.right + 2).map(([, i]) => i);
            nav.hidden = seen.length >= items.length;
            if (!seen.length) return;
            count.textContent = count.dataset.tpl.replace(':from', seen[0] + 1).replace(':to', seen[seen.length - 1] + 1).replace(':total', items.length);
            prev.disabled = seen[0] === 0; next.disabled = seen[seen.length - 1] === items.length - 1;
        };
        nav.addEventListener('click', e => {
            const b = e.target.closest('[data-cr-step]'); if (!b) return;
            track.scrollBy({left: +b.dataset.crStep * (rtl ? -1 : 1) * track.clientWidth * 0.9});
        });
        track.addEventListener('scroll', () => requestAnimationFrame(update), {passive: true});
        addEventListener('resize', update); update();
    });
</script>
@endpush
