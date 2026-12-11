<?php

namespace App\Shipping;

use App\Models\ShippingCarrier;

/** شركات الشحن المدعومة: code => [الاسم، السائق، حقول الاعتماد (key => التسمية)، رابط التتبع العام] */
final class Carriers
{
    public const LIST = [
        'smsa' => ['سمسا إكسبريس', Smsa::class, ['api_key' => 'مفتاح الواجهة (API Key)'], 'https://www.smsaexpress.com/sa/ar/trackingdetails?tracknumbers={awb}'],
        'aramex' => ['أرامكس', Aramex::class, [
            'username' => 'اسم المستخدم', 'password' => 'كلمة المرور', 'account_number' => 'رقم الحساب',
            'account_pin' => 'الرقم السري للحساب (PIN)', 'account_entity' => 'الكيان (مثل RUH)', 'account_country' => 'رمز الدولة (SA)',
        ], 'https://www.aramex.com/sa/ar/track/results?ShipmentNumber={awb}'],
        // شحن لفين (TAS-2858): طرود بحساب المنصة، بلا مفاتيح للمتجر
        PlatformTorod::CODE => ['شحن لفين (شركات شحن متعددة)', PlatformTorod::class, [], null],
        'torod' => ['طرود (شركات شحن متعددة)', Torod::class, ['client_id' => 'معرّف العميل (Client ID)', 'client_secret' => 'المفتاح السري (Client Secret)'], null],
        'spl' => ['سبل (البريد السعودي)', Manual::class, [], 'https://splonline.com.sa/ar/shipment-tracking/?tid={awb}'],
        'jt' => ['جي آند تي إكسبريس', Manual::class, [], 'https://www.jtexpress.sa/trajectoryQuery?waybillNo={awb}'],
        // شركة شحن تعمل على لفين (TAS-3370): مفتاح الربط من لوحة الشركة، والشحنة تُنشأ في منشأتها مباشرة
        LfeenCourier::CODE => ['شركة شحن على لفين', LfeenCourier::class, ['link_key' => 'مفتاح الربط من شركة الشحن'], null],
        'test' => ['شركة شحن تجريبية', TestCarrier::class, [], null],
    ];

    public static function driver(ShippingCarrier $carrier): Carrier
    {
        $class = self::LIST[$carrier->code][1] ?? Manual::class;

        return new $class($carrier);
    }

    /** أسعار شركات الشحن الفعلية تظهر للعميل في إتمام الطلب (بدل سعر المتجر الثابت) */
    public static function live(ShippingCarrier $carrier): bool
    {
        return $carrier->code === PlatformTorod::CODE;
    }

    public static function name(string $code): string
    {
        return self::LIST[$code][0] ?? $code;
    }
}
