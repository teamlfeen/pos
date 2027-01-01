<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * بيئة التجربة (PLATFORM_SANDBOX، TAS-3100): لا تفهرسها محركات البحث، وكل صفحة HTML عليها شارة «بيئة التجربة»
 * حتى لا يخلط أحد بينها وبين الإنتاج. لا يعمل شيء منه خارج بيئة التجربة.
 */
class SandboxMarker
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! config('platform.sandbox')) {
            return $response;
        }
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $type = (string) $response->headers->get('Content-Type');
        $html = $response->getContent();
        if (str_starts_with($type, 'text/html') && is_string($html) && ($at = strripos($html, '</body>')) !== false) {
            $badge = '<div data-sandbox-badge style="position:fixed;bottom:8px;inset-inline-start:8px;z-index:2147483647;pointer-events:none;'
                .'background:#000;color:#fff;font:600 11px/1.6 system-ui,sans-serif;padding:2px 8px;border-radius:6px;opacity:.85">'
                .e(__('بيئة التجربة')).'</div><style>@media print{[data-sandbox-badge]{display:none}}'
                // فوق شريط التنقل السفلي للمتجر في الجوال، فلا يغطي أول عنصر فيه (طلب حسن، chat:59859)
                .'@media (max-width:1023.98px){body:has(>[data-bnav]) [data-sandbox-badge]{bottom:calc(var(--bnav-h) + 8px)!important}}</style>';
            $response->setContent(substr_replace($html, $badge, $at, 0));
        }

        return $response;
    }
}
