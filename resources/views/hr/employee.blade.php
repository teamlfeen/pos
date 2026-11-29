@php
    use App\Models\Attendance;
    use App\Models\Employee;
    use App\Models\EmployeeLeave;
    $tz = config('app.display_timezone');
    $today = now($tz)->toDateString();
    $years = intdiv($e->serviceDays(), 365);
    $months = intdiv($e->serviceDays() % 365, 30);
    [$gosiEmp, $gosiEst] = $e->gosi();
    $ltr = fn ($d) => "\u{2066}".$d->format('Y-m-d')."\u{2069}"; // تاريخ داخل نص عربي
    $ml = fn ($l) => preg_replace_callback('/^\S+/u', fn ($m) => __($m[0]), (string) $l);
    $prev = \Carbon\Carbon::parse($month.'-01')->subMonth()->format('Y-m');
    $next = \Carbon\Carbon::parse($month.'-01')->addMonth()->format('Y-m');
@endphp
<x-layouts.app :title="$e->name" :subtitle="$e->code.' · '.($e->job_title ?? __('بدون مسمى')).' · '.$e->branch->name.($e->department ? ' / '.$e->department->name : '')">
    <x-slot:actions>
        <a href="{{ route('hr.index') }}" class="btn btn-ghost">{{ __('→ الموظفين') }}</a>
        @can('hr-leaves')<button type="button" class="btn btn-ghost border border-slate-200 dark:border-slate-700" onclick="openForm('dlg-leave')">{{ __('+ إجازة') }}</button>@endcan
        @can('hr-employees-manage')<button type="button" class="btn btn-primary" onclick='openForm("dlg-employee", {{ json_encode($e->formValues()) }}, "{{ route('hr.employees.update', $e) }}")'>{{ __('تعديل البيانات') }}</button>@endcan
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat :label="__('الحالة')" :value="__(Employee::STATUSES[$e->status])" :tone="$e->isActive() ? 'good' : 'bad'" :hint="__(Employee::EMPLOYMENT_TYPES[$e->employment_type] ?? '')" />
        @can('hr-salaries')<x-stat :label="__('الراتب الشهري')" :value="$e->gross()" money :hint="__('الأساسي :amount', ['amount' => number_format((float) $e->basic_salary, 2)])" />@endcan
        <x-stat :label="__('رصيد الإجازة السنوية')" :value="__(':count يوم', ['count' => $balance['balance']])" :hint="__('مستحق :accrued · مأخوذ :taken (:rate يوم/سنة)', ['accrued' => $balance['accrued'], 'taken' => $balance['taken'], 'rate' => $balance['rate']])" />
        <x-stat :label="__('مدة الخدمة')" :value="__(':years سنة :months شهر', ['years' => $years, 'months' => $months])" :hint="__('منذ :date', ['date' => $ltr($e->hire_date)])" />
        @can('hr-salaries')<x-stat :label="__('مكافأة نهاية الخدمة')" :value="$eos[0]['amount']" money :hint="__('بالاستقالة :resign · المخصص :provision', ['resign' => number_format($eos[1]['amount'], 2), 'provision' => number_format($eosBalance, 2)])" :href="route('hr.eos')" />@endcan
    </div>

    <div class="card min-w-0 !p-0" data-tabs="employee">
        <div class="tabs px-4 pt-2" role="tablist" aria-label="{{ __('ملف الموظف') }}">
            <button type="button" role="tab" class="tab" data-tab="info">{{ __('البيانات والوثائق') }}</button>
            <button type="button" role="tab" class="tab" data-tab="attendance">{{ __('الحضور والراتب') }}</button>
            @can('hr-advances')<button type="button" role="tab" class="tab" data-tab="advances">{{ __('السلف') }} @if ($advances->isNotEmpty())<span class="tab-count">{{ $advances->count() }}</span>@endif</button>@endcan
            <button type="button" role="tab" class="tab" data-tab="leaves">{{ __('الإجازات') }} @if ($leaves->isNotEmpty())<span class="tab-count">{{ $leaves->count() }}</span>@endif</button>
            @can('hr-payroll')<button type="button" role="tab" class="tab" data-tab="slips">{{ __('قسائم الرواتب') }} @if ($slips->isNotEmpty())<span class="tab-count">{{ $slips->count() }}</span>@endif</button>@endcan
        </div>

        <section data-panel="info" role="tabpanel" class="grid gap-6 p-4 sm:p-6 xl:grid-cols-3">
            <div>
            <h2 class="mb-3 font-bold">{{ __('البيانات الشخصية') }}</h2>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                <dt class="text-slate-500">{{ __('الجنسية') }}</dt><dd>{{ __($e->nationalityLabel()) }}</dd>
                <dt class="text-slate-500">{{ __('الجنس') }}</dt><dd>{{ __(Employee::GENDERS[$e->gender] ?? '—') }}</dd>
                <dt class="text-slate-500">{{ __('العمر') }}</dt><dd>{{ $e->age() ? __(':count سنة', ['count' => $e->age()]) : '—' }}@if ($e->birth_date) <span class="text-xs text-slate-500" dir="ltr">({{ $e->birth_date->format('Y-m-d') }})</span>@endif</dd>
                <dt class="text-slate-500">{{ __('الحالة الاجتماعية') }}</dt><dd>{{ __(Employee::MARITAL[$e->marital_status] ?? '—') }}</dd>
                <dt class="text-slate-500">{{ __('الجوال') }}</dt><dd dir="ltr" class="text-end">{{ $e->phone ?? '—' }}</dd>
                <dt class="text-slate-500">{{ __('البريد') }}</dt><dd dir="ltr" class="truncate text-end">{{ $e->email ?? '—' }}</dd>
                <dt class="text-slate-500">{{ __('حساب الدخول') }}</dt><dd class="truncate">@if ($e->user)@can('users')<a href="{{ route('users.index', ['q' => $e->user->email]) }}" class="underline decoration-dotted" dir="ltr">{{ $e->user->email }}</a>@else<span dir="ltr">{{ $e->user->email }}</span>@endcan · {{ __($e->user->roleName()) }}@unless ($e->user->is_active) · {{ __('موقوف') }}@endunless @else{{ __('بدون') }}@endif</dd>
                <dt class="text-slate-500">{{ __('الأقسام') }}</dt><dd>@forelse ($e->departments as $d)<span class="me-1 inline-block">{{ $d->name }}@if ($d->pivot->role === 'manager') <span class="badge !px-1.5 !text-[11px]">{{ __('مدير') }}</span>@endif{{ $loop->last ? '' : '،' }}</span>@empty — @endforelse</dd>
                <dt class="text-slate-500">{{ __('الدوام') }}</dt><dd dir="ltr" class="text-end">{{ substr($e->shift_start, 0, 5) }} – {{ substr($e->shift_end, 0, 5) }}</dd>
                <dt class="text-slate-500">{{ __('الإجازة الأسبوعية') }}</dt><dd>{{ collect($e->weeklyOff())->map(fn ($d) => __(Employee::DAYS[$d] ?? $d))->join(app()->getLocale() === 'en' ? ', ' : '، ') }}</dd>
                @if ($e->end_date)<dt class="text-slate-500">{{ __('انتهاء الخدمة') }}</dt><dd><span dir="ltr">{{ $e->end_date->format('Y-m-d') }}</span> — {{ $e->end_reason }}</dd>@endif
            </dl>
            </div>
            <div>
            <h2 class="mb-3 font-bold">{{ __('الوثائق والتأمين') }}</h2>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                <dt class="text-slate-500">{{ __('جهة العمل') }}</dt><dd>{{ $e->employerLabel() }}</dd>
                <dt class="text-slate-500">{{ __(Employee::ID_TYPES[$e->id_type] ?? 'الهوية') }}</dt><dd dir="ltr" class="text-end">{{ $e->id_number ?? '—' }}</dd>
                @if ($e->profession_on_iqama)<dt class="text-slate-500">{{ __('المهنة في الإقامة') }}</dt><dd>{{ $e->profession_on_iqama }}</dd>@endif
                <dt class="text-slate-500">{{ __('الجواز') }}</dt><dd dir="ltr" class="text-end">{{ $e->passport_number ?? '—' }}</dd>
                <dt class="text-slate-500">{{ __('التأمين الطبي') }}</dt><dd>{{ $e->insurance_provider ?? '—' }}@if ($e->insurance_class) · {{ __('فئة') }} {{ $e->insurance_class }}@endif</dd>
                @if ($e->insurance_number)<dt class="text-slate-500">{{ __('رقم البطاقة') }}</dt><dd dir="ltr" class="text-end">{{ $e->insurance_number }}</dd>@endif
                <dt class="text-slate-500">{{ __('التأمينات الاجتماعية') }}</dt><dd>{{ $e->gosi_registered ? __('مسجّل') : __('غير مسجّل') }}@if ($e->gosi_number) · <span dir="ltr">{{ $e->gosi_number }}</span>@endif</dd>
            </dl>
            <div class="mt-4 space-y-2">
                @foreach ($e->documents() as $d)
                    @continue(! $d['date'])
                    <div class="flex items-center justify-between gap-2 text-sm"><span>{{ $d['label'] }} <span class="text-xs text-slate-500 tabular-nums" dir="ltr">{{ $d['date']->format('Y-m-d') }}</span></span>
                        <span @class(['badge shrink-0', 'badge-'.$d['tone'] => $d['tone']])>{{ $d['status'] }}</span></div>
                @endforeach
            </div>
            </div>
            @can('hr-salaries')
            <div>
            <h2 class="mb-3 font-bold">{{ __('الراتب والتأمينات') }}</h2>
            <dl class="space-y-1.5 text-sm">
                @foreach (['basic_salary' => 'الأساسي', 'housing_allowance' => 'بدل السكن', 'transport_allowance' => 'بدل النقل', 'other_allowance' => 'بدلات أخرى'] as $f => $l)
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __($l) }}</dt><dd class="tabular-nums">{{ number_format((float) $e->{$f}, 2) }}</dd></div>
                @endforeach
                <div class="flex justify-between border-t border-slate-200 pt-1.5 font-bold dark:border-slate-800"><dt>{{ __('الإجمالي') }}</dt><dd class="tabular-nums">{{ number_format($e->gross(), 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">{{ __('التأمينات على الموظف') }}</dt><dd class="tabular-nums">− {{ number_format($gosiEmp, 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">{{ __('التأمينات على المنشأة') }}</dt><dd class="tabular-nums">{{ number_format($gosiEst, 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">{{ __('تكلفة الموظف على المنشأة') }}</dt><dd class="tabular-nums font-semibold">{{ number_format($e->gross() + $gosiEst, 2) }}</dd></div>
                @if ($e->iban)<div class="flex justify-between pt-1"><dt class="text-slate-500">{{ $e->bank_name ?? __('الآيبان') }}</dt><dd dir="ltr" class="text-xs tabular-nums">{{ $e->iban }}</dd></div>@endif
            </dl>
            </div>
            @endcan
        </section>

        <section data-panel="attendance" role="tabpanel" hidden class="grid gap-6 xl:grid-cols-3">
            <div class="min-w-0 overflow-x-auto xl:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-2 p-4">
                <h2 class="font-bold">{{ __('الحضور والانصراف') }}</h2>
                <div class="flex items-center gap-1">
                    <a href="?month={{ $prev }}#tab-attendance" class="btn btn-ghost !px-2" aria-label="{{ __('الشهر السابق') }}">→</a>
                    <form method="GET" action="#tab-attendance"><input type="month" name="month" value="{{ $month }}" class="input !w-40 !py-1.5" onchange="this.form.submit()"></form>
                    <a href="?month={{ $next }}#tab-attendance" class="btn btn-ghost !px-2" aria-label="{{ __('الشهر التالي') }}">←</a>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2 px-4 pb-3 text-center text-sm sm:grid-cols-5">
                <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('أيام العمل') }}</div><b>{{ $summary['work_days'] }}</b></div>
                <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('حضور') }}</div><b>{{ $summary['present_days'] }}</b></div>
                <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('غياب') }}</div><b @class(['text-rose-600' => $summary['absent_days']])>{{ $summary['absent_days'] }}</b></div>
                <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('تأخير') }}</div><b>{{ Attendance::minutesLabel($summary['late_minutes']) }}</b></div>
                <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('إضافي') }}</div><b>{{ Attendance::minutesLabel($summary['overtime_minutes']) }}</b></div>
            </div>
            <table class="table">
                <thead><tr><th>{{ __('اليوم') }}</th><th>{{ __('الحضور') }}</th><th>{{ __('الانصراف') }}</th><th>{{ __('العمل') }}</th><th>{{ __('تأخير') }}</th><th>{{ __('إضافي') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                @foreach ($days as [$d, $row, $leave])
                    @php
                        $ds = $d->toDateString();
                        $off = $e->isOffDay($d);
                        $before = $ds < $e->hire_date->toDateString();
                        $status = $row ? [__('حاضر'), 'badge-good'] : ($leave ? [__($leave->typeLabel()), 'badge-warn'] : ($off ? [__('راحة'), ''] : ($before || $ds > $today ? ['—', ''] : (! $trackingStart || $ds < $trackingStart ? [__('غير مسجّل'), ''] : [__('غائب'), 'badge-bad']))));
                    @endphp
                    <tr @class(['opacity-50' => $off && ! $row, 'bg-slate-50 dark:bg-slate-800/30' => $ds === $today])>
                        <td class="whitespace-nowrap tabular-nums">{{ $d->format('m-d') }} <span class="text-xs text-slate-500">{{ __(Employee::DAYS[$d->isoWeekday()]) }}</span></td>
                        <td class="tabular-nums">{{ $row?->check_in_at?->timezone($tz)->format('H:i') ?? '—' }}</td>
                        <td class="tabular-nums">{{ $row?->check_out_at?->timezone($tz)->format('H:i') ?? '—' }}</td>
                        <td class="whitespace-nowrap">{{ $row?->worked_minutes ? Attendance::minutesLabel($row->worked_minutes) : '—' }}</td>
                        <td class="whitespace-nowrap">@if ($row?->late_minutes)<span class="badge badge-warn">{{ Attendance::minutesLabel($row->late_minutes) }}</span>@else — @endif</td>
                        <td class="whitespace-nowrap">{{ $row?->overtime_minutes ? Attendance::minutesLabel($row->overtime_minutes) : '—' }}</td>
                        <td class="whitespace-nowrap"><span class="badge {{ $status[1] }}">{{ $status[0] }}</span>@if ($row?->source === 'app') <span class="text-xs text-slate-500">· {{ __('التطبيق') }}</span>@endif</td>
                        <td>@if ($ds <= $today && ! $before)<button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openForm("dlg-day", {{ json_encode(['date' => $ds, 'in' => $row?->check_in_at?->timezone($tz)->format('H:i'), 'out' => $row?->check_out_at?->timezone($tz)->format('H:i'), 'note' => $row?->note]) }}, "{{ route('hr.attendance.save', $e) }}")'><x-icon name="edit" class="size-4" /></button>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
            <div class="p-4 sm:p-6 xl:border-s xl:border-slate-100 xl:dark:border-slate-800">
                <h2 class="mb-1 font-bold">{{ __('راتب :month (تقديري)', ['month' => $ml(\App\Models\PayrollRun::make(['month' => $month])->monthLabel())]) }}</h2>
                <p class="mb-3 text-xs text-slate-500">{{ __('حسب الحضور المسجّل حتى اليوم') }}</p>
                <dl class="space-y-1.5 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('الراتب والبدلات') }}</dt><dd class="tabular-nums">{{ number_format($summary['basic'] + $summary['housing'] + $summary['transport'] + $summary['other_allowance'], 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('الإضافي') }}</dt><dd class="tabular-nums">+ {{ number_format($summary['overtime_amount'], 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('الغياب (:count يوم)', ['count' => $summary['absent_days'] + $summary['unpaid_leave_days']]) }}</dt><dd class="tabular-nums">− {{ number_format($summary['absence_deduction'], 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('التأخير') }}</dt><dd class="tabular-nums">− {{ number_format($summary['late_deduction'], 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __('التأمينات') }}</dt><dd class="tabular-nums">− {{ number_format($summary['gosi_employee'], 2) }}</dd></div>
                    @if ($summary['advance_deduction'] > 0)<div class="flex justify-between"><dt class="text-slate-500">{{ __('قسط السلف') }}</dt><dd class="tabular-nums">− {{ number_format($summary['advance_deduction'], 2) }}</dd></div>@endif
                    <div class="flex justify-between border-t border-slate-200 pt-1.5 text-base font-bold dark:border-slate-800"><dt>{{ __('الصافي') }}</dt><dd class="tabular-nums">{{ number_format($summary['net'], 2) }}</dd></div>
                </dl>
            </div>
        </section>

        <section data-panel="advances" role="tabpanel" hidden class="p-4 sm:p-6">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <p class="text-sm text-slate-500">{{ __('تُخصم أقساط السلف من الرواتب تلقائيًا.') }}</p>
                    @if ($e->isActive())<button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick="openForm('dlg-advance'); advPlan()">{{ __('+ سلفة') }}</button>@endif
                </div>
                @php $openAdv = $advances->where('status', 'active'); @endphp
                @if ($openAdv->isNotEmpty())<p class="mb-2 text-sm">{{ __('الرصيد القائم') }} <b class="tabular-nums">{{ number_format($openAdv->sum(fn ($a) => $a->remaining()), 2) }}</b></p>@endif
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($advances->take(12) as $a)
                        <div class="py-2 text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <a href="{{ route('hr.advances.voucher', $a) }}" class="font-medium hover:underline"><bdi dir="ltr">{{ $a->number }}</bdi> · {{ number_format((float) $a->amount, 2) }}</a>
                                <span class="{{ $a->statusBadge() }}">{{ __(\App\Models\EmployeeAdvance::STATUSES[$a->status]) }}</span>
                            </div>
                            <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div class="h-full rounded-full bg-slate-900 dark:bg-white" style="width: {{ $a->progress() }}%"></div></div>
                            <div class="mt-1 flex justify-between text-xs text-slate-500"><span>{{ $a->installments }} × {{ number_format((float) $a->installment_amount, 2) }} {{ __('من') }} {{ $a->startMonthLabel() }}</span><span class="tabular-nums">{{ __('الباقي') }} {{ number_format($a->remaining(), 2) }}</span></div>
                        </div>
                    @empty
                        <p class="py-4 text-center text-sm text-slate-500">{{ __('لا توجد سلف.') }}</p>
                    @endforelse
                </div>
                @if ($advances->count() > 12)<a href="{{ route('hr.advances', ['employee' => $e->id, 'status' => 'all']) }}" class="mt-2 block text-sm text-slate-500 hover:underline">{{ __('كل السلف ←') }}</a>@endif
        </section>

        <section data-panel="leaves" role="tabpanel" hidden class="p-4 sm:p-6">
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($leaves->take(8) as $l)
                        <div class="flex items-center justify-between gap-2 py-2 text-sm">
                            <div><div class="font-medium">{{ __($l->typeLabel()) }} · {{ $l->days }} {{ __('يوم') }}</div><div class="text-xs tabular-nums text-slate-500">{{ $l->starts_on->format('Y-m-d') }} ← {{ $l->ends_on->format('Y-m-d') }}</div></div>
                            <span class="badge {{ $l->statusBadge() }}">{{ __(EmployeeLeave::STATUSES[$l->status]) }}</span>
                        </div>
                    @empty
                        <p class="py-4 text-center text-sm text-slate-500">{{ __('لا توجد إجازات.') }}</p>
                    @endforelse
                </div>
        </section>

        <section data-panel="slips" role="tabpanel" hidden class="p-4 sm:p-6">
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($slips as $s)
                        <a href="{{ route('hr.payroll.slips', [$s->run, 'employee' => $e->id]) }}" target="_blank" class="flex items-center justify-between py-2 text-sm hover:opacity-80">
                            <span>{{ $ml($s->run->monthLabel()) }} <span class="badge {{ $s->run->statusBadge() }}">{{ __(\App\Models\PayrollRun::STATUSES[$s->run->status]) }}</span></span>
                            <b class="tabular-nums">{{ number_format((float) $s->net, 2) }}</b>
                        </a>
                    @empty
                        <p class="py-4 text-center text-sm text-slate-500">{{ __('لم يدخل في مسير رواتب بعد.') }}</p>
                    @endforelse
                </div>
        </section>
    </div>

    @include('hr._form')
    @include('hr._leave', ['fixed' => $e])
    @include('hr._advance', ['employee' => $e])
    <x-form-dialog id="dlg-day" :label="__('دوام يوم')" :action="route('hr.attendance.save', $e)">
        <div class="sm:col-span-2"><label class="label">{{ __('التاريخ') }}</label><input name="date" type="date" class="input" readonly></div>
        <div><label class="label">{{ __('الحضور') }}</label><input name="in" type="time" class="input"></div>
        <div><label class="label">{{ __('الانصراف') }}</label><input name="out" type="time" class="input"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('ملاحظة') }}</label><input name="note" class="input" placeholder="{{ __('سبب التعديل') }}"></div>
        <p class="sm:col-span-2 text-xs text-slate-500">{{ __('امسح الوقتين واحفظ لحذف تسجيل اليوم.') }}</p>
    </x-form-dialog>
</x-layouts.app>
