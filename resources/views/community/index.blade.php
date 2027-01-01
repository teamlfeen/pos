{{-- مجتمع تجار لفين (TAS-3768): الرئيسية وصفحة القسم. البحث، والترتيب، والأقسام، والوسم، وقائمة المواضيع --}}
@php
    $C = \App\Services\Community::class;
    $en = app()->getLocale() === 'en';
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $base = $category ? $C::url('category', $category) : $C::url('home');
    $keep = array_filter(['q' => $filters['q'], 'tag' => $filters['tag'], 'sort' => $filters['sort'] !== 'latest' ? $filters['sort'] : null]);
    $title = $category ? $category->label() : __('مجتمع تجار لفين');
    $desc = $category ? ($category->about() ?: __('أسئلة التجار وإجاباتهم في قسم :name.', ['name' => $category->label()]))
        : __('اسأل تجارًا مثلك وفريق لفين عن نقطة البيع والمتجر الإلكتروني والشحن والمدفوعات والتسويق، وشارك تجربتك واقتراحاتك.');
    $switch = $category ? $C::switchUrl('category', [$category] + $keep) : $C::switchUrl('home', $keep);
    $page = $topics->currentPage();
    $canonical = $base.($page > 1 ? '?page='.$page : '');
    $newUrl = $C::url('new', array_filter(['category' => $category?->slug]));
@endphp
<x-layouts.community :title="$title" :description="$desc" :canonical="$canonical" :switch="$switch" :q="$filters['q']"
                     :noindex="$filters['q'] !== '' || $filters['tag'] !== '' || $filters['sort'] !== 'latest'"
                     :crumbs="$category ? [[$category->label(), null]] : []"
                     :jsonld="['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => $title, 'description' => $desc, 'url' => $canonical, 'inLanguage' => app()->getLocale()]">
    @unless ($category)
        <section class="border-b border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-900/40">
            <div class="mx-auto max-w-3xl px-4 py-12 text-center sm:py-16">
                <p class="text-sm font-bold tracking-wide text-slate-500 dark:text-slate-400">{{ __('مجتمع التجار') }}</p>
                <h1 class="mt-2 text-3xl font-extrabold text-slate-950 sm:text-5xl dark:text-white">{{ __('مجتمع تجار لفين') }}</h1>
                <p class="mx-auto mt-3 max-w-xl text-slate-600 dark:text-slate-300">{{ __('اسأل تجارًا مثلك وفريق لفين، وشارك تجربتك واقتراحاتك.') }}</p>
                <form action="{{ $base }}" method="GET" role="search" class="relative mx-auto mt-8 max-w-xl">
                    <label class="sr-only" for="c-hero-q">{{ __('ابحث في المجتمع') }}</label>
                    <input id="c-hero-q" type="search" name="q" value="{{ $filters['q'] }}" class="input !rounded-full !py-4 !ps-5 !pe-28 text-base" placeholder="{{ __('ابحث في أسئلة التجار…') }}">
                    <button class="btn btn-primary absolute end-2 top-1/2 !rounded-full !px-5 !py-2.5 -translate-y-1/2">{{ __('بحث') }}</button>
                </form>
            </div>
        </section>
    @endunless

    <div class="mx-auto grid max-w-6xl gap-8 px-4 pt-8 lg:grid-cols-[15rem_minmax(0,1fr)]">
        <aside class="min-w-0">
            <a href="{{ $newUrl }}" class="btn btn-primary w-full !rounded-full" data-community-new>{{ __('+ موضوع جديد') }}</a>
            <nav class="mt-5 flex gap-2 overflow-x-auto pb-1 lg:block lg:space-y-0.5 lg:overflow-visible" aria-label="{{ __('أقسام المجتمع') }}" data-community-categories>
                <a href="{{ $C::url('home') }}" @class(['shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm lg:block lg:rounded-lg lg:py-2', 'bg-slate-950 font-bold text-white dark:bg-white dark:text-slate-950' => ! $category, 'border border-slate-200 text-slate-600 hover:bg-slate-50 lg:border-0 dark:border-slate-800 dark:text-slate-300 dark:hover:bg-slate-900' => (bool) $category])>{{ __('كل الأقسام') }}</a>
                @foreach ($categories as $c)
                    <a href="{{ $C::url('category', $c) }}" @class(['shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm lg:block lg:rounded-lg lg:py-2', 'bg-slate-950 font-bold text-white dark:bg-white dark:text-slate-950' => $category?->id === $c->id, 'border border-slate-200 text-slate-600 hover:bg-slate-50 lg:border-0 dark:border-slate-800 dark:text-slate-300 dark:hover:bg-slate-900' => $category?->id !== $c->id])>{{ $c->label() }}</a>
                @endforeach
            </nav>
            @auth
                <p class="mt-5 hidden text-xs leading-6 text-slate-500 lg:block">
                    @if ($member){{ __('اسمك في المجتمع:') }} <bdi class="font-bold text-slate-700 dark:text-slate-200">{{ $member->display_name }}</bdi> · @endif
                    <button type="button" class="underline underline-offset-4" onclick="openForm('dlg-community-name', {display_name: @js($member?->display_name)})">{{ $member ? __('تغيير') : __('اختر اسمك في المجتمع') }}</button>
                </p>
            @endauth
        </aside>

        <section class="min-w-0">
            @if ($category)
                <h1 class="text-2xl font-extrabold text-slate-950 sm:text-3xl dark:text-white">{{ $category->label() }}</h1>
                @if ($category->about())<p class="mt-1 text-slate-600 dark:text-slate-300">{{ $category->about() }}</p>@endif
                <form action="{{ $base }}" method="GET" role="search" class="relative mt-4">
                    <label class="sr-only" for="c-cat-q">{{ __('ابحث في المجتمع') }}</label>
                    <input id="c-cat-q" type="search" name="q" value="{{ $filters['q'] }}" class="input !rounded-full" placeholder="{{ __('ابحث في أسئلة التجار…') }}">
                </form>
            @endif

            <div class="mt-4 flex flex-wrap items-center gap-2 first:mt-0" data-community-sorts>
                @foreach ($C::SORTS as $k => $label)
                    <a href="{{ $base.'?'.http_build_query(array_filter(['q' => $filters['q'], 'tag' => $filters['tag'], 'sort' => $k !== 'latest' ? $k : null])) }}" @class(['rounded-full px-3 py-1.5 text-sm', 'bg-slate-950 font-bold text-white dark:bg-white dark:text-slate-950' => $filters['sort'] === $k || ($k === 'latest' && ! isset($C::SORTS[$filters['sort']])), 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800' => ! ($filters['sort'] === $k || ($k === 'latest' && ! isset($C::SORTS[$filters['sort']])))])>{{ __($label) }}</a>
                @endforeach
                @if ($filters['tag'] !== '')
                    <a href="{{ $base.'?'.http_build_query(array_filter(['q' => $filters['q'], 'sort' => $filters['sort'] !== 'latest' ? $filters['sort'] : null])) }}" class="ms-auto inline-flex items-center gap-1 rounded-full border border-slate-300 px-3 py-1 text-sm dark:border-slate-700" data-community-tag-filter>#<bdi>{{ $filters['tag'] }}</bdi> <span aria-hidden="true">✕</span><span class="sr-only">{{ __('إزالة الوسم') }}</span></a>
                @endif
            </div>
            @if ($filters['q'] !== '')
                <p class="mt-3 text-sm text-slate-500" data-community-count>{{ __('نتائج البحث عن «:q»: :n', ['q' => $filters['q'], 'n' => $topics->total()]) }}</p>
            @endif

            <ul class="mt-4 divide-y divide-slate-200 overflow-hidden rounded-2xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800" data-community-topics>
                @forelse ($topics as $t)
                    <li class="p-4 sm:p-5" data-topic="{{ $t->id }}">
                        <div class="flex flex-wrap items-center gap-1.5 text-xs">
                            @if ($t->is_pinned)<span class="rounded-full bg-slate-950 px-2 py-0.5 font-bold text-white dark:bg-white dark:text-slate-950">{{ __('مثبّت') }}</span>@endif
                            @if ($t->best_reply_id)<span class="rounded-full border border-slate-900 px-2 py-0.5 font-bold dark:border-white">{{ __('مُجاب') }}</span>@endif
                            @if ($t->isClosed())<span class="rounded-full bg-slate-100 px-2 py-0.5 text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('مغلق') }}</span>@endif
                            <a href="{{ $C::url('category', $t->category) }}" class="text-slate-500 hover:underline">{{ $t->category->label() }}</a>
                        </div>
                        <h2 class="mt-1.5 text-lg font-bold leading-7 text-slate-950 dark:text-white"><a href="{{ $C::topicUrl($t) }}" class="hover:underline">{{ $t->title }}</a></h2>
                        <p class="mt-1 line-clamp-2 text-sm leading-6 text-slate-600 dark:text-slate-400">{{ $t->excerpt(220) }}</p>
                        @if ($t->tagList())
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($t->tagList() as $tag)
                                    <a href="{{ $C::url('home', ['tag' => $tag]) }}" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs text-slate-600 hover:bg-slate-200 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">#<bdi>{{ $tag }}</bdi></a>
                                @endforeach
                            </div>
                        @endif
                        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-slate-500">
                            @include('community._author', ['post' => $t])
                            <time datetime="{{ $t->last_activity_at?->toIso8601String() }}">{{ $t->last_activity_at?->timezone($tz)->locale(app()->getLocale())->diffForHumans() }}</time>
                            <span class="ms-auto flex gap-3 tabular-nums"><span>{{ __('الردود: :n', ['n' => $t->replies_count]) }}</span><span>{{ __('الإعجابات: :n', ['n' => $t->likes_count]) }}</span></span>
                        </div>
                    </li>
                @empty
                    <li class="p-10 text-center" data-community-empty>
                        <p class="font-bold">{{ $filters['q'] !== '' || $filters['tag'] !== '' ? __('لم نجد مواضيع بهذه الكلمات.') : __('لا توجد مواضيع بعد.') }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ __('اطرح سؤالك، فيجيبك تجار آخرون أو فريق لفين.') }}</p>
                        <a href="{{ $C::url('new', array_filter(['title' => $filters['q'], 'category' => $category?->slug])) }}" class="btn btn-primary mt-4 !rounded-full">{{ __('+ موضوع جديد') }}</a>
                    </li>
                @endforelse
            </ul>
            <div class="mt-4">{{ $topics->links() }}</div>
        </section>
    </div>
    @include('community._name-dialog')
</x-layouts.community>
