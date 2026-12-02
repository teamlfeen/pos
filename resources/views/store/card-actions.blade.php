{{-- زرا المفضلة والعرض السريع في بطاقة المنتج (TAS-2925): على زاوية الصورة عموديين، أو صغيرين بجوار الاسم ($inline) --}}
@php $btn = ($inline ?? false) ? 'h-8 w-8 ring-1 ring-slate-200 dark:ring-slate-700' : 'h-9 w-9 bg-white/90 shadow-sm ring-1 ring-slate-200 backdrop-blur dark:bg-slate-900/90 dark:ring-slate-700'; @endphp
@if ($fav)
    <button type="button" data-fav="{{ $t['pid'] }}" aria-pressed="false" aria-label="{{ __('أضف إلى المفضلة') }}" class="fav-btn grid shrink-0 place-items-center rounded-full text-slate-500 transition hover:text-slate-900 dark:text-slate-400 dark:hover:text-white {{ $btn }}">
        <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20s-7-4.4-9.2-8.6C1.2 8.3 3 4.5 6.6 4.5c2.1 0 3.5 1.2 5.4 3.2 1.9-2 3.3-3.2 5.4-3.2 3.6 0 5.4 3.8 3.8 6.9C19 15.6 12 20 12 20z"/></svg>
    </button>
@endif
@if ($quick)
    {{-- العرض السريع (TAS-2817): بيانات المنتج وخياراته في نافذة تُحمَّل عند الضغط --}}
    <button type="button" data-quick="{{ $t['pid'] }}" class="grid shrink-0 place-items-center rounded-full text-slate-500 transition hover:text-slate-900 dark:text-slate-400 dark:hover:text-white {{ $btn }}" aria-label="{{ __('عرض سريع: :name', ['name' => $t['name']]) }}" title="{{ __('عرض سريع') }}" aria-haspopup="dialog">
        <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/></svg>
    </button>
@endif
