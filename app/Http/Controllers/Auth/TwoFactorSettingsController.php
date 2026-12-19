<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Services\AccountSecurity;
use App\Services\LoginSecurity;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * إعدادات التحقق بخطوتين لصاحب الحساب (TAS-3101): الطريقة، وتطبيق المصادقة، ورموز الاسترداد، والأجهزة الموثوقة.
 * مستخدم المتجر من «حسابي» (guard=web)، والمشرف من صفحة «الأمان» في لوحة المنصة (guard=platform). كل تغيير بكلمة المرور الحالية.
 */
class TwoFactorSettingsController extends Controller
{
    /** صفحة «الأمان» للمشرف (المستخدم يراها داخل «حسابي») */
    public function admin(Request $request): View
    {
        return view('admin.security', ['u' => $this->user('platform')] + self::data($this->user('platform'), $request));
    }

    /** بيانات قسم التحقق بخطوتين لأي من الصفحتين */
    public static function data(User|PlatformAdmin $u, Request $request): array
    {
        $secret = $request->session()->get('totp_setup.'.LoginSecurity::guard($u));

        return [
            'tf' => [
                'method' => LoginSecurity::method($u),
                'chosen' => $u->two_factor,
                'mandatory' => LoginSecurity::mandatory($u),
                'totp' => (bool) ($u->two_factor_secret && $u->two_factor_confirmed_at),
                'recovery_left' => LoginSecurity::recoveryLeft($u),
                'devices' => LoginSecurity::devices($u),
                'history' => LoginSecurity::history($u),
                'setup' => $secret ? ['secret' => $secret, 'qr' => Totp::qrSvg(Totp::uri($secret, $u->email ?: (string) $u->phone))] : null,
            ],
        ];
    }

    public function method(Request $request, string $guard): RedirectResponse
    {
        $u = $this->user($guard);
        $data = $request->validate(['method' => ['required', 'in:off,sms,email,totp'], 'current_password' => ['required', 'string']], [], ['current_password' => __('كلمة المرور الحالية')]);
        $this->password($u, $data['current_password']);
        $m = $data['method'];
        if ($m === 'off' && LoginSecurity::mandatory($u)) {
            throw ValidationException::withMessages(['method' => __('التحقق بخطوتين إجباري على حسابك، ويمكنك تغيير طريقته فقط.')]);
        }
        if ($m === 'sms' && ! $u->phone) {
            throw ValidationException::withMessages(['method' => __('أضف رقم جوالك أولًا.')]);
        }
        if ($m === 'totp' && ! ($u->two_factor_secret && $u->two_factor_confirmed_at)) {
            throw ValidationException::withMessages(['method' => __('اربط تطبيق المصادقة أولًا.')]);
        }
        $u->forceFill(['two_factor' => $m])->save();
        $this->audit($u, 'two_factor', LoginSecurity::METHODS[$m] ?? 'off', $request);
        if ($m !== 'off' && ! LoginSecurity::recoveryLeft($u)) {
            return back()->with('recovery_codes', LoginSecurity::newRecoveryCodes($u))->with('status', __('حُفظت طريقة التحقق. احفظ رموز الاسترداد في مكان آمن.'));
        }

        return back()->with('status', $m === 'off' ? __('أُوقف التحقق بخطوتين.') : __('حُفظت طريقة التحقق.'));
    }

    /** يبدأ ربط تطبيق المصادقة: سر جديد في الجلسة يظهر رمز QR حتى يُؤكَّد */
    public function totpStart(Request $request, string $guard): RedirectResponse
    {
        $this->user($guard);
        $request->session()->put('totp_setup.'.$guard, Totp::secret());

        return back()->withFragment('two-factor');
    }

    public function totpConfirm(Request $request, string $guard): RedirectResponse
    {
        $u = $this->user($guard);
        $request->validate(['totp_code' => ['required', 'string', 'max:10']], [], ['totp_code' => __('الرمز')]);
        $secret = $request->session()->get('totp_setup.'.$guard) ?? throw ValidationException::withMessages(['totp_code' => __('ابدأ الربط من جديد.')]);
        LoginSecurity::confirmTotp($u, $secret, (string) $request->input('totp_code'));
        $request->session()->forget('totp_setup.'.$guard);
        $this->audit($u, 'two_factor', LoginSecurity::METHODS['totp'], $request);
        $back = back()->withFragment('two-factor')->with('status', __('رُبط تطبيق المصادقة وصار طريقة التحقق.'));

        return LoginSecurity::recoveryLeft($u) ? $back : $back->with('recovery_codes', LoginSecurity::newRecoveryCodes($u));
    }

    public function totpCancel(Request $request, string $guard): RedirectResponse
    {
        $request->session()->forget('totp_setup.'.$guard);

        return back()->withFragment('two-factor');
    }

    public function recovery(Request $request, string $guard): RedirectResponse
    {
        $u = $this->user($guard);
        $request->validate(['current_password' => ['required', 'string']], [], ['current_password' => __('كلمة المرور الحالية')]);
        $this->password($u, (string) $request->input('current_password'));
        $this->audit($u, 'recovery_codes', null, $request);

        return back()->withFragment('two-factor')->with('recovery_codes', LoginSecurity::newRecoveryCodes($u))
            ->with('status', __('أُنشئت رموز استرداد جديدة، وأُبطلت السابقة.'));
    }

    public function forgetDevices(Request $request, string $guard): RedirectResponse
    {
        $n = LoginSecurity::forgetDevices($this->user($guard));

        return back()->withFragment('two-factor')->with('status', $n ? __('سيُطلب الرمز من جديد على كل الأجهزة.') : __('لا أجهزة موثوقة.'));
    }

    /** جوال المشرف لرمز الدخول (مستخدم المتجر يغيّر جواله من «حسابي» برمز تأكيد) */
    public function adminPhone(Request $request): RedirectResponse
    {
        $u = $this->user('platform');
        $data = $request->validate(['phone' => ['nullable', 'string', 'max:20'], 'current_password' => ['required', 'string']], [], ['phone' => __('رقم الجوال'), 'current_password' => __('كلمة المرور الحالية')]);
        $this->password($u, $data['current_password']);
        $phone = $data['phone'] ? AccountSecurity::phone($data['phone']) : null;
        if ($phone && ! preg_match('/^05\d{8}$/', $phone)) {
            throw ValidationException::withMessages(['phone' => __('اكتب رقم جوال سعوديًا صحيحًا يبدأ بـ 05.')]);
        }
        if ($phone && PlatformAdmin::query()->where('phone', $phone)->whereKeyNot($u->id)->exists()) {
            throw ValidationException::withMessages(['phone' => __('هذا الجوال مستخدم في حساب آخر.')]);
        }
        $u->forceFill(['phone' => $phone])->save();

        return back()->with('status', __('حُفظ رقم الجوال.'));
    }

    private function user(string $guard): User|PlatformAdmin
    {
        return Auth::guard($guard)->user() ?? abort(401);
    }

    private function password(User|PlatformAdmin $u, string $password): void
    {
        if (! Hash::check($password, $u->password)) {
            throw ValidationException::withMessages(['current_password' => __('كلمة المرور الحالية غير صحيحة.')]);
        }
    }

    private function audit(User|PlatformAdmin $u, string $type, ?string $new, Request $request): void
    {
        if ($u instanceof User) {
            AccountSecurity::log($u, $type, new: $new ? __($new) : null, request: $request);
        }
    }
}
