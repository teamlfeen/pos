<?php

namespace App\Http\Controllers\PublicApi;

use App\Models\Activity;
use App\Support\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** ‎GET /me: المنشأة صاحبة المفتاح ونطاقاته وحدّه، لفحص الربط أول مرة */
class MeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $est = $this->est($request);
        $key = $this->key($request);

        return $this->json([
            'object' => 'account', 'id' => $est->public_id, 'name' => $est->displayName(), 'currency' => Currency::code($est->currency),
            'vat_number' => $est->vat_number, 'timezone' => config('app.display_timezone'),
            'activities' => Activity::query()->where('establishment_id', $est->id)->where('is_active', true)->pluck('mode')->unique()->values()->all(),
            'key' => ['id' => $key->public_id, 'name' => $key->name, 'mode' => $key->mode, 'scopes' => $key->scopes, 'rate_limit' => $key->rate_limit,
                'expires_at' => $key->expires_at?->toIso8601ZuluString()],
        ]);
    }
}
