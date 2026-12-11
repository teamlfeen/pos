<?php

namespace App\Http\Controllers\PublicApi;

use App\Models\ApiKey;
use App\Models\Establishment;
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

    protected function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
