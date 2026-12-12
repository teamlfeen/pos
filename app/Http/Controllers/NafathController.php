<?php

namespace App\Http\Controllers;

use App\Models\NafathRequest;
use App\Services\LfeenIdentity;
use App\Services\Nafath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** نفاذ في خطوة «الهوية» من طلب التوثيق (TAS-2961): بدء الطلب، ومتابعة حالته، ورابط الاستدعاء العام من نفاذ */
class NafathController extends Controller
{
    public function start(Request $request, Nafath $nafath): JsonResponse
    {
        abort_unless($request->user()->isOwner() && Nafath::enabled(), 403);
        // موافقة صاحب الهوية على التحقق قبل إرسال الطلب، ووقتها يُرسل إلى لفين (consent_at)
        $data = $request->validate(['id_number' => ['required', 'string', 'max:20'], 'consent' => ['accepted']], [
            'consent.accepted' => __('وافق على التحقق من هويتك عبر نفاذ أولًا.'),
        ]);
        $req = $nafath->start($request->user()->establishment, $request->user(), $data['id_number'], $request->ip(), now());

        return response()->json($this->state($req));
    }

    public function status(Request $request, NafathRequest $nafathRequest, Nafath $nafath): JsonResponse
    {
        abort_unless($request->user()->isOwner() && $nafathRequest->establishment_id === $request->user()->establishment_id, 404);

        return response()->json($this->state($nafath->refresh($nafathRequest, $request->ip())));
    }

    /** نفاذ يرسل {transId, token, requestId}، ويُرد عليه دائمًا بالاستلام (لا تُكشف الأخطاء الداخلية) */
    public function callback(Request $request, Nafath $nafath): JsonResponse
    {
        rescue(fn () => $nafath->callback($request->input('transId'), $request->input('token')));

        return response()->json(['status' => 'Received']);
    }

    /** إشعار موديول لفين: يُرفض بلا توقيع صحيح، والمقبول يُرد عليه 200 حتى لو لم يُعرف الطلب (لا يُعاد إرساله) */
    public function lfeenWebhook(Request $request, Nafath $nafath): JsonResponse
    {
        abort_unless(LfeenIdentity::validSignature($request->getContent(), $request->header('Lfeen-Signature')), 400);
        rescue(fn () => $nafath->webhook((array) json_decode($request->getContent(), true)));

        return response()->json(['received' => true]);
    }

    private function state(NafathRequest $r): array
    {
        return [
            'id' => $r->id, 'status' => $r->status, 'random' => $r->isPending() ? $r->random : null, 'seconds' => $r->secondsLeft(),
            'name' => $r->status === 'completed' ? $r->name_ar : null, 'national_id' => $r->national_id,
            'message' => match ($r->status) {
                'completed' => Nafath::providesName() ? __('تحقق نفاذ من الهوية، وثُبّت الاسم الرسمي في الطلب.') : __('تحقق نفاذ من الهوية.'),
                'rejected' => __('رُفض الطلب في تطبيق نفاذ. أعد المحاولة واختر الرقم الصحيح.'),
                'expired' => __('انتهت مهلة طلب نفاذ. أعد المحاولة.'),
                'failed' => match ($r->error) {
                    'no_nafath_account' => __('لا يوجد حساب في نفاذ لهذا الرقم. سجّل في تطبيق نفاذ ثم أعد المحاولة.'),
                    'nafath_unavailable' => __('نفاذ غير متاح الآن. حاول بعد دقائق.'),
                    default => __('لم يتطابق رقم الهوية في نفاذ مع الرقم المكتوب.'),
                },
                default => __('افتح تطبيق نفاذ واختر الرقم الظاهر هنا.'),
            },
        ];
    }
}
