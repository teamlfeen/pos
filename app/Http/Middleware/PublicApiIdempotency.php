<?php

namespace App\Http\Middleware;

use App\Models\ApiIdempotencyKey;
use App\PublicApi\Errors;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotency-Key إلزامي لكل POST في الواجهة البرمجية العامة (TAS-3371): الرد يُحفظ 24 ساعة ويُعاد كما هو عند تكرار الطلب
 * (مع Idempotent-Replayed: true)، والمفتاح نفسه بطلب مختلف ← 409، وأثناء تنفيذ الأول ← 409. خطأ الخادم (5xx) لا يُحفظ فتُعاد المحاولة.
 */
class PublicApiIdempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->method() !== 'POST') {
            return $next($request);
        }
        $value = trim((string) $request->header('Idempotency-Key'));
        if ($value === '' || strlen($value) > 255) {
            return Errors::response($request, 400, 'invalid_request_error', 'idempotency_key_required',
                __('أرسل ترويسة Idempotency-Key بقيمة فريدة لكل عملية إنشاء (حتى 255 حرفًا)، فلا تتكرر العملية عند إعادة المحاولة.'), 'Idempotency-Key');
        }
        $keyId = $request->attributes->get('api_key')->id;
        $hash = hash('sha256', $request->method().' '.$request->path()."\n".$request->getContent());
        $request->attributes->set('idempotency_key', $value);

        $row = ApiIdempotencyKey::query()->where(['api_key_id' => $keyId, 'idempotency_key' => $value])->first();
        if ($row && $row->created_at->lt(now()->subHours(ApiIdempotencyKey::HOURS))) {
            $row->delete();
            $row = null;
        }
        if (! $row) {
            try {
                $row = ApiIdempotencyKey::create(['api_key_id' => $keyId, 'idempotency_key' => $value, 'request_hash' => $hash, 'created_at' => now()]);
            } catch (UniqueConstraintViolationException) {
                return $this->busy($request);
            }
            $response = $next($request);
            $response->getStatusCode() >= 500 ? $row->delete() : $row->update(['status' => $response->getStatusCode(), 'body' => $response->getContent()]);

            return $response;
        }
        if (! hash_equals($row->request_hash, $hash)) {
            return Errors::response($request, 409, 'idempotency_error', 'idempotency_key_reused',
                __('استُعمل مفتاح Idempotency-Key هذا مع طلب مختلف. استعمل مفتاحًا جديدًا لكل عملية.'), 'Idempotency-Key');
        }
        if ($row->status === null) {
            return $this->busy($request);
        }
        $request->attributes->set('idempotent_replayed', true);

        return response($row->body, $row->status, ['Content-Type' => 'application/json', 'Idempotent-Replayed' => 'true']);
    }

    private function busy(Request $request): Response
    {
        return Errors::response($request, 409, 'idempotency_error', 'idempotency_in_progress', __('الطلب الأول بهذا المفتاح ما زال يُنفَّذ. أعد المحاولة بعد لحظات.'), 'Idempotency-Key');
    }
}
