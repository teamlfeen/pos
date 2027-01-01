<?php

namespace App\Http\Middleware;

use App\Support\Addons;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** شاشة إضافة غير مفعّلة: تحوّل إلى قسم الإضافات (الصفحات فقط؛ طلبات JSON من نقطة البيع وغيرها تمر) */
class EnsureAddonEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $request->isMethod('GET') && ! $request->expectsJson() && $user->establishment_id) {
            $route = $request->route()?->getName();
            $key = Addons::sharedOn($user->establishment, $route) ? null : Addons::forRoute($route);
            if ($key && ! Addons::on($user->establishment, $key)) {
                return $user->can('settings')
                    ? redirect()->route('addons.index', ['q' => __(Addons::ALL[$key][0])])->with('error', __('«:name» إضافة غير مفعّلة — فعّلها من هنا.', ['name' => __(Addons::ALL[$key][0])]))
                    : redirect()->route('dashboard')->with('error', __('«:name» غير مفعّلة في منشأتك — اطلب من المدير تفعيلها.', ['name' => __(Addons::ALL[$key][0])]));
            }
        }

        return $next($request);
    }
}
