<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Platform\DemoAccounts;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * الدخول المباشر إلى لوحة تحكم حساب معاينة (TAS-3174) برابط يُرسل للعميل المحتمل: لا كلمة مرور ولا تحقق بخطوتين.
 * يقبل مالك حساب معاينة معروف (البريد على نطاق المعاينة) بتوقيع صحيح فقط، فلا يفتح أي حساب حقيقي.
 */
class DemoLoginController extends Controller
{
    use CompletesLogin;

    public function __invoke(Request $request, string $key, string $sig): RedirectResponse
    {
        abort_unless(isset(DemoAccounts::profiles()[$key]) && hash_equals(DemoAccounts::signature($key), $sig), 404);
        $owner = User::where('email', DemoAccounts::email($key))->where('role', 'owner')->first();
        abort_unless($owner && str_ends_with(strtolower($owner->email), '@'.DemoAccounts::DOMAIN) && $owner->is_active !== false, 404);
        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
        }

        return $this->finish($request, $owner, false);
    }
}
