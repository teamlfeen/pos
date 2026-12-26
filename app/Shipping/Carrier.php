<?php

namespace App\Shipping;

use App\Models\OnlineOrder;
use App\Models\ShippingCarrier;

/**
 * واجهة موحدة لشركة شحن: السعر، وإنشاء البوليصة، والتتبع. لكل شركة سائق (driver) يرث هذا الصنف،
 * والسعر للعميل من جدول المتجر لكل شركة (أساسي + لكل كجم زائد، ومجاني فوق حد).
 */
abstract class Carrier
{
    /** حالات الشحنة الموحدة */
    public const STATUSES = [
        'created' => 'أُنشئت البوليصة',
        'picked_up' => 'استلمتها شركة الشحن',
        'in_transit' => 'في الطريق',
        'out_for_delivery' => 'مع مندوب الشحن',
        'delivered' => 'وصلت للعميل',
        'returned' => 'مرتجعة',
        'failed' => 'تعذّر التسليم',
    ];

    public const FINAL = ['delivered', 'returned'];

    public function __construct(protected readonly ShippingCarrier $carrier) {}

    /** هل تُنشأ البوليصة من واجهة الشركة (وإلا يكتب الموظف رقمها) */
    public function automatic(): bool
    {
        return true;
    }

    /**
     * إنشاء الشحنة لدى الشركة.
     *
     * @return array{awb:string, label?:?string, label_url?:?string}  label = محتوى PDF
     */
    abstract public function create(OnlineOrder $order): array;

    /** @return array{status:?string, events:list<array{at:?string, text:string, city?:?string}>} */
    abstract public function track(string $awb): array;

    /**
     * أسعار شركات الشحن للطلب لدى المجمِّع (طرود)؛ null = الشركة نفسها بلا خيارات.
     *
     * @return list<array{id:string, name:string, rate:float, cod_fee:float, eta:?string, logo:?string}>|null
     */
    public function quotes(OnlineOrder $order): ?array
    {
        return null;
    }

    /** شركة الشحن المختارة من الأسعار لإنشاء البوليصة التالية (null = حسب إعداد المتجر) */
    protected ?string $service = null;

    public function choose(?string $service): static
    {
        $this->service = filled($service) ? $service : null;

        return $this;
    }

    /** هل تُلغى الشحنة لدى الشركة من هنا */
    public function cancellable(): bool
    {
        return false;
    }

    public function cancel(OnlineOrder $order): void
    {
        throw new ShippingException(__('إلغاء الشحنة غير متاح لدى هذه الشركة — ألغها من موقعها.'));
    }

    /** رابط التتبع العام لدى الشركة */
    public function trackingUrl(string $awb): ?string
    {
        $tpl = Carriers::LIST[$this->carrier->code][3] ?? null;

        return $tpl ? str_replace('{awb}', rawurlencode($awb), $tpl) : null;
    }

    protected function cred(string $key, ?string $default = null): ?string
    {
        $v = $this->carrier->credentials[$key] ?? null;

        return filled($v) ? (string) $v : $default;
    }

    /** بيانات المرسل: الفرع الذي يُجهَّز منه الطلب */
    protected function shipper(OnlineOrder $order): array
    {
        $order->loadMissing('branch.establishment', 'store');
        $b = $order->branch;
        $a = $b->sellerAddress();

        return [
            'name' => $b->establishment->displayName(),
            'phone' => (string) ($order->store->phone ?: ($b->phone ?: $b->establishment->phone)),
            'city' => (string) ($a['city'] ?? ''),
            'address' => \App\Models\Branch::addressLine($a),
        ];
    }

    protected function weight(OnlineOrder $order): float
    {
        return max(0.1, (float) ($order->weight ?: $this->carrier->weightFor(Load::of($order->items()->get(['product_id', 'product_unit_id', 'quantity'])->toArray()))));
    }

    /** الدفع عند الاستلام: الشركة تحصّل قيمة الطلب ما لم يُدفع إلكترونيًا */
    protected function cod(OnlineOrder $order): float
    {
        return $order->dueOnDelivery(); // بعد العربون الإلكتروني: الباقي (TAS-2878)
    }
}
