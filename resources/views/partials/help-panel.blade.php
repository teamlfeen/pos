{{-- محتوى نافذة المساعدة (TAS-3634) وصندوق الدعم (TAS-3767): يُحمَّل عند أول فتح من me.help، وفيه أربعة أقسام
     تبدّل بينها تبويبات النافذة: الرئيسية (التحية والفريق والاختصارات وشرح الشاشة والبحث)، والرسائل (مساعد لفين ودعم لفين)، والأخبار، والتذاكر --}}
@php
    use App\Models\Conversation;
    use App\Services\Messaging;
    $arrow = \App\Support\Locales::dir() === 'rtl' ? '←' : '→';
    $now = collect($help['topics'])->firstWhere('key', $help['current']);
    $box = $help['box'];
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $ago = fn ($t) => $t ? $t->locale(app()->getLocale())->diffForHumans(['short' => true]) : '';
    $icons = [
        'spark' => 'M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3zM18 15l.8 2.2L21 18l-2.2.8L18 21l-.8-2.2L15 18l2.2-.8L18 15z',
        'chat' => 'M4 5h16v11H9l-5 4V5zM8 9.5h8M8 12.5h5',
        'book' => 'M4 5a2 2 0 012-2h13v16H6a2 2 0 00-2 2zM4 5v16M8 7h7M8 11h5',
        'users' => 'M17 20h5v-2a3 3 0 00-5.4-1.8M9 20H2v-2a3 3 0 015.4-1.8M15 7a3 3 0 11-6 0 3 3 0 016 0zM7 20v-2a5 5 0 0110 0v2',
        'ticket' => 'M4 7a2 2 0 012-2h12a2 2 0 012 2v2a2 2 0 000 4v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2a2 2 0 000-4zM10 5v12',
    ];
    $svg = fn ($k, $c = 'size-5') => '<svg class="'.$c.'" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="'.$icons[$k].'"/></svg>';
    $statusBadge = fn (Conversation $t) => ! $t->isOpen() ? __('مغلقة') : ($t->last_sender === 'platform' ? __('رد فريق المنصة') : __('بانتظار فريق المنصة'));
@endphp
<div data-box-counts='@json($box['counts'])' data-box-badge="{{ $help['badge'] }}" hidden></div>

{{-- ============ الرئيسية ============ --}}
<div class="space-y-5" data-box-pane="home">
    <section class="-mx-5 -mt-5 border-b border-slate-200 bg-slate-950 px-5 pb-6 pt-5 text-white dark:border-slate-800 dark:bg-slate-900" data-box-hero>
        <div class="flex items-center gap-1.5" aria-hidden="true">
            @foreach ($box['team'] as $i => $initial)
                <span class="-ms-2 grid size-9 place-items-center rounded-full border-2 border-slate-950 bg-white text-sm font-bold text-slate-950 first:ms-0 dark:border-slate-900">{{ $initial }}</span>
            @endforeach
            <span class="ms-2 inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-xs font-semibold"><span class="size-2 rounded-full bg-white"></span>{{ __('فريق الدعم متاح') }}</span>
        </div>
        <p class="mt-5 text-2xl font-bold leading-snug">{{ $box['greeting'] }}، {{ $box['name'] }}</p>
        <p class="mt-1 text-lg text-white/70">{{ __('جاهزون لمساعدتك.') }}</p>
    </section>

    <section class="grid grid-cols-2 gap-3" data-box-shortcuts>
        <button type="button" class="flex flex-col items-start gap-2 rounded-2xl border border-slate-200 p-3.5 text-start transition hover:border-slate-900 dark:border-slate-800 dark:hover:border-white" data-box-go="assistant">
            <span class="grid size-9 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800">{!! $svg('spark') !!}</span>
            <span class="text-sm font-bold">{{ __('اسأل مساعد لفين') }}</span>
            <span class="text-xs leading-5 text-slate-500">{{ \App\Support\AiSupport::on() ? __('محادثة ذكية تجيبك فورًا، وتحوّلك إلى الفريق عند الحاجة') : __('إجابة فورية من الشرح والمقالات') }}</span>
        </button>
        @if ($help['support'])
            <button type="button" class="flex flex-col items-start gap-2 rounded-2xl border border-slate-200 p-3.5 text-start transition hover:border-slate-900 dark:border-slate-800 dark:hover:border-white" data-box-go="support">
                <span class="grid size-9 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800">{!! $svg('chat') !!}</span>
                <span class="text-sm font-bold">{{ __('تحدّث مع فريق الدعم') }}</span>
                <span class="text-xs leading-5 text-slate-500">{{ __('محادثة مباشرة مع فريق لفين') }}</span>
            </button>
        @endif
        <a href="{{ $help['articles']['home'] }}" target="_blank" rel="noopener" class="flex flex-col items-start gap-2 rounded-2xl border border-slate-200 p-3.5 transition hover:border-slate-900 dark:border-slate-800 dark:hover:border-white" data-help-center-link>
            <span class="grid size-9 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800">{!! $svg('book') !!}</span>
            <span class="text-sm font-bold">{{ __('مركز المساعدة') }}</span>
            <span class="text-xs leading-5 text-slate-500">{{ __('مقالات وأسئلة شائعة خطوة بخطوة') }}</span>
        </a>
        <a href="{{ \App\Services\Community::url('home') }}" target="_blank" rel="noopener" class="flex flex-col items-start gap-2 rounded-2xl border border-slate-200 p-3.5 transition hover:border-slate-900 dark:border-slate-800 dark:hover:border-white" data-help-community-link>
            <span class="grid size-9 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800">{!! $svg('users') !!}</span>
            <span class="text-sm font-bold">{{ __('مجتمع التجار') }}</span>
            <span class="text-xs leading-5 text-slate-500">{{ __('اسأل تجارًا مثلك وشارك تجربتك') }}</span>
        </a>
        @if ($box['canTicket'])
            <button type="button" class="flex flex-col items-start gap-2 rounded-2xl border border-slate-200 p-3.5 text-start transition hover:border-slate-900 dark:border-slate-800 dark:hover:border-white" data-box-go="ticket">
                <span class="grid size-9 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800">{!! $svg('ticket') !!}</span>
                <span class="text-sm font-bold">{{ __('تذكرة جديدة') }}</span>
                <span class="text-xs leading-5 text-slate-500">{{ __('لمشكلة تحتاج متابعة ومرفقات') }}</span>
            </button>
        @endif
    </section>

    <label class="relative block">
        <span class="sr-only">{{ __('ابحث في الشرح') }}</span>
        <svg class="pointer-events-none absolute start-3 top-1/2 size-5 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/></svg>
        <input type="search" class="input !ps-10" placeholder="{{ __('ابحث: المرتجع، الجرد، الضريبة…') }}" autocomplete="off" data-help-search>
    </label>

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

    @if ($box['news']->isNotEmpty())
        <section class="space-y-2" data-help-actions>
            <div class="flex items-center justify-between">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('جديد لفين') }}</p>
                <button type="button" class="text-xs font-bold underline-offset-4 hover:underline" data-box-tab-link="news">{{ __('كل الأخبار') }} {{ $arrow }}</button>
            </div>
            @foreach ($box['news']->take(2) as $n)
                <button type="button" class="flex w-full items-center gap-3 rounded-2xl border border-slate-200 p-3 text-start hover:border-slate-900 dark:border-slate-800 dark:hover:border-white" data-box-tab-link="news">
                    @if ($n->image_path)<img src="{{ route('me.help.news.image', $n->id) }}" alt="" class="size-14 shrink-0 rounded-xl object-cover" loading="lazy">@endif
                    <span class="min-w-0 flex-1">
                        <span class="text-[11px] font-bold text-slate-500">{{ $n->tagLabel() }}</span>
                        <span class="block truncate text-sm font-bold">{{ $n->label() }}</span>
                    </span>
                    @unless ($n->is_read)<span class="size-2 shrink-0 rounded-full bg-red-600" aria-label="{{ __('جديد') }}"></span>@endunless
                </button>
            @endforeach
        </section>
    @endif

    @if ($a = $help['assistant'])
        <a href="{{ $a['url'] }}" class="group/card flex items-start gap-3 rounded-2xl border border-slate-200 p-4 transition hover:border-slate-900 dark:border-slate-800 dark:hover:border-white" data-help-actions>
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800">{!! $svg('spark') !!}</span>
            <span class="min-w-0 flex-1">
                <span class="flex flex-wrap items-center gap-2">
                    <span class="font-bold text-slate-900 dark:text-white">{{ \App\Support\Brand::assistant() }}</span>
                    @if ($a['pending'])<span class="rounded-full bg-slate-900 px-2 py-0.5 text-xs font-bold text-white dark:bg-white dark:text-slate-900">{{ trans_choice('{1} تغيير ينتظرك|{2} تغييران ينتظرانك|[3,10] :count تغييرات تنتظرك|[11,*] :count تغييرًا ينتظرك', $a['pending'], ['count' => $a['pending']]) }}</span>@endif
                </span>
                <span class="mt-1 block text-sm leading-6 text-slate-500 dark:text-slate-400">{{ $a['connected'] ? trans_choice('{1} مربوط بمساعد واحد.|{2} مربوط بمساعدَين.|[3,10] مربوط بـ :count مساعدات.|[11,*] مربوط بـ :count مساعدًا.', $a['connected'], ['count' => $a['connected']]).' '.__('راجع ما ينتظر موافقتك وما نفّذه.') : __('اربطه بـ Claude أو ChatGPT ليضيف الأصناف ويعدّل الأسعار ويحاسب بموافقتك.') }}</span>
                <span class="mt-2 block text-sm font-bold underline-offset-4 group-hover/card:underline">{{ $a['connected'] ? __('فتح المساعدات') : __('اربط مساعدك') }} {{ $arrow }}</span>
            </span>
        </a>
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
        <a href="{{ $help['articles']['home'] }}" target="_blank" rel="noopener" class="mt-3 flex items-center justify-center gap-2 rounded-2xl bg-slate-100 px-4 py-3 text-sm font-bold hover:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-800">{{ __('تصفح مركز المساعدة') }} {{ $arrow }}</a>
        <p class="hidden rounded-2xl border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500 dark:border-slate-700" data-help-empty>
            {{ __('لا يوجد شرح بهذه الكلمات.') }}
            @if ($help['support']['new'] ?? null)<a href="{{ $help['support']['new'] }}" class="font-bold underline underline-offset-4">{{ __('اسأل فريق الدعم') }}</a>@endif
        </p>
    </section>
</div>

{{-- ============ الرسائل ============ --}}
<div class="space-y-2" data-box-pane="messages" hidden>
    <div data-box-threads class="space-y-2">
        <button type="button" class="flex w-full items-center gap-3 rounded-2xl border border-slate-200 p-3.5 text-start hover:border-slate-900 dark:border-slate-800 dark:hover:border-white" data-box-go="assistant">
            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-slate-900 text-white dark:bg-white dark:text-slate-900">{!! $svg('spark') !!}</span>
            <span class="min-w-0 flex-1">
                <span class="flex items-center gap-2"><span class="font-bold">{{ __('مساعد لفين') }}</span><span class="rounded-full border border-slate-300 px-1.5 text-[10px] font-bold text-slate-500 dark:border-slate-700">{{ __('ذكي') }}</span></span>
                <span class="block truncate text-sm text-slate-500">{{ __('اسألني عن أي شاشة أو عملية في النظام') }}</span>
            </span>
        </button>
        @if ($help['support'])
            @php $chat = $box['chat']; @endphp
            <button type="button" class="flex w-full items-center gap-3 rounded-2xl border border-slate-200 p-3.5 text-start hover:border-slate-900 dark:border-slate-800 dark:hover:border-white" data-box-go="support" data-box-support-row>
                <span class="grid size-11 shrink-0 place-items-center rounded-full bg-slate-100 font-bold dark:bg-slate-800">{!! $svg('chat') !!}</span>
                <span class="min-w-0 flex-1">
                    <span class="flex items-center gap-2"><span class="min-w-0 flex-1 truncate font-bold">{{ __('دعم لفين') }}</span>@if ($chat)<span class="shrink-0 text-xs text-slate-500">{{ $ago($chat['at']) }}</span>@endif</span>
                    <span class="flex items-center gap-2">
                        <span dir="auto" @class(['min-w-0 flex-1 truncate text-sm text-start', 'font-bold text-slate-900 dark:text-white' => $chat && $chat['unread'], 'text-slate-500' => ! ($chat && $chat['unread'])])>{{ $chat && $chat['last'] ? \Illuminate\Support\Str::limit($chat['last']->body ?: __('مرفق'), 60) : __('ابدأ محادثة، ويرد عليك الفريق هنا مباشرة.') }}</span>
                        @if ($chat && $chat['unread'])<span class="grid min-w-5 shrink-0 place-items-center rounded-full bg-red-600 px-1 text-[11px] font-bold leading-5 text-white">{{ $chat['unread'] }}</span>@endif
                    </span>
                </span>
            </button>
        @endif
    </div>

    {{-- محادثة مفتوحة (مساعد لفين أو دعم لفين): تملأ القسم، والرسائل تُرسم بالسكربت --}}
    <div class="flex min-h-[60dvh] flex-col" data-box-thread hidden>
        <div class="sticky -top-5 z-10 -mx-5 -mt-5 mb-3 flex items-center gap-2 border-b border-slate-200 bg-white px-3 py-2.5 dark:border-slate-800 dark:bg-slate-950">
            <button type="button" class="rounded-lg p-1.5 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="{{ __('رجوع') }}" data-box-back>
                <svg class="size-5 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 6l-6 6 6 6"/></svg>
            </button>
            <span class="min-w-0 flex-1"><span class="block font-bold" data-box-thread-title></span><span class="block text-xs text-slate-500" data-box-thread-sub></span></span>
        </div>
        <div class="flex-1 space-y-3" data-box-log aria-live="polite"></div>
        <form class="sticky bottom-0 -mx-5 mt-3 border-t border-slate-200 bg-white px-3 pb-1 pt-3 dark:border-slate-800 dark:bg-slate-950" data-box-compose>
            <div class="mb-2 flex flex-wrap gap-1.5" data-box-files-list></div>
            <div class="flex items-end gap-2">
                <label class="cursor-pointer rounded-xl p-2.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" data-box-attach title="{{ __('إرفاق صورة أو PDF') }}">
                    <span class="sr-only">{{ __('إرفاق صورة أو PDF') }}</span>
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11.5l-8 8a5 5 0 01-7-7l8.5-8.5a3.3 3.3 0 014.7 4.7L9.7 17.2a1.7 1.7 0 01-2.4-2.4L15 7"/></svg>
                    <input type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="sr-only" data-box-files>
                </label>
                <label class="min-w-0 flex-1"><span class="sr-only">{{ __('رسالتك') }}</span>
                    <textarea name="body" rows="1" maxlength="5000" class="input max-h-36 min-h-11 resize-none !py-2.5" placeholder="{{ __('اكتب رسالتك…') }}" data-box-input></textarea></label>
                <button class="btn btn-primary !px-3.5 !py-2.5" aria-label="{{ __('إرسال') }}" data-box-send>
                    <svg class="size-5 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6"/></svg>
                </button>
            </div>
        </form>
    </div>
</div>

{{-- ============ الأخبار ============ --}}
<div class="space-y-3" data-box-pane="news" hidden>
    @forelse ($box['news'] as $n)
        <article class="overflow-hidden rounded-2xl border border-slate-200 dark:border-slate-800" data-box-news="{{ $n->id }}">
            @if ($n->image_path)<img src="{{ route('me.help.news.image', $n->id) }}" alt="" class="aspect-[2/1] w-full object-cover" loading="lazy">@endif
            <div class="p-4">
                <div class="flex items-center gap-2 text-xs">
                    <span class="rounded-full bg-slate-900 px-2 py-0.5 font-bold text-white dark:bg-white dark:text-slate-900">{{ $n->tagLabel() }}</span>
                    <span class="text-slate-500" dir="ltr">{{ ($n->published_at ?? $n->created_at)->timezone($tz)->format('Y-m-d') }}</span>
                    @unless ($n->is_read)<span class="ms-auto inline-flex items-center gap-1 font-bold"><span class="size-2 rounded-full bg-red-600"></span>{{ __('جديد') }}</span>@endunless
                </div>
                <h3 class="mt-2 font-bold leading-7">{{ $n->label() }}</h3>
                <p class="mt-1 whitespace-pre-line text-sm leading-7 text-slate-600 dark:text-slate-300">{{ $n->text() }}</p>
                @if ($n->link_url)<a href="{{ $n->link_url }}" target="_blank" rel="noopener" class="mt-2 inline-block text-sm font-bold underline underline-offset-4">{{ __('اعرف أكثر') }} {{ $arrow }}</a>@endif
            </div>
        </article>
    @empty
        <div class="rounded-2xl border border-dashed border-slate-300 px-4 py-12 text-center dark:border-slate-700">
            <p class="font-semibold">{{ __('لا أخبار بعد') }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ __('ستجد هنا المزايا الجديدة وتحديثات لفين أولًا بأول.') }}</p>
        </div>
    @endforelse
</div>

{{-- ============ التذاكر ============ --}}
<div class="space-y-3" data-box-pane="tickets" hidden>
    @if ($help['support'])
        @if ($box['canTicket'])
            <details class="group/new rounded-2xl border border-slate-200 dark:border-slate-800" data-box-new-ticket>
                <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 font-bold [&::-webkit-details-marker]:hidden">
                    <span class="grid size-8 place-items-center rounded-lg bg-slate-900 text-white dark:bg-white dark:text-slate-900">+</span>
                    <span class="flex-1">{{ __('تذكرة جديدة') }}</span>
                    <svg class="size-4 text-slate-400 transition group-open/new:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
                </summary>
                <form method="POST" action="{{ route('support.store') }}" enctype="multipart/form-data" class="grid gap-3 px-4 pb-4 sm:grid-cols-2">
                    @csrf
                    <div class="sm:col-span-2"><label class="label" for="bx-subject">{{ __('الموضوع') }}</label><input id="bx-subject" name="subject" class="input" maxlength="160" required></div>
                    <div><label class="label" for="bx-category">{{ __('التصنيف') }}</label><select id="bx-category" name="category" class="input" required>@foreach (Conversation::CATEGORIES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                    <div><label class="label" for="bx-priority">{{ __('الأولوية') }}</label><select id="bx-priority" name="priority" class="input" required>@foreach (Conversation::PRIORITIES as $k => $l)<option value="{{ $k }}" @selected($k === 'normal')>{{ __($l) }}</option>@endforeach</select></div>
                    <div class="sm:col-span-2"><label class="label" for="bx-body">{{ __('التفاصيل') }}</label><textarea id="bx-body" name="body" class="input min-h-28" maxlength="5000" required placeholder="{{ __('ماذا حدث، وأين، وما الذي توقعته؟') }}"></textarea></div>
                    <div class="sm:col-span-2"><label class="label" for="bx-files">{{ __('مرفقات (اختياري)') }}</label><input id="bx-files" type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="input">
                        <p class="mt-1 text-xs text-slate-500">{{ __('صور أو PDF، حتى :n ملفات و:mb ميجابايت لكل ملف', ['n' => Messaging::MAX_FILES, 'mb' => 5]) }}</p></div>
                    <button class="btn btn-primary sm:col-span-2">{{ __('إرسال التذكرة') }}</button>
                </form>
            </details>
        @endif
        <div class="divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
            @forelse ($box['tickets'] as $t)
                <a href="{{ route('support.show', $t) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-900" data-box-ticket>
                    <span class="min-w-0 flex-1">
                        <span @class(['block truncate text-sm', 'font-bold' => $t->merchant_unread, 'font-semibold' => ! $t->merchant_unread])>{{ $t->subject }}</span>
                        <span class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-slate-500">
                            <span>{{ __(Conversation::CATEGORIES[$t->category] ?? 'أخرى') }}</span><span aria-hidden="true">·</span><span>{{ $ago($t->last_message_at) }}</span>
                        </span>
                    </span>
                    <span @class(['shrink-0 rounded-full border px-2 py-0.5 text-[11px] font-bold', 'border-slate-900 dark:border-white' => $t->isOpen() && $t->last_sender === 'platform', 'border-slate-300 text-slate-500 dark:border-slate-700' => ! ($t->isOpen() && $t->last_sender === 'platform')])>{{ $statusBadge($t) }}</span>
                    @if ($t->merchant_unread)<span class="grid min-w-5 shrink-0 place-items-center rounded-full bg-red-600 px-1 text-[11px] font-bold leading-5 text-white">{{ $t->merchant_unread }}</span>@endif
                </a>
            @empty
                <div class="px-4 py-10 text-center">
                    <p class="font-semibold">{{ __('لا توجد تذاكر') }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('افتح تذكرة لفريق المنصة، وأرفق صورة الشاشة أو المستند لنفهم المشكلة أسرع.') }}</p>
                </div>
            @endforelse
        </div>
        <a href="{{ $help['support']['url'] }}" class="flex items-center justify-center gap-2 rounded-2xl bg-slate-100 px-4 py-3 text-sm font-bold hover:bg-slate-200 dark:bg-slate-900 dark:hover:bg-slate-800">{{ __('كل التذاكر') }} {{ $arrow }}</a>
    @else
        <p class="rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('التذاكر لمن لديه صلاحية الإعدادات. اطلبها من مدير المنشأة.') }}</p>
    @endif
</div>
