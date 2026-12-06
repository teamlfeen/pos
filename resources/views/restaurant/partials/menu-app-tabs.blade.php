{{-- تبويبات نمط التطبيقات (TAS-3157): الرئيسية، وطلباتي، والنقاط، وحسابي — كما اختارها التاجر --}}
@php
    $tabIcons = [
        'home' => 'M3 11l9-7 9 7v9a1 1 0 01-1 1h-5v-6h-6v6H4a1 1 0 01-1-1z',
        'orders' => 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6',
        'points' => 'M12 3l2.6 5.6 6.1.6-4.6 4.1 1.3 6L12 16.3 6.6 19.3l1.3-6L3.3 9.2l6.1-.6z',
        'account' => 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21a8 8 0 0116 0',
    ];
@endphp
<nav class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95" style="padding-bottom: env(safe-area-inset-bottom)" aria-label="{{ __('التبويبات') }}" data-app-tabs>
    <div class="mx-auto grid {{ $wrap }}" style="grid-template-columns: repeat({{ count($tabs) }}, minmax(0, 1fr))">
        @foreach ($tabs as $t)
            <button type="button" data-tab="{{ $t }}" @if ($t === 'home') aria-current="page" @endif onclick="M.tab('{{ $t }}')" class="group flex flex-col items-center gap-0.5 py-2 text-[11px] font-semibold text-slate-500 aria-[current=page]:text-brand-600">
                <svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $tabIcons[$t] }}"/></svg>
                <span>{{ __(\App\Support\MenuDesign::TABS[$t]) }}</span>
            </button>
        @endforeach
    </div>
</nav>
