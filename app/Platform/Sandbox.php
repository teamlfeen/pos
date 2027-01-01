<?php

namespace App\Platform;

use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\User;

/**
 * حساب التجربة (طلب حسن 07/12، TAS-3182): المنشأة التجريبية (TAS-3043) وحسابات روابط المعاينة (TAS-3176) وحسابات العرض (TAS-3060)،
 * وكلها is_demo. لا يخرج منها شيء إلى شخص حقيقي: لا رسالة نصية ولا مكالمة (Outbox) ولا بريد ولا إشعار بريدي،
 * وكل رمز تحقق فيها CODE ويظهر في الشاشة نفسها.
 */
final class Sandbox
{
    public const CODE = '111111';

    public static function on(Establishment|int|null $est): bool
    {
        if ($est instanceof Establishment) {
            return (bool) $est->is_demo;
        }

        return $est !== null && (bool) Establishment::whereKey($est)->value('is_demo');
    }

    /** مستخدم منشأة تجريبية (لا مشرفو المنصة) */
    public static function user(User|PlatformAdmin|null $u): bool
    {
        return $u instanceof User && self::on($u->establishment_id);
    }
}
