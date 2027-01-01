<?php

namespace App\Http\Middleware;

use App\Support\LegacyScripts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * صفحات HTML على محرك ويب قديم (أقل من Chrome 111 أو Safari 16.4): سكربتاتها المضمّنة وسمات أحداثها
 * بصيغة يفهمها Chrome 69، ومعها بدائل الدوال الناقصة (TAS-3483، App\Support\LegacyScripts).
 * المتصفح الحديث لا يمر بشيء من هذا.
 */
class LegacyBrowserScripts
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! LegacyScripts::needed($request)) {
            return $response;
        }
        $response->headers->set('Vary', trim($response->headers->get('Vary').', User-Agent', ', '));
        $html = $response->getContent();
        if (str_starts_with((string) $response->headers->get('Content-Type'), 'text/html') && is_string($html) && $html !== '') {
            $response->setContent(app(LegacyScripts::class)->lower($html));
        }

        return $response;
    }
}
