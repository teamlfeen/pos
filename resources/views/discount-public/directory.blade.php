{{-- دليل شبكة بطاقات الخصم (TAS-2984): البحث، والفئات بأيقوناتها، والمدينة، والخريطة لكل الفروع، و«الأقرب مني»، وبطاقة لكل شريك بأفضل ميزة --}}
@extends('discount-public.layout', ['est' => $est, 'title' => \App\Services\DiscountCards::title($est), 'wide' => true, 'map' => true])
@php $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
@section('content')
    <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900 sm:p-6">
        <h1 class="text-xl font-bold sm:text-2xl">{{ __('دليل الشركاء') }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $settings['about'] ?: __('اعرض بطاقتك عند أي شريك في الشبكة واحصل على خصمك مباشرة.') }}</p>
        <form method="GET" class="mt-4 flex flex-wrap gap-2">
            @if ($cat)<input type="hidden" name="category" value="{{ $cat }}">@endif
            <input type="search" name="q" value="{{ $q }}" class="input min-w-0 flex-1 basis-56" placeholder="{{ __('ابحث باسم الشريك أو الخدمة') }}" aria-label="{{ __('بحث') }}">
            @if ($cities->count() > 1)
                <select name="city" class="input w-auto" aria-label="{{ __('المدينة') }}" onchange="this.form.submit()">
                    <option value="">{{ __('كل المدن') }}</option>
                    @foreach ($cities as $c)<option @selected($city === $c)>{{ $c }}</option>@endforeach
                </select>
            @endif
            <button class="btn btn-primary">{{ __('بحث') }}</button>
            <button type="button" class="btn btn-ghost" data-near-me>
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-6-5.3-6-10a6 6 0 0112 0c0 4.7-6 10-6 10zM12 13a2 2 0 100-4 2 2 0 000 4z"/></svg>
                {{ __('الأقرب مني') }}
            </button>
        </form>
    </section>

    @if ($categories->isNotEmpty())
        <nav class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1" aria-label="{{ __('الفئات') }}">
            <a href="{{ route('discount.directory', [$est->public_id] + array_filter(['q' => $q, 'city' => $city])) }}" @class(['chip shrink-0', 'chip-on' => ! $cat])>{{ __('الكل') }} {{ $total }}</a>
            @foreach ($categories as $c)
                <a href="{{ route('discount.directory', [$est->public_id, 'category' => $c->public_id] + array_filter(['q' => $q, 'city' => $city])) }}" @class(['chip shrink-0 gap-1.5', 'chip-on' => $cat === $c->public_id || $c->children->contains('public_id', $cat)])>
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $c->iconPath() }}"/></svg>{{ $c->displayName() }}</a>
            @endforeach
        </nav>
        @if ($sel = $categories->first(fn ($c) => $c->public_id === $cat || $c->children->contains('public_id', $cat)))
            @if ($sel->children->isNotEmpty())
                <nav class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1">
                    <a href="{{ route('discount.directory', [$est->public_id, 'category' => $sel->public_id] + array_filter(['q' => $q, 'city' => $city])) }}" @class(['chip shrink-0 !text-xs', 'chip-on' => $cat === $sel->public_id])>{{ __('كل :c', ['c' => $sel->displayName()]) }}</a>
                    @foreach ($sel->children as $c)
                        <a href="{{ route('discount.directory', [$est->public_id, 'category' => $c->public_id] + array_filter(['q' => $q, 'city' => $city])) }}" @class(['chip shrink-0 !text-xs', 'chip-on' => $cat === $c->public_id])>{{ $c->displayName() }}</a>
                    @endforeach
                </nav>
            @endif
        @endif
    @endif

    {{-- على الجوال: الخريطة ثم الشركاء ثم الخطط، وعلى الشاشة الواسعة الخريطة والخطط بجانب القائمة --}}
    <div class="grid gap-4 lg:grid-cols-[1fr_24rem] lg:items-start">
        @if ($points->isNotEmpty())
                <div class="isolate h-64 lg:col-start-2 lg:row-start-1 overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 dark:border-slate-800 dark:bg-slate-800 lg:h-96" data-dmap='@json($points)' @if ($near) data-me='@json([(float) request('lat'), (float) request('lng')])' @endif></div>
        @endif
        <div class="min-w-0 lg:col-start-1 lg:row-span-2 lg:row-start-1">
            <div class="mb-2 text-sm text-slate-500">
                @if ($near){{ __('مرتبون بالأقرب إلى موقعك') }} · @endif
                {{ match (true) { $partners->count() === 0 => __('لا شركاء'), $partners->count() === 1 => __('شريك واحد'), $partners->count() === 2 => __('شريكان'), $partners->count() <= 10 => __(':n شركاء', ['n' => $partners->count()]), default => __(':n شريكًا', ['n' => $partners->count()]) } }}
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                @forelse ($partners as $p)
                    @php $best = $p->benefits->first(); @endphp
                    <a href="{{ route('discount.partner', [$est->public_id, $p->slug]) }}" class="flex gap-3 rounded-2xl border border-slate-200 bg-white p-4 transition hover:border-slate-400 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-600">
                        @include('discount-public._logo', ['partner' => $p])
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0 font-bold">{{ $p->displayName() }}</div>
                                @if ($p->headline)<span class="shrink-0 rounded-full bg-slate-900 px-2.5 py-0.5 text-xs font-bold text-white dark:bg-white dark:text-slate-900" dir="auto">{{ $p->headline }}</span>@endif
                            </div>
                            <div class="mt-0.5 text-xs text-slate-500">{{ $p->category?->displayName() }}@if ($c = $p->branches->pluck('city')->filter()->unique()->implode('، ')) · {{ $c }}@endif</div>
                            @if ($best)<div class="mt-1.5 line-clamp-2 text-sm">{{ $best->displayTitle() }}</div>@endif
                            @if ($p->distance_km !== null)<div class="mt-1 text-xs font-semibold"><bdi dir="ltr">{{ $p->distance_km }}</bdi> {{ __('كم') }}</div>@endif
                        </div>
                    </a>
                @empty
                    <div class="rounded-2xl border border-dashed border-slate-300 p-10 text-center text-sm text-slate-500 dark:border-slate-700 sm:col-span-2">{{ __('لا شركاء يطابقون البحث.') }}</div>
                @endforelse
            </div>
        </div>
        <aside class="space-y-4 lg:col-start-2 lg:row-start-2">
            @if ($plans->isNotEmpty())
                <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="font-bold">{{ __('خطط العضوية') }}</h2>
                    <div class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($plans as $pl)
                            <div class="flex items-center justify-between gap-3 py-2">
                                <div class="min-w-0"><div class="font-semibold">{{ $pl->displayName() }}</div>
                                    <div class="text-xs text-slate-500">{{ match (true) { $pl->months === 1 => __('شهر'), $pl->months === 12 => __('سنة'), $pl->months === 24 => __('سنتان'), $pl->months <= 10 => __(':n أشهر', ['n' => $pl->months]), default => __(':n شهرًا', ['n' => $pl->months]) } }}@if ($pl->members > 1) · {{ __(':n بطاقات', ['n' => $pl->members]) }}@endif</div></div>
                                <div class="shrink-0 font-bold tabular-nums">{{ $money($pl->price) }} {{ $cur }}</div>
                            </div>
                        @endforeach
                    </div>
                    @if ($phone)<p class="mt-2 text-xs text-slate-500">{{ __('للاشتراك تواصل معنا:') }} <a href="tel:{{ $phone }}" dir="ltr" class="underline">{{ $phone }}</a></p>@endif
                </section>
            @endif
            @if ($settings['terms'])
                <details class="rounded-2xl border border-slate-200 bg-white p-5 text-sm dark:border-slate-800 dark:bg-slate-900"><summary class="cursor-pointer font-bold">{{ __('الشروط والأحكام') }}</summary><p class="mt-2 whitespace-pre-line text-slate-600 dark:text-slate-300">{{ $settings['terms'] }}</p></details>
            @endif
        </aside>
    </div>
@endsection
