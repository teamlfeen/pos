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
            throw new GatewayException((string) (data_get($data, 'configuration.products.installments.rejection_reason') ?: data_get($data, 'error') ?: 'HTTP '.$res->status()), 'tabby');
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

    private function token(): string
    {
        return (string) ($this->creds['secret_key'] ?? 'sim');
    }
}
