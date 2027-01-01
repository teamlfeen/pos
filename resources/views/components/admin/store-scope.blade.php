{{-- القائمة المنسدلة بجوار «المتاجر» (TAS-3877): الإنتاج أو التجربة أو الكل، ويُحفظ الاختيار في جهاز المشرف --}}
@php
    $scope = \App\Platform\StoreScope::current();
    $scopeCounts = \App\Platform\StoreScope::counts();
    $dot = fn (string $key) => match ($key) {
        'live' => 'bg-slate-900 dark:bg-white',
        'demo' => 'border-2 border-dashed border-slate-500 dark:border-slate-400',
        default => 'border-2 border-slate-900 bg-[linear-gradient(90deg,currentColor_50%,transparent_50%)] text-slate-900 dark:border-white dark:text-white',
    };
@endphp
<details class="text-base sm:relative font-normal tracking-normal" data-admin-pop data-store-scope="{{ $scope }}">
    <summary class="flex h-9 cursor-pointer list-none items-center gap-2 rounded-full border border-slate-300 bg-white ps-3 pe-2 text-sm font-semibold shadow-sm hover:border-slate-400 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-slate-500 [&::-webkit-details-marker]:hidden" aria-label="{{ __('نطاق المتاجر') }}: {{ __(\App\Platform\StoreScope::label()) }}">
        <span class="size-2.5 shrink-0 rounded-full {{ $dot($scope) }}" aria-hidden="true"></span>
        <span class="whitespace-nowrap">{{ __(\App\Platform\StoreScope::label()) }}</span>
        <span class="rounded-full bg-slate-100 px-1.5 text-xs tabular-nums text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $scopeCounts[$scope] }}</span>
        <svg class="size-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
    </summary>
    <div class="absolute inset-x-0 top-full z-40 mt-2 sm:end-auto sm:w-72 overflow-hidden rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl dark:border-slate-700 dark:bg-slate-900" role="menu">
        <p class="px-3 pb-1 pt-2 text-[11px] font-bold text-slate-400">{{ __('اعرض متاجر') }}</p>
        @foreach (\App\Platform\StoreScope::OPTIONS as $key => [$label, $hint])
            <form method="POST" action="{{ route('admin.store-scope') }}">@csrf
                <input type="hidden" name="scope" value="{{ $key }}">
                <button role="menuitemradio" aria-checked="{{ $key === $scope ? 'true' : 'false' }}" @class(['flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start hover:bg-slate-100 dark:hover:bg-slate-800', 'bg-slate-100 dark:bg-slate-800' => $key === $scope]) data-scope-option="{{ $key }}">
                    <span class="size-2.5 shrink-0 rounded-full {{ $dot($key) }}" aria-hidden="true"></span>
                    <span class="min-w-0 flex-1"><span class="block text-sm font-semibold">{{ __($label) }}</span><span class="block text-xs text-slate-500">{{ __($hint) }}</span></span>
                    <span class="text-xs font-semibold tabular-nums text-slate-500">{{ $scopeCounts[$key] }}</span>
                    <svg @class(['size-4 shrink-0', 'invisible' => $key !== $scope]) fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12l5 5L20 7"/></svg>
                </button>
            </form>
        @endforeach
        <p class="border-t border-slate-100 px-3 pb-1.5 pt-2 text-xs text-slate-500 dark:border-slate-800">{{ __('يُطبّق على قائمة المتاجر والنظرة العامة والمدفوعات وطلبات الخدمات، ويُحفظ في جهازك.') }}</p>
    </div>
</details>
