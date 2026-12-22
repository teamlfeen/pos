<?php

namespace App\Integrations\Stores;

use App\Models\StoreIntegration;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * واجهة سلة للتجار (docs.salla.dev): OAuth بـ Custom Mode على accounts.salla.sa، وكل طلب يحمل
 * Authorization: Bearer <access_token>. التوكن يعيش 14 يومًا، وrefresh token يُستخدم مرة واحدة فقط.
 */
class SallaClient implements ProductSource, StoreProvider
{
    public function configured(): bool
    {
        return filled(config('services.salla.client_id')) && filled(config('services.salla.client_secret'));
    }

    /** التوكن قصير (14 يومًا)، فيُجدد قبل انتهائه بثلاثة أيام */
    public function refreshWithinDays(): int
    {
        return 3;
    }

    public function authorizeUrl(string $state, string $redirect): string
    {
        return rtrim(config('services.salla.oauth_url'), '/').'/oauth2/auth?'.http_build_query([
            'client_id' => config('services.salla.client_id'),
            'redirect_uri' => $redirect,
            'response_type' => 'code',
            'scope' => 'offline_access', // بدونه لا يصل refresh token
            'state' => $state,
        ]);
    }

    public function exchange(string $code, string $redirect): array
    {
        return $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect, 'scope' => 'offline_access']);
    }

    /** كل تجديد يصدر refresh token جديدًا ويلغي القديم، فتُحفظ المجموعة كلها */
    public function refresh(StoreIntegration $integration, string $redirect): array
    {
        return $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $integration->credentials['refresh_token'] ?? '', 'redirect_uri' => $redirect]);
    }

    public function store(array $credentials): array
    {
        $res = Http::timeout(20)->acceptJson()->withToken($credentials['access_token'] ?? '')
            ->get(rtrim(config('services.salla.oauth_url'), '/').'/oauth2/user/info')->throw()->json();
        $merchant = $res['data']['merchant'] ?? [];

        return ['id' => isset($merchant['id']) ? (string) $merchant['id'] : null, 'name' => $merchant['name'] ?? null];
    }

    public function subscribe(StoreIntegration $integration, string $url): void
    {
        foreach (['order.created', 'order.status.updated', 'order.payment.updated', 'order.cancelled'] as $event) {
            $this->api($integration->credentials)->post('/webhooks/subscribe', [
                'name' => config('app.name').' '.$event, 'event' => $event, 'url' => $url, 'version' => 2,
            ])->throw();
        }
    }

    /**
     * الكمية المطلقة حسب SKU (mode=overwrite)، لأن النظام هو مصدر المخزون والطلبات المحجوزة مخصومة منه.
     *
     * @param  array<int, array{sku: string, quantity: float}>  $items
     */
    public function pushStock(StoreIntegration $integration, array $items): void
    {
        foreach (array_chunk($items, 50) as $chunk) {
            $this->api($integration->credentials)->post('/products/quantities/bulk', ['products' => array_map(fn ($i) => [
                'identifer_type' => 'sku', // الإملاء كما في وثائق سلة
                'identifer' => $i['sku'],
                'quantity' => max(0, (int) floor($i['quantity'])),
                'mode' => 'overwrite',
                'unlimited_quantity' => false,
            ], $chunk)])->throw();
        }
    }

    /** مع سر الـ webhook من لوحة الشركاء تُفحص X-Salla-Signature (HMAC-SHA256 للجسم) */
    public function authentic(Request $request): bool
    {
        $secret = config('services.salla.webhook_secret');
        if (blank($secret)) {
            return true; // الرمز السري في الرابط يكفي
        }
        $signature = (string) $request->header('X-Salla-Signature');

        return $signature !== '' && hash_equals(hash_hmac('sha256', $request->getContent(), $secret), $signature);
    }

    /** طلب سلة (من الـ webhook) بالشكل الموحد. الأحداث غير أحداث الطلب تُرجع id فارغًا فتُتجاهل */
    public function order(array $payload): array
    {
        $event = (string) ($payload['event'] ?? 'order.created');
        $o = str_starts_with($event, 'order.') ? ($payload['data'] ?? []) : [];
        $o = $o['order'] ?? $o;
        $slug = $o['status']['slug'] ?? 'under_review';
        $method = $o['payment_method'] ?? '';
        $ship = $o['shipping'] ?? [];
        $address = $ship['address'] ?? ($o['shipments'][0]['ship_to'] ?? []);
        $customer = $o['customer'] ?? [];
        $phone = ($customer['mobile_code'] ?? '').($customer['mobile'] ?? '');

        return [
            'id' => (string) ($o['id'] ?? ''),
            'number' => (string) ($o['reference_id'] ?? $o['id'] ?? ''),
            'status' => match (true) {
                in_array($event, ['order.cancelled', 'order.deleted'], true) || in_array($slug, ['canceled', 'cancelled', 'restored', 'restoring'], true) => 'cancelled',
                in_array($slug, ['delivered', 'completed'], true) => 'delivered',
                default => 'open',
            },
            // التحويل البنكي «بانتظار المراجعة» حتى يؤكد التاجر الإيصال، والدفع عند الاستلام لم يُدفع بعد
            'paid' => ! ($o['is_pending_payment'] ?? false) && $method !== 'cod' && ! in_array($slug, ['payment_pending', 'under_review'], true),
            'customer_name' => trim(($customer['first_name'] ?? '').' '.($customer['last_name'] ?? '')) ?: 'عميل سلة',
            'customer_phone' => ltrim($phone, '+'),
            'delivery' => empty($o['pickup_branch']) && empty($ship['pickup_branch']) && ($ship['type'] ?? 'shipment') !== 'pickup',
            'address' => collect([$address['city'] ?? null, $address['shipping_address'] ?? ($address['address_line'] ?? null)])->filter()->map(fn ($s) => trim($s))->implode('، ') ?: null,
            'shipping' => (float) ($o['amounts']['shipping_cost']['amount'] ?? 0),
            'total' => round((float) ($o['amounts']['total']['amount'] ?? 0), 2),
            'lines' => array_map(function ($i) {
                $qty = (float) ($i['quantity'] ?? 0);
                $total = (float) ($i['amounts']['total']['amount'] ?? 0);
                $unit = $qty > 0 && $total > 0 ? $total / $qty
                    : (float) ($i['amounts']['price_without_tax']['amount'] ?? 0) + (float) ($i['amounts']['tax']['amount']['amount'] ?? 0);

                return [
                    'sku' => (string) ($i['sku'] ?? ($i['product']['sku'] ?? '')),
                    'name' => (string) ($i['name'] ?? ''),
                    'quantity' => $qty,
                    'price' => round($unit, 4), // سعر الوحدة شاملًا الضريبة بعد خصم السطر
                ];
            }, $o['items'] ?? []),
        ];
    }

    /**
     * منتجات سلة (GET /products، 50 في الصفحة) بحقول قالب الاستيراد: السعر الحالي (المخفّض إن وُجد) والسعر قبل الخصم،
     * والكمية أو «بلا إدارة مخزون» للكمية غير المحدودة، وروابط الصور، وأول تصنيف والباقي إضافية. المخفي في سلة يُستورد موقوفًا.
     */
    public function products(StoreIntegration $integration, int $page): array
    {
        $res = $this->api($integration->credentials)->get('/products', ['page' => $page, 'per_page' => 50])->throw()->json();
        $amount = fn ($v) => is_array($v) ? (float) ($v['amount'] ?? 0) : (float) $v;
        $num = fn (float $v) => $v > 0 ? rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') : '';
        $items = [];
        foreach ($res['data'] ?? [] as $p) {
            $regular = $amount($p['regular_price'] ?? ($p['price'] ?? 0));
            $sale = $amount($p['sale_price'] ?? 0);
            $price = $sale > 0 && ($regular <= 0 || $sale < $regular) ? $sale : ($amount($p['price'] ?? 0) ?: $regular);
            $cats = collect($p['categories'] ?? [])->pluck('name')->filter()->values();
            $images = collect($p['images'] ?? [])->pluck('url')->prepend($p['main_image'] ?? null)->filter(fn ($u) => is_string($u) && str_starts_with($u, 'https://'))->unique()->take(8);
            $unlimited = (bool) ($p['unlimited_quantity'] ?? false);
            $items[] = [
                'name' => trim((string) ($p['name'] ?? '')),
                'sku' => trim((string) ($p['sku'] ?? '')),
                'barcode' => trim((string) ($p['gtin'] ?? ($p['mpn'] ?? ''))),
                'price' => $num($price),
                'compare_price' => $regular > $price ? $num($regular) : '',
                'cost' => $num($amount($p['cost_price'] ?? 0)),
                'quantity' => $unlimited ? '' : (string) max(0, (int) ($p['quantity'] ?? 0)),
                'stock_managed' => $unlimited ? 'لا' : 'نعم',
                'category' => (string) ($cats->first() ?? ''),
                'extra_categories' => $cats->slice(1)->implode(' | '),
                'images' => $images->implode(' | '),
                'description' => trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", (string) ($p['description'] ?? ''))))),
                'weight' => ($w = (float) ($p['weight'] ?? 0)) > 0 ? $num(($p['weight_type'] ?? 'kg') === 'g' ? $w / 1000 : $w) : '',
                'is_active' => ($p['status'] ?? 'sale') === 'hidden' ? 'لا' : 'نعم',
            ];
        }

        return ['items' => $items, 'pages' => max(1, (int) ($res['pagination']['totalPages'] ?? 1))];
    }

    private function token(array $data): array
    {
        $res = Http::asForm()->acceptJson()->timeout(20)->post(rtrim(config('services.salla.oauth_url'), '/').'/oauth2/token', $data + [
            'client_id' => config('services.salla.client_id'),
            'client_secret' => config('services.salla.client_secret'),
        ]);
        if (! $res->successful() || empty($res['access_token'])) {
            throw new RuntimeException('رفضت سلة طلب الربط: '.($res['error_description'] ?? $res['message'] ?? $res['error'] ?? $res->status()));
        }

        return [
            'credentials' => ['access_token' => $res['access_token'], 'refresh_token' => $res['refresh_token'] ?? null],
            'expires_at' => now()->addSeconds((int) ($res['expires_in'] ?? 1209600)),
        ];
    }

    private function api(array $credentials): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.salla.api_url'), '/'))->timeout(30)->acceptJson()
            ->withToken($credentials['access_token'] ?? '')->withHeaders(['Accept-Language' => 'ar']);
    }
}
