<?php

namespace App\Services;

use App\Accounting\Statements;
use App\Models\Branch;
use App\Models\BranchLease;
use App\Models\BranchLeasePayment;
use App\Models\BranchUtility;
use App\Models\BranchUtilityBill;
use App\Models\CashRegister;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * تكاليف الفرع (TAS-2865): عقد الإيجار وجدول دفعاته (كل دفعة مصروف مقدم يُطفأ شهريًا على الفرع)،
 * وفواتير الخدمات (مصروف على الفرع)، وتقرير ربح كل فرع وخسارته ونقطة التعادل.
 */
class BranchCosts
{
    public function __construct(private readonly PrepaymentService $prepaids, private readonly PaymentRecorder $payments) {}

    private function tz(): string
    {
        return config('app.display_timezone');
    }

    // ───────────────────────── عقد الإيجار ─────────────────────────

    public function saveLease(Branch $branch, array $d, ?BranchLease $lease = null, ?UploadedFile $file = null): BranchLease
    {
        return DB::transaction(function () use ($branch, $d, $lease, $file) {
            $lease ??= new BranchLease(['establishment_id' => $branch->establishment_id, 'branch_id' => $branch->id]);
            $lease->fill(collect($d)->only(['party_id', 'landlord_name', 'landlord_id_number', 'landlord_phone', 'landlord_iban', 'contract_number', 'ejar_number',
                'annual_rent', 'frequency', 'starts_on', 'ends_on', 'auto_renew', 'notice_days', 'security_deposit', 'annual_increase', 'notes', 'status'])->all());
            $lease->status ??= 'active';
            // عقد ساري واحد للفرع في أي فترة: المتداخل يُستحق ويُطفأ مرتين (TAS-2865)
            if ($lease->status === 'active') {
                $clash = BranchLease::where('branch_id', $branch->id)->where('status', 'active')->when($lease->exists, fn ($q) => $q->whereKeyNot($lease->id))
                    ->whereDate('starts_on', '<=', $lease->ends_on)->whereDate('ends_on', '>=', $lease->starts_on)->lockForUpdate()->first();
                if ($clash) {
                    throw ValidationException::withMessages(['starts_on' => __('للفرع عقد ساري في هذه الفترة (:from – :to) — أنهِ العقد السابق أولًا أو اجعل البداية بعد نهايته.', [
                        'from' => $clash->starts_on->toDateString(), 'to' => $clash->ends_on->toDateString()])]);
                }
            }
            if ($file) {
                $old = $lease->file_path;
                $lease->file_path = $file->store('branch-leases/'.$branch->establishment_id, 'local');
                $lease->file_name = mb_substr($file->getClientOriginalName(), 0, 255);
                $old && Storage::disk('local')->delete($old);
            }
            $lease->save();
            $this->syncSchedule($lease);
            if ($lease->status === 'active' && $branch->ownership !== 'rented') {
                $branch->update(['ownership' => 'rented']);
            }

            return $lease;
        });
    }

    /** جدول الدفعات المتوقع من العقد: الدفعة في أول فترتها، والزيادة السنوية تُضاف كل سنة عقدية */
    public function plan(BranchLease $l): array
    {
        $step = $l->periodMonths();
        $start = $l->starts_on->copy();
        $out = [];
        for ($seq = 1; $start->lte($l->ends_on) && $seq <= 600; $seq++) {
            $end = $start->copy()->addMonthsNoOverflow($step)->subDay();
            $end = $end->gt($l->ends_on) ? $l->ends_on->copy() : $end;
            $months = min($step, round($start->diffInMonths($end->copy()->addDay()), 4));
            $year = intdiv((int) round($l->starts_on->diffInMonths($start)), 12);
            $rate = (1 + (float) $l->annual_increase / 100) ** $year;
            $out[] = ['seq' => $seq, 'period_start' => $start->toDateString(), 'period_end' => $end->toDateString(), 'due_on' => $start->toDateString(),
                'amount' => round((float) $l->annual_rent / 12 * $months * $rate, 2)];
            $start = $start->copy()->addMonthsNoOverflow($step);
        }

        return $out;
    }

    /** يعيد بناء الدفعات غير المدفوعة من العقد، والمدفوعة تبقى كما هي. العقد المنتهي يحذف ما بعد اليوم */
    public function syncSchedule(BranchLease $l): void
    {
        $existing = $l->payments()->get()->keyBy('seq');
        $plan = collect($this->plan($l))->keyBy('seq');
        $today = now($this->tz())->toDateString();
        foreach ($plan as $seq => $row) {
            $p = $existing[$seq] ?? null;
            if ($p?->status === 'paid') {
                continue;
            }
            if ($l->status === 'ended' && $row['period_start'] > $today) {
                $p?->delete();

                continue;
            }
            $p ? $p->update($row) : $l->payments()->create($row + ['status' => 'due']);
        }
        $existing->filter(fn ($p, $seq) => ! isset($plan[$seq]) && $p->status !== 'paid')->each->delete();
    }

    /** دفع دفعة إيجار: مصروف مقدم بأشهر فترتها على فرع العقد (يُطفأ ما حلّ من أشهرها فورًا) */
    public function payLease(BranchLeasePayment $payment, CashRegister $register, array $pay, User $user): BranchLeasePayment
    {
        return DB::transaction(function () use ($payment, $register, $pay, $user) {
            $payment = BranchLeasePayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status === 'paid') {
                throw ValidationException::withMessages(['payment' => __('هذه الدفعة مدفوعة من قبل.')]);
            }
            $l = $payment->lease()->with('branch')->first();
            $prepaid = $this->prepaids->createPrepaid($register, $pay + [
                'expense_type' => 'rent', 'amount' => (float) $payment->amount, 'months' => $payment->months(),
                'start_month' => $payment->period_start->format('Y-m'), 'branch_id' => $l->branch_id, 'party_id' => $l->party_id,
                'description' => mb_substr(__('إيجار :branch — الدفعة :seq (:from إلى :to)', ['branch' => $l->branch->name, 'seq' => $payment->seq,
                    'from' => $payment->period_start->toDateString(), 'to' => $payment->period_end->toDateString()]).($l->contract_number ? ' · '.__('عقد :no', ['no' => $l->contract_number]) : ''), 0, 255),
            ], $user);
            $payment->update(['status' => 'paid', 'paid_on' => now($this->tz())->toDateString(), 'prepaid_expense_id' => $prepaid->id]);

            return $payment;
        });
    }

    // ───────────────────────── الخدمات ─────────────────────────

    /** فاتورة شهر لخدمة: حركة صرف (مصروف كهرباء وماء) على فرع الخدمة حتى لو دُفعت من صندوق فرع آخر */
    public function payBill(BranchUtility $u, CashRegister $register, array $d, User $user): BranchUtilityBill
    {
        return DB::transaction(function () use ($u, $register, $d, $user) {
            if ($u->bills()->where('period', $d['period'])->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['period' => __('فاتورة هذا الشهر مسجّلة من قبل.')]);
            }
            $u->loadMissing('branch');
            $bill = $u->bills()->create(['period' => $d['period'], 'amount' => round((float) $d['amount'], 2), 'bill_number' => $d['bill_number'] ?? null,
                'paid_on' => now($this->tz())->toDateString(), 'user_id' => $user->id]);
            $m = $this->payments->record($register, 'out', $d, 'expense', $user, $bill, null,
                mb_substr(__('فاتورة :type — :branch (:period)', ['type' => $u->typeLabel(), 'branch' => $u->branch->name, 'period' => $d['period']]).($u->account_number ? ' · '.$u->account_number : ''), 0, 255));
            $m->forceFill(['expense_type' => 'utilities'] + ($u->branch_id !== $register->branch_id ? ['branch_id' => $u->branch_id, 'department_id' => null] : []))->save();
            $bill->update(['cash_movement_id' => $m->id]);

            return $bill;
        });
    }

    // ───────────────────────── التنبيهات ─────────────────────────

    /** دفعات إيجار متأخرة أو تستحق خلال 15 يومًا، وعقود تقترب نهايتها (مدة الإشعار + 30 يومًا)، وخدمات لم تُسجَّل فاتورة شهرها السابق */
    public function alerts(int $establishmentId): array
    {
        $today = now($this->tz())->startOfDay();
        $due = BranchLeasePayment::where('status', 'due')->where('due_on', '<=', $today->copy()->addDays(15)->toDateString())
            ->whereHas('lease', fn ($q) => $q->where('establishment_id', $establishmentId)->where('status', 'active'))->get(['id', 'due_on']);
        $ending = BranchLease::where('establishment_id', $establishmentId)->where('status', 'active')->get()
            ->filter(fn ($l) => $l->daysLeft() <= $l->notice_days + 30);
        $period = BranchUtility::expectedPeriod();
        $bills = BranchUtility::where('establishment_id', $establishmentId)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('due_day')->orWhere('due_day', '<=', $today->day))
            ->whereDoesntHave('bills', fn ($q) => $q->where('period', $period))->count();

        return [
            'late' => $due->filter(fn ($p) => $p->due_on->lt($today))->count(),
            'soon' => $due->filter(fn ($p) => $p->due_on->gte($today))->count(),
            'ending' => $ending->count(),
            'bills' => $bills,
            'period' => $period,
        ];
    }

    // ───────────────────────── ربح الفرع وخسارته ─────────────────────────

    /**
     * قائمة دخل لكل فرع: المبيعات − التكلفة − الإيجار − الخدمات − الرواتب − الإهلاك − مصروفات أخرى ± البنكية والإيرادات الأخرى.
     * allocate: توزيع مصروفات المنشأة غير الموزعة على الفروع بنسبة صافي مبيعاتها. نقطة التعادل = التكاليف الثابتة ÷ نسبة مجمل الربح.
     */
    public function profit(int $establishmentId, string $from, string $to, array $names, bool $allocate = false): array
    {
        $base = (new Statements($establishmentId))->profitBy('branch_id', $from, $to, $names);
        $keys = array_map('strval', array_keys($names));
        ['sales' => $sales, 'cost' => $cost, 'bank' => $bank, 'other' => $other] = $base['parts'];
        $groups = ['rent' => ['expense_rent'], 'utilities' => ['expense_utilities'], 'salaries' => ['expense_salaries', 'expense_gosi', 'eos_expense'], 'depreciation' => ['depreciation']];
        $bucket = ['rent' => [], 'utilities' => [], 'salaries' => [], 'depreciation' => [], 'other_opex' => []];
        foreach ($base['opexAccounts'] as $r) {
            $g = collect($groups)->search(fn ($ks) => in_array($r['account']->system_key, $ks, true)) ?: 'other_opex';
            foreach ($r['values'] as $k => $v) {
                $bucket[$g][$k] = round(($bucket[$g][$k] ?? 0) + $v, 2);
            }
        }
        // غير الموزّع (المنشأة بلا فرع): يُعرض عمودًا، أو يُوزَّع على الفروع بنسبة المبيعات
        $cols = array_merge($keys, ['none']);
        $line = fn (array $src) => array_combine($cols, array_map(fn ($k) => round((float) ($src[$k] ?? 0), 2), $cols));
        $rows = ['sales' => $line($sales), 'cost' => $line($cost)];
        foreach ($bucket as $g => $vals) {
            $rows[$g] = $line($vals);
        }
        $rows['bank'] = $line($bank);
        $rows['other_income'] = $line($other);
        $shareBase = array_sum(array_map(fn ($k) => max(0, $rows['sales'][$k]), $keys));
        if ($allocate && $shareBase > 0) {
            foreach (['cost', 'rent', 'utilities', 'salaries', 'depreciation', 'other_opex', 'bank', 'other_income'] as $g) {
                $pool = $rows[$g]['none'];
                if (abs($pool) < 0.005) {
                    continue;
                }
                $left = $pool;
                $last = null;
                foreach ($keys as $k) {
                    if ($rows['sales'][$k] <= 0) {
                        continue;
                    }
                    $part = round($pool * $rows['sales'][$k] / $shareBase, 2);
                    $rows[$g][$k] = round($rows[$g][$k] + $part, 2);
                    $left = round($left - $part, 2);
                    $last = $k;
                }
                if ($last !== null) {
                    $rows[$g][$last] = round($rows[$g][$last] + $left, 2); // فرق التقريب على آخر فرع
                }
                $rows[$g]['none'] = 0.0;
            }
        }

        $out = [];
        foreach ($cols as $k) {
            $v = fn ($g) => $rows[$g][$k];
            $gross = round($v('sales') - $v('cost'), 2);
            $fixed = round($v('rent') + $v('utilities') + $v('salaries') + $v('depreciation'), 2);
            $net = round($gross - $fixed - $v('other_opex') - $v('bank') + $v('other_income'), 2);
            $ratio = $v('sales') > 0 ? $gross / $v('sales') : null;
            $out[$k] = [
                'sales' => $v('sales'), 'cost' => $v('cost'), 'gross' => $gross, 'rent' => $v('rent'), 'utilities' => $v('utilities'),
                'salaries' => $v('salaries'), 'depreciation' => $v('depreciation'), 'other_opex' => $v('other_opex'), 'bank' => $v('bank'),
                'other_income' => $v('other_income'), 'fixed' => $fixed, 'net' => $net,
                'margin' => $v('sales') != 0 ? round($net / $v('sales') * 100, 1) : null,
                'gross_margin' => $ratio !== null ? round($ratio * 100, 1) : null,
                // مبيعات التعادل للفترة: التكاليف الثابتة + المصروفات الأخرى ÷ نسبة مجمل الربح
                'break_even' => $ratio && $ratio > 0 ? round(($fixed + $v('other_opex') + $v('bank') - $v('other_income')) / $ratio, 2) : null,
            ];
        }
        $hasNone = collect($out['none'])->except(['margin', 'gross_margin', 'break_even'])->contains(fn ($x) => abs((float) $x) >= 0.005);
        if (! $hasNone) {
            unset($out['none']);
        }
        $total = [];
        foreach (['sales', 'cost', 'gross', 'rent', 'utilities', 'salaries', 'depreciation', 'other_opex', 'bank', 'other_income', 'fixed', 'net'] as $f) {
            $total[$f] = round(array_sum(array_column($out, $f)), 2);
        }
        $total['margin'] = $total['sales'] != 0 ? round($total['net'] / $total['sales'] * 100, 1) : null;

        return ['branches' => $out, 'total' => $total, 'names' => $names + ['none' => __('المنشأة (غير موزّع)')]];
    }

    /** ملخص فرع لفترة (نافذة الفرع): شهر حالي وسابق */
    public function summary(Branch $b): array
    {
        $tz = $this->tz();
        $periods = ['month' => [now($tz)->startOfMonth(), now($tz)], 'last' => [now($tz)->subMonthNoOverflow()->startOfMonth(), now($tz)->subMonthNoOverflow()->endOfMonth()]];

        return collect($periods)->map(fn ($p) => $this->profit($b->establishment_id, $p[0]->toDateString(), $p[1]->toDateString(), [$b->id => $b->name])['branches'][(string) $b->id])->all();
    }

    public static function monthsIn(string $from, string $to): float
    {
        return max(1, round(Carbon::parse($from)->diffInMonths(Carbon::parse($to)->addDay()), 2));
    }
}
