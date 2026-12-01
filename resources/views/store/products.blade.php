@extends('store.layout')
@php
    $current = $cats->firstWhere('cat', $cat);
    // العمود الجانبي على الشاشات الواسعة (TAS-2756): شجرة الأقسام حين يختار التاجر القائمة الجانبية، والفلاتر
    $hasFilters = $facets['price'] || $facets['brands'] || $facets['stock'] !== null || $facets['options'];
    $sideTree = $store->designed()['catrow']['menu'] === 'sidebar' && $cats->isNotEmpty();
    $aside = $sideTree || $hasFilters;
    $openPath = [];
    for ($at = $current; $at; $at = $at['parent'] !== '' ? $cats->firstWhere('cat', $at['parent']) : null) {
        $openPath[] = $at['cat'];
    }
    $gridCols = [1 => 'grid-cols-1', 2 => 'grid-cols-2'][$listing['cols_mobile']].' '.($aside
        ? [3 => 'sm:grid-cols-3', 4 => 'sm:grid-cols-3 xl:grid-cols-4', 5 => 'sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5', 6 => 'sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6'][$listing['cols']]
        : [3 => 'sm:grid-cols-3', 4 => 'sm:grid-cols-3 lg:grid-cols-4', 5 => 'sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5', 6 => 'sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6'][$listing['cols']]);
    $heading = $q ? __('نتائج البحث عن «:q»', ['q' => $q]) : ($trail->last()['name'] ?? $current['name'] ?? __('كل المنتجات'));
@endphp
@section('title', $heading.' — '.$store->title())

@section('content')
<div @class(['lg:flex lg:items-start lg:gap-8' => $aside])>
    @if ($aside)
        <aside class="store-aside sticky top-24 hidden max-h-[calc(100vh-7rem)] w-64 shrink-0 overflow-y-auto pe-1 lg:block xl:w-72" aria-label="{{ __('الأقسام والتصفية') }}" data-aside>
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
    <nav class="mb-3 text-xs text-slate-500" aria-label="{{ __('مسار التنقل') }}"><a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a> /@unless ($q)@foreach ($trail->slice(0, -1) as $t) <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug, 'c' => $t['cat']]) }}" class="hover:underline">{{ $t['name'] }}</a> /@endforeach @endunless <span>{{ $heading }}</span></nav>
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ $heading }}</h1>
            <p class="mt-1 text-sm text-slate-500 tabular-nums">{{ app()->isLocale('en') ? $page->total().' '.($page->total() === 1 ? 'item' : 'items') : $page->total().' منتج' }}</p>
        </div>
        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
            @if ($hasFilters)
                <button type="button" @class(['btn btn-ghost shrink-0 gap-1.5', 'lg:hidden' => $aside]) data-filters-open aria-haspopup="dialog" aria-controls="filtersDlg">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>{{ __('تصفية') }}
                    @if ($chosenCount)<span class="min-w-5 rounded-full bg-slate-900 px-1.5 text-center text-[11px] font-bold leading-5 text-white tabular-nums dark:bg-white dark:text-slate-900" data-filters-count>{{ $chosenCount }}</span>@endif
                </button>
            @endif
            <form method="get" class="contents" data-filters>
                <input name="q" value="{{ $q }}" class="input order-last w-full md:hidden" placeholder="{{ __('ابحث…') }}" aria-label="{{ __('بحث') }}">
                @foreach (request()->except(['q', 'sort', 'page']) as $k => $v)
                    @foreach ((array) $v as $kk => $vv)
                        @if (is_array($vv))@foreach ($vv as $x)<input type="hidden" name="{{ $k }}[{{ $kk }}][]" value="{{ $x }}">@endforeach
                        @else<input type="hidden" name="{{ is_array($v) ? $k.'[]' : $k }}" value="{{ $vv }}">@endif
                    @endforeach
                @endforeach
                <label class="sr-only" for="sort">{{ __('الترتيب') }}</label>
                <select id="sort" name="sort" class="input min-w-0 flex-1 sm:!w-auto sm:flex-none" onchange="this.form.submit()">
                    @foreach (\App\Models\OnlineStore::LIST_SORTS as $k => $l)
                        <option value="{{ $k }}" @selected($sort === $k)>{{ $k === 'name' ? __('الترتيب: الاسم') : __($l) }}</option>
                    @endforeach
                </select>
            </form>
        </div>
    </div>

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
                $chips[] = [$b, $strip(function (&$qs) use ($b) { $qs['brand'] = array_values(array_diff((array) ($qs['brand'] ?? []), [$b])); })];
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

    @php $subs = $q || ! $listing['subcats'] ? collect() : collect($cats)->where('parent', (string) $cat)->values(); @endphp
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
    @else
        <div class="store-grid grid gap-3 {{ $gridCols }}" data-cols="{{ $listing['cols'] }}">
            @foreach ($page as $t)@include('store.card', ['t' => $t])@endforeach
        </div>
        <div class="mt-6">{{ $page->onEachSide(1)->links() }}</div>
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
        document.querySelectorAll('[data-filter-form][data-auto]').forEach((f) => f.addEventListener('change', (e) => { if (e.target.type === 'checkbox') f.requestSubmit(); }));
        // الحقول الفارغة لا تُرسل، فيبقى الرابط قصيرًا
        document.querySelectorAll('[data-filter-form]').forEach((f) => f.addEventListener('submit', () => f.querySelectorAll('input[type=number]').forEach((i) => { i.disabled = i.value === ''; })));
    })();
</script>
@endsection
