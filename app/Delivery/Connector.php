<?php

namespace App\Delivery;

use App\Models\DeliveryChannel;
use App\Models\DeliveryOrder;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/** طريقة اتصال حساب المنصة: قراءة الطلب الوارد، وإرسال الحالة والإيقاف ونفاد الصنف إلى المنصة */
interface Connector
{
    /** توقيع الطلب الوارد (فوق الرمز السري في الرابط) */
    public function authentic(Request $request, DeliveryChannel $channel): bool;

    /**
     * الطلب بالصيغة الموحدة. event: order = طلب جديد، cancel = ألغته المنصة، ignore = إشعار لا يخص الطلبات.
     *
     * @return array{event: 'order'|'cancel'|'ignore', id: string, display_id: string, store_ref: ?string, customer_name: ?string, customer_phone: ?string,
     *     address: ?string, notes: ?string, lines: list<array{external_id: string, name: string, quantity: float, price: float, remark: ?string}>,
     *     subtotal: float, discount: float, delivery_fee: float, total: float, paid: bool, pickup_at: ?CarbonInterface, prep_minutes: ?int}
     */
    public function parse(array $payload): array;

    /** حالة الطلب إلى المنصة: accepted (مع وقت الاستلام)، ready، completed، rejected، cancelled */
    public function status(DeliveryOrder $order, string $status, ?string $reason = null): void;

    /** إيقاف استقبال الطلبات حتى وقت (null = استئناف) */
    public function pause(DeliveryChannel $channel, ?CarbonInterface $until): void;

    /** @param  list<string>  $refs  رموز الأصناف لدى المنصة: $out = نفدت حتى $until، أو عادت متاحة */
    public function snooze(DeliveryChannel $channel, array $refs, bool $out, ?CarbonInterface $until = null): void;
}
