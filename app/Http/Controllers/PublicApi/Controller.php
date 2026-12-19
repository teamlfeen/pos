<?php

namespace App\Http\Controllers\PublicApi;

use App\Models\ApiKey;
use App\Models\Establishment;
use App\Models\User;
use App\PublicApi\ApiError;
use App\PublicApi\Catalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** أساس موارد الواجهة البرمجية العامة (TAS-3371): المنشأة والمفتاح من بوابة public.api */
abstract class Controller
{
    protected function est(Request $request): Establishment
    {
        return $request->attributes->get('establishment');
    }

    protected function key(Request $request): ApiKey
    {
        return $request->attributes->get('api_key');
    }

    protected function catalog(Request $request): Catalog
    {
        return new Catalog($this->est($request));
    }

    /** بدن الطلب JSON أو نموذج */
    protected function input(Request $request): array
    {
        return $request->json()->all() ?: $request->all();
    }

    /** من تُنسب إليه الفواتير والحركات: منشئ المفتاح ما دام نشطًا في المنشأة، وإلا المالك */
    protected function actor(Request $request): User
    {
        $est = $this->est($request);
        $creator = $this->key($request)->creator;
        if ($creator && $creator->is_active && (int) $creator->establishment_id === (int) $est->id) {
            return $creator;
        }

        return User::where('establishment_id', $est->id)->where('role', 'owner')->where('is_active', true)->orderBy('id')->first()
            ?? throw new ApiError(409, 'invalid_request_error', 'no_actor', __('لا يوجد مستخدم نشط تُنسب إليه العملية: أعد إنشاء المفتاح من حساب نشط.'));
    }

    protected function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
