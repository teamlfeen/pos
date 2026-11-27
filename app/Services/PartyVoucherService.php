<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * سند قبض من عميل (RV) أو سند صرف لمورد (PV): حركة صندوق برقم ورابط عام، تخفّض رصيد الطرف،
 * ويتسجّل معها توزيعها على أقدم الفواتير المفتوحة (نفس منطق أعمار الذمم: السداد يقفل الأقدم أول).
 * الإلغاء بحركة عكسية بنفس الطريقة والحساب، ويرجع الرصيد.
 */
class PartyVoucherService
{
    public function __construct(private readonly PaymentRecorder $recorder) {}

    /** @param array{method: string, amount: float|string, payment_terminal_id?: int|null, financial_account_id?: int|null, reference?: string|null, custody_account_id?: int|null} $payment */
    public function create(Party $party, CashRegister $register, string $direction, array $payment, User $user, ?string $description = null, ?string $channel = null): CashMovement
    {
        return DB::transaction(function () use ($party, $register, $direction, $payment, $user, $description, $channel) {
            $locked = Party::lockForUpdate()->findOrFail($party->id);
            $amount = round((float) $payment['amount'], 2);
            $allocations = self::allocate($locked, $direction, $amount);
            $movement = $this->recorder->record($register, $direction, $payment, $direction === 'in' ? 'customer_payment' : 'supplier_payment',
                $user, null, $locked->id, $description ?: $locked->name);
            $register->loadMissing('branch');
            $movement->forceFill([
                'channel' => $channel,
                'voucher_number' => DocumentNumber::next($register->branch->establishment_id, $register->branch_id, $direction === 'in' ? 'receipt_voucher' : 'payment_voucher', $register->branch->code),
                'voucher_token' => Str::random(40),
                'allocations' => $allocations ?: null,
            ])->save();
            // العميل: موجب = مستحق لنا، فالقبض ينقصه. المورد: سالب = مستحق له، فالصرف يزيده نحو الصفر
            $locked->increment('balance', $direction === 'in' ? -$amount : $amount);
            $party->setRawAttributes($locked->fresh()->getAttributes(), true);

            return $movement;
        });
    }

    /**
     * توزيع المبلغ على المستندات المفتوحة من الأقدم (قبل تسجيل السند).
     *
     * @return list<array{type: string, id: int, number: string, date: string, due: string, open: float, applied: float}>
     */
    public static function allocate(Party $party, string $direction, float $amount): array
    {
        $side = $direction === 'in' ? 'customers' : 'suppliers';
        $aging = Aging::parties($party->establishment_id, $side, $party->id)->first();
        $left = $amount;
        $rows = [];
        foreach ($aging['docs'] ?? [] as $d) {
            if ($left <= 0.004) {
                break;
            }
            $applied = round(min($left, $d['open']), 2);
            $left = round($left - $applied, 2);
            $rows[] = ['type' => $d['type'], 'id' => $d['id'], 'number' => $d['number'], 'date' => $d['date'], 'due' => $d['due'], 'open' => $d['open'], 'applied' => $applied];
        }

        return $rows;
    }

    public function cancel(CashMovement $voucher, User $user, string $reason): CashMovement
    {
        return DB::transaction(function () use ($voucher, $user, $reason) {
            $m = CashMovement::whereKey($voucher->id)->lockForUpdate()->firstOrFail();
            if (! $m->isVoucher()) {
                throw ValidationException::withMessages(['voucher' => 'هذه الحركة ليست سند قبض أو صرف.']);
            }
            if ($m->isCancelled()) {
                throw ValidationException::withMessages(['voucher' => 'السند ملغي بالفعل.']);
            }
            if ($m->custody_transfer_id) {
                throw ValidationException::withMessages(['voucher' => 'النقد تسلّم للصندوق بسند '.$m->custodyTransfer?->number.'. ألغِ سند الاستلام أولاً.']);
            }
            $account = FinancialAccount::lockForUpdate()->findOrFail($m->financial_account_id);
            if ($m->direction === 'in' && $account->type === 'cash' && (float) $m->amount - (float) $account->balance > 0.004) {
                throw ValidationException::withMessages(['voucher' => 'رصيد «'.$account->name.'» ما يكفي لعكس السند.']);
            }
            $register = CashRegister::with('branch', 'openSession')->findOrFail($m->cash_register_id);
            $payment = ['method' => $m->method, 'amount' => $m->amount, 'payment_terminal_id' => $m->payment_terminal_id,
                'financial_account_id' => $m->financial_account_id, 'reference' => $m->voucher_number];
            if ($m->method === 'cash' && $account->custodian_id) {
                $payment['custody_account_id'] = $account->id;
            }
            $reversal = $this->recorder->record($register, $m->direction === 'in' ? 'out' : 'in', $payment, $m->category, $user, null, $m->party_id,
                'إلغاء '.$m->voucherTitle().' '.$m->voucher_number.' — '.$reason);
            // نفس المدخلات (العهدة، الجهاز، الحساب المحوَّل) = نفس الحساب المالي للسند الأصلي
            $reversal->forceFill(['reversal_of_id' => $m->id, 'channel' => $m->channel])->save();
            $m->forceFill(['cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancel_reason' => $reason])->save();
            Party::whereKey($m->party_id)->increment('balance', $m->direction === 'in' ? (float) $m->amount : -(float) $m->amount);

            return $m;
        });
    }
}
