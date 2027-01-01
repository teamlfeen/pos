<?php

namespace App\Services;

use App\Models\Cheque;
use App\Models\FinancialAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * دورة الشيك بعد السند:
 * - تحصيل الشيك المستلم: تحويل من «شيكات تحت التحصيل» للبنك. صرف الشيك الصادر: تحويل من البنك لـ«شيكات صادرة».
 * - الشيك من محصّل ميداني: الورقة معه لين يستلمها المكتب (receive)، وقبلها ما يتحصّل.
 * - الارتداد: لو كان محصّل يُلغى تحويل التحصيل أول، ثم يُلغى السند بحركة عكسية فيرجع رصيد العميل/المورد.
 */
class ChequeService
{
    public function __construct(private readonly AccountTransferService $transfers, private readonly PartyVoucherService $vouchers) {}

    public function collect(Cheque $cheque, int $bankAccountId, string $date, User $user): Cheque
    {
        return DB::transaction(function () use ($cheque, $bankAccountId, $date, $user) {
            $c = Cheque::whereKey($cheque->id)->lockForUpdate()->firstOrFail();
            if ($c->status !== 'pending') {
                throw ValidationException::withMessages(['cheque' => __('الشيك :number :status.', ['number' => $c->number, 'status' => $c->statusLabel()])]);
            }
            if ($c->isWithCollector()) {
                throw ValidationException::withMessages(['cheque' => __('ورقة الشيك :number ما زالت لدى المحصّل :holder. سجّل استلامها في المكتب أولًا.', ['number' => $c->number, 'holder' => (string) $c->holder?->name])]);
            }
            $bank = FinancialAccount::where('establishment_id', $c->establishment_id)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->where('is_active', true)->find($bankAccountId);
            if (! $bank) {
                throw ValidationException::withMessages(['bank_account_id' => __('اختر الحساب البنكي.')]);
            }
            $holding = FinancialAccount::chequeAccount($c->establishment_id, $c->direction);
            [$from, $to] = $c->direction === 'in' ? [$holding, $bank] : [$bank, $holding];
            $transfer = $this->transfers->create([
                'from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => $c->amount, 'transfer_date' => $date,
                'reference' => 'شيك '.$c->number,
                'notes' => ($c->direction === 'in' ? 'تحصيل شيك مستلم من ' : 'صرف شيك صادر لـ').$c->party?->name.' — '.$c->voucher?->voucher_number,
            ], $user, true);
            $c->update(['status' => 'collected', 'bank_account_id' => $bank->id, 'account_transfer_id' => $transfer->id, 'settled_on' => $date, 'settled_by' => $user->id]);

            return $c;
        });
    }

    /**
     * استلام أوراق شيكات من المحصّل في المكتب (دفعة واحدة لنفس المحصّل أو أكثر).
     *
     * @param  iterable<int, Cheque>  $cheques
     */
    public function receive(iterable $cheques, User $user): int
    {
        return DB::transaction(function () use ($cheques, $user) {
            $n = 0;
            foreach ($cheques as $cheque) {
                $c = Cheque::whereKey($cheque->id)->lockForUpdate()->firstOrFail();
                if (! $c->isWithCollector()) {
                    throw ValidationException::withMessages(['cheque' => __('الشيك :number ليس لدى محصّل (أو سُلّم من قبل).', ['number' => $c->number])]);
                }
                if ($c->status !== 'pending') {
                    throw ValidationException::withMessages(['cheque' => __('الشيك :number :status.', ['number' => $c->number, 'status' => $c->statusLabel()])]);
                }
                $c->update(['received_at' => now(), 'received_by' => $user->id]);
                $n++;
            }

            return $n;
        });
    }

    /**
     * إعادة تقديم شيك مستلم مرتد: سند قبض جديد بنفس الشيك (الرقم والبنك والمبلغ) واستحقاق جديد،
     * فينقص رصيد العميل مرة ثانية ويرجع الشيك تحت التحصيل. مرة وحدة لكل شيك مرتد.
     */
    public function represent(Cheque $cheque, string $dueDate, User $user): Cheque
    {
        return DB::transaction(function () use ($cheque, $dueDate, $user) {
            $c = Cheque::with('party', 'voucher')->whereKey($cheque->id)->lockForUpdate()->firstOrFail();
            if ($c->direction !== 'in' || $c->status !== 'bounced') {
                throw ValidationException::withMessages(['cheque' => __('إعادة التقديم للشيكات المستلمة المرتدة فقط.')]);
            }
            if (Cheque::where('represented_from_id', $c->id)->exists()) {
                throw ValidationException::withMessages(['cheque' => __('الشيك :number أُعيد تقديمه من قبل.', ['number' => $c->number])]);
            }
            $register = \App\Models\CashRegister::with('branch', 'openSession')->findOrFail($c->voucher->cash_register_id);
            $voucher = $this->vouchers->create($c->party, $register, 'in', ['system' => true, 'method' => 'cheque', 'amount' => $c->amount, 'cheque_number' => $c->number,
                'cheque_bank' => $c->bank_name, 'due_date' => $dueDate], $user, 'إعادة تقديم شيك مرتد '.$c->number.' — '.$c->voucher->voucher_number);
            $new = $voucher->cheque;
            $new->update(['represented_from_id' => $c->id]);

            return $new;
        });
    }

    public function bounce(Cheque $cheque, string $reason, User $user): Cheque
    {
        return DB::transaction(function () use ($cheque, $reason, $user) {
            $c = Cheque::whereKey($cheque->id)->lockForUpdate()->firstOrFail();
            if (! in_array($c->status, ['pending', 'collected'], true)) {
                throw ValidationException::withMessages(['cheque' => __('الشيك :number :status.', ['number' => $c->number, 'status' => $c->statusLabel()])]);
            }
            if ($c->status === 'collected') {
                $this->transfers->cancel($c->transfer, $user, 'ارتداد شيك '.$c->number.' — '.$reason, true);
                $c->update(['status' => 'pending']);
            }
            $this->vouchers->cancel($c->voucher, $user, 'شيك مرتد: '.$reason, 'bounced');
            $c->update(['bounce_reason' => $reason]);

            return $c->fresh();
        });
    }
}
