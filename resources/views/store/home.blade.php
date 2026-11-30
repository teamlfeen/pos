@extends('store.layout')
@php
    $f = fn ($v) => number_format((float) $v, 2);
    $minFee = $zones->min(fn ($z) => (float) $z->fee);
    $deliveryFrom = $zones->isEmpty() ? '' : ($minFee > 0 ? ($zones->max(fn ($z) => (float) $z->fee) > $minFee ? __('من :amount', ['amount' => $f($minFee).' '.$cur]) : $f($minFee).' '.$cur) : __('مجاني لبعض المناطق'));
    $sections = collect($design['sections'])->where('on', true);
    $announcement = $sections->contains('key', 'announcement') && filled($design['announcement']['text']) ? $design['announcement'] : null;
    $r = fn ($name, $params = []) => \App\Support\StoreDomain::route('store.'.$name, [$store->slug, ...$params]);
@endphp
@section('title', $store->title().($store->tagline ? ' — '.$store->tagline : ''))

@section('announcement')
    @if ($announcement)
        <div class="bg-brand-600 px-4 py-2 text-center text-sm font-medium text-on-brand" data-section="announcement">
            @if (filled($announcement['link']))<a href="{{ $announcement['link'] }}" class="underline-offset-4 hover:underline">{{ $announcement['text'] }}</a>@else{{ $announcement['text'] }}@endif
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
                    @if (count($design['banners']))
                        <div class="relative overflow-hidden rounded-3xl" id="hero">
                            <div class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none]" id="heroTrack">
                                @foreach ($design['banners'] as $i => $b)
                                    @php $tag = filled($b['link'] ?? null) ? 'a' : 'div'; @endphp
                                    <{{ $tag }} @if ($tag === 'a') href="{{ $b['link'] }}" @endif class="relative block w-full shrink-0 snap-center">
                                        <img src="{{ $store->bannerUrl($b['image']) }}" alt="{{ $b['title'] ?? $store->title() }}" class="aspect-[16/9] w-full object-cover sm:aspect-[21/8]" @if ($i) loading="lazy" @endif>
                                        @if (filled($b['title'] ?? null) || filled($b['subtitle'] ?? null))
                                            <span class="absolute inset-0 flex flex-col justify-end bg-gradient-to-t from-black/60 via-black/10 to-transparent p-5 text-white sm:p-10">
                                                @if (filled($b['title'] ?? null))<span class="text-2xl font-bold sm:text-4xl">{{ $b['title'] }}</span>@endif
                                                @if (filled($b['subtitle'] ?? null))<span class="mt-1 text-sm opacity-90 sm:text-lg">{{ $b['subtitle'] }}</span>@endif
                                            </span>
                                        @endif
                                    </{{ $tag }}>
                                @endforeach
                            </div>
                            @if (count($design['banners']) > 1)
                                <div class="absolute inset-x-0 bottom-3 flex justify-center gap-1.5">@foreach ($design['banners'] as $i => $b)<button type="button" class="h-2 w-2 rounded-full bg-white/60 aria-[current=true]:w-5 aria-[current=true]:bg-white" data-dot="{{ $i }}" aria-label="{{ __('البنر :n', ['n' => $i + 1]) }}"></button>@endforeach</div>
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

            @case('categories')
                @php
                    // صف الأقسام بالصور (TAS-2785): ترتيب التاجر وصوره وإظهاره، والأقسام الجديدة بعدها
                    $row = $design['catrow'];
                    $setup = collect($row['items'])->keyBy('cat');
                    $rowCats = collect($cats)->where('cat', '!=', '')->filter(fn ($c) => $setup[$c['cat']]['on'] ?? true)
                        ->sortBy(fn ($c) => ($i = $setup->keys()->search($c['cat'])) === false ? 1000 : $i)->values();
                    $shape = ['circle' => 'rounded-full', 'rounded' => 'rounded-2xl', 'square' => 'rounded-none'][$row['shape']];
                    $width = ['sm' => 'w-20 sm:w-24', 'md' => 'w-24 sm:w-32', 'lg' => 'w-28 sm:w-40'][$row['size']];
                @endphp
                @if ($rowCats->count() > 1)
                <section data-section="categories" data-catrow>
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <h2 class="text-xl font-bold">{{ $s['title'] }}</h2>
                        @if ($row['arrows'])
                            <div class="flex items-center gap-2" data-cr-nav hidden>
                                <span class="text-xs text-slate-500 tabular-nums" data-cr-count data-tpl="{{ __(':from–:to من :total') }}" aria-live="polite"></span>
                                <button type="button" class="grid size-8 place-items-center rounded-full border border-slate-300 bg-white transition hover:border-slate-900 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-white" data-cr-step="-1" aria-label="{{ __('السابق') }}"><svg class="h-4 w-4 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
                                <button type="button" class="grid size-8 place-items-center rounded-full border border-slate-300 bg-white transition hover:border-slate-900 disabled:opacity-40 disabled:hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-white" data-cr-step="1" aria-label="{{ __('التالي') }}"><svg class="h-4 w-4 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
                            </div>
                        @endif
                    </div>
                    <ul class="-mx-4 flex snap-x gap-4 overflow-x-auto scroll-smooth px-4 pb-2 [scrollbar-width:none] sm:mx-0 sm:gap-5 sm:px-0" data-cr-track>
                        @foreach ($rowCats as $c)
                            @php $img = isset($setup[$c['cat']]) && $setup[$c['cat']]['image'] ? $store->catImageUrl($setup[$c['cat']]['image']) : null; @endphp
                            <li class="{{ $width }} shrink-0 snap-start" data-cr-item>
                                <a href="{{ $r('products', ['c' => $c['cat']]) }}" class="group flex flex-col items-center gap-2 text-center">
                                    <span class="flex aspect-square w-full items-center justify-center overflow-hidden border border-slate-200 bg-white transition group-hover:border-slate-900 group-hover:shadow-md dark:border-slate-800 dark:bg-slate-900 dark:group-hover:border-white {{ $shape }}">
                                        @if ($img)<img src="{{ $img }}" alt="" loading="lazy" class="h-full w-full object-cover transition group-hover:scale-105" data-cr-image>
                                        @elseif ($c['img'])<img src="{{ $c['img'] }}" alt="" loading="lazy" class="h-full w-full object-contain p-3 transition group-hover:scale-105">
                                        @else<span class="text-2xl font-bold text-slate-300 dark:text-slate-600">{{ mb_substr($c['name'], 0, 1) }}</span>@endif
                                    </span>
                                    <span class="line-clamp-2 text-sm font-medium leading-5">{{ $c['name'] }}</span>
                                    @if ($row['count'])<span class="-mt-1.5 text-[11px] text-slate-500 tabular-nums">{{ app()->isLocale('en') ? $c['count'].' '.($c['count'] == 1 ? 'item' : 'items') : $c['count'].' منتج' }}</span>@endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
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
