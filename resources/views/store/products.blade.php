@extends('store.layout')
@php
    $current = $cats->firstWhere('cat', $cat);
    // العمود الجانبي على الشاشات الواسعة (TAS-2756): شجرة الأقسام حين يختار التاجر القائمة الجانبية، والفلاتر
    $hasFilters = $facets['price'] || $facets['brands'] || $facets['stock'] !== null || $facets['options'] || $facets['rating'] || $facets['cats'] || $facets['specs'];
    $sideTree = $store->designed()['catrow']['menu'] === 'sidebar' && $cats->isNotEmpty();
    $aside = $sideTree || $hasFilters;
    $openPath = [];
    for ($at = $current; $at; $at = $at['parent'] !== '' ? $cats->firstWhere('cat', $at['parent']) : null) {
        $openPath[] = $at['cat'];
    }
    $gridCols = \App\Models\OnlineStore::gridClass($listing, $aside); // الأعمدة لكل جهاز والبطاقة الواحدة في الصف (TAS-2935)
    // البحث داخل قسم يبقي اسم القسم عنوانًا (TAS-2821)، والبحث العام عنوانه النتائج
    $catName = $trail->last()['name'] ?? $current['name'] ?? null;
    // مناسبة محل الهدايا (TAS-2934): عنوانها فوق منتجات قسمها، وتُحفظ لتُقترح في بطاقة الإهداء
    $occasion = request()->filled('occ') && \App\Support\Gifting::on($store->establishment) ? collect(\App\Support\Gifting::activeOccasions($store->establishment))->firstWhere('key', request('occ')) : null;
    $heading = ($occasion ? '🎁 '.\App\Support\Gifting::occasionName($occasion) : null) ?? $catName ?? $promo?->name ?? ($q ? __('نتائج البحث عن «:q»', ['q' => $q]) : __('كل المنتجات'));
    // البنرات بين المنتجات (TAS-2838): موضعها بعد الصف N بأعمدة سطح المكتب، ويضبطها السكربت حسب أعمدة الشاشة الفعلية
    $gridPromos = $promos['category_grid']->groupBy(fn ($b) => max(1, $b->after_row) * $listing['cols']);
    $boxed = $listing['toolbar'] === 'boxed';
    // طريقة التمرير (TAS-3059): الأقسام متتالية، ولكل قسم في الشجرة القسمُ الظاهر الذي يُنقل إليه (هو نفسه أو أول فروعه)
    $scroll = $sections !== null && $sections->isNotEmpty();
    $secId = fn ($c) => 'sec-'.($c !== '' ? $c : 'other');
    $jump = $scroll ? $cats->mapWithKeys(fn ($c) => [$c['cat'] => $sections->first(fn ($s) => $s['cat'] === $c['cat'] || in_array($c['cat'], $s['tiles']->first()['cats'], true))['cat'] ?? null])->filter(fn ($v) => $v !== null)->all() : [];
@endphp
@section('title', $heading.' — '.$store->title())
@if (blank($q) && ! $promo)@section('canonical', $cat !== '' && $trail->isNotEmpty() ? \App\Http\Controllers\StorefrontController::categoryUrl($store, $cat, $trail->last()['name']) : \App\Support\StoreDomain::route('store.products', $store->slug))@endif
@section('own_head', '1')

@section('content')
@include('store.theme-blocks', ['at' => 'before']){{-- أقسام المحرر المرئي قبل محتوى الصفحة (TAS-3757) --}}
@if ($aside)
<div class="hidden lg:block">@include('store.products-head', ['part' => 'nav']) @include('store.products-head', ['part' => 'head'])</div>
@endif
<div @class(['lg:flex lg:items-start lg:gap-8' => $aside])>
    @if ($aside)
        <aside class="store-aside sticky top-[calc(6rem+var(--closed-h,0px))] hidden max-h-[calc(100vh-7rem-var(--closed-h,0px))] w-64 shrink-0 overflow-y-auto pe-1 lg:block xl:w-72" aria-label="{{ __('الأقسام والتصفية') }}" data-aside>
            @if ($sideTree)
                <nav class="store-side-cats mb-6 text-sm" aria-label="{{ __('الأقسام') }}" data-side-cats>
                    <a href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" @class(['mb-1 flex items-center gap-2 rounded-lg px-2 py-1.5 font-bold hover:bg-slate-100 dark:hover:bg-slate-800', 'bg-slate-100 dark:bg-slate-800' => $cat === '' && ! $q])>{{ __('كل المنتجات') }}</a>
                    @include('store.cat-tree', ['all' => $cats, 'parent' => '', 'open' => $openPath, 'curCat' => $cat])
                </nav>
            @endif
            @if ($hasFilters)
                <h2 class="mb-3 text-base font-bold">{{ __('تصفية') }}</h2>
                @include('store.filters', ['fid' => 'side', 'mobile' => false])
            @endif
        </aside>
    @endif
    <div class="min-w-0 flex-1">
    @if ($aside)<div class="lg:hidden">@endif @include('store.products-head', ['part' => 'nav']) @if ($aside)</div>@endif
    {{-- على الجوال: الرأس والبحث وشريط الأدوات ثابتة أعلى الشاشة عند التمرير (تحت شريط المتجر العلوي إن كان ظاهرًا: ‎--store-top-h) --}}
    <div @class(['max-lg:sticky max-lg:top-[calc(var(--store-top-h,0px)+var(--closed-h,0px))] max-lg:z-20 max-lg:-mx-4 max-lg:mb-4 max-lg:bg-slate-50 max-lg:px-4 max-lg:pb-2 max-lg:pt-2 dark:max-lg:bg-slate-950', 'lg:sticky lg:top-[calc(var(--store-top-h,0px)+var(--closed-h,0px))] lg:z-20 lg:-mx-2 lg:mb-4 lg:bg-slate-50 lg:px-2 lg:pt-2 dark:lg:bg-slate-950' => $scroll]) data-cat-sticky>
    @if ($aside)<div class="lg:hidden">@endif @include('store.products-head', ['part' => 'head']) @if ($aside)</div>@endif

    @if ($listing['search'])
        {{-- حقل بحث واحد داخل القسم وأقسامه الفرعية، والترتيب يبقى كما هو --}}
        <form method="get" role="search" class="relative mb-3" data-in-cat-search>
            @if ($cat !== '')<input type="hidden" name="c" value="{{ $cat }}">@endif
            @if (request('sort'))<input type="hidden" name="sort" value="{{ $sort }}">@endif
            <svg class="pointer-events-none absolute start-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" name="q" value="{{ $q }}" class="input w-full !rounded-full !ps-11 [&::-webkit-search-cancel-button]:appearance-none" placeholder="{{ $catName ? __('ابحث في :name', ['name' => $catName]) : __('ابحث في كل المنتجات') }}" aria-label="{{ $catName ? __('ابحث في :name', ['name' => $catName]) : __('ابحث في كل المنتجات') }}" enterkeyhint="search" autocomplete="off">
            @if ($q)<a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug] + array_filter(['c' => $cat ?: null, 'sort' => request('sort')])) }}" class="icon-btn absolute end-1.5 top-1/2 -translate-y-1/2" aria-label="{{ __('مسح البحث') }}"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></a>@endif
        </form>
    @endif

    {{-- شريط الأدوات: «ترتيب حسب» قائمة منسدلة، وزر التصفية، والتبديل بين الشبكة والقائمة. شكله من تصميم المتجر --}}
    <div @class(['mb-5 flex items-center gap-2 max-lg:mb-0', 'border-y border-slate-200 py-1.5 dark:border-slate-800' => ! $boxed]) data-toolbar="{{ $listing['toolbar'] }}">
        <form method="get" @class(['relative flex min-w-0 items-center gap-1 text-sm', 'rounded-full border border-slate-300 ps-3 dark:border-slate-700' => $boxed]) data-filters>
            @foreach (request()->except(['sort', 'page']) as $k => $v)
                @foreach ((array) $v as $kk => $vv)
                    @if (is_array($vv))@foreach ($vv as $x)<input type="hidden" name="{{ $k }}[{{ $kk }}][]" value="{{ $x }}">@endforeach
                    @else<input type="hidden" name="{{ is_array($v) ? $k.'[]' : $k }}" value="{{ $vv }}">@endif
                @endforeach
            @endforeach
            <label for="sort" class="shrink-0 text-slate-500">{{ __('ترتيب حسب:') }}</label>
            <select id="sort" name="sort" class="min-w-0 cursor-pointer [field-sizing:content] appearance-none truncate border-0 bg-transparent py-2 pe-6 ps-0 font-bold text-slate-900 shadow-none focus:ring-0 dark:bg-transparent dark:text-white" onchange="this.form.submit()" data-sort>
                @foreach (\App\Models\OnlineStore::LIST_SORTS as $k => $l)
                    <option value="{{ $k }}" @selected($sort === $k) class="text-slate-900">{{ __($l) }}</option>
                @endforeach
            </select>
            <svg @class(['pointer-events-none absolute top-1/2 h-4 w-4 -translate-y-1/2', 'end-1' => ! $boxed, 'end-3' => $boxed]) viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
            @if ($boxed)<span class="w-2" aria-hidden="true"></span>@endif
        </form>
        <div class="ms-auto flex shrink-0 items-center gap-1">
            @if ($hasFilters)
                <button type="button" @class(['shrink-0 gap-1.5', 'btn btn-ghost !rounded-full !py-2' => $boxed, 'inline-flex items-center rounded-full px-2.5 py-2 text-sm font-bold hover:bg-slate-100 dark:hover:bg-slate-800' => ! $boxed, 'lg:hidden' => $aside]) data-filters-open aria-haspopup="dialog" aria-controls="filtersDlg">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>{{ __('تصفية') }}
                    @if ($chosenCount)<span class="min-w-5 rounded-full bg-slate-900 px-1.5 text-center text-[11px] font-bold leading-5 text-white tabular-nums dark:bg-white dark:text-slate-900" data-filters-count>{{ $chosenCount }}</span>@endif
                </button>
            @endif
            @if ($listing['view_toggle'] && $page->isNotEmpty())
                <div @class(['flex items-center', 'rounded-full border border-slate-300 p-0.5 dark:border-slate-700' => $boxed]) role="group" aria-label="{{ __('طريقة العرض') }}" data-view-toggle>
                    <button type="button" class="view-btn" data-view-btn="grid" aria-pressed="{{ $listing['view'] === 'grid' ? 'true' : 'false' }}" aria-label="{{ __('عرض شبكي') }}" title="{{ __('عرض شبكي') }}"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="4" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"/></svg></button>
                    <button type="button" class="view-btn" data-view-btn="list" aria-pressed="{{ $listing['view'] === 'list' ? 'true' : 'false' }}" aria-label="{{ __('عرض القائمة') }}" title="{{ __('عرض القائمة') }}"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="4" y="4.5" width="5" height="5" rx="1.2"/><rect x="4" y="14.5" width="5" height="5" rx="1.2"/><path d="M12.5 6h7.5M12.5 9h4.5M12.5 16h7.5M12.5 19h4.5"/></svg></button>
                </div>
            @endif
        </div>
    </div>
    @if ($scroll)
        {{-- شريط الأقسام في طريقة التمرير: ينقل إلى القسم، ويبرز القسم الذي يتصفحه الزائر --}}
        <nav class="store-scroll-cats -mx-4 mt-2 flex snap-x gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] lg:mx-0 lg:px-0" aria-label="{{ __('الأقسام') }}" data-scroll-cats>
            @foreach ($sections as $s)
                <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug] + ($s['cat'] !== '' ? ['c' => $s['cat']] : [])) }}#{{ $secId($s['cat']) }}" class="store-scroll-chip shrink-0 snap-start whitespace-nowrap rounded-full border border-slate-300 px-3.5 py-1.5 text-sm font-semibold text-slate-700 transition hover:border-slate-900 aria-[current=true]:border-slate-900 aria-[current=true]:bg-slate-900 aria-[current=true]:text-white dark:border-slate-700 dark:text-slate-200 dark:hover:border-white dark:aria-[current=true]:border-white dark:aria-[current=true]:bg-white dark:aria-[current=true]:text-slate-900" data-scroll-chip="{{ $s['cat'] }}">{{ $s['name'] }}</a>
            @endforeach
        </nav>
    @endif
    </div>
    <script>
        // ارتفاع شريط المتجر العلوي الظاهر (الثابت) ليبدأ الرأس الثابت تحته
        (() => { const h = document.querySelector('[data-store-header]'), set = () => document.documentElement.style.setProperty('--store-top-h', (h && h.offsetHeight && getComputedStyle(h).position === 'sticky' ? h.offsetHeight : 0) + 'px'); set(); h && new ResizeObserver(set).observe(h); addEventListener('resize', set); })();
    </script>

    @if ($chosenCount)
        {{-- الفلاتر المختارة شرائح يُزال كل منها بنقرة، و«مسح الكل» --}}
        @php
            // رابط الصفحة بعد حذف فلتر واحد
            $strip = function (callable $drop) use ($store) {
                $qs = request()->except('page');
                $drop($qs);

                return \App\Support\StoreDomain::route('store.products', [$store->slug] + $qs);
            };
            $chips = [];
            if ($chosen['min'] !== null || $chosen['max'] !== null) {
                $chips[] = [($chosen['min'] !== null ? +$chosen['min'] : 0).' – '.($chosen['max'] !== null ? +$chosen['max'] : '∞').' '.$cur, $strip(function (&$qs) { unset($qs['min'], $qs['max']); })];
            }
            if ($chosen['stock']) {
                $chips[] = [__('المتوفر فقط'), $strip(function (&$qs) { unset($qs['stock']); })];
            }
            foreach ($chosen['brands'] as $b) {
                $chips[] = [$facets['brand_labels'][$b] ?? $b, $strip(function (&$qs) use ($b) { $qs['brand'] = array_values(array_diff((array) ($qs['brand'] ?? []), [$b])); })];
            }
            if ($chosen['rating']) {
                $chips[] = [$chosen['rating'] === 5 ? __('5 نجوم') : __('التقييم :n فأكثر', ['n' => $chosen['rating']]), $strip(function (&$qs) { unset($qs['r']); })];
            }
            foreach ($chosen['cats'] as $k) {
                $chips[] = [$facets['cats'][$k]['name'], $strip(function (&$qs) use ($k) { $qs['k'] = array_values(array_diff((array) ($qs['k'] ?? []), [$k])); })];
            }
            foreach ($chosen['specs'] as $k => $vals) {
                $f = $facets['specs'][$k];
                if ($f['type'] === 'number') {
                    $chips[] = [$f['label'].': '.($vals['min'] ?? $f['min']).' – '.($vals['max'] ?? $f['max']).($f['unit'] ? ' '.$f['unit'] : ''), $strip(function (&$qs) use ($k) { unset($qs['sp'][$k]); })];
                    continue;
                }
                foreach ($vals as $v) {
                    $chips[] = [$f['label'].': '.$f['values'][$v][0], $strip(function (&$qs) use ($k, $v) { $qs['sp'][$k] = array_values(array_diff((array) ($qs['sp'][$k] ?? []), [$v])); })];
                }
            }
            foreach ($chosen['options'] as $name => $vals) {
                foreach ($vals as $v) {
                    $chips[] = [$name.': '.$v, $strip(function (&$qs) use ($name, $v) { $qs['o'][$name] = array_values(array_diff((array) ($qs['o'][$name] ?? []), [$v])); })];
                }
            }
        @endphp
        <div class="mb-5 flex flex-wrap items-center gap-2 text-sm" data-chosen>
            @foreach ($chips as [$label, $href])
                <a href="{{ $href }}" class="inline-flex items-center gap-1.5 rounded-full bg-slate-900 px-3 py-1 text-white hover:opacity-90 dark:bg-white dark:text-slate-900" aria-label="{{ __('إزالة :f', ['f' => $label]) }}">{{ $label }}<span aria-hidden="true">×</span></a>
            @endforeach
            <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug] + array_filter(['q' => $q, 'c' => $cat ?: null, 'sort' => request('sort')])) }}" class="px-2 text-slate-600 underline dark:text-slate-300">{{ __('مسح الكل') }}</a>
        </div>
    @endif

    @if ($brandIntro)
        {{-- صفحة العلامة (TAS-3952): شعارها ونبذتها وعدد منتجاتها --}}
        <section class="store-brand-intro mb-6 flex items-start gap-4 rounded-2xl border border-slate-200 p-4 sm:p-5 dark:border-slate-800" data-brand-intro>
            @if ($brandIntro['logo'])<img src="{{ $brandIntro['logo'] }}" alt="{{ $brandIntro['name'] }}" class="size-16 shrink-0 rounded-xl border border-slate-200 bg-white object-contain p-2 sm:size-20 dark:border-slate-700">@endif
            <div class="min-w-0">
                <h2 class="text-lg font-bold">{{ $brandIntro['name'] }} <span class="text-sm font-normal text-slate-500 tabular-nums">· {{ $brandIntro['cars'] ? trans_choice('{0} لا سيارات|{1} سيارة واحدة|{2} سيارتان|[3,10] :count سيارات|[11,*] :count سيارة', $brandIntro['count'], ['count' => $brandIntro['count']]) : trans_choice('{0} لا منتجات|{1} منتج واحد|{2} منتجان|[3,10] :count منتجات|[11,*] :count منتجًا', $brandIntro['count'], ['count' => $brandIntro['count']]) }}</span></h2>
                @if ($brandIntro['text'])<p class="mt-1 whitespace-pre-line text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $brandIntro['text'] }}</p>@endif
            </div>
        </section>
    @endif

    @include('store.promo-banners', ['promos' => $promos['category_top'], 'place' => 'category_top', 'class' => 'mb-6'])

    @php $subs = $q || ! $listing['subcats'] || $scroll ? collect() : collect($cats)->where('parent', (string) $cat)->values(); @endphp
    @if ($subs->count() > ($cat ? 0 : 1))
        {{-- الأقسام الفرعية للقسم المفتوح (أو الرئيسية في «كل المنتجات») بصورها، والمسار أعلاه للرجوع (TAS-2788) --}}
        <nav class="store-subcats -mx-4 mb-6 flex snap-x gap-3 overflow-x-auto px-4 pb-1 [scrollbar-width:thin] sm:mx-0 sm:px-0" aria-label="{{ $cat ? __('الأقسام الفرعية') : __('الأقسام') }}" data-subcats>
            @foreach ($subs as $c)
                <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug, 'c' => $c['cat']]) }}" class="store-cat-card group flex w-24 shrink-0 snap-start flex-col items-center gap-1.5 text-center sm:w-28">
                    @include('store.cat-thumb', ['c' => $c, 'class' => 'aspect-square w-full rounded-2xl border border-slate-200 transition group-hover:border-slate-900 dark:border-slate-800 dark:group-hover:border-white'])
                    <span class="store-cat-name line-clamp-2 text-xs font-medium leading-4 sm:text-sm sm:leading-5">{{ $c['name'] }}</span>
                    <span class="store-cat-count -mt-1 text-[11px] text-slate-500 tabular-nums">{{ $c['count'] }}</span>
                </a>
            @endforeach
        </nav>
    @endif

    @if ($page->isEmpty())
        <div class="card py-10 text-center">
            <div class="text-lg font-bold">{{ __('لا توجد منتجات تطابق البحث') }}</div>
            <a href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" class="btn btn-ghost mt-4">{{ __('عرض كل المنتجات') }}</a>
        </div>
    @elseif ($scroll)
        @foreach ($sections as $s)
            <section id="{{ $secId($s['cat']) }}" @class(['store-scroll-sec', 'mt-10' => ! $loop->first]) data-section="{{ $s['cat'] }}" aria-labelledby="{{ $secId($s['cat']) }}-h">
                <div class="mb-3 flex flex-wrap items-end gap-x-3 gap-y-1">
                    <div class="min-w-0">
                        @if ($s['path'])<div class="truncate text-xs text-slate-500">{{ $s['path'] }}</div>@endif
                        <h2 id="{{ $secId($s['cat']) }}-h" class="text-lg font-bold sm:text-xl">{{ $s['name'] }} <span class="text-sm font-normal text-slate-500 tabular-nums">{{ $s['total'] }}</span></h2>
                    </div>
                    @if ($s['total'] > $s['tiles']->count() && $s['cat'] !== '')
                        <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug, 'c' => $s['cat'], 'one' => 1]) }}" class="ms-auto text-sm font-semibold underline" data-section-all>{{ __('عرض الكل (:n)', ['n' => $s['total']]) }}</a>
                    @endif
                </div>
                <div class="store-grid grid gap-3 {{ $gridCols }}" @if ($gs = \App\Models\OnlineStore::gridStyle($listing)) style="{{ $gs }}" @endif data-cols="{{ $listing['cols'] }}" data-view="{{ $listing['view'] }}" data-store-grid>
                    @foreach ($s['tiles'] as $t)@include('store.card', ['t' => $t])@endforeach
                </div>
            </section>
        @endforeach
        <script>
            (() => {
                const JUMP = @json($jump, JSON_FORCE_OBJECT), START = @json($scrollTo ?? null);
                const sticky = document.querySelector('[data-cat-sticky]'), bar = document.querySelector('[data-scroll-cats]');
                const secs = [...document.querySelectorAll('[data-section]')], chips = [...bar.querySelectorAll('[data-scroll-chip]')];
                // حافة الشريط الثابت حين يلتصق (لا موضعه الآن، فقبل الالتصاق يكون أسفل)
                const offset = () => { const cs = getComputedStyle(sticky); return (cs.position === 'sticky' ? (parseFloat(cs.top) || 0) + sticky.offsetHeight : 0) + 12; };
                const go = (cat, smooth) => {
                    const sec = secs.find((s) => s.dataset.section === cat);
                    if (!sec) return false;
                    scrollTo({top: sec.getBoundingClientRect().top + scrollY - offset() + 1, behavior: smooth && !matchMedia('(prefers-reduced-motion: reduce)').matches ? 'smooth' : 'auto'});
                    return true;
                };
                let current = null;
                const mark = () => {
                    const line = offset();
                    let at = secs[0];
                    for (const s of secs) if (s.getBoundingClientRect().top <= line) at = s;
                    const cat = at.dataset.section;
                    if (cat === current) return;
                    current = cat;
                    chips.forEach((c) => c.setAttribute('aria-current', c.dataset.scrollChip === cat ? 'true' : 'false'));
                    const chip = chips.find((c) => c.dataset.scrollChip === cat);
                    if (chip) bar.scrollTo({left: chip.offsetLeft - (bar.clientWidth - chip.offsetWidth) / 2, behavior: 'smooth'});
                    // الرابط يحمل القسم الحالي، فالمشاركة والرجوع يفتحان عنده
                    const url = new URL(location.href);
                    cat ? url.searchParams.set('c', cat) : url.searchParams.delete('c');
                    url.hash = '';
                    history.replaceState(history.state, '', url);
                };
                let tick = 0;
                addEventListener('scroll', () => { if (!tick) tick = requestAnimationFrame(() => { tick = 0; mark(); }); }, {passive: true});
                // روابط الأقسام في الصفحة (الشريط، وشريط الأقسام تحت الرأس، والقائمة الجانبية، وقائمة الأقسام) تنقل إلى القسم بدل فتح صفحة
                document.addEventListener('click', (e) => {
                    const a = e.target.closest('a[href]');
                    if (!a || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey) return;
                    const url = new URL(a.href, location.href), here = new URL(location.href);
                    if (url.origin !== here.origin || url.pathname !== here.pathname || url.searchParams.has('one') || url.searchParams.has('q')) return;
                    const c = a.matches('[data-scroll-chip]') ? a.dataset.scrollChip : (url.searchParams.get('c') ?? '');
                    const cat = a.matches('[data-scroll-chip]') ? c : (c === '' ? secs[0].dataset.section : JUMP[c]);
                    if (cat === undefined || !go(cat, true)) return;
                    e.preventDefault();
                    a.closest('details')?.removeAttribute('open');
                    a.closest('dialog')?.close();
                    document.activeElement?.blur();
                });
                if (START !== null) go(START, false);
                mark();
            })();
        </script>
    @else
        <div class="store-grid grid gap-3 {{ $gridCols }}" @if ($gs = \App\Models\OnlineStore::gridStyle($listing)) style="{{ $gs }}" @endif data-cols="{{ $listing['cols'] }}" data-view="{{ $listing['view'] }}" data-store-grid>
            @foreach ($page as $t)@include('store.card', ['t' => $t])
                @foreach ($gridPromos[$loop->iteration] ?? ($loop->last ? $gridPromos->filter(fn ($_, $n) => $n > $loop->iteration)->flatten() : []) as $b)
                    <div class="col-span-full" data-promo-row data-after-row="{{ max(1, $b->after_row) }}">@include('store.promo-banners', ['promos' => collect([$b]), 'place' => 'category_grid'])</div>
                @endforeach
            @endforeach
        </div>
        @if ($gridPromos->isNotEmpty())
            <script>
                // البنر بعد الصف N حسب عدد الأعمدة الظاهر فعلًا (الجوال، والقائمة، وسطح المكتب)
                (() => {
                    const grid = document.querySelector('[data-store-grid]');
                    const place = () => {
                        const cols = getComputedStyle(grid).gridTemplateColumns.split(' ').filter(Boolean).length || 1;
                        const cards = [...grid.children].filter((el) => !el.hasAttribute('data-promo-row'));
                        [...grid.querySelectorAll(':scope > [data-promo-row]')].forEach((row) => {
                            const at = Math.min(cards.length, +row.dataset.afterRow * cols);
                            cards[at - 1]?.after(row);
                        });
                    };
                    place();
                    new ResizeObserver(place).observe(grid);
                    new MutationObserver(place).observe(grid, {attributes: true, attributeFilter: ['data-view']});
                })();
            </script>
        @endif
        <div class="mt-6">{{ $page->onEachSide(1)->links('pagination::tailwind') }}</div>
    @endif
    @if ($listing['view_toggle'] && $page->isNotEmpty())
        {{-- اختيار الزائر محفوظ لكل متجر، ويُطبق قبل الرسم حتى لا يومض العرض الافتراضي --}}
            <script>
                (() => {
                    const key = 'store-view:{{ $store->slug }}', grids = document.querySelectorAll('[data-store-grid]');
                    const apply = (v) => { grids.forEach((g) => { g.dataset.view = v; }); document.querySelectorAll('[data-view-btn]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.viewBtn === v ? 'true' : 'false')); };
                    const saved = localStorage.getItem(key);
                    if (saved === 'grid' || saved === 'list') apply(saved);
                    document.querySelectorAll('[data-view-btn]').forEach((b) => b.addEventListener('click', () => { apply(b.dataset.viewBtn); localStorage.setItem(key, b.dataset.viewBtn); }));
                })();
            </script>
    @endif
    </div>
</div>

@if ($hasFilters)
    {{-- لوحة التصفية على الجوال: من أسفل الشاشة، و«عرض النتائج» يطبق الاختيار --}}
    <dialog id="filtersDlg" aria-labelledby="filtersTitle" class="store-filters-dlg m-0 mt-auto max-h-[85dvh] w-full max-w-none overflow-hidden rounded-t-3xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/40 sm:m-auto sm:w-[min(28rem,calc(100%-2rem))] sm:rounded-3xl dark:bg-slate-900 dark:text-slate-100">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800">
            <h2 id="filtersTitle" class="text-lg font-bold">{{ __('تصفية') }}</h2>
            <button type="button" class="icon-btn -me-2" data-filters-close aria-label="{{ __('إغلاق') }}"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
        </div>
        <div class="max-h-[calc(85dvh-3.5rem)] overflow-y-auto px-5 pt-4">@include('store.filters', ['fid' => 'sheet', 'mobile' => true])</div>
    </dialog>
@endif
<script>
    (() => {
        const dlg = document.getElementById('filtersDlg');
        document.querySelector('[data-filters-open]')?.addEventListener('click', () => dlg.showModal());
        dlg?.querySelector('[data-filters-close]').addEventListener('click', () => dlg.close());
        dlg?.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
        // في العمود الجانبي يُطبق الفلتر فور تغييره (والسعر بزر «تطبيق» أو Enter)
        document.querySelectorAll('[data-filter-form][data-auto]').forEach((f) => f.addEventListener('change', (e) => { if (e.target.type === 'checkbox' || e.target.type === 'radio') f.requestSubmit(); }));
        // البحث في فلتر الأقسام (TAS-2841)
        document.querySelectorAll('[data-cat-filter-search]').forEach((i) => i.addEventListener('input', () => {
            const q = i.value.trim().toLowerCase(), box = i.parentElement.querySelector('[data-cat-filter-list]');
            let shown = 0;
            box.querySelectorAll('[data-cat-name]').forEach((l) => { const on = !q || l.dataset.catName.includes(q); l.hidden = !on; shown += on; });
            box.querySelector('[data-cat-filter-empty]').classList.toggle('hidden', shown > 0);
        }));
        document.querySelectorAll('[data-cat-filter-search]').forEach((i) => i.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); }));
        // الحقول الفارغة لا تُرسل، فيبقى الرابط قصيرًا
        document.querySelectorAll('[data-filter-form]').forEach((f) => f.addEventListener('submit', () => f.querySelectorAll('input[type=number]').forEach((i) => { i.disabled = i.value === ''; })));
    })();
</script>
{{-- البحث وعرض قائمة المنتجات لأدوات التسويق (TAS-4162): أول 20 منتجًا ظاهرًا في القائمة --}}
<script>addEventListener('load', () => {
    const list = @json(\Illuminate\Support\Str::limit((string) $heading, 90, '')), items = [...document.querySelectorAll('[data-ti]')].slice(0, 20).map(el => { try { const t = JSON.parse(el.dataset.ti); return {id: t.id, name: t.name, price: t.price, qty: 1}; } catch (e) { return null; } }).filter(Boolean);
    document.body.dataset.tiList = list;
    @if (filled($q)) window.storeTrack?.('search', {search_term: @json((string) $q)}); @endif
    if (items.length) window.storeTrack?.('view_item_list', {list, items});
});</script>
@include('store.theme-blocks', ['at' => 'after']){{-- أقسام المحرر المرئي بعد محتوى الصفحة (TAS-3757) --}}
@endsection
