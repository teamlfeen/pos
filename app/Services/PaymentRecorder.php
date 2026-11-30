<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\PaymentTerminal;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * يحوّل دفعة (نقد/شبكة/تحويل) لحركة صندوق على الحساب الصحيح:
 * النقد ← حساب نقدية الصندوق، الشبكة ← الحساب التابع للجهاز، التحويل ← الحساب المختار.
 */
class PaymentRecorder
{
    public function record(
        CashRegister $register,
        string $direction,
        array $payment,
        string $category,
        User $user,
        ?Model $source = null,
        ?int $partyId = null,
        ?string $description = null,
    ): CashMovement {
        $register->loadMissing('branch', 'openSession');
        $terminal = null;
        // عهدة نقدية (مندوب): الحركة على حسابه وخارج وردية الصندوق — ما تدخل في النقد المتوقع بالدرج
        $custody = $payment['method'] === 'cash' && ! empty($payment['custody_account_id'])
            ? FinancialAccount::where('establishment_id', $register->branch->establishment_id)->whereNotNull('custodian_id')->findOrFail($payment['custody_account_id'])
            : null;

        $accountId = match ($payment['method']) {
            'cash' => $custody?->id ?? $register->cash_account_id,
            'card' => ($terminal = $this->terminal($register, $payment['payment_terminal_id'] ?? null))->settlement_account_id,
            'transfer' => $this->account($register, $payment['financial_account_id'] ?? null)->id,
            // الشيك يقعد في الحساب الوسيط لين يتحصّل أو يرتد
            // (عكس سند شيك يرجع على نفس حسابه: cheque_account_id)
            'cheque' => $payment['cheque_account_id'] ?? FinancialAccount::chequeAccount($register->branch->establishment_id, $direction)->id,
            default => throw ValidationException::withMessages(['payments' => __('طريقة دفع غير معروفة.')]),
        };

        $movement = CashMovement::create([
            'establishment_id' => $register->branch->establishment_id,
            'branch_id' => $register->branch_id,
            'cash_register_id' => $register->id,
            'register_session_id' => $custody || $payment['method'] === 'cheque' ? null : $register->openSession?->id,
            'direction' => $direction,
            'method' => $payment['method'],
            'amount' => round((float) $payment['amount'], 2),
            'financial_account_id' => $accountId,
            'payment_terminal_id' => $terminal?->id,
            'reference' => $payment['reference'] ?? null,
            'category' => $category,
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'party_id' => $partyId,
            'description' => $description,
            'user_id' => $user->id,
            'details' => $payment['details'] ?? null,
        ]);
        PaymentMethods::persist($movement, $payment);

        return $movement;
    }

    public function terminal(CashRegister $register, $id): PaymentTerminal
    {
        $terminal = $id ? PaymentTerminal::where('branch_id', $register->branch_id)->where('is_active', true)->find($id) : null;
        if (! $terminal) {
            throw ValidationException::withMessages(['payments' => __('اختر جهاز شبكة تابع لنفس الفرع.')]);
        }

        return $terminal;
    }

    public function account(CashRegister $register, $id): FinancialAccount
    {
        $account = $id ? FinancialAccount::where('establishment_id', $register->branch->establishment_id)->where('is_active', true)->whereNotIn('type', array_keys(FinancialAccount::CHEQUE_TYPES))->find($id) : null;
        if (! $account) {
            throw ValidationException::withMessages(['payments' => __('اختر الحساب المحوَّل إليه.')]);
        }

        return $account;
    }
}
