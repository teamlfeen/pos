<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * throttle:N,M بعدّاد لكل مسار (BUG-3999). في Laravel كل حد غير مسمى بلا بادئة يتشارك عدّادًا واحدًا للمستخدم (أو لعنوان IP)
 * مهما اختلف المسار، فإرسال السلة إلى شاشة العميل وفحص السعر (240 في الدقيقة) كانا يملآن عدّاد «ربط شاشة العميل» (20)
 * والنقد والقسائم (30)، فتُرفض بـ «Too Many Attempts». الحدود المسماة (RateLimiter::for) لا تمر من هنا.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();

        return sha1(parent::resolveRequestSignature($request).'|'.($route?->getName() ?? $route?->uri() ?? ''));
    }
}
