{{-- موضوع في المجتمع من لوحة المنصة (TAS-3768): التثبيت والإغلاق والنقل والحذف، والرد بشارة «فريق لفين»، وأفضل إجابة،
     وحذف الردود، وإيقاف الكاتب، و«تحويل إلى مقالة» مسودة في مركز المساعدة --}}
@php
    $R = \App\Models\CommunityReport::class;
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $canManage = (bool) auth('platform')->user()?->allows('community', 'manage');
    $members = \App\Models\CommunityMember::whereIn('user_id', $replies->pluck('user_id')->push($topic->user_id)->filter()->unique())->get()->keyBy('user_id');
    $banBtn = function ($userId) use ($members, $canManage) {
        $m = $members[$userId] ?? null;
        if (! $m || ! $canManage) {
            return '';
        }

        return $m->isBanned()
            ? '<span class="badge">'.e(__('موقوف')).'</span>'
            : '<button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" onclick=\'openForm("dlg-community-ban", {}, '.e(json_encode(route('admin.community.members.ban', $m->id))).', "POST")\'>'.e(__('إيقاف الكاتب')).'</button>';
    };
@endphp
<x-layouts.admin :title="$topic->title" :subtitle="$topic->category?->label()">
    <x-slot:actions>
        <a href="{{ route('admin.community.index') }}" class="btn btn-ghost">{{ __('رجوع') }}</a>
        <a href="{{ \App\Services\Community::topicUrl($topic, 'ar') }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('عرض في المجتمع') }}</a>
    </x-slot:actions>

    @if ($canManage)
        <div class="flex flex-wrap gap-2" data-community-moderation>
            <form method="POST" action="{{ route('admin.community.topics.pin', $topic->id) }}">@csrf<button class="btn btn-ghost">{{ $topic->is_pinned ? __('إلغاء التثبيت') : __('تثبيت') }}</button></form>
            <form method="POST" action="{{ route('admin.community.topics.close', $topic->id) }}">@csrf<button class="btn btn-ghost">{{ $topic->isClosed() ? __('إعادة الفتح') : __('إغلاق الموضوع') }}</button></form>
            <button type="button" class="btn btn-ghost" onclick='openForm("dlg-community-move", @json(['community_category_id' => $topic->community_category_id]), @json(route('admin.community.topics.move', $topic->id)))'>{{ __('نقل إلى قسم آخر') }}</button>
            <form method="POST" action="{{ route('admin.community.topics.article', $topic->id) }}">@csrf<button class="btn btn-ghost" data-to-article>{{ __('تحويل إلى مقالة') }}</button></form>
            <form method="POST" action="{{ route('admin.community.topics.destroy', $topic->id) }}" class="ms-auto" onsubmit="return confirm(@js(__('حذف الموضوع وكل ردوده نهائيًا؟')))">@csrf @method('DELETE')<button class="btn btn-ghost">{{ __('حذف الموضوع') }}</button></form>
        </div>
    @endif

    @if ($reports->isNotEmpty())
        <section class="card mt-5 p-0" data-community-topic-reports>
            <h2 class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('بلاغات مفتوحة') }}</h2>
            <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                @foreach ($reports as $rep)
                    <li class="flex flex-wrap items-center gap-3 px-5 py-3 text-sm">
                        <span class="min-w-0 flex-1">{{ $rep->community_reply_id ? __('بلاغ عن رد') : __('بلاغ عن الموضوع') }} · {{ __($R::REASONS[$rep->reason] ?? $rep->reason) }}@if ($rep->note) · {{ $rep->note }}@endif</span>
                        @if ($canManage)
                            <form method="POST" action="{{ route('admin.community.reports.dismiss', $rep->id) }}">@csrf<button class="btn btn-ghost !px-2 !py-1 text-xs">{{ __('لا مخالفة') }}</button></form>
                            <form method="POST" action="{{ route('admin.community.reports.remove', $rep->id) }}" onsubmit="return confirm(@js(__('حذف المحتوى المبلَّغ عنه نهائيًا؟')))">@csrf<button class="btn btn-ghost !px-2 !py-1 text-xs">{{ $rep->community_reply_id ? __('حذف الرد') : __('حذف الموضوع') }}</button></form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <article class="card mt-5">
        <div class="flex flex-wrap items-center gap-3 text-xs text-slate-500">
            @include('community._author', ['post' => $topic])
            <span>{{ $topic->created_at->timezone($tz)->format('Y-m-d H:i') }}</span>
            @if ($topic->is_pinned)<span class="badge">{{ __('مثبّت') }}</span>@endif
            @if ($topic->isClosed())<span class="badge">{{ __('مغلق') }}</span>@endif
            <span class="ms-auto">{!! $topic->user_id ? $banBtn($topic->user_id) : '' !!}</span>
        </div>
        <div class="mt-4 whitespace-pre-line break-words leading-7">{{ $topic->body }}</div>
        @if ($topic->images)
            <div class="mt-4 flex flex-wrap gap-2">
                @foreach ($topic->images as $n => $p)<a href="{{ route('community.image', [$topic->id, $n]) }}" target="_blank" rel="noopener"><img src="{{ route('community.image', [$topic->id, $n]) }}" alt="" class="size-24 rounded-lg border border-slate-200 object-cover dark:border-slate-700"></a>@endforeach
            </div>
        @endif
        @if ($topic->tagList())<p class="mt-3 text-xs text-slate-500">@foreach ($topic->tagList() as $tag)<bdi class="me-2">#{{ $tag }}</bdi>@endforeach</p>@endif
    </article>

    <section class="mt-5 space-y-3" data-community-admin-replies>
        <h2 class="font-bold">{{ __('الردود: :n', ['n' => $replies->count()]) }}</h2>
        @foreach ($replies as $r)
            @php $isBest = $r->id === $topic->best_reply_id; @endphp
            <div @class(['card', 'ring-2 ring-slate-900 dark:ring-white' => $isBest]) data-reply="{{ $r->id }}">
                <div class="flex flex-wrap items-center gap-3 text-xs text-slate-500">
                    @include('community._author', ['post' => $r])
                    @if ($isBest)<span class="badge badge-good">{{ __('أفضل إجابة') }}</span>@endif
                    <span>{{ $r->created_at->timezone($tz)->format('Y-m-d H:i') }}</span>
                    @if ($canManage)
                        <span class="ms-auto flex flex-wrap gap-2">
                            {!! $r->user_id ? $banBtn($r->user_id) : '' !!}
                            <form method="POST" action="{{ route('admin.community.topics.best', $topic->id) }}">@csrf<input type="hidden" name="reply_id" value="{{ $r->id }}"><button class="btn btn-ghost !px-2 !py-1 text-xs">{{ $isBest ? __('إلغاء أفضل إجابة') : __('أفضل إجابة') }}</button></form>
                            <form method="POST" action="{{ route('admin.community.replies.destroy', $r->id) }}" onsubmit="return confirm(@js(__('حذف هذا الرد نهائيًا؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !px-2 !py-1 text-xs">{{ __('حذف') }}</button></form>
                        </span>
                    @endif
                </div>
                <div class="mt-3 whitespace-pre-line break-words leading-7">{{ $r->body }}</div>
            </div>
        @endforeach
    </section>

    @if ($canManage)
        <form method="POST" action="{{ route('admin.community.topics.reply', $topic->id) }}" class="card mt-5 space-y-3" data-community-admin-reply>
            @csrf
            <label class="label" for="adm-reply">{{ __('رد باسم فريق لفين') }}</label>
            <textarea id="adm-reply" name="body" rows="5" required maxlength="10000" class="input"></textarea>
            <p class="text-xs text-slate-500">{{ __('يظهر ردك باسمك الأول مع شارة «فريق لفين»، ويصل إشعار لمتابعي الموضوع.') }}</p>
            <button class="btn btn-primary">{{ __('نشر الرد') }}</button>
        </form>

        <x-form-dialog id="dlg-community-move" :label="__('الموضوع')" :title="__('نقل إلى قسم آخر')" :action="route('admin.community.topics.move', $topic->id)" size="max-w-md">
            <div class="sm:col-span-2"><label class="label" for="mv-cat">{{ __('القسم') }}</label>
                <select id="mv-cat" name="community_category_id" class="input" required>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->label() }}</option>@endforeach</select></div>
        </x-form-dialog>
        <x-form-dialog id="dlg-community-ban" :label="__('إيقاف')" :title="__('إيقاف العضو عن الكتابة')" :action="route('admin.community.index')" :submit="__('إيقاف')" size="max-w-md">
            <div class="sm:col-span-2"><label class="label" for="ban-reason">{{ __('سبب الإيقاف') }}</label>
                <textarea id="ban-reason" name="ban_reason" rows="3" required maxlength="300" class="input"></textarea>
                <p class="mt-1 text-xs text-slate-500">{{ __('يظهر السبب للعضو حين يحاول الكتابة.') }}</p></div>
        </x-form-dialog>
    @endif
</x-layouts.admin>
