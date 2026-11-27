<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\CustomerDeposit;
use App\Models\CustomerDepositUse;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PrepaidAmortization;
use App\Models\PrepaidExpense;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * المقبوضات والمدفوعات المقدمة:
 * - عربون العميل: قبض بالصندوق ← 2107 دفعات مقدمة من العملاء، ويُخصم من فواتيره (طريقة دفع «deposit») أو يُرد.
 * - المصروف المقدم: دفع بالصندوق ← 1150، ويُطفأ شهرياً على حساب نوع المصروف (قيد لكل شهر).
 */
class PrepaymentService
{
    public function __construct(private readonly PaymentRecorder $payments) {}

    private function tz(): string
    {
        return config('app.display_timezone');
    }

    // ───────────────────────── العربون ─────────────────────────

    /** @param array{party_id:int, amount:float, method:string, payment_terminal_id?:int, financial_account_id?:int, reference?:string, purpose?:string, expires_on?:string} $d */
    public function receiveDeposit(CashRegister $register, array $d, User $user): CustomerDeposit
    {
        $party = Party::where('establishment_id', $user->establishment_id)->where('is_customer', true)->find($d['party_id']);
        if (! $party) {
            throw ValidationException::withMessages(['party_id' => 'اختر العميل.']);
        }
        $register->loadMissing('branch');

        return DB::transaction(function () use ($register, $d, $user, $party) {
            $deposit = CustomerDeposit::create([
                'establishment_id' => $user->establishment_id, 'branch_id' => $register->branch_id, 'cash_register_id' => $register->id,
                'party_id' => $party->id, 'number' => DocumentNumber::next($user->establishment_id, null, 'customer_deposit'),
                'received_on' => now($this->tz())->toDateString(), 'amount' => round((float) $d['amount'], 2),
                'purpose' => $d['purpose'] ?? null, 'expires_on' => $d['expires_on'] ?? null, 'user_id' => $user->id, 'status' => 'open',
                'quotation_id' => $d['quotation_id'] ?? null,
            ]);
            $this->payments->record($register, 'in', $d, 'customer_deposit', $user, $deposit, $party->id,
                'عربون '.$deposit->number.' — '.$party->name.(! empty($d['purpose']) ? ' — '.$d['purpose'] : ''));

            return $deposit;
        });
    }

    /** رصيد العربون المتاح للعميل (العربونات القائمة) */
    public function available(?Party $party): float
    {
        if (! $party) {
            return 0;
        }

        return round((float) CustomerDeposit::where('party_id', $party->id)->where('status', 'open')
            ->selectRaw('COALESCE(SUM(amount - used_amount - refunded_amount), 0) v')->value('v'), 2);
    }

    /** خصم مبلغ من عربونات العميل لفاتورة: الأقدم أولاً */
    public function consume(Invoice $invoice, Party $party, float $amount, User $user): void
    {
        $left = round($amount, 2);
        // عربون أمر البيع نفسه أولاً، ثم الأقدم
        $deposits = CustomerDeposit::where('party_id', $party->id)->where('status', 'open')
            ->when($invoice->quotation_id, fn ($q, $id) => $q->orderByRaw('CASE WHEN quotation_id = ? THEN 0 ELSE 1 END', [$id]))
            ->orderBy('received_on')->orderBy('id')->lockForUpdate()->get();
        foreach ($deposits as $dep) {
            if ($left <= 0.004) {
                break;
            }
            $take = min($left, $dep->remaining());
            if ($take <= 0.004) {
                continue;
            }
            $dep->uses()->create(['kind' => 'invoice', 'invoice_id' => $invoice->id, 'amount' => $take, 'note' => 'فاتورة '.$invoice->number, 'user_id' => $user->id]);
            $dep->used_amount = round((float) $dep->used_amount + $take, 2);
            $dep->refreshStatus();
            $left = round($left - $take, 2);
        }
        if ($left > 0.004) {
            throw ValidationException::withMessages(['payments' => 'رصيد العربون للعميل ما يكفي (المتاح '.number_format($amount - $left, 2).').']);
        }
    }

    /** رد المتبقي (أو جزء منه) للعميل من الصندوق */
    public function refundDeposit(CustomerDeposit $deposit, CashRegister $register, array $d, User $user): CustomerDepositUse
    {
        return DB::transaction(function () use ($deposit, $register, $d, $user) {
            $deposit = CustomerDeposit::lockForUpdate()->findOrFail($deposit->id);
            $amount = round((float) ($d['amount'] ?? $deposit->remaining()), 2);
            if ($deposit->status !== 'open' || $amount <= 0 || $amount > $deposit->remaining() + 0.004) {
                throw ValidationException::withMessages(['amount' => 'المبلغ أكبر من المتبقي في العربون ('.number_format($deposit->remaining(), 2).').']);
            }
            $movement = $this->payments->record($register, 'out', ['amount' => $amount] + $d, 'customer_deposit_refund', $user, $deposit, $deposit->party_id,
                'رد عربون '.$deposit->number.' — '.$deposit->party->name);
            $use = $deposit->uses()->create(['kind' => 'refund', 'cash_movement_id' => $movement->id, 'amount' => $amount, 'note' => $d['note'] ?? null, 'user_id' => $user->id]);
            $deposit->refunded_amount = round((float) $deposit->refunded_amount + $amount, 2);
            $deposit->refreshStatus();

            return $use;
        });
    }

    // ───────────────────────── المصروف المقدم ─────────────────────────

    /** @param array{expense_type:string, description:string, amount:float, months:int, start_month:string, method:string, department_id?:int, party_id?:int, reference?:string} $d */
    public function createPrepaid(CashRegister $register, array $d, User $user): PrepaidExpense
    {
        $register->loadMissing('branch');
        $dept = ! empty($d['department_id']) && Department::where('branch_id', $register->branch_id)->whereKey($d['department_id'])->exists()
            ? (int) $d['department_id'] : $register->department_id;

        $prepaid = DB::transaction(function () use ($register, $d, $user, $dept) {
            $p = PrepaidExpense::create([
                'establishment_id' => $user->establishment_id, 'branch_id' => $register->branch_id, 'department_id' => $dept,
                'cash_register_id' => $register->id, 'party_id' => $d['party_id'] ?? null,
                'number' => DocumentNumber::next($user->establishment_id, null, 'prepaid_expense'),
                'expense_type' => $d['expense_type'], 'description' => $d['description'], 'amount' => round((float) $d['amount'], 2),
                'paid_on' => now($this->tz())->toDateString(), 'start_month' => $d['start_month'], 'months' => (int) $d['months'],
                'reference' => $d['reference'] ?? null, 'user_id' => $user->id, 'status' => 'active',
            ]);
            $this->payments->record($register, 'out', $d, 'prepaid_expense', $user, $p, $p->party_id,
                'مصروف مقدم '.$p->number.' — '.$p->description.' ('.$p->months.' شهر)');

            return $p;
        });
        $this->amortize($prepaid);

        return $prepaid->fresh();
    }

    /** إطفاء كل الأشهر المستحقة حتى الشهر الحالي (شاملاً) — يتكرر بدون ازدواج */
    public function amortize(PrepaidExpense $p, ?Carbon $upTo = null): int
    {
        if ($p->status !== 'active') {
            return 0;
        }
        $upTo = ($upTo ?? now($this->tz()))->format('Y-m');
        $done = $p->amortizations()->pluck('month')->flip();
        $created = 0;
        DB::transaction(function () use ($p, $upTo, $done, &$created) {
            for ($i = 0; $i < $p->months; $i++) {
                $month = $p->startDate()->addMonthsNoOverflow($i)->format('Y-m');
                if ($month > $upTo) {
                    break;
                }
                if (! isset($done[$month])) {
                    $p->amortizations()->create(['month' => $month, 'amount' => $p->installment($i)]);
                    $created++;
                }
            }
            $this->refreshPrepaid($p);
        });

        return $created;
    }

    /** إطفاء المستحق لكل المصروفات المقدمة النشطة (أمر يومي) */
    public function amortizeAll(?int $establishmentId = null): int
    {
        $n = 0;
        PrepaidExpense::where('status', 'active')->when($establishmentId, fn ($q, $v) => $q->where('establishment_id', $v))
            ->each(function (PrepaidExpense $p) use (&$n) {
                $n += $this->amortize($p);
            });

        return $n;
    }

    /** إنهاء مبكر (إخلاء المحل، إلغاء الاشتراك): المتبقي كله مصروف في الشهر الحالي */
    public function closeEarly(PrepaidExpense $p): void
    {
        if ($p->status !== 'active') {
            throw ValidationException::withMessages(['prepaid' => 'المصروف المقدم مو قيد الإطفاء.']);
        }
        $this->amortize($p);
        $p->refresh();
        $rest = $p->remaining();
        DB::transaction(function () use ($p, $rest) {
            if ($rest > 0.004) {
                $month = now($this->tz())->format('Y-m');
                $row = $p->amortizations()->firstOrNew(['month' => max($month, $p->start_month)]);
                $row->amount = round((float) $row->amount + $rest, 2);
                $row->is_early_close = true;
                $row->save();
            }
            $this->refreshPrepaid($p);
            $p->update(['status' => 'closed']);
        });
    }

    private function refreshPrepaid(PrepaidExpense $p): void
    {
        $p->amortized_amount = round((float) $p->amortizations()->sum('amount'), 2);
        if ($p->status === 'active' && $p->remaining() <= 0.004) {
            $p->status = 'completed';
        }
        $p->save();
    }

    /** جدول الإطفاء المتوقع: [شهر => [amount, posted]] */
    public function schedule(PrepaidExpense $p): array
    {
        $posted = $p->amortizations()->get()->keyBy('month');
        $out = [];
        for ($i = 0; $i < $p->months; $i++) {
            $m = $p->startDate()->addMonthsNoOverflow($i)->format('Y-m');
            $out[$m] = ['amount' => isset($posted[$m]) ? (float) $posted[$m]->amount : ($p->status === 'active' ? $p->installment($i) : 0), 'posted' => isset($posted[$m]), 'early' => (bool) ($posted[$m]->is_early_close ?? false)];
        }
        foreach ($posted as $m => $row) {
            $out[$m] ??= ['amount' => (float) $row->amount, 'posted' => true, 'early' => (bool) $row->is_early_close];
        }
        ksort($out);

        return $out;
    }
}
