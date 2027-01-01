<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Plan;
use App\Models\SignupRequest;
use App\Models\Subscription;
use App\Platform\MadeWithLfeen;
use App\Platform\Marketing;
use App\Platform\ServicePricing;
use App\Platform\Signup;
use App\Platform\StoreProvisioner;
use App\Platform\StoreReferrals;
use App\Support\Brand;
use App\Support\Sms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * تسجيل متجر جديد على مراحل (TAS-2919): البيانات ← التحقق (رمز الجوال ورمز البريد في صفحة واحدة، #130) ← كلمة المرور ← يدوي أو بالذكاء الاصطناعي ← الإعداد.
 * كل صفحة تتحقق أن الطلب وصل إلى خطوتها، وإلا تعيده إلى خطوته الحالية (الاستئناف).
 */
class SignupController extends Controller
{
    private const ROUTES = [
        'details' => 'signup', 'verify' => 'signup.verification',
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
        if (Signup::closeIfRegistered($req)) {
            return $this->toLogin($req);
        }
        if ($req && ! $request->boolean('edit')) {
            return $this->toStep($req);
        }
        $plans = Plan::forPricing();

        return view('platform.signup.details', [
            'req' => $req,
            'plan' => $plans->firstWhere('code', $request->query('plan'))?->code ?? $req?->plan,
            'cycle' => array_key_exists((string) $request->query('cycle'), Plan::CYCLE_MONTHS) ? $request->query('cycle') : $req?->cycle,
            'businessMode' => isset(Activity::MODES[(string) $request->query('type')]) ? $request->query('type') : $req?->business_mode,
            'referrer' => StoreReferrals::brand(MadeWithLfeen::fromCookie($request)),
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
            'business_mode' => ['nullable', Rule::in(array_keys(Activity::MODES))],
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
        } catch (ValidationException $e) {
            // تعذّر إرسال رمز: الطلب محفوظ، وصفحة التحقق تعرض الخطأ وزر إعادة الإرسال
            return redirect()->route('signup.verification')->withErrors($e->errors());
        }

        // تعديل البيانات بعد التحقق يعود إلى الخطوة التي وصلها الطلب
        return $this->toStep($req);
    }

    /** صفحة «التحقق» (#130): رمز الجوال ورمز البريد معًا، مع تعديل أي منهما من الصفحة نفسها */
    public function verification(Request $request): View|RedirectResponse
    {
        $wait = fn ($at) => $at ? max(0, Signup::RESEND_SECONDS - (int) $at->diffInSeconds(now(), true)) : 0;

        return $this->page($request, 'verify', fn (SignupRequest $req) => [
            'debugCode' => Sms::exposesCode() ? session('signup_debug_code') : null,
            // بيئة التطوير وحدها: رمز البريد ورابطه ظاهران للتجربة بلا بريد
            'debugEmailCode' => app()->isProduction() ? null : session('signup_debug_email_code'),
            'phoneWait' => $wait($req->phone_code_sent_at),
            'emailWait' => $wait($req->email_sent_at),
            'editing' => $request->query('edit'),
        ]);
    }

    /** الروابط القديمة لخطوتي الجوال والبريد تفتح صفحة التحقق */
    public function legacyStep(): RedirectResponse
    {
        return redirect()->route('signup.verification');
    }

    public function verifyPhone(Request $request): RedirectResponse
    {
        $req = $this->at($request, 'verify');
        if ($req instanceof RedirectResponse) {
            return $req;
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:12']], [], ['code' => __('رمز التحقق')]);
        if ($req->phone_verified_at === null) {
            Signup::verifyPhone($req, $data['code']);
        }

        return $this->afterVerify($req, __('تحققنا من جوالك.'));
    }

    public function verifyEmailCode(Request $request): RedirectResponse
    {
        $req = $this->at($request, 'verify');
        if ($req instanceof RedirectResponse) {
            return $req;
        }
        $data = $request->validate(['email_code' => ['required', 'string', 'max:12']], [], ['email_code' => __('رمز البريد')]);
        if ($req->email_verified_at === null) {
            Signup::verifyEmailCode($req, $data['email_code']);
        }

        return $this->afterVerify($req, __('وثّقنا بريدك.'));
    }

    /** بعد كل رمز: يبقى في صفحة التحقق حتى يكتمل الاثنان، ثم ينتقل إلى كلمة المرور */
    private function afterVerify(SignupRequest $req, string $done): RedirectResponse
    {
        return $req->step() === 'verify'
            ? redirect()->route('signup.verification')->with('status', $done)
            : $this->toStep($req)->with('status', __('اكتمل التحقق. عيّن كلمة المرور لحسابك.'));
    }

    public function resendCode(Request $request): RedirectResponse
    {
        $req = $this->at($request, 'verify');
        if ($req instanceof RedirectResponse) {
            return $req;
        }
        Signup::sendCode($req);

        return back()->with('status', __('أرسلنا رمزًا جديدًا إلى جوالك.'));
    }

    public function resendEmail(Request $request): RedirectResponse
    {
        $req = $this->at($request, 'verify');
        if ($req instanceof RedirectResponse) {
            return $req;
        }
        Signup::sendEmailCode($req);

        return back()->with('status', __('أرسلنا رمزًا جديدًا إلى بريدك.'));
    }

    /** تعديل الجوال أو البريد من صفحة التحقق، فيُرسل إليه رمز جديد */
    public function contact(Request $request): RedirectResponse
    {
        $req = $this->at($request, 'verify');
        if ($req instanceof RedirectResponse) {
            return $req;
        }
        $field = $request->input('field') === 'email' ? 'email' : 'phone';
        $data = $request->validate([
            'value' => $field === 'phone' ? ['required', 'regex:/^05\d{8}$/'] : ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')],
        ], [
            'value.regex' => __('اكتب رقم الجوال بالصيغة 05XXXXXXXX.'),
            'value.unique' => __('هذا البريد مسجل مسبقًا. سجّل الدخول بدلًا من ذلك.'),
        ], ['value' => $field === 'phone' ? __('رقم الجوال') : __('البريد الإلكتروني')]);
        $value = $field === 'phone' ? Signup::digits($data['value']) : strtolower(trim($data['value']));
        if ($value === $req->{$field}) {
            return redirect()->route('signup.verification');
        }
        try {
            Signup::changeContact($req, $field, $value);
        } catch (ValidationException $e) {
            return redirect()->route('signup.verification')->withErrors($e->errors());
        }

        return redirect()->route('signup.verification')->with('status', $field === 'phone'
            ? __('حدّثنا رقم الجوال، وأرسلنا إليه رمزًا جديدًا.') : __('حدّثنا البريد، وأرسلنا إليه رمزًا جديدًا.'));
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
        if (Signup::closeIfRegistered($req)) {
            return $this->toLogin($req);
        }

        return $this->toStep($req)->with('status', $req->step() === 'verify' ? __('وثّقنا بريدك. بقي التحقق من جوالك.') : __('وثّقنا بريدك. عيّن كلمة المرور لحسابك.'));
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
                'trialDays' => $trial = (int) config('platform.signup_trial_days'),
                'trialText' => Subscription::daysText($trial),
                // التسعير حسب الخدمة (TAS-3498): الخدمات وأسعارها وجدول الاقتراح لحاسبة السعر
                'coreServices' => ServicePricing::catalog(true),
                'servicePricing' => ServicePricing::settings(),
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

        $s = Signup::suggest($data['description']);

        return response()->json($s + ['channels' => ServicePricing::channelsFromSells($s['sells'] ?? (($s['site'] ?? null) === 'cloud' ? 'online' : 'shop'), $s['mode'] ?? null), 'html' => view('platform.signup.advice', ['s' => $s])->render()]);
    }

    public function complete(Request $request, StoreProvisioner $provisioner): RedirectResponse
    {
        $req = $this->at($request, 'setup');
        if ($req instanceof RedirectResponse) {
            return $req;
        }
        $data = $request->validate([
            'business_mode' => ['required', Rule::in(array_keys(Activity::MODES))],
            'business_kind' => ['nullable', Rule::in(array_keys(Activity::kinds((string) $request->input('business_mode'))))],
            // «أين تبيع؟» (TAS-3498) يحدد نوع الفرع: عبر الإنترنت فقط = متجر سحابي
            'sells_at' => ['nullable', Rule::in(array_keys(ServicePricing::SELLS))],
            // باختيار متعدد (TAS-3921): محل، ومتجر إلكتروني، ومنيو إلكتروني، ومنها الفروع والقنوات والخدمات
            'channels' => ['nullable', 'array'],
            'channels.*' => [Rule::in(array_keys(ServicePricing::CHANNEL_SERVICES))],
            'site_type' => ['required_without_all:sells_at,channels', 'nullable', Rule::in(['store', 'cloud'])],
            'services' => ['nullable', 'array'],
            'services.*' => [Rule::in(ServicePricing::activeKeys())],
            'plan' => ['required', Rule::exists('plans', 'code')->where('is_active', true)],
            'cycle' => ['required', Rule::in(array_keys(Plan::CYCLE_MONTHS))],
            'description' => ['nullable', 'string', 'max:500'],
        ], [
            'business_mode.required' => __('اختر فئة النشاط: التجزئة، أو المطاعم والمقاهي، أو الشحن والتوصيل.'),
            'business_kind.in' => __('اختر نشاطًا من أنواع الفئة المختارة.'),
            'site_type.required_without_all' => __('اختر أين تبيع: في محل، أو متجر إلكتروني، أو منيو إلكتروني.'),
        ], ['business_mode' => __('فئة النشاط'), 'business_kind' => __('النشاط'), 'plan' => __('الباقة'), 'cycle' => __('دورة الدفع')]);
        $plan = Plan::query()->where('code', $data['plan'])->firstOrFail();
        if (! empty($data['channels'])) {
            $data['sells_at'] = ServicePricing::sellsFrom($data['channels'], $data['business_mode']);
        }
        if (isset($data['sells_at'])) {
            $data['site_type'] = in_array($data['sells_at'], ['online', 'home'], true) ? 'cloud' : 'store';
        }
        // الخدمات: ما اختاره المالك، وإلا المقترح لفئته ومكان بيعه. والاشتراك بالخدمات شهري أو سنوي
        if (ServicePricing::activeKeys()) {
            $data['services'] = ServicePricing::clean($data['services'] ?? []) ?: (! empty($data['channels']) ? ServicePricing::forChannels($data['business_mode'], $data['channels']) : null) ?: ServicePricing::suggest($data['business_mode'], $data['sells_at'] ?? ($data['site_type'] === 'cloud' ? 'online' : 'shop'));
            if (! in_array($data['cycle'], ServicePricing::CYCLES, true)) {
                throw ValidationException::withMessages(['cycle' => __('هذه المدة غير متاحة لهذا الاشتراك.')]);
            }
        } elseif (! in_array($data['cycle'], $plan->cycles(), true)) {
            throw ValidationException::withMessages(['cycle' => __('هذه المدة غير متاحة لهذا الاشتراك.')]);
        }
        if (filled($data['description'] ?? null)) {
            $req->forceFill(['description' => $data['description']])->save();
        }
        $owner = Signup::complete($req, $data, $provisioner);
        // رابط مسوّق المنصة (TAS-2975): يُنسب المتجر له، ورمز غير صالح لا يوقف التسجيل
        if ($code = Marketing::fromCookie($request)) {
            try {
                Marketing::attach($owner->establishment, $code, $owner);
            } catch (ValidationException) {
            }
        }
        // شارة «صُنع بحب في لفين» (TAS-3191): المتجر الجديد يُنسب إلى المتجر الذي جاء منه صاحبه
        MadeWithLfeen::attach($owner->establishment, $request);
        StoreReferrals::signed($owner->establishment->refresh()); // يظهر في سجل إحالات المحيل (TAS-3951)
        $request->session()->forget([Signup::SESSION, 'signup_debug_code', 'signup_debug_email_code']);
        Auth::login($owner);
        $request->session()->regenerate();
        // من سجّل بالإنجليزية تبقى واجهته بالإنجليزية
        $owner->forceFill(['last_login_at' => now(), 'ui_prefs' => ['locale' => $req->locale] + ($owner->ui_prefs ?? [])])->save();
        $request->session()->put('locale', $req->locale);
        app()->setLocale($req->locale);
        $trial = $owner->establishment->subscription?->status === 'trial' ? $owner->establishment->subscription : null;
        $status = $trial
            ? __('مرحبًا بك في :app. متجرك جاهز، وتجربتك المجانية مستمرة :days. ادفع الاشتراك قبل نهايتها ليستمر الدخول.', ['app' => Brand::name(), 'days' => Subscription::daysText((int) config('platform.signup_trial_days'))])
            : __('مرحبًا بك في :app. متجرك جاهز، وأكمل دفع الاشتراك خلال :days أيام ليستمر الدخول.', ['app' => Brand::name(), 'days' => config('platform.payment_days')]);

        // بالذكاء الاصطناعي: صفحة ربط المساعد ليكمل الأصناف والإعدادات، واليدوي: معالج الإعداد (TAS-2976)
        return $req->setup_method === 'ai'
            ? redirect()->route('ai-assistants.index')->with('status', $status.' '.__('اربط مساعدك الذكي الآن ليضيف أصنافك ويكمل الإعداد معك.'))
            : redirect()->route('onboarding', 'identity')->with('status', $status);
    }

    /** صفحة خطوة: الطلب في خطوتها (أو بعدها لخطوة طريقة الإعداد)، وإلا يعود إلى خطوته */
    /** البريد له متجر من قبل: إلى الدخول ببريده، مع «نسيت كلمة المرور» إن لم يتذكرها */
    private function toLogin(SignupRequest $req): RedirectResponse
    {
        return redirect()->route('login')->withInput(['email' => $req->email])
            ->with('warning', __('هذا البريد له متجر مسجّل من قبل، فلم يعد رابط التسجيل صالحًا. سجّل الدخول، وإن نسيت كلمة المرور فاختر «نسيت كلمة المرور».'));
    }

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
        if (Signup::closeIfRegistered($req)) {
            return $this->toLogin($req);
        }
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
