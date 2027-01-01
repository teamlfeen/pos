{{-- شريط الأقسام تحت الرأس على الشاشات الواسعة (TAS-2756): الأقسام الرئيسية بالترتيب، وكل قسم له فروع يفتح قائمة بفروعه وفروعها،
     وما لا يتسع له الشريط ينتقل إلى «المزيد» (يُقاس عند التحميل وتغيّر العرض) --}}
@php
    $roots = $navCats->where('parent', '')->values();
    $link = fn ($c) => $r('products', ['c' => $c['cat']]);
@endphp
<nav class="store-cats-bar hidden border-t border-slate-100 lg:block dark:border-slate-800" aria-label="{{ __('الأقسام') }}" data-cats-bar>
    <div class="mx-auto flex h-11 max-w-none items-center gap-1 px-4 text-sm lg:px-8 2xl:px-12">
        <a href="{{ $r('products') }}" @class(['store-bar-item shrink-0 rounded-full px-3 py-1.5 font-semibold hover:bg-slate-100 dark:hover:bg-slate-800', 'bg-slate-100 dark:bg-slate-800' => $curCat === '']) data-bar-fixed>{{ __('كل المنتجات') }}</a>
        <ul class="flex min-w-0 flex-1 items-center gap-1" data-bar-list>
            @foreach ($roots as $i => $c)
                @php $subs = $navCats->where('parent', $c['cat'])->values(); @endphp
                <li class="group/b relative shrink-0" data-bar-item="{{ $i }}">
                    <a href="{{ $link($c) }}" @class(['store-bar-item flex items-center gap-1 rounded-full px-3 py-1.5 text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800', 'bg-slate-100 font-semibold text-slate-900 dark:bg-slate-800 dark:text-white' => in_array($c['cat'], $openCats, true)]) @if ($subs->isNotEmpty()) aria-haspopup="true" @endif>{{ $c['name'] }}@if ($subs->isNotEmpty())<svg class="h-3.5 w-3.5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>@endif</a>
                    @if ($subs->isNotEmpty())
                        {{-- فروع القسم وفروعها في أعمدة، و«كل <القسم>» أولًا --}}
                        <div class="store-bar-panel invisible absolute start-0 top-full z-40 pt-2 opacity-0 transition group-focus-within/b:visible group-focus-within/b:opacity-100 group-hover/b:visible group-hover/b:opacity-100">
                            <div class="w-max max-w-[min(48rem,80vw)] rounded-2xl border border-slate-200 bg-white p-4 text-slate-900 shadow-xl dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                                <a href="{{ $link($c) }}" class="mb-3 inline-flex items-center gap-1 font-bold hover:underline">{{ __('كل :cat', ['cat' => $c['name']]) }} <span class="text-xs font-normal text-slate-500 tabular-nums">{{ $c['count'] }}</span></a>
                                <div @class(['grid gap-x-8 gap-y-3', 'grid-cols-2' => $subs->count() > 4 && $subs->count() <= 8, 'grid-cols-3' => $subs->count() > 8])>
                                    @foreach ($subs as $s)
                                        <div class="min-w-40">
                                            <a href="{{ $link($s) }}" class="store-bar-sub flex items-center gap-2 font-semibold hover:underline">@include('store.cat-thumb', ['c' => $s, 'class' => 'size-7 rounded-lg'])<span class="truncate">{{ $s['name'] }}</span></a>
                                            @foreach ($navCats->where('parent', $s['cat'])->take(6) as $g)
                                                <a href="{{ $link($g) }}" class="mt-1 block truncate ps-9 text-slate-600 hover:underline dark:text-slate-300">{{ $g['name'] }}</a>
                                            @endforeach
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
        <details class="relative shrink-0" data-bar-more hidden>
            <summary class="store-bar-item flex cursor-pointer list-none items-center gap-1 rounded-full px-3 py-1.5 font-semibold hover:bg-slate-100 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden">{{ __('المزيد') }}<svg class="h-3.5 w-3.5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
            <ul class="store-bar-more absolute end-0 top-full z-40 mt-2 max-h-[min(70vh,32rem)] w-64 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-1.5 text-slate-900 shadow-xl dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                @foreach ($roots as $i => $c)
                    <li data-more-item="{{ $i }}" hidden><a href="{{ $link($c) }}" class="flex items-center gap-2 rounded-xl px-3 py-2 hover:bg-slate-100 dark:hover:bg-slate-800">@include('store.cat-thumb', ['c' => $c, 'class' => 'size-7 rounded-lg'])<span class="min-w-0 flex-1 truncate">{{ $c['name'] }}</span><span class="text-xs text-slate-500 tabular-nums">{{ $c['count'] }}</span></a></li>
                @endforeach
            </ul>
        </details>
        <button type="button" class="icon-btn shrink-0" data-cat-search-open aria-label="{{ __('بحث متقدم في الأقسام') }}" title="{{ __('بحث متقدم في الأقسام') }}">{!! $icon('search', 'h-4 w-4') !!}</button>
    </div>
</nav>
<script>
    (() => {
        const bar = document.querySelector('[data-cats-bar]');
        if (!bar) return;
        const list = bar.querySelector('[data-bar-list]'), more = bar.querySelector('[data-bar-more]');
        const items = [...list.children], extra = [...more.querySelectorAll('[data-more-item]')];
        const fit = () => {
            items.forEach((li) => { li.hidden = false; });
            more.hidden = false;
            const rtl = getComputedStyle(list).direction === 'rtl', box = list.getBoundingClientRect();
            const past = (li) => rtl ? li.getBoundingClientRect().left < box.left - 1 : li.getBoundingClientRect().right > box.right + 1;
            let cut = items.findIndex(past);
            if (cut === -1) cut = items.length;
            items.forEach((li, i) => { li.hidden = i >= cut; });
            extra.forEach((li, i) => { li.hidden = i < cut; });
            more.hidden = cut >= items.length;
        };
        fit();
        new ResizeObserver(fit).observe(bar);
        document.fonts?.ready.then(fit);
    })();
</script>
