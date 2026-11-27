<?php

namespace App\Integrations\Stores;

use App\Models\StoreIntegration;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * واجهة زد للتجار (docs.zid.sa): OAuth بـ authorization code، وكل طلب يحمل
 * Authorization: Bearer <authorization> وX-Manager-Token: <access_token>.
 */
class ZidClient implements StoreProvider
{
    public function configured(): bool
    {
        return filled(config('services.zid.client_id')) && filled(config('services.zid.client_secret'));
    }

    public function refreshWithinDays(): int
    {
        return 14;
    }

    /** زد لا توقّع الـ webhook، فالرمز السري في الرابط هو التحقق */
    public function authentic(Request $request): bool
    {
        return true;
    }

    public function authorizeUrl(string $state, string $redirect): string
    {
        return rtrim(config('services.zid.oauth_url'), '/').'/oauth/authorize?'.http_build_query([
            'client_id' => config('services.zid.client_id'),
            'redirect_uri' => $redirect,
            'response_type' => 'code',
            'state' => $state,
        ]);
    }

    public function exchange(string $code, string $redirect): array
    {
        return $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect]);
    }

    /** التجديد يُرجع مجموعة جديدة كاملة ويلغي refresh token القديم، فتُحفظ كلها معًا */
    public function refresh(StoreIntegration $integration, string $redirect): array
    {
        return $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $integration->credentials['refresh_token'] ?? '', 'redirect_uri' => $redirect]);
    }

    public function store(array $credentials): array
    {
        $res = $this->api($credentials)->get('/managers/account/profile')->throw()->json();
        $store = $res['user']['store'] ?? [];

        return ['id' => isset($store['id']) ? (string) $store['id'] : null, 'name' => $store['title'] ?? null];
    }

    public function subscribe(StoreIntegration $integration, string $url): void
    {
        foreach (['order.create', 'order.status.update'] as $event) {
            $this->api($integration->credentials, $integration)->post('/managers/webhooks', [
                'event' => $event, 'target_url' => $url, 'original_id' => 'sabeel-pos-'.$integration->id,
            ])->throw();
        }
    }

    /** @param  array<int, array{sku: string, quantity: float}>  $items  حتى 50 صنفًا في الطلب كما توصي زد */
    public function pushStock(StoreIntegration $integration, array $items): void
    {
        foreach (array_chunk($items, 50) as $chunk) {
            $this->api($integration->credentials, $integration)->patch('/products/', array_map(
                fn ($i) => ['sku' => $i['sku'], 'quantity' => max(0, (int) floor($i['quantity'])), 'is_infinite' => false], $chunk,
            ))->throw();
        }
    }

    /** طلب زد (من الـ webhook) بالشكل الموحد */
    public function order(array $payload): array
    {
        $o = $payload['order'] ?? $payload;
        $status = $o['order_status']['code'] ?? ($o['status'] ?? 'new');

        return [
            'id' => (string) ($o['id'] ?? ''),
            'number' => (string) ($o['code'] ?? $o['id'] ?? ''),
            'status' => match ($status) {
                'cancelled', 'canceled' => 'cancelled', 'delivered' => 'delivered', default => 'open'
            },
            'paid' => ($o['payment_status'] ?? '') === 'paid',
            'customer_name' => $o['customer']['name'] ?? 'عميل زد',
            'customer_phone' => (string) ($o['customer']['mobile'] ?? ''),
            'delivery' => ($o['shipping']['method']['code'] ?? 'delivery') !== 'pickup',
            'address' => collect([$o['shipping']['address']['city']['name'] ?? null, $o['shipping']['address']['formatted_address'] ?? ($o['shipping']['address']['street'] ?? null)])->filter()->implode('، ') ?: null,
            'shipping' => (float) ($o['shipping']['method']['cost']['value'] ?? ($o['shipping_fee'] ?? 0)),
            'total' => round((float) ($o['order_total'] ?? 0), 2),
            'lines' => array_map(fn ($p) => [
                'sku' => (string) ($p['sku'] ?? ''),
                'name' => (string) ($p['name'] ?? ''),
                'quantity' => (float) ($p['quantity'] ?? 0),
                'price' => round((float) ($p['price'] ?? 0), 4), // سعر الوحدة شاملًا الضريبة
            ], $o['products'] ?? []),
        ];
    }

    private function token(array $data): array
    {
        $res = Http::asForm()->timeout(20)->post(rtrim(config('services.zid.oauth_url'), '/').'/oauth/token', $data + [
            'client_id' => config('services.zid.client_id'),
            'client_secret' => config('services.zid.client_secret'),
        ]);
        if (! $res->successful() || empty($res['authorization']) || empty($res['access_token'])) {
            throw new RuntimeException('رفضت زد طلب الربط: '.($res['message'] ?? $res['error_description'] ?? $res->status()));
        }

        return [
            'credentials' => ['authorization' => $res['authorization'], 'access_token' => $res['access_token'], 'refresh_token' => $res['refresh_token'] ?? null],
            'expires_at' => now()->addSeconds((int) ($res['expires_in'] ?? 0)),
        ];
    }

    private function api(array $credentials, ?StoreIntegration $integration = null): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.zid.api_url'), '/'))->timeout(30)->acceptJson()
            ->withToken($credentials['authorization'] ?? '')
            ->withHeaders(array_filter([
                'X-Manager-Token' => $credentials['access_token'] ?? '',
                'Accept-Language' => 'ar',
                'Role' => 'Manager',
                'Store-Id' => $integration?->external_store_id,
            ]));
    }
}
