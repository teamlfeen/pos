<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\PreviewLoginController;
use App\Models\PreviewLink;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** جلسة دخلت برابط معاينة (TAS-3176) تنتهي بانتهاء مدته أو إيقافه */
class EnsurePreviewActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->hasSession() ? $request->session()->get(PreviewLoginController::SESSION) : null;
        $user = $id ? Auth::guard('web')->user() : null;
        if ($user) {
            $link = PreviewLink::find($id);
            if (! $link || $link->state() !== 'active' || $link->user_id !== $user->id) {
                Auth::guard('web')->logout();
                $request->session()->forget(PreviewLoginController::SESSION);
                // الأدمن يجرّب الرابط في المتصفح نفسه: تُغلق جلسة المعاينة فقط وتبقى لوحة المنصة
                if ($request->routeIs('admin.*')) {
                    return $next($request);
                }
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('error', __('انتهت مدة رابط المعاينة أو أُوقف. اطلب رابطًا جديدًا.'));
            }
        }

        return $next($request);
    }
}
