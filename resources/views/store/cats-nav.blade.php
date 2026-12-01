{{-- زر «الأقسام» في رأس المتجر على الشاشات الواسعة (TAS-2788)، ومكانه من «تصميم المتجر»: بجانب الشعار أو في الطرف --}}
<nav @class(['store-cats hidden min-w-0 items-center gap-0.5 text-sm lg:flex', 'store-cats-end' => $catNav['nav'] === 'end']) aria-label="{{ __('الأقسام') }}" data-cats-nav data-cats-pos="{{ $catNav['nav'] }}">
    <details class="relative" data-cats-menu>
        <summary class="store-cats-btn flex cursor-pointer list-none items-center gap-1.5 rounded-full px-3 py-2 font-semibold hover:bg-slate-100 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h10"/></svg>{{ __('الأقسام') }}
            <svg class="h-3.5 w-3.5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </summary>
        <div @class(['store-cats-menu absolute top-full z-40 mt-2 flex max-h-[min(70vh,36rem)] w-80 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white text-slate-900 shadow-xl dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100', 'start-0' => $catNav['nav'] === 'start', 'end-0' => $catNav['nav'] === 'end'])>
            @include('store.cat-browser')
        </div>
    </details>
    @foreach ($topCats as $i => $c)
        <a href="{{ $r('products', ['c' => $c['cat']]) }}" @class(['store-cats-top shrink-0 truncate rounded-full px-3 py-2 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 max-w-40', 'hidden xl:block' => $i >= 2, 'hidden 2xl:block' => $i >= 3, 'bg-slate-100 font-semibold text-slate-900 dark:bg-slate-800 dark:text-white' => $curCat === $c['cat']]) data-top-cat>{{ $c['name'] }}</a>
    @endforeach
</nav>
