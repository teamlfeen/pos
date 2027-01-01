<?php

namespace App\Services;

use App\Accounting\Journal;
use App\Accounting\Ledger;
use App\Models\CashMovement;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeAdvanceRecovery;
use App\Models\EosAccrual;
use App\Models\EosRun;
use App\Models\EosSettlement;
use App\Models\FinancialAccount;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * مكافأة نهاية الخدمة (نظام العمل م84-88):
 * - ترحيل شهري: المخصص لكل موظف = المكافأة الكاملة المستحقة حتى نهاية الشهر بآخر أجر فعلي، ويُرحّل الفرق عن الرصيد السابق
 *   (فزيادة الراتب تتسوّى تلقائيًا). أول ترحيل للموظف: الخدمة قبل الشهر تنزل على الأرصدة الافتتاحية وما تحمّل مصروف الشهر.
 * - المخالصة: المكافأة حسب سبب الانتهاء + بدل رصيد الإجازات − السلف القائمة، تُصرف من حساب مالي وتقفل مخصص الموظف.
 */
class EndOfServiceService
{
    /** المتدرب ما له مكافأة */
    public const EXCLUDED_TYPES = ['trainee'];

    private function tz(): string
    {
        return config('app.display_timezone');
    }

    private function monthEnd(string $month): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $month.'-01', $this->tz())->endOfMonth()->startOfDay();
    }

    /** رصيد المخصص لكل موظف: [employee_id => رصيد] */
    public function balances(int $establishmentId, ?string $untilMonth = null): array
    {
        $accrued = EosAccrual::query()->join('eos_runs', 'eos_runs.id', '=', 'eos_accruals.eos_run_id')
            ->where('eos_runs.establishment_id', $establishmentId)->when($untilMonth, fn ($q) => $q->where('eos_runs.month', '<=', $untilMonth))
            ->groupBy('employee_id')->selectRaw('employee_id, SUM(eos_accruals.amount + eos_accruals.opening) AS s')->pluck('s', 'employee_id');
        $settled = EosSettlement::where(['establishment_id' => $establishmentId, 'status' => 'paid'])
            ->groupBy('employee_id')->selectRaw('employee_id, SUM(provision) AS s')->pluck('s', 'employee_id');
        $out = [];
        foreach ($accrued as $id => $sum) {
            $out[$id] = round((float) $sum - (float) ($settled[$id] ?? 0), 2);
        }

        return $out;
    }

    public function balance(Employee $e): float
    {
        return $this->balances($e->establishment_id)[$e->id] ?? 0.0;
    }

    /** الموظفين اللي يدخلون في ترحيل شهر */
    private function eligible(int $establishmentId, string $month): Collection
    {
        $end = $this->monthEnd($month);
        $settled = EosSettlement::where(['establishment_id' => $establishmentId, 'status' => 'paid'])->pluck('employee_id')->all();

        return Employee::where('establishment_id', $establishmentId)->whereNotIn('employment_type', self::EXCLUDED_TYPES)
            ->whereNotIn('id', $settled)->whereNotNull('hire_date')->where('hire_date', '<=', $end->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $month.'-01'))
            ->orderBy('id')->get();
    }

    /** أول شهر ما ترحّل (بعد آخر ترحيل، أو شهر أقدم تعيين) */
    public function nextMonth(int $establishmentId): ?string
    {
        $last = EosRun::where('establishment_id', $establishmentId)->max('month');
        if ($last) {
            return Carbon::createFromFormat('Y-m-d', $last.'-01')->addMonth()->format('Y-m');
        }

        return null;
    }

    /** ترحيل كل شهر ناقص من بعد آخر ترحيل حتى الشهر المختار (أول مرة: الشهر المختار فقط والسابق افتتاحي) */
    public function accrue(int $establishmentId, string $untilMonth, User $by): array
    {
        if ($untilMonth > now($this->tz())->format('Y-m')) {
            throw ValidationException::withMessages(['month' => __('لا يمكن ترحيل مخصص شهر لم يأتِ بعد.')]);
        }
        $from = $this->nextMonth($establishmentId) ?? $untilMonth;
        if ($from > $untilMonth) {
            throw ValidationException::withMessages(['month' => __('المخصص مرحّل حتى :month.', ['month' => EosRun::where('establishment_id', $establishmentId)->max('month')])]);
        }
        $created = [];
        DB::transaction(function () use ($establishmentId, $from, $untilMonth, $by, &$created) {
            $balances = $this->balances($establishmentId);
            $seen = EosAccrual::query()->join('eos_runs', 'eos_runs.id', '=', 'eos_accruals.eos_run_id')
                ->where('eos_runs.establishment_id', $establishmentId)->distinct()->pluck('employee_id')->flip()->all();
            for ($m = Carbon::createFromFormat('Y-m-d', $from.'-01', $this->tz()); $m->format('Y-m') <= $untilMonth; $m->addMonth()) {
                $key = $m->format('Y-m');
                $end = $this->monthEnd($key);
                app(Journal::class)->assertOpen($establishmentId, $end->toDateString());
                $run = EosRun::create(['establishment_id' => $establishmentId, 'month' => $key, 'user_id' => $by->id]);
                $total = $opening = 0.0;
                foreach ($this->eligible($establishmentId, $key) as $e) {
                    $eos = $e->endOfService(false, $end);
                    $prev = $balances[$e->id] ?? 0.0;
                    $open = 0.0;
                    if (! isset($seen[$e->id]) && $e->hire_date->lt($m->copy()->startOfMonth()->startOfDay())) {
                        // خدمة سابقة قبل أول ترحيل للموظف
                        $open = $e->endOfService(false, $m->copy()->startOfMonth()->subDay()->startOfDay())['full'];
                    }
                    $amount = round($eos['full'] - $prev - $open, 2);
                    if (abs($amount) < 0.005 && $open < 0.005) {
                        continue;
                    }
                    $run->lines()->create([
                        'employee_id' => $e->id, 'branch_id' => $e->branch_id, 'department_id' => $e->department_id, 'wage' => $eos['wage'],
                        'service_years' => $e->serviceDays($end) / 365, 'entitlement' => $eos['full'], 'opening' => $open, 'amount' => $amount,
                    ]);
                    $balances[$e->id] = $eos['full'];
                    $seen[$e->id] = true;
                    $total += $amount;
                    $opening += $open;
                }
                $run->update(['total' => round($total, 2), 'opening' => round($opening, 2)]);
                app(Ledger::class)->eosAccrual($run);
                $created[] = $run;
            }
        });

        return $created;
    }

    /** حذف آخر ترحيل فقط (والفترة مفتوحة وما فيه مخالصة بعده) */
    public function deleteRun(EosRun $run): void
    {
        $last = EosRun::where('establishment_id', $run->establishment_id)->max('month');
        if ($run->month !== $last) {
            throw ValidationException::withMessages(['run' => __('يمكن حذف آخر ترحيل فقط (:month).', ['month' => $last])]);
        }
        app(Journal::class)->assertOpen($run->establishment_id, $this->monthEnd($run->month)->toDateString());
        if (EosSettlement::where(['establishment_id' => $run->establishment_id, 'status' => 'paid'])->where('end_date', '>=', $run->month.'-01')->exists()) {
            throw ValidationException::withMessages(['run' => __('توجد مخالصة في هذا الشهر أو بعده؛ ألغها أولًا.')]);
        }
        DB::transaction(function () use ($run) {
            app(Ledger::class)->remove($run, 'eos_accrual');
            $run->delete();
        });
    }

    /** حساب المخالصة بدون حفظ (للمعاينة وللحفظ) */
    public function quote(Employee $e, string $endDate, string $reason, ?float $leaveDays = null, float $otherDues = 0, float $otherDeductions = 0): array
    {
        if (! isset(EosSettlement::REASONS[$reason])) {
            throw ValidationException::withMessages(['reason' => __('سبب انتهاء الخدمة غير معروف.')]);
        }
        $end = Carbon::parse($endDate, $this->tz())->startOfDay();
        if ($end->lt($e->hire_date)) {
            throw ValidationException::withMessages(['end_date' => __('تاريخ انتهاء الخدمة قبل تاريخ التعيين.')]);
        }
        $days = $e->serviceDays($end);
        $years = $days / 365;
        $eos = $e->endOfService(false, $end);
        $excluded = in_array($e->employment_type, self::EXCLUDED_TYPES, true);
        $ratio = $excluded ? 0 : EosSettlement::ratioFor($reason, $years);
        $award = round($eos['full'] * $ratio, 2);
        $leave = $e->leaveBalance($end);
        // رصيد الإجازات غير متابَع في المنشأة: أيام الإجازة المستحقة تُكتب يدويًا (0 افتراضيًا)
        $leaveDays = round(max(0, $leaveDays ?? ($leave['tracked'] ? $leave['balance'] : 0)), 1);
        $leaveAmount = round($leaveDays * $eos['wage'] / 30, 2);
        $dues = round($award + $leaveAmount + $otherDues, 2);
        $advances = EmployeeAdvance::where(['employee_id' => $e->id, 'status' => 'active'])->orderBy('issued_on')->orderBy('id')->get();
        $advanceOpen = round($advances->sum(fn ($a) => max(0, $a->remaining() - $a->scheduled())), 2);
        $advanceDeduction = round(min($advanceOpen, max(0, $dues - $otherDeductions)), 2);

        return [
            'service_days' => $days, 'years' => round($years, 2), 'wage' => $eos['wage'], 'full_award' => $eos['full'], 'ratio' => $ratio,
            'award' => $award, 'provision' => $this->balance($e), 'leave_balance' => $leave['balance'], 'leave_days' => $leaveDays, 'leave_amount' => $leaveAmount,
            'other_dues' => round($otherDues, 2), 'advance_open' => $advanceOpen, 'advance_deduction' => $advanceDeduction,
            'other_deductions' => round($otherDeductions, 2), 'net' => round($dues - $advanceDeduction - $otherDeductions, 2), 'advances' => $advances,
        ];
    }

    public function settle(Employee $e, array $d, User $by): EosSettlement
    {
        $assertNone = function () use ($e) {
            if (EosSettlement::where(['employee_id' => $e->id, 'status' => 'paid'])->exists()) {
                throw ValidationException::withMessages(['employee' => __('للموظف مخالصة مصروفة؛ ألغها أولًا إذا أردت إعادتها.')]);
            }
        };
        $assertNone();
        $endDate = Carbon::parse($d['end_date'], $this->tz())->toDateString();
        app(Journal::class)->assertOpen($e->establishment_id, $endDate);
        $q = $this->quote($e, $endDate, $d['reason'], isset($d['leave_days']) && $d['leave_days'] !== '' ? (float) $d['leave_days'] : null,
            (float) ($d['other_dues'] ?? 0), (float) ($d['other_deductions'] ?? 0));
        if ($q['net'] < -0.004) {
            throw ValidationException::withMessages(['other_deductions' => __('الاستقطاعات أكبر من المستحقات (:net).', ['net' => number_format($q['net'], 2)])]);
        }

        return DB::transaction(function () use ($e, $d, $by, $endDate, $q, $assertNone) {
            // طلبان متزامنان (نقرتان أو مديران) يتتابعان على صف الموظف، فلا تُصرف المكافأة مرتين (BUG-4279)
            Employee::whereKey($e->id)->lockForUpdate()->first();
            $assertNone();
            $account = null;
            if ($q['net'] > 0.004) {
                $account = FinancialAccount::where('establishment_id', $e->establishment_id)->where('is_active', true)->lockForUpdate()->find($d['financial_account_id'] ?? 0);
                if (! $account) {
                    throw ValidationException::withMessages(['financial_account_id' => __('اختر الحساب الذي تُصرف منه المخالصة.')]);
                }
                if ($account->type === 'cash' && $q['net'] - (float) $account->balance > 0.004) {
                    throw ValidationException::withMessages(['financial_account_id' => __('رصيد «:name» (:balance) غير كافٍ.', ['name' => $account->name, 'balance' => number_format((float) $account->balance, 2)])]);
                }
            }
            $s = EosSettlement::create([
                'establishment_id' => $e->establishment_id, 'employee_id' => $e->id, 'branch_id' => $e->branch_id, 'department_id' => $e->department_id,
                'number' => DocumentNumber::next($e->establishment_id, null, 'eos_settlement'), 'end_date' => $endDate, 'reason' => $d['reason'],
                'service_days' => $q['service_days'], 'wage' => $q['wage'], 'full_award' => $q['full_award'], 'ratio' => $q['ratio'], 'award' => $q['award'],
                'provision' => $q['provision'], 'leave_days' => $q['leave_days'], 'leave_amount' => $q['leave_amount'], 'other_dues' => $q['other_dues'],
                'advance_deduction' => $q['advance_deduction'], 'other_deductions' => $q['other_deductions'], 'net' => max(0, $q['net']),
                'financial_account_id' => $account?->id, 'status' => 'paid', 'previous_status' => $e->status, 'notes' => isset($d['notes']) ? mb_substr($d['notes'], 0, 255) : null, 'user_id' => $by->id,
            ]);
            // السلف القائمة تتسدد من المخالصة بترتيب الأقدم
            $left = $q['advance_deduction'];
            foreach ($q['advances'] as $a) {
                $part = round(min($left, max(0, $a->remaining() - $a->scheduled())), 2);
                if ($part < 0.01) {
                    continue;
                }
                EmployeeAdvanceRecovery::create(['employee_advance_id' => $a->id, 'eos_settlement_id' => $s->id, 'kind' => 'settlement', 'amount' => $part, 'recovered_on' => $endDate]);
                app(AdvanceService::class)->refreshStatus($a);
                $left = round($left - $part, 2);
            }
            if ($account) {
                $this->movement($s, $account, 'out', (float) $s->net, 'مخالصة نهائية '.$s->number.' — '.$e->name, $by);
            }
            $e->update(['status' => 'terminated', 'end_date' => $endDate]);
            app(Ledger::class)->eosSettlement($s);

            return $s;
        });
    }

    /** إلغاء المخالصة: يرجع المبلغ لنفس الحساب، وتنفك السلف، والموظف يرجع لحالته */
    public function cancel(EosSettlement $s, User $by): void
    {
        if ($s->status !== 'paid') {
            throw ValidationException::withMessages(['settlement' => __('المخالصة ملغاة.')]);
        }
        app(Journal::class)->assertOpen($s->establishment_id, $s->end_date->toDateString());
        DB::transaction(function () use ($s, $by) {
            if ((float) $s->net > 0 && ($account = FinancialAccount::withTrashed()->find($s->financial_account_id))) {
                $this->movement($s, $account, 'in', (float) $s->net, 'إلغاء المخالصة '.$s->number.' — إرجاع المبلغ', $by);
            }
            foreach (EmployeeAdvanceRecovery::where('eos_settlement_id', $s->id)->get() as $r) {
                $r->delete();
                EmployeeAdvance::whereKey($r->employee_advance_id)->where('status', 'settled')->update(['status' => 'active']);
            }
            $s->update(['status' => 'cancelled']);
            $s->employee->update(['status' => $s->previous_status ?: 'active', 'end_date' => null]);
            app(Ledger::class)->eosSettlement($s);
        });
    }

    private function movement(EosSettlement $s, FinancialAccount $account, string $direction, float $amount, string $description, User $by): CashMovement
    {
        $register = $account->type === 'cash'
            ? \App\Models\CashRegister::with('openSession')->where('cash_account_id', $account->id)->get()->first(fn ($r) => $r->openSession)
            : null;

        return CashMovement::create([
            'cash_register_id' => $register?->id, 'register_session_id' => $register?->openSession?->id,
            'establishment_id' => $s->establishment_id, 'branch_id' => $s->branch_id, 'department_id' => $s->department_id,
            'direction' => $direction, 'method' => $account->type === 'cash' ? 'cash' : 'transfer', 'amount' => $amount,
            'financial_account_id' => $account->id, 'reference' => $s->number, 'category' => 'eos',
            'source_type' => 'eos_settlement', 'source_id' => $s->id, 'description' => mb_substr($description, 0, 255), 'user_id' => $by->id,
        ]);
    }
}
