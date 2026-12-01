{{--
    متصفح الأقسام (TAS-2788): لوحة لكل مستوى، الأقسام تحت بعضها مع صورة كل قسم (أو شعار المنشأة) وعدد منتجاته،
    وسهم يفتح فروع القسم مع زر للرجوع إلى أبيه، و«بحث» في آخر صف «كل الأقسام» يفتح نافذة #catSearch.
    يُستعمل في قائمة «الأقسام» بالرأس وفي القائمة الجانبية على الجوال. أسماء الأصناف store-cat-* ثابتة للـ CSS المخصص.
--}}
@php
    $byCat = $navCats->keyBy('cat');
    $panels = $navCats->groupBy('parent');
    // تبدأ القائمة من القسم المفتوح إن كانت له فروع، وإلا من أبيه
    $start = $curCat && isset($byCat[$curCat]) ? ($byCat[$curCat]['children'] ? $curCat : $byCat[$curCat]['parent']) : '';
@endphp
<div class="store-cat-browser flex min-h-0 flex-1 flex-col" data-cat-browser>
    <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-1.5">
        @foreach ($panels as $parent => $kids)
            @php $node = $byCat[$parent] ?? null; $up = $node ? $byCat[$node['parent']] ?? null : null; @endphp
            <div class="store-cat-panel" data-cat-panel="{{ $parent }}" @if ($parent !== $start) hidden @endif>
                @if ($node)
                    <button type="button" class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-start text-xs font-semibold text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" data-cat-back="{{ $node['parent'] }}">
                        <svg class="h-4 w-4 shrink-0 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                        <span class="truncate">{{ $up['name'] ?? __('كل الأقسام') }}</span>
                    </button>
                    <a href="{{ $r('products', ['c' => $node['cat']]) }}" class="store-cat-all flex items-center justify-between gap-3 rounded-xl px-3 py-2.5 font-bold hover:bg-slate-100 dark:hover:bg-slate-800">
                        <span class="truncate">{{ __('كل :name', ['name' => $node['name']]) }}</span><span class="text-xs font-normal text-slate-400 tabular-nums">{{ $node['count'] }}</span>
                    </a>
                @else
                    {{-- «كل الأقسام» وفي آخر الصف زر البحث المتقدم (طلب حسن 01/12، بدل الزر الطويل في الأسفل) --}}
                    <div class="flex items-center gap-1">
                        <a href="{{ $r('products') }}" class="store-cat-all flex min-w-0 flex-1 items-center rounded-xl px-3 py-2.5 font-bold hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('كل الأقسام') }}</a>
                        <button type="button" class="store-cat-search-btn flex shrink-0 items-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800" data-cat-search-open aria-haspopup="dialog" aria-controls="catSearch" title="{{ __('بحث متقدم في الأقسام') }}">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>{{ __('بحث') }}
                        </button>
                    </div>
                @endif
                <ul class="space-y-0.5" role="list">
                    @foreach ($kids as $c)
                        <li class="store-cat-item flex items-center gap-1" data-cat="{{ $c['cat'] }}">
                            <a href="{{ $r('products', ['c' => $c['cat']]) }}" @class(['flex min-w-0 flex-1 items-center gap-3 rounded-xl px-2 py-1.5 hover:bg-slate-100 dark:hover:bg-slate-800', 'bg-slate-100 font-semibold dark:bg-slate-800' => $curCat === $c['cat']]) @if ($curCat === $c['cat']) aria-current="page" @endif>
                                @include('store.cat-thumb', ['c' => $c, 'class' => 'size-10 rounded-lg', 'logoUrl' => $logo])
                                <span class="store-cat-name min-w-0 flex-1 truncate">{{ $c['name'] }}</span>
                                <span class="store-cat-count text-xs text-slate-400 tabular-nums">{{ $c['count'] }}</span>
                            </a>
                            @if ($c['children'])
                                <button type="button" class="grid size-9 shrink-0 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" data-cat-open="{{ $c['cat'] }}" aria-label="{{ __('الأقسام الفرعية في :name', ['name' => $c['name']]) }}" title="{{ __('أقسام فرعية: :count', ['count' => $c['children']]) }}">
                                    <svg class="h-4 w-4 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                                </button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
</div>
