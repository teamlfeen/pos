@extends('store.layout')
@php
    $current = $cats->firstWhere('cat', $cat);
    $heading = $q ? __('نتائج البحث عن «:q»', ['q' => $q]) : ($trail->last()['name'] ?? $current['name'] ?? __('كل المنتجات'));
@endphp
@section('title', $heading.' — '.$store->title())

@section('content')
    <nav class="mb-3 text-xs text-slate-500" aria-label="{{ __('مسار التنقل') }}"><a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a> /@unless ($q)@foreach ($trail->slice(0, -1) as $t) <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug, 'c' => $t['cat']]) }}" class="hover:underline">{{ $t['name'] }}</a> /@endforeach @endunless <span>{{ $heading }}</span></nav>
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ $heading }}</h1>
            <p class="mt-1 text-sm text-slate-500 tabular-nums">{{ app()->isLocale('en') ? $page->total().' '.($page->total() === 1 ? 'item' : 'items') : $page->total().' منتج' }}</p>
        </div>
        <form method="get" class="flex flex-wrap items-center gap-2" data-filters>
            <input name="q" value="{{ $q }}" class="input !w-48 md:hidden" placeholder="{{ __('ابحث…') }}" aria-label="{{ __('بحث') }}">
            @if ($cat)<input type="hidden" name="c" value="{{ $cat }}">@endif
            <label class="sr-only" for="sort">{{ __('الترتيب') }}</label>
            <select id="sort" name="sort" class="input !w-auto" onchange="this.form.submit()">
                <option value="name" @selected($sort === 'name')>{{ __('الترتيب: الاسم') }}</option>
                <option value="new" @selected($sort === 'new')>{{ __('الأحدث') }}</option>
                <option value="price_asc" @selected($sort === 'price_asc')>{{ __('السعر: من الأقل') }}</option>
                <option value="price_desc" @selected($sort === 'price_desc')>{{ __('السعر: من الأعلى') }}</option>
            </select>
        </form>
    </div>

    @php $subs = $q ? collect() : collect($cats)->where('parent', (string) $cat)->values(); @endphp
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
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6">
            @foreach ($page as $t)@include('store.card', ['t' => $t])@endforeach
        </div>
        <div class="mt-6">{{ $page->onEachSide(1)->links() }}</div>
    @endif
@endsection
