<?php

namespace Tests;

use App\Platform\Signup;
use App\Services\Tax;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Tax::flush(); // كاش النوع الافتراضي ثابت داخل العملية
    }

    /** العميل يؤكد الدفع بالبطاقة البنكية في نموذج الدفع الواحد، فيُنشأ الـ checkout حينها (TAS-3015) */
    protected function confirmCard(\App\Models\OnlineOrder $order, string $brand = 'mada'): array
    {
        return $this->postJson(route('store.pay.card', $order->public_token), ['brand' => $brand])->assertOk()->json();
    }

    /**
     * تسجيل متجر بكل خطوات التسجيل على مراحل (TAS-2919) من بيانات النموذج القديم الواحد:
     * البيانات ← رمز الجوال (المعروض في بيئة الاختبار) ← رابط البريد ← كلمة المرور ← الطريقة ← الإعداد.
     * يرجع رد أول خطوة تفشل، وإلا رد الإكمال (أو صفحة الإعداد مع until=setup).
     */
    protected function signupStore(array $data): TestResponse
    {
        session()->forget([Signup::SESSION, 'signup_debug_code', 'signup_debug_email_code', 'signup_debug_link']);
        $pick = fn (array $keys) => array_intersect_key($data, array_flip($keys));
        $r = $this->post('/signup', $pick(['store_name', 'store_name_other', 'owner_name', 'email', 'phone', 'plan', 'cycle', 'business_mode', 'terms', 'lang']));
        if (! $r->isRedirect(route('signup.verification'))) {
            return $r;
        }
        // صفحة «التحقق»: رمز الجوال ثم رمز البريد
        $r = $this->post('/signup/phone', ['code' => (string) session('signup_debug_code')]);
        if (! $r->isRedirect(route('signup.verification'))) {
            return $r;
        }
        $this->post('/signup/email', ['email_code' => (string) session('signup_debug_email_code')])->assertRedirect(route('signup.password'));
        $r = $this->post('/signup/password', $pick(['password', 'password_confirmation']));
        if (! $r->isRedirect(route('signup.method'))) {
            return $r;
        }
        $this->post('/signup/method', ['method' => $data['method'] ?? 'manual'])->assertRedirect(route('signup.setup'));
        if (($data['until'] ?? null) === 'setup') {
            return $this->get('/signup/setup');
        }

        return $this->post('/signup/setup', $pick(['business_mode', 'business_kind', 'plan', 'cycle', 'description']) + ['site_type' => $data['site_type'] ?? 'store']);
    }
}
