<?php

namespace App\Payments;

use App\Models\OnlinePayment;

/**
 * تابي (API v2): POST /checkout → صفحة التقسيط، ثم GET /payments/{id} (AUTHORIZED) والتحصيل POST /payments/{id}/captures.
 * الوثائق: https://docs.tabby.ai
 */
class Tabby extends Bnpl
{
    public const URL = 'https://api.tabby.ai/api/v2';

    public function key(): string
    {
        return 'tabby';
    }

    public static function fields(): array
    {
        return ['secret_key', 'merchant_code'];
    }

    public function start(OnlinePayment $p, array $order): array
    {
        $res = $this->http($this->token())->post(self::URL.'/checkout', [
            'payment' => [
                'amount' => self::money((float) $p->amount),
                'currency' => $p->currency,
                'description' => $p->merchant_reference,
                'buyer' => array_filter(['name' => $order['name'], 'phone' => self::intlPhone($order['phone']), 'email' => $order['email'] ?? null]),
                'shipping_address' => ['city' => $order['city'] ?: '-', 'address' => $order['address'] ?: '-', 'zip' => '00000'],
                'order' => [
                    'reference_id' => $p->merchant_reference,
                    'shipping_amount' => self::money((float) ($order['shipping'] ?? 0)),
                    'items' => array_map(fn ($i) => ['title' => $i['name'], 'reference_id' => $i['sku'], 'quantity' => max(1, (int) ceil($i['quantity'])), 'unit_price' => self::money($i['price']), 'category' => 'general'], $order['items']),
                ],
            ],
            'lang' => app()->getLocale() === 'en' ? 'en' : 'ar',
            'merchant_code' => $this->creds['merchant_code'] ?? 'sim',
            'merchant_urls' => ['success' => $order['success'], 'cancel' => $order['cancel'], 'failure' => $order['failure']],
        ]);
        $data = $res->json() ?? [];
        $url = data_get($data, 'configuration.available_products.installments.0.web_url');
        if (! $res->successful() || ($data['status'] ?? null) !== 'created' || ! $url) {
            throw new GatewayException((string) (data_get($data, 'configuration.products.installments.rejection_reason') ?: data_get($data, 'error') ?: 'HTTP '.$res->status()), in_array($res->status(), [401, 403], true) ? 'AUTH' : 'tabby');
        }

        return [(string) data_get($data, 'payment.id'), $url];
    }

    public function confirm(OnlinePayment $p, ?string $id = null): array
    {
        $id = $p->gateway_id ?: $id;
        if (! $id) {
            return ['status' => 'pending', 'id' => null, 'message' => null, 'amount' => null];
        }
        $res = $this->http($this->token())->get(self::URL.'/payments/'.rawurlencode($id));
        $data = $res->json() ?? [];
        if (! $res->successful() || data_get($data, 'order.reference_id') !== $p->merchant_reference) {
            return ['status' => $res->status() === 404 ? 'failed' : 'pending', 'id' => $id, 'message' => 'Payment not found', 'amount' => null];
        }
        $status = strtoupper((string) ($data['status'] ?? ''));
        $amount = (float) ($data['amount'] ?? 0);
        if ($status === 'AUTHORIZED') {
            $cap = $this->http($this->token())->post(self::URL.'/payments/'.rawurlencode($id).'/captures', ['amount' => self::money((float) $p->amount)]);
            $status = $cap->successful() ? strtoupper((string) ($cap->json('status') ?? 'CLOSED')) : 'AUTHORIZED';
        }

        return match ($status) {
            'CLOSED', 'CAPTURED' => ['status' => 'paid', 'id' => $id, 'message' => null, 'amount' => $amount],
            'REJECTED', 'EXPIRED' => ['status' => 'failed', 'id' => $id, 'message' => $status, 'amount' => null],
            default => ['status' => 'pending', 'id' => $id, 'message' => $status, 'amount' => null],
        };
    }

    public function refund(OnlinePayment $p, float $amount, string $reason): bool
    {
        if (! $p->gateway_id) {
            return false;
        }

        return $this->http($this->token())->post(self::URL.'/payments/'.rawurlencode($p->gateway_id).'/refunds', ['amount' => self::money($amount), 'reason' => $reason])->successful();
    }

    /** اسم الترويسة التي ترسلها تابي مع كل إشعار بالقيمة السرية المسجّلة للمتجر */
    public const WEBHOOK_HEADER = 'X-Webhook-Secret';

    public const WEBHOOKS_URL = 'https://api.tabby.ai/api/v1/webhooks';

    public function check(string $webhookUrl, ?string $webhookSecret): array
    {
        $http = $this->http($this->token())->withHeaders(['X-Merchant-Code' => (string) ($this->creds['merchant_code'] ?? 'sim')]);
        $res = $http->get(self::WEBHOOKS_URL);
        if (in_array($res->status(), [401, 403], true)) {
            return ['ok' => false, 'message' => __('رفضت :provider المفتاح السري أو رمز التاجر.', ['provider' => __('تابي')])];
        }
        if (! $res->successful()) {
            return ['ok' => false, 'message' => __('تعذّر الاتصال بـ:provider (:code). حاول بعد قليل.', ['provider' => __('تابي'), 'code' => $res->status()])];
        }
        if ($webhookSecret === null) { // حساب المنصة: فحص المفاتيح وحده، وإشعاراتها تُتحقق بسؤال تابي عن الدفعة
            return ['ok' => true, 'message' => null];
        }
        // رابط المتجر مسجّل بالسر نفسه؟ وإلا يُسجَّل (أو يُحدَّث) ليصل كل تغيير في حالة الدفعة
        $hook = collect((array) $res->json())->first(fn ($h) => ($h['url'] ?? null) === $webhookUrl);
        $body = ['url' => $webhookUrl, 'is_test' => empty($this->creds['live']), 'header' => ['title' => self::WEBHOOK_HEADER, 'value' => (string) $webhookSecret]];
        $saved = $hook && data_get($hook, 'header.value') === $webhookSecret ? $hook
            : ($hook ? $http->put(self::WEBHOOKS_URL.'/'.rawurlencode((string) $hook['id']), $body) : $http->post(self::WEBHOOKS_URL, $body))->json();
        if (empty($saved['id'])) {
            return ['ok' => false, 'message' => __('المفاتيح صحيحة، لكن تعذّر تسجيل رابط الإشعارات لدى :provider.', ['provider' => __('تابي')])];
        }

        return ['ok' => true, 'message' => null, 'webhook_id' => (string) $saved['id']];
    }

    public function authentic(\Illuminate\Http\Request $request): bool
    {
        $secret = (string) ($this->creds['webhook_secret'] ?? '');

        return $secret !== '' && hash_equals($secret, (string) $request->header(self::WEBHOOK_HEADER));
    }

    private function token(): string
    {
        return (string) ($this->creds['secret_key'] ?? 'sim');
    }
}
