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
    $prev = \Carbon\Carbon::parse($month.'-01')->subMonth()->format('Y-m');
    $next = \Carbon\Carbon::parse($month.'-01')->addMonth()->format('Y-m');
@endphp
<x-layouts.app :title="$e->name" :subtitle="$e->code.' · '.($e->job_title ?? 'بدون مسمى').' · '.$e->branch->name.($e->department ? ' / '.$e->department->name : '')">
    <x-slot:actions>
        <a href="{{ route('hr.index') }}" class="btn btn-ghost">→ الموظفين</a>
        <button type="button" class="btn btn-ghost border border-slate-200 dark:border-slate-700" onclick="openForm('dlg-leave')">+ إجازة</button>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-employee", {{ json_encode($e->formValues()) }}, "{{ route('hr.employees.update', $e) }}")'>تعديل البيانات</button>
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat label="الحالة" :value="Employee::STATUSES[$e->status]" :tone="$e->isActive() ? 'good' : 'bad'" :hint="Employee::EMPLOYMENT_TYPES[$e->employment_type] ?? ''" />
        <x-stat label="الراتب الشهري" :value="$e->gross()" money :hint="'الأساسي '.number_format((float) $e->basic_salary, 2)" />
        <x-stat label="رصيد الإجازة السنوية" :value="$balance['balance'].' يوم'" :hint="'مستحق '.$balance['accrued'].' · مأخوذ '.$balance['taken'].' ('.$balance['rate'].' يوم/سنة)'" />
        <x-stat label="مدة الخدمة" :value="$years.' سنة '.$months.' شهر'" :hint="'منذ '.$ltr($e->hire_date)" />
        <a href="{{ route('hr.eos') }}" class="block"><x-stat label="مكافأة نهاية الخدمة" :value="$eos[0]['amount']" money :hint="'بالاستقالة '.number_format($eos[1]['amount'], 2).' · المخصص '.number_format($eosBalance, 2)" class="h-full hover:border-slate-400" /></a>
    </div>

    <div class="card min-w-0 !p-0" data-tabs="employee">
        <div class="tabs px-4 pt-2" role="tablist" aria-label="ملف الموظف">
            <button type="button" role="tab" class="tab" data-tab="info">البيانات والوثائق</button>
            <button type="button" role="tab" class="tab" data-tab="attendance">الحضور والراتب</button>
            <button type="button" role="tab" class="tab" data-tab="advances">السلف @if ($advances->isNotEmpty())<span class="tab-count">{{ $advances->count() }}</span>@endif</button>
            <button type="button" role="tab" class="tab" data-tab="leaves">الإجازات @if ($leaves->isNotEmpty())<span class="tab-count">{{ $leaves->count() }}</span>@endif</button>
            <button type="button" role="tab" class="tab" data-tab="slips">قسائم الرواتب @if ($slips->isNotEmpty())<span class="tab-count">{{ $slips->count() }}</span>@endif</button>
        </div>

        <section data-panel="info" role="tabpanel" class="grid gap-6 p-4 sm:p-6 xl:grid-cols-3">
            <div>
            <h2 class="mb-3 font-bold">البيانات الشخصية</h2>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                <dt class="text-slate-500">الجنسية</dt><dd>{{ $e->nationalityLabel() }}</dd>
                <dt class="text-slate-500">الجنس</dt><dd>{{ Employee::GENDERS[$e->gender] ?? '—' }}</dd>
                <dt class="text-slate-500">العمر</dt><dd>{{ $e->age() ? $e->age().' سنة' : '—' }}@if ($e->birth_date) <span class="text-xs text-slate-500" dir="ltr">({{ $e->birth_date->format('Y-m-d') }})</span>@endif</dd>
                <dt class="text-slate-500">الحالة الاجتماعية</dt><dd>{{ Employee::MARITAL[$e->marital_status] ?? '—' }}</dd>
                <dt class="text-slate-500">الجوال</dt><dd dir="ltr" class="text-end">{{ $e->phone ?? '—' }}</dd>
                <dt class="text-slate-500">البريد</dt><dd dir="ltr" class="truncate text-end">{{ $e->email ?? '—' }}</dd>
                <dt class="text-slate-500">حساب الدخول</dt><dd>{{ $e->user?->email ?? 'بدون' }}</dd>
                <dt class="text-slate-500">الدوام</dt><dd dir="ltr" class="text-end">{{ substr($e->shift_start, 0, 5) }} – {{ substr($e->shift_end, 0, 5) }}</dd>
                <dt class="text-slate-500">الإجازة الأسبوعية</dt><dd>{{ collect($e->weeklyOff())->map(fn ($d) => Employee::DAYS[$d] ?? $d)->join('، ') }}</dd>
                @if ($e->end_date)<dt class="text-slate-500">انتهاء الخدمة</dt><dd><span dir="ltr">{{ $e->end_date->format('Y-m-d') }}</span> — {{ $e->end_reason }}</dd>@endif
            </dl>
            </div>
            <div>
            <h2 class="mb-3 font-bold">الوثائق والتأمين</h2>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                <dt class="text-slate-500">{{ Employee::ID_TYPES[$e->id_type] ?? 'الهوية' }}</dt><dd dir="ltr" class="text-end">{{ $e->id_number ?? '—' }}</dd>
                @if ($e->profession_on_iqama)<dt class="text-slate-500">المهنة في الإقامة</dt><dd>{{ $e->profession_on_iqama }}</dd>@endif
                <dt class="text-slate-500">الجواز</dt><dd dir="ltr" class="text-end">{{ $e->passport_number ?? '—' }}</dd>
                <dt class="text-slate-500">التأمين الطبي</dt><dd>{{ $e->insurance_provider ?? '—' }}@if ($e->insurance_class) · فئة {{ $e->insurance_class }}@endif</dd>
                @if ($e->insurance_number)<dt class="text-slate-500">رقم البطاقة</dt><dd dir="ltr" class="text-end">{{ $e->insurance_number }}</dd>@endif
                <dt class="text-slate-500">التأمينات الاجتماعية</dt><dd>{{ $e->gosi_registered ? 'مسجّل' : 'غير مسجّل' }}@if ($e->gosi_number) · <span dir="ltr">{{ $e->gosi_number }}</span>@endif</dd>
            </dl>
            <div class="mt-4 space-y-2">
                @foreach (Employee::DOCUMENTS as $field => $label)
                    @continue(! $e->{$field})
                    @php $left = (int) now($tz)->startOfDay()->diffInDays($e->{$field}, false); @endphp
                    <div class="flex items-center justify-between text-sm"><span>{{ $field === 'id_expiry' ? (Employee::ID_TYPES[$e->id_type] ?? $label) : $label }} <span class="text-xs text-slate-500 tabular-nums" dir="ltr">{{ $e->{$field}->format('Y-m-d') }}</span></span>
                        <span @class(['badge', 'badge-bad' => $left < 0, 'badge-warn' => $left >= 0 && $left <= 60, 'badge-good' => $left > 60])>{{ $left < 0 ? 'منتهية' : ($left <= 60 ? 'بعد '.$left.' يوم' : 'سارية') }}</span></div>
                @endforeach
            </div>
            </div>
            <div>
            <h2 class="mb-3 font-bold">الراتب والتأمينات</h2>
            <dl class="space-y-1.5 text-sm">
                @foreach (['basic_salary' => 'الأساسي', 'housing_allowance' => 'بدل السكن', 'transport_allowance' => 'بدل النقل', 'other_allowance' => 'بدلات أخرى'] as $f => $l)
                    <div class="flex justify-between"><dt class="text-slate-500">{{ $l }}</dt><dd class="tabular-nums">{{ number_format((float) $e->{$f}, 2) }}</dd></div>
                @endforeach
                <div class="flex justify-between border-t border-slate-200 pt-1.5 font-bold dark:border-slate-800"><dt>الإجمالي</dt><dd class="tabular-nums">{{ number_format($e->gross(), 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">التأمينات على الموظف</dt><dd class="tabular-nums">− {{ number_format($gosiEmp, 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">التأمينات على المنشأة</dt><dd class="tabular-nums">{{ number_format($gosiEst, 2) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">تكلفة الموظف على المنشأة</dt><dd class="tabular-nums font-semibold">{{ number_format($e->gross() + $gosiEst, 2) }}</dd></div>
                @if ($e->iban)<div class="flex justify-between pt-1"><dt class="text-slate-500">{{ $e->bank_name ?? 'الآيبان' }}</dt><dd dir="ltr" class="text-xs tabular-nums">{{ $e->iban }}</dd></div>@endif
            </dl>
            </div>
        </section>

        <section data-panel="attendance" role="tabpanel" hidden class="grid gap-6 xl:grid-cols-3">
            <div class="min-w-0 overflow-x-auto xl:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-2 p-4">
                <h2 class="font-bold">الحضور والانصراف</h2>
                <div class="flex items-center gap-1">
                    <a href="?month={{ $prev }}#tab-attendance" class="btn btn-ghost !px-2" aria-label="الشهر السابق">→</a>
                    <form method="GET" action="#tab-attendance"><input type="month" name="month" value="{{ $month }}" class="input !w-40 !py-1.5" onchange="this.form.submit()"></form>
                    <a href="?month={{ $next }}#tab-attendance" class="btn btn-ghost !px-2" aria-label="الشهر التالي">←</a>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2 px-4 pb-3 text-center text-sm sm:grid-cols-5">
                <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/50"><div class="text-xs text-slate-500">أيام العمل</div><b>{{ $summary['work_days'] }}</b></div>
                <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/50"><div class="text-xs text-slate-500">حضور</div><b>{{ $summary['present_days'] }}</b></div>
                <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/50"><div class="text-xs text-slate-500">غياب</div><b @class(['text-rose-600' => $summary['absent_days']])>{{ $summary['absent_days'] }}</b></div>
                <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/50"><div class="text-xs text-slate-500">تأخير</div><b>{{ Attendance::minutesLabel($summary['late_minutes']) }}</b></div>
                <div class="rounded-xl bg-slate-50 p-2 dark:bg-slate-800/50"><div class="text-xs text-slate-500">إضافي</div><b>{{ Attendance::minutesLabel($summary['overtime_minutes']) }}</b></div>
            </div>
            <table class="table">
                <thead><tr><th>اليوم</th><th>الحضور</th><th>الانصراف</th><th>العمل</th><th>تأخير</th><th>إضافي</th><th>الحالة</th><th></th></tr></thead>
                <tbody>
                @foreach ($days as [$d, $row, $leave])
                    @php
                        $ds = $d->toDateString();
                        $off = $e->isOffDay($d);
                        $before = $ds < $e->hire_date->toDateString();
                        $status = $row ? ['حاضر', 'badge-good'] : ($leave ? [$leave->typeLabel(), 'badge-warn'] : ($off ? ['راحة', ''] : ($before || $ds > $today ? ['—', ''] : (! $trackingStart || $ds < $trackingStart ? ['غير مسجّل', ''] : ['غائب', 'badge-bad']))));
                    @endphp
                    <tr @class(['opacity-50' => $off && ! $row, 'bg-slate-50 dark:bg-slate-800/30' => $ds === $today])>
                        <td class="whitespace-nowrap tabular-nums">{{ $d->format('m-d') }} <span class="text-xs text-slate-500">{{ Employee::DAYS[$d->isoWeekday()] }}</span></td>
                        <td class="tabular-nums">{{ $row?->check_in_at?->timezone($tz)->format('H:i') ?? '—' }}</td>
                        <td class="tabular-nums">{{ $row?->check_out_at?->timezone($tz)->format('H:i') ?? '—' }}</td>
                        <td class="whitespace-nowrap">{{ $row?->worked_minutes ? Attendance::minutesLabel($row->worked_minutes) : '—' }}</td>
                        <td class="whitespace-nowrap">@if ($row?->late_minutes)<span class="badge badge-warn">{{ Attendance::minutesLabel($row->late_minutes) }}</span>@else — @endif</td>
                        <td class="whitespace-nowrap">{{ $row?->overtime_minutes ? Attendance::minutesLabel($row->overtime_minutes) : '—' }}</td>
                        <td class="whitespace-nowrap"><span class="badge {{ $status[1] }}">{{ $status[0] }}</span>@if ($row?->source === 'app') <span class="text-xs text-slate-500">· التطبيق</span>@endif</td>
                        <td>@if ($ds <= $today && ! $before)<button type="button" class="text-sm text-slate-500 hover:underline" onclick='openForm("dlg-day", {{ json_encode(['date' => $ds, 'in' => $row?->check_in_at?->timezone($tz)->format('H:i'), 'out' => $row?->check_out_at?->timezone($tz)->format('H:i'), 'note' => $row?->note]) }}, "{{ route('hr.attendance.save', $e) }}")'>تعديل</button>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
            <div class="p-4 sm:p-6 xl:border-s xl:border-slate-100 xl:dark:border-slate-800">
                <h2 class="mb-1 font-bold">راتب {{ \App\Models\PayrollRun::make(['month' => $month])->monthLabel() }} (تقديري)</h2>
                <p class="mb-3 text-xs text-slate-500">حسب الحضور المسجّل حتى اليوم</p>
                <dl class="space-y-1.5 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">الراتب والبدلات</dt><dd class="tabular-nums">{{ number_format($summary['basic'] + $summary['housing'] + $summary['transport'] + $summary['other_allowance'], 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">الإضافي</dt><dd class="tabular-nums">+ {{ number_format($summary['overtime_amount'], 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">الغياب ({{ $summary['absent_days'] + $summary['unpaid_leave_days'] }} يوم)</dt><dd class="tabular-nums">− {{ number_format($summary['absence_deduction'], 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">التأخير</dt><dd class="tabular-nums">− {{ number_format($summary['late_deduction'], 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">التأمينات</dt><dd class="tabular-nums">− {{ number_format($summary['gosi_employee'], 2) }}</dd></div>
                    @if ($summary['advance_deduction'] > 0)<div class="flex justify-between"><dt class="text-slate-500">قسط السلف</dt><dd class="tabular-nums">− {{ number_format($summary['advance_deduction'], 2) }}</dd></div>@endif
                    <div class="flex justify-between border-t border-slate-200 pt-1.5 text-base font-bold dark:border-slate-800"><dt>الصافي</dt><dd class="tabular-nums">{{ number_format($summary['net'], 2) }}</dd></div>
                </dl>
            </div>
        </section>

        <section data-panel="advances" role="tabpanel" hidden class="p-4 sm:p-6">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <p class="text-sm text-slate-500">السلف تنخصم أقساطها من الرواتب تلقائياً.</p>
                    @if ($e->isActive())<button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick="openForm('dlg-advance'); advPlan()">+ سلفة</button>@endif
                </div>
                @php $openAdv = $advances->where('status', 'active'); @endphp
                @if ($openAdv->isNotEmpty())<p class="mb-2 text-sm">الرصيد القائم <b class="tabular-nums">{{ number_format($openAdv->sum(fn ($a) => $a->remaining()), 2) }}</b></p>@endif
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($advances->take(12) as $a)
                        <div class="py-2 text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <a href="{{ route('hr.advances.voucher', $a) }}" class="font-medium hover:underline"><bdi dir="ltr">{{ $a->number }}</bdi> · {{ number_format((float) $a->amount, 2) }}</a>
                                <span class="{{ $a->statusBadge() }}">{{ \App\Models\EmployeeAdvance::STATUSES[$a->status] }}</span>
                            </div>
                            <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div class="h-full rounded-full bg-slate-900 dark:bg-white" style="width: {{ $a->progress() }}%"></div></div>
                            <div class="mt-1 flex justify-between text-xs text-slate-500"><span>{{ $a->installments }} × {{ number_format((float) $a->installment_amount, 2) }} من {{ $a->startMonthLabel() }}</span><span class="tabular-nums">الباقي {{ number_format($a->remaining(), 2) }}</span></div>
                        </div>
                    @empty
                        <p class="py-4 text-center text-sm text-slate-500">لا توجد سلف.</p>
                    @endforelse
                </div>
                @if ($advances->count() > 12)<a href="{{ route('hr.advances', ['employee' => $e->id, 'status' => 'all']) }}" class="mt-2 block text-sm text-slate-500 hover:underline">كل السلف ←</a>@endif
        </section>

        <section data-panel="leaves" role="tabpanel" hidden class="p-4 sm:p-6">
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($leaves->take(8) as $l)
                        <div class="flex items-center justify-between gap-2 py-2 text-sm">
                            <div><div class="font-medium">{{ $l->typeLabel() }} · {{ $l->days }} يوم</div><div class="text-xs tabular-nums text-slate-500">{{ $l->starts_on->format('Y-m-d') }} ← {{ $l->ends_on->format('Y-m-d') }}</div></div>
                            <span class="badge {{ $l->statusBadge() }}">{{ EmployeeLeave::STATUSES[$l->status] }}</span>
                        </div>
                    @empty
                        <p class="py-4 text-center text-sm text-slate-500">لا توجد إجازات.</p>
                    @endforelse
                </div>
        </section>

        <section data-panel="slips" role="tabpanel" hidden class="p-4 sm:p-6">
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($slips as $s)
                        <a href="{{ route('hr.payroll.slips', [$s->run, 'employee' => $e->id]) }}" target="_blank" class="flex items-center justify-between py-2 text-sm hover:opacity-80">
                            <span>{{ $s->run->monthLabel() }} <span class="badge {{ $s->run->statusBadge() }}">{{ \App\Models\PayrollRun::STATUSES[$s->run->status] }}</span></span>
                            <b class="tabular-nums">{{ number_format((float) $s->net, 2) }}</b>
                        </a>
                    @empty
                        <p class="py-4 text-center text-sm text-slate-500">لم يدخل في مسير رواتب بعد.</p>
                    @endforelse
                </div>
        </section>
    </div>

    @include('hr._form')
    @include('hr._leave', ['fixed' => $e])
    @include('hr._advance', ['employee' => $e])
    <x-form-dialog id="dlg-day" label="دوام يوم" :action="route('hr.attendance.save', $e)">
        <div class="sm:col-span-2"><label class="label">التاريخ</label><input name="date" type="date" class="input" readonly></div>
        <div><label class="label">الحضور</label><input name="in" type="time" class="input"></div>
        <div><label class="label">الانصراف</label><input name="out" type="time" class="input"></div>
        <div class="sm:col-span-2"><label class="label">ملاحظة</label><input name="note" class="input" placeholder="سبب التعديل"></div>
        <p class="sm:col-span-2 text-xs text-slate-500">امسح الوقتين واحفظ لحذف تسجيل اليوم.</p>
    </x-form-dialog>
</x-layouts.app>
