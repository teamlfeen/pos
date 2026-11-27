<?php

namespace App\Payments\Terminals;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\PaymentTerminal;
use App\Models\TerminalTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/** يرسل المبلغ لجهاز الشبكة، ولو انقبل يسجّل الحركة على حساب الجهاز */
class TerminalPaymentService
{
    public function __construct(private readonly TerminalManager $manager) {}

    public function charge(
        PaymentTerminal $terminal,
        CashRegister $register,
        float $amount,
        User $user,
        ?Model $source = null,
        string $category = 'sale',
        ?string $description = null,
    ): TerminalTransaction {
        $transaction = $this->start($terminal, $register, $amount, $user, $source);

        try {
            $result = $this->manager->for($terminal)->purchase($terminal, $transaction);
        } catch (Throwable $e) {
            report($e);
            $result = TerminalResult::failed('تعذّر الاتصال بالجهاز.');
        }

        return $this->complete($transaction, $result, $category, $description);
    }

    /** يفتح عملية بانتظار الجهاز (للأجهزة المحلية يكملها متصفح الكاشير ثم يرسل النتيجة بـ complete) */
    public function start(PaymentTerminal $terminal, CashRegister $register, float $amount, User $user, ?Model $source = null, ?string $category = null): TerminalTransaction
    {
        if ($terminal->branch_id !== $register->branch_id) {
            throw new InvalidArgumentException('الجهاز تابع لفرع آخر.');
        }

        return TerminalTransaction::create([
            'uuid' => (string) Str::uuid(),
            'payment_terminal_id' => $terminal->id,
            'cash_register_id' => $register->id,
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'type' => 'purchase',
            'amount' => round($amount, 2),
            'user_id' => $user->id,
            'raw' => $category ? ['category' => $category] : null, // تصنيف حركة الصندوق عند الموافقة
        ]);
    }

    /** يسجّل نتيجة الجهاز، ولو انقبلت ينشئ حركة الصندوق على حساب الجهاز */
    public function complete(TerminalTransaction $transaction, TerminalResult $result, string $category = 'sale', ?string $description = null): TerminalTransaction
    {
        return DB::transaction(function () use ($transaction, $result, $category, $description) {
            $transaction = TerminalTransaction::lockForUpdate()->findOrFail($transaction->id);
            if ($transaction->status !== 'pending') {
                throw new InvalidArgumentException('سُجّلت نتيجة هذه العملية من قبل.');
            }
            $terminal = $transaction->terminal;
            $register = CashRegister::findOrFail($transaction->cash_register_id);
            $user = $transaction->user;
            $source = $transaction->source;
            $category = $transaction->raw['category'] ?? $category;
            $transaction->fill([
                'status' => $result->status,
                'rrn' => $result->rrn,
                'auth_code' => $result->authCode,
                'card_scheme' => $result->cardScheme,
                'masked_pan' => $result->maskedPan,
                'response_code' => $result->responseCode,
                'message' => $result->message,
                'raw' => $result->raw ?: null,
                'completed_at' => now(),
            ]);

            if ($result->approved()) {
                $register->loadMissing('branch', 'openSession');
                $movement = CashMovement::create([
                    'establishment_id' => $register->branch->establishment_id,
                    'branch_id' => $register->branch_id,
                    'cash_register_id' => $register->id,
                    'register_session_id' => $register->openSession?->id,
                    'direction' => 'in',
                    'method' => 'card',
                    'amount' => $transaction->amount,
                    'financial_account_id' => $terminal->settlement_account_id,
                    'payment_terminal_id' => $terminal->id,
                    'reference' => $result->rrn,
                    'category' => $category,
                    'source_type' => $source?->getMorphClass(),
                    'source_id' => $source?->getKey(),
                    'description' => $description ?? 'شبكة '.strtoupper((string) $result->cardScheme).' '.$result->maskedPan,
                    'user_id' => $user->id,
                ]);
                $transaction->cash_movement_id = $movement->id;
                $terminal->forceFill(['last_seen_at' => now()])->save();
            }

            $transaction->save();

            return $transaction;
        });
    }
}
