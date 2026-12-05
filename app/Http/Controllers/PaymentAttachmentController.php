<?php

namespace App\Http\Controllers;

use App\Models\PaymentAttachment;
use App\Services\PaymentMethods;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** مرفقات الدفعات (TAS-2696): رفع قبل الحفظ (نقطة البيع وتطبيق الموظف)، وعرض للمنشأة نفسها فقط */
class PaymentAttachmentController extends Controller
{
    public function store(Request $request, PaymentMethods $methods): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('sell') || $user->can('manage-cash') || $user->can('collect'), 403);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(PaymentMethods::ATTACHMENTS))],
            'file' => ['required', 'file', 'mimes:'.implode(',', PaymentMethods::FILE_MIMES), 'max:'.PaymentMethods::MAX_FILE_KB],
        ], [], ['file' => __('المرفق')]);
        $a = $methods->store($data['file'], $data['kind'], $user);

        return response()->json(['data' => ['id' => $a->public_id, 'kind' => $a->kind, 'label' => $a->label(), 'name' => $a->name, 'size' => $a->size]], 201);
    }

    public function show(Request $request, PaymentAttachment $paymentAttachment): StreamedResponse
    {
        $user = $request->user();
        abort_unless($paymentAttachment->establishment_id === $user->establishment_id
            && ($paymentAttachment->user_id === $user->id || $user->can('manage-cash') || $user->can('sell') || $user->can('accounting')), 404);

        return Storage::disk('local')->response($paymentAttachment->path, $paymentAttachment->name, ['Cache-Control' => 'private, max-age=600']);
    }
}
