<?php

namespace App\Shipping;

use App\Models\OnlineOrder;
use App\Models\ShippingCarrier;

/**
 * مصدر البوليصة (TAS-3962): شركة الشحن الفعلية التي حملتها، والمزود الوسيط (طرود، OTO) الذي أصدرها إن وُجد.
 * الربط السابق «كل شركات الشحن المتاحة» وتكامل طرود بحساب المتجر يرجعان اسم الخيار لدى طرود فتُعرف الشركة منه،
 * والشركة عبر حساب المنصة هي الشركة نفسها ومزودها من رقم الخيار «مزود:رقم»، والشركة بحساب المتجر بلا وسيط.
 */
class ShipmentSource
{
    /** @return array{0: ?string, 1: ?string} [رمز الشركة أو null إن لم تُعرف، والمزود أو null] */
    public static function of(string $code, array $settings, ?string $service, ?string $courierId): array
    {
        if (in_array($code, Carriers::LEGACY, true)) {
            return [BaseRates::codeFor((string) $service), 'torod'];
        }
        if (($settings['via'] ?? 'own') === 'platform' && isset(Carriers::MATCH[$code])) {
            $p = explode(':', (string) $courierId, 2)[0];

            return [$code, isset(Carriers::PROVIDERS[$p]) ? $p : null];
        }

        return [$code, null];
    }

    /** يُكتب على الطلب عند إصدار البوليصة، وتكلفة المزود قبل سعر المنصة المعلن (PlatformCompany) */
    public static function fill(OnlineOrder $o, ShippingCarrier $carrier, array $res): void
    {
        [$o->shipping_company, $o->shipping_provider] = self::of($carrier->code, (array) $carrier->settings, $o->carrier_service, $o->courier_id);
        $o->provider_cost = $o->shipping_provider && ($carrier->code === PlatformTorod::CODE || $carrier->viaPlatform())
            ? ($res['provider_cost'] ?? $res['cost'] ?? null) : null;
    }

    /** اسم الشركة الفعلية للعرض، وإلا اسم الخيار كما أرجعه المزود، وإلا اسم الطريقة */
    public static function name(OnlineOrder $o): string
    {
        if ($o->shipping_company && isset(Carriers::LIST[$o->shipping_company]) && ! in_array($o->shipping_company, Carriers::LEGACY, true)) {
            return __(Carriers::name($o->shipping_company));
        }
        if ($o->carrier && in_array($o->carrier->code, Carriers::LEGACY, true)) {
            return $o->carrier_service ?: __('شركة شحن');
        }

        return $o->carrier?->displayName() ?? ($o->carrier_name ?: '—');
    }

    /** اسم المزود الوسيط للمنصة */
    public static function providerName(string $p): string
    {
        return (app()->isLocale('en') ? ['torod' => 'Torod', 'oto' => 'OTO'] : ['torod' => 'طرود', 'oto' => 'OTO'])[$p] ?? $p;
    }
}
