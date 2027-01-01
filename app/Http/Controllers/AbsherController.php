<?php

namespace App\Http\Controllers;

use App\Models\AbsherOtp;
use App\Services\Absher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** رمز أبشر في خطوة «الهوية» من طلب التوثيق (TAS-3220): إرسال الرمز إلى جوال صاحب الهوية المسجّل في أبشر، ثم إدخاله */
class AbsherController extends Controller
{
    public function send(Request $request, Absher $absher): JsonResponse
    {
        abort_unless($request->user()->isOwner() && Absher::enabled(), 403);
        $data = $request->validate(['id_number' => ['required', 'string', 'max:20']]);
        [$otp, $code] = $absher->send($request->user()->establishment, $request->user(), $data['id_number'], $request->ip());

        return response()->json([
            'id' => $otp->id, 'seconds' => $otp->secondsLeft(), 'resend' => Absher::cooldownLeft($otp->national_id),
            'message' => __('أرسلنا رمز التحقق إلى الجوال المسجّل في أبشر لصاحب الهوية. أدخله هنا.'),
            // الوضع التجريبي فقط (لا يعمل على الإنتاج): الرمز يظهر في الصفحة بدل الرسالة
            'debug_code' => $code,
        ]);
    }

    public function verify(Request $request, AbsherOtp $absherOtp, Absher $absher): JsonResponse
    {
        abort_unless($request->user()->isOwner() && $absherOtp->establishment_id === $request->user()->establishment_id, 404);
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);
        $otp = $absher->verify($absherOtp, $data['code'], $request->user());

        return response()->json(['status' => $otp->status, 'national_id' => $otp->national_id, 'message' => __('تحقق أبشر من الهوية: الرمز وصل إلى جوال صاحبها المسجّل.')]);
    }
}
