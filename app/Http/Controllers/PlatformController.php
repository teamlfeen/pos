<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Platform\Reminders;
use App\Platform\StoreProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** الواجهة العامة للمنصة: الصفحة الرئيسية بالمزايا والأسعار، وتسجيل متجر جديد */
class PlatformController extends Controller
{
    /** «/»: لوحة المعلومات للمستخدم المسجل، والصفحة الرئيسية للزائر */
    public function home(Request $request): Response|View|RedirectResponse
    {
        if ($request->user()) {
            return app()->call(DashboardController::class);
        }
        // نطاق المنشأة الخاص: الزائر إلى صفحة الدخول بعلامة المنشأة، لا إلى صفحة المنصة التسويقية
        if (\App\Support\StoreDomain::current()) {
            return redirect()->route('login');
        }

        return $this->welcome($request);
    }

    public function welcome(Request $request): View
    {
        $this->useLocale($request);

        return view('platform.home', ['plans' => Plan::forPricing()] + $this->guarantee());
    }

    /** شروط الاستخدام وسياسة الاسترداد */
    public function terms(Request $request): View
    {
        $this->useLocale($request);

        return view('platform.terms', $this->guarantee());
    }

    /** أرقام الضمان التي تعرضها الصفحات العامة */
    private function guarantee(): array
    {
        return [
            'guaranteeYears' => intdiv((int) config('platform.guarantee_days'), 365),
            'guaranteeDays' => (int) config('platform.guarantee_days'),
            'paymentDays' => (int) config('platform.payment_days'),
            'refundDays' => (int) config('platform.refund_days'),
        ];
    }

    public function signupForm(Request $request): View
    {
        abort_unless(config('platform.signup_enabled'), 404);
        $this->useLocale($request);
        $plans = Plan::forPricing();

        return view('platform.signup', [
            'plans' => $plans,
            'selected' => $plans->firstWhere('code', $request->query('plan'))?->code ?? $plans->firstWhere('is_featured', true)?->code ?? $plans->first()?->code,
            'cycle' => array_key_exists((string) $request->query('cycle'), Plan::CYCLE_MONTHS) ? $request->query('cycle') : 'yearly',
            // نوع النشاط اختيار صريح من المالك (بلا اختيار مسبق)، و?type=restaurant|retail من صفحة التعريف يختاره
            'businessMode' => in_array($request->query('type'), ['retail', 'restaurant'], true) ? $request->query('type') : null,
        ] + $this->guarantee());
    }

    public function signup(Request $request, StoreProvisioner $provisioner): RedirectResponse
    {
        abort_unless(config('platform.signup_enabled'), 404);
        $this->useLocale($request);
        $data = $request->validate([
            'store_name' => ['required', 'string', 'min:2', 'max:120'],
            'store_name_other' => ['nullable', 'string', 'min:2', 'max:120'],
            'owner_name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['required', 'regex:/^05\d{8}$/'],
            'brand_name' => ['nullable', 'string', 'max:120'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'plan' => ['required', Rule::exists('plans', 'code')->where('is_active', true)],
            'cycle' => ['required', Rule::in(array_keys(Plan::CYCLE_MONTHS))],
            'business_mode' => ['required', Rule::in(['retail', 'restaurant'])],
            'business_kind' => ['nullable', Rule::in(array_keys(\App\Models\Activity::kinds((string) $request->input('business_mode'))))],
            'terms' => ['accepted'],
        ], [
            'business_mode.required' => __('اختر فئة النشاط: التجزئة أو المطاعم والمقاهي.'),
            'business_kind.in' => __('اختر نشاطًا من أنواع الفئة المختارة.'),
            'email.unique' => __('هذا البريد مسجل مسبقًا. سجّل الدخول بدلًا من ذلك.'),
            'phone.regex' => __('اكتب رقم الجوال بالصيغة 05XXXXXXXX.'),
            'terms.accepted' => __('وافق على شروط الاستخدام للمتابعة.'),
        ], [
            'store_name' => __('اسم المنشأة'), 'store_name_other' => __('اسم المنشأة باللغة الأخرى'), 'brand_name' => __('اسم العلامة التجارية'), 'owner_name' => __('الاسم'), 'email' => __('البريد الإلكتروني'), 'phone' => __('رقم الجوال'),
            'password' => __('كلمة المرور'), 'plan' => __('الباقة'), 'cycle' => __('دورة الدفع'), 'business_mode' => __('فئة النشاط'), 'business_kind' => __('النشاط'),
        ]);

        $plan = Plan::query()->where('code', $data['plan'])->firstOrFail();
        if (! in_array($data['cycle'], $plan->cycles(), true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['cycle' => __('هذه المدة غير متاحة لهذا الاشتراك.')]);
        }
        $owner = $provisioner->create($data, $plan, $data['cycle']);
        app(Reminders::class)->newStore($owner->establishment, $owner, $plan->name.' — '.\App\Models\Subscription::CYCLES[$data['cycle']].' ('.number_format($plan->price($data['cycle']), 2).' ريال) · '.\App\Models\Activity::MODES[$data['business_mode']].' › '.$owner->establishment->activities()->value('name'));
        Auth::login($owner);
        $request->session()->regenerate();
        // من سجّل بالإنجليزية تبقى واجهته بالإنجليزية
        $owner->forceFill(['last_login_at' => now(), 'ui_prefs' => ['locale' => app()->getLocale()] + ($owner->ui_prefs ?? [])])->save();
        $request->session()->put('locale', app()->getLocale());

        // الخطوة التالية للمالك: الدفع، فيفتح صفحة الاشتراك وفيها بيانات التحويل
        return redirect()->route('subscription.show')->with('status', __('مرحبًا بك في :app. متجرك جاهز، وأكمل دفع الاشتراك خلال :days أيام ليستمر الدخول.', ['app' => config('app.name'), 'days' => config('platform.payment_days')]));
    }

    /** الصفحات العامة بالعربية افتراضيًا، وبالإنجليزية من /en أو من نموذج التسجيل الإنجليزي (lang=en) */
    private function useLocale(Request $request): void
    {
        app()->setLocale($request->route('locale') === 'en' || $request->input('lang') === 'en' ? 'en' : 'ar');
    }
}
