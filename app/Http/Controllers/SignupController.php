<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Plan;
use App\Models\SignupRequest;
use App\Platform\Signup;
use App\Platform\StoreProvisioner;
use App\Support\Sms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * تسجيل متجر جديد على مراحل (TAS-2919): البيانات ← رمز الجوال ← رابط البريد ← كلمة المرور ← يدوي أو بالذكاء الاصطناعي ← الإعداد.
 * كل صفحة تتحقق أن الطلب وصل إلى خطوتها، وإلا تعيده إلى خطوته الحالية (الاستئناف).
 */
class SignupController extends Controller
{
    private const ROUTES = [
        'details' => 'signup', 'phone' => 'signup.phone', 'email' => 'signup.email',
        'password' => 'signup.password', 'method' => 'signup.method', 'setup' => 'signup.setup',
    ];

    /** الخطوة الأولى: البيانات. الطلب الجاري يُستأنف من خطوته إلا إن طُلب تعديل البيانات (?edit=1) أو بدء جديد (?restart=1) */
    public function details(Request $request): View|RedirectResponse
    {
        abort_unless(config('platform.signup_enabled'), 404);
        if ($request->boolean('restart')) {
            $request->session()->forget(Signup::SESSION);
        }
        $req = Signup::current();
        $this->locale($request, $req);
        if ($req && ! $request->boolean('edit')) {
            return $this->toStep($req);
        }
        $plans = Plan::forPricing();

        return view('platform.signup.details', [
            'req' => $req,
            'plan' => $plans->firstWhere('code', $request->query('plan'))?->code ?? $req?->plan,
            'cycle' => array_key_exists((string) $request->query('cycle'), Plan::CYCLE_MONTHS) ? $request->query('cycle') : $req?->cycle,
            'businessMode' => in_array($request->query('type'), ['retail', 'restaurant'], true) ? $request->query('type') : $req?->business_mode,
        ]);
    }

    public function storeDetails(Request $request): RedirectResponse
    {
        abort_unless(config('platform.signup_enabled'), 404);
        $this->locale($request, null);
        $data = $request->validate([
            'store_name' => ['required', 'string', 'min:2', 'max:120'],
            'store_name_other' => ['nullable', 'string', 'min:2', 'max:120'],
            'owner_name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['required', 'regex:/^05\d{8}$/'],
            'plan' => ['nullable', Rule::exists('plans', 'code')->where('is_active', true)],
            'cycle' => ['nullable', Rule::in(array_keys(Plan::CYCLE_MONTHS))],
            'business_mode' => ['nullable', Rule::in(['retail', 'restaurant'])],
            'terms' => ['accepted'],
        ], [
            'email.unique' => __('هذا البريد مسجل مسبقًا. سجّل الدخول بدلًا من ذلك.'),
            'phone.regex' => __('اكتب رقم الجوال بالصيغة 05XXXXXXXX.'),
            'terms.accepted' => __('وافق على شروط الاستخدام للمتابعة.'),
        ], [
            'store_name' => __('اسم المتجر'), 'store_name_other' => __('اسم المتجر باللغة الأخرى'), 'owner_name' => __('اسم المالك'),
            'email' => __('البريد الإلكتروني'), 'phone' => __('رقم الجوال'),
        ]);
        $data['phone'] = Signup::digits($data['phone']);
        $data['locale'] = app()->getLocale();
        try {
            [$req] = Signup::start($data, $request->ip());
        } catch (\Illuminate\Validation\ValidationException $e) {
            // تعذّر إرسال الرمز: الطلب محفوظ، وصفحة الجوال تعرض الخطأ وزر إعادة الإرسال
            return redirect()->route('signup.phone')->withErrors($e->errors());
        }

        // تعديل البيانات بعد التحقق يعود إلى الخطوة التي وصلها الطلب
        return $this->toStep($req);
    }

    public function phone(Request $request): View|RedirectResponse
    {
        return $this->page($request, 'phone', fn (SignupRequest $req) => [
            'debugCode' => Sms::exposesCode() ? session('signup_debug_code') : null,
            'wait' => $req->phone_code_sent_at ? max(0, Signup::RESEND_SECONDS - (int) $req->phone_code_sent_at->diffInSeconds(now(), true)) : 0,
        ]);
    }

    public function verifyPhone(Request $request): RedirectResponse
    {
        $req = $this->at($request, 'phone');
        if ($req instanceof RedirectResponse) {
            return $req;
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:12']], [], ['code' => __('رمز التحقق')]);
        try {
            Signup::verifyPhone($req, $data['code']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // خطأ رمز الجوال يبقى في صفحته، وخطأ إرسال البريد يظهر في صفحة البريد
            if (isset($e->errors()['code'])) {
                throw $e;
            }

            return redirect()->route('signup.email')->withErrors($e->errors());
        }

        return redirect()->route('signup.email')->with('status', __('تحققنا من جوالك، وأرسلنا رابط التوثيق إلى بريدك.'));
    }

    public function resendCode(Request $request): RedirectResponse
    {
        $req = $this->at($request, 'phone');
        if ($req instanceof RedirectResponse) {
            return $req;
        }
        Signup::sendCode($req);

        return back()->with('status', __('أرسلنا رمزًا جديدًا إلى جوالك.'));
    }

    public function email(Request $request): View|RedirectResponse
    {
        return $this->page($request, 'email', fn (SignupRequest $req) => [
            'wait' => $req->email_sent_at ? max(0, Signup::RESEND_SECONDS - (int) $req->email_sent_at->diffInSeconds(now(), true)) : 0,
            // بيئة التطوير وحدها: رابط التوثيق ظاهر للتجربة بلا بريد
            'debugLink' => app()->isProduction() ? null : session('signup_debug_link'),
        ]);
    }

    public function resendEmail(Request $request): RedirectResponse
    {
        $req = $this->at($request, 'email');
        if ($req instanceof RedirectResponse) {
            return $req;
        }
        Signup::sendEmailLink($req);

        return back()->with('status', __('أرسلنا رابطًا جديدًا إلى بريدك.'));
    }

    /** رابط البريد: يوثّقه ويفتح خطوة كلمة المرور على أي جهاز */
    public function verify(Request $request, string $token): RedirectResponse|View
    {
        abort_unless(config('platform.signup_enabled'), 404);
        $req = Signup::verifyEmail($token);
        if (! $req) {
            $this->locale($request, null);

            return view('platform.signup.expired');
        }

        return $this->toStep($req)->with('status', __('وثّقنا بريدك. عيّن كلمة المرور لحسابك.'));
    }

    public function password(Request $request): View|RedirectResponse
    {
        return $this->page($request, 'password');
    }

    public function savePassword(Request $request): RedirectResponse
    {
        $req = $this->at($request, 'password');
        if ($req instanceof RedirectResponse) {
            return $req;
        }
        $data = $request->validate(['password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()]], [], ['password' => __('كلمة المرور')]);
        $req->forceFill(['password' => $data['password']])->save();

        return redirect()->route('signup.method');
    }

    public function method(Request $request): View|RedirectResponse
    {
        return $this->page($request, 'method');
    }

    public function saveMethod(Request $request): RedirectResponse
    {
        $req = $this->at($request, 'method');
        if ($req instanceof RedirectResponse) {
            return $req;
        }
        $data = $request->validate(['method' => ['required', Rule::in(['manual', 'ai'])]], ['method.required' => __('اختر طريقة الإعداد.')]);
        $req->forceFill(['setup_method' => $data['method']])->save();

        return redirect()->route('signup.setup');
    }

    public function setup(Request $request): View|RedirectResponse
    {
        return $this->page($request, 'setup', function (SignupRequest $req) {
            $plans = Plan::forPricing();
            $plan = $plans->firstWhere('code', $req->plan) ?? $plans->firstWhere('is_featured', true) ?? $plans->first();
            $suggestion = $req->setup_method === 'ai' && filled($req->description) ? Signup::suggest($req->description) : null;

            return [
                'plans' => $plans, 'plan' => $plan,
                'cycle' => $req->cycle && $plan && in_array($req->cycle, $plan->cycles(), true) ? $req->cycle : ($plan && in_array('yearly', $plan->cycles(), true) ? 'yearly' : $plan?->cycles()[0]),
                'suggestion' => $suggestion,
                'paymentDays' => (int) config('platform.payment_days'),
            ];
        });
    }

    /** وصف النشاط بلغة المالك ← اقتراح الفئة والنشاط ونوع الفرع (JSON لصفحة الإعداد) */
    public function suggest(Request $request): JsonResponse
    {
        $req = $this->at($request, 'setup');
        abort_if($req instanceof RedirectResponse, 409);
        $data = $request->validate(['description' => ['required', 'string', 'min:3', 'max:500']], [], ['description' => __('وصف النشاط')]);
        $req->forceFill(['description' => $data['description']])->save();

        return response()->json(Signup::suggest($data['description']));
    }

    public function complete(Request $request, StoreProvisioner $provisioner): RedirectResponse
    {
        $req = $this->at($request, 'setup');
        if ($req instanceof RedirectResponse) {
            return $req;
        }
        $data = $request->validate([
            'business_mode' => ['required', Rule::in(['retail', 'restaurant'])],
            'business_kind' => ['nullable', Rule::in(array_keys(Activity::kinds((string) $request->input('business_mode'))))],
            'site_type' => ['required', Rule::in(['store', 'cloud'])],
            'plan' => ['required', Rule::exists('plans', 'code')->where('is_active', true)],
            'cycle' => ['required', Rule::in(array_keys(Plan::CYCLE_MONTHS))],
            'description' => ['nullable', 'string', 'max:500'],
        ], [
            'business_mode.required' => __('اختر فئة النشاط: التجزئة أو المطاعم والمقاهي.'),
            'business_kind.in' => __('اختر نشاطًا من أنواع الفئة المختارة.'),
            'site_type.required' => __('اختر: فرع بمحل أو متجر سحابي.'),
        ], ['business_mode' => __('فئة النشاط'), 'business_kind' => __('النشاط'), 'plan' => __('الباقة'), 'cycle' => __('دورة الدفع')]);
        $plan = Plan::query()->where('code', $data['plan'])->firstOrFail();
        if (! in_array($data['cycle'], $plan->cycles(), true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['cycle' => __('هذه المدة غير متاحة لهذا الاشتراك.')]);
        }
        if (filled($data['description'] ?? null)) {
            $req->forceFill(['description' => $data['description']])->save();
        }
        $owner = Signup::complete($req, $data, $provisioner);
        $request->session()->forget([Signup::SESSION, 'signup_debug_code', 'signup_debug_link']);
        Auth::login($owner);
        $request->session()->regenerate();
        // من سجّل بالإنجليزية تبقى واجهته بالإنجليزية
        $owner->forceFill(['last_login_at' => now(), 'ui_prefs' => ['locale' => $req->locale] + ($owner->ui_prefs ?? [])])->save();
        $request->session()->put('locale', $req->locale);
        app()->setLocale($req->locale);
        $status = __('مرحبًا بك في :app. متجرك جاهز، وأكمل دفع الاشتراك خلال :days أيام ليستمر الدخول.', ['app' => \App\Support\Brand::name(), 'days' => config('platform.payment_days')]);

        // بالذكاء الاصطناعي: صفحة ربط المساعد ليكمل الأصناف والإعدادات، واليدوي: صفحة الاشتراك والدفع
        return $req->setup_method === 'ai'
            ? redirect()->route('ai-assistants.index')->with('status', $status.' '.__('اربط مساعدك الذكي الآن ليضيف أصنافك ويكمل الإعداد معك.'))
            : redirect()->route('subscription.show')->with('status', $status);
    }

    /** صفحة خطوة: الطلب في خطوتها (أو بعدها لخطوة طريقة الإعداد)، وإلا يعود إلى خطوته */
    private function page(Request $request, string $step, ?\Closure $extra = null): View|RedirectResponse
    {
        $req = $this->at($request, $step);
        if ($req instanceof RedirectResponse) {
            return $req;
        }

        return view('platform.signup.'.$step, ['req' => $req] + ($extra ? $extra($req) : []));
    }

    private function at(Request $request, string $step): SignupRequest|RedirectResponse
    {
        abort_unless(config('platform.signup_enabled'), 404);
        $req = Signup::current();
        $this->locale($request, $req);
        if (! $req) {
            return redirect()->route(app()->getLocale() === 'en' ? 'signup.en' : 'signup')
                ->with('warning', __('انتهت جلسة التسجيل — أدخل بياناتك لتبدأ أو تكمل من حيث توقفت.'));
        }
        $now = $req->step();
        // يمكن الرجوع من الإعداد إلى اختيار الطريقة
        $ok = $now === $step || ($step === 'method' && $now === 'setup');

        return $ok ? $req : $this->toStep($req);
    }

    private function toStep(SignupRequest $req): RedirectResponse
    {
        return redirect()->route(self::ROUTES[$req->step()]);
    }

    /** اللغة: ?lang أو /en للبدء، ثم لغة الطلب في بقية الخطوات (وتبديلها يحفظها في الطلب) */
    private function locale(Request $request, ?SignupRequest $req): void
    {
        $asked = $request->route('locale') === 'en' || $request->input('lang') === 'en' ? 'en'
            : ($request->input('lang') === 'ar' ? 'ar' : null);
        if ($req && $asked && $req->locale !== $asked) {
            $req->forceFill(['locale' => $asked])->save();
        }
        app()->setLocale($asked ?? $req?->locale ?? 'ar');
    }
}
