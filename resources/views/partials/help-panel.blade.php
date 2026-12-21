{{-- محتوى لوحة «تحتاج مساعدة؟» (TAS-3634): يُحمَّل عند فتح اللوحة أول مرة من me.help --}}
@php $arrow = \App\Support\Locales::dir() === 'rtl' ? '←' : '→'; $now = collect($help['topics'])->firstWhere('key', $help['current']); @endphp
@if ($now)
    <section class="rounded-2xl border border-slate-900 p-4 dark:border-white" data-help-now>
        <p class="text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('عن هذه الشاشة') }}</p>
        <h3 class="mt-1 font-bold text-slate-900 dark:text-white">{{ $now['title'] }}</h3>
        <p class="mt-2 text-sm leading-7 text-slate-600 dark:text-slate-300">{{ $now['text'] }}</p>
    </section>
@endif

@if ($help['articles']['screen'])
    <section class="space-y-2" data-help-screen-articles>
        <p class="text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('مقالات لهذه الشاشة') }}</p>
        @foreach ($help['articles']['screen'] as $a)
            <a href="{{ $a['url'] }}" target="_blank" rel="noopener" class="flex items-start gap-3 rounded-2xl border border-slate-200 p-3 hover:border-slate-900 dark:border-slate-800 dark:hover:border-white">
                <svg class="mt-0.5 size-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h4"/></svg>
                <span class="min-w-0 flex-1"><span class="block text-sm font-bold text-slate-900 dark:text-white">{{ $a['title'] }}</span>@if ($a['summary'])<span class="mt-0.5 line-clamp-2 block text-xs leading-5 text-slate-500">{{ $a['summary'] }}</span>@endif</span>
            </a>
        @endforeach
    </section>
@endif

@if ($help['assistant'] || $help['support'])
    <section class="grid gap-3 {{ $help['assistant'] && $help['support'] ? 'sm:grid-cols-2' : '' }}" data-help-actions>
        @if ($a = $help['assistant'])
            <a href="{{ $a['url'] }}" class="group/card flex flex-col rounded-2xl border border-slate-200 p-4 transition hover:border-slate-900 hover:shadow-md dark:border-slate-800 dark:hover:border-white">
                <span class="flex items-center justify-between gap-2">
                    <span class="grid size-9 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linejoin="round" d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3zM18 15l.8 2.2L21 18l-2.2.8L18 21l-.8-2.2L15 18l2.2-.8L18 15z"/></svg></span>
                    @if ($a['pending'])
                        <span class="rounded-full bg-slate-900 px-2 py-0.5 text-xs font-bold text-white dark:bg-white dark:text-slate-900">{{ trans_choice('{1} تغيير ينتظرك|{2} تغييران ينتظرانك|[3,10] :count تغييرات تنتظرك|[11,*] :count تغييرًا ينتظرك', $a['pending'], ['count' => $a['pending']]) }}</span>
                    @endif
                </span>
                <span class="mt-3 font-bold text-slate-900 dark:text-white">{{ \App\Support\Brand::assistant() }}</span>
                <span class="mt-1 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ $a['connected'] ? trans_choice('{1} مربوط بمساعد واحد.|{2} مربوط بمساعدَين.|[3,10] مربوط بـ :count مساعدات.|[11,*] مربوط بـ :count مساعدًا.', $a['connected'], ['count' => $a['connected']]).' '.__('راجع ما ينتظر موافقتك وما نفّذه.') : __('اربطه بـ Claude أو ChatGPT ليضيف الأصناف ويعدّل الأسعار ويحاسب بموافقتك.') }}</span>
                <span class="mt-3 text-sm font-bold underline-offset-4 group-hover/card:underline">{{ $a['connected'] ? __('فتح المساعدات') : __('اربط مساعدك') }} {{ $arrow }}</span>
            </a>
        @endif
        @if ($s = $help['support'])
            <div class="flex flex-col rounded-2xl border border-slate-200 p-4 dark:border-slate-800">
                <span class="grid size-9 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linejoin="round" d="M4 5h16v11H9l-5 4V5z"/><path stroke-linecap="round" d="M8 9.5h8M8 12.5h5"/></svg></span>
                <span class="mt-3 font-bold text-slate-900 dark:text-white">{{ __('تحدّث مع فريق الدعم') }}</span>
                @forelse ($s['open'] as $c)
                    <a href="{{ $c['url'] }}" class="mt-2 flex items-center gap-2 rounded-lg bg-slate-50 px-2.5 py-1.5 text-sm hover:bg-slate-100 dark:bg-slate-900 dark:hover:bg-slate-800">
                        <span class="min-w-0 flex-1 truncate">{{ $c['subject'] }}</span>
                        @if ($c['unread'])<span class="grid min-w-5 place-items-center rounded-full bg-red-600 px-1 text-[11px] font-bold leading-5 text-white">{{ $c['unread'] }}</span>@endif
                    </a>
                @empty
                    <span class="mt-1 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('اكتب مشكلتك أو سؤالك، ويرد عليك الفريق هنا وفي التنبيهات.') }}</span>
                @endforelse
                @if ($s['new'])<a href="{{ $s['new'] }}" class="btn btn-primary mt-3 !py-2 text-sm">{{ __('تذكرة جديدة') }}</a>@else<a href="{{ $s['url'] }}" class="btn btn-ghost mt-3 !py-2 text-sm">{{ __('دعم المنصة') }}</a>@endif
            </div>
        @endif
    </section>
@endif

<section>
    <h3 class="mb-2 flex items-center justify-between text-sm font-bold text-slate-900 dark:text-white">
        <span>{{ __('شرح النظام') }}</span>
        <span class="text-xs font-normal text-slate-500" data-help-count></span>
    </h3>
    <div class="divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800" data-help-list>
        @foreach ($help['topics'] as $t)
            <details class="group/t" data-help-topic data-search="{{ $t['title'].' '.$t['text'] }}">
                <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-slate-900 [&::-webkit-details-marker]:hidden">
                    <span class="min-w-0 flex-1">{{ $t['title'] }}</span>
                    <svg class="size-4 shrink-0 text-slate-400 transition group-open/t:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                </summary>
                <div class="px-4 pb-4">
                    <p class="text-sm leading-7 text-slate-600 dark:text-slate-300">{{ $t['text'] }}</p>
                    @if ($t['url'] && $t['key'] !== $help['current'])<a href="{{ $t['url'] }}" class="mt-2 inline-block text-sm font-bold underline underline-offset-4">{{ __('افتح الشاشة') }} {{ $arrow }}</a>@endif
                </div>
            </details>
        @endforeach
        @foreach ($help['articles']['all'] as $a)
            <details class="group/t" data-help-topic data-search="{{ $a['title'].' '.$a['summary'].' '.$a['category'] }}">
                <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-slate-900 [&::-webkit-details-marker]:hidden">
                    <span class="min-w-0 flex-1">{{ $a['title'] }}</span>
                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('مقالة') }}</span>
                </summary>
                <div class="px-4 pb-4">
                    @if ($a['summary'])<p class="text-sm leading-7 text-slate-600 dark:text-slate-300">{{ $a['summary'] }}</p>@endif
                    <a href="{{ $a['url'] }}" target="_blank" rel="noopener" class="mt-2 inline-block text-sm font-bold underline underline-offset-4">{{ __('اقرأ المقالة') }} {{ $arrow }}</a>
                </div>
            </details>
        @endforeach
    </div>
    <a href="{{ $help['articles']['home'] }}" target="_blank" rel="noopener" class="mt-3 flex items-center justify-center gap-2 rounded-2xl bg-slate-100 px-4 py-3 text-sm font-bold hover:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-800" data-help-center-link>{{ __('تصفح مركز المساعدة') }} {{ $arrow }}</a>
    <p class="hidden rounded-2xl border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500 dark:border-slate-700" data-help-empty>
        {{ __('لا يوجد شرح بهذه الكلمات.') }}
        @if ($help['support']['new'] ?? null)<a href="{{ $help['support']['new'] }}" class="font-bold underline underline-offset-4">{{ __('اسأل فريق الدعم') }}</a>@endif
    </p>
</section>
