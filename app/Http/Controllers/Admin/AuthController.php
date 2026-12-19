<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Auth\CompletesLogin;
use App\Http\Controllers\Controller;
use App\Models\PlatformAdmin;
use App\Services\LoginSecurity;
use App\Support\LoginIdentifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    use CompletesLogin;

    public function show(): View
    {
        return view('admin.login');
    }

    /** البريد أو الجوال مع كلمة المرور، ثم رمز التحقق (إجباري على المشرفين، TAS-3101) */
    public function login(Request $request): RedirectResponse
    {
        LoginIdentifier::apply($request);
        $via = $request->input('via') === 'phone' ? 'phone' : 'email';
        $data = $request->validate([
            $via => $via === 'phone' ? ['required', 'string', 'max:20'] : ['required', 'email'],
            'password' => ['required', 'string'],
        ], [], ['phone' => __('رقم الجوال')]);
        $admin = LoginSecurity::check(PlatformAdmin::class, $data[$via], $data['password'], $request, $via);

        return $this->proceed($request, $admin, $request->boolean('remember'));
    }

    public function logout(Request $request): RedirectResponse
    {
        if ($admin = Auth::guard('platform')->user()) {
            LoginSecurity::log('platform', $admin, 'logout', $request);
        }
        Auth::guard('platform')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
