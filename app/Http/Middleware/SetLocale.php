<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** لغة الواجهة: من تفضيل المستخدم المسجل، أو من الجلسة للزائر، بشرط أن تكون من لغاته (Locales::for). العربية افتراضيًا */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->ui_prefs['locale'] ?? ($request->hasSession() ? $request->session()->get('locale') : null);
        app()->setLocale(in_array($locale, Locales::for($request->user()), true) ? $locale : 'ar');
        // نسخة غير مشفرة في كوكي لصفحات الخطأ التي تُعرض قبل بدء الجلسة (رابط غير موجود)
        if ($request->cookies->get('locale') !== app()->getLocale()) {
            Cookie::queue('locale', app()->getLocale(), 60 * 24 * 365);
        }

        // اسم قسم التجهيز في النصوص من نشاط المنشأة (TAS-3925)، والشاشات المرتبطة بفرع تضبطه بفرعها
        \App\Support\PrepStation::useEstablishment($request->user()?->establishment);

        return $next($request);
    }
}
