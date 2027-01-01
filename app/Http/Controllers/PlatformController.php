<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\Subscription;
use App\Platform\MadeWithLfeen;
use App\Support\DomainOwnership;
use App\Support\StoreDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** الواجهة العامة للمنصة: الصفحة الرئيسية بالمزايا والأسعار، (والتسجيل في SignupController) */
class PlatformController extends Controller
{
    /** «/»: لوحة المعلومات للمستخدم المسجل، والصفحة الرئيسية للزائر */
    public function home(Request $request): Response|View|RedirectResponse
    {
        if ($request->user()) {
            return app()->call(DashboardController::class);
        }
        // نطاق المنشأة الخاص: الزائر إلى صفحة الدخول بعلامة المنشأة، لا إلى صفحة المنصة التسويقية
        if ($est = StoreDomain::current()) {
            // وسوم إثبات ملكية النطاق تُقرأ من الصفحة الرئيسية نفسها، فتُعرض معها ثم يُنقل الزائر (TAS-3281)
            return DomainOwnership::metaTags($est)->isNotEmpty()
                ? response()->view('store.domain-root', ['est' => $est, 'to' => route('login')]) : redirect()->route('login');
        }

        return $this->welcome($request);
    }

    public function welcome(Request $request): View
    {
        $this->useLocale($request);

        return view('platform.home', ['plans' => Plan::forPricing()] + $this->guarantee());
    }

    /** صفحة شارة «صُنع بحب في لفين» (TAS-3191): العلامة التجارية للمتجر الذي جاء منه الزائر إن وُجدت، والمزايا حسب نوع النشاط، وزر الاشتراك */
    public function made(Request $request): View
    {
        $this->useLocale($request);
        $from = MadeWithLfeen::visit($request);
        // تُعرض العلامة التجارية التي يراها الزبون فقط، ولا يظهر اسم المنشأة القانوني أبدًا (طلب حسن 07/12)
        $en = app()->getLocale() === 'en';
        $brand = $from ? (trim((string) ($en ? $from->brand_name_en : $from->brand_name)) ?: trim((string) ($en ? $from->brand_name : $from->brand_name_en))) : '';
        $type = $request->query('type') === 'restaurant' ? 'restaurant' : 'retail';

        return view('platform.made', ['brand' => $brand ?: null, 'type' => $type, 'plans' => Plan::forPricing()] + $this->guarantee());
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
            // التجربة المجانية عند التسجيل (TAS-3386) بصيغة اللغة: «3 أيام» / «3 days»
            'trialDays' => $trial = (int) config('platform.signup_trial_days'),
            'trialText' => Subscription::daysText($trial),
        ];
    }

    /** الصفحات العامة بالعربية افتراضيًا، وبالإنجليزية من /en أو من نموذج التسجيل الإنجليزي (lang=en) */
    private function useLocale(Request $request): void
    {
        app()->setLocale($request->route('locale') === 'en' || $request->input('lang') === 'en' ? 'en' : 'ar');
    }
}
