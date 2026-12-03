<?php

namespace App\Payments\LfeenPayments;

use App\Models\LfeenPayMerchant;
use App\Models\OnlinePayment;
use Illuminate\Support\Str;

/**
 * الدفع عبر بوابة دفع لفين (TAS-2851 المرحلة 3، العقد rev 3):
 * - الدفعة تُنشأ على منشأة التاجر (mer_…) بطريقة واحدة، ويُحوَّل الدافع إلى checkout_url لدى لفين.
 * - الرجوع لا يعني الدفع: الحالة تُسأل من لفين (GET /payments/{id})، ولا تصدر الفاتورة إلا بعد succeeded.
 * - الإشعار (webhook) يحدد الدفعة فقط ثم تُسأل حالتها كذلك، فلا يُعتمد على جسمه.
 * - تفاصيل الدفع (العلامة وآخر أرقام البطاقة ورقم الموافقة ورقم العملية) تُحفظ في حقول الدفعة نفسها، فتظهر في الفاتورة والطباعة كما كانت.
 * المبالغ لدى لفين بالهللة.
 */
class Payments
{
    /** طريقتنا (provider/method في online_payments) → طريقة لفين وقدرتها في المنشأة */
    public const METHODS = ['mada' => 'mada', 'card' => 'card', 'applepay' => 'apple_pay', 'tabby' => 'tabby', 'tamara' => 'tamara'];

    /** علامة البطاقة من لفين → الاسم المحفوظ في brand كما كان من HyperPay */
    public const BRANDS = ['visa' => 'VISA', 'mastercard' => 'MASTER', 'mada' => 'MADA'];

    public function __construct(private Client $client) {}

    /** منشأة التاجر المفعّلة لدى لفين في البيئة الحالية، إن كان التحصيل عبر لفين مفعّلًا */
    public function merchant(int $establishmentId): ?LfeenPayMerchant
    {
        if (! Settings::routing() || ! $this->client->configured()) {
            return null;
        }
        $m = LfeenPayMerchant::where('establishment_id', $establishmentId)->where('mode', $this->client->mode())->whereNotNull('merchant_id')->first();

        return $m?->isActive() ? $m : null;
    }

    /** هل تمر هذه الطريقة (mada | card | applepay | tabby | tamara) عبر لفين لهذه المنشأة */
    public function routes(int $establishmentId, string $method): bool
    {
        return isset(self::METHODS[$method]) && (bool) $this->merchant($establishmentId)?->can(self::METHODS[$method]);
    }

    /** وسائل البطاقات المفعّلة لدى لفين بترتيب العرض @return list<string> */
    public function cardBrands(int $establishmentId): array
    {
        $m = $this->merchant($establishmentId);

        return $m ? array_values(array_filter(['mada', 'card', 'applepay'], fn ($b) => $m->can(self::METHODS[$b]))) : [];
    }

    /**
     * ينشئ الدفعة لدى لفين ويحفظ معرّفها وصفحة الدفع (redirect_url). المفتاح Idempotency-Key ثابت للدفعة،
     * فإعادة الطلب بعد انقطاع لا تنشئ دفعة ثانية.
     *
     * @param  array{name?:string, email?:string, phone?:string}  $customer
     *
     * @throws LfeenPaymentsException
     */
    public function create(OnlinePayment $p, string $returnUrl, string $cancelUrl, array $customer, string $description): OnlinePayment
    {
        $m = $this->merchant($p->establishment_id) ?? throw new LfeenPaymentsException(422, 'merchant_not_active', 'The establishment is not active on Lfeen Payments.');
        $method = self::METHODS[$p->provider === 'hyperpay' ? $p->method : $p->provider];
        $r = $this->client->post('payments', array_filter([
            'merchant' => $m->merchant_id, 'amount' => (int) round((float) $p->amount * 100), 'currency' => strtoupper((string) $p->currency), 'method' => $method,
            'reference' => $p->merchant_reference, 'description' => Str::limit($description, 120, ''), 'return_url' => $returnUrl, 'cancel_url' => $cancelUrl,
            'customer' => array_filter($customer) ?: null, 'expires_in' => (int) config('lfeenpay.checkout_minutes', 30) * 60,
            'metadata' => ['online_payment' => $p->public_id, 'purpose' => $p->forPos() ? 'pos_link' : 'store_order'],
        ], fn ($v) => $v !== null), 'op_'.$p->public_id);
        if (empty($r['id']) || empty($r['checkout_url'])) {
            throw new LfeenPaymentsException(502, 'invalid_response', 'Lfeen Payments returned no checkout URL.');
        }
        $p->update(['gateway' => 'lfeen', 'gateway_id' => $r['id'], 'redirect_url' => $r['checkout_url']]);

        return $p;
    }

    /**
     * حالة الدفعة من لفين بصيغتنا: status = paid | pending | failed | expired | initiated، والتفاصيل بأسماء حقول online_payments.
     * الناجحة بمبلغ أو عملة أو مرجع لا يطابق تُعد مرفوضة.
     *
     * @throws LfeenPaymentsException
     */
    public function status(OnlinePayment $p): array
    {
        $r = $this->client->get('payments/'.rawurlencode((string) $p->gateway_id));
        $status = match ($r['status'] ?? null) {
            'succeeded' => 'paid',
            'processing' => 'pending',
            'failed' => 'failed',
            'canceled' => 'failed',
            'expired' => 'expired',
            default => 'initiated',
        };
        if ($status === 'paid' && ((int) ($r['amount'] ?? -1) !== (int) round((float) $p->amount * 100)
            || strtoupper((string) ($r['currency'] ?? '')) !== strtoupper((string) $p->currency) || ($r['reference'] ?? null) !== $p->merchant_reference)) {
            $status = 'failed';
            $r['failure_code'] = 'mismatch';
            $r['failure_message'] = 'Amount, currency or reference mismatch';
        }
        $pm = (array) ($r['payment_method'] ?? []);
        $brand = ($pm['wallet'] ?? null) === 'apple_pay' ? 'APPLEPAY' : (self::BRANDS[$pm['brand'] ?? ''] ?? null);

        return [
            'status' => $status, 'canceled' => ($r['status'] ?? null) === 'canceled',
            'fields' => array_filter([
                'brand' => $brand, 'last4' => isset($pm['last4']) && preg_match('/^\d{4}$/', (string) $pm['last4']) ? $pm['last4'] : null,
                'approval_code' => isset($r['authorization_code']) ? Str::limit((string) $r['authorization_code'], 30, '') : null,
                'result_code' => isset($r['failure_code']) ? Str::limit((string) $r['failure_code'], 20, '') : null,
                'result_message' => isset($r['failure_message']) ? Str::limit((string) $r['failure_message'], 250) : (($r['status'] ?? null) === 'canceled' ? 'cancelled' : null),
            ], fn ($v) => $v !== null),
        ];
    }

    /** يلغي دفعة لم يدفعها صاحبها بعد. false = لم تعد قابلة للإلغاء (دُفعت أو قيد التأكيد) */
    public function cancel(OnlinePayment $p): bool
    {
        try {
            $this->client->post('payments/'.rawurlencode((string) $p->gateway_id).'/cancel', [], 'cancel_'.$p->public_id);

            return true;
        } catch (LfeenPaymentsException $e) {
            return false;
        }
    }

    /**
     * يسترد مبلغًا من دفعة ناجحة، والمفتاح ثابت للمبلغ المسترد حتى الآن فلا يتكرر الاسترداد عند إعادة المحاولة.
     *
     * @throws LfeenPaymentsException
     */
    public function refund(OnlinePayment $p, float $amount, string $reason): bool
    {
        $r = $this->client->post('refunds', ['payment' => $p->gateway_id, 'amount' => (int) round($amount * 100), 'reason' => Str::limit($reason, 200, '')],
            'refund_'.$p->public_id.'_'.(int) round((float) $p->refunded_amount * 100).'_'.(int) round($amount * 100));

        return in_array($r['status'] ?? null, ['succeeded', 'pending'], true);
    }

    /**
     * يتحقق من توقيع الإشعار: Lfeen-Signature: t=<unix>,v1=<HMAC-SHA256 لـ "t.body" بسر الإشعارات>، خلال webhook_tolerance ثانية.
     * يقبل أكثر من v1 (عند تبديل السر لدى لفين).
     */
    public static function validSignature(string $body, ?string $header): bool
    {
        $secret = (string) Settings::value('webhook_secret');
        if ($secret === '' || ! $header) {
            return false;
        }
        $t = null;
        $sigs = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            $k === 't' ? $t = $v : ($k === 'v1' ? $sigs[] = $v : null);
        }
        if (! ctype_digit((string) $t) || abs(now()->getTimestamp() - (int) $t) > (int) config('lfeenpay.webhook_tolerance', 300)) {
            return false;
        }
        $expected = hash_hmac('sha256', $t.'.'.$body, $secret);

        return collect($sigs)->contains(fn ($s) => hash_equals($expected, (string) $s));
    }
}
