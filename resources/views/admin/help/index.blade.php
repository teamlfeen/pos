{{-- مركز المساعدة في لوحة المنصة (TAS-3748): الإحصاءات، والأقسام، والمقالات، وما يحتاج تحسينًا (بحث بلا نتيجة وتقييمات سلبية) --}}
@php
    $A = \App\Models\HelpArticle::class;
    $C = \App\Models\HelpCategory::class;
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $canManage = (bool) auth('platform')->user()?->allows('help_center', 'manage');
@endphp
<x-layouts.admin title="مركز المساعدة" subtitle="مقالات الشرح العامة للتجار: أقسامها ومحتواها بالعربية والإنجليزية، وما يبحث عنه التجار ولا يجدونه.">
    <x-slot:actions>
        <a href="{{ route('help.home') }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('فتح المركز') }}</a>
        @if ($canManage)<a href="{{ route('admin.help.articles.create') }}" class="btn btn-primary">{{ __('+ مقالة') }}</a>@endif
    </x-slot:actions>

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-help-stats>
        <x-stat :label="__('مقالات منشورة')" :value="$stats['published']" icon="book" :hint="$stats['drafts'] ? __(':n مسودة', ['n' => $stats['drafts']]) : null" />
        <x-stat :label="__('المشاهدات')" :value="number_format($stats['views'])" icon="eye" />
        <x-stat :label="__('نسبة «مفيدة»')" :value="$stats['helpful'] === null ? '—' : $stats['helpful'].'%'" icon="star" :hint="trans_choice('{0} لا تقييمات بعد|{1} من تقييم واحد|{2} من تقييمين|[3,10] من :count تقييمات|[11,*] من :count تقييمًا', $stats['rated'], ['count' => $stats['rated']])" :tone="$stats['helpful'] !== null && $stats['helpful'] < 60 ? 'warn' : null" />
        <x-stat :label="__('كلمات بحث بلا نتيجة')" :value="$stats['missed']" icon="search" :tone="$stats['missed'] ? 'warn' : null" />
    </div>

    <section class="card mt-5 p-0" data-help-categories>
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
            <h2 class="font-bold">{{ __('أقسام المركز') }}</h2>
            @if ($canManage)<button type="button" class="btn btn-ghost border border-slate-300 !py-1.5 text-sm dark:border-slate-700" onclick='openForm("dlg-help-cat", {icon: "book", is_active: true})'>{{ __('+ قسم جديد') }}</button>@endif
        </div>
        <div class="grid gap-px bg-slate-200 sm:grid-cols-2 xl:grid-cols-4 dark:bg-slate-800">
            @foreach ($categories as $c)
                <div class="flex items-start gap-3 bg-white p-4 dark:bg-slate-900">
                    <span @class(['grid size-10 shrink-0 place-items-center rounded-xl', 'bg-slate-950 text-white dark:bg-white dark:text-slate-950' => $c->is_active, 'bg-slate-100 text-slate-400 dark:bg-slate-800' => ! $c->is_active])>
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $c->iconPath() }}"/></svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('admin.help.index', ['category' => $c->id]) }}" class="block truncate font-bold hover:underline">{{ $c->label() }}</a>
                        <p class="text-xs text-slate-500">{{ __(':p منشورة من :n', ['p' => $c->published_count, 'n' => $c->articles_count]) }}@unless ($c->is_active) · <span class="font-semibold">{{ __('مخفي') }}</span>@endunless</p>
                    </div>
                    @if ($canManage)
                        @php $catData = $c->only(['name', 'name_en', 'slug', 'description', 'description_en', 'icon', 'sort', 'is_active']); $catUrl = route('admin.help.categories.update', $c->id); @endphp
                        <button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" aria-label="{{ __('تعديل :name', ['name' => $c->label()]) }}"
                                onclick='openForm("dlg-help-cat", @json($catData), @json($catUrl))'>{{ __('تعديل') }}</button>
                    @endif
                </div>
            @endforeach
        </div>
    </section>

    <form method="GET" class="card mt-5 grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_14rem_10rem_auto]" data-help-filters>
        <div><label class="label" for="h-q">{{ __('بحث') }}</label><input id="h-q" name="q" value="{{ $filters['q'] }}" class="input" placeholder="{{ __('العنوان أو المعرّف') }}"></div>
        <div><label class="label" for="h-cat">{{ __('قسم المقالة') }}</label><select id="h-cat" name="category" class="input"><option value="">{{ __('الكل') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected((string) $filters['category'] === (string) $c->id)>{{ $c->label() }}</option>@endforeach</select></div>
        <div><label class="label" for="h-st">{{ __('الحالة') }}</label><select id="h-st" name="status" class="input"><option value="">{{ __('الكل') }}</option>@foreach ($A::STATUSES as $k => $l)<option value="{{ $k }}" @selected($filters['status'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div class="flex gap-2"><button class="btn btn-primary">{{ __('عرض') }}</button>@if (array_filter($filters))<a href="{{ route('admin.help.index') }}" class="btn btn-ghost">{{ __('مسح') }}</a>@endif</div>
    </form>

    <section class="card mt-5 overflow-x-auto p-0" data-help-articles>
        <table class="table">
            <thead><tr><th>{{ __('المقالة') }}</th><th>{{ __('قسم المقالة') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('المشاهدات') }}</th><th class="text-end">{{ __('مفيدة') }}</th><th>{{ __('آخر تحديث') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($articles as $a)
                <tr>
                    <td class="min-w-64">
                        <a href="{{ route('admin.help.articles.edit', $a->id) }}" class="font-semibold hover:underline">{{ $a->label() }}</a>
                        @if ($a->is_featured)<span class="badge ms-1">{{ __('مختارة') }}</span>@endif
                        <span class="block text-xs text-slate-500" dir="ltr">{{ $a->slug }}</span>
                        @unless ($a->title_en && $a->body_en)<span class="block text-xs text-slate-500">{{ __('بلا ترجمة إنجليزية') }}</span>@endunless
                    </td>
                    <td class="whitespace-nowrap">{{ $a->category?->label() }}</td>
                    <td><span class="badge {{ $a->status === $A::PUBLISHED ? 'badge-good' : '' }}">{{ __($A::STATUSES[$a->status] ?? $a->status) }}</span></td>
                    <td class="text-end tabular-nums">{{ number_format($a->views) }}</td>
                    <td class="whitespace-nowrap text-end tabular-nums">@if (($r = $a->helpfulRate()) !== null){{ $r }}% <span class="text-xs text-slate-500">({{ $a->helpful_yes + $a->helpful_no }})</span>@else — @endif</td>
                    <td class="whitespace-nowrap text-sm text-slate-500">{{ $a->updated_at?->timezone($tz)->format('Y-m-d') }}</td>
                    <td class="whitespace-nowrap text-end">
                        @if ($a->status === $A::PUBLISHED && $a->category)<a href="{{ route('help.article', [$a->category->slug, $a->slug]) }}" target="_blank" rel="noopener" class="btn btn-ghost !px-2 !py-1 text-xs">{{ __('عرض') }}</a>@endif
                        @if ($canManage)
                            <form method="POST" action="{{ route('admin.help.articles.toggle', $a->id) }}" class="inline">@csrf<button class="btn btn-ghost !px-2 !py-1 text-xs">{{ $a->status === $A::PUBLISHED ? __('إخفاء') : __('نشر') }}</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <x-empty-row cols="7">{{ array_filter($filters) ? __('لا توجد مقالات تطابق الفلتر.') : __('لا توجد مقالات بعد.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>
    <div class="mt-3">{{ $articles->links() }}</div>

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        <section class="card p-0" data-help-missed>
            <div class="border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <h2 class="font-bold">{{ __('بحث التجار ولم يجدوا نتيجة') }}</h2>
                <p class="text-xs text-slate-500">{{ __('أضف مقالة لكل كلمة متكررة، ثم أزلها من القائمة.') }}</p>
            </div>
            <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                @forelse ($missed as $s)
                    <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                        <span class="min-w-0 flex-1 truncate font-medium">{{ $s->label ?: $s->term }}</span>
                        <span class="text-xs text-slate-500 tabular-nums">{{ trans_choice('{1} مرة|{2} مرتان|[3,10] :count مرات|[11,*] :count مرة', $s->misses, ['count' => $s->misses]) }}</span>
                        @if ($canManage)
                            <a href="{{ route('admin.help.articles.create', ['title' => $s->label ?: $s->term]) }}" class="btn btn-ghost !px-2 !py-1 text-xs">{{ __('+ مقالة') }}</a>
                            <form method="POST" action="{{ route('admin.help.searches.destroy', $s) }}">@csrf @method('DELETE')<button class="btn btn-ghost !px-2 !py-1 text-xs" aria-label="{{ __('إزالة') }}">{{ __('إزالة') }}</button></form>
                        @endif
                    </li>
                @empty
                    <li class="px-5 py-6 text-center text-sm text-slate-500">{{ __('كل ما بحث عنه التجار وجد نتيجة.') }}</li>
                @endforelse
            </ul>
        </section>
        <section class="card p-0" data-help-negative>
            <div class="border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <h2 class="font-bold">{{ __('آخر التقييمات السلبية') }}</h2>
                <p class="text-xs text-slate-500">{{ __('ما ينقص المقالة بعين من قرأها.') }}</p>
            </div>
            <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                @forelse ($negative as $f)
                    <li class="px-5 py-3 text-sm">
                        <div class="flex items-center gap-2">
                            <a href="{{ route('admin.help.articles.edit', $f->help_article_id) }}" class="min-w-0 flex-1 truncate font-semibold hover:underline">{{ $f->article?->title }}</a>
                            <span class="text-xs text-slate-500">{{ $f->created_at->timezone($tz)->format('Y-m-d') }}</span>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $f->reason ? __($A::REASONS[$f->reason] ?? $f->reason) : __('بلا سبب') }}@if ($f->locale === 'en') · English @endif</p>
                        @if ($f->comment)<p class="mt-1 text-slate-700 dark:text-slate-300">{{ $f->comment }}</p>@endif
                    </li>
                @empty
                    <li class="px-5 py-6 text-center text-sm text-slate-500">{{ __('لا تقييمات سلبية.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>

    @if ($canManage)
        <x-form-dialog id="dlg-help-cat" :label="__('قسم في المركز')" :action="route('admin.help.categories.store')" :tabs="true">
            <div class="fd-sec">{{ __('بيانات القسم') }}</div>
            <div><label class="label" for="hc-name">{{ __('الاسم') }}</label><input id="hc-name" name="name" class="input" required maxlength="120"></div>
            <div><label class="label" for="hc-name-en">{{ __('الاسم بالإنجليزية') }}</label><input id="hc-name-en" name="name_en" class="input" maxlength="120" dir="ltr"></div>
            <div class="sm:col-span-2"><label class="label" for="hc-desc">{{ __('الوصف') }}</label><input id="hc-desc" name="description" class="input" maxlength="300"></div>
            <div class="sm:col-span-2"><label class="label" for="hc-desc-en">{{ __('الوصف بالإنجليزية') }}</label><input id="hc-desc-en" name="description_en" class="input" maxlength="300" dir="ltr"></div>
            <div class="fd-sec">{{ __('العرض') }}</div>
            <div class="sm:col-span-2">
                <span class="label">{{ __('الأيقونة') }}</span>
                <div class="grid grid-cols-5 gap-2">
                    @foreach ($C::ICONS as $k => $path)
                        <label class="fd-check justify-center !p-2.5" title="{{ $k }}"><input type="radio" name="icon" value="{{ $k }}" class="sr-only" required><svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg><span class="sr-only">{{ $k }}</span></label>
                    @endforeach
                </div>
            </div>
            <div><label class="label" for="hc-slug">{{ __('المعرّف في الرابط') }}</label><input id="hc-slug" name="slug" class="input" maxlength="80" dir="ltr" placeholder="shipping"><p class="mt-1 text-xs text-slate-500">{{ __('يُولَّد من الاسم الإنجليزي إن تُرك فارغًا.') }}</p></div>
            <div><label class="label" for="hc-sort">{{ __('الترتيب') }}</label><input id="hc-sort" name="sort" type="number" min="0" max="999" class="input" dir="ltr"></div>
            <label class="fd-check sm:col-span-2"><input type="checkbox" name="is_active" value="1"><span>{{ __('ظاهر في مركز المساعدة') }}</span></label>
        </x-form-dialog>
    @endif
</x-layouts.admin>
