<?php

namespace App\Payments\LfeenPayments;

use App\Models\LfeenPayMerchant;
use App\Models\LfeenPayRefund;
use App\Models\OnlinePayment;
use Illuminate\Support\Str;

/**
 * الدفع عبر بوابة دفع لفين (TAS-2851 المرحلة 3، والمسارات النهائية TAS-3040):
 * - نية الدفع (payment_intents، pi_…) تُنشأ على منشأة التاجر (mer_…) بطريقة واحدة، ويُحوَّل الدافع إلى checkout_url لدى لفين.
 * - الرجوع لا يعني الدفع: الحالة تُسأل من لفين (GET /payment_intents/{id})، ولا تصدر الفاتورة إلا بعد succeeded.
 * - الاسترداد يُحفظ محليًا (LfeenPayRefund) بحالته، ولا يُنشأ غيره للدفعة ما دام معلقًا، ويحسمه refund.succeeded أو refund.failed.
 * - الإشعار (webhook) يحدد الدفعة فقط ثم تُسأل حالتها كذلك، فلا يُعتمد على جسمه.
 * - تفاصيل الدفع (العلامة وآخر أرقام البطاقة ورقم الموافقة ورقم العملية) تُحفظ في حقول الدفعة نفسها، فتظهر في الفاتورة والطباعة كما كانت.
 * المبالغ لدى لفين بالهللة.
 */
class Payments
{
    /**
     * طريقتنا (provider/method في online_payments) → طريقة لفين وقدرتها في المنشأة. بوابة لفين للبطاقات وApple Pay فقط
     * (TAS-3089، تأكيد ميادة): تابي وتمارا بربط مباشر دائمًا بمفاتيح المنصة أو التاجر، ولو فعّلت لفين قدرتهما.
     */
    public const METHODS = ['mada' => 'mada', 'card' => 'card', 'applepay' => 'apple_pay'];

    /** قيم reason في الاسترداد لدى لفين (TAS-3092) */
    public const REFUND_REASONS = ['requested_by_customer', 'duplicate', 'fraudulent', 'other'];

    /** علامة البطاقة من لفين → الاسم المحفوظ في brand كما كان من HyperPay */
    public const BRANDS = ['visa' => 'VISA', 'mastercard' => 'MASTER', 'master' => 'MASTER', 'mada' => 'MADA'];

    public function __construct(private Client $client) {}

    /** التحصيل عبر لفين مفعّل ومضبوط: الدفع بحساب المنصة يشترط حينها تفعيل منشأة التاجر لدى لفين (BUG-4211) */
    public function routing(): bool
    {
        return Settings::routing() && $this->client->configured();
    }

    /** سجل منشأة التاجر لدى لفين في البيئة الحالية، مسجّلة أو لا (للعرض) */
    public function record(int $establishmentId): ?LfeenPayMerchant
    {
        return LfeenPayMerchant::where('establishment_id', $establishmentId)->where('mode', $this->client->mode())->first();
    }

    /** منشأة التاجر المفعّلة لدى لفين في البيئة الحالية، إن كان التحصيل عبر لفين مفعّلًا */
    public function merchant(int $establishmentId): ?LfeenPayMerchant
    {
        if (! $this->routing()) {
            return null;
        }
        $m = LfeenPayMerchant::where('establishment_id', $establishmentId)->where('mode', $this->client->mode())->whereNotNull('merchant_id')->first();

        return $m?->isActive() ? $m : null;
    }

    /** هل تمر هذه الطريقة (mada | card | applepay) عبر لفين لهذه المنشأة؛ تابي وتمارا لا تمر أبدًا */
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

    /** منشأة المنصة لدى لفين لدفع الاشتراكات والإضافات (TAS-3042)، إن كان التحصيل عبر لفين مفعّلًا */
    public function billingMerchant(): ?string
    {
        $id = Settings::value('billing_merchant');

        return Settings::routing() && $this->client->configured() && filled($id) ? $id : null;
    }

    /** وسائل دفع الاشتراك عبر صفحة لفين: البطاقات (مدى وفيزا وماستركارد في صفحة واحدة) وApple Pay @return list<string> */
    public function billingMethods(): array
    {
        return $this->billingMerchant() ? ['card', 'applepay'] : [];
    }

    /**
     * ينشئ الدفعة لدى لفين ويحفظ معرّفها وصفحة الدفع (redirect_url). المفتاح Idempotency-Key ثابت للدفعة،
     * فإعادة الطلب بعد انقطاع لا تنشئ دفعة ثانية.
     *
     * @param  array{name?:string, email?:string, phone?:string}  $customer
     * @param  string|null  $merchantId  منشأة أخرى غير منشأة الدفعة (منشأة المنصة لدفع الاشتراك)
     *
     * @throws LfeenPaymentsException
     */
    public function create(OnlinePayment $p, string $returnUrl, string $cancelUrl, array $customer, string $description, ?string $merchantId = null): OnlinePayment
    {
        // دفع الاشتراك يذهب إلى منشأة المنصة، وغيره إلى منشأة التاجر
        $merchantId ??= ($this->merchant($p->establishment_id) ?? throw new LfeenPaymentsException(422, 'merchant_not_active', 'The establishment is not active on Lfeen Payments.'))->merchant_id;
        $method = self::METHODS[in_array($p->provider, [null, '', 'hyperpay'], true) ? $p->method : $p->provider];
        $r = $this->client->post('payment_intents', array_filter([
            // channel إلزامي لدى لفين (TAS-3092): رابط دفع من نقطة البيع = link، والمتجر والاشتراك = online
            'merchant' => $merchantId, 'amount' => (int) round((float) $p->amount * 100), 'currency' => strtoupper((string) $p->currency), 'method' => $method, 'channel' => $p->forPos() ? 'link' : 'online',
            'merchant_reference' => $p->merchant_reference, 'description' => Str::limit($description, 120, ''), 'return_url' => $returnUrl, 'cancel_url' => $cancelUrl,
            'customer' => array_filter($customer) ?: null, 'expires_in' => (int) config('lfeenpay.checkout_minutes', 30) * 60,
            'metadata' => ['online_payment' => $p->public_id, 'purpose' => $p->forPos() ? 'pos_link' : $p->purpose],
        ], fn ($v) => $v !== null), 'op_'.$p->public_id);
        if (empty($r['id']) || empty($r['checkout_url'])) {
            throw new LfeenPaymentsException(502, 'invalid_response', 'Lfeen Payments returned no checkout URL.');
        }
        $p->update(['gateway' => 'lfeen', 'gateway_id' => $r['id'], 'redirect_url' => $r['checkout_url']]);

        return $p;
    }

    /**
     * صفحة دفع لفين بلغة صفحتنا (?lang=ar|en). بلا lang تتبع لغة جهاز الدافع، فيرى العميل السعودي بجوال إنجليزي صفحة إنجليزية
     * (ميادة 14/12). الوضع الفاتح والداكن يُترك لصفحة لفين (auto). ما لا يمر بلفين يبقى رابطه كما هو.
     */
    public static function checkoutUrl(OnlinePayment $p, ?string $lang = null): ?string
    {
        $url = $p->redirect_url;
        if ($p->gateway !== 'lfeen' || ! $url || preg_match('/[?&]lang=/', $url)) {
            return $url;
        }
        $lang ??= app()->getLocale() === 'en' ? 'en' : 'ar';

        return $url.(str_contains($url, '?') ? '&' : '?').'lang='.$lang;
    }

    /**
     * سكربت ورقة الدفع (lfeen-pay.js v1) لدفعة لفين لم تُحسم بعد، من أصل صفحة الدفع نفسها (pay-test أو pay)، أو null
     * فيُحوَّل الدافع إلى الصفحة كما كان (المحاكي، أو أصل غير معروف، أو الورقة موقوفة) (TAS-3193)
     */
    public static function embedScript(OnlinePayment $p): ?string
    {
        if ($p->gateway !== 'lfeen' || ! $p->redirect_url || $p->isFinal() || ! config('lfeenpay.embed')) {
            return null;
        }
        $u = parse_url($p->redirect_url);

        return ($u['scheme'] ?? '') === 'https' && in_array($u['host'] ?? '', (array) config('lfeenpay.embed_hosts'), true) && str_starts_with($u['path'] ?? '', '/c/')
            ? 'https://'.$u['host'].'/c/v1/lfeen-pay.js' : null;
    }

    /** طريقة الدفعة كما تسميها الورقة: apple_pay أو card (مدى وفيزا وماستركارد في نموذج واحد) */
    public static function embedMethod(OnlinePayment $p): string
    {
        return (in_array($p->provider, [null, '', 'hyperpay'], true) ? $p->method : $p->provider) === 'applepay' ? 'apple_pay' : 'card';
    }

    /**
     * حالة الدفعة من لفين بصيغتنا: status = paid | pending | failed | expired | initiated، والتفاصيل بأسماء حقول online_payments.
     * الناجحة بمبلغ أو عملة أو مرجع لا يطابق تُعد مرفوضة.
     *
     * @throws LfeenPaymentsException
     */
    public function status(OnlinePayment $p): array
    {
        $r = $this->client->get('payment_intents/'.rawurlencode((string) $p->gateway_id));
        // المستردة كليًا أو جزئيًا دُفعت أولًا (الاسترداد يُتابَع في LfeenPayRefund)، والمدفوعة بعد انتهاء المهلة أو الإلغاء
        // يردّها لفين تلقائيًا (late_payment_refunded) فلا تصدر عليها فاتورة
        $status = match ($r['status'] ?? null) {
            'succeeded', 'refunded', 'partially_refunded' => 'paid',
            'processing' => 'pending',
            'failed', 'canceled', 'late_payment_refunded' => 'failed',
            'expired' => 'expired',
            default => 'initiated',
        };
        if (($r['status'] ?? null) === 'late_payment_refunded') {
            $r['failure_code'] ??= 'late_payment_refunded';
            $r['failure_message'] ??= 'Paid after the payment closed; refunded automatically';
        }
        if ($status === 'paid' && ((int) ($r['amount'] ?? -1) !== (int) round((float) $p->amount * 100)
            || strtoupper((string) ($r['currency'] ?? '')) !== strtoupper((string) $p->currency) || ($r['merchant_reference'] ?? $r['reference'] ?? null) !== $p->merchant_reference)) {
            $status = 'failed';
            $r['failure_code'] = 'mismatch';
            $r['failure_message'] = 'Amount, currency or reference mismatch';
        }
        // العقد الحي (TAS-3092): payment_method_details والعلامة بأحرف كبيرة (VISA) ورمز الموافقة داخله
        // رفض لا يُنهي الدفعة (TAS-3423 لدى لفين): تبقى requires_payment ومعها آخر سبب وعدد المحاولات الباقية، فتبقى initiated
        // بلا failure_code، ويُعرض السبب للكاشير «العميل يحاول مرة أخرى»
        $retry = $status === 'initiated' && is_array($r['last_payment_error'] ?? null) ? $r['last_payment_error'] : null;
        if ($retry) {
            $r['failure_code'] = $retry['code'] ?? 'card_declined';
            $r['failure_message'] = $retry['message'] ?? null;
        }
        $pm = (array) ($r['payment_method_details'] ?? $r['payment_method'] ?? []);
        $auth = $pm['authorization_code'] ?? $r['authorization_code'] ?? null;
        $card = self::BRANDS[strtolower((string) ($pm['brand'] ?? ''))] ?? null;
        $brand = ($pm['wallet'] ?? null) === 'apple_pay' ? 'APPLEPAY' : $card;
        $bin = preg_replace('/\D/', '', (string) ($pm['bin'] ?? $pm['first6'] ?? '')) ?: null;

        return [
            'status' => $status, 'canceled' => ($r['status'] ?? null) === 'canceled',
            // المحاولات الباقية بعد رفض لم يُنهِ الدفعة، وnull = لا رفض
            'retries_left' => $retry ? max(0, (int) ($r['attempts_remaining'] ?? 0)) : null,
            'fields' => array_filter([
                // شبكة البطاقة ولو دُفعت بـ Apple Pay (TAS-3933): من علامة البطاقة، وإلا من BIN
                'brand' => $brand, 'card_bin' => $bin ? substr($bin, 0, 8) : null, 'card_network' => \App\Services\StorePayments::network($card, $bin),
                'last4' => isset($pm['last4']) && preg_match('/^\d{4}$/', (string) $pm['last4']) ? $pm['last4'] : null,
                'approval_code' => $auth !== null ? Str::limit((string) $auth, 30, '') : null,
                'result_code' => isset($r['failure_code']) ? Str::limit((string) $r['failure_code'], 20, '') : null,
                'result_message' => isset($r['failure_message']) ? Str::limit((string) $r['failure_message'], 250) : (($r['status'] ?? null) === 'canceled' ? 'cancelled' : null),
            ], fn ($v) => $v !== null),
        ];
    }

    /** يلغي دفعة لم يدفعها صاحبها بعد. false = لم تعد قابلة للإلغاء (دُفعت أو قيد التأكيد) */
    public function cancel(OnlinePayment $p): bool
    {
        try {
            $this->client->post('payment_intents/'.rawurlencode((string) $p->gateway_id).'/cancel', [], 'cancel_'.$p->public_id);

            return true;
        } catch (LfeenPaymentsException $e) {
            return false;
        }
    }

    /**
     * يسترد مبلغًا من دفعة ناجحة ويحفظه محليًا بحالته (succeeded | pending | failed). لا يُنشأ استرداد جديد ما دام للدفعة
     * استرداد معلق (refund_pending)، إلا إعادة الطلب نفسه الذي انقطع قبل وصول رده، بمفتاح Idempotency-Key نفسه.
     * رفض لفين الصريح (4xx) يحذف السجل المحلي، وانقطاع الاتصال أو 5xx يبقيه معلقًا لتُعاد المحاولة بالمفتاح نفسه.
     *
     * @throws LfeenPaymentsException
     */
    public function refund(OnlinePayment $p, float $amount, string $reason, string $code = 'other'): LfeenPayRefund
    {
        // reason لدى لفين قيمة من أربع (TAS-3092)، ونص السبب يبقى في سجلنا المحلي
        $code = in_array($code, self::REFUND_REASONS, true) ? $code : 'other';
        $pending = LfeenPayRefund::where('online_payment_id', $p->id)->where('status', 'pending')->first();
        if ($pending && ($pending->refund_id !== null || abs((float) $pending->amount - $amount) > 0.005)) {
            throw new LfeenPaymentsException(409, 'refund_pending', 'A refund for this payment is still pending.');
        }
        $local = $pending ?? LfeenPayRefund::create(['online_payment_id' => $p->id, 'amount' => round($amount, 2), 'status' => 'pending', 'reason' => Str::limit($reason, 200, '')]);
        try {
            $r = $this->client->post('refunds', ['payment_intent' => $p->gateway_id, 'amount' => (int) round($amount * 100), 'reason' => $code],
                'refund_'.$p->public_id.'_'.$local->id);
        } catch (LfeenPaymentsException $e) {
            if ($e->status >= 400 && $e->status < 500) {
                $local->delete();
            }
            throw $e;
        }
        $status = in_array($r['status'] ?? null, ['succeeded', 'failed'], true) ? $r['status'] : 'pending';
        $local->update(['refund_id' => $r['id'] ?? null, 'status' => $status, 'settled_at' => $status === 'pending' ? null : now(),
            'failure_message' => $status === 'failed' ? Str::limit((string) ($r['failure_message'] ?? $r['failure_reason'] ?? 'failed'), 250) : null]);

        return $local;
    }

    /** المبلغ المعلّق في استردادات لم تُحسم بعد لهذه الدفعة */
    public static function pendingRefunds(OnlinePayment $p): float
    {
        return (float) LfeenPayRefund::where('online_payment_id', $p->id)->where('status', 'pending')->sum('amount');
    }

    /**
     * يتحقق من توقيع الإشعار: Lfeen-Signature: t=<unix>,v1=<HMAC-SHA256 لـ "t.body" بسر الإشعارات>، خلال webhook_tolerance ثانية.
     * يقبل أكثر من v1، والسر السابق خلال مهلة التبديل (Settings::webhookSecrets).
     */
    public static function validSignature(string $body, ?string $header): bool
    {
        $secrets = Settings::webhookSecrets();
        if ($secrets === [] || ! $header) {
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
        foreach ($secrets as $secret) {
            $expected = hash_hmac('sha256', $t.'.'.$body, $secret);
            if (collect($sigs)->contains(fn ($s) => hash_equals($expected, (string) $s))) {
                return true;
            }
        }

        return false;
    }
}
