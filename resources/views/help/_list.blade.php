{{-- قائمة مقالات في مركز المساعدة: $articles، و$showCategory لإظهار القسم تحت العنوان --}}
@php $H = \App\Support\HelpCenter::class; $arrow = app()->getLocale() === 'en' ? '→' : '←'; @endphp
<ul class="divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800" data-help-articles>
    @foreach ($articles as $a)
        <li><a href="{{ $H::url('article', [$a->category, $a]) }}" class="group flex items-start gap-4 px-5 py-4 hover:bg-slate-50 dark:hover:bg-slate-900">
            <span class="mt-0.5 grid size-9 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200" aria-hidden="true">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24"><path d="M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h4"/></svg>
            </span>
            <span class="min-w-0 flex-1">
                <span class="block font-bold text-slate-950 group-hover:underline dark:text-white">{{ $a->label() }}</span>
                @if ($a->intro())<span class="mt-1 block text-sm leading-6 text-slate-600 dark:text-slate-400">{{ $a->intro() }}</span>@endif
                <span class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-500">
                    @if ($showCategory ?? false)<span>{{ $a->category->label() }}</span>@endif
                    <span>{{ trans_choice('{1} دقيقة قراءة|{2} دقيقتا قراءة|[3,10] :count دقائق قراءة|[11,*] :count دقيقة قراءة', $a->readMinutes(), ['count' => $a->readMinutes()]) }}</span>
                    @if ($a->countries)<span>{{ __('متاح في: :list', ['list' => collect($a->countries)->map(fn ($c) => __(\App\Models\HelpArticle::COUNTRIES[$c] ?? $c))->implode('، ')]) }}</span>@endif
                </span>
            </span>
            <span class="mt-2 text-slate-400" aria-hidden="true">{{ $arrow }}</span>
        </a></li>
    @endforeach
</ul>
