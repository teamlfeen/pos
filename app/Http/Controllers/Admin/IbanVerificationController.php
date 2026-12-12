<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\StorePayoutAccount;
use App\Payments\IbanVerification;
use App\Services\LegalVerification;
use App\Services\PayoutAccounts;
use App\Support\Iban;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** التحقق من الآيبان (vIBAN، TAS-2960) صفحة مستقلة في «التكاملات» (TAS-3050): الوضع والمفاتيح، والحالة، وتحقق تجريبي */
class IbanVerificationController extends Controller
{
    public function edit(): View
    {
        $counts = StorePayoutAccount::query()->whereNotNull('verify_status')->reorder()
            ->selectRaw('verify_status, count(*) as n')->groupBy('verify_status')->pluck('n', 'verify_status');

        return view('admin.iban-verification', [
            'state' => ['mode' => IbanVerification::mode(), 'mode_saved' => IbanVerification::saved()['mode'], 'enabled' => IbanVerification::enabled(), 'production' => app()->isProduction()] + IbanVerification::saved(),
            'stats' => [
                'verified' => (int) ($counts[IbanVerification::VERIFIED] ?? 0),
                'mismatch' => (int) ($counts[IbanVerification::MISMATCH] ?? 0),
                'unavailable' => (int) ($counts[IbanVerification::UNAVAILABLE] ?? 0),
                'last' => StorePayoutAccount::max('verified_at'),
            ],
        ]);
    }

    /** الوضع والرابط والمفاتيح: app_key مشفّر، والحقل الفارغ يبقي المحفوظ */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['nullable', Rule::in(IbanVerification::MODES)],
            'iv.base_url' => ['nullable', 'url:https', 'max:200'],
            'iv.endpoint' => ['nullable', 'string', 'max:120', 'regex:/^\/[A-Za-z0-9\/_\-.]*$/'],
            'iv.app_id' => ['nullable', 'string', 'max:200'],
            'iv.app_key' => ['nullable', 'string', 'max:600'],
        ], [], ['iv.base_url' => __('رابط المزوّد'), 'iv.endpoint' => __('مسار التحقق'), 'iv.app_id' => 'App ID', 'iv.app_key' => 'App Key']);
        if (($data['mode'] ?? null) === 'mock' && app()->isProduction()) {
            return back()->withErrors(['mode' => __('الوضع التجريبي لا يعمل على الإنتاج.')]);
        }
        IbanVerification::save($data['mode'] ?? null, $data['iv'] ?? [], $request->boolean('clear'));

        return redirect()->route('admin.iban-verification.edit')->with('status', __('تم حفظ إعداد التحقق من الآيبان.'));
    }

    /** محاولات «تحقق تجريبي» لكل مشرف في الدقيقة (كل محاولة طلب مدفوع عند المزوّد) */
    public const TEST_PER_MINUTE = 20;

    /**
     * تحقق تجريبي بآيبان ورقم يدخلهما المشرف، والنتيجة تظهر في الصفحة وتُحفظ «آخر فحص».
     * الرقم: الرقم الموحد أو الهوية (10 أرقام)، أو رقم وثيقة العمل الحر (FL-…) فيُتحقق بهوية صاحبها كما عند إرسال الحساب (BUG-3833).
     */
    public function test(Request $request, IbanVerification $verifier): RedirectResponse
    {
        $data = $request->validate(['iban' => ['required', 'string', 'max:40'], 'identity' => ['required', 'string', 'max:20', 'regex:/^\s*(FL)?[\s\-]*\d{6,12}\s*$/i']], [
            'identity.regex' => __('اكتب الرقم الموحد أو رقم الهوية (10 أرقام)، أو رقم وثيقة العمل الحر مثل FL-393289609.'),
        ], ['iban' => __('الآيبان'), 'identity' => __('الرقم الموحد أو الهوية أو وثيقة العمل الحر')]);
        $back = redirect()->route('admin.iban-verification.edit');
        $iban = Iban::normalize($data['iban']);
        if (! Iban::valid($iban)) {
            return $back->withErrors(['iban' => __('الآيبان غير صحيح: يبدأ بـ SA ويليه 22 رقمًا، وتحقّق من الأرقام.')])->withInput();
        }
        if (! IbanVerification::enabled()) {
            return $back->with('error', __('أكمل الإعداد أولًا: اختر الوضع وأدخل الرابط وApp ID وApp Key.'))->withInput();
        }
        [$identity, $via] = $this->identity(trim($data['identity']));
        if ($identity === null) {
            return $back->withErrors(['identity' => $via])->withInput();
        }
        $key = 'iban-verify-test:'.$request->user('platform')?->getKey();
        if (RateLimiter::tooManyAttempts($key, self::TEST_PER_MINUTE)) {
            return $back->with('error', __('محاولات كثيرة — انتظر :seconds ثانية ثم أعد التحقق.', ['seconds' => RateLimiter::availableIn($key)]))->withInput();
        }
        RateLimiter::hit($key, 60);

        $r = $verifier->verify($iban, $identity);
        // رفض البنك ردّ صحيح من الخدمة، فالفحص ناجح ما دامت أجابت
        IbanVerification::recordCheck($r['status'] !== IbanVerification::UNAVAILABLE, $r['note']);

        return $back->withInput()->with('iv_check', $r + ['iban' => $iban, 'bank_local' => Iban::bank($iban), 'via' => $via]);
    }

    /**
     * الرقم المرسل للبنك ووصفه للنتيجة (الوثيقة والمتجر وآخر أربعة أرقام من الهوية)، أو [null، سبب الرفض].
     * عشرة أرقام بلا بادئة تُرسل كما هي، ووثيقة العمل الحر تُرسل بهوية صاحبها المحفوظة في منشأته.
     *
     * @return array{0: ?string, 1: array{n: string, store: string, last: string}|string|null}
     */
    private function identity(string $input): array
    {
        $digits = preg_replace('/\D/', '', $input);
        if (! preg_match('/^\s*FL/i', $input) && strlen($digits) === 10) {
            return [$digits, null];
        }
        $number = LegalVerification::freelanceNumber($digits);
        $est = Establishment::query()->where('freelance_number', $number)->first();
        if (! $est) {
            return [null, __('لا يوجد متجر بوثيقة العمل الحر :n.', ['n' => "\u{2066}{$number}\u{2069}"])];
        }
        $id = PayoutAccounts::identity($est);
        if ($id === null) {
            return [null, __('متجر :store لم يُكمل رقم هوية صاحب الوثيقة في التوثيق.', ['store' => $est->name])];
        }

        return [$id, ['n' => $number, 'store' => $est->name, 'last' => substr($id, -4)]];
    }
}
