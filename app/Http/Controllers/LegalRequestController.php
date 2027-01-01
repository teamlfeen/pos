<?php

namespace App\Http\Controllers;

use App\Models\Establishment;
use App\Services\LegalVerification;
use App\Services\Nafath;
use App\Support\Hijri;
use App\Support\Nationalities;
use App\Support\SaudiId;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
                \App\Services\Nafath::validId($value) || $fail(__('رقم الهوية غير صحيح: هوية وطنية تبدأ بـ 1 أو إقامة تبدأ بـ 2، بعشرة أرقام، وتحقّق من الأرقام.'));
            }],
            // مع نفاذ يُؤخذ الاسم الرسمي منه (TAS-2961)
            'id_name' => [Rule::requiredIf(! Nafath::enabled()), 'nullable', 'string', 'min:3', 'max:150'],
            'id_role' => ['required', Rule::in(array_keys(LegalVerification::ID_ROLES))],
            'activity' => ['nullable', 'string', 'max:200'],
            'sbc_url' => ['nullable', 'string', 'max:300', function ($attr, $value, $fail) {
                LegalVerification::sbcUrlValid($value) || $fail(__('رابط التوثيق يجب أن يكون من موقع المركز السعودي للأعمال (https://…saudibusiness.gov.sa).'));
            }],
            'confirm' => ['accepted'],
            // بيانات صاحب الهوية في العمل الحر (TAS-3052)
            'nationality' => [Rule::requiredIf($type === 'freelance' && ! str_starts_with((string) $request->input('id_number'), '1')), 'nullable', Rule::in(array_keys(Nationalities::ALL))],
            'id_image' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'nationality.required' => __('اختر جنسية صاحب الإقامة.'),
            'cr_number.digits' => __('الرقم الموحد عشرة أرقام.'),
            'cr_number.required_if' => __('اكتب الرقم الموحد.'),
            'freelance_number.regex' => __('رقم وثيقة العمل الحر مثل FL-891075461.'),
            'freelance_number.required_if' => __('اكتب رقم وثيقة العمل الحر.'),
            'document.required' => $type === 'freelance' ? __('أرفق ملف وثيقة العمل الحر.') : __('أرفق ملف السجل التجاري.'),
            'id_number.digits' => __('رقم الهوية عشرة أرقام.'),
            'confirm.accepted' => __('أقرّ بصحة البيانات قبل الإرسال.'),
        ], [
            'document' => __('الوثيقة'), 'id_image' => __('صورة الهوية'), 'nationality' => __('الجنسية'), 'id_number' => __('رقم الهوية'), 'id_name' => __('الاسم كما في الهوية'), 'id_role' => __('صفة صاحب الهوية'), 'activity' => __('نشاط السجل التجاري'),
        ]);

        if ($type === 'freelance' && ! Nafath::verifiedFor($est, $data['id_number'])) {
            [$data['birth_date'], $data['birth_hijri']] = $this->dualDate($request, 'birth', __('تاريخ الميلاد'));
            [$data['id_expiry'], $data['id_expiry_hijri']] = $this->dualDate($request, 'expiry', __('تاريخ انتهاء الهوية'));
        } elseif ($type === 'freelance') { // مع نفاذ يُؤخذ ما أعاده، وما لم يُعده يُكتب
            $nf = (array) $est->legal_nafath_data;
            isset($nf['birth']) || [$data['birth_date'], $data['birth_hijri']] = $this->dualDate($request, 'birth', __('تاريخ الميلاد'));
            isset($nf['expiry']) || [$data['id_expiry'], $data['id_expiry_hijri']] = $this->dualDate($request, 'expiry', __('تاريخ انتهاء الهوية'));
        }

        $sent = $verification->request($est, $data, $request->file('document'), $request->file('id_image'));

        return redirect()->to(route('structure').'#legal')->with('status', $sent
            ? __('أُرسل طلب التوثيق إلى المنصة للمراجعة، وستصلك النتيجة بالبريد وفي الإشعارات.')
            : __('لا تغيير في طلب التوثيق. عدّل ما ينقصه أو ما ذُكر في سبب الرفض ثم أرسله.'));
    }

    /**
     * تاريخ بالتقويم الذي اختاره التاجر: <name>_cal = g (حقل <name>_g) أو h (<name>_hy و_hm و_hd).
     * يرجع [الميلادي Y-m-d، الهجري Y-m-d أو null]. الميلاد: العمر بين 18 و100 سنة، والانتهاء: من اليوم إلى 15 سنة.
     */
    private function dualDate(Request $request, string $name, string $label): array
    {
        $cal = $request->input($name.'_cal') === 'h' ? 'h' : 'g';
        $hijri = null;
        if ($cal === 'h') {
            [$y, $m, $d] = [(int) $request->input($name.'_hy'), (int) $request->input($name.'_hm'), (int) $request->input($name.'_hd')];
            if (! Hijri::valid($y, $m, $d)) {
                throw ValidationException::withMessages([$name.'_hd' => __('اختر :label الهجري كاملًا (اليوم والشهر والسنة).', ['label' => $label])]);
            }
            $hijri = sprintf('%04d-%02d-%02d', $y, $m, $d);
            $date = Hijri::toGregorian($y, $m, $d);
        } else {
            $raw = (string) $request->input($name.'_g');
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) && checkdate((int) substr($raw, 5, 2), (int) substr($raw, 8, 2), (int) substr($raw, 0, 4))
                ? CarbonImmutable::parse($raw) : null;
            if (! $date) {
                throw ValidationException::withMessages([$name.'_g' => __('اكتب :label.', ['label' => $label])]);
            }
        }
        $key = $cal === 'h' ? $name.'_hd' : $name.'_g';
        if ($name === 'birth' && ($date->gt(today()->subYears(18)) || $date->lt(today()->subYears(100)))) {
            throw ValidationException::withMessages([$key => __('تاريخ الميلاد غير صحيح: يلزم أن يكون عمر صاحب الهوية 18 سنة فأكثر.')]);
        }
        if ($name === 'expiry' && $date->lt(today())) {
            throw ValidationException::withMessages([$key => __('الهوية منتهية. جدّدها ثم أرسل الطلب بتاريخها الجديد.')]);
        }
        if ($name === 'expiry' && $date->gt(today()->addYears(15))) {
            throw ValidationException::withMessages([$key => __('تاريخ انتهاء الهوية غير صحيح.')]);
        }

        return [$date->format('Y-m-d'), $hijri];
    }

    /** صورة الهوية المرفقة بطلب العمل الحر (للمالك) */
    public function idImage(Request $request): StreamedResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        abort_unless($est->legal_id_image_path && Storage::disk('local')->exists($est->legal_id_image_path), 404);

        return Storage::disk('local')->response($est->legal_id_image_path, $est->legal_id_image_name ?: 'id', [], 'inline');
    }

    public function document(Request $request): StreamedResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        abort_unless($est->legal_doc_path && Storage::disk('local')->exists($est->legal_doc_path), 404);

        return Storage::disk('local')->response($est->legal_doc_path, $est->legal_doc_name ?: 'document', [], 'inline');
    }
}
