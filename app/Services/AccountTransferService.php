<?php

namespace App\Services;

use App\Models\AccountTransfer;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\OnlineOrder;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تحويل بين الحسابات المالية: حركة طالعة من المصدر وداخلة للمستلم (فئة «تحويل بين حسابات»)،
 * والرسوم مصروف من المصدر. لو الحساب نقدية صندوق عليه وردية مفتوحة تنربط الحركة بالوردية
 * عشان النقد المتوقع عند الإغلاق يطلع صحيح.
 */
class AccountTransferService
{
    /** الصندوق اللي طلب التحويل (نقطة البيع): يتقدم على أول صندوق مفتوح يشارك نفس حساب النقدية */
    private ?int $preferRegister = null;

    /** $system: تحويل من النظام (تحصيل/صرف شيك) — يسمح بحسابات الشيكات الوسيطة */
    public function create(array $data, User $user, bool $system = false): AccountTransfer
    {
        $this->preferRegister = isset($data['cash_register_id']) ? (int) $data['cash_register_id'] : null;

        return DB::transaction(function () use ($data, $user, $system) {
            $accounts = FinancialAccount::where('establishment_id', $user->establishment_id)
                ->whereIn('id', [$data['from_account_id'], $data['to_account_id']])->lockForUpdate()->get()->keyBy('id');
            $from = $accounts[$data['from_account_id']] ?? null;
            $to = $accounts[$data['to_account_id']] ?? null;
            if (! $from || ! $to || $from->id === $to->id) {
                throw ValidationException::withMessages(['to_account_id' => __('اختر حسابين مختلفين.')]);
            }
            if (! $system && ($from->isCheque() || $to->isCheque())) {
                throw ValidationException::withMessages(['from_account_id' => __('حسابات الشيكات تتحرك من شاشة الشيكات (تحصيل أو ارتداد).')]);
            }
            if (! $from->is_active || ! $to->is_active) {
                throw ValidationException::withMessages(['from_account_id' => __('أحد الحسابين موقوف.')]);
            }
            $amount = round((float) $data['amount'], 2);
            $fee = round((float) ($data['fee'] ?? 0), 2);
            // النقد ما يطلع أكثر من الموجود؛ البنك والمحفظة ممكن يكون عليهم تسهيلات
            if ($from->type === 'cash' && $amount + $fee - (float) $from->balance > 0.004) {
                throw ValidationException::withMessages(['amount' => __('رصيد «:name» (:balance) غير كافٍ.', ['name' => $from->name, 'balance' => number_format((float) $from->balance, 2)])]);
            }

            $transfer = AccountTransfer::create([
                'establishment_id' => $user->establishment_id,
                'number' => DocumentNumber::next($user->establishment_id, null, 'account_transfer'),
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'amount' => $amount,
                'fee' => $fee,
                'transfer_date' => $data['transfer_date'] ?? now(config('app.display_timezone'))->toDateString(),
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'user_id' => $user->id,
            ]);

            $label = 'تحويل '.$transfer->number.': '.$from->name.' ← '.$to->name;
            $this->movement($transfer, $from, $to, 'out', $amount, 'transfer', $label, $user);
            $this->movement($transfer, $to, $from, 'in', $amount, 'transfer', $label, $user);
            if ($fee > 0) {
                $this->movement($transfer, $from, $to, 'out', $fee, 'expense', 'رسوم تحويل '.$transfer->number, $user, 'other');
            }

            return $transfer;
        });
    }

    /** الإلغاء يعكس الحركات بحركات مقابلة (السجل يبقى كامل) */
    public function cancel(AccountTransfer $transfer, User $user, string $reason, bool $system = false): AccountTransfer
    {
        return DB::transaction(function () use ($transfer, $user, $reason, $system) {
            $transfer = AccountTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if (! $system && \App\Models\Cheque::where('account_transfer_id', $transfer->id)->exists()) {
                throw ValidationException::withMessages(['transfer' => __('هذا تحويل تحصيل شيك — سجّل ارتداد الشيك من شاشة الشيكات.')]);
            }
            if ($transfer->isCancelled()) {
                throw ValidationException::withMessages(['transfer' => __('السند ملغي بالفعل.')]);
            }
            $to = FinancialAccount::lockForUpdate()->findOrFail($transfer->to_account_id);
            if ($to->type === 'cash' && (float) $transfer->amount - (float) $to->balance > 0.004) {
                throw ValidationException::withMessages(['transfer' => __('رصيد «:name» غير كافٍ لعكس التحويل.', ['name' => $to->name])]);
            }
            $from = FinancialAccount::findOrFail($transfer->from_account_id);
            $label = 'إلغاء تحويل '.$transfer->number;
            $this->movement($transfer, $to, $from, 'out', (float) $transfer->amount, 'transfer', $label, $user);
            $this->movement($transfer, $from, $to, 'in', (float) $transfer->amount, 'transfer', $label, $user);
            if ((float) $transfer->fee > 0) {
                $this->movement($transfer, $from, $to, 'in', (float) $transfer->fee, 'expense', 'عكس رسوم تحويل '.$transfer->number, $user, 'other');
            }
            // إلغاء سند استلام عهدة مندوب: طلباته ترجع في عهدته
            OnlineOrder::where('driver_settlement_id', $transfer->id)->update(['driver_settlement_id' => null, 'settled_at' => null]);
            CashMovement::where('custody_transfer_id', $transfer->id)->update(['custody_transfer_id' => null]);
            $transfer->update(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancel_reason' => $reason]);

            return $transfer;
        });
    }

    private function movement(AccountTransfer $t, FinancialAccount $account, FinancialAccount $other, string $direction, float $amount, string $category, string $label, User $user, ?string $expenseType = null): void
    {
        $register = $account->type === 'cash'
            ? CashRegister::with('openSession')->where('cash_account_id', $account->id)->get()
                ->sortByDesc(fn ($r) => $r->id === $this->preferRegister)->first(fn ($r) => $r->openSession)
            : null;
        $branchId = $account->branch_id ?? $register?->branch_id ?? $other->branch_id
            ?? DB::table('branches')->where('establishment_id', $t->establishment_id)->orderBy('id')->value('id');

        CashMovement::create([
            'establishment_id' => $t->establishment_id,
            'branch_id' => $branchId,
            'cash_register_id' => $register?->id,
            'register_session_id' => $register?->openSession?->id,
            'direction' => $direction,
            'method' => $account->type === 'cash' ? 'cash' : 'transfer',
            'amount' => $amount,
            'financial_account_id' => $account->id,
            'reference' => $t->reference ?: $t->number,
            'category' => $category,
            'expense_type' => $expenseType,
            'source_type' => 'account_transfer',
            'source_id' => $t->id,
            'description' => $label,
            'user_id' => $user->id,
        ]);
    }
}
