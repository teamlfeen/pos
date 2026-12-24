{{-- ترقيم الصفحات في كل النظام (طلب حسن 21/12 #28): «عرض 1–20 من 24» وأزرار مستديرة بالأبيض والأسود، والصفحة الحالية ممتلئة،
     والأسهم تتبع اتجاه اللغة، وعلى الجوال السابق والتالي مع رقم الصفحة فقط --}}
@if ($paginator->hasPages())
    @php
        $btn = 'inline-grid h-9 min-w-9 place-items-center rounded-xl px-2.5 text-sm font-semibold tabular-nums transition';
        $idle = $btn.' border border-slate-200 bg-white text-slate-700 hover:border-slate-900 hover:text-slate-950 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:border-white dark:hover:text-white';
        $off = $btn.' border border-slate-100 text-slate-300 dark:border-slate-800 dark:text-slate-600';
        $prev = '<svg class="size-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 6l-6 6 6 6"/></svg>';
        $next = '<svg class="size-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6"/></svg>';
    @endphp
    <nav role="navigation" aria-label="{{ __('ترقيم الصفحات') }}" class="flex flex-wrap items-center justify-between gap-3" data-pager>
        <p class="text-sm text-slate-500 dark:text-slate-400">
            @if ($paginator->firstItem())
                {!! __('عرض :from–:to من :total', ['from' => '<span class="font-semibold tabular-nums text-slate-800 dark:text-slate-200">'.$paginator->firstItem().'</span>', 'to' => '<span class="font-semibold tabular-nums text-slate-800 dark:text-slate-200">'.$paginator->lastItem().'</span>', 'total' => '<span class="font-semibold tabular-nums text-slate-800 dark:text-slate-200">'.$paginator->total().'</span>']) !!}
            @endif
        </p>
        <div class="flex items-center gap-1.5">
            @if ($paginator->onFirstPage())
                <span class="{{ $off }}" aria-disabled="true" aria-label="{{ __('السابق') }}">{!! $prev !!}</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $idle }}" aria-label="{{ __('السابق') }}">{!! $prev !!}</a>
            @endif

            <span class="px-2 text-sm tabular-nums text-slate-500 sm:hidden">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="hidden h-9 min-w-6 place-items-center text-sm text-slate-400 sm:inline-grid" aria-disabled="true">…</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="{{ str_replace('inline-grid', 'hidden sm:inline-grid', $btn) }} bg-slate-950 text-white dark:bg-white dark:text-slate-950" aria-current="page">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="{{ str_replace('inline-grid', 'hidden sm:inline-grid', $idle) }}" aria-label="{{ __('الصفحة :n', ['n' => $page]) }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $idle }}" aria-label="{{ __('التالي') }}">{!! $next !!}</a>
            @else
                <span class="{{ $off }}" aria-disabled="true" aria-label="{{ __('التالي') }}">{!! $next !!}</span>
            @endif
        </div>
    </nav>
@endif
