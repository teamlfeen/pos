{{-- شكوى في لوحة المنصة (TAS-3766): التفاصيل والسجل، والرد العام أو الملاحظة الداخلية، والحالة والأولوية والمسؤول والمهلة --}}
@php
    use App\Models\Complaint;
    use App\Models\Conversation;
    $tz = config('app.display_timezone');
@endphp
<x-layouts.admin :title="$c->reference.' — '.$c->subject" :subtitle="$c->typeName().' · '.__(Complaint::ROLES[$c->role] ?? '')">
    <div class="mb-3"><a href="{{ route('admin.complaints.index') }}" class="btn btn-ghost">{{ __('كل الشكاوى') }}</a></div>
    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_19rem]">
        <div class="min-w-0 space-y-3">
            <div class="card space-y-3 !p-4 sm:!p-5" data-admin-complaint-thread>
                <article class="rounded-2xl border border-slate-200 p-4 dark:border-slate-700">
                    <p class="text-xs font-semibold text-slate-500">{{ $c->name }} · {{ $c->verified_at->timezone($tz)->format('Y-m-d H:i') }}</p>
                    <p class="mt-1 whitespace-pre-line" dir="auto">{{ $c->body }}</p>
                </article>
                @foreach ($c->messages as $m)
                    @if ($m->author === 'system')
                        <p class="text-center text-xs text-slate-500">{{ __(':who غيّر الحالة إلى «:status»', ['who' => $m->admin?->name ?? __('فريق المنصة'), 'status' => __(Complaint::STATUSES[\Illuminate\Support\Str::after((string) $m->body, 'status:')][0] ?? '')]) }} · {{ $m->created_at->timezone($tz)->format('Y-m-d H:i') }}</p>
                        @continue
                    @endif
                    <article @class(['rounded-2xl p-4', 'border border-slate-200 dark:border-slate-700' => $m->author === 'complainant', 'bg-slate-50 dark:bg-slate-800/60' => $m->author === 'platform' && ! $m->internal, 'border border-dashed border-slate-400 dark:border-slate-500' => $m->internal]) data-msg="{{ $m->internal ? 'internal' : $m->author }}">
                        <p class="text-xs font-semibold text-slate-500">
                            {{ $m->author === 'platform' ? ($m->admin?->name ?? __('فريق المنصة')) : $c->name }} · {{ $m->created_at->timezone($tz)->format('Y-m-d H:i') }}
                            @if ($m->internal)<span class="badge ms-1">{{ __('ملاحظة داخلية') }}</span>@endif
                        </p>
                        @if ($m->body)<p class="mt-1 whitespace-pre-line" dir="auto">{{ $m->body }}</p>@endif
                        @if ($m->files)<ul class="mt-2 flex flex-wrap gap-2 text-sm">@foreach ($m->files as $n => $f)<li><a href="{{ route('admin.complaints.file', [$c, $m->id, $n]) }}" class="badge hover:underline"><bdi>{{ $f['name'] }}</bdi></a></li>@endforeach</ul>@endif
                    </article>
                @endforeach
            </div>
            <form method="POST" action="{{ route('admin.complaints.reply', $c) }}" enctype="multipart/form-data" class="card space-y-3 !p-4" data-admin-complaint-reply>
                @csrf
                <textarea name="body" rows="4" maxlength="5000" class="input" placeholder="{{ __('اكتب ردك إلى مقدّم الشكوى، أو ملاحظة داخلية للفريق…') }}" aria-label="{{ __('الرد') }}"></textarea>
                <div class="flex flex-wrap items-center gap-3 text-sm">
                    <input name="files[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="input !w-auto max-w-full text-sm" aria-label="{{ __('المرفقات') }}">
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="internal" value="1"> {{ __('ملاحظة داخلية (لا يراها مقدّم الشكوى)') }}</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="wait" value="1"> {{ __('بانتظار رده') }}</label>
                    <button class="btn btn-primary ms-auto">{{ __('إرسال') }}</button>
                </div>
            </form>
        </div>
        <aside class="space-y-3 lg:sticky lg:top-6">
            <form method="POST" action="{{ route('admin.complaints.update', $c) }}" class="card space-y-3 !p-4" data-admin-complaint-update>
                @csrf @method('PUT')
                <div><label class="label" for="c-status">{{ __('الحالة') }}</label><select id="c-status" name="status" class="input">@foreach (Complaint::STATUSES as $k => [$l])<option value="{{ $k }}" @selected($c->status === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <div><label class="label" for="c-priority">{{ __('الأولوية') }}</label><select id="c-priority" name="priority" class="input">@foreach (Conversation::PRIORITIES as $k => $l)<option value="{{ $k }}" @selected($c->priority === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <div><label class="label" for="c-assignee">{{ __('المسؤول') }}</label><select id="c-assignee" name="assigned_admin_id" class="input"><option value="">{{ __('بلا مسؤول') }}</option>@foreach ($agents as $a)<option value="{{ $a->id }}" @selected($c->assigned_admin_id === $a->id)>{{ $a->name }}@if ($a->id === auth('platform')->id()) ({{ __('أنت') }})@endif</option>@endforeach</select></div>
                <div><label class="label" for="c-due">{{ __('مهلة الرد') }}</label><input id="c-due" name="due_at" type="datetime-local" class="input" dir="ltr" value="{{ $c->due_at?->timezone($tz)->format('Y-m-d\TH:i') }}">
                    @if ($c->overdue())<p class="mt-1 text-xs font-bold" data-overdue>{{ __('تجاوزت المهلة منذ :t', ['t' => $c->due_at->locale(app()->getLocale())->diffForHumans(['parts' => 1, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE])]) }}</p>
                    @else<p class="mt-1 text-xs text-slate-500">{{ __('بتوقيت الرياض. تتغير تلقائيًا مع الأولوية ما لم تكتبها.') }}</p>@endif</div>
                <button class="btn btn-primary w-full justify-center">{{ __('حفظ') }}</button>
                <p class="text-xs text-slate-500">{{ __('يُشعَر مقدّم الشكوى بتغيير الحالة وبكل رد عام.') }}</p>
            </form>
            <div class="card space-y-2 !p-4 text-sm">
                <div class="font-bold">{{ $c->name }}</div>
                <div class="text-xs text-slate-500" dir="ltr">{{ $c->contact }}</div>
                <div class="border-t border-slate-100 pt-2 dark:border-slate-800">
                    @if ($c->establishment)<a href="{{ route('admin.stores.show', $c->establishment) }}" class="font-semibold hover:underline">{{ $c->store?->name ?? $c->establishment->name }}</a>
                    @elseif ($c->store_text)<span>{{ $c->store_text }}</span> <span class="badge">{{ __('لم يُطابق متجرًا') }}</span>
                    @else<span>{{ __('نظام لفين') }}</span>@endif
                </div>
                <div class="border-t border-slate-100 pt-2 text-xs text-slate-500 dark:border-slate-800">
                    {{ __('قُدّمت :at', ['at' => $c->verified_at->timezone($tz)->format('Y-m-d H:i')]) }}
                    @if ($c->first_response_at)<br>{{ __('أول رد :at', ['at' => $c->first_response_at->timezone($tz)->format('Y-m-d H:i')]) }}@endif
                    @if ($c->rating)<br><span class="font-semibold text-slate-700 dark:text-slate-200" data-admin-rating>{{ __('تقييم الحل: :n من 5', ['n' => $c->rating]) }}</span>@if ($c->rating_note) — {{ $c->rating_note }}@endif @endif
                </div>
            </div>
            @if ($others->isNotEmpty())
                <div class="card !p-4 text-sm">
                    <div class="mb-2 font-semibold">{{ __('شكاوى مرتبطة (المقدّم نفسه أو المتجر نفسه)') }}</div>
                    <ul class="space-y-1.5">@foreach ($others as $o)<li><a href="{{ route('admin.complaints.show', $o) }}" class="flex gap-2 hover:underline"><bdi dir="ltr" class="shrink-0 font-mono text-xs">{{ $o->reference }}</bdi><span class="min-w-0 flex-1 truncate">{{ $o->subject }}</span><span class="shrink-0 text-xs text-slate-500">{{ __(Complaint::STATUSES[$o->status][0]) }}</span></a></li>@endforeach</ul>
                </div>
            @endif
        </aside>
    </div>
</x-layouts.admin>
