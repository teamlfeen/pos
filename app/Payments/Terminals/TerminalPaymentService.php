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
    /** نتيجة الجهاز كما يرسلها متصفح الكاشير أو شاشة العميل (الحقول الموحدة) */
    public const RESULT_RULES = [
        'status' => ['required', 'in:approved,declined,cancelled,timeout,failed'],
        'rrn' => ['nullable', 'required_if:status,approved', 'string', 'max:20'],
        'auth_code' => ['nullable', 'string', 'max:12'],
        'card_scheme' => ['nullable', 'string', 'max:20'],
        'masked_pan' => ['nullable', 'string', 'max:25'],
        'response_code' => ['nullable', 'string', 'max:10'],
        'message' => ['nullable', 'string', 'max:255'],
        'amount' => ['nullable', 'numeric'],
        'raw' => ['nullable', 'array'],
    ];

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
                // تصنيف الحركة وأصل الاسترداد يبقيان مع رد الجهاز
                'raw' => (array_intersect_key($transaction->raw ?? [], ['category' => 1, 'refund_of' => 1]) + ($result->raw ?: [])) ?: null,
                'completed_at' => now(),
            ]);

            if ($result->approved()) {
                $register->loadMissing('branch', 'openSession');
                $movement = CashMovement::create([
                    'establishment_id' => $register->branch->establishment_id,
                    'branch_id' => $register->branch_id,
                    'cash_register_id' => $register->id,
                    'register_session_id' => $register->openSession?->id,
                    'direction' => $transaction->type === 'refund' ? 'out' : 'in',
                    'method' => 'card',
                    'amount' => $transaction->amount,
                    'financial_account_id' => $terminal->settlement_account_id,
                    'payment_terminal_id' => $terminal->id,
                    'reference' => $result->rrn,
                    'category' => $category,
                    'source_type' => $source?->getMorphClass(),
                    'source_id' => $source?->getKey(),
                    'description' => $description ?? ($transaction->type === 'refund' ? 'استرداد شبكة ' : 'شبكة ').strtoupper((string) $result->cardScheme).' '.$result->maskedPan,
                    'user_id' => $user->id,
                ]);
                $transaction->cash_movement_id = $movement->id;
                $terminal->forceFill(['last_seen_at' => now()])->save();
            }

            $transaction->save();

            return $transaction;
        });
    }

    /**
     * يسجّل نتيجة أرسلها المتصفح أو شاشة العميل. النتيجة المكررة بعد انقطاع لا تكرر الحركة، والمتأخرة
     * بعد المهلة تُسجَّل «انتهت المهلة»، والمبلغ المخصوم المختلف عن المطلوب لا يُسجَّل مقبولًا.
     */
    public function bridgeResult(TerminalTransaction $tx, array $data, string $via, int $ttlMinutes): TerminalTransaction
    {
        if ($tx->status !== 'pending') {
            return $tx;
        }
        if ($tx->created_at->lt(now()->subMinutes($ttlMinutes))) {
            $data = ['status' => 'timeout', 'message' => 'وصلت النتيجة بعد انتهاء مهلة العملية — راجع الجهاز وألغِ الخصم إن تم.', 'raw' => $data];
        } elseif ($data['status'] === 'approved' && isset($data['amount']) && abs((float) $data['amount'] - (float) $tx->amount) > 0.004) {
            $data = ['status' => 'failed', 'message' => 'المبلغ المخصوم في الجهاز ('.$data['amount'].') يختلف عن المطلوب.', 'raw' => $data];
        }

        try {
            return $this->complete($tx, new TerminalResult(
                $data['status'],
                rrn: $data['rrn'] ?? null,
                authCode: $data['auth_code'] ?? null,
                // رمز الشبكة فقط (mada، visa…): نص كائن غير مقروء من الجهاز لا يُحفظ نوعًا للبطاقة (BUG-5211)
                cardScheme: isset($data['card_scheme']) && preg_match('/^[a-z0-9 _-]+$/i', $data['card_scheme']) ? strtolower($data['card_scheme']) : null,
                maskedPan: $data['masked_pan'] ?? null,
                responseCode: $data['response_code'] ?? null,
                message: $data['message'] ?? TerminalTransaction::STATUSES[$data['status']],
                raw: ($data['raw'] ?? []) + ['via' => $via] + array_intersect_key($tx->raw ?? [], ['screen' => 1, 'device' => 1]),
            ));
        } catch (InvalidArgumentException) {
            return $tx->refresh();
        }
    }

    /**
     * عكس عملية مقبولة لم تصدر فاتورتها (TAS-4030): التطبيق عكسها في الجهاز (نير باي reverse خلال 60 ثانية)،
     * فتُسجَّل حركة معاكسة على حساب الجهاز، ولا تُستخدم العملية في فاتورة بعدها. العكس المكرر لا يكرر الحركة.
     */
    public function reverse(TerminalTransaction $transaction, ?string $message = null, array $raw = []): TerminalTransaction
    {
        return DB::transaction(function () use ($transaction, $message, $raw) {
            $tx = TerminalTransaction::lockForUpdate()->findOrFail($transaction->id);
            if ($tx->status === 'reversed') {
                return $tx;
            }
            if ($tx->status !== 'approved' || $tx->source_id !== null) {
                throw new InvalidArgumentException('لا تُعكس إلا عملية مقبولة لم تصدر بها فاتورة.');
            }
            if ($tx->cash_movement_id) {
                $in = CashMovement::findOrFail($tx->cash_movement_id);
                CashMovement::create($in->only(['establishment_id', 'branch_id', 'cash_register_id', 'register_session_id', 'method', 'amount', 'financial_account_id', 'payment_terminal_id', 'reference', 'category', 'user_id']) + [
                    'direction' => 'out',
                    'description' => 'عكس عملية شبكة لم تصدر فاتورتها '.$tx->reference(),
                ]);
            }
            $tx->fill([
                'status' => 'reversed',
                'message' => $message ?: TerminalTransaction::STATUSES['reversed'],
                'raw' => ($tx->raw ?? []) + ['reversed' => $raw + ['at' => now()->toIso8601String()]],
            ])->save();

            return $tx;
        });
    }

    /**
     * يفتح استردادًا على البطاقة لعملية مقبولة صدرت بها فاتورة (التطبيق يقرأ البطاقة ثم يرسل النتيجة إلى complete).
     * ومن مرتجع نقطة البيع (BUG-5211) يُفتح على صندوق المرتجع لتلتقطه شاشة العميل المربوطة به.
     */
    public function startRefund(TerminalTransaction $purchase, float $amount, User $user, ?CashRegister $register = null, array $raw = []): TerminalTransaction
    {
        if ($purchase->type !== 'purchase' || $purchase->status !== 'approved') {
            throw new InvalidArgumentException('لا يُسترد إلا من عملية شراء مقبولة.');
        }
        if ($register && $register->branch_id !== $purchase->terminal->branch_id) {
            throw new InvalidArgumentException('الجهاز تابع لفرع آخر.');
        }
        $refunded = (float) TerminalTransaction::where('raw->refund_of', $purchase->uuid)->where('status', 'approved')->sum('amount');
        if ($amount - ((float) $purchase->amount - $refunded) > 0.004) {
            throw new InvalidArgumentException(__('المبلغ أكبر من المتبقي القابل للاسترداد (:amount).', ['amount' => number_format((float) $purchase->amount - $refunded, 2)]));
        }

        return TerminalTransaction::create([
            'uuid' => (string) Str::uuid(),
            'payment_terminal_id' => $purchase->payment_terminal_id,
            'cash_register_id' => $register?->id ?? $purchase->cash_register_id,
            'source_type' => $purchase->source_type,
            'source_id' => $purchase->source_id,
            'type' => 'refund',
            'amount' => round($amount, 2),
            'user_id' => $user->id,
            'raw' => ['category' => 'sale_return', 'refund_of' => $purchase->uuid] + $raw,
        ]);
    }
}
