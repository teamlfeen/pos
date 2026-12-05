<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\LoginSecurity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** شاشة رمز التحقق بعد كلمة المرور (TAS-3101)، للمتجر (guard=web) ولوحة المنصة (guard=platform) */
class TwoFactorChallengeController extends Controller
{
    use CompletesLogin;

    public function show(Request $request, string $guard): View|RedirectResponse
    {
        $c = LoginSecurity::challenge($request->session()->get('login_2fa.'.$guard));
        if (! $c) {
            return $this->restart($guard);
        }

        return view('auth.two-factor', ['guard' => $guard, 'c' => LoginSecurity::describe($c)]);
    }

    public function verify(Request $request, string $guard): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => __('الرمز')]);
        $token = $request->session()->get('login_2fa.'.$guard);
        $c = LoginSecurity::challenge($token);
        if (! $c) {
            return $this->restart($guard);
        }
        try {
            $u = LoginSecurity::verify($token, (string) $request->input('code'), $request);
        } catch (ValidationException $e) {
            if (! LoginSecurity::challenge($token)) { // انتهت المحاولات: العودة إلى كلمة المرور
                return $this->restart($guard, $e->errors()['code'][0] ?? null);
            }
            throw $e;
        }
        if ($request->boolean('trust')) {
            LoginSecurity::trust($u, $request);
        }

        return $this->finish($request, $u, (bool) ($c['context']['remember'] ?? false), $c['method']);
    }

    /** إعادة الإرسال، أو التحويل إلى طريقة أخرى (method) */
    public function resend(Request $request, string $guard): RedirectResponse
    {
        $request->validate(['method' => ['nullable', 'in:'.implode(',', array_keys(LoginSecurity::METHODS))]]);
        $token = $request->session()->get('login_2fa.'.$guard);
        if (! LoginSecurity::challenge($token)) {
            return $this->restart($guard);
        }
        $c = LoginSecurity::resend($token, $request->input('method'));

        return back()->with('status', match ($c['method']) {
            'totp' => __('اكتب الرمز الظاهر في تطبيق المصادقة.'),
            'email' => __('أرسلنا رمزًا جديدًا إلى بريدك.'),
            default => __('أرسلنا رمزًا جديدًا إلى جوالك.'),
        });
    }

    private function restart(string $guard, ?string $message = null): RedirectResponse
    {
        return redirect()->route($guard === 'platform' ? 'admin.login' : 'login')
            ->withErrors(['email' => $message ?? __('انتهت مهلة التحقق — سجّل الدخول من جديد.')]);
    }
}
