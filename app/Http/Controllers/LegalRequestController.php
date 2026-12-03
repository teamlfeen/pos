<?php

namespace App\Http\Controllers;

use App\Models\Establishment;
use App\Services\LegalVerification;
use App\Services\Nafath;
use App\Support\SaudiId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** طلب التوثيق (TAS-2958): المالك يرسله من «بيانات المنشأة» بالوثيقة الأساسية وهوية المالك أو المفوض، والمنصة تراجعه */
class LegalRequestController extends Controller
{
    public function update(Request $request, LegalVerification $verification): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        $type = $request->input('legal_type');
        $request->merge([
            'cr_number' => SaudiId::normalize($request->input('cr_number')) ?: null,
            'id_number' => SaudiId::normalize($request->input('id_number')) ?: null,
        ]);
        $hasDoc = $est->legal_doc_path && $est->legal_doc_type === $type;
        $data = $request->validate([
            'legal_type' => ['required', Rule::in(array_keys(Establishment::LEGAL_TYPES))],
            'cr_number' => ['nullable', 'required_if:legal_type,company', 'digits:10'],
            'freelance_number' => ['nullable', 'required_if:legal_type,freelance', 'string', 'max:20', 'regex:/^\s*(FL)?[\s-]*\d{6,12}\s*$/i'],
            'document' => [Rule::requiredIf(! $hasDoc), 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'id_number' => ['required', 'digits:10', function ($attr, $value, $fail) {
                SaudiId::valid($value) || $fail(__('رقم الهوية غير صحيح: هوية وطنية تبدأ بـ 1 أو إقامة تبدأ بـ 2، بعشرة أرقام، وتحقّق من الأرقام.'));
            }],
            // مع نفاذ يُؤخذ الاسم الرسمي منه (TAS-2961)
            'id_name' => [Rule::requiredIf(! Nafath::enabled()), 'nullable', 'string', 'min:3', 'max:150'],
            'id_role' => ['required', Rule::in(array_keys(LegalVerification::ID_ROLES))],
            'activity' => ['nullable', 'string', 'max:200'],
            'sbc_url' => ['nullable', 'string', 'max:300', function ($attr, $value, $fail) {
                LegalVerification::sbcUrlValid($value) || $fail(__('رابط التوثيق يجب أن يكون من موقع المركز السعودي للأعمال (https://…saudibusiness.gov.sa).'));
            }],
            'confirm' => ['accepted'],
        ], [
            'cr_number.digits' => __('الرقم الموحد عشرة أرقام.'),
            'cr_number.required_if' => __('اكتب الرقم الموحد.'),
            'freelance_number.regex' => __('رقم وثيقة العمل الحر مثل FL-891075461.'),
            'freelance_number.required_if' => __('اكتب رقم وثيقة العمل الحر.'),
            'document.required' => $type === 'freelance' ? __('أرفق ملف وثيقة العمل الحر.') : __('أرفق ملف السجل التجاري.'),
            'id_number.digits' => __('رقم الهوية عشرة أرقام.'),
            'confirm.accepted' => __('أقرّ بصحة البيانات قبل الإرسال.'),
        ], [
            'document' => __('الوثيقة'), 'id_number' => __('رقم الهوية'), 'id_name' => __('الاسم كما في الهوية'), 'id_role' => __('صفة صاحب الهوية'), 'activity' => __('نشاط السجل التجاري'),
        ]);

        $sent = $verification->request($est, $data, $request->file('document'));

        return redirect()->to(route('structure').'#legal')->with('status', $sent
            ? __('أُرسل طلب التوثيق إلى المنصة للمراجعة، وستصلك النتيجة بالبريد وفي الإشعارات.')
            : __('لا تغيير في طلب التوثيق. عدّل ما ينقصه أو ما ذُكر في سبب الرفض ثم أرسله.'));
    }

    public function document(Request $request): StreamedResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        abort_unless($est->legal_doc_path && Storage::disk('local')->exists($est->legal_doc_path), 404);

        return Storage::disk('local')->response($est->legal_doc_path, $est->legal_doc_name ?: 'document', [], 'inline');
    }
}
