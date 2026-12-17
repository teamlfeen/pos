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
            return $this->restart($guard, null, $guard === 'web');
        }

        return view('auth.two-factor', ['guard' => $guard, 'c' => LoginSecurity::describe($c)]);
    }

    public function verify(Request $request, string $guard): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => __('الرمز')]);
        $token = $request->session()->get('login_2fa.'.$guard);
        $c = LoginSecurity::challenge($token);
        if (! $c) {
            // الرمز نفسه أُرسل ثانيةً بعد أن أكمل الدخول (ضغطتان، أو تبويب آخر): كان الطلب الثاني يعيده إلى الدخول برسالة
            // «انتهت مهلة التحقق» ويُخرجه من الجلسة التي فتحها الأول للتو (BUG-4397)، فيُكمل الدخول نفسه بدلها
            if ($done = LoginSecurity::replay($token, (string) $request->input('code'))) {
                return $this->finish($request, $done['user'], $done['remember'], $done['method']);
            }

            return $this->restart($guard, null, $guard === 'web');
        }
        try {
            $u = LoginSecurity::verify($token, (string) $request->input('code'), $request);
        } catch (ValidationException $e) {
            if (! LoginSecurity::challenge($token)) { // انتهت المحاولات: العودة إلى كلمة المرور أو رقم الجوال
                return $this->restart($guard, $e->errors()['code'][0] ?? null, ! empty($c['context']['passwordless']));
            }
            throw $e;
        }
        // الدخول بالجوال بلا كلمة مرور (TAS-3199): من اختار تطبيق المصادقة يكمل برمزه
        if ($next = LoginSecurity::afterPasswordless($u, $c, $request)) {
            $request->session()->put('login_2fa.'.$guard, $next);

            return redirect()->route('login.verify');
        }
        if ($request->boolean('trust')) {
            LoginSecurity::trust($u, $request);
        }
        LoginSecurity::completed($token, $u, (string) $request->input('code'), (bool) ($c['context']['remember'] ?? false), $c['method']);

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

    /** العودة إلى الدخول: من دخل بالجوال يعود إلى تبويب الجوال والخطأ تحته */
    private function restart(string $guard, ?string $message = null, bool $phone = false): RedirectResponse
    {
        return redirect()->route($guard === 'platform' ? 'admin.login' : 'login')
            ->withInput($phone ? ['via' => 'phone'] : [])
            ->withErrors([$phone ? 'phone' : 'email' => $message ?? __('انتهت مهلة التحقق — سجّل الدخول من جديد.')]);
    }
}
