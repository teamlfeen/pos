{{-- صفحة موضوع في مجتمع التجار (TAS-3768): النص والصور والوسوم، والإعجاب والمتابعة والبلاغ، والردود وأفضل إجابة أولًا، ونموذج الرد.
     JSON-LD: QAPage إذا اختيرت أفضل إجابة، وإلا DiscussionForumPosting --}}
@php
    $C = \App\Services\Community::class;
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $user = auth()->user();
    $url = $C::topicUrl($topic);
    $date = fn ($t) => $t?->timezone($tz)->locale(app()->getLocale())->translatedFormat('j F Y، H:i');
    $person = fn ($p) => $p->byTeam() ? ['@type' => 'Organization', 'name' => __('فريق لفين')] : ['@type' => 'Person', 'name' => $p->authorName()];
    $best = $topic->best_reply_id ? $replies->firstWhere('id', $topic->best_reply_id) : null;
    $answer = fn ($r) => ['@type' => 'Answer', 'text' => $r->body, 'dateCreated' => $r->created_at->toIso8601String(), 'upvoteCount' => $r->likes_count, 'url' => $url.'#r'.$r->id, 'author' => $person($r)];
    $jsonld = $best
        ? ['@context' => 'https://schema.org', '@type' => 'QAPage', 'mainEntity' => [
            '@type' => 'Question', 'name' => $topic->title, 'text' => $topic->body, 'answerCount' => $replies->count(), 'upvoteCount' => $topic->likes_count,
            'dateCreated' => $topic->created_at->toIso8601String(), 'author' => $person($topic), 'acceptedAnswer' => $answer($best),
            'suggestedAnswer' => $replies->where('id', '!=', $best->id)->take(20)->map($answer)->values()->all(),
        ]]
        : ['@context' => 'https://schema.org', '@type' => 'DiscussionForumPosting', 'headline' => $topic->title, 'text' => $topic->body, 'url' => $url,
            'datePublished' => $topic->created_at->toIso8601String(), 'author' => $person($topic),
            'interactionStatistic' => [
                ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/LikeAction', 'userInteractionCount' => $topic->likes_count],
                ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => $topic->replies_count],
            ],
            'comment' => $replies->take(20)->map(fn ($r) => ['@type' => 'Comment', 'text' => $r->body, 'datePublished' => $r->created_at->toIso8601String(), 'author' => $person($r), 'url' => $url.'#r'.$r->id])->values()->all(),
        ];
    if ($topic->images) {
        $img = collect($topic->images)->keys()->map(fn ($n) => route('community.image', [$topic->id, $n]))->all();
        $best ? $jsonld['mainEntity']['image'] = $img : $jsonld['image'] = $img;
    }
    $likeBtn = 'inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm transition';
    $member = $member ?? null;
    $banned = $member?->isBanned();
@endphp
<x-layouts.community :title="$topic->title" :description="$topic->excerpt()" :canonical="$url" :switch="$C::topicUrl($topic, app()->getLocale() === 'en' ? 'ar' : 'en')" :jsonld="$jsonld"
                     :crumbs="[[$topic->category->label(), $C::url('category', $topic->category)], [$topic->title, null]]">
    <div class="mx-auto grid max-w-6xl gap-8 px-4 pt-6 lg:grid-cols-[minmax(0,1fr)_15rem]">
        <article class="min-w-0" data-community-topic="{{ $topic->id }}">
            <div class="flex flex-wrap items-center gap-1.5 text-xs">
                @if ($topic->is_pinned)<span class="rounded-full bg-slate-950 px-2 py-0.5 font-bold text-white dark:bg-white dark:text-slate-950">{{ __('مثبّت') }}</span>@endif
                @if ($topic->isClosed())<span class="rounded-full bg-slate-100 px-2 py-0.5 text-slate-600 dark:bg-slate-800 dark:text-slate-300" data-community-closed>{{ __('مغلق') }}</span>@endif
                @if ($best)<span class="rounded-full border border-slate-900 px-2 py-0.5 font-bold dark:border-white">{{ __('مُجاب') }}</span>@endif
            </div>
            <h1 class="mt-2 break-words text-2xl font-extrabold leading-tight text-slate-950 sm:text-3xl dark:text-white">{{ $topic->title }}</h1>
            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-slate-500">
                @include('community._author', ['post' => $topic])
                <time datetime="{{ $topic->created_at->toIso8601String() }}">{{ $date($topic->created_at) }}</time>
                <span class="tabular-nums">{{ __('المشاهدات: :n', ['n' => number_format($topic->views)]) }}</span>
            </div>

            <div class="mt-6 whitespace-pre-line break-words text-base leading-8 text-slate-800 dark:text-slate-200" data-community-body>{{ $topic->body }}</div>

            @if ($topic->images)
                <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4" data-community-images>
                    @foreach ($topic->images as $n => $path)
                        <a href="{{ route('community.image', [$topic->id, $n]) }}" target="_blank" rel="noopener" class="block aspect-square overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-800 dark:bg-slate-900">
                            <img src="{{ route('community.image', [$topic->id, $n]) }}" alt="{{ __('صورة :n من الموضوع', ['n' => $n + 1]) }}" loading="lazy" class="size-full object-cover">
                        </a>
                    @endforeach
                </div>
            @endif

            @if ($topic->tagList())
                <div class="mt-5 flex flex-wrap gap-1.5" data-community-tags>
                    @foreach ($topic->tagList() as $tag)
                        <a href="{{ $C::url('home', ['tag' => $tag]) }}" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs text-slate-600 hover:bg-slate-200 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">#<bdi>{{ $tag }}</bdi></a>
                    @endforeach
                </div>
            @endif

            <div class="mt-6 flex flex-wrap items-center gap-2 border-y border-slate-200 py-3 dark:border-slate-800" data-community-actions>
                @auth
                    <form method="POST" action="{{ route('community.like', ['topic', $topic->id]) }}" data-like>@csrf
                        <button @class([$likeBtn, 'border-slate-950 bg-slate-950 text-white dark:border-white dark:bg-white dark:text-slate-950' => $liked['topic'], 'border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-900' => ! $liked['topic']]) aria-pressed="{{ $liked['topic'] ? 'true' : 'false' }}">
                            <span>{{ __('إعجاب') }}</span><span class="tabular-nums" data-count>{{ $topic->likes_count }}</span>
                        </button>
                    </form>
                    <form method="POST" action="{{ route('community.follow', $topic->id) }}">@csrf<input type="hidden" name="locale" value="{{ app()->getLocale() }}">
                        <button class="{{ $likeBtn }} border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-900" data-follow="{{ $following ? '1' : '0' }}">{{ $following ? __('إلغاء المتابعة') : __('متابعة الموضوع') }}</button>
                    </form>
                    <button type="button" class="{{ $likeBtn }} ms-auto border-transparent text-slate-500 hover:bg-slate-50 dark:hover:bg-slate-900" onclick="openForm('dlg-community-report', {topic_id: {{ $topic->id }}, reply_id: ''})">{{ __('إبلاغ') }}</button>
                @else
                    <span class="{{ $likeBtn }} border-slate-200 text-slate-500 dark:border-slate-800">{{ __('إعجاب') }} <span class="tabular-nums">{{ $topic->likes_count }}</span></span>
                    <a href="{{ route('login') }}" class="ms-auto text-sm font-semibold underline underline-offset-4">{{ __('سجّل الدخول للمشاركة') }}</a>
                @endauth
            </div>

            <section class="mt-8" aria-labelledby="replies-h" data-community-replies>
                <h2 id="replies-h" class="text-lg font-extrabold">{{ __('الردود: :n', ['n' => $replies->count()]) }}</h2>
                <ol class="mt-4 space-y-4">
                    @foreach ($replies as $r)
                        @php $isBest = $r->id === $topic->best_reply_id; @endphp
                        <li id="r{{ $r->id }}" @class(['scroll-mt-24 rounded-2xl border p-4 sm:p-5', 'border-slate-950 ring-1 ring-slate-950 dark:border-white dark:ring-white' => $isBest, 'border-slate-200 dark:border-slate-800' => ! $isBest]) data-reply="{{ $r->id }}" @if ($isBest) data-best @endif>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 text-xs text-slate-500">
                                @include('community._author', ['post' => $r])
                                @if ($isBest)<span class="rounded-full bg-slate-950 px-2 py-0.5 text-[11px] font-bold text-white dark:bg-white dark:text-slate-950" data-best-badge>{{ __('أفضل إجابة') }}</span>@endif
                                <time datetime="{{ $r->created_at->toIso8601String() }}" class="ms-auto">{{ $date($r->created_at) }}</time>
                            </div>
                            <div class="mt-3 whitespace-pre-line break-words leading-7 text-slate-800 dark:text-slate-200">{{ $r->body }}</div>
                            <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                                @auth
                                    @php $on = in_array($r->id, $liked['replies'], true); @endphp
                                    <form method="POST" action="{{ route('community.like', ['reply', $r->id]) }}" data-like>@csrf
                                        <button @class([$likeBtn, '!px-2.5 !py-1 text-xs', 'border-slate-950 bg-slate-950 text-white dark:border-white dark:bg-white dark:text-slate-950' => $on, 'border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-900' => ! $on]) aria-pressed="{{ $on ? 'true' : 'false' }}"><span>{{ __('إعجاب') }}</span><span class="tabular-nums" data-count>{{ $r->likes_count }}</span></button>
                                    </form>
                                    @if ($isAuthor)
                                        <form method="POST" action="{{ route('community.best', $topic->id) }}">@csrf<input type="hidden" name="locale" value="{{ app()->getLocale() }}"><input type="hidden" name="reply_id" value="{{ $r->id }}">
                                            <button class="{{ $likeBtn }} !px-2.5 !py-1 text-xs border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-900" data-mark-best>{{ $isBest ? __('إلغاء أفضل إجابة') : __('اختيار كأفضل إجابة') }}</button>
                                        </form>
                                    @endif
                                    <button type="button" class="ms-auto text-xs text-slate-500 hover:underline" onclick="openForm('dlg-community-report', {topic_id: {{ $topic->id }}, reply_id: {{ $r->id }}})">{{ __('إبلاغ') }}</button>
                                @else
                                    <span class="text-xs text-slate-500 tabular-nums">{{ __('الإعجابات: :n', ['n' => $r->likes_count]) }}</span>
                                @endauth
                            </div>
                        </li>
                    @endforeach
                </ol>
                @if ($replies->isEmpty())
                    <p class="mt-3 rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا توجد ردود بعد. كن أول من يجيب.') }}</p>
                @endif
            </section>

            <section class="mt-8" data-community-reply-form>
                @if ($topic->isClosed())
                    <p class="rounded-2xl bg-slate-100 p-4 text-sm text-slate-600 dark:bg-slate-900 dark:text-slate-300">{{ __('أُغلق هذا الموضوع، فلا يقبل ردودًا جديدة.') }}</p>
                @elseif (! $user)
                    <div class="rounded-2xl border border-slate-200 p-5 text-center dark:border-slate-800">
                        <p class="font-bold">{{ __('هل لديك إجابة؟') }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ __('سجّل الدخول بحساب متجرك لترد باسم تختاره.') }}</p>
                        <a href="{{ route('login') }}" class="btn btn-primary mt-3 !rounded-full">{{ __('تسجيل الدخول') }}</a>
                    </div>
                @elseif ($banned)
                    <p class="rounded-2xl bg-slate-100 p-4 text-sm text-slate-600 dark:bg-slate-900 dark:text-slate-300" data-community-banned>{{ __('أُوقفت مشاركتك في المجتمع. السبب: :reason', ['reason' => $member->ban_reason ?: '—']) }}</p>
                @else
                    <form method="POST" action="{{ route('community.reply', $topic->id) }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
                        <h2 class="text-lg font-extrabold">{{ __('أضف ردك') }}</h2>
                        @include('community._name-field', ['id' => 'reply-name'])
                        <label class="sr-only" for="reply-body">{{ __('نص الرد') }}</label>
                        <textarea id="reply-body" name="body" rows="5" required minlength="2" maxlength="10000" class="input" placeholder="{{ __('اكتب إجابتك أو تجربتك…') }}">{{ old('body') }}</textarea>
                        @error('body')<p class="text-xs font-semibold text-rose-600">{{ $message }}</p>@enderror
                        <div class="flex flex-wrap items-center gap-3">
                            <button class="btn btn-primary !rounded-full">{{ __('نشر الرد') }}</button>
                            @if ($member)<span class="text-xs text-slate-500">{{ __('تنشر باسم:') }} <bdi class="font-bold">{{ $member->display_name }}</bdi> · <button type="button" class="underline underline-offset-4" onclick="openForm('dlg-community-name', {display_name: @js($member->display_name)})">{{ __('تغيير') }}</button></span>@endif
                        </div>
                    </form>
                @endif
            </section>
        </article>

        <aside class="min-w-0 space-y-5">
            <a href="{{ $C::url('new', ['category' => $topic->category->slug]) }}" class="btn btn-primary w-full !rounded-full">{{ __('+ موضوع جديد') }}</a>
            <nav class="hidden space-y-0.5 lg:block" aria-label="{{ __('أقسام المجتمع') }}">
                @foreach ($categories as $c)
                    <a href="{{ $C::url('category', $c) }}" @class(['block rounded-lg px-3 py-2 text-sm', 'bg-slate-100 font-bold dark:bg-slate-900' => $c->id === $topic->community_category_id, 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-900' => $c->id !== $topic->community_category_id])>{{ $c->label() }}</a>
                @endforeach
            </nav>
            <div class="rounded-2xl bg-slate-50 p-4 text-sm leading-6 text-slate-600 dark:bg-slate-900 dark:text-slate-300">
                <p class="font-bold text-slate-900 dark:text-white">{{ __('آداب المجتمع') }}</p>
                <p class="mt-1">{{ __('احترم الآخرين، ولا تنشر بيانات شخصية أو أرقام عملائك، ولا تضع إعلانات. فريق لفين يراجع البلاغات.') }}</p>
            </div>
        </aside>
    </div>
    @include('community._name-dialog')
    @include('community._report-dialog')
    <script>
        // الإعجاب بلا إعادة تحميل الصفحة (والنموذج يعمل بلا سكربت)
        document.querySelectorAll('[data-like]').forEach(form => form.addEventListener('submit', e => {
            e.preventDefault();
            const btn = form.querySelector('button');
            fetch(form.action, {method: 'POST', body: new FormData(form), headers: {Accept: 'application/json'}})
                .then(r => { if (!r.ok) throw r; return r.json(); })
                .then(d => {
                    btn.querySelector('[data-count]').textContent = d.count;
                    btn.setAttribute('aria-pressed', d.liked ? 'true' : 'false');
                    ['border-slate-950', 'bg-slate-950', 'text-white', 'dark:border-white', 'dark:bg-white', 'dark:text-slate-950'].forEach(c => btn.classList.toggle(c, d.liked));
                    ['border-slate-300', 'hover:bg-slate-50', 'dark:border-slate-700', 'dark:hover:bg-slate-900'].forEach(c => btn.classList.toggle(c, !d.liked));
                })
                .catch(() => form.submit());
        }));
    </script>
</x-layouts.community>
