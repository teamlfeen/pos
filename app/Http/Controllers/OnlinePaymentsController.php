<?php

namespace App\Http\Controllers;

use App\Services\PaymentAccount;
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

    /** تفعيل إضافات الدفع وحدها من هذه الصفحة */
    public function addon(Request $request, string $key, StoreAddonController $pages): RedirectResponse
    {
        abort_unless(in_array($key, PaymentAccount::ADDONS, true), 404);
        $store = PaymentAccount::ensure($request->user()->establishment);
        abort_unless($store, 404);

        return $pages->toggle($request, $store, $key);
    }
}
