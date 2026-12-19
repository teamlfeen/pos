<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LoginSecurity;
use App\Support\LoginIdentifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    use CompletesLogin;

    public function show(): View
    {
        return view('auth.login');
    }

    /**
     * البريد مع كلمة المرور ثم رمز التحقق إن كان على الحساب (TAS-3101)،
     * أو رقم الجوال وحده: يُرسل إليه رمز يكمل الدخول بلا كلمة مرور (TAS-3199)
     */
    public function login(Request $request): RedirectResponse
    {
        LoginIdentifier::apply($request);
        if ($request->input('via') === 'phone') {
            $data = $request->validate(['phone' => ['required', 'string', 'max:20']], [], ['phone' => __('رقم الجوال')]);
            $request->session()->put('login_2fa.web', LoginSecurity::phoneLogin($data['phone'], $request, 'web', ['remember' => $request->boolean('remember')]));

            return redirect()->route('login.verify');
        }
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = LoginSecurity::check(User::class, $data['email'], $data['password'], $request, 'email');

        return $this->proceed($request, $user, $request->boolean('remember'));
    }

    public function logout(Request $request): RedirectResponse
    {
        if ($user = Auth::user()) {
            LoginSecurity::log('web', $user, 'logout', $request);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
