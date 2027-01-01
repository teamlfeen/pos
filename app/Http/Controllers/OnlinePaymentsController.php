<?php

namespace App\Http\Controllers;

use App\Services\LfeenPay;
use App\Services\PaymentAccount;
use App\Services\StorePayments;
use App\Support\Addons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * «الإعدادات ← الدفع الإلكتروني» (TAS-3233، طلب حسن 09/12): البطاقات وApple Pay وتابي وتمارا وLFEEN Pay ورابط الصندوق
 * قسم مستقل للمنشأة كلها، لا تابع للمتجر الإلكتروني. الإعداد والحفظ هما نفسهما في صفحة دفع المتجر (StoreAddonController)
 * على حساب الدفع (PaymentAccount)، فلا يتكرر المنطق.
 */
class OnlinePaymentsController extends Controller
{
    public function index(Request $request, StoreAddonController $pages): View
    {
        $est = $request->user()->establishment;
        $store = PaymentAccount::ensure($est);
        abort_unless($store, 404, __('أضف فرعًا وموقعًا للبيع أولًا.'));

        return $pages->paymentsPage($request, $store, true);
    }

    /**
     * الطرق في قائمة الصفحة الواحدة (طلب حسن 15/12): سطر لكل طريقة يُشغَّل ويُوقف وحده.
     * البطاقات (مدى وفيزا وماستركارد وApple Pay) هي LFEEN Pay عند التاجر (طلب حسن 16/12): سطر واحد يشغّل الدفع بالبطاقة
     * وروابط LFEEN Pay معًا، و'lfeen' اسم قديم للسطر نفسه.
     */
    public const SWITCHES = ['card', 'tabby', 'tamara', 'mispay', 'neo', 'lfeen'];

    /**
     * تشغيل طريقة أو إيقافها من سطرها: تُفعَّل إضافتها إن لزم، وتابي وتمارا (إضافة واحدة) كل منهما وحده،
     * فتفعيل أحدهما أول مرة لا يُظهر الآخر. وإيقاف آخر طريقة في الإضافة يوقفها فلا تبقى مفعّلة بلا طريقة.
     */
    public function switch(Request $request, string $method): RedirectResponse
    {
        abort_unless(in_array($method, self::SWITCHES, true), 404);
        $store = PaymentAccount::ensure($request->user()->establishment);
        abort_unless($store, 404);
        $on = $request->boolean('on');
        $method = $method === 'lfeen' ? 'card' : $method;
        $key = StorePayments::METHODS[$method][1];
        $addonOn = in_array($key, Addons::storeEnabled($store), true);
        if ($on && ! $addonOn && ($error = StoreAddonController::cannotEnable($store, $key))) {
            return back()->with('error', $error);
        }
        $settings = (array) ($store->payment_settings ?? []);
        $siblings = array_keys(array_filter(StorePayments::METHODS, fn ($m) => $m[1] === $key));
        foreach ($siblings as $m) {
            if ($m !== $method && $on && ! $addonOn && ! isset($settings[$m])) {
                $settings[$m] = ['on' => false, 'mode' => 'platform'];
            }
        }
        $settings[$method] = ['on' => $on] + (array) ($settings[$method] ?? []) + ['mode' => 'platform'];
        $store->update(['payment_settings' => $settings]);
        $anyOn = collect($siblings)->contains(fn ($m) => StorePayments::setting($store, $m)['on'] ?? true);
        StoreAddonController::setAddon($store, $key, $on || ($addonOn && $anyOn));
        // روابط LFEEN Pay تتبع البطاقات: تعمل معها إن أتاحتها المنصة، وتتوقف بإيقافها
        if ($method === 'card' && (! $on || ! StoreAddonController::cannotEnable($store, LfeenPay::ADDON))) {
            StoreAddonController::setAddon($store, LfeenPay::ADDON, $on);
        }
        $name = $method === 'card' ? 'LFEEN Pay' : __(\App\Payments\Bnpl::NAMES[$method]);

        return back()->with('status', $on ? __('شُغّلت «:name».', ['name' => $name]) : __('أُوقفت «:name».', ['name' => $name]));
    }

    /** تفعيل إضافات الدفع وحدها من هذه الصفحة */
    public function addon(Request $request, string $key, StoreAddonController $pages): RedirectResponse
    {
        abort_unless(in_array($key, PaymentAccount::ADDONS, true), 404);
        $store = PaymentAccount::ensure($request->user()->establishment);
        abort_unless($store, 404);

        return $pages->toggle($request, $store, $key);
    }
}
