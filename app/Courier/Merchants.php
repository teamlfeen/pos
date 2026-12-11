<?php

namespace App\Courier;

use App\Models\CourierMerchantLink;
use App\Models\OnlineOrder;
use App\Models\Shipment;
use App\Models\ShipmentType;
use App\Shipping\ShippingException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * تجار شركة الشحن على لفين (TAS-3370، المرحلة 6): مفتاح الربط، وإنشاء الشحنة من طلب متجر التاجر مباشرة في منشأة الشركة
 * (المرسِل فرع التاجر، والمستلم من الطلب، والتحصيل من طريقة الدفع، والسعر من عقد التاجر)، ونقل حالة الشحنة إلى الطلب فور تغيّرها.
 */
final class Merchants
{
    /** حالة الشحنة لدى الشركة ← حالة الشحنة الموحدة في طلب المتجر (Carrier::STATUSES) */
    public const ORDER_STATUS = [
        'created' => 'created', 'picked_up' => 'picked_up', 'at_hub' => 'in_transit', 'in_transit' => 'in_transit',
        'ready_for_pickup' => 'in_transit', 'out_for_delivery' => 'out_for_delivery', 'delivered' => 'delivered',
        'failed' => 'failed', 'returning' => 'failed', 'returned' => 'returned', 'cancelled' => 'failed',
    ];

    /** مفتاح جديد للربط: يُعرض مرة واحدة ويُحفظ ببصمته */
    public static function issueKey(CourierMerchantLink $link): string
    {
        $key = 'lfc_'.Str::random(40);
        $link->forceFill(['key_hash' => hash('sha256', $key), 'key_hint' => substr($key, -4), 'merchant_establishment_id' => null])->save();

        return $key;
    }

    /** الربط الفعّال بالمفتاح، ويُقيَّد بمنشأة التاجر عند أول استعمال */
    public static function link(?string $key, int $merchantEstablishmentId): CourierMerchantLink
    {
        $link = filled($key) ? CourierMerchantLink::query()->where('key_hash', hash('sha256', trim($key)))->first() : null;
        if (! $link || ! $link->is_active) {
            throw new ShippingException(__('مفتاح الربط غير صحيح أو موقوف. اطلب مفتاحًا جديدًا من شركة الشحن.'));
        }
        if ($link->merchant_establishment_id && $link->merchant_establishment_id !== $merchantEstablishmentId) {
            throw new ShippingException(__('مفتاح الربط مستعمل في متجر آخر. اطلب مفتاحًا خاصًا بمتجرك من شركة الشحن.'));
        }
        if ($link->establishment_id === $merchantEstablishmentId) {
            throw new ShippingException(__('لا تُشحن طلبات الشركة بمفتاح أحد تجارها.'));
        }
        $link->forceFill(['merchant_establishment_id' => $merchantEstablishmentId, 'last_used_at' => now()])->save();

        return $link;
    }

    /** ينشئ شحنة الطلب لدى الشركة (أو يرجع شحنته المفتوحة إن وُجدت، فلا تتكرر عند إعادة المحاولة) */
    public static function ship(CourierMerchantLink $link, OnlineOrder $order, array $shipper, float $weight, float $cod): Shipment
    {
        $open = Shipment::query()->where(['establishment_id' => $link->establishment_id, 'online_order_id' => $order->id])
            ->where('status', '!=', 'cancelled')->first();
        if ($open) {
            return $open;
        }
        $na = Shipments::nationalAddress($order->address_meta['short_address'] ?? null)
            ?? (preg_match('/\b([A-Za-z]{4}\s?\d{4})\b/', (string) $order->address, $m) ? Shipments::nationalAddress($m[1]) : null);
        if (! $na) {
            throw new ShippingException(__('العنوان الوطني المختصر للعميل غير موجود في الطلب (مثل RRRD2929)، وهو إلزامي للتوصيل إلى العنوان. اطلبه من العميل وأضفه إلى عنوان الطلب.'));
        }
        $type = $link->type?->is_active ? $link->type : ShipmentType::query()->where(['establishment_id' => $link->establishment_id, 'is_active' => true])
            ->orderBy('sort')->orderBy('id')->get()->first(fn (ShipmentType $t) => $t->allows('door') && ($cod <= 0 || ! empty($t->config()['cod'])));
        if (! $type) {
            throw new ShippingException(__('لا نوع شحن متاحًا لدى شركة الشحن لهذا الطلب. تواصل معها.'));
        }

        try {
            $shipment = Shipments::create($link->establishment, [
                'shipment_type_id' => $type->id, 'party_id' => $link->party_id, 'reference' => $order->number, 'method' => 'door',
                'sender_name' => $shipper['name'], 'sender_phone' => $shipper['phone'] ?: '-', 'sender_city' => $shipper['city'] ?: '-', 'sender_address' => $shipper['address'] ?: null,
                'receiver_name' => $order->customer_name, 'receiver_phone' => $order->customer_phone, 'receiver_city' => (string) $order->city,
                'receiver_district' => $order->address_meta['district'] ?? null, 'receiver_national_address' => $na, 'receiver_address' => $order->address,
                'contents' => __('طلب :number', ['number' => $order->number]), 'declared_value' => (float) $order->total, 'cod_amount' => $cod,
                'pieces' => [['weight' => $weight]],
            ]);
        } catch (ValidationException $e) {
            throw new ShippingException(collect($e->errors())->flatten()->first());
        }
        $shipment->forceFill(['online_order_id' => $order->id])->save();

        return $shipment;
    }

    /** شحنة التاجر برقم بوليصتها (لا تُقرأ شحنات تاجر آخر) */
    public static function shipment(CourierMerchantLink $link, string $number): Shipment
    {
        return Shipment::query()->where(['establishment_id' => $link->establishment_id, 'party_id' => $link->party_id, 'number' => $number])->first()
            ?? throw new ShippingException(__('الشحنة :awb غير موجودة لدى شركة الشحن.', ['awb' => $number]));
    }

    /** أحداث الشحنة بصيغة تتبع طلب المتجر */
    public static function events(Shipment $s): array
    {
        return $s->events()->with('point')->orderBy('id')->get()->map(fn ($e) => array_filter([
            'at' => $e->created_at?->toIso8601String(),
            'text' => __(Shipment::STATUSES[$e->status] ?? $e->status).($e->note ? ' — '.$e->note : ''),
            'city' => $e->point?->city,
        ], fn ($v) => $v !== null))->all();
    }

    /** ينقل حالة الشحنة إلى طلب المتجر فور تغيّرها (بدل الاستطلاع) */
    public static function syncOrder(Shipment $s): void
    {
        $order = $s->online_order_id ? OnlineOrder::find($s->online_order_id) : null;
        if (! $order || $order->awb !== $s->number) {
            return;
        }
        $order->forceFill([
            'shipment_status' => self::ORDER_STATUS[$s->status] ?? $order->shipment_status,
            'shipment_events' => self::events($s), 'tracked_at' => now(),
        ])->save();
    }
}
