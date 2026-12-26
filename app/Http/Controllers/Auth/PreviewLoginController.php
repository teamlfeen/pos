<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\PreviewLink;
use App\Platform\DemoAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * الدخول برابط معاينة (TAS-3176): يتكرر حتى انتهاء مدته أو إيقافه. التوقيع الصحيح لا يفتح إلا مالك حساب المعاينة الذي أُنشئ للرابط
 * (البريد على نطاق المعاينة والمنشأة نفسها)، فلا يفتح أي حساب حقيقي.
 */
class PreviewLoginController extends Controller
{
    use CompletesLogin;

    /** مفتاح الجلسة: رقم الرابط الذي دخل به الزائر (EnsurePreviewActive يُخرجه عند انتهائه) */
    public const SESSION = 'preview_link';

    public function __invoke(Request $request, PreviewLink $link, string $sig): RedirectResponse
    {
        abort_unless(hash_equals($link->signature(), $sig), 404);
        $owner = $link->user;
        abort_unless($owner && $owner->role === 'owner' && $owner->establishment_id === $link->establishment_id
            && str_ends_with(strtolower($owner->email), '@'.DemoAccounts::DOMAIN) && $owner->is_active !== false, 404);
        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
        }
        if ($link->state() !== 'active') {
            return redirect()->route('login')->with('error', __('انتهت مدة رابط المعاينة أو أُوقف. اطلب رابطًا جديدًا.'));
        }
        $link->forceFill(['visits' => $link->visits + 1, 'last_visit_at' => now()])->save();
        $response = $this->finish($request, $owner, false);
        $request->session()->put(self::SESSION, $link->id);

        return $response;
    }
}
