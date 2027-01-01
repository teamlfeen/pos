@props(['icon' => null, 'title', 'desc' => null, 'tag' => 'div'])
{{-- صف إعداد على نمط البطاقات (TAS-3761): أيقونة، وعنوان، ووصف بسطر واحد، ثم الإجراء في $slot. tag="summary" يجعله رأس <details> بسهم --}}
<{{ $tag }} {{ $attributes->class(['flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4', 'cursor-pointer list-none select-none hover:bg-slate-50 dark:hover:bg-slate-800/40 [&::-webkit-details-marker]:hidden' => $tag === 'summary']) }}>
    @if ($icon)
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200" aria-hidden="true"><x-icon :name="$icon" class="size-5" /></span>
    @endif
    <span class="min-w-0 flex-1 basis-44">
        <span class="block font-semibold">{{ $title }}</span>
        @if ($desc)<span class="mt-0.5 block text-sm text-slate-500">{{ $desc }}</span>@endif
    </span>
    @if (trim($slot) !== '')<span class="flex flex-wrap items-center justify-end gap-2 max-sm:ms-14">{{ $slot }}</span>@endif
    @if ($tag === 'summary')
        <svg class="size-5 shrink-0 text-slate-400 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
    @endif
</{{ $tag }}>
