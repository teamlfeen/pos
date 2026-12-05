<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LoginSecurity;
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

    /** الدخول بالبريد أو الجوال مع كلمة المرور (تبويبان، TAS-3101)، ثم رمز التحقق إن كان على الحساب */
    public function login(Request $request): RedirectResponse
    {
        $via = $request->input('via') === 'phone' ? 'phone' : 'email';
        $data = $request->validate([
            $via => $via === 'phone' ? ['required', 'string', 'max:20'] : ['required', 'email'],
            'password' => ['required', 'string'],
        ], [], ['phone' => __('رقم الجوال')]);
        $user = LoginSecurity::check(User::class, $data[$via], $data['password'], $request, $via);

        return $this->proceed($request, $user, $request->boolean('remember'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
