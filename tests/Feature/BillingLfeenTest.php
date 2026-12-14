<?php

namespace Tests\Feature;

use App\Models\AddonSubscription;
use App\Models\OnlinePayment;
use App\Models\PaymentCard;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Payments\Billing;
use App\Payments\LfeenPayments\Mock;
use App\Payments\LfeenPayments\MockPayments;
use App\Payments\LfeenPayments\Settings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * دفع الاشتراك والإضافات عبر صفحة بوابة دفع لفين (TAS-3042): «ادفع الآن» يحوّل إلى صفحة لفين مباشرة،
 * فتُدخل البطاقة مرة واحدة هناك بلا نموذج بطاقة عندنا ولا صفحة HyperPay ثانية، والنتيجة من لفين.
 */
class BillingLfeenTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Plan $plan;

    private string $merchant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['lfeenpay.mode' => 'mock', 'lfeenpay.client_id' => null, 'lfeenpay.client_secret' => null, 'lfeenpay.scope' => null, 'lfeenpay.mock.confirm_seconds' => 3]);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->plan = Plan::where('is_active', true)->get()->first(fn (Plan $p) => $p->price($p->cycles()[0]) > 0);
        // منشأة المنصة لدى محاكي لفين
        $this->merchant = 'mer_'.strtolower(str()->random(16));
        Cache::forever('lfeenpay:mock:m:'.$this->merchant, ['id' => $this->merchant, 'client' => config('lfeenpay.mock.client_id'), 'reference' => 'platform', 'status' => 'active',
            'capabilities' => array_fill_keys(['card', 'mada', 'apple_pay'], ['status' => 'active']), 'limits' => ['per_transaction' => 5_000_000], 'documents' => [], 'domains' => [], 'stale' => [], 'iban' => 'SA0380000000608010167519', 'legal_name' => 'Lfeen']);
        Settings::save(null, ['billing_merchant' => $this->merchant], [], true);
    }

    private function pay(array $data = []): TestResponse
    {
        return $this->actingAs($this->owner)->post(route('subscription.pay'), $data + ['purpose' => 'subscription', 'plan_id' => $this->plan->id, 'cycle' => $this->plan->cycles()[0], 'method' => 'card', 'save_card' => '1']);
    }

    /** الدفع في صفحة لفين المحاكية: البطاقة ثم رمز التحقق، ثم ينتظر التأكيد */
    private function payOnLfeen(OnlinePayment $p, string $card = '4111111111111111'): string
    {
        MockPayments::decide($p->gateway_id, 'pay', $card);
        $url = MockPayments::decide($p->gateway_id, 'verify', null, MockPayments::get($p->gateway_id)['verify']['otp']);
        $this->travel(5)->seconds();

        return $url;
    }

    public function test_the_dialog_has_no_card_fields_and_pay_now_goes_straight_to_the_lfeen_page(): void
    {
        $this->actingAs($this->owner)->get(route('subscription.show'))->assertOk()
            ->assertSee('data-hosted-note', false)->assertSee('data-hosted="1"', false)
            ->assertDontSee('data-card-fields', false)->assertDontSee('data-save-card', false);

        $res = $this->pay();
        $p = OnlinePayment::sole();
        $res->assertRedirect($p->redirect_url.'?lang=ar');
        $this->assertSame(route('store.lfp.mock', $p->gateway_id), $p->redirect_url);
        $this->assertSame(['lfeen', 'initiated', false, null], [$p->gateway, $p->status, (bool) $p->save_card, $p->checkout_id]);
        $intent = MockPayments::get($p->gateway_id);
        $this->assertSame([$this->merchant, (int) round($p->amount * 100), 'card', $p->merchant_reference, route('subscription.result', $p), 'online'],
            [$intent['merchant'], $intent['amount'], $intent['method'], $intent['merchant_reference'], $intent['return_url'], $intent['channel']]);

        // صفحة HyperPay القديمة لا تُفتح لهذه الدفعة: تعيد إلى صفحة لفين
        $this->actingAs($this->owner)->get(route('subscription.checkout', $p))->assertRedirect($p->redirect_url.'?lang=ar');
    }

    public function test_pay_now_opens_the_lfeen_sheet_on_our_page_when_the_checkout_is_lfeens(): void
    {
        $this->pay();
        $p = OnlinePayment::sole();
        $p->update(['redirect_url' => 'https://pay-test.lfeen.com/c/AbCdEf123']);
        $this->actingAs($this->owner)->get(route('subscription.checkout', $p))->assertOk()->assertSee('data-lfp-sheet', false)
            ->assertSee('data-script="https://pay-test.lfeen.com/c/v1/lfeen-pay.js"', false)
            ->assertSee('id="lfeen-payment"', false)->assertSee('LfeenPay.mount', false)
            ->assertSee('data-return="'.route('subscription.result', $p).'"', false)
            ->assertSee(config('app.name'));
        // ما دُفع أو انتهى لا يفتح الورقة
        $p->update(['status' => 'failed']);
        $this->actingAs($this->owner)->get(route('subscription.checkout', $p))->assertRedirect(route('subscription.result', $p));
    }

    public function test_paid_on_lfeen_extends_the_subscription_once(): void
    {
        $this->pay();
        $p = OnlinePayment::sole();
        $back = $this->payOnLfeen($p);
        $this->assertStringStartsWith(route('subscription.result', $p), $back);

        $this->actingAs($this->owner)->get(route('subscription.result', $p))->assertOk();
        $p->refresh();
        $this->assertSame(['paid', 'VISA', '1111'], [$p->status, $p->brand, $p->last4]);
        $this->assertNotNull($p->subscription_payment_id);
        $this->assertSame(0, PaymentCard::count(), 'لا تُحفظ بطاقة من صفحة لفين');

        $this->actingAs($this->owner)->get(route('subscription.result', $p))->assertOk();
        $this->assertSame(1, SubscriptionPayment::where('online_payment_id', $p->id)->count());
    }

    public function test_declined_card_fails_and_the_webhook_completes_an_addon(): void
    {
        config(['lfeenpay.mock.max_attempts' => 1]); // الرفض الأخير ينهي الدفعة (وما قبله يبقيها مفتوحة، TAS-3425)
        $this->pay();
        $p = OnlinePayment::sole();
        $this->payOnLfeen($p, '4000000000000002');
        $this->actingAs($this->owner)->get(route('subscription.result', $p))->assertOk();
        $this->assertSame('failed', $p->fresh()->status);
        $this->assertNull($p->fresh()->subscription_payment_id);

        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->first();
        $this->actingAs($admin, 'platform')->put('/admin/addons', ['prices' => ['hr' => ['monthly' => 49, 'yearly' => 490]]])->assertSessionHas('status');
        Once::flush();
        $addon = 'hr';
        $this->actingAs($this->owner)->post(route('subscription.pay'), ['purpose' => 'addon', 'addon' => $addon, 'cycle' => 'monthly', 'method' => 'card'])->assertSessionHasNoErrors()->assertRedirect();
        $a = OnlinePayment::where('purpose', 'addon')->sole();
        $this->payOnLfeen($a);
        // الإشعار يكفي دون فتح صفحة النتيجة
        $body = json_encode(['id' => 'evt_'.str()->random(12), 'type' => 'payment_intent.succeeded', 'livemode' => false, 'data' => ['object' => ['id' => $a->gateway_id]]]);
        $this->call('POST', route('payments.lfeen.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_LFEEN_SIGNATURE' => Mock::sign($body, config('lfeenpay.mock.webhook_secret'))], $body)->assertOk();
        $this->assertSame('paid', $a->fresh()->status);
        $this->assertNotNull(AddonSubscription::where('establishment_id', $this->owner->establishment_id)->where('addon_key', $addon)->first()?->ends_at);
    }

    public function test_without_a_platform_merchant_billing_stays_on_hyperpay(): void
    {
        Settings::save(null, [], ['billing_merchant']);
        $this->assertFalse(app(Billing::class)->viaLfeen());
        $this->actingAs($this->owner)->get(route('subscription.show'))->assertOk()->assertSee('data-card-fields', false)->assertSee('data-save-card', false);
    }
}
