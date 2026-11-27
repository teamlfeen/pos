<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Cheque;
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

    /** قواعد طريقة السند المشتركة (الصندوق والطرف يتحققون في الكونترولر) */
    public static function paymentRules(): array
    {
        return [
            'method' => ['required', \Illuminate\Validation\Rule::in(array_keys(CashMovement::VOUCHER_METHODS))],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'payment_terminal_id' => ['nullable', 'integer'],
            'financial_account_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,transfer'],
            'cheque_number' => ['nullable', 'string', 'max:40', 'required_if:method,cheque'],
            'cheque_bank' => ['nullable', 'string', 'max:100', 'required_if:method,cheque'],
            'due_date' => ['nullable', 'date', 'after:2000-01-01', 'before:+5 years', 'required_if:method,cheque'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public const PAYMENT_MESSAGES = [
        'reference.required_if' => 'اكتب رقم التحويل.',
        'cheque_number.required_if' => 'اكتب رقم الشيك.',
        'cheque_bank.required_if' => 'اكتب البنك المسحوب عليه الشيك.',
        'due_date.required_if' => 'حدد تاريخ استحقاق الشيك.',
    ];

    /** @param array{method: string, amount: float|string, payment_terminal_id?: int|null, financial_account_id?: int|null, reference?: string|null, custody_account_id?: int|null, cheque_number?: string, cheque_bank?: string, due_date?: string} $payment */
    public function create(Party $party, CashRegister $register, string $direction, array $payment, User $user, ?string $description = null, ?string $channel = null): CashMovement
    {
        return DB::transaction(function () use ($party, $register, $direction, $payment, $user, $description, $channel) {
            $locked = Party::lockForUpdate()->findOrFail($party->id);
            $amount = round((float) $payment['amount'], 2);
            $allocations = self::allocate($locked, $direction, $amount);
            $movement = $this->recorder->record($register, $direction, $payment, $direction === 'in' ? 'customer_payment' : 'supplier_payment',
                $user, null, $locked->id, $description ?: $locked->name);
            $register->loadMissing('branch');
            if ($payment['method'] === 'cheque') {
                $movement->forceFill(['reference' => $payment['cheque_number']]);
                Cheque::create([
                    'establishment_id' => $register->branch->establishment_id, 'branch_id' => $register->branch_id, 'direction' => $direction,
                    'party_id' => $locked->id, 'cash_movement_id' => $movement->id, 'number' => $payment['cheque_number'],
                    'bank_name' => $payment['cheque_bank'], 'due_date' => $payment['due_date'], 'amount' => $amount,
                    // تحصيل ميداني: الورقة مع المحصّل لين يسلّمها للمكتب
                    'holder_id' => $channel === 'app' && $direction === 'in' ? $user->id : null,
                ]);
            }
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

    /** $chequeStatus: حالة الشيك المربوط بعد الإلغاء (cancelled، أو bounced من شاشة الشيكات) */
    public function cancel(CashMovement $voucher, User $user, string $reason, string $chequeStatus = 'cancelled'): CashMovement
    {
        return DB::transaction(function () use ($voucher, $user, $reason, $chequeStatus) {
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
            $cheque = Cheque::where('cash_movement_id', $m->id)->lockForUpdate()->first();
            if ($cheque && $cheque->status !== 'pending') {
                throw ValidationException::withMessages(['voucher' => 'الشيك '.$cheque->number.' '.$cheque->statusLabel().' — '.($cheque->status === 'collected' ? 'سجّل ارتداده من شاشة الشيكات.' : 'ما يمكن إلغاء سنده.')]);
            }
            $account = FinancialAccount::lockForUpdate()->findOrFail($m->financial_account_id);
            if ($m->direction === 'in' && $account->type === 'cash' && (float) $m->amount - (float) $account->balance > 0.004) {
                throw ValidationException::withMessages(['voucher' => 'رصيد «'.$account->name.'» ما يكفي لعكس السند.']);
            }
            $register = CashRegister::with('branch', 'openSession')->findOrFail($m->cash_register_id);
            $payment = ['method' => $m->method, 'amount' => $m->amount, 'payment_terminal_id' => $m->payment_terminal_id,
                'financial_account_id' => $m->financial_account_id, 'reference' => $m->voucher_number];
            if ($m->method === 'cheque') {
                $payment['cheque_account_id'] = $account->id;
            }
            if ($m->method === 'cash' && $account->custodian_id) {
                $payment['custody_account_id'] = $account->id;
            }
            $reversal = $this->recorder->record($register, $m->direction === 'in' ? 'out' : 'in', $payment, $m->category, $user, null, $m->party_id,
                'إلغاء '.$m->voucherTitle().' '.$m->voucher_number.' — '.$reason);
            // نفس المدخلات (العهدة، الجهاز، الحساب المحوَّل) = نفس الحساب المالي للسند الأصلي
            $reversal->forceFill(['reversal_of_id' => $m->id, 'channel' => $m->channel])->save();
            $m->forceFill(['cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancel_reason' => $reason])->save();
            Party::whereKey($m->party_id)->increment('balance', $m->direction === 'in' ? (float) $m->amount : -(float) $m->amount);
            $cheque?->update($chequeStatus === 'bounced'
                ? ['status' => 'bounced', 'bounced_at' => now(), 'bounce_reason' => $reason, 'settled_by' => $user->id]
                : ['status' => 'cancelled', 'settled_by' => $user->id]);

            return $m;
        });
    }
}
