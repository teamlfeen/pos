<?php

namespace App\Http\Controllers;

use App\Models\AccountChange;
use App\Models\User;
use App\Models\WalletPass;
use App\Services\AccountSecurity;
use App\Services\ApiSessions;
use App\Wallet\ApplePass;
use App\Wallet\GoogleWallet;
use App\Wallet\StaffPass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** «حسابي» (TAS-3051): بيانات الدخول (البريد والجوال برمز، وكلمة المرور بالحالية)، والأجهزة المسجّلة، وسجل التغييرات */
class AccountController extends Controller
{
    public function show(Request $request): View
    {
        $u = $request->user();

        return view('account', [
            'u' => $u,
            'pending' => ['email' => AccountSecurity::pending($u, 'email'), 'phone' => AccountSecurity::pending($u, 'phone')],
            'sessions' => AccountSecurity::sessions($u, $request->session()->getId()),
            'apps' => ApiSessions::list($u),
            'legacyApps' => ApiSessions::legacyCount($u),
            'passkeys' => \App\Security\Passkeys::list(\App\Security\Passkeys::USERS, ['user_id' => $u->id]), // TAS-3783
            'log' => AccountChange::query()->where('user_id', $u->id)->latest('id')->limit(15)->get(),
            'staffPass' => \App\Wallet\OrderPass::configured() ? ['available' => StaffPass::available($u), 'chosen' => StaffPass::chosen($u), 'added' => WalletPass::where('user_id', $u->id)->exists()] : null, // TAS-3938
        ] + \App\Http\Controllers\Auth\TwoFactorSettingsController::data($u, $request));
    }

    /** «أضف بطاقتي إلى المحفظة» (TAS-3938): تُصدر بطاقة الموظف أول مرة، ثم تُفتح في Apple Wallet أو Google Wallet */
    public function wallet(Request $request, string $platform): RedirectResponse
    {
        $u = $request->user();
        abort_unless(StaffPass::available($u) && ($platform === 'apple' ? ApplePass::enabled() : GoogleWallet::enabled()), 404);
        $pass = WalletPass::for($u);
        $pass->forceFill(['state' => (string) array_sum(StaffPass::counts($u))])->saveQuietly();

        return redirect()->to(route('wallet.'.$platform, $pass->serial));
    }

    /** أنواع الطلبات التي تُشعر الموظف في بطاقته */
    public function walletChannels(Request $request): RedirectResponse
    {
        $data = $request->validate(['channels' => ['array'], 'channels.*' => ['string', 'in:'.implode(',', array_keys(StaffPass::CHANNELS))]]);
        StaffPass::choose($request->user(), $data['channels'] ?? []);

        return back()->with('status', __('حُفظت إشعارات بطاقة المحفظة.'));
    }

    /** بريد أو جوال جديد: بكلمة المرور الحالية، ثم رمز يصل إليه */
    public function request(Request $request, string $field): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'value' => $field === 'email' ? ['required', 'email:rfc', 'max:190'] : ['required', 'string', 'max:20'],
            'current_password' => ['required', 'string'],
        ], [], ['value' => $field === 'email' ? __('البريد الجديد') : __('الجوال الجديد'), 'current_password' => __('كلمة المرور الحالية')]);
        $this->checkPassword($user, $data['current_password']);
        $value = $field === 'email' ? strtolower(trim($data['value'])) : AccountSecurity::phone($data['value']);
        if ($field === 'phone' && ! preg_match('/^05\d{8}$/', $value)) {
            throw ValidationException::withMessages(['value' => __('اكتب رقم الجوال بالصيغة 05XXXXXXXX.')]);
        }
        $current = $field === 'phone' && $user->phone ? AccountSecurity::phone($user->phone) : strtolower((string) $user->{$field});
        if ($value === $current) {
            throw ValidationException::withMessages(['value' => $field === 'email' ? __('هذا بريدك الحالي.') : __('هذا جوالك الحالي.')]);
        }
        try {
            AccountSecurity::requestChange($user, $field, $value);
        } catch (ValidationException $e) {
            // خطأ البريد/الجوال المكرر يظهر على حقل النافذة، وغيره على الحقل نفسه
            throw ValidationException::withMessages(['value' => collect($e->errors())->flatten()->first()]);
        }

        return redirect()->route('me.account')->with('status', $field === 'email'
            ? __('أرسلنا رمزًا إلى :to. اكتبه لتأكيد البريد الجديد.', ['to' => $value])
            : __('أرسلنا رمزًا برسالة نصية إلى :to. اكتبه لتأكيد الجوال الجديد.', ['to' => $value]));
    }

    public function resend(Request $request, string $field): RedirectResponse
    {
        $row = AccountSecurity::pending($request->user(), $field);
        if (! $row) {
            return redirect()->route('me.account')->with('error', __('انتهت صلاحية الطلب — ابدأ التغيير من جديد.'));
        }
        AccountSecurity::requestChange($request->user(), $field, $row->value);

        return redirect()->route('me.account')->with('status', __('أرسلنا رمزًا جديدًا.'));
    }

    public function confirm(Request $request, string $field): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12']], [], ['code' => __('رمز التحقق')]);
        $label = AccountSecurity::confirm($request->user(), $field, $data['code'], $request);

        return redirect()->route('me.account')->with('status', __('تم تغيير :label، وسجّلنا الخروج من أجهزتك الأخرى.', ['label' => $label]));
    }

    public function cancel(Request $request, string $field): RedirectResponse
    {
        AccountSecurity::cancel($request->user(), $field);

        return redirect()->route('me.account')->with('status', __('أُلغي طلب التغيير.'));
    }

    public function password(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
            'password_confirmation' => ['required', 'string'],
        ], [], ['current_password' => __('كلمة المرور الحالية'), 'password' => __('كلمة المرور الجديدة'), 'password_confirmation' => __('تأكيد كلمة المرور الجديدة')]);
        $this->checkPassword($user, $data['current_password']);
        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => __('اختر كلمة مرور تختلف عن الحالية.')]);
        }
        AccountSecurity::changePassword($user, $data['password'], $request);
        $request->session()->regenerate();
        Auth::guard('web')->setUser($user->fresh());

        return redirect()->route('me.account')->with('status', __('تم تغيير كلمة المرور، وسجّلنا الخروج من أجهزتك الأخرى.'));
    }

    public function logoutOthers(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'string']], [], ['current_password' => __('كلمة المرور الحالية')]);
        $this->checkPassword($request->user(), (string) $request->input('current_password'));
        $n = AccountSecurity::logoutOthers($request->user(), $request);

        return redirect()->route('me.account')->with('status', $n ? __('سجّلنا الخروج من أجهزتك الأخرى.') : __('لا أجهزة أخرى مسجّلة، وأُبطل «تذكرني» على كل الأجهزة.'));
    }

    /** إنهاء جلسة تطبيق الموظف على جهاز (TAS-3066) */
    /** إزالة جهاز متصفح واحد من «الأجهزة المسجّلة» (TAS-3761) */
    public function endSession(Request $request, string $key): RedirectResponse
    {
        abort_unless(preg_match('/^[a-f0-9]{24}$/', $key), 404);
        $device = AccountSecurity::endSession($request->user(), $key, $request);

        return redirect()->route('me.account')->with($device ? 'status' : 'error', $device ? __('أُزيل الجهاز :device، وسيُطلب منه تسجيل الدخول من جديد.', ['device' => $device]) : __('هذا الجهاز لم يعد مسجّلًا.'));
    }

    public function endApp(Request $request, string $session): RedirectResponse
    {
        $row = $request->user()->apiSessions()->where('public_id', $session)->active()->firstOrFail();
        ApiSessions::revoke($row, 'web');
        AccountSecurity::log($request->user(), 'app_session', new: $row->device_name, request: $request);

        return redirect()->route('me.account')->with('status', __('أُنهيت جلسة التطبيق على «:device».', ['device' => $row->device_name]));
    }

    /** إعادة إرسال رابط توثيق البريد لصاحب الحساب */
    public function sendVerification(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->email_verified_at) {
            return redirect()->route('me.account')->with('status', __('بريدك موثّق.'));
        }
        try {
            AccountSecurity::sendVerification($user, null, null, $request);
        } catch (ValidationException $e) {
            return redirect()->route('me.account')->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('me.account')->with('status', __('أرسلنا رابط التوثيق إلى :email.', ['email' => $user->email]));
    }

    /** رابط التوثيق من البريد (موقّع، بلا دخول) */
    public function verifyEmail(Request $request, User $user, string $hash): RedirectResponse
    {
        $ok = AccountSecurity::verifyEmail($user, $hash);
        $to = Auth::guard('web')->check() ? redirect()->route('me.account') : redirect()->route('login');

        return $ok
            ? $to->with('status', __('وثّقنا بريدك :email.', ['email' => $user->email]))
            : $to->with('error', __('رابط التوثيق لا يطابق بريد الحساب الحالي. اطلب رابطًا جديدًا.'));
    }

    private function checkPassword(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('كلمة المرور الحالية غير صحيحة.')]);
        }
    }
}
