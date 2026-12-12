<?php

namespace App\Http\Middleware;

use App\PublicApi\Errors;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** نطاق المسار في الواجهة البرمجية العامة (TAS-3371): ‎public.scope:products:read */
class PublicApiScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        if (! $request->attributes->get('api_key')?->allows($scope)) {
            return Errors::response($request, 403, 'permission_error', 'insufficient_scope',
                __('المفتاح لا يملك النطاق :scope. أضفه من الإعدادات ← الواجهة البرمجية.', ['scope' => $scope]), null, ['required_scope' => $scope]);
        }

        return $next($request);
    }
}
