<?php

namespace App\Http\Controllers;

use App\Delivery\DeliveryApps;
use App\Models\DeliveryChannel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** استقبال طلبات تطبيقات التوصيل (TAS-3065): رمز سري في الرابط لكل حساب، وتوقيع HMAC حسب طريقة الربط */
class DeliveryWebhookController extends Controller
{
    public function __invoke(Request $request, string $token, DeliveryApps $apps): JsonResponse
    {
        $channel = DeliveryChannel::query()->where(['webhook_token' => $token, 'is_active' => true])->first();
        abort_unless($channel, 404);
        if (! $apps->connector($channel)->authentic($request, $channel)) {
            return response()->json(['message' => 'invalid signature'], 401);
        }
        $order = $apps->receive($channel, $request);

        return response()->json(array_filter(['ok' => true, 'id' => $order?->public_id, 'status' => $order?->status]));
    }
}
