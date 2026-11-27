<?php

namespace App\Integrations\Stores;

use App\Models\StoreIntegration;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/** مزود متجر خارجي (زد، سلة): الربط، والـ webhooks، ودفع المخزون، وقراءة الطلب */
interface StoreProvider
{
    /** بيانات التطبيق (client id/secret) موجودة في الإعدادات */
    public function configured(): bool;

    /** يُجدد التوكن إذا بقي على انتهائه أقل من هذا العدد من الأيام */
    public function refreshWithinDays(): int;

    public function authorizeUrl(string $state, string $redirect): string;

    /** @return array{credentials: array, expires_at: CarbonInterface} */
    public function exchange(string $code, string $redirect): array;

    /** @return array{credentials: array, expires_at: CarbonInterface} */
    public function refresh(StoreIntegration $integration, string $redirect): array;

    /** @return array{id: ?string, name: ?string} */
    public function store(array $credentials): array;

    public function subscribe(StoreIntegration $integration, string $url): void;

    /** @param  array<int, array{sku: string, quantity: float}>  $items */
    public function pushStock(StoreIntegration $integration, array $items): void;

    /** توقيع الـ webhook من المزود (فوق الرمز السري في الرابط) */
    public function authentic(Request $request): bool;

    /**
     * @return array{id: string, number: string, status: 'open'|'cancelled'|'delivered', paid: bool, customer_name: string, customer_phone: string,
     *     delivery: bool, address: ?string, shipping: float, total: float, lines: list<array{sku: string, name: string, quantity: float, price: float}>}
     */
    public function order(array $payload): array;
}
