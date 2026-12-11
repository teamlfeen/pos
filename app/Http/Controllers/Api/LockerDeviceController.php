<?php

namespace App\Http\Controllers\Api;

use App\Courier\Lockers;
use App\Http\Controllers\Controller;
use App\Models\LockerCompartment;
use App\Models\ServicePoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * جهاز الخزانة الذكية (TAS-3370، المرحلة 5): يصادق بتوكن الجهاز (Authorization: Bearer)، ويسأل دوريًا عن الخانات المطلوب فتحها
 * (إيداع أو سحب أو فتح يدوي) ثم يؤكد فتحها، ويرسل رمز المستلم أو QR فيفتح الخانة التي يرجعها الخادم.
 */
class LockerDeviceController extends Controller
{
    private function locker(Request $request): ServicePoint
    {
        $locker = Lockers::device($request->bearerToken());
        abort_unless($locker, 401);

        return $locker;
    }

    public function status(Request $request): JsonResponse
    {
        $locker = $this->locker($request);
        $list = $locker->compartments()->get();

        return response()->json(['data' => [
            'locker' => ['key' => $locker->public_id, 'name' => $locker->displayName(), 'code' => $locker->code],
            'compartments' => $list->map(fn (LockerCompartment $c) => ['code' => $c->code, 'size' => $c->size, 'cold' => $c->is_cold, 'status' => $c->status])->values(),
            'open' => $list->whereNotNull('open_requested_at')->pluck('code')->values(),
        ]]);
    }

    /** الجهاز فتح الخانات المطلوبة */
    public function opened(Request $request): JsonResponse
    {
        $locker = $this->locker($request);
        $codes = $request->validate(['codes' => ['required', 'array', 'max:200'], 'codes.*' => ['string', 'max:10']])['codes'];
        $n = $locker->compartments()->whereIn('code', $codes)->whereNotNull('open_requested_at')->update(['open_requested_at' => null]);

        return response()->json(['data' => ['acknowledged' => $n]]);
    }

    /** المستلم يدخل رمز الفتح أو يمسح QR من رابط التتبع: يرجع الخانة التي يفتحها الجهاز */
    public function pickup(Request $request): JsonResponse
    {
        $locker = $this->locker($request);
        $c = Lockers::pickup($locker, $request->validate(['pin' => ['required', 'string', 'max:80']])['pin']);

        return response()->json(['data' => ['compartment' => $c->code]]);
    }
}
