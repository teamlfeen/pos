<?php

namespace App\Http\Middleware;

use App\Models\ApiAppToken;
use App\Models\ApiKey;
use App\Models\ApiRequest;
use App\Models\Subscription;
use App\PublicApi\Errors;
use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * بوابة الواجهة البرمجية العامة (TAS-3371): رقم الطلب X-Request-Id، واللغة (X-Locale ثم Accept-Language)، والمصادقة بمفتاح المنشأة
 * (Authorization: Bearer lf_live_…)، وعناوين IP المسموحة، والاشتراك، وحد الطلبات لكل مفتاح بترويسات X-RateLimit-*، ثم سجل الطلب.
 */
class PublicApiGate
{
    public function handle(Request $request, Closure $next): Response
    {
        $started = microtime(true);
        $request->attributes->set('api_request_id', $rid = 'req_'.Str::random(24));
        $locale = $request->header('X-Locale') ?: $request->getPreferredLanguage(Locales::BASE);
        app()->setLocale(in_array($locale, Locales::BASE, true) ? $locale : 'ar');

        // مفتاح المنشأة، أو رمز وصول تطبيق OAuth (يقود إلى مفتاح الربط)
        $bearer = $request->bearerToken();
        $key = $bearer && str_starts_with($bearer, ApiAppToken::PREFIX['access']) ? ApiAppToken::findValid($bearer, 'access')?->key : ApiKey::findActive($bearer);
        if (! $key) {
            return Errors::response($request, 401, 'authentication_error', 'invalid_api_key',
                __('مفتاح API مفقود أو غير صالح. أرسله في الترويسة Authorization: Bearer <المفتاح>.'), null, [], ['WWW-Authenticate' => 'Bearer']);
        }
        $request->attributes->set('api_key', $key);
        $request->attributes->set('establishment', $key->establishment);

        $limiter = 'public-api|'.$key->id;
        $response = match (true) {
            ! $key->allowsIp($request->ip()) => Errors::response($request, 403, 'permission_error', 'ip_not_allowed', __('هذا المفتاح لا يقبل الطلبات من عنوان IP هذا: :ip', ['ip' => $request->ip()])),
            ! $key->establishment => Errors::response($request, 401, 'authentication_error', 'invalid_api_key', __('مفتاح API مفقود أو غير صالح. أرسله في الترويسة Authorization: Bearer <المفتاح>.')),
            ! $this->subscribed($key) => Errors::response($request, 402, 'permission_error', 'subscription_inactive', __('اشتراك المتجر منتهٍ أو موقوف، فالواجهة البرمجية متوقفة حتى يُجدَّد.')),
            RateLimiter::tooManyAttempts($limiter, $key->rate_limit) => Errors::response($request, 429, 'rate_limit_error', 'rate_limited',
                __('تجاوزت حد الطلبات لهذا المفتاح (:n في الدقيقة). أعد المحاولة بعد :s ثانية.', ['n' => $key->rate_limit, 's' => RateLimiter::availableIn($limiter)]),
                null, [], ['Retry-After' => RateLimiter::availableIn($limiter)]),
            default => null,
        };
        if (! $response) {
            RateLimiter::hit($limiter, 60);
            $response = $next($request);
        }

        $response->headers->set('X-Request-Id', $rid);
        $response->headers->set('X-RateLimit-Limit', (string) $key->rate_limit);
        $response->headers->set('X-RateLimit-Remaining', (string) max(0, RateLimiter::remaining($limiter, $key->rate_limit)));
        $response->headers->set('X-RateLimit-Reset', (string) (now()->getTimestamp() + RateLimiter::availableIn($limiter)));
        $response->headers->set('Content-Language', app()->getLocale());
        $this->log($request, $response, $key, $started);

        return $response;
    }

    private function subscribed(ApiKey $key): bool
    {
        $sub = Subscription::query()->where('establishment_id', $key->establishment_id)->first();

        return ! $sub || $sub->allowsAccess();
    }

    private function log(Request $request, Response $response, ApiKey $key, float $started): void
    {
        ApiRequest::create([
            'establishment_id' => $key->establishment_id, 'api_key_id' => $key->id, 'request_id' => $request->attributes->get('api_request_id'),
            'method' => $request->method(), 'path' => Str::limit('/'.$request->path(), 250, ''), 'status' => $response->getStatusCode(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000), 'ip' => $request->ip(),
            'error_code' => $response->getStatusCode() >= 400 ? $request->attributes->get('api_error_code') : null,
            'idempotency_key' => $request->attributes->get('idempotency_key'), 'replayed' => (bool) $request->attributes->get('idempotent_replayed'),
            'created_at' => now(),
        ]);
        if (! $key->last_used_at || $key->last_used_at->lt(now()->subMinute()) || $key->last_used_ip !== $request->ip()) {
            ApiKey::query()->whereKey($key->id)->update(['last_used_at' => now(), 'last_used_ip' => $request->ip()]);
        }
    }
}
