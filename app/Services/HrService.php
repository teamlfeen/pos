<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\CashMovement;
use App\Models\Employee;
use App\Models\EmployeeLeave;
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

    /** تسجيل حضور أو انصراف لحظي (من الويب أو التطبيق) */
    public function punch(Employee $employee, string $action, ?User $by, string $source = 'web', ?int $branchId = null): Attendance
    {
        if (! $employee->isActive()) {
            throw ValidationException::withMessages(['employee' => __('الموظف ليس على رأس العمل.')]);
        }

        return DB::transaction(function () use ($employee, $action, $by, $source, $branchId) {
            $now = now($this->tz());
            $row = Attendance::where(['employee_id' => $employee->id, 'date' => $now->toDateString()])->lockForUpdate()->first();
            if ($action === 'in') {
                if ($row?->check_in_at) {
                    throw ValidationException::withMessages(['attendance' => __('تم تسجيل الحضور اليوم الساعة :time.', ['time' => $row->check_in_at->timezone($this->tz())->format('H:i')])]);
                }
                $row ??= new Attendance(['establishment_id' => $employee->establishment_id, 'employee_id' => $employee->id, 'date' => $now->toDateString()]);
                $row->fill(['branch_id' => $branchId ?? $employee->branch_id, 'check_in_at' => $now, 'source' => $source, 'recorded_by' => $by?->id]);
            } else {
                if (! $row?->check_in_at) {
                    throw ValidationException::withMessages(['attendance' => __('سجّل الحضور أولًا.')]);
                }
                if ($row->check_out_at) {
                    throw ValidationException::withMessages(['attendance' => __('تم تسجيل الانصراف اليوم الساعة :time.', ['time' => $row->check_out_at->timezone($this->tz())->format('H:i')])]);
                }
                $row->check_out_at = $now;
            }
            $this->measure($row, $employee);
            $row->save();

            return $row;
        });
    }

    /** إدخال/تعديل يدوي ليوم (أوقات بصيغة HH:MM بتوقيت المنشأة) */
    public function saveDay(Employee $employee, string $date, ?string $in, ?string $out, ?string $note, User $by): ?Attendance
    {
        $row = Attendance::firstOrNew(['employee_id' => $employee->id, 'date' => $date], ['establishment_id' => $employee->establishment_id, 'branch_id' => $employee->branch_id]);
        if (! $in && ! $out) {
            $row->exists && $row->delete();

            return null;
        }
        $at = fn (?string $t) => $t ? Carbon::parse($date.' '.$t, $this->tz()) : null;
        $checkIn = $at($in);
        $checkOut = $at($out);
        if ($checkIn && $checkOut && $checkOut->lte($checkIn)) {
            $checkOut->addDay(); // انصراف بعد منتصف الليل
        }
        if (! $checkIn && $checkOut) {
            throw ValidationException::withMessages(['in' => __('اكتب وقت الحضور.')]);
        }
        $row->fill(['check_in_at' => $checkIn, 'check_out_at' => $checkOut, 'note' => $note, 'source' => 'manual', 'recorded_by' => $by->id]);
        $this->measure($row, $employee);
        $row->save();

        return $row;
    }

    /** التأخير والخروج المبكر والإضافي حسب دوام الموظف (أيام الإجازة الأسبوعية كلها إضافي) */
    public function measure(Attendance $row, Employee $employee): void
    {
        $date = Carbon::parse($row->date->toDateString(), $this->tz());
        $start = $date->copy()->setTimeFromTimeString($employee->shift_start);
        $end = $start->copy()->addMinutes($employee->shiftMinutes());
        $in = $row->check_in_at?->copy()->timezone($this->tz());
        $out = $row->check_out_at?->copy()->timezone($this->tz());
        $off = $employee->isOffDay($date);

        $late = $in && ! $off ? (int) max(0, $start->diffInMinutes($in, false)) : 0;
        $row->late_minutes = $late > self::GRACE_MINUTES ? $late : 0;
        $row->worked_minutes = $in && $out ? (int) $in->diffInMinutes($out) : 0;
        $row->early_leave_minutes = $out && ! $off ? (int) max(0, $out->diffInMinutes($end, false)) : 0;
        $extra = $off ? $row->worked_minutes : ($out ? (int) max(0, $end->diffInMinutes($out, false)) : 0);
        $row->overtime_minutes = $extra >= self::MIN_OVERTIME ? $extra : 0;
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
        if ($data['type'] === 'annual' && $days > $employee->leaveBalance()['balance']) {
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
        $exists = PayrollRun::where(['establishment_id' => $establishmentId, 'month' => $month])
            ->when($branchId, fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branchId)))->exists();
        if ($exists) {
            throw ValidationException::withMessages(['month' => __('يوجد مسير لهذا الشهر يغطي نفس الموظفين.')]);
        }
        [$start, $end] = $this->monthRange($month);
        $employees = Employee::where('establishment_id', $establishmentId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('hire_date', '<=', $end->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $start->toDateString()))
            ->where('status', '!=', 'suspended')->orderBy('code')->get();
        if ($employees->isEmpty()) {
            throw ValidationException::withMessages(['month' => __('لا يوجد موظفين لهذا الشهر.')]);
        }

        return DB::transaction(function () use ($establishmentId, $month, $branchId, $by, $employees) {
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
