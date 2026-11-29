<?php

namespace App\Support;

use Closure;

/**
 * حفظ نتيجة لطلب HTTP الواحد (في خصائص الطلب): يمنع تكرار الاستعلام نفسه بين القائمة والصفحة والصفوف،
 * ولا يبقى بعد الطلب. خارج طلبات HTTP (الطوابير والأوامر) يُحسب كل مرة حتى لا تبقى نتيجة قديمة في عامل طويل.
 */
class RequestMemo
{
    public static function remember(string $key, Closure $fn): mixed
    {
        $request = request();
        if (! $request->route()) {
            return $fn();
        }
        $key = 'memo:'.$key;
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, $fn());
        }

        return $request->attributes->get($key);
    }
}
