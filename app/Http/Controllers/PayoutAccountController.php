<?php

namespace App\Http\Controllers;

use App\Models\LfeenPayMerchant;
use App\Payments\LfeenPayments\LfeenPaymentsException;
use App\Payments\LfeenPayments\Merchants;
use App\Services\PayoutAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** حساب التسوية للمدفوعات الإلكترونية (TAS-2953): المالك يحدده من «بيانات المنشأة» أو «محفظة المدفوعات» */
class PayoutAccountController extends Controller
{
    public function update(Request $request, PayoutAccounts $accounts): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $current = PayoutAccounts::for($request->user()->establishment_id);
        $data = $request->validate([
            'iban' => ['required', 'string', 'max:40'],
            'holder' => ['required', 'string', 'min:3', 'max:150'],
            'certificate' => [Rule::requiredIf(! $current?->certificate_path), 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ], [], ['iban' => __('الآيبان'), 'holder' => __('اسم صاحب الحساب'), 'certificate' => __('شهادة الآيبان')]);

        $before = $current ? [$current->status, $current->updated_at?->toJSON()] : null;
        $account = $accounts->submit($request->user()->establishment, $request->user(), $data['iban'], $data['holder'], $request->file('certificate'));

        return back()->with('status', $before === [$account->status, $account->updated_at?->toJSON()]
            ? __('لا تغيير في حساب التسوية.')
            : ($account->isApproved()
                ? __('حُفظ حساب التسوية :iban، وأكّد البنك أنه لمنشأتك فاعتُمد.', ['iban' => $account->ibanFormatted()])
                : __('حُفظ حساب التسوية :iban، وتُحوَّل إليه المبالغ بعد أن تراجع المنصة الشهادة.', ['iban' => $account->ibanFormatted()])));
    }

    /** مستند تطلبه بوابة دفع لفين (TAS-2851): يرفعه المالك بنفسه، ويصل إلى لفين مباشرة */
    public function lfeenDocument(Request $request, Merchants $merchants): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(LfeenPayMerchant::DOCUMENTS))],
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], ['document.max' => __('حجم الملف حتى 10 ميغابايت.'), 'document.mimes' => __('الملف PDF أو JPG أو PNG.')], ['document' => __('الملف')]);
        abort_unless($merchants->for($est)?->registered(), 404);
        try {
            $merchants->uploadDocument($est, $data['type'], (string) file_get_contents($data['document']->getRealPath()), $data['document']->getClientOriginalName());
        } catch (LfeenPaymentsException) {
            return back()->with('error', __('تعذّر إرسال المستند إلى بوابة الدفع الآن. أعد المحاولة بعد قليل.'));
        }

        return back()->with('status', __('أُرسل المستند إلى بوابة الدفع للمراجعة.'));
    }

    public function certificate(Request $request): StreamedResponse
    {
        $account = PayoutAccounts::for($request->user()->establishment_id);
        abort_unless($account?->certificate_path && Storage::disk('local')->exists($account->certificate_path), 404);

        return Storage::disk('local')->response($account->certificate_path, $account->certificate_name ?: 'iban-certificate', [], 'inline');
    }
}
