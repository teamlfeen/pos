<?php

namespace App\Delivery;

use App\Models\DeliveryChannel;
use App\Models\DeliveryOrder;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * الربط المباشر بصيغة لفين الموحدة (docs/DELIVERY.md): تنفذها المنصة أو فريق التكامل فيها أو أي وسيط.
 * الوارد: {event: order.created|order.cancelled, order: {...}} موقّعًا في X-Lfeen-Signature (والقديمة X-Sabeel-Signature مقبولة) (HMAC-SHA256 للجسم بسر الحساب، hex).
 * الصادر إلى callback_url بالتوقيع نفسه: order.status، وstore.pause، وitems.availability.
 */
class DirectConnector implements Connector
{
    public function authentic(Request $request, DeliveryChannel $channel): bool
    {
        $secret = $channel->credential('secret');
        $sig = (string) ($request->header('X-Lfeen-Signature') ?? $request->header('X-Sabeel-Signature'));

        return $secret !== null && $sig !== '' && hash_equals(hash_hmac('sha256', $request->getContent(), $secret), strtolower($sig));
    }

    public function parse(array $p): array
    {
        $o = (array) ($p['order'] ?? []);
        $lines = array_map(fn ($i) => [
            'external_id' => (string) ($i['id'] ?? $i['sku'] ?? ''), 'name' => (string) ($i['name'] ?? ''), 'quantity' => (float) ($i['quantity'] ?? 1),
            'price' => round((float) ($i['price'] ?? 0), 2), 'remark' => isset($i['notes']) ? mb_substr((string) $i['notes'], 0, 200) : null,
        ], array_values((array) ($o['items'] ?? [])));
        $subtotal = round(array_sum(array_map(fn ($l) => $l['price'] * $l['quantity'], $lines)), 2);

        return [
            'event' => match ($p['event'] ?? null) { 'order.created' => 'order', 'order.cancelled' => 'cancel', default => 'ignore' },
            'id' => (string) ($o['id'] ?? ''),
            'display_id' => (string) ($o['number'] ?? $o['id'] ?? ''),
            'store_ref' => isset($o['store_id']) ? (string) $o['store_id'] : null,
            'customer_name' => $o['customer']['name'] ?? null,
            'customer_phone' => $o['customer']['phone'] ?? null,
            'address' => $o['address'] ?? null,
            'notes' => $o['notes'] ?? null,
            'lines' => $lines,
            'subtotal' => $subtotal,
            'discount' => round((float) ($o['discount'] ?? 0), 2),
            'delivery_fee' => round((float) ($o['delivery_fee'] ?? 0), 2),
            'total' => round((float) ($o['total'] ?? $subtotal), 2),
            'paid' => (bool) ($o['paid'] ?? true),
            'pickup_at' => ! empty($o['pickup_at']) ? Carbon::parse($o['pickup_at']) : null,
            'prep_minutes' => isset($o['prep_minutes']) ? (int) $o['prep_minutes'] : null,
        ];
    }

    public function status(DeliveryOrder $order, string $status, ?string $reason = null): void
    {
        $this->send($order->channel, ['event' => 'order.status', 'order_id' => $order->external_id, 'status' => $status, 'reason' => $reason,
            'prep_minutes' => $status === 'accepted' ? $order->prep_minutes : null, 'pickup_at' => $status === 'accepted' ? $order->pickup_at?->toIso8601String() : null]);
    }

    public function pause(DeliveryChannel $channel, ?CarbonInterface $until): void
    {
        $this->send($channel, ['event' => 'store.pause', 'store_id' => $channel->store_ref, 'paused' => $until !== null, 'until' => $until?->toIso8601String()]);
    }

    public function snooze(DeliveryChannel $channel, array $refs, bool $out, ?CarbonInterface $until = null): void
    {
        if ($refs) {
            $this->send($channel, ['event' => 'items.availability', 'store_id' => $channel->store_ref, 'items' => array_values($refs), 'available' => ! $out, 'until' => $out ? $until?->toIso8601String() : null]);
        }
    }

    /** بلا رابط رد: المنصة لا تستقبل الحالات (تُدار من لوحتها) */
    private function send(DeliveryChannel $channel, array $body): void
    {
        $url = $channel->credential('callback_url');
        if (! $url) {
            return;
        }
        $json = json_encode(array_filter($body, fn ($v) => $v !== null), JSON_UNESCAPED_UNICODE);
        $r = Http::timeout(10)->withHeaders(['X-Lfeen-Signature' => hash_hmac('sha256', $json, (string) $channel->credential('secret'))])
            ->withBody($json, 'application/json')->post($url);
        if (! $r->successful()) {
            throw new RuntimeException(__('ردّت المنصة بالرمز :code.', ['code' => $r->status()]));
        }
    }
}
