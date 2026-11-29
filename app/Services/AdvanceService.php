<?php

namespace App\Services;

use App\Models\AdvanceType;
use App\Models\CashMovement;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeAdvanceRecovery;
use App\Models\FinancialAccount;
use App\Models\PayrollItem;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * سلف الموظفين: الصرف من حساب مالي (حركة «سلفة موظف» → مدين 1140)، والاسترداد أقساطًا من مسير الرواتب
 * (يُجدول في المسودة ويُعتمد مع المسير) أو نقدًا لحساب مالي، والإلغاء قبل أي استرداد.
 */
class AdvanceService
{
    public const MAX_INSTALLMENTS = 24;

    private function tz(): string
    {
        return config('app.display_timezone');
    }

    public function issue(Employee $employee, array $data, User $by): EmployeeAdvance
    {
        if (! $employee->isActive()) {
            throw ValidationException::withMessages(['employee' => __('الموظف ليس على رأس العمل.')]);
        }
        $amount = round((float) $data['amount'], 2);
        $installments = max(1, min(self::MAX_INSTALLMENTS, (int) ($data['installments'] ?? 1)));
        $special = $by->can('advance-special');
        $today = now($this->tz())->toDateString();
        $issuedOn = Carbon::parse($data['issued_on'] ?? $today)->toDateString();
        if ($issuedOn < $today && ! $special) {
            throw ValidationException::withMessages(['issued_on' => __('الصرف بتاريخ سابق يحتاج صلاحية السلف الاستثنائية.')]);
        }
        $type = null;
        if (! empty($data['advance_type_id'])) {
            $type = AdvanceType::where('establishment_id', $employee->establishment_id)->where('is_active', true)->find($data['advance_type_id']);
            if (! $type || ($type->manager_only && ! $special)) {
                throw ValidationException::withMessages(['advance_type_id' => __('نوع السلفة غير متاح لك.')]);
            }
            if ($type->mode === 'month_end') {
                $installments = 1;
            } elseif ($installments > $type->maxInstallments() && ! $special) {
                throw ValidationException::withMessages(['installments' => __('أقصى عدد أقساط لـ«:type» هو :n.', ['type' => $type->name, 'n' => $type->maxInstallments()])]);
            }
            if ($type->max_amount && $amount - (float) $type->max_amount > 0.004 && ! $special) {
                throw ValidationException::withMessages(['amount' => __('أقصى مبلغ لـ«:type» هو :amount.', ['type' => $type->name, 'amount' => number_format((float) $type->max_amount, 2)])]);
            }
            $cap = $type->max_salary_percent ? round($employee->gross() * (float) $type->max_salary_percent / 100, 2) : null;
            if ($cap !== null && $amount - $cap > 0.004 && ! $special) {
                throw ValidationException::withMessages(['amount' => __('«:type» بحد :p% من الراتب، أي :amount لهذا الموظف.', ['type' => $type->name, 'p' => (float) $type->max_salary_percent, 'amount' => number_format($cap, 2)])]);
            }
        }
        $start = $data['start_month'] ?? substr($issuedOn, 0, 7);
        if ($start < substr($issuedOn, 0, 7)) {
            throw ValidationException::withMessages(['start_month' => __('أول قسط يكون في شهر الصرف أو بعده.')]);
        }
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('يجب أن يكون المبلغ أكبر من صفر.')]);
        }

        return DB::transaction(function () use ($employee, $data, $by, $amount, $installments, $issuedOn, $start, $type) {
            $account = $this->account($employee->establishment_id, (int) $data['financial_account_id']);
            if ($account->type === 'cash' && $amount - (float) $account->balance > 0.004) {
                throw ValidationException::withMessages(['financial_account_id' => __('رصيد «:name» (:balance) غير كافٍ.', ['name' => $account->name, 'balance' => number_format((float) $account->balance, 2)])]);
            }
            $advance = EmployeeAdvance::create([
                'establishment_id' => $employee->establishment_id, 'employee_id' => $employee->id, 'advance_type_id' => $type?->id, 'branch_id' => $employee->branch_id,
                'number' => DocumentNumber::next($employee->establishment_id, null, 'advance'),
                'issued_on' => $issuedOn, 'amount' => $amount, 'installments' => $installments,
                'installment_amount' => round($amount / $installments, 2), 'start_month' => $start,
                'financial_account_id' => $account->id, 'reason' => isset($data['reason']) ? mb_substr($data['reason'], 0, 255) : null, 'user_id' => $by->id,
            ]);
            $this->movement($advance, $account, 'out', $amount, 'صرف سلفة '.$advance->number.' — '.$employee->name, $by, $issuedOn);

            return $advance;
        });
    }

    /** سداد نقدي/تحويل من الموظف */
    public function repay(EmployeeAdvance $advance, float $amount, int $accountId, User $by, ?string $note = null): EmployeeAdvanceRecovery
    {
        return DB::transaction(function () use ($advance, $amount, $accountId, $by, $note) {
            $advance = EmployeeAdvance::whereKey($advance->id)->lockForUpdate()->firstOrFail();
            $amount = round($amount, 2);
            $open = round((float) $advance->amount - (float) $advance->recoveries()->sum('amount'), 2);
            if ($advance->status !== 'active') {
                throw ValidationException::withMessages(['amount' => __('السلفة :status.', ['status' => __(EmployeeAdvance::STATUSES[$advance->status])])]);
            }
            if ($amount <= 0 || $amount - $open > 0.004) {
                throw ValidationException::withMessages(['amount' => __('يجب أن يكون المبلغ بين 0.01 و:max (الباقي بعد الأقساط المجدولة).', ['max' => number_format($open, 2)])]);
            }
            $account = $this->account($advance->establishment_id, $accountId);
            $m = $this->movement($advance, $account, 'in', $amount, 'سداد سلفة '.$advance->number.' — '.$advance->employee->name.($note ? ' — '.$note : ''), $by);
            $r = $advance->recoveries()->create(['kind' => 'cash', 'amount' => $amount, 'cash_movement_id' => $m->id, 'recovered_on' => now($this->tz())->toDateString()]);
            $this->refreshStatus($advance);

            return $r;
        });
    }

    /** إلغاء سلفة ما انسترد منها شيء: المبلغ يرجع لنفس الحساب */
    public function cancel(EmployeeAdvance $advance, User $by): void
    {
        DB::transaction(function () use ($advance, $by) {
            $advance = EmployeeAdvance::whereKey($advance->id)->lockForUpdate()->firstOrFail();
            if ($advance->status !== 'active' || $advance->recoveries()->exists()) {
                throw ValidationException::withMessages(['advance' => __('لا يمكن إلغاء سلفة عليها أقساط أو سداد (احذف المسودة أو سجّل السداد).')]);
            }
            $account = FinancialAccount::withTrashed()->findOrFail($advance->financial_account_id);
            $this->movement($advance, $account, 'in', (float) $advance->amount, 'إلغاء سلفة '.$advance->number.' — إرجاع المبلغ', $by);
            $advance->update(['status' => 'cancelled']);
        });
    }

    /**
     * الأقساط المستحقة على الموظف لشهر (بحد أقصى ما يتحمله الراتب)، بترتيب أقدم سلفة.
     *
     * @return array{0: float, 1: array<int, float>} [الإجمالي, [advance_id => amount]]
     */
    public function due(Employee $employee, string $month, float $cap, ?int $exceptItemId = null): array
    {
        $alloc = [];
        $total = 0.0;
        $advances = EmployeeAdvance::where(['employee_id' => $employee->id, 'status' => 'active'])->where('start_month', '<=', $month)
            ->orderBy('issued_on')->orderBy('id')->get();
        foreach ($advances as $a) {
            $taken = (float) $a->recoveries()->when($exceptItemId, fn ($q) => $q->where(fn ($w) => $w->whereNull('payroll_item_id')->orWhere('payroll_item_id', '!=', $exceptItemId)))->sum('amount');
            $open = round((float) $a->amount - $taken, 2);
            // القسط، والأخير ياخذ الباقي (فروق التقريب)
            $part = round(min($open, $open - (float) $a->installment_amount < 0.05 ? $open : (float) $a->installment_amount, max(0, $cap - $total)), 2);
            if ($part >= 0.01) {
                $alloc[$a->id] = $part;
                $total = round($total + $part, 2);
            }
        }

        return [$total, $alloc];
    }

    /** يحفظ أقساط سطر المسير (يستبدل القديمة) */
    public function schedule(PayrollItem $item, array $alloc, string $month): void
    {
        $item->advanceRecoveries()->delete();
        $on = Carbon::createFromFormat('Y-m-d', $month.'-01', $this->tz())->endOfMonth()->toDateString();
        foreach ($alloc as $advanceId => $amount) {
            $item->advanceRecoveries()->create(['employee_advance_id' => $advanceId, 'kind' => 'payroll', 'amount' => $amount, 'recovered_on' => $on]);
        }
    }

    /** بعد اعتماد المسير أو السداد: السلفة اللي اكتمل استردادها تصير مسددة */
    public function refreshStatus(EmployeeAdvance $advance): void
    {
        $advance->unsetRelation('recoveries');
        if ($advance->status === 'active' && $advance->remaining() < 0.005) {
            $advance->update(['status' => 'settled']);
        }
    }

    private function account(int $establishmentId, int $id): FinancialAccount
    {
        $account = FinancialAccount::where('establishment_id', $establishmentId)->lockForUpdate()->find($id);
        if (! $account || ! $account->is_active) {
            throw ValidationException::withMessages(['financial_account_id' => __('اختر حسابًا ماليًا فعّالًا.')]);
        }

        return $account;
    }

    private function movement(EmployeeAdvance $a, FinancialAccount $account, string $direction, float $amount, string $description, User $by, ?string $date = null): CashMovement
    {
        // الصرف من درج صندوق يُربط بورديته المفتوحة (عشان يطابق الجرد آخر الوردية)
        $register = $account->type === 'cash'
            ? \App\Models\CashRegister::with('openSession')->where('cash_account_id', $account->id)->get()->first(fn ($r) => $r->openSession)
            : null;
        $m = new CashMovement([
            'cash_register_id' => $register?->id, 'register_session_id' => $register?->openSession?->id,
            'establishment_id' => $a->establishment_id, 'branch_id' => $a->branch_id, 'department_id' => $a->employee->department_id,
            'direction' => $direction, 'method' => $account->type === 'cash' ? 'cash' : 'transfer', 'amount' => $amount,
            'financial_account_id' => $account->id, 'reference' => $a->number, 'category' => 'advance',
            'source_type' => 'employee_advance', 'source_id' => $a->id, 'description' => mb_substr($description, 0, 255), 'user_id' => $by->id,
        ]);
        if ($date && $date !== now($this->tz())->toDateString()) {
            $m->created_at = Carbon::parse($date, $this->tz())->setTimeFrom(now($this->tz()));
        }
        $m->save();

        return $m;
    }
}
