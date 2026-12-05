<?php

namespace App\Payments;

use App\Models\OnlinePayment;
use Illuminate\Support\Str;

/**
 * تمارا: POST /checkout → صفحة التقسيط، ثم GET /orders/{id} (approved) → POST /orders/{id}/authorise → POST /payments/capture.
 * الوثائق: https://docs.tamara.co
 */
class Tamara extends Bnpl
{
    public const URLS = ['live' => 'https://api.tamara.co', 'test' => 'https://api-sandbox.tamara.co'];

    public function key(): string
    {
        return 'tamara';
    }

    public static function fields(): array
    {
        return ['token'];
    }

    public function start(OnlinePayment $p, array $order): array
    {
        $name = preg_split('/\s+/u', trim($order['name'])) ?: ['-'];
        $first = $name[0];
        $last = count($name) > 1 ? implode(' ', array_slice($name, 1)) : $first;
        $total = ['amount' => (float) self::money((float) $p->amount), 'currency' => $p->currency];
        $res = $this->http($this->token())->post($this->url().'/checkout', [
            'order_reference_id' => $p->merchant_reference,
            'order_number' => $p->merchant_reference,
            'total_amount' => $total,
            'description' => $p->merchant_reference,
            'country_code' => 'SA',
            'payment_type' => 'PAY_BY_INSTALMENTS',
            'instalments' => 3,
            'locale' => app()->getLocale() === 'en' ? 'en_US' : 'ar_SA',
            'items' => array_map(fn ($i) => [
                'reference_id' => $i['sku'], 'type' => 'Physical', 'name' => $i['name'], 'sku' => $i['sku'], 'quantity' => max(1, (int) ceil($i['quantity'])),
                'total_amount' => ['amount' => (float) self::money($i['price'] * $i['quantity']), 'currency' => $p->currency],
            ], $order['items']),
            'consumer' => array_filter(['first_name' => Str::limit($first, 50, ''), 'last_name' => Str::limit($last, 50, ''), 'phone_number' => self::intlPhone($order['phone']), 'email' => $order['email'] ?? null]),
            'shipping_address' => ['first_name' => Str::limit($first, 50, ''), 'last_name' => Str::limit($last, 50, ''), 'line1' => $order['address'] ?: '-', 'city' => $order['city'] ?: '-', 'country_code' => 'SA'],
            'tax_amount' => ['amount' => 0, 'currency' => $p->currency],
            'shipping_amount' => ['amount' => 0, 'currency' => $p->currency],
            'merchant_url' => ['success' => $order['success'], 'failure' => $order['failure'], 'cancel' => $order['cancel'], 'notification' => $order['notify']],
        ]);
        $data = $res->json() ?? [];
        if (! $res->successful() || empty($data['order_id']) || empty($data['checkout_url'])) {
            throw new GatewayException((string) (data_get($data, 'message') ?: 'HTTP '.$res->status()), in_array($res->status(), [401, 403], true) ? 'AUTH' : 'tamara');
        }

        return [(string) $data['order_id'], (string) $data['checkout_url']];
    }

    public function confirm(OnlinePayment $p, ?string $id = null): array
    {
        $id = $p->gateway_id ?: $id; // رقم الطلب لدى تمارا محفوظ من الجلسة، فلا يُقبل غيره من رابط المتصفح
        if (! $id) {
            return ['status' => 'pending', 'id' => null, 'message' => null, 'amount' => null];
        }
        $res = $this->http($this->token())->get($this->url().'/orders/'.rawurlencode($id));
        $data = $res->json() ?? [];
        if (! $res->successful() || ($data['order_reference_id'] ?? null) !== $p->merchant_reference) {
            return ['status' => $res->status() === 404 ? 'failed' : 'pending', 'id' => $id, 'message' => 'Order not found', 'amount' => null];
        }
        $status = strtolower((string) ($data['status'] ?? ''));
        $amount = (float) data_get($data, 'total_amount.amount', 0);
        if ($status === 'approved') {
            $auth = $this->http($this->token())->post($this->url().'/orders/'.rawurlencode($id).'/authorise');
            $status = $auth->successful() ? strtolower((string) ($auth->json('status') ?? 'authorised')) : 'approved';
        }
        if (in_array($status, ['authorised', 'authorized'], true)) {
            $cap = $this->http($this->token())->post($this->url().'/payments/capture', [
                'order_id' => $id, 'total_amount' => ['amount' => (float) self::money((float) $p->amount), 'currency' => $p->currency],
                'shipping_info' => ['shipped_at' => now()->toIso8601String(), 'shipping_company' => 'store'],
            ]);
            $status = $cap->successful() ? 'fully_captured' : $status;
        }

        return match ($status) {
            'fully_captured', 'partially_captured' => ['status' => 'paid', 'id' => $id, 'message' => null, 'amount' => $amount],
            'declined', 'expired', 'canceled', 'cancelled' => ['status' => 'failed', 'id' => $id, 'message' => $status, 'amount' => null],
            default => ['status' => 'pending', 'id' => $id, 'message' => $status, 'amount' => null],
        };
    }

    public function refund(OnlinePayment $p, float $amount, string $reason): bool
    {
        if (! $p->gateway_id) {
            return false;
        }

        return $this->http($this->token())->post($this->url().'/payments/simple-refund/'.rawurlencode($p->gateway_id), [
            'total_amount' => ['amount' => (float) self::money($amount), 'currency' => $p->currency], 'comment' => $reason,
        ])->successful();
    }

    public function check(string $webhookUrl, ?string $webhookSecret): array
    {
        // تمارا تستقبل رابط الإشعار مع كل طلب (merchant_url.notification)، فيكفي التحقق من الرمز
        $res = $this->http($this->token())->get($this->url().'/checkout/payment-types', ['country' => 'SA', 'currency' => 'SAR']);
        if (in_array($res->status(), [401, 403], true)) {
            return ['ok' => false, 'message' => __('رفضت :provider رمز الواجهة. تأكد أنه لبيئة :env.', ['provider' => __('تمارا'), 'env' => ! empty($this->creds['live']) ? __('الإنتاج') : __('التجربة')])];
        }
        if (! $res->successful()) {
            return ['ok' => false, 'message' => __('تعذّر الاتصال بـ:provider (:code). حاول بعد قليل.', ['provider' => __('تمارا'), 'code' => $res->status()])];
        }
        if (blank($this->creds['notification_key'] ?? null)) {
            return ['ok' => false, 'message' => __('الرمز صحيح، وينقص مفتاح الإشعارات (Notification Key) للتحقق من إشعارات :provider.', ['provider' => __('تمارا')])];
        }

        return ['ok' => true, 'message' => null];
    }

    /** إشعار تمارا يحمل tamaraToken (JWT بخوارزمية HS256 موقّع بمفتاح الإشعارات) في الرابط أو في Authorization */
    public function authentic(\Illuminate\Http\Request $request): bool
    {
        $key = (string) ($this->creds['notification_key'] ?? '');
        $jwt = (string) ($request->query('tamaraToken') ?: $request->bearerToken());
        $parts = explode('.', $jwt);
        if ($key === '' || count($parts) !== 3) {
            return false;
        }
        $b64 = fn (string $v) => base64_decode(strtr($v, '-_', '+/').str_repeat('=', (4 - strlen($v) % 4) % 4), true);
        $head = json_decode((string) $b64($parts[0]), true);
        $claims = json_decode((string) $b64($parts[1]), true);
        $sig = $b64($parts[2]);
        if (($head['alg'] ?? null) !== 'HS256' || ! is_array($claims) || $sig === false
            || ! hash_equals(hash_hmac('sha256', $parts[0].'.'.$parts[1], $key, true), $sig)) {
            return false;
        }

        return ! isset($claims['exp']) || (int) $claims['exp'] >= time() - 60;
    }

    private function url(): string
    {
        return self::URLS[! empty($this->creds['live']) ? 'live' : 'test'];
    }

    private function token(): string
    {
        return (string) ($this->creds['token'] ?? 'sim');
    }
}
