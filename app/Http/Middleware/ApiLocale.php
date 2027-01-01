<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * لغة رسائل API v1: ترويسة X-Locale (أو ?lang=) إن أُرسلت، ثم لغة المستخدم المحفوظة، والعربية افتراضيًا.
 * لا تُعتمد Accept-Language لأن المتصفح (ونسخة الويب من التطبيق) يرسلها تلقائيًا بلغة الجهاز لا بلغة التطبيق.
 */
class ApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/v1/*')) {
            $locale = $request->header('X-Locale', $request->query('lang')) ?: $request->user('sanctum')?->ui_prefs['locale'] ?? null;
            app()->setLocale(in_array($locale, Locales::BASE, true) ? $locale : 'ar');
            // رسائل «المطبخ» في التطبيق باسم قسم التجهيز للمنشأة (TAS-3925)
            \App\Support\PrepStation::useEstablishment($request->user('sanctum')?->establishment);
        }
        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }
}
