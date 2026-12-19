<?php

namespace App\Support;

/** يمنع توجيه اتصالات الخادم إلى شبكته الداخلية (SSRF): على الإنتاج يجب أن يحل الاسم إلى عناوين عامة فقط */
class PublicHost
{
    public static function allows(?string $host): bool
    {
        if (! app()->environment('production')) {
            return true;
        }
        if (! $host) {
            return false;
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        return $ips && collect($ips)->every(fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
    }
}
