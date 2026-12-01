@php
    $out = $t['stock'] !== null && $t['stock'] <= 0;
    $money = fn ($v) => number_format((float) $v, 2);
@endphp
<article class="store-card group relative flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white transition hover:shadow-lg dark:border-slate-800 dark:bg-slate-900" data-tile="{{ $t['key'] }}">
    <a href="{{ $t['url'] }}" class="store-card-media relative block aspect-square bg-white dark:bg-slate-800">
        @if ($t['img'])
            <img src="{{ $t['img'] }}" alt="{{ $t['name'] }}" loading="lazy" class="h-full w-full object-contain p-3 transition group-hover:scale-105">
        @else
            <span class="flex h-full w-full items-center justify-center text-5xl font-bold text-slate-200 dark:text-slate-700">{{ mb_substr(trim($t['name']), 0, 1) }}</span>
        @endif
        @if ($out)<span class="absolute start-2 top-2 rounded-full bg-slate-900/80 px-2 py-0.5 text-[11px] font-medium text-white">{{ __('نفدت الكمية') }}</span>
        @elseif ($t['stock'] !== null && $t['stock'] <= 5)<span class="absolute start-2 top-2 rounded-full bg-white/90 px-2 py-0.5 text-[11px] font-medium text-slate-700 ring-1 ring-slate-200 dark:bg-slate-900/90 dark:text-slate-200 dark:ring-slate-700">{{ __('كمية محدودة') }}</span>@endif
    </a>
    @isset($t['pid'])
        <button type="button" data-fav="{{ $t['pid'] }}" aria-pressed="false" aria-label="{{ __('أضف إلى المفضلة') }}" class="fav-btn absolute end-2 top-2 z-[1] grid h-9 w-9 place-items-center rounded-full bg-white/90 text-slate-500 shadow-sm ring-1 ring-slate-200 backdrop-blur transition hover:text-slate-900 dark:bg-slate-900/90 dark:text-slate-400 dark:ring-slate-700 dark:hover:text-white">
            <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20s-7-4.4-9.2-8.6C1.2 8.3 3 4.5 6.6 4.5c2.1 0 3.5 1.2 5.4 3.2 1.9-2 3.3-3.2 5.4-3.2 3.6 0 5.4 3.8 3.8 6.9C19 15.6 12 20 12 20z"/></svg>
        </button>
    @endisset
    <div class="store-card-body flex flex-1 flex-col p-3">
        @if ($t['brand'])<div class="truncate text-[11px] uppercase tracking-wide text-slate-500">{{ $t['brand'] }}</div>@endif
        <a href="{{ $t['url'] }}" class="line-clamp-2 min-h-10 text-sm font-medium leading-5 hover:underline">{{ $t['name'] }}</a>
        <div class="mt-2 font-bold tabular-nums">@if ($t['price_max'] > $t['price'])<span class="text-xs font-normal text-slate-500">{{ __('من') }} </span>@endif{{ $money($t['price']) }} <span class="text-xs font-normal text-slate-500">{{ $cur }}</span></div>
        <div class="store-card-actions mt-auto flex items-center gap-2 pt-3">
            <div class="min-w-0 flex-1">
            @if ($out)
                <button type="button" class="btn btn-ghost w-full !py-2 text-sm" data-notify="{{ $t['pid'] }}" data-notify-short aria-pressed="false">{{ __('نبّهني عند التوفر') }}</button>
            @elseif ($t['add'])
                <button type="button" class="btn btn-primary w-full !py-2 text-sm" data-add="{{ $t['add'] }}" data-stock="{{ $t['stock'] }}">{{ __('أضف للسلة') }}</button>
            @else
                <a href="{{ $t['url'] }}" class="btn btn-ghost w-full !py-2 text-sm">{{ __('اختر الخيارات') }}</a>
            @endif
            </div>
            @if (($quickView ?? false) && isset($t['pid']))
                {{-- العرض السريع (TAS-2817): بيانات المنتج وخياراته في نافذة تُحمَّل عند الضغط --}}
                <button type="button" data-quick="{{ $t['pid'] }}" class="grid h-9 w-9 shrink-0 place-items-center rounded-full border border-slate-200 text-slate-600 transition hover:border-slate-400 hover:text-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:border-slate-500 dark:hover:text-white" aria-label="{{ __('عرض سريع: :name', ['name' => $t['name']]) }}" title="{{ __('عرض سريع') }}" aria-haspopup="dialog">
                    <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/></svg>
                </button>
            @endif
        </div>
    </div>
</article>
