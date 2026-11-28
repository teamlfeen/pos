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
    public function home(Request $request): Response|View
    {
        if ($request->user()) {
            return app()->call(DashboardController::class);
        }

        return $this->welcome();
    }

    public function welcome(): View
    {
        return view('platform.home', [
            'plans' => Plan::forPricing(),
            'trialDays' => (int) config('platform.trial_days'),
        ]);
    }

    public function signupForm(Request $request): View
    {
        abort_unless(config('platform.signup_enabled'), 404);
        $plans = Plan::forPricing();

        return view('platform.signup', [
            'plans' => $plans,
            'selected' => $plans->firstWhere('code', $request->query('plan'))?->code ?? $plans->firstWhere('is_featured', true)?->code ?? $plans->first()?->code,
            'cycle' => $request->query('cycle') === 'yearly' ? 'yearly' : 'monthly',
            'trialDays' => (int) config('platform.trial_days'),
        ]);
    }

    public function signup(Request $request, StoreProvisioner $provisioner): RedirectResponse
    {
        abort_unless(config('platform.signup_enabled'), 404);
        $data = $request->validate([
            'store_name' => ['required', 'string', 'min:2', 'max:120'],
            'owner_name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['required', 'regex:/^05\d{8}$/'],
            'city' => ['nullable', 'string', 'max:60'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'plan' => ['required', Rule::exists('plans', 'code')->where('is_active', true)],
            'cycle' => ['required', Rule::in(['monthly', 'yearly'])],
            'terms' => ['accepted'],
        ], [
            'email.unique' => 'هذا البريد مسجل مسبقًا. سجّل الدخول بدلًا من ذلك.',
            'phone.regex' => 'اكتب رقم الجوال بالصيغة 05XXXXXXXX.',
            'terms.accepted' => 'وافق على شروط الاستخدام للمتابعة.',
        ], [
            'store_name' => 'اسم المتجر', 'owner_name' => 'اسمك', 'email' => 'البريد الإلكتروني', 'phone' => 'رقم الجوال',
            'password' => 'كلمة المرور', 'plan' => 'الباقة',
        ]);

        $owner = $provisioner->create($data, Plan::query()->where('code', $data['plan'])->firstOrFail(), $data['cycle']);
        app(Reminders::class)->newStore($owner->establishment, $owner, Plan::query()->where('code', $data['plan'])->value('name'));
        Auth::login($owner);
        $request->session()->regenerate();
        $owner->forceFill(['last_login_at' => now()])->save();

        return redirect()->route('dashboard')->with('status', 'مرحبًا بك في '.config('app.name').'. بدأت فترة التجربة المجانية لمدة '.config('platform.trial_days').' يومًا.');
    }
}
