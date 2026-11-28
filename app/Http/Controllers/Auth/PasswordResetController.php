<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        Password::broker('users')->sendResetLink(['email' => $request->input('email'), 'is_active' => true]);

        return back()->with('status', __('إذا كان البريد مسجلًا لدينا فستصلك رسالة فيها رابط تعيين كلمة مرور جديدة خلال دقائق.'));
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
            $user->forceFill(['password' => $password, 'remember_token' => null])->save();
            $user->tokens()->delete(); // يخرج من تطبيق الموظف على الأجهزة الأخرى
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __('الرابط غير صالح أو انتهت مدته. اطلب رابطًا جديدًا.')]);
        }

        return redirect()->route('login')->with('status', __('تم تعيين كلمة المرور الجديدة. سجّل الدخول بها.'));
    }
}
