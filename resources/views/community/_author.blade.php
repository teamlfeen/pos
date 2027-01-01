{{-- اسم كاتب الموضوع أو الرد: الاسم الظاهر في المجتمع، وشارة «فريق لفين» لفريق المنصة (TAS-3768) --}}
<span class="inline-flex min-w-0 items-center gap-1.5">
    <span class="grid size-7 shrink-0 place-items-center rounded-full text-xs font-bold {{ $post->byTeam() ? 'bg-slate-950 text-white dark:bg-white dark:text-slate-950' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200' }}" aria-hidden="true">{{ mb_substr($post->authorName(), 0, 1) }}</span>
    <bdi class="truncate font-semibold text-slate-900 dark:text-white" data-author>{{ $post->authorName() }}</bdi>
    @if ($post->byTeam())<span class="shrink-0 rounded-full bg-slate-950 px-2 py-0.5 text-[11px] font-bold text-white dark:bg-white dark:text-slate-950" data-team-badge>{{ __('فريق لفين') }}</span>@endif
</span>
