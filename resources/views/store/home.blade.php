@extends('store.layout')
@php
    $f = fn ($v) => number_format((float) $v, 2);
    $minFee = $zones->min(fn ($z) => (float) $z->fee);
    $deliveryFrom = $zones->isEmpty() ? '' : ($minFee > 0 ? ($zones->max(fn ($z) => (float) $z->fee) > $minFee ? __('من :amount', ['amount' => $f($minFee).' '.$cur]) : $f($minFee).' '.$cur) : __('مجاني لبعض المناطق'));
    $sections = collect($design['sections'])->where('on', true);
    // أشرطة الإعلان والبنرات الظاهرة الآن فقط (TAS-2802: لكل منها مدة بتوقيت الرياض)
    $bars = $sections->contains('key', 'announcement') ? $store->liveAnnouncements($design) : [];
    $rotate = $design['announce_mode'] === 'rotate' && count($bars) > 1;
    $banners = $store->liveBanners($design);
    $r = fn ($name, $params = []) => \App\Support\StoreDomain::route('store.'.$name, [$store->slug, ...$params]);
@endphp
@section('title', $store->title().($store->tagline ? ' — '.$store->tagline : ''))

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
    @if (! $store->is_active)
        <div class="card text-center"><div class="text-lg font-bold">{{ __('المتجر مغلق حاليًا') }}</div><div class="mt-1 text-sm text-slate-500">{{ __('نستقبل الطلبات قريبًا.') }}@if ($store->phone) {{ __('للتواصل:') }} <a href="tel:{{ $store->phone }}" class="underline" dir="ltr">{{ $store->phone }}</a>@endif</div></div>
    @endif

    <div class="space-y-10">
    @foreach ($sections as $s)
        @switch($s['key'])
            @case('banners')
                <section data-section="banners">
                    @if (count($banners))
                        @php
                            // مقاس البنر وشكله (TAS-2802): الارتفاع لكل شاشة بمتغيرين، و«تلقائي» = النسبة القديمة
                            $hero = $design['hero'];
                            $heroH = fn ($screen) => $hero[$screen] === 'full' ? 'calc(100svh - 4rem'.($screen === 'mobile' ? ' - var(--bnav-h, 0px)' : ($design['catrow']['menu'] === 'bar' ? ' - 2.75rem - 1px' : '')).')' : \App\Models\OnlineStore::heroPx($hero, $screen).'px';
                            $heroImg = [
                                $hero['mobile'] === 'auto' ? 'aspect-[16/9]' : 'h-[var(--hero-m)]',
                                $hero['desktop'] === 'auto' ? 'sm:aspect-[21/8] sm:h-auto' : 'sm:aspect-auto sm:h-[var(--hero-d)]',
                                $hero['fit'] === 'contain' ? 'object-contain' : 'object-cover',
                                ['top' => 'object-top', 'center' => 'object-center', 'bottom' => 'object-bottom'][$hero['position']],
                                'bg-slate-100 dark:bg-slate-900' => $hero['fit'] === 'contain' && ! $hero['bg'],
                            ];
                            $heroVars = collect(['mobile' => '--hero-m', 'desktop' => '--hero-d'])->filter(fn ($v, $k) => $hero[$k] !== 'auto')->map(fn ($v, $k) => $v.':'.$heroH($k))->implode(';')
                                .($hero['fit'] === 'contain' && $hero['bg'] ? ';--hero-bg:'.$hero['bg'] : '');
                        @endphp
                        <div @class(['store-hero relative overflow-hidden', ['none' => 'rounded-none', 'sm' => 'rounded-lg', 'md' => 'rounded-2xl', 'lg' => 'rounded-3xl'][$hero['radius']], '-mx-4 lg:-mx-8 2xl:-mx-12' => $hero['width'] === 'full']) id="hero" style="{{ $heroVars }}"
                            data-hero-mobile="{{ $hero['mobile'] }}" data-hero-desktop="{{ $hero['desktop'] }}" data-hero-fit="{{ $hero['fit'] }}" data-hero-width="{{ $hero['width'] }}">
                            <div class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none]" id="heroTrack">
                                @foreach ($banners as $i => $b)
                                    @php $tag = filled($b['link'] ?? null) ? 'a' : 'div'; @endphp
                                    <{{ $tag }} @if ($tag === 'a') href="{{ $b['link'] }}" @endif class="relative block w-full shrink-0 snap-center">
                                        <img src="{{ $store->bannerUrl($b['image']) }}" alt="{{ $b['title'] ?? $store->title() }}" @class(['store-hero__img block w-full', ...$heroImg]) @if ($hero['fit'] === 'contain' && $hero['bg']) style="background:var(--hero-bg)" @endif @if ($i) loading="lazy" @endif>
                                        @if (filled($b['title'] ?? null) || filled($b['subtitle'] ?? null))
                                            <span class="absolute inset-0 flex flex-col justify-end bg-gradient-to-t from-black/60 via-black/10 to-transparent p-5 text-white sm:p-10">
                                                @if (filled($b['title'] ?? null))<span class="text-2xl font-bold sm:text-4xl">{{ $b['title'] }}</span>@endif
                                                @if (filled($b['subtitle'] ?? null))<span class="mt-1 text-sm opacity-90 sm:text-lg">{{ $b['subtitle'] }}</span>@endif
                                            </span>
                                        @endif
                                    </{{ $tag }}>
                                @endforeach
                            </div>
                            @if (count($banners) > 1)
                                <div class="absolute inset-x-0 bottom-3 flex justify-center gap-1.5">@foreach ($banners as $i => $b)<button type="button" class="h-2 w-2 rounded-full bg-white/60 aria-[current=true]:w-5 aria-[current=true]:bg-white" data-dot="{{ $i }}" aria-label="{{ __('البنر :n', ['n' => $i + 1]) }}"></button>@endforeach</div>
                            @endif
                        </div>
                    @else
                        <div class="rounded-3xl bg-slate-900 p-6 text-white sm:p-10 dark:bg-white dark:text-slate-900">
                            <div class="text-2xl font-bold sm:text-4xl">{{ $store->tagline ?: __('اطلب الآن واستلم بسهولة') }}</div>
                            @if ($store->notice)<div class="mt-2 text-sm opacity-80 sm:text-base">{{ $store->notice }}</div>@endif
                            <a href="{{ $r('products') }}" class="mt-5 inline-flex rounded-full bg-white px-5 py-2.5 text-sm font-bold text-slate-900 dark:bg-slate-900 dark:text-white">{{ __('تسوّق الآن') }}</a>
                        </div>
                    @endif
                    <div class="mt-3 flex flex-wrap gap-2 text-xs text-slate-600 dark:text-slate-300" data-perks>
                        @if ($store->pickup)<span class="rounded-full border border-slate-300 bg-white px-3 py-1.5 dark:border-slate-700 dark:bg-slate-900">{{ __('استلام من الفرع') }}</span>@endif
                        @if ($store->delivery && $zones->isNotEmpty())<span class="rounded-full border border-slate-300 bg-white px-3 py-1.5 dark:border-slate-700 dark:bg-slate-900">{{ app()->isLocale('en') ? 'Delivery to '.$zones->count().' '.($zones->count() === 1 ? 'area' : 'areas') : 'توصيل لـ '.$zones->count().' '.($zones->count() > 2 ? 'مناطق' : 'منطقة') }} · {{ $deliveryFrom }}</span>
                        @elseif ($store->delivery)<span class="rounded-full border border-slate-300 bg-white px-3 py-1.5 dark:border-slate-700 dark:bg-slate-900">{{ (float) $store->delivery_fee ? __('توصيل :amount', ['amount' => $f($store->delivery_fee).' '.$cur]) : __('توصيل مجاني') }}@if ($store->free_delivery_over !== null && (float) $store->delivery_fee) · {{ __('مجاني فوق :amount', ['amount' => $f($store->free_delivery_over)]) }}@endif</span>@endif
                        <span class="rounded-full border border-slate-300 bg-white px-3 py-1.5 dark:border-slate-700 dark:bg-slate-900">{{ __('التجهيز خلال :minutes دقيقة تقريبًا', ['minutes' => $store->prep_minutes]) }}</span>
                        <span class="rounded-full border border-slate-300 bg-white px-3 py-1.5 dark:border-slate-700 dark:bg-slate-900">{{ __('الدفع عند الاستلام') }}</span>
                        @if ((float) $store->min_order)<span class="rounded-full border border-slate-300 bg-white px-3 py-1.5 dark:border-slate-700 dark:bg-slate-900">{{ __('أقل طلب :amount', ['amount' => $f($store->min_order).' '.$cur]) }}</span>@endif
                    </div>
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
                    $shape = ['circle' => 'rounded-full', 'rounded' => 'rounded-2xl', 'square' => 'rounded-none'][$row['shape']];
                    $layout = $row['layout'];
                    // overlay والشبكة بطاقات مستطيلة، فالدائرة فيها حواف مستديرة
                    $cardShape = $layout === 'row' ? $shape : ($row['shape'] === 'square' ? 'rounded-none' : 'rounded-2xl');
                    $width = ['sm' => 'w-20 sm:w-24', 'md' => 'w-24 sm:w-32', 'lg' => 'w-28 sm:w-40'][$row['size']];
                    $cols = $layout === 'overlay'
                        ? ['sm' => 'grid-cols-2 sm:grid-cols-4 lg:grid-cols-6', 'md' => 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4', 'lg' => 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3'][$row['size']]
                        : ['sm' => 'grid-cols-3 sm:grid-cols-5 lg:grid-cols-8', 'md' => 'grid-cols-2 sm:grid-cols-4 lg:grid-cols-6', 'lg' => 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4'][$row['size']];
                    // لون البطاقة، ولون النص المقروء عليه حين يختاره التاجر
                    $tone = ['plain' => 'border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900', 'soft' => 'bg-slate-100 dark:bg-slate-800', 'brand' => 'bg-brand-600 text-on-brand', 'custom' => ''][$row['tone']];
                    $toneStyle = '';
                    if ($row['tone'] === 'custom') {
                        [$cr, $cg, $cb] = sscanf($row['color'], '#%02x%02x%02x');
                        $toneStyle = 'background-color: '.$row['color'].'; color: '.((0.299 * $cr + 0.587 * $cg + 0.114 * $cb) > 150 ? '#18181b' : '#ffffff');
                    }
                    $logoUrl = $est->logoUrl();
                    $countText = fn ($n) => app()->isLocale('en') ? $n.' '.($n == 1 ? 'item' : 'items') : $n.' منتج';
                @endphp
                @if ($rowCats->count() > 1)
                <section class="store-cats-section" data-section="categories" data-catrow data-layout="{{ $layout }}" data-tone="{{ $row['tone'] }}">
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <h2 class="text-xl font-bold">{{ $s['title'] }}</h2>
                        @if ($row['arrows'] && $layout === 'row')
                            <div class="flex items-center gap-2" data-cr-nav hidden>
                                <span class="text-xs text-slate-500 tabular-nums" data-cr-count data-tpl="{{ __(':from–:to من :total') }}" aria-live="polite"></span>
                                <button type="button" class="grid size-8 place-items-center rounded-full border border-slate-300 bg-white transition hover:border-slate-900 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-white" data-cr-step="-1" aria-label="{{ __('السابق') }}"><svg class="h-4 w-4 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
                                <button type="button" class="grid size-8 place-items-center rounded-full border border-slate-300 bg-white transition hover:border-slate-900 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-white" data-cr-step="1" aria-label="{{ __('التالي') }}"><svg class="h-4 w-4 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
                            </div>
                        @elseif ($layout !== 'row')
                            <button type="button" class="text-sm font-medium text-slate-500 hover:underline" data-cat-search-open aria-haspopup="dialog" aria-controls="catSearch">{{ __('بحث متقدم في الأقسام') }}</button>
                        @endif
                    </div>
                    @if ($layout === 'chips')
                        <ul class="flex flex-wrap gap-2" role="list">
                            @foreach ($rowCats as $c)
                                <li class="store-cat-card" data-cr-item><a href="{{ $r('products', ['c' => $c['cat']]) }}" class="flex items-center gap-2 rounded-full py-1.5 pe-4 ps-1.5 text-sm font-medium transition hover:opacity-85 hover:shadow-md {{ $tone }}" @if ($toneStyle) style="{{ $toneStyle }}" @endif>
                                    @include('store.cat-thumb', ['c' => $c, 'class' => 'size-8 rounded-full'])
                                    <span class="store-cat-name">{{ $c['name'] }}</span>@if ($row['count'])<span class="store-cat-count text-xs opacity-70 tabular-nums">{{ $c['count'] }}</span>@endif
                                </a></li>
                            @endforeach
                        </ul>
                    @elseif ($layout === 'overlay')
                        <ul class="grid gap-3 sm:gap-4 {{ $cols }}" role="list">
                            @foreach ($rowCats as $c)
                                <li class="store-cat-card" data-cr-item><a href="{{ $r('products', ['c' => $c['cat']]) }}" class="group relative block aspect-[4/3] overflow-hidden {{ $cardShape }} {{ $tone }}" @if ($toneStyle) style="{{ $toneStyle }}" @endif>
                                    @if ($c['img'])<img src="{{ $c['img'] }}" alt="" loading="lazy" class="store-cat-img absolute inset-0 h-full w-full object-cover transition duration-300 group-hover:scale-105" data-cr-image>
                                    @elseif ($logoUrl)<img src="{{ $logoUrl }}" alt="" loading="lazy" @class(['store-cat-img absolute inset-0 m-auto h-1/2 w-1/2 object-contain opacity-70', 'logo-mono' => $est->logoMono()])>
                                    @else<span class="store-cat-img absolute inset-0 grid place-items-center pb-10 text-6xl font-extrabold opacity-20 sm:text-7xl" aria-hidden="true">{{ mb_substr($c['name'], 0, 1) }}</span>@endif
                                    <span class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/75 via-black/35 to-transparent p-3 pt-10 text-white sm:p-4 sm:pt-12">
                                        <span class="store-cat-name block truncate text-base font-bold sm:text-lg">{{ $c['name'] }}</span>
                                        @if ($row['count'] || $c['children'])<span class="store-cat-count mt-0.5 block text-xs text-white/80">@if ($row['count']){{ $countText($c['count']) }}@endif @if ($c['children'] && $row['count'])·@endif @if ($c['children']){{ __('أقسام فرعية: :count', ['count' => $c['children']]) }}@endif</span>@endif
                                    </span>
                                </a></li>
                            @endforeach
                        </ul>
                    @else
                        <ul @class(['-mx-4 flex snap-x gap-4 overflow-x-auto scroll-smooth px-4 pb-2 [scrollbar-width:none] sm:mx-0 sm:gap-5 sm:px-0' => $layout === 'row', 'grid gap-4 sm:gap-5 '.$cols => $layout === 'grid']) @if ($layout === 'row') data-cr-track @endif role="list">
                            @foreach ($rowCats as $c)
                                <li @class(['store-cat-card', $width.' shrink-0 snap-start' => $layout === 'row']) data-cr-item>
                                    <a href="{{ $r('products', ['c' => $c['cat']]) }}" class="group flex flex-col items-center gap-2 text-center">
                                        <span class="store-cat-img flex aspect-square w-full items-center justify-center overflow-hidden transition group-hover:shadow-md {{ $cardShape }} {{ $tone }}" @if ($toneStyle) style="{{ $toneStyle }}" @endif>
                                            @if ($c['img'])<img src="{{ $c['img'] }}" alt="" loading="lazy" class="h-full w-full object-cover transition group-hover:scale-105" data-cr-image>
                                            @elseif ($logoUrl)<img src="{{ $logoUrl }}" alt="" loading="lazy" @class(['h-1/2 w-1/2 object-contain opacity-70 transition group-hover:scale-105', 'logo-mono' => $est->logoMono()])>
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
                    <div class="mb-4 flex items-end justify-between gap-3"><h2 class="text-xl font-bold">{{ $s['title'] }}</h2><a href="{{ $r('products', $s['key'] === 'new' ? ['sort' => 'new'] : []) }}" class="text-sm font-medium text-slate-500 hover:underline">{{ __('عرض الكل') }}</a></div>
                    <div class="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2 [scrollbar-width:thin] sm:mx-0 sm:px-0">
                        @foreach ($list as $t)<div class="w-44 shrink-0 snap-start sm:w-56 lg:w-[calc((100%-3.75rem)/6)] 2xl:w-[calc((100%-5.25rem)/8)]">@include('store.card', ['t' => $t])</div>@endforeach
                    </div>
                </section>
                @endif
                @break

            @case('all')
                <section data-section="all">
                    <div class="mb-4 flex items-end justify-between gap-3"><h2 class="text-xl font-bold">{{ $s['title'] }}</h2><a href="{{ $r('products') }}" class="text-sm font-medium text-slate-500 hover:underline">{{ __('عرض الكل (:count)', ['count' => $tiles->count()]) }}</a></div>
                    @if ($tiles->isEmpty())
                        <div class="card text-center text-slate-500">{{ __('لا توجد منتجات بعد.') }}</div>
                    @else
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5 2xl:grid-cols-6">
                            @foreach ($tiles->sortBy('name')->take(20) as $t)@include('store.card', ['t' => $t])@endforeach
                        </div>
                    @endif
                </section>
                @break
        @endswitch
    @endforeach
    </div>
@endsection

@push('scripts')
<script>
    // البنرات: تمرير تلقائي كل 5 ثوانٍ، والنقاط تتبع البنر الظاهر
    (() => {
        const track = document.getElementById('heroTrack'), dots = [...document.querySelectorAll('[data-dot]')];
        if (!track || dots.length < 2) return;
        const at = () => Math.round(Math.abs(track.scrollLeft) / track.clientWidth);
        const mark = () => dots.forEach((d, i) => d.setAttribute('aria-current', i === at() ? 'true' : 'false'));
        const go = i => track.scrollTo({left: (document.dir === 'rtl' ? -1 : 1) * i * track.clientWidth, behavior: 'smooth'});
        dots.forEach((d, i) => d.addEventListener('click', () => go(i)));
        track.addEventListener('scroll', mark, {passive: true}); mark();
        setInterval(() => { if (!document.hidden) go((at() + 1) % dots.length); }, 5000);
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
