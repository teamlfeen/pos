<?php

namespace App\Http\Controllers;

use App\Models\OnlineOrder;
use App\Models\ShippingCarrier;
use App\Shipping\Carrier;
use App\Shipping\PlatformTorod;
use App\Shipping\Torod;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/** إشعارات شركات الشحن بتحديث الحالة (TAS-2845) */
class ShippingWebhookController extends Controller
{
    /**
     * طرود: ‎{order_id, tracking_id, status, date_time, description, torod_description(_ar)}‎ وترويسة Authorization = المفتاح السري للحساب.
     * لكل شركة رابطها (public_id) فتُطابَق مفاتيحها وطلباتها هي فقط.
     */
    public function torod(Request $request, string $carrier): JsonResponse
    {
        $c = ShippingCarrier::where('public_id', $carrier)->where('code', 'torod')->first();
        if (! $c || ! self::authorized($request, (string) ($c->credentials['client_secret'] ?? ''))) {
            return response()->json(['ok' => false], 401);
        }

        return $this->apply($request, [$c->id]);
    }

    /** شحن لفين (TAS-2858): رابط واحد لحساب المنصة، وطلبات كل المتاجر التي فعّلته */
    public function platform(Request $request): JsonResponse
    {
        $s = PlatformTorod::settings();
        try {
            $secret = filled($s['client_secret'] ?? null) ? Crypt::decryptString($s['client_secret']) : '';
        } catch (DecryptException) {
            $secret = '';
        }
        if (! self::authorized($request, $secret)) {
            return response()->json(['ok' => false], 401);
        }

        // «كل شركات الشحن» والشركات عبر حساب المنصة (TAS-3388)
        return $this->apply($request, ShippingCarrier::get(['id', 'code', 'settings'])->filter(fn ($c) => $c->code === PlatformTorod::CODE || $c->viaPlatform())->pluck('id')->all());
    }

    private static function authorized(Request $request, string $secret): bool
    {
        $given = trim(preg_replace('/^Bearer\s+/i', '', (string) $request->header('Authorization')));

        return $secret !== '' && hash_equals($secret, $given);
    }

    private function apply(Request $request, array $carrierIds): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['nullable', 'string', 'max:40'], 'tracking_id' => ['nullable', 'string', 'max:60'], 'status' => ['required', 'string', 'max:60'],
            'date_time' => ['nullable', 'string', 'max:40'], 'description' => ['nullable', 'string', 'max:500'],
            'torod_description' => ['nullable', 'string', 'max:500'], 'torod_description_ar' => ['nullable', 'string', 'max:500'],
        ]);
        $order = OnlineOrder::whereIn('shipping_carrier_id', $carrierIds ?: [0])
            ->where(fn ($q) => $q->when($data['tracking_id'] ?? null, fn ($q, $t) => $q->orWhere('awb', $t))->when($data['order_id'] ?? null, fn ($q, $o) => $q->orWhere('carrier_ref', $o)))
            ->first();
        if (! $order || (! ($data['tracking_id'] ?? null) && ! ($data['order_id'] ?? null))) {
            return response()->json(['ok' => true, 'matched' => false]); // طلب لا يخصنا (أو أُعيد إنشاء شحنته): لا داعي لإعادة الإرسال
        }
        $status = Torod::status($data['status']);
        $text = $data['torod_description_ar'] ?? $data['description'] ?? $data['torod_description'] ?? Carrier::STATUSES[$status ?? ''] ?? $data['status'];
        $events = $order->shipment_events ?? [];
        $at = $data['date_time'] ?? now()->toIso8601String();
        if (! collect($events)->contains(fn ($e) => ($e['at'] ?? null) === $at && ($e['text'] ?? null) === $text)) {
            $events[] = ['at' => $at, 'text' => $text];
        }
        $order->forceFill([
            'shipment_status' => $order->awb && $status ? $status : $order->shipment_status,
            'shipment_events' => $events, 'tracked_at' => now(),
        ])->save();

        return response()->json(['ok' => true, 'matched' => true]);
    }
}
