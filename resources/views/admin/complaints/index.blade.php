{{-- الشكاوى من البوابة العامة (TAS-3766): العاجل أولًا ثم الأقرب مهلة، بفلاتر الحالة والنوع والأولوية والمسؤول --}}
@php
    use App\Http\Controllers\Admin\ComplaintController as AC;
    use App\Models\Complaint;
    use App\Models\Conversation;
    $tz = config('app.display_timezone');
@endphp
<x-layouts.admin title="الشكاوى" subtitle="شكاوى العملاء والتجار والزوار من البوابة العامة: العاجل أولًا، ثم الأقرب مهلة.">
    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-stat :label="__('مفتوحة')" :value="$counts['active']" />
        <x-stat :label="__('تجاوزت المهلة')" :value="$overdue" />
        <x-stat :label="__('متوسط تقييم الحل')" :value="$rating ? number_format($rating, 1).' / 5' : '—'" />
    </div>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <nav class="flex flex-wrap gap-2 text-sm">
            @foreach (AC::TABS as $k => [$l])
                <a href="{{ route('admin.complaints.index', ['tab' => $k]) }}" @class(['rounded-full px-3 py-1', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $tab === $k, 'bg-slate-100 dark:bg-slate-800' => $tab !== $k])>{{ __($l) }} <span class="tabular-nums">{{ $counts[$k] }}</span></a>
            @endforeach
        </nav>
        <form class="flex flex-wrap gap-2" data-complaint-filters>
            <input type="hidden" name="tab" value="{{ $tab }}">
            @if ($overdue || request()->boolean('overdue'))<label class="inline-flex items-center gap-1.5 rounded-xl border border-slate-900 px-3 py-1.5 text-sm font-semibold dark:border-white"><input type="checkbox" name="overdue" value="1" @checked(request()->boolean('overdue')) onchange="this.form.submit()">{{ __('تجاوزت المهلة') }} <span class="tabular-nums">{{ $overdue }}</span></label>@endif
            <select name="type" class="input !w-auto !py-1.5 text-sm" onchange="this.form.submit()" aria-label="{{ __('النوع') }}"><option value="">{{ __('كل الأنواع') }}</option>@foreach (Complaint::TYPES as $k => [$l])<option value="{{ $k }}" @selected(request('type') === $k)>{{ __($l) }}</option>@endforeach</select>
            <select name="role" class="input !w-auto !py-1.5 text-sm" onchange="this.form.submit()" aria-label="{{ __('مقدّم الشكوى') }}"><option value="">{{ __('كل المقدّمين') }}</option>@foreach (Complaint::ROLES as $k => $l)<option value="{{ $k }}" @selected(request('role') === $k)>{{ __($l) }}</option>@endforeach</select>
            <select name="priority" class="input !w-auto !py-1.5 text-sm" onchange="this.form.submit()" aria-label="{{ __('الأولوية') }}"><option value="">{{ __('كل الأولويات') }}</option>@foreach (Conversation::PRIORITIES as $k => $l)<option value="{{ $k }}" @selected(request('priority') === $k)>{{ __($l) }}</option>@endforeach</select>
            <select name="assigned" class="input !w-auto !py-1.5 text-sm" onchange="this.form.submit()" aria-label="{{ __('المسؤول') }}">
                <option value="">{{ __('كل المسؤولين') }}</option>
                <option value="me" @selected(request('assigned') === 'me')>{{ __('المسندة إليّ') }}</option>
                <option value="none" @selected(request('assigned') === 'none')>{{ __('بلا مسؤول') }}</option>
                @foreach ($agents as $a)@if ($a->id !== auth('platform')->id())<option value="{{ $a->id }}" @selected(request('assigned') === (string) $a->id)>{{ $a->name }}</option>@endif @endforeach
            </select>
            <input name="q" value="{{ request('q') }}" class="input !w-56 !py-1.5 text-sm" placeholder="{{ __('الرقم أو الموضوع أو المتجر') }}" aria-label="{{ __('بحث') }}">
        </form>
    </div>

    <div class="card mt-4 overflow-x-auto !p-0">
        <table class="table" data-complaints>
            <thead><tr><th>{{ __('الشكوى') }}</th><th>{{ __('المتجر') }}</th><th>{{ __('النوع') }}</th><th>{{ __('الأولوية') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('المسؤول') }}</th><th>{{ __('المهلة') }}</th></tr></thead>
            <tbody>
                @forelse ($complaints as $c)
                    <tr data-complaint-row="{{ $c->reference }}">
                        <td class="max-w-md"><a href="{{ route('admin.complaints.show', $c) }}" class="flex items-center gap-2 font-semibold hover:underline"><bdi dir="ltr" class="shrink-0 font-mono text-xs">{{ $c->reference }}</bdi><span class="min-w-0 truncate">{{ $c->subject }}</span></a>
                            <div class="text-xs text-slate-500">{{ __(Complaint::ROLES[$c->role] ?? '') }} · {{ $c->name }}</div></td>
                        <td class="whitespace-nowrap text-sm">{{ $c->store?->name ?? ($c->store_text ? \Illuminate\Support\Str::limit($c->store_text, 30) : __('نظام لفين')) }}</td>
                        <td class="whitespace-nowrap text-sm">{{ $c->typeName() }}</td>
                        <td class="whitespace-nowrap"><span @class(['badge', 'border-slate-900 font-bold dark:border-white' => in_array($c->priority, ['urgent', 'high'], true)])>{{ __(Conversation::PRIORITIES[$c->priority] ?? 'عادية') }}</span></td>
                        <td class="whitespace-nowrap"><span @class(['badge', 'badge-good' => in_array($c->status, ['resolved', 'closed'], true), 'badge-warn' => $c->status === 'new'])>{{ __(Complaint::STATUSES[$c->status][0]) }}</span></td>
                        <td class="whitespace-nowrap text-sm">{{ $c->assignee?->name ?? '—' }}</td>
                        <td class="whitespace-nowrap text-sm">@if ($c->overdue())<span class="badge border-slate-900 font-bold dark:border-white" data-overdue>{{ __('تجاوزت المهلة') }}</span>@elseif ($c->isOpen() && $c->due_at)<bdi>{{ $c->due_at->timezone($tz)->format('m-d H:i') }}</bdi>@else — @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-500">{{ __('لا توجد شكاوى.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $complaints->links() }}</div>
</x-layouts.admin>
