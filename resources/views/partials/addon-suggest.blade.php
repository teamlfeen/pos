{{-- اقتراح الإضافات في الشاشة التي تحتاجها (TAS-2951): ما يناسب نشاط المنشأة من $only ولم يُفعّل بعد، لصاحب صلاحية الإعدادات.
     يُخفى بزر لكل شاشة على هذا الجهاز (localStorage) --}}
@php
    $asKeys = auth()->user()->can('settings') ? \App\Support\AddonFit::suggestions(auth()->user()->establishment, $only) : [];
    $asId = 'addon-suggest:'.($where ?? request()->route()?->getName());
@endphp
@if ($asKeys)
    <div class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border border-dashed border-slate-300 p-3 text-sm dark:border-slate-700" data-addon-suggest-bar="{{ $asId }}" hidden>
        <svg class="size-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v3M5.6 5.6l2.1 2.1M3 12h3M18 12h3M16.3 7.7l2.1-2.1M9 18h6M10 21h4M12 8a4 4 0 0 0-2 7.5V18h4v-2.5A4 4 0 0 0 12 8z"/></svg>
        <span class="font-semibold">{{ __('إضافات تناسب نشاطك:') }}</span>
        @foreach ($asKeys as $key)
            @if (\App\Support\Addons::isPaid($key))
                <a href="{{ route('addons.index', ['q' => __(\App\Support\Addons::ALL[$key][0])]) }}" class="chip" data-addon-suggest="{{ $key }}">{{ __(\App\Support\Addons::ALL[$key][0]) }}</a>
            @else
                <form method="POST" action="{{ route('addons.update', $key) }}" class="contents">@csrf @method('PUT')<input type="hidden" name="on" value="1">
                    <button class="chip" data-addon-suggest="{{ $key }}" title="{{ __(\App\Support\Addons::ALL[$key][1]) }}">+ {{ __(\App\Support\Addons::ALL[$key][0]) }}</button>
                </form>
            @endif
        @endforeach
        <a href="{{ route('addons.index') }}" class="text-xs underline">{{ __('كل الإضافات') }}</a>
        <button type="button" class="ms-auto text-slate-500 hover:text-slate-900 dark:hover:text-white" aria-label="{{ __('إخفاء الاقتراح') }}" data-addon-suggest-close>✕</button>
    </div>
    <script>
        (() => {
            const bar = document.currentScript.previousElementSibling, id = bar.dataset.addonSuggestBar;
            bar.hidden = localStorage.getItem(id) === '1';
            bar.querySelector('[data-addon-suggest-close]').addEventListener('click', () => { localStorage.setItem(id, '1'); bar.hidden = true; });
        })();
    </script>
@endif
