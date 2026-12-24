{{-- المبدّل بين لوحة الفروع ولوحة كل متجر إلكتروني (TAS-2885)، بالفترة نفسها، بجوار عنوان اللوحة (titleAside، طلب حسن #35) --}}
@if ($stores->isNotEmpty())
    @php
        $keep = array_filter(request()->only('range', 'from', 'to'));
        // المتجر الإلكتروني وحده لا «فروع» له (TAS-3921): اللوحة العامة «نظرة عامة»
        $swEst = auth()->user()->establishment;
        $overview = $swEst && \App\Services\BranchChannels::forEstablishment($swEst) === ['store'] && ! in_array('pos', \App\Platform\PosControls::scopes($swEst), true) ? __('نظرة عامة') : __('الفروع');
    @endphp
    <nav class="hidden min-w-0 max-w-full gap-1 sm:flex overflow-x-auto rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" aria-label="{{ __('عرض لوحة التحكم') }}" data-dash-switch>
        <a href="{{ route('dashboard', $keep) }}" @class(['flex shrink-0 items-center gap-2 whitespace-nowrap rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => ! $active, 'text-slate-500 hover:text-slate-900 dark:hover:text-white' => $active]) @if (! $active) aria-current="page" @endif>
            <x-icon name="receipt" class="!size-4" />{{ $overview }}
        </a>
        @foreach ($stores as $s)
            <a href="{{ route('dashboard', $keep + ['store' => $s->public_id]) }}" @class(['flex shrink-0 items-center gap-2 whitespace-nowrap rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $active?->is($s), 'text-slate-500 hover:text-slate-900 dark:hover:text-white' => ! $active?->is($s)]) @if ($active?->is($s)) aria-current="page" @endif>
                <x-icon name="cart" class="!size-4" />{{ $stores->count() > 1 ? __('المتجر: :name', ['name' => $s->name]) : __('المتجر الإلكتروني') }}
            </a>
        @endforeach
    </nav>
    {{-- الجوال: قائمة منسدلة صغيرة في سطر العنوان نفسه (طلب حسن #36 «دروب وتبديل») --}}
    @php $current = $active ? ($stores->count() > 1 ? __('المتجر: :name', ['name' => $active->name]) : __('المتجر الإلكتروني')) : $overview; @endphp
    <details class="relative shrink-0 sm:hidden" data-dash-drop>
        <summary class="flex cursor-pointer list-none items-center gap-1.5 rounded-xl bg-slate-100 px-3 py-1.5 text-sm font-semibold dark:bg-slate-800" aria-label="{{ __('عرض لوحة التحكم') }}">
            <x-icon :name="$active ? 'cart' : 'receipt'" class="!size-4" /><span class="max-w-36 truncate">{{ $current }}</span>
            <svg class="size-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
        </summary>
        <div class="absolute end-0 z-40 mt-1.5 w-56 rounded-xl border border-slate-200 bg-white p-1 text-sm shadow-lg dark:border-slate-700 dark:bg-slate-900" role="menu">
            <a href="{{ route('dashboard', $keep) }}" role="menuitem" @class(['flex items-center gap-2 rounded-lg px-3 py-2', 'bg-slate-100 font-semibold dark:bg-slate-800' => ! $active, 'hover:bg-slate-50 dark:hover:bg-slate-800/60' => $active])><x-icon name="receipt" class="!size-4" />{{ $overview }}@if (! $active)<span class="ms-auto">✓</span>@endif</a>
            @foreach ($stores as $s)
                <a href="{{ route('dashboard', $keep + ['store' => $s->public_id]) }}" role="menuitem" @class(['flex items-center gap-2 rounded-lg px-3 py-2', 'bg-slate-100 font-semibold dark:bg-slate-800' => $active?->is($s), 'hover:bg-slate-50 dark:hover:bg-slate-800/60' => ! $active?->is($s)])><x-icon name="cart" class="!size-4" /><span class="truncate">{{ $stores->count() > 1 ? __('المتجر: :name', ['name' => $s->name]) : __('المتجر الإلكتروني') }}</span>@if ($active?->is($s))<span class="ms-auto">✓</span>@endif</a>
            @endforeach
        </div>
    </details>
@endif
