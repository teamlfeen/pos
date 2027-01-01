<?php

namespace App\Payments\LfeenPayments;

use App\Payments\HyperPay;
use App\Payments\Simulator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * نيات الدفع في محاكي Lfeen Payments (TAS-2851 المرحلة 3، والمسارات النهائية TAS-3040): /payment_intents و/payment_intents/{id}/cancel
 * و/refunds (بـ payment_intent؛ pending إذا ضُبط mock.refund_pending، ثم يحسمه settleRefund). النية تبدأ requires_payment ومعها checkout_url (صفحة الدفع لدى لفين، ومحاكاتها LfeenMockCheckoutController)،
 * وبعد إدخال البطاقة processing لمدة confirm_seconds ثم succeeded، أو failed. وتنتهي expired بعد expires_in بلا دفع.
 * المبالغ بالهللة كما في حدود المنشأة. يرجع [status, body] أو null إن لم يكن المسار من مساراته.
 */
class MockPayments
{
    /** طريقة الدفع → القدرة المطلوبة في المنشأة */
    public const METHODS = ['mada' => 'mada', 'card' => 'card', 'apple_pay' => 'apple_pay', 'tabby' => 'tabby', 'tamara' => 'tamara'];

    /** بطاقات المحاكي: آخر أربعة أرقام → سبب الرفض، وما عداها ينجح */
    public const DECLINES = ['0002' => ['card_declined', 'Your card was declined.'], '9995' => ['insufficient_funds', 'Your card has insufficient funds.']];

    private const PREFIX = 'lfeenpay:mock:pay:';

    public function __construct(private string $clientId) {}

    /** @return array{0:int,1:array}|null */
    public function route(string $method, string $path, array $json): ?array
    {
        $seg = explode('/', $path);
        if ($seg[0] === 'refunds' && count($seg) === 1 && $method === 'POST') {
            return $this->refund($json);
        }
        if ($seg[0] === 'webhook_endpoint') {
            return $this->webhookEndpoint($method, $seg[1] ?? null, $json);
        }
        if ($seg[0] !== 'payment_intents') {
            return null;
        }
        if (count($seg) === 1) {
            return $method === 'POST' ? $this->create($json) : null;
        }
        $p = $this->find($seg[1]);
        if (! $p) {
            return [404, $this->errorBody('resource_missing', 'No such payment intent.', 'invalid_request_error')];
        }

        return match (true) {
            count($seg) === 2 && $method === 'GET' => [200, $this->present($p)],
            ($seg[2] ?? '') === 'cancel' && count($seg) === 3 && $method === 'POST' => $this->cancel($p),
            default => null,
        };
    }

    /** ما تعرضه صفحة التحقق للدفعة التي تنتظره، أو null */
    public static function verification(string $id): ?array
    {
        $p = self::get($id);
        if (! $p || $p['status'] !== 'requires_payment' || ! isset($p['verify'])) {
            return null;
        }
        $bnpl = in_array($p['method'], ['tabby', 'tamara'], true);
        $digits = $p['verify']['card'];
        $brand = $p['method'] === 'mada' || in_array(substr($digits, 0, 6), HyperPay::madaBins(), true) ? 'mada' : (in_array($digits[0], ['5', '2'], true) ? 'mastercard' : 'visa');

        return ['amount' => $p['amount'] / 100, 'bnpl' => $bnpl, 'last4' => $bnpl ? null : substr($digits, -4), 'brand' => $bnpl ? null : $brand, 'code' => $p['verify']['otp']];
    }

    /** الدفعة كما هي الآن (لصفحة الدفع المحاكية)، أو null */
    public static function get(string $id): ?array
    {
        $p = Cache::get(self::PREFIX.$id);

        return is_array($p) ? (new self($p['client']))->advance($p) : null;
    }

    /**
     * قرار الدافع في صفحة الدفع المحاكية: pay (برقم البطاقة) ينقله إلى صفحة التحقق (3-D Secure للبطاقة، ورمز الجوال
     * لتابي وتمارا؛ Apple Pay يتحقق في الجهاز)، ثم verify برمز التحقق أو back للرجوع إلى صفحة الدفع (TAS-3036)،
     * أو cancel. يرجع العنوان التالي، أو null إن لم تعد الدفعة تنتظر الدافع.
     */
    public static function decide(string $id, string $action, ?string $cardNumber = null, ?string $code = null): ?string
    {
        $p = self::get($id);
        if (! $p || $p['status'] !== 'requires_payment') {
            return $p ? ($p['status'] === 'canceled' ? $p['cancel_url'] : $p['return_url']) : null;
        }
        $self = new self($p['client']);
        if ($action === 'cancel') {
            $p['status'] = 'canceled';
            $p['canceled_at'] = now()->utc()->toIso8601ZuluString();
            $self->save($p);

            return $p['cancel_url'] ?: $p['return_url'];
        }
        $bnpl = in_array($p['method'], ['tabby', 'tamara'], true);
        if ($action === 'pay' && $p['method'] !== 'apple_pay') {
            $p['verify'] = ['card' => preg_replace('/\D/', '', (string) $cardNumber) ?: '4111111111111111', 'otp' => Simulator::otp()];
            $self->save($p);

            return route('store.lfp.mock.verify', $id);
        }
        if (in_array($action, ['verify', 'back'], true) && ! isset($p['verify'])) {
            return route('store.lfp.mock', $id);
        }
        if ($action === 'back') {
            unset($p['verify']);
            $self->save($p);

            return route('store.lfp.mock', $id);
        }
        if ($action === 'verify') {
            $cardNumber = $p['verify']['card'];
            $passed = hash_equals($p['verify']['otp'], (string) $code);
            unset($p['verify']);
            if (! $passed) {
                return $self->decline($p, ['authentication_failed', 'The verification code is incorrect.']);
            }
            $action = 'pay';
        }
        $digits = preg_replace('/\D/', '', (string) $cardNumber) ?: '4111111111111111';
        $last4 = substr($digits, -4);
        $decline = $bnpl ? ($action === 'decline' ? ['bnpl_rejected', 'The customer was not approved for this plan.'] : null) : (self::DECLINES[$last4] ?? null);
        $p['payment_method_details'] = $bnpl ? ['type' => $p['method'], 'brand' => null, 'last4' => null, 'wallet' => null] : [
            'type' => $p['method'] === 'apple_pay' ? 'apple_pay' : 'card',
            'brand' => $p['method'] === 'mada' || in_array(substr($digits, 0, 6), HyperPay::madaBins(), true) ? 'MADA' : (in_array($digits[0], ['5', '2'], true) ? 'MASTER' : 'VISA'),
            'last4' => $last4, 'wallet' => $p['method'] === 'apple_pay' ? 'apple_pay' : null,
        ];
        if ($decline) {
            return $self->decline($p, $decline);
        }
        $p['status'] = 'processing';
        $p['confirm_at'] = now()->addSeconds((int) config('lfeenpay.mock.confirm_seconds', 3))->getTimestamp();
        $self->save($p);

        return $p['return_url'].(str_contains($p['return_url'], '?') ? '&' : '?').'payment_intent='.$p['id'];
    }

    /**
     * رفض البنك أو التحقق (TAS-3423 لدى لفين): تبقى الدفعة requires_payment ومعها last_payment_error وattempts_remaining،
     * ويعود الدافع إلى صفحة الدفع نفسها ليجرّب بطاقة أخرى، حتى mock.max_attempts رفضًا فتصير failed وتعود إلى return_url.
     */
    private function decline(array $p, array $error): string
    {
        $p['attempts'] = ($p['attempts'] ?? 0) + 1;
        $left = max(0, (int) config('lfeenpay.mock.max_attempts', 3) - $p['attempts']);
        $p['last_payment_error'] = ['code' => $error[0], 'message' => $error[1]];
        if ($left > 0) {
            $p['attempts_remaining'] = $left;
            $this->save($p);

            return route('store.lfp.mock', $p['id']);
        }
        $p['status'] = 'failed';
        $p['attempts_remaining'] = 0;
        [$p['failure_code'], $p['failure_message']] = $error;
        $this->save($p);

        return $p['return_url'].(str_contains($p['return_url'], '?') ? '&' : '?').'payment_intent='.$p['id'];
    }

    private function create(array $in): array
    {
        foreach (['merchant', 'amount', 'currency', 'method', 'merchant_reference', 'return_url'] as $k) {
            if (blank($in[$k] ?? null)) {
                return $this->invalid($k, 'The '.$k.' parameter is required.');
            }
        }
        $m = (new MockMerchants($this->clientId))->find((string) $in['merchant']);
        if (! $m) {
            return [404, $this->errorBody('resource_missing', 'No such merchant: '.$in['merchant'], 'invalid_request_error')];
        }
        if (! isset(self::METHODS[$in['method']])) {
            return $this->invalid('method', 'Unsupported payment method.');
        }
        if (! in_array($in['channel'] ?? null, ['online', 'pos', 'link'], true)) {
            return $this->invalid('channel', 'channel must be online, pos or link.');
        }
        if ($m['status'] !== 'active') {
            return [422, $this->errorBody('merchant_not_active', 'The merchant cannot accept payments yet.', 'invalid_request_error')];
        }
        $cap = $m['capabilities'][self::METHODS[$in['method']]] ?? null;
        if ((is_array($cap) ? ($cap['status'] ?? null) : $cap) !== 'active') {
            return [422, $this->errorBody('capability_inactive', 'The '.$in['method'].' capability is not active for this merchant.', 'invalid_request_error', ['param' => 'method'])];
        }
        if (! is_int($in['amount']) || $in['amount'] < 100) {
            return $this->invalid('amount', 'The amount must be an integer of at least 100 halalas.');
        }
        if ($in['amount'] > (int) ($m['limits']['per_transaction'] ?? PHP_INT_MAX)) {
            return [422, $this->errorBody('amount_too_large', 'The amount exceeds the merchant per-transaction limit.', 'invalid_request_error', ['param' => 'amount'])];
        }
        if (strtoupper((string) $in['currency']) !== 'SAR') {
            return $this->invalid('currency', 'Only SAR is supported.');
        }
        $id = 'pi_'.Str::lower(Str::random(20));
        $ttl = max(300, min(86400, (int) ($in['expires_in'] ?? 1800)));
        $p = [
            'id' => $id, 'client' => $this->clientId, 'merchant' => $m['id'], 'amount' => $in['amount'], 'amount_refunded' => 0,
            'currency' => 'SAR', 'method' => $in['method'], 'channel' => $in['channel'], 'status' => 'requires_payment', 'merchant_reference' => (string) $in['merchant_reference'],
            'description' => $in['description'] ?? null, 'return_url' => (string) $in['return_url'], 'cancel_url' => $in['cancel_url'] ?? null,
            'customer' => $in['customer'] ?? null, 'metadata' => $in['metadata'] ?? null, 'payment_method_details' => null,
            'failure_code' => null, 'failure_message' => null, 'created_at' => now()->utc()->toIso8601ZuluString(),
            'expires_at' => now()->addSeconds($ttl)->utc()->toIso8601ZuluString(), 'paid_at' => null, 'canceled_at' => null, 'refunds' => [],
        ];
        $this->save($p);

        return [201, $this->present($p)];
    }

    private function cancel(array $p): array
    {
        if ($p['status'] === 'canceled') {
            return [200, $this->present($p)];
        }
        if ($p['status'] !== 'requires_payment') {
            return [409, $this->errorBody('payment_intent_not_cancelable', 'Only a payment intent awaiting the customer can be canceled (status: '.$p['status'].').', 'invalid_request_error')];
        }
        $p['status'] = 'canceled';
        $p['canceled_at'] = now()->utc()->toIso8601ZuluString();
        $this->save($p);

        return [200, $this->present($p)];
    }

    private function refund(array $in): array
    {
        if (blank($in['payment_intent'] ?? null)) {
            return [400, $this->errorBody('parameter_missing', 'payment_intent is required.', 'invalid_request', ['param' => 'payment_intent'])];
        }
        if (isset($in['reason']) && ! in_array($in['reason'], Payments::REFUND_REASONS, true)) {
            return $this->invalid('reason', 'reason must be requested_by_customer, duplicate, fraudulent or other.');
        }
        $p = $this->find((string) $in['payment_intent']);
        if (! $p) {
            return [404, $this->errorBody('resource_missing', 'No such payment intent.', 'not_found', ['param' => 'payment_intent'])];
        }
        if (! in_array($p['status'], ['succeeded', 'partially_refunded'], true)) {
            return [409, $this->errorBody('payment_intent_not_refundable', 'Only a succeeded payment intent can be refunded.', 'invalid_request')];
        }
        if (collect($p['refunds'])->contains('status', 'pending')) {
            return [409, $this->errorBody('refund_pending', 'A refund for this payment intent is still pending.', 'invalid_request')];
        }
        $amount = $in['amount'] ?? ($p['amount'] - $p['amount_refunded']);
        if (! is_int($amount) || $amount < 1 || $amount > $p['amount'] - $p['amount_refunded']) {
            return $this->invalid('amount', 'The refund amount exceeds what is left on the payment intent.');
        }
        $pending = (bool) config('lfeenpay.mock.refund_pending');
        $r = ['object' => 'refund', 'id' => 're_'.Str::lower(Str::random(20)), 'payment_intent' => $p['id'], 'amount' => $amount, 'currency' => 'SAR',
            'status' => $pending ? 'pending' : 'succeeded', 'reason' => $in['reason'] ?? null, 'failure_message' => null, 'created_at' => now()->utc()->toIso8601ZuluString()];
        $p['refunds'][] = $r;
        $pending || $p = $this->refunded($p, $amount);
        $this->save($p);

        return [201, $r];
    }

    /**
     * يحسم استردادًا معلقًا كما يفعل لفين، ويرجع جسم الحدث refund.succeeded أو refund.failed الذي يُرسل للإشعار (للاختبارات).
     *
     * @return array{id: string, type: string, livemode: bool, created_at: string, data: array{object: array}}|null
     */
    public static function settleRefund(string $refundId, bool $succeeded = true): ?array
    {
        foreach (Cache::get(self::PREFIX.'index', []) as $id) {
            $p = Cache::get(self::PREFIX.$id);
            foreach ((array) ($p['refunds'] ?? []) as $i => $r) {
                if ($r['id'] !== $refundId || $r['status'] !== 'pending') {
                    continue;
                }
                $self = new self($p['client']);
                $r['status'] = $succeeded ? 'succeeded' : 'failed';
                $r['failure_message'] = $succeeded ? null : 'The bank declined the refund.';
                $p['refunds'][$i] = $r;
                $succeeded && $p = $self->refunded($p, $r['amount']);
                $self->save($p);

                return ['id' => 'evt_'.Str::lower(Str::random(20)), 'type' => 'refund.'.$r['status'], 'livemode' => false,
                    'created_at' => now()->utc()->toIso8601ZuluString(), 'data' => ['object' => $r]];
            }
        }

        return null;
    }

    private function refunded(array $p, int $amount): array
    {
        $p['amount_refunded'] += $amount;
        $p['status'] = $p['amount_refunded'] >= $p['amount'] ? 'refunded' : 'partially_refunded';

        return $p;
    }

    /** رابط الإشعارات: GET، وPUT {url} (السر في الرد عند أول تسجيل)، وrotate_secret، وtest (الحدث webhook.ping) */
    private function webhookEndpoint(string $method, ?string $action, array $in): ?array
    {
        $key = self::PREFIX.'webhook:'.$this->clientId;
        $w = Cache::get($key, ['url' => null, 'secret' => null, 'previous_secret_expires_at' => null]);
        $present = fn (array $w, array $extra = []) => ['object' => 'webhook_endpoint', 'url' => $w['url'], 'enabled' => $w['url'] !== null,
            'secret_hint' => $w['secret'] ? 'whsec_…'.substr($w['secret'], -4) : null, 'previous_secret_expires_at' => $w['previous_secret_expires_at']] + $extra;
        if ($action === null && $method === 'GET') {
            return [200, $present($w)];
        }
        if ($action === null && $method === 'PUT') {
            $url = (string) ($in['url'] ?? '');
            $host = (string) parse_url($url, PHP_URL_HOST);
            if (! str_starts_with($url, 'https://') || parse_url($url, PHP_URL_PORT) || ! str_contains($host, '.') || strlen($url) > 500) {
                return [422, $this->errorBody('webhook_url_invalid', 'url must be an https link on the default port to a public host name (at most 500 characters).', 'invalid_request', ['param' => 'url'])];
            }
            $first = $w['secret'] === null;
            $w['url'] = $url;
            $first && $w['secret'] = 'whsec_'.Str::random(32);
            Cache::forever($key, $w);

            return [200, $present($w, $first ? ['secret' => $w['secret']] : [])];
        }
        if ($w['url'] === null && $method === 'POST' && in_array($action, ['rotate_secret', 'test'], true)) {
            return [409, $this->errorBody('webhook_not_configured', 'Set a webhook url first.', 'invalid_request', ['param' => 'url'])];
        }
        if ($action === 'rotate_secret' && $method === 'POST') {
            $w['secret'] = 'whsec_'.Str::random(32);
            $w['previous_secret_expires_at'] = now()->addDay()->utc()->toIso8601ZuluString();
            Cache::forever($key, $w);

            return [200, $present($w, ['secret' => $w['secret']])];
        }
        if ($action === 'test' && $method === 'POST') {
            return [200, ['object' => 'webhook_test', 'event' => 'webhook.ping', 'url' => $w['url'], 'delivered' => true]];
        }

        return null;
    }

    /** الحالات التي يحسمها الوقت: انتهاء صفحة الدفع، وتأكيد processing */
    private function advance(array $p): array
    {
        if ($p['status'] === 'requires_payment' && now()->greaterThan($p['expires_at'])) {
            $p['status'] = 'expired';
            $this->save($p);
        } elseif ($p['status'] === 'processing' && now()->getTimestamp() >= ($p['confirm_at'] ?? 0)) {
            $p['status'] = 'succeeded';
            $p['paid_at'] = now()->utc()->toIso8601ZuluString();
            $p['authorization_code'] = (string) random_int(100000, 999999);
            $p['rrn'] = now()->format('ymd').random_int(100000, 999999);
            $this->save($p);
        }

        return $p;
    }

    private function present(array $p): array
    {
        return [
            'object' => 'payment_intent', 'id' => $p['id'], 'livemode' => false, 'merchant' => $p['merchant'], 'status' => $p['status'],
            'amount' => $p['amount'], 'amount_refunded' => $p['amount_refunded'], 'currency' => $p['currency'], 'method' => $p['method'],
            'merchant_reference' => $p['merchant_reference'], 'channel' => $p['channel'] ?? null, 'description' => $p['description'], 'checkout_url' => in_array($p['status'], ['requires_payment'], true) ? route('store.lfp.mock', $p['id']) : null,
            'payment_method_details' => $p['payment_method_details'] === null ? null : $p['payment_method_details'] + ['authorization_code' => $p['authorization_code'] ?? null], 'rrn' => $p['rrn'] ?? null,
            'failure_code' => $p['failure_code'], 'failure_message' => $p['failure_message'],
            'last_payment_error' => $p['last_payment_error'] ?? null, 'attempts_remaining' => $p['attempts_remaining'] ?? null, 'metadata' => $p['metadata'] ?? (object) [],
            'created_at' => $p['created_at'], 'expires_at' => $p['expires_at'], 'paid_at' => $p['paid_at'], 'canceled_at' => $p['canceled_at'],
        ];
    }

    private function find(string $id): ?array
    {
        $p = Cache::get(self::PREFIX.$id);

        return is_array($p) && $p['client'] === $this->clientId ? $this->advance($p) : null;
    }

    private function save(array $p): void
    {
        Cache::put(self::PREFIX.$p['id'], $p, now()->addDays(30));
        $index = Cache::get(self::PREFIX.'index', []);
        in_array($p['id'], $index, true) || Cache::put(self::PREFIX.'index', array_slice([...$index, $p['id']], -500), now()->addDays(30));
    }

    private function invalid(string $param, string $message): array
    {
        return [422, $this->errorBody('parameter_invalid', $message, 'invalid_request_error', ['param' => $param])];
    }

    private function errorBody(string $code, string $message, string $type, array $extra = []): array
    {
        return ['error' => ['type' => $type, 'code' => $code, 'message' => $message] + $extra];
    }
}
