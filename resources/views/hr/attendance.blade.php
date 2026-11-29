@php
    use App\Models\Attendance;
    use App\Models\Employee;
    $tz = config('app.display_timezone');
    $hr = app(\App\Services\HrService::class);
    $iso = fn ($t) => "\u{2066}{$t}\u{2069}"; // تاريخ داخل نص عربي
@endphp
<x-layouts.app :title="__('الحضور والانصراف')" :subtitle="__(Employee::DAYS[$day->isoWeekday()]).' '.$iso($date).($isToday ? ' — '.__('اليوم') : '')">
    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
        <div><label class="label !text-xs">{{ __('التاريخ') }}</label><input type="date" name="date" value="{{ $date }}" max="{{ now($tz)->toDateString() }}" class="input !w-44"></div>
        <div><label class="label !text-xs">{{ __('الفرع') }}</label><select name="branch" class="input !w-48"><option value="">{{ __('كل الفروع') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(request('branch') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
        <button class="btn btn-primary">{{ __('عرض') }}</button>
        @unless ($isToday)<a href="{{ route('hr.attendance', ['branch' => request('branch')]) }}" class="btn btn-ghost">{{ __('اليوم') }}</a>@endunless
    </form>

    <div class="mb-4 grid gap-3 sm:grid-cols-3 xl:grid-cols-5">
        <x-stat :label="__('المتوقع حضورهم')" :value="$stats['expected']" />
        <x-stat :label="__('حضروا')" :value="$stats['present']" tone="good" />
        <x-stat :label="__('متأخرون')" :value="$stats['late']" :tone="$stats['late'] ? 'warn' : null" />
        <x-stat :label="$isToday ? __('لم يحضروا بعد') : __('غياب')" :value="$stats['absent']" :tone="$stats['absent'] ? 'bad' : null" />
        <x-stat :label="__('في إجازة')" :value="$stats['leave']" />
    </div>

    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th>{{ __('الموظف') }}</th><th>{{ __('الدوام') }}</th><th>{{ __('الحضور والانصراف') }}</th><th>{{ __('العمل') }}</th><th>{{ __('تأخير') }}</th><th>{{ __('إضافي') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('إجراء') }}</th></tr></thead>
            <tbody>
            @forelse ($employees as $e)
                @php
                    $row = $rows[$e->id] ?? null;
                    $leave = $leaves[$e->id] ?? null;
                    $off = $e->isOffDay($day);
                    $open = $row && $row->punches->contains(fn ($p) => ! $p->out_at);
                    $missed = $row ? $hr->missedPeriods($row, $e) : [];
                    $status = $row ? ($open ? [__('حاضر'), 'badge-good'] : [__('انصرف'), 'badge-good']) : (isset($abroad[$e->id]) ? [__('خارج المملكة'), 'badge-warn'] : ($leave ? [__('إجازة :type', ['type' => __($leave->typeLabel())]), 'badge-warn'] : ($off ? [__('راحة'), ''] : [$isToday ? __('لم يحضر') : __('غائب'), 'badge-bad'])));
                @endphp
                <tr @class(['opacity-60' => $off && ! $row])>
                    <td class="min-w-40"><a href="{{ route('hr.employees.show', $e) }}" data-peek="{{ route('hr.employees.show', $e) }}" class="font-semibold hover:underline">{{ $e->name }}</a><div class="text-xs text-slate-500">{{ $e->job_title }} · {{ $e->branch->name }}</div></td>
                    <td class="whitespace-nowrap tabular-nums text-sm text-slate-500" dir="ltr">{{ $e->shiftLabel() }}</td>
                    <td class="whitespace-nowrap tabular-nums">@include('hr._periods', ['row' => $row])@if ($row?->source === 'app') <span class="text-xs text-slate-500">{{ __('التطبيق') }}</span>@endif</td>
                    <td class="whitespace-nowrap">{{ $row?->worked_minutes ? Attendance::minutesLabel($row->worked_minutes) : '—' }}</td>
                    <td class="whitespace-nowrap">@if ($row?->late_minutes)<span class="badge badge-warn">{{ Attendance::minutesLabel($row->late_minutes) }}</span>@else — @endif</td>
                    <td class="whitespace-nowrap">{{ $row?->overtime_minutes ? Attendance::minutesLabel($row->overtime_minutes) : '—' }}</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $status[1] }}">{{ $status[0] }}</span>@foreach ($missed as $i)<span class="badge badge-bad ms-1">{{ __('لم يحضر الفترة :n', ['n' => $i + 1]) }}</span>@endforeach</td>
                    <td class="whitespace-nowrap text-end">
                        @if ($isToday && ! $leave)
                            @if (! $open && $row?->punches->count() < \App\Services\HrService::MAX_PERIODS)
                                <form method="POST" action="{{ route('hr.attendance.punch', $e) }}" class="inline">@csrf<input type="hidden" name="action" value="in"><button class="btn btn-primary !px-3 !py-1 text-sm">{{ $row ? __('حضور فترة جديدة') : __('تسجيل حضور') }}</button></form>
                            @elseif ($open)
                                <form method="POST" action="{{ route('hr.attendance.punch', $e) }}" class="inline">@csrf<input type="hidden" name="action" value="out"><button class="btn btn-ghost border border-slate-200 !px-3 !py-1 text-sm dark:border-slate-700">{{ __('تسجيل انصراف') }}</button></form>
                            @endif
                        @endif
                        <button type="button" class="ms-1 text-sm text-slate-500 hover:underline" onclick='openForm("dlg-day", {{ json_encode(Attendance::dayForm($date, $row)) }}, "{{ route('hr.attendance.save', $e) }}")'>{{ __('تعديل') }}</button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-10 text-center text-slate-500">{{ __('لا يوجد موظفون على رأس العمل في هذا الفرع.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-slate-500">{{ __('التأخير يُحسب بعد :grace دقائق سماح من بداية دوام الموظف، والإضافي من :overtime دقيقة خارج فترات الدوام (أيام الراحة كلها إضافي). ويمكن الحضور والانصراف أكثر من مرة في اليوم، ومن التطبيق أيضًا.', ['grace' => \App\Services\HrService::GRACE_MINUTES, 'overtime' => \App\Services\HrService::MIN_OVERTIME]) }}</p>

    @include('hr._day-dialog', ['action' => '#'])
</x-layouts.app>
