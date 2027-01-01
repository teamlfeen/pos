<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\LoginSecurity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/** فتح صفحة الويب داخل تطبيق «لفين — التاجر» (TAS-3384) برابط لمرة واحدة من POST /api/v1/merchant/web-session */
class MerchantWebController extends Controller
{
    public function enter(Request $request, string $token): RedirectResponse
    {
        $data = Cache::pull('merchant-web:'.hash('sha256', $token));
        $user = $data ? User::find($data['user']) : null;
        abort_unless($user && $user->is_active !== false, 410, __('انتهت صلاحية الرابط. افتح الصفحة من التطبيق مرة أخرى.'));
        if (Auth::guard('web')->id() !== $user->id) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            LoginSecurity::log('web', $user, 'login', $request, 'app', 'app_link');
        }
        // الصفحات بلا قائمة جانبية ولا رأس داخل التطبيق: التنقل من شريط التطبيق نفسه
        $request->session()->put('merchant_app', true);

        return redirect($data['to']);
    }
}
