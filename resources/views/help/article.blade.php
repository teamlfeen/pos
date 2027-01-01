{{-- مقالة في مركز المساعدة (TAS-3748): النص بفهرسه، والفيديو، والأسئلة الشائعة، و«هل كانت مفيدة؟» بالسبب، ومقالات ذات صلة --}}
@php
    $H = \App\Support\HelpCenter::class;
    $A = \App\Models\HelpArticle::class;
    $en = app()->getLocale() === 'en';
    $updated = ($article->updated_at ?? $article->published_at)?->timezone(config('app.display_timezone', 'Asia/Riyadh'));
    $faqs = $article->questions();
    $minutes = $article->readMinutes();
@endphp
<x-layouts.help :title="$article->label()" :description="$article->intro()" :switch="$H::switchUrl('article', [$category, $article])"
                :crumbs="[[$category->label(), $H::url('category', $category)], [$article->label(), null]]">
    <div class="mx-auto grid max-w-6xl gap-10 px-4 pt-6 lg:grid-cols-[15rem_minmax(0,1fr)_15rem]">
        <aside class="hidden lg:block print:hidden">
            <div class="sticky top-24">
                <a href="{{ $H::url('category', $category) }}" class="text-xs font-bold uppercase tracking-wide text-slate-500 hover:underline">{{ $category->label() }}</a>
                <nav class="mt-3 space-y-0.5" aria-label="{{ __('مقالات القسم') }}">
                    @foreach ($siblings as $s)
                        <a href="{{ $H::url('article', [$category, $s]) }}" @class(['block rounded-lg px-3 py-2 text-sm leading-5', 'bg-slate-100 font-bold text-slate-950 dark:bg-slate-900 dark:text-white' => $s->id === $article->id, 'text-slate-600 hover:bg-slate-50 dark:text-slate-400 dark:hover:bg-slate-900' => $s->id !== $article->id])>{{ $s->label() }}</a>
                    @endforeach
                </nav>
            </div>
        </aside>

        <article class="min-w-0" data-help-article="{{ $article->slug }}">
            <h1 class="text-3xl font-extrabold leading-tight text-slate-950 sm:text-4xl dark:text-white">{{ $article->label() }}</h1>
            @if ($article->intro())<p class="mt-3 text-lg leading-8 text-slate-600 dark:text-slate-300">{{ $article->intro() }}</p>@endif
            <div class="mt-4 flex flex-wrap items-center gap-2 text-xs text-slate-600 dark:text-slate-400" data-help-meta>
                @if ($updated)<span class="rounded-full bg-slate-100 px-3 py-1 dark:bg-slate-900">{{ __('آخر تحديث: :date', ['date' => $updated->translatedFormat('j F Y')]) }}</span>@endif
                <span class="rounded-full bg-slate-100 px-3 py-1 dark:bg-slate-900">{{ trans_choice('{1} دقيقة قراءة|{2} دقيقتا قراءة|[3,10] :count دقائق قراءة|[11,*] :count دقيقة قراءة', $minutes, ['count' => $minutes]) }}</span>
                @if ($article->countries)<span class="rounded-full bg-slate-100 px-3 py-1 dark:bg-slate-900">{{ __('متاح في: :list', ['list' => collect($article->countries)->map(fn ($c) => __($A::COUNTRIES[$c] ?? $c))->implode('، ')]) }}</span>@endif
                <span class="ms-auto flex gap-1 print:hidden">
                    <button type="button" class="rounded-full px-3 py-1 hover:bg-slate-100 dark:hover:bg-slate-900" data-help-copy data-done="{{ __('نُسخ رابط المقالة') }}">{{ __('نسخ الرابط') }}</button>
                    <button type="button" class="rounded-full px-3 py-1 hover:bg-slate-100 dark:hover:bg-slate-900" onclick="print()">{{ __('طباعة') }}</button>
                </span>
            </div>

            @if (count($content['toc']) > 1)
                <details class="mt-6 rounded-2xl border border-slate-200 p-4 lg:hidden dark:border-slate-800">
                    <summary class="cursor-pointer text-sm font-bold">{{ __('في هذه المقالة') }}</summary>
                    <ol class="mt-2 space-y-1 text-sm">@foreach ($content['toc'] as [$id, $text, $lvl])<li @class(['ps-4' => $lvl === 3])><a href="#{{ $id }}" class="text-slate-600 hover:underline dark:text-slate-300">{{ $text }}</a></li>@endforeach</ol>
                </details>
            @endif

            @if ($embed = $article->embedUrl())
                <div class="mt-8 aspect-video overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 print:hidden dark:border-slate-800 dark:bg-slate-900" data-help-video>
                    <iframe src="{{ $embed }}" title="{{ $article->label() }}" class="size-full" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                </div>
            @endif

            <div class="help-body mt-8" data-help-body>{!! $content['html'] !!}</div>

            @if ($faqs)
                <section class="mt-12" id="faq" data-help-faq>
                    <h2 class="text-2xl font-extrabold text-slate-950 dark:text-white">{{ __('الأسئلة الشائعة') }}</h2>
                    <div class="mt-4 divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                        @foreach ($faqs as $i => [$question, $answer])
                            <details class="group" @if ($i === 0) open @endif>
                                <summary class="flex cursor-pointer list-none items-center gap-3 px-5 py-4 font-semibold hover:bg-slate-50 dark:hover:bg-slate-900 [&::-webkit-details-marker]:hidden">
                                    <span class="min-w-0 flex-1">{{ $question }}</span>
                                    <svg class="size-5 shrink-0 text-slate-400 transition group-open:rotate-45" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                                </summary>
                                <p class="px-5 pb-5 leading-8 text-slate-600 dark:text-slate-300">{{ $answer }}</p>
                            </details>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="mt-12 rounded-2xl border border-slate-200 p-5 print:hidden dark:border-slate-800" data-help-feedback>
                <form method="POST" action="{{ route('help.feedback', $article) }}">
                    @csrf
                    <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
                    <div class="flex flex-wrap items-center gap-3" data-step="ask">
                        <p class="flex-1 font-bold">{{ __('هل كانت هذه المقالة مفيدة؟') }}</p>
                        <button name="helpful" value="1" @class(['btn !rounded-full !px-5 !py-2 text-sm', 'btn-primary' => $voted === true, 'btn-ghost border border-slate-300 dark:border-slate-700' => $voted !== true]) data-vote="1">{{ __('نعم') }}</button>
                        <button name="helpful" value="0" @class(['btn !rounded-full !px-5 !py-2 text-sm', 'btn-primary' => $voted === false, 'btn-ghost border border-slate-300 dark:border-slate-700' => $voted !== false]) data-vote="0">{{ __('لا') }}</button>
                    </div>
                    <div class="mt-4 hidden space-y-3 border-t border-slate-200 pt-4 dark:border-slate-800" data-step="why">
                        <p class="text-sm font-semibold">{{ __('ما الذي ينقصها؟') }}</p>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($A::REASONS as $k => $label)
                                <label class="fd-check"><input type="radio" name="reason" value="{{ $k }}" @checked($loop->first)><span>{{ __($label) }}</span></label>
                            @endforeach
                        </div>
                        <textarea name="comment" rows="2" maxlength="500" class="input" placeholder="{{ __('اكتب ما كنت تتوقع أن تجده (اختياري)') }}"></textarea>
                        <button type="button" class="btn btn-primary" data-send>{{ __('إرسال') }}</button>
                    </div>
                    <p class="hidden text-sm font-semibold" data-step="done" role="status"></p>
                </form>
            </section>

            <a href="{{ \App\Services\Community::url('home') }}" class="mt-4 flex items-center gap-3 rounded-2xl border border-dashed border-slate-300 p-4 text-sm hover:border-slate-900 print:hidden dark:border-slate-700 dark:hover:border-white" data-help-community>
                <span class="min-w-0 flex-1"><span class="block font-bold">{{ __('لم تجد إجابة؟ اسأل المجتمع') }}</span><span class="block text-xs text-slate-500">{{ __('تجار مثلك وفريق لفين يجيبون عن الأسئلة في مجتمع التجار.') }}</span></span>
                <span aria-hidden="true">{{ app()->getLocale() === 'en' ? '→' : '←' }}</span>
            </a>

            @if ($related->isNotEmpty())
                <section class="mt-12 print:hidden">
                    <h2 class="text-lg font-extrabold">{{ __('مقالات ذات صلة') }}</h2>
                    <div class="mt-3 grid gap-3 sm:grid-cols-3" data-help-related>
                        @foreach ($related as $r)
                            <a href="{{ $H::url('article', [$category, $r]) }}" class="rounded-2xl border border-slate-200 p-4 hover:border-slate-900 dark:border-slate-800 dark:hover:border-white">
                                <span class="block font-bold leading-6 text-slate-950 dark:text-white">{{ $r->label() }}</span>
                                @if ($r->intro())<span class="mt-1 line-clamp-2 block text-xs leading-5 text-slate-500">{{ $r->intro() }}</span>@endif
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        </article>

        <aside class="hidden lg:block print:hidden">
            @if (count($content['toc']) > 1 || $faqs)
                <div class="sticky top-24" data-help-toc>
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('في هذه المقالة') }}</p>
                    <ol class="mt-3 space-y-1 border-s border-slate-200 text-sm dark:border-slate-800">
                        @foreach ($content['toc'] as [$id, $text, $lvl])
                            <li><a href="#{{ $id }}" @class(['-ms-px block border-s border-transparent py-1 text-slate-600 hover:border-slate-900 hover:text-slate-950 dark:text-slate-400 dark:hover:border-white dark:hover:text-white', 'ps-4' => $lvl === 2, 'ps-7' => $lvl === 3])>{{ $text }}</a></li>
                        @endforeach
                        @if ($faqs)<li><a href="#faq" class="-ms-px block border-s border-transparent py-1 ps-4 text-slate-600 hover:border-slate-900 hover:text-slate-950 dark:text-slate-400 dark:hover:border-white dark:hover:text-white">{{ __('الأسئلة الشائعة') }}</a></li>@endif
                    </ol>
                </div>
            @endif
        </aside>
    </div>
    <script>
        (() => {
            const box = document.querySelector('[data-help-feedback]');
            const form = box.querySelector('form'), step = (n) => box.querySelectorAll('[data-step]').forEach(s => s.classList.toggle('hidden', s.dataset.step !== n && !(n === 'why' && s.dataset.step === 'ask')));
            const send = (helpful) => {
                const body = new FormData(form); body.set('helpful', helpful);
                fetch(form.action, {method: 'POST', body, headers: {Accept: 'application/json'}})
                    .then(r => { if (!r.ok) throw r; return r.json(); })
                    .then(d => { const done = box.querySelector('[data-step=done]'); done.textContent = d.message; step('done'); })
                    .catch(() => alert(@json(__('تعذّر الإرسال. حاول مرة أخرى.'))));
            };
            box.querySelectorAll('[data-vote]').forEach(b => b.addEventListener('click', (e) => {
                e.preventDefault();
                b.dataset.vote === '1' ? send(1) : step('why');
            }));
            box.querySelector('[data-send]').addEventListener('click', () => send(0));
            document.querySelector('[data-help-copy]')?.addEventListener('click', (e) => {
                navigator.clipboard?.writeText(location.href.split('#')[0]).then(() => { e.target.textContent = e.target.dataset.done; });
            });
        })();
    </script>
</x-layouts.help>
