<?php

namespace App\Http\Middleware;

use App\Support\StoreDomain;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * الطلب بنطاق متجر (pos.mystore.com): يحدد المنشأة، ويرد 404 لنطاق غير مفعّل ولصفحات المنصة (/admin والتسجيل).
 * ومن هنا لا يُحمَّل أي سجل من منشأة أخرى (مستمع eloquent.retrieved في AppServiceProvider).
 */
class ResolveStoreDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        StoreDomain::setCurrent(null);
        $host = $request->getHost();
        if (StoreDomain::isMainHost($host)) {
            return $next($request);
        }
        $est = StoreDomain::establishmentFor($host);
        abort_unless($est && ! $request->is('admin', 'admin/*', 'signup', 'signup/*', 'pricing', 'terms', 'privacy'), 404);
        StoreDomain::setCurrent($est);

        return $next($request);
    }
}
