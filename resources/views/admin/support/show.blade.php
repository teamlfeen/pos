@php
    use App\Models\Conversation;
    $tz = config('app.display_timezone');
@endphp
<x-layouts.admin :title="$c->subject" :subtitle="$c->isChat() ? __('محادثة من :store', ['store' => $c->establishment->name]) : __('تذكرة من :store', ['store' => $c->establishment->name])">
    <div class="mb-3"><a href="{{ route('admin.support.index') }}" class="btn btn-ghost">{{ __('كل التذاكر') }}</a></div>
    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_19rem]">
        <div class="min-w-0 space-y-3">
            <div class="card !p-4 sm:!p-5">
                @include('partials.chat-thread', [
                    'messages' => $c->messages, 'me' => 'platform',
                    'file' => fn ($m, $n) => route('admin.support.file', [$c, $m->id, $n]),
                    'names' => fn ($m) => $m->sender === 'platform' ? ($m->admin?->name ?? __('فريق المنصة')) : ($m->user?->name ?? $c->establishment->name),
                ])
            </div>
            @include('partials.chat-composer', ['action' => route('admin.support.reply', $c), 'closable' => $c->isOpen(), 'placeholder' => __('اكتب ردك إلى التاجر…')])
        </div>
        <aside class="space-y-3 lg:sticky lg:top-6">
            <form method="POST" action="{{ route('admin.support.update', $c) }}" class="card space-y-3 !p-4">
                @csrf @method('PUT')
                <div><label class="label" for="t-status">{{ __('الحالة') }}</label><select id="t-status" name="status" class="input">@foreach (Conversation::STATUSES as $k => $l)<option value="{{ $k }}" @selected($c->status === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <div><label class="label" for="t-priority">{{ __('الأولوية') }}</label><select id="t-priority" name="priority" class="input">@foreach (Conversation::PRIORITIES as $k => $l)<option value="{{ $k }}" @selected($c->priority === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <div><label class="label" for="t-assignee">{{ __('المسؤول') }}</label><select id="t-assignee" name="assigned_admin_id" class="input" data-ticket-assignee>
                    <option value="">{{ __('بلا مسؤول') }}</option>
                    @foreach ($agents->groupBy(fn ($a) => $a->department ? __($a->department->name) : __('بلا قسم')) as $dept => $list)
                        <optgroup label="{{ $dept }}">@foreach ($list as $a)<option value="{{ $a->id }}" @selected($c->assigned_admin_id === $a->id)>{{ $a->name }}@if ($a->id === auth('platform')->id()) ({{ __('أنت') }})@endif</option>@endforeach</optgroup>
                    @endforeach
                </select></div>
                <div><label class="label" for="t-due">{{ __('مهلة الرد') }}</label><input id="t-due" name="due_at" type="datetime-local" class="input" dir="ltr" value="{{ $c->due_at?->timezone($tz)->format('Y-m-d\TH:i') }}">
                    @if ($c->overdue())<p class="mt-1 text-xs font-bold" data-overdue>{{ __('تجاوزت المهلة منذ :t', ['t' => $c->due_at->locale(app()->getLocale())->diffForHumans(['parts' => 1, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE])]) }}</p>
                    @else<p class="mt-1 text-xs text-slate-500">{{ __('بتوقيت الرياض. تتغير تلقائيًا مع الأولوية ما لم تكتبها.') }}</p>@endif</div>
                <div><label class="label" for="t-category">{{ __('التصنيف') }}</label><select id="t-category" name="category" class="input">@foreach (Conversation::CATEGORIES as $k => $l)<option value="{{ $k }}" @selected($c->category === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <button class="btn btn-primary w-full justify-center">{{ __('حفظ') }}</button>
            </form>
            <div class="card space-y-2 !p-4 text-sm">
                <a href="{{ route('admin.stores.show', $c->establishment) }}" class="block font-bold hover:underline">{{ $c->establishment->name }}</a>
                @if ($c->creator)
                    <div>{{ $c->creator->name }}</div>
                    @if ($c->creator->email)<div class="text-xs text-slate-500" dir="ltr">{{ $c->creator->email }}</div>@endif
                    @if ($c->creator->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $c->creator->phone }}</div>@endif
                @endif
                <div class="border-t border-slate-100 pt-2 text-xs text-slate-500 dark:border-slate-800">{{ __('فُتحت :at', ['at' => $c->created_at->timezone($tz)->format('Y-m-d H:i')]) }}</div>
            </div>
            @if ($others->isNotEmpty())
                <div class="card !p-4 text-sm">
                    <div class="mb-2 font-semibold">{{ __('تذاكر أخرى للمنشأة') }}</div>
                    <ul class="space-y-1.5">@foreach ($others as $o)<li><a href="{{ route('admin.support.show', $o) }}" class="flex gap-2 hover:underline"><span class="min-w-0 flex-1 truncate">{{ $o->subject }}</span><span class="shrink-0 text-xs text-slate-500">{{ __(Conversation::STATUSES[$o->status]) }}</span></a></li>@endforeach</ul>
                </div>
            @endif
        </aside>
    </div>
    <script>
        addEventListener('DOMContentLoaded', () => document.getElementById('end')?.scrollIntoView({ block: 'end' }));
        // رسالة جديدة من التاجر (TAS-3767): تُحدَّث الصفحة وحدها إن لم يكن في خانة الرد نص، وإلا يظهر تنبيه
        (() => {
            let last = {{ (int) $c->messages->max('id') }}, told = false;
            setInterval(() => {
                if (document.hidden) return;
                fetch(@json(route('admin.support.poll', $c)), {headers: {Accept: 'application/json'}}).then(r => r.ok ? r.json() : null).then(d => {
                    if (!d || d.last <= last) return;
                    const typed = [...document.querySelectorAll('textarea')].some(t => t.value.trim());
                    if (!typed) return location.reload();
                    if (!told) { told = true; window.toast?.(@json(__('وصلت رسالة جديدة من التاجر. احفظ ردك ثم حدّث الصفحة.')), 'warning'); }
                }).catch(() => {});
            }, 5000);
        })();
    </script>
</x-layouts.admin>
