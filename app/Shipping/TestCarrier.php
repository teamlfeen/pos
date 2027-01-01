<?php

namespace App\Shipping;

use App\Models\OnlineOrder;

/**
 * شركة تجريبية بلا اتصال خارجي: بوليصة برقم وهمي، والتتبع يتقدم مرحلة كل مرة
 * (أُنشئت ← استلمتها ← في الطريق ← مع المندوب ← وصلت). لتجربة الدورة كاملة قبل حسابات الشركات الحقيقية.
 */
class TestCarrier extends Carrier
{
    private const STEPS = ['created', 'picked_up', 'in_transit', 'out_for_delivery', 'delivered'];

    public function create(OnlineOrder $order): array
    {
        return ['awb' => 'TST'.str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT)];
    }

    public function track(string $awb): array
    {
        $order = OnlineOrder::where('awb', $awb)->first();
        $at = array_search($order?->shipment_status ?? 'created', self::STEPS, true);
        $next = self::STEPS[min(($at === false ? 0 : $at) + 1, count(self::STEPS) - 1)];
        $events = $order?->shipment_events ?? [];
        if (($order?->shipment_status) !== $next) {
            $events[] = ['at' => now()->toIso8601String(), 'text' => self::STATUSES[$next]];
        }

        return ['status' => $next, 'events' => $events];
    }
}
