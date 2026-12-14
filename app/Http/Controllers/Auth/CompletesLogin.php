<?php

namespace App\Http\Controllers\Auth;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Services\LoginSecurity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * بعد صحة كلمة المرور (TAS-3101): إن كان على الحساب تحقق بخطوتين والجهاز غير موثوق يُفتح التحدي وتُعرض شاشة الرمز،
 * وإلا يكتمل الدخول. حارس web لمستخدمي المتاجر، وplatform لمشرفي المنصة.
 */
trait CompletesLogin
{
    protected function proceed(Request $request, User|PlatformAdmin $u, bool $remember): RedirectResponse
    {
        $guard = LoginSecurity::guard($u);
        $method = LoginSecurity::method($u);
        if ($method && ! LoginSecurity::trusted($u, $request)) {
            try {
                $token = LoginSecurity::begin($u, $method, 'web', ['remember' => $remember]);
            } catch (\Illuminate\Validation\ValidationException $e) {
                // تعذّر إرسال الرمز قبل صفحة التحقق: الرسالة في صفحة الدخول نفسها لا في حقل الرمز الذي لا تعرضه
                throw \Illuminate\Validation\ValidationException::withMessages(['email' => \Illuminate\Support\Arr::flatten($e->errors())]);
            }
            $request->session()->put('login_2fa.'.$guard, $token);

            return redirect()->route($guard === 'platform' ? 'admin.login.verify' : 'login.verify');
        }

        return $this->finish($request, $u, $remember, $method ? 'trusted' : null);
    }

    protected function finish(Request $request, User|PlatformAdmin $u, bool $remember, ?string $method = null): RedirectResponse
    {
        $guard = LoginSecurity::guard($u);
        Auth::guard($guard)->login($u, $remember);
        $request->session()->forget('login_2fa.'.$guard);
        $request->session()->regenerate();
        $u->forceFill(['last_login_at' => now()])->save();
        LoginSecurity::log($guard, $u, 'login', $request, 'web', $method);

        if ($guard === 'platform') {
            return redirect()->intended(route('admin.dashboard'));
        }
        // الصفحة المطلوبة قبل الدخول، وإلا الصفحة الافتراضية من التفضيلات (فتح الجذر يُعامل كطلب الصفحة الافتراضية)
        $intended = $request->session()->pull('url.intended');
        $root = rtrim(route('dashboard'), '/');

        return redirect()->to($intended && rtrim($intended, '/') !== $root ? $intended : \App\Support\UserPrefs::homeUrl($u));
    }
}
