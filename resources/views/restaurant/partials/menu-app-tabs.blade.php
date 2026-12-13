{{-- تبويبات نمط التطبيقات (TAS-3157): الرئيسية، وطلباتي، والنقاط، والمزيد (TAS-3408) — بترتيب التاجر وأيقوناته وشكله (TAS-3166) --}}
@php $tStyle = $d['tabs_style']; @endphp
<nav class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95" style="padding-bottom: env(safe-area-inset-bottom)" aria-label="{{ __('التبويبات') }}" data-app-tabs data-tabs-style="{{ $tStyle }}">
    <div class="mx-auto grid {{ $wrap }}" style="grid-template-columns: repeat({{ count($tabs) }}, minmax(0, 1fr))">
        @foreach ($tabs as $t)
            <button type="button" data-tab="{{ $t }}" @if ($t === 'home') aria-current="page" @endif onclick="M.tab('{{ $t }}')" @if ($tStyle === 'icons') aria-label="{{ __(\App\Support\MenuDesign::TABS[$t]) }}" @endif
                @class(['group flex flex-col items-center gap-0.5 text-slate-500 aria-[current=page]:text-brand-600', 'py-2 text-[11px] font-semibold' => $tStyle === 'both', 'py-3' => $tStyle === 'icons', 'py-3.5 text-sm font-bold' => $tStyle === 'labels'])>
                @if ($tStyle !== 'labels'){{ \App\Support\MenuArt::icon($d['tab_icons'][$t], $tStyle === 'icons' ? 'size-7' : 'size-6') }}@endif
                @if ($tStyle !== 'icons')<span>{{ __(\App\Support\MenuDesign::TABS[$t]) }}</span>@endif
            </button>
        @endforeach
    </div>
</nav>
