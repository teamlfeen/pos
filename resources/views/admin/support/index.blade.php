@php
    use App\Http\Controllers\Admin\SupportController;
    use App\Models\Conversation;
    $tz = config('app.display_timezone');
    $age = fn ($d) => $d ? $d->locale(app()->getLocale())->diffForHumans(short: true) : '';
@endphp
<x-layouts.admin title="تذاكر الدعم" subtitle="تذاكر التجار إلى فريق المنصة: العاجل أولًا، ثم الأقدم انتظارًا.">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <nav class="flex flex-wrap gap-2 text-sm">
            @foreach (SupportController::TABS as $k => $l)
                <a href="{{ route('admin.support.index', ['tab' => $k]) }}" @class(['rounded-full px-3 py-1', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $tab === $k, 'bg-slate-100 dark:bg-slate-800' => $tab !== $k])>{{ __($l) }} <span class="tabular-nums">{{ $counts[$k] }}</span></a>
            @endforeach
        </nav>
        <form class="flex flex-wrap gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <select name="kind" class="input !w-auto !py-1.5 text-sm" onchange="this.form.submit()" aria-label="{{ __('النوع') }}" data-ticket-kind-filter><option value="">{{ __('التذاكر والمحادثات') }}</option>@foreach (Conversation::KINDS as $k => $l)<option value="{{ $k }}" @selected($kind === $k)>{{ __($l) }}</option>@endforeach</select>
            @if ($overdue || request()->boolean('overdue'))<label class="inline-flex items-center gap-1.5 rounded-xl border border-slate-900 px-3 py-1.5 text-sm font-semibold dark:border-white" data-ticket-overdue-filter><input type="checkbox" name="overdue" value="1" @checked(request()->boolean('overdue')) onchange="this.form.submit()">{{ __('تجاوزت المهلة') }} <span class="tabular-nums">{{ $overdue }}</span></label>@endif
            <select name="category" class="input !w-auto !py-1.5 text-sm" onchange="this.form.submit()" aria-label="{{ __('التصنيف') }}"><option value="">{{ __('كل التصنيفات') }}</option>@foreach (Conversation::CATEGORIES as $k => $l)<option value="{{ $k }}" @selected(request('category') === $k)>{{ __($l) }}</option>@endforeach</select>
            <select name="assigned" class="input !w-auto !py-1.5 text-sm" onchange="this.form.submit()" aria-label="{{ __('المسؤول') }}" data-ticket-assigned-filter>
                <option value="">{{ __('كل المسؤولين') }}</option>
                <option value="me" @selected(request('assigned') === 'me')>{{ __('المسندة إليّ') }}</option>
                <option value="none" @selected(request('assigned') === 'none')>{{ __('بلا مسؤول') }}</option>
                @foreach ($agents as $a)@if ($a->id !== auth('platform')->id())<option value="{{ $a->id }}" @selected(request('assigned') === (string) $a->id)>{{ $a->name }}</option>@endif @endforeach
            </select>
            <select name="priority" class="input !w-auto !py-1.5 text-sm" onchange="this.form.submit()" aria-label="{{ __('الأولوية') }}"><option value="">{{ __('كل الأولويات') }}</option>@foreach (Conversation::PRIORITIES as $k => $l)<option value="{{ $k }}" @selected(request('priority') === $k)>{{ __($l) }}</option>@endforeach</select>
            <input name="q" value="{{ request('q') }}" class="input !w-56 !py-1.5 text-sm" placeholder="{{ __('الموضوع أو اسم المنشأة') }}" aria-label="{{ __('بحث') }}">
        </form>
    </div>

    <div class="card mt-4 overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th>{{ __('التذكرة') }}</th><th>{{ __('المنشأة') }}</th><th>{{ __('التصنيف') }}</th><th>{{ __('الأولوية') }}</th><th>{{ __('المسؤول') }}</th><th>{{ __('آخر رسالة') }}</th></tr></thead>
            <tbody>
                @forelse ($tickets as $t)
                    <tr @class(['font-semibold' => $t->other_unread > 0])>
                        <td class="max-w-md"><a href="{{ route('admin.support.show', $t) }}" class="flex items-center gap-2 hover:underline"><span class="min-w-0 truncate">{{ $t->subject }}</span>@if ($t->isChat())<span class="badge shrink-0 font-normal">{{ __('محادثة') }}</span>@endif @if ($t->overdue())<span class="badge shrink-0 border-slate-900 font-bold dark:border-white" data-overdue>{{ __('تجاوزت المهلة') }}</span>@endif</a>
                            <div class="truncate text-xs font-normal text-slate-500">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', (string) $t->latestMessage?->body), 90) }}</div></td>
                        <td class="whitespace-nowrap font-normal">{{ $t->establishment?->name }}<div class="text-xs text-slate-500">{{ $t->creator?->name }}</div></td>
                        <td class="whitespace-nowrap font-normal">{{ __(Conversation::CATEGORIES[$t->category] ?? 'أخرى') }}</td>
                        <td class="whitespace-nowrap font-normal"><span @class(['badge', 'border-slate-900 font-bold dark:border-white' => in_array($t->priority, ['urgent', 'high'], true)])>{{ __(Conversation::PRIORITIES[$t->priority] ?? 'عادية') }}</span></td>
                        <td class="whitespace-nowrap text-sm font-normal">{{ $t->platformAssignee?->name ?? '—' }}</td>
                        <td class="whitespace-nowrap text-sm font-normal text-slate-500">{{ $t->last_sender === 'platform' ? __('ردنا') : __('التاجر') }} · <bdi>{{ $age($t->last_message_at) }}</bdi></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-slate-500">{{ $tab === 'waiting' ? __('لا توجد تذاكر بانتظار ردنا.') : __('لا توجد تذاكر.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $tickets->links() }}</div>
</x-layouts.admin>
