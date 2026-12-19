<?php

namespace App\Shipping;

use App\Models\OnlineOrder;

/** شركة بلا ربط آلي بعد: الموظف ينشئ البوليصة في موقع الشركة ويكتب رقمها، ويحدّث الحالة بنفسه */
class Manual extends Carrier
{
    public function automatic(): bool
    {
        return false;
    }

    public function create(OnlineOrder $order): array
    {
        throw new ShippingException(__('اكتب رقم البوليصة من موقع :name.', ['name' => $this->carrier->displayName()]));
    }

    public function track(string $awb): array
    {
        return ['status' => null, 'events' => []];
    }
}
