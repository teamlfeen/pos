<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** نسيت كلمة المرور: رابط بالبريد، والرد واحد سواء كان البريد مسجلًا أم لا */
class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        $email = strtolower(trim((string) $request->input('email')));
        // نتيجة واضحة لكل حالة (طلب حسن #16): أُرسل، أو لا حساب بالبريد، أو طُلب قبل قليل، أو تعذّر الإرسال. والطلبات محدودة بخمس في الدقيقة
        try {
            $status = Password::broker('users')->sendResetLink(['email' => $email, 'is_active' => true]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['email' => __('تعذّر إرسال الرسالة الآن. أعد المحاولة بعد قليل، أو تواصل مع الدعم.')]);
        }

        return match ($status) {
            Password::RESET_LINK_SENT => back()->with('sent', $email),
            Password::RESET_THROTTLED => back()->withInput()->withErrors(['email' => __('أرسلنا رابطًا لهذا البريد قبل قليل. افتح بريدك، أو انتظر دقيقة ثم اطلب رابطًا جديدًا.')]),
            default => back()->withInput()->with('unknown', true)->withErrors(['email' => __('لا يوجد حساب مفعّل بهذا البريد. تأكد من كتابته، أو سجّل متجرًا جديدًا.')]),
        };
    }

    public function show(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ], [], ['password' => __('كلمة المرور')]);

        $status = Password::broker('users')->reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'password_set_at' => now(), 'remember_token' => null])->save();
            \App\Services\ApiSessions::revokeAll($user, 'password'); // يخرج من تطبيق الموظف على الأجهزة الأخرى
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __('الرابط غير صالح أو انتهت مدته. اطلب رابطًا جديدًا.')]);
        }

        return redirect()->route('login')->with('status', __('تم تعيين كلمة المرور الجديدة. سجّل الدخول بها.'));
    }

    /** رابط الدعوة: المستخدم المدعو يعيّن كلمة مروره ثم يدخل مباشرة */
    public function showInvite(Request $request, string $token): View
    {
        $user = User::where('email', (string) $request->query('email'))->first();

        return view('auth.reset-password', [
            'token' => $token, 'email' => (string) $request->query('email'), 'invite' => true,
            'name' => $user?->name, 'valid' => $user && $user->is_active && Password::broker('invites')->tokenExists($user, $token),
        ]);
    }

    public function acceptInvite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ], [], ['password' => __('كلمة المرور')]);

        $done = null;
        $status = Password::broker('invites')->reset($data, function (User $user, string $password) use (&$done) {
            if (! $user->is_active) {
                return;
            }
            $user->forceFill(['password' => $password, 'password_set_at' => now(), 'remember_token' => null])->save();
            \App\Services\ApiSessions::revokeAll($user, 'password');
            $done = $user;
        });

        if ($status !== Password::PASSWORD_RESET || ! $done) {
            throw ValidationException::withMessages(['email' => __('رابط الدعوة غير صالح أو انتهت مدته. اطلب من مدير المتجر إرسال دعوة جديدة.')]);
        }
        Auth::login($done);
        $request->session()->regenerate();
        $done->forceFill(['last_login_at' => now()])->save();

        return redirect()->route('dashboard')->with('status', __('أهلًا :name، فُعّل حسابك.', ['name' => $done->name]));
    }
}
