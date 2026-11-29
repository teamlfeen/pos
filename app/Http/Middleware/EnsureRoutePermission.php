<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** كل مسار محمي يحتاج إجراءه من سجل الصلاحيات (App\Support\Permissions)، فوق فحوص الكونترولر القديمة */
class EnsureRoutePermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $user = $request->user();
        if ($user && $route?->getName() && in_array('auth', $route->gatherMiddleware(), true)
            && ! $user->canRoute($route->getName(), $request->method())) {
            abort(403, __('ليست لديك صلاحية لهذا الإجراء.'));
        }

        return $next($request);
    }
}
