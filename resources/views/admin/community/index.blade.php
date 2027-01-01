{{-- مجتمع التجار في لوحة المنصة (TAS-3768): الإحصاءات والأقسام، وتبويبات المواضيع والبلاغات والأعضاء الموقوفين --}}
@php
    $C = \App\Services\Community::class;
    $R = \App\Models\CommunityReport::class;
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $canManage = (bool) auth('platform')->user()?->allows('community', 'manage');
    $tabs = \App\Http\Controllers\Admin\CommunityController::TABS;
    $statuses = \App\Http\Controllers\Admin\CommunityController::STATUSES;
@endphp
<x-layouts.admin title="مجتمع التجار" subtitle="أسئلة التجار وإجاباتهم: الأقسام، والإشراف على المواضيع والردود، والبلاغات، وإيقاف الأعضاء.">
    <x-slot:actions>
        <a href="{{ route('community.home') }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('فتح المجتمع') }}</a>
    </x-slot:actions>

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-community-stats>
        <x-stat :label="__('المواضيع')" :value="$stats['topics']" icon="inbox" :hint="__('بلا ردود: :n', ['n' => $stats['unanswered']])" />
        <x-stat :label="__('الردود')" :value="$stats['replies']" icon="doc" />
        <x-stat :label="__('الأعضاء')" :value="$stats['members']" icon="users" />
        <x-stat :label="__('بلاغات مفتوحة')" :value="$stats['reports']" icon="alert" :tone="$stats['reports'] ? 'warn' : null" :href="route('admin.community.index', ['tab' => 'reports'])" />
    </div>

    <section class="card mt-5 p-0" data-community-categories>
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
            <h2 class="font-bold">{{ __('أقسام المجتمع') }}</h2>
            @if ($canManage)<button type="button" class="btn btn-ghost border border-slate-300 !py-1.5 text-sm dark:border-slate-700" onclick='openForm("dlg-community-cat", {is_active: true})'>{{ __('+ قسم جديد') }}</button>@endif
        </div>
        <div class="grid gap-px bg-slate-200 sm:grid-cols-2 xl:grid-cols-4 dark:bg-slate-800">
            @foreach ($categories as $c)
                <div class="flex items-start gap-3 bg-white p-4 dark:bg-slate-900">
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('admin.community.index', ['category' => $c->id]) }}" class="block truncate font-bold hover:underline">{{ $c->label() }}</a>
                        <p class="text-xs text-slate-500">{{ __('المواضيع: :n', ['n' => $c->topics_count]) }}@unless ($c->is_active) · <span class="font-semibold">{{ __('مخفي') }}</span>@endunless</p>
                    </div>
                    @if ($canManage)
                        @php $catData = $c->only(['name', 'name_en', 'slug', 'description', 'description_en', 'sort', 'is_active']); $catUrl = route('admin.community.categories.update', $c->id); @endphp
                        <button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" aria-label="{{ __('تعديل :name', ['name' => $c->label()]) }}" onclick='openForm("dlg-community-cat", @json($catData), @json($catUrl))'>{{ __('تعديل') }}</button>
                    @endif
                </div>
            @endforeach
            {{-- خانات فارغة تكمل الصف الأخير حتى لا يظهر لون الفواصل --}}
            @for ($i = 0; $i < (4 - $categories->count() % 4) % 4; $i++)<div class="hidden bg-white xl:block dark:bg-slate-900" aria-hidden="true"></div>@endfor
            @if ($categories->count() % 2)<div class="hidden bg-white sm:block xl:hidden dark:bg-slate-900" aria-hidden="true"></div>@endif
        </div>
    </section>

    <nav class="mt-5 flex flex-wrap gap-2 text-sm" data-community-tabs>
        @foreach ($tabs as $k => $l)
            <a href="{{ route('admin.community.index', ['tab' => $k]) }}" @class(['rounded-full px-3 py-1', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $tab === $k, 'bg-slate-100 dark:bg-slate-800' => $tab !== $k])>{{ __($l) }}@if ($k === 'reports') <span class="tabular-nums">{{ $stats['reports'] }}</span>@elseif ($k === 'members') <span class="tabular-nums">{{ $banned->count() }}</span>@endif</a>
        @endforeach
    </nav>

    @if ($tab === 'topics')
        <form method="GET" class="card mt-4 grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_14rem_12rem_auto]" data-community-filters>
            <div><label class="label" for="cm-q">{{ __('بحث') }}</label><input id="cm-q" name="q" value="{{ $filters['q'] }}" class="input" placeholder="{{ __('العنوان أو النص') }}"></div>
            <div><label class="label" for="cm-cat">{{ __('القسم') }}</label><select id="cm-cat" name="category" class="input"><option value="">{{ __('الكل') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected((string) $filters['category'] === (string) $c->id)>{{ $c->label() }}</option>@endforeach</select></div>
            <div><label class="label" for="cm-st">{{ __('الحالة') }}</label><select id="cm-st" name="status" class="input"><option value="">{{ __('الكل') }}</option>@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected($filters['status'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div class="flex gap-2"><button class="btn btn-primary">{{ __('عرض') }}</button>@if (array_filter($filters))<a href="{{ route('admin.community.index') }}" class="btn btn-ghost">{{ __('مسح') }}</a>@endif</div>
        </form>

        <section class="card mt-4 overflow-x-auto p-0" data-community-topics>
            <table class="table">
                <thead><tr><th>{{ __('الموضوع') }}</th><th>{{ __('القسم') }}</th><th>{{ __('الكاتب') }}</th><th class="text-end">{{ __('الردود') }}</th><th>{{ __('آخر نشاط') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($topics as $t)
                    <tr data-topic="{{ $t->id }}">
                        <td class="min-w-64">
                            <a href="{{ route('admin.community.topics.show', $t->id) }}" class="font-semibold hover:underline">{{ $t->title }}</a>
                            <span class="mt-0.5 flex flex-wrap gap-1">
                                @if ($t->is_pinned)<span class="badge">{{ __('مثبّت') }}</span>@endif
                                @if ($t->isClosed())<span class="badge">{{ __('مغلق') }}</span>@endif
                                @if ($t->best_reply_id)<span class="badge badge-good">{{ __('مُجاب') }}</span>@endif
                                @if ($t->open_reports)<span class="badge badge-bad">{{ __('البلاغات: :n', ['n' => $t->open_reports]) }}</span>@endif
                            </span>
                        </td>
                        <td class="whitespace-nowrap">{{ $t->category?->label() }}</td>
                        <td class="whitespace-nowrap">@include('community._author', ['post' => $t])</td>
                        <td class="text-end tabular-nums">{{ $t->replies_count }}</td>
                        <td class="whitespace-nowrap text-sm text-slate-500">{{ $t->last_activity_at?->timezone($tz)->format('Y-m-d H:i') }}</td>
                        <td class="whitespace-nowrap text-end"><a href="{{ \App\Services\Community::topicUrl($t, 'ar') }}" target="_blank" rel="noopener" class="btn btn-ghost !px-2 !py-1 text-xs">{{ __('عرض') }}</a></td>
                    </tr>
                @empty
                    <x-empty-row cols="6">{{ array_filter($filters) ? __('لا توجد مواضيع تطابق الفلتر.') : __('لا توجد مواضيع بعد.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </section>
        <div class="mt-3">{{ $topics->links() }}</div>
    @elseif ($tab === 'reports')
        <section class="card mt-4 p-0" data-community-reports>
            <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                @forelse ($reports as $rep)
                    <li class="flex flex-wrap items-start gap-3 px-5 py-4 text-sm" data-report="{{ $rep->id }}">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('admin.community.topics.show', $rep->community_topic_id) }}" class="font-semibold hover:underline">{{ $rep->topic?->title }}</a>
                            <p class="mt-0.5 text-xs text-slate-500">{{ $rep->community_reply_id ? __('بلاغ عن رد') : __('بلاغ عن الموضوع') }} · {{ __($R::REASONS[$rep->reason] ?? $rep->reason) }} · {{ $rep->created_at->timezone($tz)->format('Y-m-d H:i') }}</p>
                            @if ($rep->reply)<p class="mt-1 line-clamp-2 rounded-lg bg-slate-50 px-3 py-2 text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $rep->reply->body }}</p>@endif
                            @if ($rep->note)<p class="mt-1 text-slate-700 dark:text-slate-300">{{ $rep->note }}</p>@endif
                        </div>
                        @if ($canManage)
                            <div class="flex shrink-0 gap-2">
                                <form method="POST" action="{{ route('admin.community.reports.dismiss', $rep->id) }}">@csrf<button class="btn btn-ghost !px-2 !py-1 text-xs">{{ __('لا مخالفة') }}</button></form>
                                <form method="POST" action="{{ route('admin.community.reports.remove', $rep->id) }}" onsubmit="return confirm(@js(__('حذف المحتوى المبلَّغ عنه نهائيًا؟')))">@csrf<button class="btn btn-ghost !px-2 !py-1 text-xs">{{ $rep->community_reply_id ? __('حذف الرد') : __('حذف الموضوع') }}</button></form>
                            </div>
                        @endif
                    </li>
                @empty
                    <li class="px-5 py-8 text-center text-sm text-slate-500">{{ __('لا توجد بلاغات مفتوحة.') }}</li>
                @endforelse
            </ul>
        </section>
    @else
        <section class="card mt-4 overflow-x-auto p-0" data-community-banned>
            <table class="table">
                <thead><tr><th>{{ __('الاسم الظاهر') }}</th><th>{{ __('سبب الإيقاف') }}</th><th>{{ __('تاريخ الإيقاف') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($banned as $m)
                    <tr>
                        <td class="font-semibold"><bdi>{{ $m->display_name }}</bdi></td>
                        <td>{{ $m->ban_reason }}</td>
                        <td class="whitespace-nowrap text-sm text-slate-500">{{ $m->banned_at->timezone($tz)->format('Y-m-d') }}</td>
                        <td class="text-end">@if ($canManage)<form method="POST" action="{{ route('admin.community.members.unban', $m->id) }}">@csrf @method('DELETE')<button class="btn btn-ghost !px-2 !py-1 text-xs">{{ __('إلغاء الإيقاف') }}</button></form>@endif</td>
                    </tr>
                @empty
                    <x-empty-row cols="4">{{ __('لا يوجد أعضاء موقوفون.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </section>
    @endif

    @if ($canManage)
        <x-form-dialog id="dlg-community-cat" :label="__('قسم في المجتمع')" :action="route('admin.community.categories.store')">
            <div><label class="label" for="cc-name">{{ __('الاسم') }}</label><input id="cc-name" name="name" class="input" required maxlength="120"></div>
            <div><label class="label" for="cc-name-en">{{ __('الاسم بالإنجليزية') }}</label><input id="cc-name-en" name="name_en" class="input" maxlength="120" dir="ltr"></div>
            <div class="sm:col-span-2"><label class="label" for="cc-desc">{{ __('الوصف') }}</label><input id="cc-desc" name="description" class="input" maxlength="300"></div>
            <div class="sm:col-span-2"><label class="label" for="cc-desc-en">{{ __('الوصف بالإنجليزية') }}</label><input id="cc-desc-en" name="description_en" class="input" maxlength="300" dir="ltr"></div>
            <div><label class="label" for="cc-slug">{{ __('المعرّف في الرابط') }}</label><input id="cc-slug" name="slug" class="input" maxlength="80" dir="ltr" placeholder="pos"><p class="mt-1 text-xs text-slate-500">{{ __('يُولَّد من الاسم الإنجليزي إن تُرك فارغًا.') }}</p></div>
            <div><label class="label" for="cc-sort">{{ __('الترتيب') }}</label><input id="cc-sort" name="sort" type="number" min="0" max="999" class="input" dir="ltr"></div>
            <label class="fd-check sm:col-span-2"><input type="checkbox" name="is_active" value="1"><span>{{ __('ظاهر في المجتمع') }}</span></label>
        </x-form-dialog>
    @endif
</x-layouts.admin>
