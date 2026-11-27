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
                throw ValidationException::withMessages(['cheque' => 'الشيك '.$c->number.' '.$c->statusLabel().'.']);
            }
            $bank = FinancialAccount::where('establishment_id', $c->establishment_id)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->where('is_active', true)->find($bankAccountId);
            if (! $bank) {
                throw ValidationException::withMessages(['bank_account_id' => 'اختر الحساب البنكي.']);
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

    public function bounce(Cheque $cheque, string $reason, User $user): Cheque
    {
        return DB::transaction(function () use ($cheque, $reason, $user) {
            $c = Cheque::whereKey($cheque->id)->lockForUpdate()->firstOrFail();
            if (! in_array($c->status, ['pending', 'collected'], true)) {
                throw ValidationException::withMessages(['cheque' => 'الشيك '.$c->number.' '.$c->statusLabel().'.']);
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
