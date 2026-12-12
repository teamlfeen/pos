<?php

namespace App\PublicApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * شكل الخطأ الموحد (TAS-3371): ‎{"error": {"type", "code", "message", "param", "request_id"}}‎ مع ترويسة X-Request-Id.
 * الأنواع: invalid_request_error، وauthentication_error، وpermission_error، وrate_limit_error، وidempotency_error، وapi_error.
 */
class Errors
{
    public static function response(Request $request, int $status, string $type, string $code, string $message, ?string $param = null, array $extra = [], array $headers = []): JsonResponse
    {
        $request->attributes->set('api_error_code', $code);
        $id = $request->attributes->get('api_request_id');

        return response()->json(['error' => array_filter(['type' => $type, 'code' => $code, 'message' => $message, 'param' => $param], fn ($v) => $v !== null) + $extra + ['request_id' => $id]],
            $status, $headers + ($id ? ['X-Request-Id' => $id] : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function render(Throwable $e, Request $request): JsonResponse
    {
        if ($e instanceof ApiError) {
            return self::response($request, $e->status, $e->type, $e->errorCode, $e->getMessage(), $e->param, [], $e->headers);
        }
        if ($e instanceof ValidationException) {
            $errors = $e->errors();
            $param = (string) array_key_first($errors);

            return self::response($request, 422, 'invalid_request_error', 'validation_failed', (string) ($errors[$param][0] ?? $e->getMessage()), $param, ['errors' => $errors]);
        }
        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            [$code, $message] = match ($status) {
                404 => ['resource_missing', __('العنصر أو المسار غير موجود.')],
                405 => ['method_not_allowed', __('طريقة الطلب غير مدعومة لهذا المسار.')],
                403 => ['forbidden', __('ليست لديك صلاحية لهذا الإجراء.')],
                429 => ['rate_limited', __('طلبات كثيرة. انتظر قليلًا ثم أعد المحاولة.')],
                default => ['http_error', $e->getMessage() ?: __('تعذّر تنفيذ الطلب.')],
            };

            return self::response($request, $status, $status === 429 ? 'rate_limit_error' : ($status === 403 ? 'permission_error' : 'invalid_request_error'), $code, $message, null, [], $e->getHeaders());
        }

        return self::response($request, 500, 'api_error', 'internal_error', __('حدث خطأ غير متوقع. أعد المحاولة، وإن تكرر فراسل الدعم برقم الطلب.'));
    }
}
