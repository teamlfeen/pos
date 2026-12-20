{{-- البحث وشرائح الأقسام: داخل الرأس، أو شريطًا ثابتًا تحت بطاقات الطرق (TAS-3410) --}}
@if ($d['search'] === 'header')
    <div class="mx-auto {{ $wrap }} px-4 pb-2">
        <label class="sr-only" for="mQ">{{ __('ابحث في القائمة') }}</label>
        <div class="relative">
            <svg class="pointer-events-none absolute inset-y-0 start-3 my-auto size-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input id="mQ" type="text" inputmode="search" class="input !rounded-full !py-2 !ps-9" @include('restaurant.partials.menu-search-hint', ['default' => $app ? __('ابحث عن صنف') : __('ابحث في القائمة')]) autocomplete="off" enterkeyhint="search">
        </div>
    </div>
@endif
@if (count($menu) > 1)
    <nav @class(['mx-auto flex gap-2 overflow-x-auto px-4 pb-3', $wrap, 'lg:hidden' => $side && ! $app]) aria-label="{{ __('التصنيفات') }}" id="mCats">
        @foreach ($menu as $i => $c)
            <a href="#c{{ $i }}" data-cat="{{ $i }}" class="md-chip inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap border border-current/25 px-3 py-1 text-sm font-semibold">@if ($c['icon'] ?? null)<span class="size-4 shrink-0">{!! $c['icon'] !!}</span>@endif{{ $c['name'] }}</a>
        @endforeach
    </nav>
@endif
