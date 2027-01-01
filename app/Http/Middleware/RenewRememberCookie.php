<?php

namespace App\Http\Middleware;

use App\Services\LoginSecurity;
use Closure;
use Illuminate\Auth\Recaller;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * «تذكرني» يتمدد مع الاستخدام: من يعود خلال مدته (auth.guards.*.remember، 90 يومًا) يبقى داخلًا، وتبدأ المدة من جديد.
 * يُعاد كوكي التذكر بقيمته نفسها عند الدخول به بعد انتهاء الجلسة، ومرة في اليوم على الأكثر أثناء الجلسة.
 * والكوكي الذي لم يعد صالحًا يُسجَّل في سجل الدخول (remember_rejected، BUG-3860) ثم يُحذف، ليُعرف سبب أي خروج غير متوقع.
 */
class RenewRememberCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (['web', 'platform'] as $name) {
            $guard = Auth::guard($name);
            $value = $request->cookies->get($guard->getRecallerName());
            if (! is_string($value) || $value === '') {
                continue;
            }
            if (! $guard->check()) {
                $this->rejected($request, $guard, $name, $value);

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

    /**
     * كوكي تذكر لم يُدخل صاحبه: الرمز تغيّر (cycled: خروج من جهاز آخر) أو مُسح (cleared: تغيير كلمة المرور) أو الحساب موقوف.
     * يُتجاهل طلب الخروج نفسه، فهو يحذف الكوكي بنفسه.
     */
    private function rejected(Request $request, SessionGuard $guard, string $name, string $value): void
    {
        $jar = $guard->getCookieJar();
        if ($jar->hasQueued($guard->getRecallerName())) {
            return;
        }
        $recaller = new Recaller($value);
        $user = $recaller->valid() ? $guard->getProvider()->retrieveById($recaller->id()) : null;
        if ($user) {
            $token = $user->getRememberToken();
            LoginSecurity::log($name, $user, 'remember_rejected', $request, 'web', ! $token ? 'cleared' : (hash_equals($token, $recaller->token()) ? 'inactive' : 'cycled'));
        }
        $jar->queue($jar->forget($guard->getRecallerName()));
    }
}
