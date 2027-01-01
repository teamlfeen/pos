<?php

namespace App\Shipping;

use App\Courier\Merchants;
use App\Courier\Shipments;
use App\Models\OnlineOrder;
use App\Models\Shipment;

/**
 * شركة شحن تعمل على لفين (TAS-3370، المرحلة 6): التاجر يضع مفتاح الربط من الشركة، فتُنشأ الشحنة في منشأتها مباشرة بلا واجهة
 * خارجية، والسعر من عقده لديها، وحالتها تصل الطلب فور تغيّرها (Merchants::syncOrder) ويقرؤها التتبع من القاعدة نفسها.
 */
class LfeenCourier extends Carrier
{
    public const CODE = 'lfeen_courier';

    private function merchantLink(): \App\Models\CourierMerchantLink
    {
        return Merchants::link($this->cred('link_key'), (int) $this->carrier->establishment_id);
    }

    public function create(OnlineOrder $order): array
    {
        $s = Merchants::ship($this->merchantLink(), $order, $this->shipper($order), $this->weight($order), $this->cod($order));

        return ['awb' => $s->number, 'cost' => $s->price, 'service' => $s->establishment->displayName()];
    }

    public function track(string $awb): array
    {
        $s = Merchants::shipment($this->merchantLink(), $awb);

        return ['status' => Merchants::ORDER_STATUS[$s->status] ?? null, 'events' => Merchants::events($s)];
    }

    public function cancellable(): bool
    {
        return true;
    }

    public function cancel(OnlineOrder $order): void
    {
        $s = Merchants::shipment($this->merchantLink(), (string) $order->awb);
        if ($s->status !== 'created') {
            throw new ShippingException(__('استلمت شركة الشحن الطلب، فلا تُلغى الشحنة من هنا — تواصل معها.'));
        }
        Shipments::advance($s, 'cancelled', note: __('ألغاها التاجر'));
    }

    public function trackingUrl(string $awb): ?string
    {
        $token = Shipment::query()->where('number', $awb)->value('token');

        return $token ? route('shipment.track', $token) : null;
    }
}
