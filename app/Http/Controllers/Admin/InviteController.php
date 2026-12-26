<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformAdmin;
use App\Models\PlatformTeamChange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** قبول دعوة فريق المنصة (TAS-3177): رابط صالح 7 أيام يعيّن منه المشرف كلمة مروره، ثم يدخل بالتحقق بخطوتين كالعادة */
class InviteController extends Controller
{
    public const DAYS = 7;

    public function show(PlatformAdmin $admin, string $token): View
    {
        return view('admin.invite', ['admin' => $admin, 'token' => $token, 'valid' => self::valid($admin, $token)]);
    }

    public function accept(Request $request, PlatformAdmin $admin, string $token): RedirectResponse
    {
        if (! self::valid($admin, $token)) {
            throw ValidationException::withMessages(['password' => __('رابط الدعوة غير صالح أو انتهت مدته. اطلب من مدير المنصة إرسال دعوة جديدة.')]);
        }
        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ], [], ['password' => __('كلمة المرور')]);
        $admin->forceFill(['password' => $data['password'], 'password_set_at' => now(), 'invite_token' => null, 'remember_token' => null])->save();
        PlatformTeamChange::record($admin, 'admin', $admin, 'joined');

        return redirect()->route('admin.login')->with('status', __('فُعّل حسابك يا :name. سجّل الدخول بكلمة مرورك الجديدة.', ['name' => $admin->name]));
    }

    private static function valid(PlatformAdmin $admin, string $token): bool
    {
        return $admin->is_active && $admin->invite_token && hash_equals($admin->invite_token, hash('sha256', $token))
            && $admin->invited_at?->gt(now()->subDays(self::DAYS));
    }
}
