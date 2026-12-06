{{-- نمط تطبيقات الطلب (TAS-3157): طريقة الطلب والنقاط والسلة في الشريط العلوي، ثم البحث والأقسام --}}
<header class="sticky top-0 z-20 border-b border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95" data-menu-app>
    <div class="mx-auto flex {{ $wrap }} items-center gap-2 px-4 pt-3 pb-2">
        @if ($logo)
            <img src="{{ $logo }}" alt="" data-menu-logo class="size-10 shrink-0 rounded-xl bg-white object-contain p-0.5">
        @else
            <div class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-600 text-lg font-bold text-on-brand">{{ mb_substr($brand, 0, 1) }}</div>
        @endif
        @if ($ways)
            <button type="button" onclick="M.way()" class="min-w-0 flex-1 text-start" data-app-way>
                <span class="block truncate text-[11px] leading-4 text-slate-500">{{ $brand }}</span>
                <span class="flex min-w-0 items-center gap-1 font-bold leading-5">
                    <svg class="size-4 shrink-0 text-brand-600" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0114 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
                    <span class="truncate" data-way-name data-way-empty="{{ __('اختر طريقة الطلب') }}">{{ __('اختر طريقة الطلب') }}</span>
                    <svg class="size-3.5 shrink-0 opacity-60" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                </span>
            </button>
        @else
            <div class="min-w-0 flex-1">
                <h1 class="md-h truncate text-lg font-bold leading-6">{{ $brand }}</h1>
                @if ($switch)<div class="truncate text-xs text-slate-500">{{ __($branch->name) }}</div>@endif
            </div>
        @endif
        @if (in_array('points', $tabs, true))
            <button type="button" id="mAppPts" onclick="M.tab('points')" class="hidden shrink-0 items-center gap-1 rounded-full border border-slate-300 px-2.5 py-1.5 text-xs font-bold tabular-nums dark:border-slate-700" aria-label="{{ __('النقاط') }}">
                <svg class="size-4 text-amber-500" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.9 6.3 6.9.7-5.2 4.6 1.5 6.8L12 16.9 5.9 20.4l1.5-6.8L2.2 9l6.9-.7z"/></svg><span data-pts>0</span>
            </button>
        @endif
        @if ($ordering)
            <button type="button" id="mCartBtn" data-always onclick="M.cart()" class="relative flex shrink-0 items-center gap-1.5 rounded-full bg-brand-600 px-3 py-2 text-sm font-bold text-on-brand" aria-label="{{ __('السلة') }}">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2l2.4 11.2a1 1 0 001 .8h9.2a1 1 0 001-.8L20 8H6.2"/><circle cx="9" cy="20" r="1.3"/><circle cx="17" cy="20" r="1.3"/></svg>
                <span id="mCount" class="tabular-nums">0</span><b id="mSum" class="hidden tabular-nums"></b>
            </button>
        @endif
    </div>
    <div class="mx-auto flex {{ $wrap }} items-center gap-2 px-4 pb-2">
        <label class="sr-only" for="mQ">{{ __('ابحث في القائمة') }}</label>
        <div class="relative min-w-0 flex-1">
            <svg class="pointer-events-none absolute inset-y-0 start-3 my-auto size-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input id="mQ" type="text" inputmode="search" class="input !rounded-full !py-2 !ps-9" placeholder="{{ __('ابحث عن صنف') }}" autocomplete="off" enterkeyhint="search">
        </div>
        <a href="{{ request()->url() }}?lang={{ $en ? 'ar' : 'en' }}" class="btn btn-ghost shrink-0 !px-3 text-sm font-bold" lang="{{ $en ? 'ar' : 'en' }}" hreflang="{{ $en ? 'ar' : 'en' }}">{{ $en ? 'عربي' : 'EN' }}</a>
        <button type="button" @class(['btn btn-ghost shrink-0 !px-3', 'hidden' => $d['mode'] !== 'toggle']) onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'" aria-label="{{ __('الوضع الداكن') }}">◐</button>
    </div>
    @if (count($menu) > 1)
        <nav class="mx-auto flex {{ $wrap }} gap-2 overflow-x-auto px-4 pb-3" aria-label="{{ __('التصنيفات') }}" id="mCats">
            @foreach ($menu as $i => $c)
                <a href="#c{{ $i }}" data-cat="{{ $i }}" class="md-chip inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap border border-slate-300 px-3 py-1 text-sm font-semibold dark:border-slate-700">@if ($c['icon'] ?? null)<span class="size-4 shrink-0">{!! $c['icon'] !!}</span>@endif{{ $c['name'] }}</a>
            @endforeach
        </nav>
    @endif
</header>
