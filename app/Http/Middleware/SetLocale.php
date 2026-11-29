<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** لغة الواجهة: من تفضيل المستخدم المسجل، أو من الجلسة للزائر، بشرط أن تكون من لغاته (Locales::for). العربية افتراضيًا */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->ui_prefs['locale'] ?? ($request->hasSession() ? $request->session()->get('locale') : null);
        app()->setLocale(in_array($locale, Locales::for($request->user()), true) ? $locale : 'ar');

        return $next($request);
    }
}
