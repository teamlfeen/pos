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
        'spl' => ['سبل (البريد السعودي)', Manual::class, [], 'https://splonline.com.sa/ar/shipment-tracking/?tid={awb}'],
        'jt' => ['جي آند تي إكسبريس', Manual::class, [], 'https://www.jtexpress.sa/trajectoryQuery?waybillNo={awb}'],
        // شركات فعلية تُشحن عبر حساب المنصة أو برقم البوليصة يدويًا (TAS-3388)
        'naqel' => ['ناقل إكسبريس', Manual::class, [], 'https://www.naqelexpress.com/ar/sa/tracking/?awb={awb}'],
        'barq' => ['برق', Manual::class, [], null],
        'thabit' => ['ثابت', Manual::class, [], null],
        'ajex' => ['أجكس', Manual::class, [], null],
        'aymakan' => ['أي مكان', Manual::class, [], 'https://aymakan.com.sa/ar/tracking/{awb}'],
        'dhl' => ['دي إتش إل', Manual::class, [], 'https://www.dhl.com/sa-ar/home/tracking.html?tracking-id={awb}'],
        'imile' => ['آي مايل', Manual::class, [], null],
        'redbox' => ['ريد بوكس', Manual::class, [], null],
        // بقية الشركات في حساب المنصة لدى طرود (طلب حسن 21/12): كلها في قائمة واحدة بأسعارها الأساسية
        'delex' => ['ديليكس', Manual::class, [], null],
        'drb' => ['درب', Manual::class, [], null],
        'yamamah' => ['اليمامة', Manual::class, [], null],
        'premium' => ['الشحن المميز', Manual::class, [], null],
        'gulfpalm' => ['نخلة الخليج', Manual::class, [], null],
        'roadlink' => ['رودلينك', Manual::class, [], null],
        'karva' => ['كارفا', Manual::class, [], null],
        'sama' => ['سما للخدمات اللوجستية', Manual::class, [], null],
        'edex' => ['إيديكس إكسبريس', Manual::class, [], null],
        'safwa' => ['صفوة الولاء', Manual::class, [], null],
        'marsal' => ['مرسال', Manual::class, [], null],
        'td' => ['تي دي لوجستكس', Manual::class, [], null],
        'judhur' => ['جذور الإتقان', Manual::class, [], null],
        'fastlo' => ['فاستلو', Manual::class, [], null],
        'prolo' => ['برولو', Manual::class, [], null],
        'massuul' => ['مسؤول', Manual::class, [], null],
        'alkhaled' => ['الخالد للنقل', Manual::class, [], null],
        // بقية حساب المنصة لدى طرود (TAS-3791). و«Torod Point» نقاط طرود نفسها، أي منصة وسيطة، فلا تُضاف
        'wepik' => ['ويبك', Manual::class, [], null],
        'pieship' => ['باي شب', Manual::class, [], null],
        'roz' => ['روز إكسبريس', Manual::class, [], null],
        'logistiq' => ['لوجستيك', Manual::class, [], null],
        'prudence' => ['برودنس', Manual::class, [], null],
        'iwexpress' => ['آي دبليو إكسبريس', Manual::class, [], null],
        // ربط سابق (قبل TAS-3388) يبقى يعمل ولا يُضاف جديدًا: المنصات الوسيطة لا تظهر شركاتٍ للتاجر ولا للعميل
        PlatformTorod::CODE => ['كل شركات الشحن المتاحة', PlatformTorod::class, [], null],
        'torod' => ['شركات شحن متعددة بحسابك', Torod::class, ['client_id' => 'معرّف العميل (Client ID)', 'client_secret' => 'المفتاح السري (Client Secret)'], null],
        // شركة شحن تعمل على لفين (TAS-3370): مفتاح الربط من لوحة الشركة، والشحنة تُنشأ في منشأتها مباشرة
        LfeenCourier::CODE => ['شركة شحن على لفين', LfeenCourier::class, ['link_key' => 'مفتاح الربط من شركة الشحن'], null],
        'test' => ['شركة شحن تجريبية', TestCarrier::class, [], null],
    ];

    /** الربط السابق: لا يُضاف جديدًا */
    public const LEGACY = [PlatformTorod::CODE, 'torod'];

    /**
     * أسماء كل شركة لدى المزودين الوسطاء (طرود وOTO) لمطابقة أسعارهم بالشركة الفعلية (TAS-3388).
     * الشركة المذكورة هنا يمكن شحنها «عبر حساب المنصة» دون عقد للتاجر.
     */
    public const MATCH = [
        'smsa' => ['smsa', 'سمسا'], 'aramex' => ['aramex', 'ارامكس'], 'spl' => ['spl', 'saudipost', 'سبل', 'البريدالسعودي'],
        'jt' => ['j&t', 'jtexpress', 'jandt', 'جياندتي', 'جيانتي'], 'naqel' => ['naqel', 'ناقل'], 'barq' => ['barq', 'برق'], 'thabit' => ['thabit', 'ثابت'],
        'ajex' => ['ajex', 'اجكس'], 'aymakan' => ['aymakan', 'ايمكان', 'ايمكان'], 'dhl' => ['dhl', 'ديتشال', 'ديإتشإل'], 'imile' => ['imile', 'ايمايل'], 'redbox' => ['redbox', 'ريدبوكس'],
        'delex' => ['delex', 'ديليكس'], 'drb' => ['drb', 'درب'], 'yamamah' => ['yamamah', 'اليمامه'], 'premium' => ['premiumshipping', 'الشحنالمميز'],
        'gulfpalm' => ['gulfpalm', 'نخلهالخليج'], 'roadlink' => ['roadlink', 'رودلينك'], 'karva' => ['karva', 'كارفا'], 'sama' => ['samalogistics', 'سمااللوجستيه'],
        'edex' => ['edexexpress', 'ايديكس'], 'safwa' => ['safwatalwala', 'صفوهالولاء'], 'marsal' => ['marsal', 'مرسال'], 'td' => ['tdlogistics', 'تيدي'],
        'judhur' => ['judhur', 'جذورالاتقان'], 'fastlo' => ['fastlo', 'فاستلو'], 'prolo' => ['prolo', 'برولو'], 'massuul' => ['massuul', 'مسؤول'], 'alkhaled' => ['alkhaled', 'الخالد'],
        'wepik' => ['wepik', 'ويبك'], 'pieship' => ['pieship', 'بايشب'], 'roz' => ['rozexpress', 'روزاكسبرس'], 'logistiq' => ['logistiq', 'لوجستيك'],
        'prudence' => ['prudence', 'برودنس'], 'iwexpress' => ['iwexpress', 'ايدبليواكسبرس'],
    ];

    /** شركات تسلّم في خزائن أو نقاط استلام لا إلى باب العميل (TAS-3774) */
    public const LOCKERS = ['redbox'];

    /** المزودون الوسطاء بحساب المنصة: يعملون خلف الكواليس، ويُختار الأرخص منهم لكل شحنة */
    public const PROVIDERS = ['torod' => PlatformTorod::class, 'oto' => PlatformOto::class];

    public static function driver(ShippingCarrier $carrier): Carrier
    {
        if ($carrier->viaPlatform()) {
            return new PlatformCompany($carrier);
        }
        if ($carrier->settings['manual'] ?? false) {
            return new Manual($carrier);
        }
        $class = self::LIST[$carrier->code][1] ?? Manual::class;

        return new $class($carrier);
    }

    /** المزودون المفعّلون الآن في لوحة المنصة */
    public static function providers(): array
    {
        return array_filter(self::PROVIDERS, fn ($cls) => $cls::enabled());
    }

    /** يمكن الشحن عبر حساب المنصة لهذه الشركة الآن */
    public static function platformReady(string $code): bool
    {
        return isset(self::MATCH[$code]) && self::providers() !== [];
    }

    /** هل اسم الخيار لدى المزود هو هذه الشركة */
    public static function matches(string $code, string $name): bool
    {
        $n = preg_replace('/[^\p{L}\p{N}&]+/u', '', strtr(mb_strtolower($name), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']));
        foreach (self::MATCH[$code] ?? [] as $k) {
            if (str_contains($n, $k)) {
                return true;
            }
        }

        return false;
    }

    /** أسعار شركات الشحن الفعلية تظهر للعميل في إتمام الطلب (بدل سعر المتجر الثابت) */
    public static function live(ShippingCarrier $carrier): bool
    {
        return $carrier->code === PlatformTorod::CODE || ($carrier->viaPlatform() && ($carrier->settings['pricing'] ?? 'live') === 'live');
    }

    /** الخيارات والسعر للعميل لشركة بالسعر الفعلي */
    public static function quote(ShippingCarrier $carrier, ?string $city, float|Load $pieces, float $subtotal, bool $cod): array
    {
        return $carrier->viaPlatform() ? PlatformCompany::quote($carrier, $city, $pieces, $subtotal, $cod) : PlatformTorod::quote($carrier, $city, $pieces, $subtotal, $cod);
    }

    /** الشحن بحساب المنصة: تكلفته تُخصم من محفظة مدفوعات المتجر وتُرد عند الإلغاء */
    public static function billed(?ShippingCarrier $carrier): bool
    {
        return $carrier && ($carrier->code === PlatformTorod::CODE || $carrier->viaPlatform());
    }

    /** للتاجر في نافذة الإضافة: الشركات الفعلية فقط */
    public static function companies(): array
    {
        return array_diff_key(self::LIST, array_flip(self::LEGACY));
    }

    public static function name(string $code): string
    {
        return self::LIST[$code][0] ?? $code;
    }

    /**
     * الشعار المحلي للشركة (TAS-3774): الشعار الرسمي (png، TAS-3791) إن وُجد، وإلا اسمها المكتوب (svg).
     * $official = true يكتفي بالرسمي، فيُقدَّم على رابط المزود ولا يُقدَّم الاسم المكتوب على شعار حقيقي منه.
     */
    public static function localLogo(string $code, bool $official = false): ?string
    {
        if (! preg_match('/^[a-z]+$/', $code)) {
            return null;
        }
        foreach ($official ? ['png'] : ['png', 'svg'] as $ext) {
            if (is_file(public_path("images/carriers/{$code}.{$ext}"))) {
                return asset("images/carriers/{$code}.{$ext}");
            }
        }

        return null;
    }
}
