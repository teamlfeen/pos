<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendancePunch;
use App\Models\CashMovement;
use App\Models\Employee;
use App\Models\EmployeeLeave;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Support\DocumentNumber;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الموارد البشرية: الحضور والانصراف (تأخير/خروج مبكر/إضافي بحسب دوام الموظف)، الإجازات،
 * ومسير الرواتب الشهري (غياب، تأخير، إضافي، تأمينات) وصرفه من حساب مالي كمصروف «رواتب».
 */
class HrService
{
    /** سماحية التأخير بالدقائق، وأقل إضافي يُحتسب */
    public const GRACE_MINUTES = 10;

    public const MIN_OVERTIME = 15;

    private function tz(): string
    {
        return config('app.display_timezone');
    }

    // ── الحضور ──

    /** أقصى عدد فترات (دخول وخروج) في اليوم */
    public const MAX_PERIODS = 6;

    /**
     * تسجيل حضور أو انصراف لحظي (من الويب أو التطبيق). يمكن الدخول والخروج أكثر من مرة في اليوم
     * (دوام مقسوم أو استراحة)، والانصراف يُغلق الفترة المفتوحة ولو بدأت أمس (دوام ليلي).
     */
    public function punch(Employee $employee, string $action, ?User $by, string $source = 'web', ?int $branchId = null): Attendance
    {
        if (! $employee->isActive()) {
            throw ValidationException::withMessages(['employee' => __('الموظف ليس على رأس العمل.')]);
        }

        return DB::transaction(function () use ($employee, $action, $by, $source, $branchId) {
            Employee::whereKey($employee->id)->lockForUpdate()->value('id'); // تسجيلان متزامنان للموظف نفسه يُنفذان بالتتابع
            $now = now($this->tz());
            $open = $this->openPunch($employee, $now);
            if ($action === 'in') {
                if ($open) {
                    throw ValidationException::withMessages(['attendance' => __('الحضور مسجل منذ الساعة :time، سجّل الانصراف أولًا.', ['time' => $open->in_at->timezone($this->tz())->format('H:i')])]);
                }
                $row = Attendance::where(['employee_id' => $employee->id, 'date' => $now->toDateString()])->lockForUpdate()->first()
                    ?? new Attendance(['establishment_id' => $employee->establishment_id, 'employee_id' => $employee->id, 'date' => $now->toDateString()]);
                if ($row->exists && $row->punches()->count() >= self::MAX_PERIODS) {
                    throw ValidationException::withMessages(['attendance' => __('وصل تسجيل اليوم إلى :max فترات، وما زاد يُعدَّل يدويًا.', ['max' => self::MAX_PERIODS])]);
                }
                $row->fill(['branch_id' => $branchId ?? $row->branch_id ?? $employee->branch_id, 'source' => $source, 'recorded_by' => $by?->id])->save();
                $row->punches()->create(['branch_id' => $branchId ?? $employee->branch_id, 'in_at' => $now, 'source' => $source, 'recorded_by' => $by?->id]);
            } else {
                if (! $open) {
                    $last = Attendance::where(['employee_id' => $employee->id, 'date' => $now->toDateString()])->value('check_out_at');
                    throw ValidationException::withMessages(['attendance' => $last
                        ? __('تم تسجيل الانصراف الساعة :time، سجّل الحضور أولًا لفترة جديدة.', ['time' => Carbon::parse($last)->timezone($this->tz())->format('H:i')])
                        : __('سجّل الحضور أولًا.')]);
                }
                $open->update(['out_at' => $now]);
                $row = $open->attendance;
            }
            $this->summarize($row->setRelation('punches', $row->punches()->get()), $employee);
            $row->save();

            return $row;
        });
    }

    /** الفترة المفتوحة (حضور بلا انصراف) لليوم أو أمس */
    public function openPunch(Employee $employee, ?Carbon $now = null): ?AttendancePunch
    {
        $now ??= now($this->tz());

        return AttendancePunch::whereNull('out_at')
            ->whereHas('attendance', fn ($q) => $q->where('employee_id', $employee->id)->whereIn('date', [$now->toDateString(), $now->copy()->subDay()->toDateString()]))
            ->with('attendance')->latest('in_at')->first();
    }

    /**
     * إدخال/تعديل يدوي ليوم: الفترات [[in, out], …] بصيغة HH:MM بتوقيت المنشأة، وتُستبدل فترات اليوم كلها.
     * الانصراف الفارغ مسموح للفترة الأخيرة فقط (حاضر الآن)، ومسح كل الفترات يحذف تسجيل اليوم.
     */
    public function saveDay(Employee $employee, string $date, array $periods, ?string $note, User $by): ?Attendance
    {
        $periods = array_values(array_filter($periods, fn ($p) => ($p['in'] ?? null) || ($p['out'] ?? null)));
        $row = Attendance::firstOrNew(['employee_id' => $employee->id, 'date' => $date], ['establishment_id' => $employee->establishment_id, 'branch_id' => $employee->branch_id]);
        if (! $periods) {
            $row->exists && $row->delete();

            return null;
        }
        if (count($periods) > self::MAX_PERIODS) {
            throw ValidationException::withMessages(['periods' => __('الحد :max فترات في اليوم.', ['max' => self::MAX_PERIODS])]);
        }

        $times = [];
        $prev = null;
        foreach ($periods as $i => $p) {
            if (! ($p['in'] ?? null)) {
                throw ValidationException::withMessages(["periods.$i.in" => __('اكتب وقت الحضور.')]);
            }
            if (! ($p['out'] ?? null) && $i < count($periods) - 1) {
                throw ValidationException::withMessages(["periods.$i.out" => __('اكتب وقت الانصراف، فبعد هذه الفترة فترة أخرى.')]);
            }
            $in = Carbon::parse(($prev ?? Carbon::parse($date, $this->tz()))->toDateString().' '.$p['in'], $this->tz());
            if ($prev && $in->lt($prev)) {
                $in->addDay(); // فترة بعد منتصف الليل، ولا تبعد أكثر من 12 ساعة عن سابقتها وإلا فالترتيب خطأ
                if ($in->diffInMinutes($prev, true) > 12 * 60) {
                    throw ValidationException::withMessages(["periods.$i.in" => __('رتّب الفترات من الأقدم إلى الأحدث بلا تداخل.')]);
                }
            }
            $out = ($p['out'] ?? null) ? Carbon::parse($in->toDateString().' '.$p['out'], $this->tz()) : null;
            if ($out && $out->lte($in)) {
                $out->addDay();
            }
            $times[] = [$in, $out];
            $prev = $out ?? $in;
        }

        return DB::transaction(function () use ($row, $times, $note, $by, $employee) {
            $row->fill(['note' => $note, 'source' => 'manual', 'recorded_by' => $by->id])->save();
            $row->punches()->delete();
            foreach ($times as [$in, $out]) {
                $row->punches()->create(['branch_id' => $row->branch_id, 'in_at' => $in, 'out_at' => $out, 'source' => 'manual', 'recorded_by' => $by->id]);
            }
            $this->summarize($row->setRelation('punches', $row->punches()->get()), $employee);
            $row->save();

            return $row;
        });
    }

    /** ملخص اليوم من فتراته: أول حضور، وآخر انصراف (فارغ ما دامت فترة مفتوحة)، ثم الحساب */
    public function summarize(Attendance $row, Employee $employee): void
    {
        $punches = $row->punches->sortBy('in_at')->values();
        $open = $punches->contains(fn ($p) => ! $p->out_at);
        $row->check_in_at = $punches->first()?->in_at;
        $row->check_out_at = $open ? null : $punches->last()?->out_at;
        $this->measure($row, $employee);
    }

    /**
     * التأخير والخروج المبكر والإضافي حسب فترات دوام الموظف وفترات حضوره (أيام الإجازة الأسبوعية كلها إضافي):
     * التأخير = ما فات من بداية كل فترة دوام (بعد السماح)، والخروج المبكر = ما بقي من الفترة بعد الخروج وما غاب فيه داخلها،
     * والإضافي = العمل خارج فترات الدوام بعد بداية أولها.
     */
    public function measure(Attendance $row, Employee $employee): void
    {
        $date = Carbon::parse($row->date->toDateString(), $this->tz());
        $off = $employee->isOffDay($date);
        $tz = $this->tz();
        $sessions = ($row->relationLoaded('punches') ? $row->punches : collect())
            ->map(fn ($p) => [$p->in_at->copy()->timezone($tz), $p->out_at?->copy()->timezone($tz)])->sortBy(fn ($s) => $s[0])->values();
        if ($sessions->isEmpty() && $row->check_in_at) { // سطر قديم بلا فترات
            $sessions = collect([[$row->check_in_at->copy()->timezone($tz), $row->check_out_at?->copy()->timezone($tz)]]);
        }
        $closed = $sessions->filter(fn ($s) => $s[1]);
        $row->worked_minutes = (int) $closed->sum(fn ($s) => $s[0]->diffInMinutes($s[1]));
        $overlap = fn (Carbon $a, Carbon $b, Carbon $c, Carbon $d) => intdiv((int) max(0, min($b->getTimestamp(), $d->getTimestamp()) - max($a->getTimestamp(), $c->getTimestamp())), 60);

        if ($off) {
            $row->late_minutes = $row->early_leave_minutes = 0;
            $row->overtime_minutes = $row->worked_minutes >= self::MIN_OVERTIME ? $row->worked_minutes : 0;

            return;
        }

        $periods = $employee->shiftPeriods($date);
        $inside = fn (Carbon $a, Carbon $b) => (int) collect($periods)->sum(fn ($p) => $overlap($a, $b, $p[0], $p[1]));
        $late = $early = 0;
        foreach ($periods as [$start, $end]) {
            // أول فترة حضور تمس فترة الدوام (المفتوحة تُعد ممتدة إلى نهايتها حتى ينصرف)
            $first = $sessions->first(fn ($s) => ($s[1] ?? $end)->gt($start) && $s[0]->lt($end));
            if (! $first) {
                continue; // فترة لم يحضرها: تظهر في شاشة الحضور، والغياب يومي
            }
            $periodLate = (int) max(0, $start->diffInMinutes($first[0], false));
            $late += $periodLate > self::GRACE_MINUTES ? $periodLate : 0;
            $covered = (int) $sessions->sum(fn ($s) => $overlap($s[0], $s[1] ?? $end, $start, $end));
            $early += max(0, (int) $start->diffInMinutes($end) - $covered - $periodLate);
        }
        $row->late_minutes = $late;
        $row->early_leave_minutes = $early;

        // الإضافي: العمل خارج فترات الدوام، بلا الحضور المبكر قبل بداية الفترة
        $extra = 0;
        foreach ($closed as [$in, $out]) {
            $next = collect($periods)->first(fn ($p) => $p[1]->gt($in));
            $from = $next && $in->lt($next[0]) && $out->gt($next[0]) ? $next[0] : $in;
            if ($periods && $from->lt($periods[0][0])) {
                $from = $periods[0][0]->copy()->min($out);
            }
            $extra += max(0, (int) $from->diffInMinutes($out) - $inside($from, $out));
        }
        $row->overtime_minutes = $extra >= self::MIN_OVERTIME ? $extra : 0;
    }

    /** فترات الدوام التي بدأت ولم يحضر منها شيئًا (للعرض: «لم يحضر الفترة الثانية») */
    public function missedPeriods(Attendance $row, Employee $employee): array
    {
        $date = Carbon::parse($row->date->toDateString(), $this->tz());
        if ($employee->isOffDay($date)) {
            return [];
        }
        $now = now($this->tz());

        return collect($employee->shiftPeriods($date))->keys()->filter(function ($i) use ($employee, $date, $row, $now) {
            [$start, $end] = $employee->shiftPeriods($date)[$i];

            return $start->lt($now) && ! $row->punches->contains(fn ($p) => ($p->out_at ?? $now)->gt($start) && $p->in_at->lt($end));
        })->values()->all();
    }

    // ── الإجازات ──

    public function requestLeave(Employee $employee, array $data, User $by): EmployeeLeave
    {
        $from = Carbon::parse($data['starts_on']);
        $to = Carbon::parse($data['ends_on']);
        if ($to->lt($from)) {
            throw ValidationException::withMessages(['ends_on' => __('تاريخ النهاية قبل البداية.')]);
        }
        $overlap = $employee->leaves()->whereIn('status', ['pending', 'approved'])
            ->where('starts_on', '<=', $to->toDateString())->where('ends_on', '>=', $from->toDateString())->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['starts_on' => __('لدى الموظف إجازة في الفترة نفسها.')]);
        }
        $days = (int) $from->diffInDays($to) + 1;
        if ($data['type'] === 'annual' && $employee->tracksLeaveBalance() && $days > $employee->leaveBalance()['balance']) {
            throw ValidationException::withMessages(['ends_on' => __('رصيد الإجازة السنوية :balance يوم فقط.', ['balance' => $employee->leaveBalance()['balance']])]);
        }
        $auto = (bool) ($data['approve'] ?? false);

        return $employee->leaves()->create([
            'establishment_id' => $employee->establishment_id, 'type' => $data['type'],
            'starts_on' => $from->toDateString(), 'ends_on' => $to->toDateString(), 'days' => $days,
            'reason' => $data['reason'] ?? null, 'requested_by' => $by->id,
            'status' => $auto ? 'approved' : 'pending', 'decided_by' => $auto ? $by->id : null, 'decided_at' => $auto ? now() : null,
        ]);
    }

    public function decideLeave(EmployeeLeave $leave, string $decision, User $by, ?string $note = null): EmployeeLeave
    {
        if ($leave->status !== 'pending' && ! ($decision === 'cancelled' && $leave->status === 'approved')) {
            throw ValidationException::withMessages(['leave' => __('تم البت في الطلب مسبقًا.')]);
        }
        $leave->update(['status' => $decision, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);

        return $leave;
    }

    // ── الرواتب ──

    public function generatePayroll(int $establishmentId, string $month, ?int $branchId, User $by): PayrollRun
    {
        // مسير كل الفروع يتعارض مع أي مسير للشهر، ومسير فرع يتعارض مع مسير الكل أو نفس الفرع
        $assertNone = function () use ($establishmentId, $month, $branchId) {
            $exists = PayrollRun::where(['establishment_id' => $establishmentId, 'month' => $month])
                ->when($branchId, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branchId)))->exists();
            if ($exists) {
                throw ValidationException::withMessages(['month' => __('يوجد مسير لهذا الشهر يغطي نفس الموظفين.')]);
            }
        };
        $assertNone();
        [$start, $end] = $this->monthRange($month);
        $employees = Employee::where('establishment_id', $establishmentId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('hire_date', '<=', $end->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $start->toDateString()))
            ->where('status', '!=', 'suspended')->orderBy('code')->get();
        if ($employees->isEmpty()) {
            throw ValidationException::withMessages(['month' => __('لا يوجد موظفين لهذا الشهر.')]);
        }

        return DB::transaction(function () use ($establishmentId, $month, $branchId, $by, $employees, $assertNone) {
            // طلبان متزامنان (نقرتان أو مديران) يتتابعان على صف المنشأة، فيرى الثاني مسير الأول ولا ينشئ مسيرًا مكررًا (BUG-4277)
            Establishment::whereKey($establishmentId)->lockForUpdate()->first();
            $assertNone();
            $run = PayrollRun::create([
                'establishment_id' => $establishmentId, 'month' => $month, 'branch_id' => $branchId, 'created_by' => $by->id,
                'number' => DocumentNumber::next($establishmentId, null, 'payroll'),
            ]);
            foreach ($employees as $e) {
                $this->saveItem($run, $this->calculate($e, $month));
            }
            $this->totals($run);

            return $run;
        });
    }

    /** حساب راتب موظف لشهر: النسبة لأيام الخدمة، الغياب بدون عذر، الإجازة بدون راتب، التأخير، الإضافي، التأمينات */
    public function calculate(Employee $e, string $month, float $additions = 0, float $otherDeductions = 0, ?int $itemId = null): array
    {
        [$start, $end] = $this->monthRange($month);
        $daysInMonth = $start->daysInMonth;
        $from = $e->hire_date->gt($start) ? Carbon::parse($e->hire_date->toDateString(), $this->tz()) : $start->copy();
        $to = $e->end_date && $e->end_date->lt($end) ? Carbon::parse($e->end_date->toDateString(), $this->tz()) : $end->copy();
        $employedDays = max(0, (int) $from->diffInDays($to) + 1);
        $factor = min(1, $employedDays / $daysInMonth);

        $attendance = Attendance::where('employee_id', $e->id)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()->keyBy(fn ($a) => $a->date->toDateString());
        $leaves = EmployeeLeave::where('employee_id', $e->id)->where('status', 'approved')
            ->where('starts_on', '<=', $to->toDateString())->where('ends_on', '>=', $from->toDateString())->get();
        // الغياب يُحسب فقط من بداية تتبّع الحضور في المنشأة ولحد اليوم
        $trackingStart = Attendance::where('establishment_id', $e->establishment_id)->min('date');
        $today = now($this->tz())->toDateString();

        $workDays = $present = $absent = $unpaid = 0;
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $d = $day->toDateString();
            $leave = $leaves->first(fn ($l) => $l->starts_on->toDateString() <= $d && $l->ends_on->toDateString() >= $d);
            if ($leave && ! $leave->isPaid()) {
                $unpaid++;
            }
            if ($e->isOffDay($day)) {
                continue;
            }
            $workDays++;
            $tracked = $trackingStart && $d >= $trackingStart && $d <= $today;
            if (isset($attendance[$d]) || (! $leave && ! $tracked && $d <= $today)) {
                $present++; // قبل بداية تتبّع الحضور: حاضر افتراضًا
            } elseif (! $leave && $tracked) {
                $absent++;
            }
        }

        $gross = $e->gross();
        $daily = $gross / 30;
        $minuteRate = $daily / $e->shiftMinutes();
        $basicMinute = (float) $e->basic_salary / 30 / $e->shiftMinutes();
        $lateMinutes = (int) $attendance->sum('late_minutes');
        $overtimeMinutes = (int) $attendance->sum('overtime_minutes');
        // نظام العمل م107: أجر الساعة الإضافية = أجر الساعة + 50% من الأساسي
        $overtime = round($overtimeMinutes * ($minuteRate + 0.5 * $basicMinute), 2);
        [$gosiEmployee, $gosiEmployer] = $e->gosi();
        $gosiEmployee = round($gosiEmployee * $factor, 2);
        $gosiEmployer = round($gosiEmployer * $factor, 2);

        $row = [
            'employee_id' => $e->id, 'branch_id' => $e->branch_id, 'department_id' => $e->department_id,
            'basic' => round((float) $e->basic_salary * $factor, 2), 'housing' => round((float) $e->housing_allowance * $factor, 2),
            'transport' => round((float) $e->transport_allowance * $factor, 2), 'other_allowance' => round((float) $e->other_allowance * $factor, 2),
            'work_days' => $workDays, 'present_days' => $present, 'absent_days' => $absent, 'unpaid_leave_days' => $unpaid,
            'late_minutes' => $lateMinutes, 'overtime_minutes' => $overtimeMinutes, 'overtime_amount' => $overtime,
            'additions' => round($additions, 2), 'other_deductions' => round($otherDeductions, 2),
            'absence_deduction' => round(($absent + $unpaid) * $daily, 2), 'late_deduction' => round($lateMinutes * $minuteRate, 2),
            'gosi_employee' => $gosiEmployee, 'gosi_employer' => $gosiEmployer,
        ];
        $row['gross'] = round($row['basic'] + $row['housing'] + $row['transport'] + $row['other_allowance'] + $overtime + $row['additions'], 2);
        $beforeAdvances = max(0, round($row['gross'] - $row['absence_deduction'] - $row['late_deduction'] - $gosiEmployee - $row['other_deductions'], 2));
        // أقساط السلف المستحقة (بحد ما يتحمله الراتب)
        [$advance, $alloc] = app(AdvanceService::class)->due($e, $month, $beforeAdvances, $itemId);
        $row['advance_deduction'] = $advance;
        $row['net'] = round($beforeAdvances - $advance, 2);
        $row['_advances'] = $alloc;

        return $row;
    }

    /** يحفظ سطر المسير وأقساط السلف المجدولة عليه */
    private function saveItem(PayrollRun $run, array $row, ?PayrollItem $item = null): PayrollItem
    {
        $alloc = $row['_advances'] ?? [];
        unset($row['_advances']);
        $item ? $item->update($row) : $item = $run->items()->create($row);
        app(AdvanceService::class)->schedule($item, $alloc, $run->month);

        return $item;
    }

    /** تعديل إضافات/استقطاعات سطر في المسودة (سلفة، مكافأة...) */
    public function adjust(PayrollItem $item, array $data): PayrollItem
    {
        $run = $item->run;
        $this->assertDraft($run);
        $calc = $this->calculate($item->employee, $run->month, (float) ($data['additions'] ?? 0), (float) ($data['other_deductions'] ?? 0), $item->id);
        $this->saveItem($run, $calc + ['additions_note' => $data['additions_note'] ?? null, 'deductions_note' => $data['deductions_note'] ?? null], $item);
        $this->totals($run);

        return $item;
    }

    /** إعادة الحساب بعد تعديل الحضور/الإجازات (يحافظ على الإضافات والاستقطاعات اليدوية) */
    public function recalculate(PayrollRun $run): void
    {
        $this->assertDraft($run);
        DB::transaction(function () use ($run) {
            foreach ($run->items()->with('employee')->get() as $item) {
                $this->saveItem($run, $this->calculate($item->employee, $run->month, (float) $item->additions, (float) $item->other_deductions, $item->id), $item);
            }
            $this->totals($run);
        });
    }

    public function approve(PayrollRun $run, User $by): void
    {
        $this->assertDraft($run);
        DB::transaction(function () use ($run, $by) {
            $run->update(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()]);
            // السلف اللي اكتمل استردادها بهذا المسير
            \App\Models\EmployeeAdvance::whereIn('id', \App\Models\EmployeeAdvanceRecovery::whereIn('payroll_item_id', $run->items()->pluck('id'))->pluck('employee_advance_id'))
                ->get()->each(fn ($a) => app(AdvanceService::class)->refreshStatus($a));
        });
    }

    /** الصرف: حركة مصروف «رواتب» لكل موظف من الحساب المختار (بفرعه وقسمه لتقارير الأقسام) */
    public function pay(PayrollRun $run, int $accountId, User $by): void
    {
        DB::transaction(function () use ($run, $accountId, $by) {
            $run = PayrollRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            if ($run->status !== 'approved') {
                throw ValidationException::withMessages(['run' => __('اعتمد المسير قبل الصرف.')]);
            }
            $account = FinancialAccount::where('establishment_id', $run->establishment_id)->lockForUpdate()->findOrFail($accountId);
            if (! $account->is_active) {
                throw ValidationException::withMessages(['financial_account_id' => __('الحساب موقوف.')]);
            }
            if ($account->type === 'cash' && (float) $run->total_net - (float) $account->balance > 0.004) {
                throw ValidationException::withMessages(['financial_account_id' => __('رصيد «:name» (:balance) لا يكفي لصافي الرواتب.', ['name' => $account->name, 'balance' => number_format((float) $account->balance, 2)])]);
            }
            foreach ($run->items()->with('employee')->where('net', '>', 0)->get() as $item) {
                CashMovement::create([
                    'establishment_id' => $run->establishment_id, 'branch_id' => $item->branch_id, 'department_id' => $item->department_id,
                    'direction' => 'out', 'method' => $account->type === 'cash' ? 'cash' : 'transfer', 'amount' => $item->net,
                    'financial_account_id' => $account->id, 'reference' => $run->number, 'category' => 'expense', 'expense_type' => 'salaries',
                    'source_type' => 'payroll_run', 'source_id' => $run->id,
                    'description' => 'راتب '.$run->monthLabel().' — '.$item->employee->name, 'user_id' => $by->id,
                ]);
            }
            $run->update(['status' => 'paid', 'financial_account_id' => $account->id, 'paid_by' => $by->id, 'paid_at' => now()]);
        });
    }

    public function totals(PayrollRun $run): void
    {
        $items = $run->items()->get();
        $run->update([
            'total_gross' => round($items->sum(fn ($i) => (float) $i->gross), 2),
            'total_deductions' => round($items->sum(fn ($i) => $i->deductions()), 2),
            'total_net' => round($items->sum(fn ($i) => (float) $i->net), 2),
            'total_employer_gosi' => round($items->sum(fn ($i) => (float) $i->gosi_employer), 2),
        ]);
    }

    private function assertDraft(PayrollRun $run): void
    {
        if ($run->status !== 'draft') {
            throw ValidationException::withMessages(['run' => __('المسير :status ولا يمكن تعديله.', ['status' => __(PayrollRun::STATUSES[$run->status])])]);
        }
    }

    /** @return array{0: CarbonInterface, 1: CarbonInterface} */
    public function monthRange(string $month): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01', $this->tz())->startOfDay();

        return [$start, $start->copy()->endOfMonth()->startOfDay()];
    }
}
