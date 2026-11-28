<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** لغة الواجهة: من تفضيل المستخدم المسجل، أو من الجلسة للزائر. العربية افتراضيًا */
class SetLocale
{
    public const LOCALES = ['ar', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->ui_prefs['locale'] ?? ($request->hasSession() ? $request->session()->get('locale') : null);
        app()->setLocale(in_array($locale, self::LOCALES, true) ? $locale : 'ar');

        return $next($request);
    }
}
