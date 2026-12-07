<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * «تذكرني» يتمدد مع الاستخدام: من يعود خلال مدته (auth.guards.*.remember، 90 يومًا) يبقى داخلًا، وتبدأ المدة من جديد.
 * يُعاد كوكي التذكر بقيمته نفسها عند الدخول به بعد انتهاء الجلسة، ومرة في اليوم على الأكثر أثناء الجلسة.
 */
class RenewRememberCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (['web', 'platform'] as $name) {
            $guard = Auth::guard($name);
            $value = $request->cookies->get($guard->getRecallerName());
            if (! is_string($value) || $value === '' || ! $guard->check()) {
                continue;
            }
            $key = 'remember_renewed.'.$name;
            if (! $guard->viaRemember() && $request->session()->get($key, 0) > now()->subDay()->getTimestamp()) {
                continue;
            }
            $guard->getCookieJar()->queue($guard->getCookieJar()->make($guard->getRecallerName(), $value, (int) config("auth.guards.$name.remember", 90 * 1440)));
            $request->session()->put($key, now()->getTimestamp());
        }

        return $response;
    }
}
