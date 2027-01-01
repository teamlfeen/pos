<?php

namespace Tests;

use App\Models\OnlineOrder;
use App\Payments\BnplSimulator;
use App\Payments\Simulator;
use App\Platform\Signup;
use App\Services\Tax;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\SeedSnapshot;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Tax::flush(); // كاش النوع الافتراضي ثابت داخل العملية
        // لا اتصال حقيقي من الاختبارات: كل طلب خارجي في Http::fake، عدا محاكي لفين (handler داخل التطبيق بلا شبكة)
        Http::preventStrayRequests()->allowStrayRequests(['https://lfeen-payments.mock/*']);
    }

    /** DatabaseSeeder من لقطة محفوظة في العملية متى طابقت القاعدة حالتها عند الالتقاط (Tests\Support\SeedSnapshot) */
    public function seed($class = DatabaseSeeder::class)
    {
        if ($class === DatabaseSeeder::class) {
            SeedSnapshot::seed(fn () => parent::seed($class));

            return $this;
        }

        return parent::seed($class);
    }

    /** العميل يؤكد الدفع بالبطاقة البنكية في نموذج الدفع الواحد، فيُنشأ الـ checkout حينها (TAS-3015) */
    /** الدافع يُدخل رمز التحقق الصحيح في صفحة 3-D Secure المحاكية (TAS-3036) */
    protected function pass3ds(string $checkoutId, string $action = 'verify', ?string $code = null): TestResponse
    {
        $this->get(route('payments.simulator.3ds', $checkoutId))->assertOk()->assertSee('data-pay-verify="card"', false);

        return $this->post(route('payments.simulator.3ds.decide', $checkoutId), ['action' => $action, 'code' => $code ?? app(Simulator::class)->threeDs($checkoutId)['code']]);
    }

    /** «موافقة» في صفحة تابي أو تمارا المحاكية ثم رمز الجوال الصحيح: يرجع عنوان الرجوع إلى المتجر */
    protected function approveBnpl(string $id): string
    {
        $this->post(route('store.pay.decide', $id), ['approve' => 1])->assertRedirect(route('store.pay.simulate.verify', $id));
        $this->get(route('store.pay.simulate.verify', $id))->assertOk()->assertSee('data-pay-verify="bnpl"', false);

        return $this->post(route('store.pay.simulate.check', $id), ['action' => 'verify', 'code' => BnplSimulator::find($id)['otp']])->headers->get('Location');
    }

    protected function confirmCard(OnlineOrder $order, string $brand = 'mada'): array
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
