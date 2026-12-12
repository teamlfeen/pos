<?php

namespace App\Http\Middleware;

use App\Models\PlatformAdmin;
use App\Platform\AdminAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * صلاحية المشرف على مسار /admin (TAS-3177): المشرف الموقوف يُخرج فورًا، والمسار يتبع مجالًا يلزم فيه
 * «عرض» للقراءة و«إدارة» لما عداها، والمسار غير المصنف لصاحب الصلاحيات الكاملة فقط.
 */
class EnsureAdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('platform');
        if (! $admin instanceof PlatformAdmin) {
            return $next($request);
        }
        if (! $admin->is_active) {
            Auth::guard('platform')->logout();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')->with('error', __('أُوقف حسابك في لوحة المنصة. تواصل مع مدير المنصة.'));
        }
        $area = AdminAccess::areaOf($request->route()?->getName());
        $level = AdminAccess::levelFor($request->method());
        $ok = $area === '' || ($area === null ? $admin->hasFullAccess() : $admin->allows($area, $level));
        abort_unless($ok, 403, $level === 'manage' && $area && $admin->allows($area)
            ? __('صلاحيتك في هذه الصفحة عرض فقط.')
            : __('ليست لديك صلاحية لهذه الصفحة. اطلبها من مدير المنصة.'));

        return $next($request);
    }
}
