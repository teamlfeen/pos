<?php

namespace Tests\Feature;

use App\Models\AddonSubscription;
use App\Models\OnlinePayment;
use App\Models\PaymentCard;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Notifications\PlatformEvent;
use App\Notifications\RenewalResult;
use App\Payments\HyperPay;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Once;
use Tests\TestCase;

/** الدفع الإلكتروني (HyperPay COPYandPAY) والتجديد التلقائي، بمحاكاة ردود HyperPay */
class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = '000102030405060708090A0B0C0D0E0F101112131415161718191A1B1C1D1E1F';

    /** ما يرده HyperPay لنتيجة الدفع وللخصم المتكرر، ويتغير داخل الاختبار */
    private array $paymentResult = [];

    private array $chargeResult = [];

    /** رد البحث بالمرجع (GET /v1/query) */
    private array $queryResult = ['result' => ['code' => '700.400.580', 'description' => 'cannot find transaction']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'hyperpay.mode' => 'test', 'hyperpay.token' => 'test-token', 'hyperpay.webhook_secret' => self::SECRET,
            'hyperpay.entities' => ['mada' => 'ENT-MADA', 'card' => 'ENT-CARD', 'applepay' => 'ENT-APPLE'],
            'hyperpay.recurring_entities' => ['mada' => null, 'card' => 'ENT-CARD-MIT'],
        ]);
        Notification::fake();
        $this->paymentResult = $this->success();
        $this->chargeResult = ['id' => 'PAY-R1', 'result' => ['code' => '000.100.110', 'description' => 'Request successfully processed'], 'card' => ['last4Digits' => '1111']];
        Http::fake(function (HttpRequest $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                $r->method() === 'POST' && $path === '/v1/checkouts' => Http::response(['id' => 'CHK'.substr(md5($r['merchantTransactionId']), 0, 10), 'result' => ['code' => '000.200.100', 'description' => 'successfully created checkout'], 'integrity' => 'sha384-abc']),
                $r->method() === 'GET' && $path === '/v1/query' => Http::response($this->queryResult),
                $r->method() === 'GET' && str_starts_with($path, '/v1/checkouts/') => Http::response($this->paymentResult + ['merchantTransactionId' => OnlinePayment::query()->latest('id')->value('merchant_reference')]),
                $r->method() === 'POST' && str_starts_with($path, '/v1/registrations/') => Http::response($this->chargeResult + ['amount' => $r['amount'], 'currency' => 'SAR', 'merchantTransactionId' => $r['merchantTransactionId']]),
                $r->method() === 'DELETE' => Http::response(['result' => ['code' => '000.100.110']]),
                default => Http::response([], 404),
            };
        });
    }

    private function success(string $amount = '150.00'): array
    {
        return [
            'id' => 'PAY-1', 'paymentType' => 'DB', 'paymentBrand' => 'VISA', 'amount' => $amount, 'currency' => 'SAR',
            'result' => ['code' => '000.100.110', 'description' => "Request successfully processed in 'Merchant in Integrator Test Mode'"],
            'card' => ['bin' => '411111', 'last4Digits' => '1111', 'holder' => 'Saad', 'expiryMonth' => '12', 'expiryYear' => '2030'],
            'registrationId' => 'REG-123456', 'standingInstruction' => ['initialTransactionId' => 'INIT-1'],
        ];
    }

    private function owner(): User
    {
        return User::where('email', 'trial@sabeel.test')->first();
    }

    private function sub(): Subscription
    {
        return Subscription::where('establishment_id', $this->owner()->establishment_id)->first();
    }

    /** يبدأ المالك دفع الاشتراك ويرجع الدفعة */
    private function startPayment(string $method = 'card', string $cycle = 'monthly', bool $save = true): OnlinePayment
    {
        $this->actingAs($this->owner())->post('/settings/subscription/pay', ['purpose' => 'subscription', 'plan_id' => Plan::current()->id, 'cycle' => $cycle, 'method' => $method, 'save_card' => $save ? '1' : '0'])
            ->assertSessionHasNoErrors()->assertRedirect();

        return OnlinePayment::query()->latest('id')->first();
    }

    private function payByCard(): OnlinePayment
    {
        $p = $this->startPayment();
        $this->get("/settings/subscription/pay/{$p->public_id}/result?id={$p->checkout_id}&resourcePath=/v1/checkouts/{$p->checkout_id}/payment")->assertOk();

        return $p->fresh();
    }

    public function test_subscription_page_pays_online_only_from_the_renew_dialog(): void
    {
        // طلبات حسن #103 و#104 (TAS-3030): لا تحويل بنكي مع البوابة، والتجديد نافذة من زر الرأس، والتجديد التلقائي بجوار الباقة
        $this->actingAs($this->owner())->get('/settings/subscription')->assertOk()
            ->assertSee('data-renew-open', false)->assertSee('id="dlg-renew"', false)
            ->assertSee('ادفع الآن')->assertSee('mada')->assertSee('Apple Pay')->assertSee('احفظ البطاقة للتجديد التلقائي')
            ->assertSee('data-auto-renew', false)->assertSee('لا توجد بطاقة محفوظة.')
            ->assertDontSee('سأحوّل بنكيًا')->assertDontSee('الدفع بالتحويل البنكي')->assertDontSee(config('platform.bank.iban'));
        $this->post('/settings/subscription/request', ['plan_id' => Plan::current()->id, 'cycle' => 'yearly'])->assertNotFound();
    }

    public function test_auto_renew_status_shows_the_card_and_the_next_charge(): void
    {
        $this->payByCard();
        $this->actingAs($this->owner())->get('/settings/subscription')->assertOk()
            ->assertSee('data-next-charge', false)->assertSee('الخصم القادم')->assertSee('إيقاف التجديد التلقائي')->assertSee('حذف البطاقة');
    }

    public function test_without_keys_there_is_no_bank_transfer_only_a_notice(): void
    {
        config(['hyperpay.token' => null]);
        // ولا تقسيط بحساب المنصة (TAS-3178)
        \App\Models\PlatformSetting::put(\App\Payments\Billing::SETTING, (array) \App\Models\PlatformSetting::get(\App\Payments\Billing::SETTING) + ['bnpl' => ['tabby' => ['on' => false], 'tamara' => ['on' => false]]]);
        // الدفع إلكتروني فقط (طلب حسن 05/12): لا تحويل ولا طلب يدوي، بل تنبيه وزر معطّل
        $this->actingAs($this->owner())->get('/settings/subscription')->assertOk()->assertSee('data-pay-off', false)
            ->assertDontSee('الدفع بالتحويل البنكي')->assertDontSee('data-bank-transfer', false)->assertDontSee(config('platform.bank.iban'))->assertDontSee('طلب التجديد')->assertDontSee('طلب هذه الباقة');
        $this->post('/settings/subscription/pay', ['purpose' => 'subscription', 'plan_id' => Plan::current()->id, 'cycle' => 'monthly', 'method' => 'card'])->assertNotFound();
    }

    public function test_card_payment_activates_the_subscription_and_saves_the_card(): void
    {
        $p = $this->startPayment('card', 'monthly');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://eu-test.oppwa.com/v1/checkouts' && $r->hasHeader('Authorization', 'Bearer test-token')
            && $r['entityId'] === 'ENT-CARD' && $r['amount'] === '150.00' && $r['currency'] === 'SAR' && $r['paymentType'] === 'DB'
            && $r['createRegistration'] === 'true' && $r['standingInstruction.mode'] === 'INITIAL' && $r['standingInstruction.source'] === 'CIT'
            && $r['testMode'] === 'INTERNAL' && $r['customParameters[3DS2_enrolled]'] === 'true' && $r['merchantTransactionId'] === $p->merchant_reference && $r['customer.email'] === 'trial@sabeel.test' && $r['billing.country'] === 'SA');

        $this->get("/settings/subscription/pay/{$p->public_id}")->assertOk()
            ->assertSee('https://eu-test.oppwa.com/v1/paymentWidgets.js?checkoutId='.$p->checkout_id, false)
            ->assertSee('integrity="sha384-abc"', false)->assertSee('data-brands="VISA MASTER"', false)->assertSee('150.00');

        $this->get("/settings/subscription/pay/{$p->public_id}/result?id={$p->checkout_id}")->assertOk()->assertSee('تم الدفع بنجاح')->assertSee('حُفظت البطاقة')
            ->assertSee('فيزا')->assertDontSee('فيزا وماستركارد'); // نوع البطاقة الفعلي لا اسم الطريقة العام
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'GET' && str_contains($r->url(), "/v1/checkouts/{$p->checkout_id}/payment?entityId=ENT-CARD"));

        $sub = $this->sub();
        $this->assertSame('active', $sub->state());
        $this->assertTrue($sub->ends_at->between(now()->addMonth()->subMinute(), now()->addMonth()->addMinute()));
        $this->assertNotNull($sub->started_at);
        $this->assertTrue($sub->auto_renew);
        $this->assertSame('paid', $p->fresh()->status);
        $pay = SubscriptionPayment::where('online_payment_id', $p->id)->sole();
        $this->assertSame('card', $pay->method);
        $this->assertEquals(150, (float) $pay->amount);
        $this->assertEquals(150, $sub->paidTotal()); // الضمان يشمل الدفع الإلكتروني

        $card = PaymentCard::where('establishment_id', $sub->establishment_id)->sole();
        $this->assertSame('REG-123456', $card->registration_id);
        $this->assertNotSame('REG-123456', DB::table('payment_cards')->value('registration_id')); // مشفّر في القاعدة
        $this->assertSame('1111', $card->last4);
        $this->assertSame('INIT-1', $card->initial_transaction_id);

        // تحديث صفحة النتيجة لا يسأل HyperPay مرة أخرى ولا يكرر الدفعة
        $sent = Http::recorded()->count();
        $this->get("/settings/subscription/pay/{$p->public_id}/result")->assertOk()->assertSee('تم الدفع بنجاح');
        $this->assertSame($sent, Http::recorded()->count());
        $this->assertSame(1, SubscriptionPayment::where('establishment_id', $sub->establishment_id)->count());

        $this->get('/settings/subscription')->assertSee('التجديد التلقائي')->assertSee('•••• 1111')->assertSee('سجل الدفع الإلكتروني')->assertSee($p->merchant_reference);
    }

    public function test_mada_uses_its_own_entity_and_apple_pay_is_not_offered_for_subscriptions(): void
    {
        $this->startPayment('mada');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://eu-test.oppwa.com/v1/checkouts' && $r['entityId'] === 'ENT-MADA' && $r['testMode'] === 'INTERNAL');
        // اشتراكات المنصة بلا Apple Pay (TAS-3067) رغم وجود معرّفه في مفاتيح HyperPay
        $this->assertNotContains('applepay', app(\App\Payments\Billing::class)->methods());
        $this->actingAs($this->owner())->post('/settings/subscription/pay', ['purpose' => 'subscription', 'plan_id' => Plan::current()->id, 'cycle' => 'yearly', 'method' => 'applepay'])
            ->assertSessionHasErrors('method');
        Http::assertNotSent(fn (HttpRequest $r) => ($r['entityId'] ?? null) === 'ENT-APPLE');
    }

    public function test_declined_payment_changes_nothing_and_explains_why(): void
    {
        $this->paymentResult = ['id' => 'PAY-2', 'amount' => '150.00', 'currency' => 'SAR', 'result' => ['code' => '800.100.151', 'description' => 'transaction declined (invalid card)']];
        $p = $this->payByCard();
        $this->assertSame('failed', $p->status);
        $this->get("/settings/subscription/pay/{$p->public_id}/result")->assertSee('لم يكتمل الدفع')->assertSee('رفض البنك البطاقة')->assertSee('800.100.151');
        $this->assertSame('pending', $this->sub()->status);
        $this->assertSame(0, SubscriptionPayment::count() - SubscriptionPayment::whereNull('online_payment_id')->count());
        $this->assertSame(0, PaymentCard::count());
    }

    public function test_success_with_a_different_amount_is_rejected(): void
    {
        $this->paymentResult = $this->success('1.00');
        $p = $this->payByCard();
        $this->assertSame('failed', $p->status);
        $this->assertSame('pending', $this->sub()->status);
    }

    public function test_pending_result_keeps_waiting_and_webhook_completes_it(): void
    {
        $this->paymentResult = ['id' => 'PAY-3', 'amount' => '150.00', 'currency' => 'SAR', 'result' => ['code' => '000.200.000', 'description' => 'transaction pending']];
        $p = $this->payByCard();
        $this->assertSame('pending', $p->status);
        $this->get("/settings/subscription/pay/{$p->public_id}/result")->assertSee('الدفع قيد التأكيد');

        $payload = ['type' => 'PAYMENT', 'payload' => $this->success() + ['merchantTransactionId' => $p->merchant_reference]];
        [$body, $iv, $tag] = HyperPay::encryptWebhook($payload, self::SECRET);
        $hook = fn ($b, $i, $t) => $this->call('POST', '/payments/hyperpay/webhook', [], [], [], ['HTTP_X_INITIALIZATION_VECTOR' => $i, 'HTTP_X_AUTHENTICATION_TAG' => $t, 'CONTENT_TYPE' => 'text/plain'], $b);

        // وسم مزوّر يُرفض ولا يغيّر شيئًا
        $hook($body, $iv, str_repeat('0', 32))->assertStatus(400);
        $this->assertSame('pending', $p->fresh()->status);

        $hook($body, $iv, $tag)->assertOk();
        $hook($body, $iv, $tag)->assertOk(); // تكرار الإشعار لا يكرر التمديد
        $this->assertSame('paid', $p->fresh()->status);
        $this->assertSame('active', $this->sub()->status);
        $this->assertSame(1, SubscriptionPayment::where('online_payment_id', $p->id)->count());
    }

    public function test_result_is_asked_with_the_entity_the_checkout_was_created_with(): void
    {
        $p = $this->startPayment('card');
        $this->assertSame('ENT-CARD', $p->entity_id);
        config(['hyperpay.entities.card' => 'ENT-CARD-NEW']); // تغيّر الإعداد بعد بدء الدفع
        $this->get("/settings/subscription/pay/{$p->public_id}/result")->assertOk()->assertSee('تم الدفع بنجاح');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), "/v1/checkouts/{$p->checkout_id}/payment?entityId=ENT-CARD") && ! str_contains($r->url(), 'ENT-CARD-NEW'));
    }

    public function test_live_mode_sends_no_test_parameters(): void
    {
        config(['hyperpay.mode' => 'live']);
        $this->startPayment('card');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://eu-prod.oppwa.com/v1/checkouts' && ! isset($r['testMode']) && ! isset($r['customParameters[3DS2_enrolled]']));
    }

    public function test_abandoned_checkout_without_a_transaction_expires_after_the_page_ends(): void
    {
        $this->paymentResult = ['result' => ['code' => '200.300.404', 'description' => 'invalid or missing parameter']];
        $p = $this->startPayment('card');
        $this->travel(20)->minutes();
        app(\App\Payments\Billing::class)->reconcile();
        $this->assertSame('initiated', $p->fresh()->status); // صفحة الدفع لم تنتهِ بعد

        $this->travel(20)->minutes();
        app(\App\Payments\Billing::class)->reconcile();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/v1/query?') && $r['merchantTransactionId'] === $p->merchant_reference && $r['entityId'] === 'ENT-CARD');
        $this->assertSame('expired', $p->fresh()->status);
        $this->assertSame('700.400.580', $p->fresh()->result_code);
        $this->assertSame('pending', $this->sub()->status);
    }

    public function test_abandoned_checkout_paid_at_hyperpay_is_completed_from_the_query(): void
    {
        $p = $this->startPayment('card', 'monthly', false);
        $this->paymentResult = ['result' => ['code' => '200.300.404', 'description' => 'invalid or missing parameter']];
        $this->queryResult = ['result' => ['code' => '000.000.100', 'description' => 'successful request'], 'payments' => [
            ['id' => 'PAY-OLD', 'paymentType' => 'DB', 'amount' => '150.00', 'currency' => 'SAR', 'merchantTransactionId' => $p->merchant_reference, 'timestamp' => '2026-11-28 10:00:00', 'result' => ['code' => '800.100.151', 'description' => 'declined']],
            $this->success() + ['merchantTransactionId' => $p->merchant_reference, 'timestamp' => '2026-11-28 09:59:00'],
        ]];
        $this->travel(40)->minutes();
        app(\App\Payments\Billing::class)->reconcile();
        $this->assertSame('paid', $p->fresh()->status);
        $this->assertSame('PAY-1', $p->fresh()->gateway_id);
        $this->assertSame('active', $this->sub()->status);
    }

    public function test_abandoned_checkout_still_in_3ds_waits(): void
    {
        $this->paymentResult = ['result' => ['code' => '200.300.404', 'description' => 'invalid or missing parameter']];
        $p = $this->startPayment('card');
        $this->queryResult = ['result' => ['code' => '000.000.100'], 'payments' => [['id' => 'PAY-9', 'paymentType' => 'DB', 'result' => ['code' => '000.200.000', 'description' => 'transaction pending']]]];
        $this->travel(40)->minutes();
        app(\App\Payments\Billing::class)->reconcile();
        $this->assertSame('initiated', $p->fresh()->status);
    }

    public function test_auto_renewal_charges_the_saved_card_before_the_period_ends(): void
    {
        $this->payByCard();
        $end = $this->sub()->ends_at;
        $this->artisan('billing:renew')->assertSuccessful();
        $this->assertSame(0, OnlinePayment::where('recurring', true)->count()); // لم يحن وقته

        $this->travelTo($end->copy()->subHours(12));
        $this->artisan('billing:renew')->assertSuccessful();
        $renewal = OnlinePayment::where('recurring', true)->sole();
        $this->assertSame('paid', $renewal->status);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/v1/registrations/REG-123456/payments') && $r['entityId'] === 'ENT-CARD-MIT'
            && $r['standingInstruction.mode'] === 'REPEATED' && $r['standingInstruction.source'] === 'MIT' && $r['standingInstruction.initialTransactionId'] === 'INIT-1' && $r['amount'] === '150.00');
        $this->assertTrue($this->sub()->ends_at->equalTo($end->copy()->addMonthNoOverflow()));
        $this->assertSame('تجديد تلقائي', SubscriptionPayment::where('online_payment_id', $renewal->id)->sole()->note);
        Notification::assertSentTo($this->owner(), RenewalResult::class, fn ($n) => $n->kind === 'renewed');

        $this->artisan('billing:renew');
        $this->assertSame(1, OnlinePayment::where('recurring', true)->count()); // لا خصم مكرر
    }

    public function test_failed_renewal_retries_then_stops_and_alerts_the_owner_and_admins(): void
    {
        $this->payByCard();
        $end = $this->sub()->ends_at;
        $this->chargeResult = ['id' => 'PAY-F', 'result' => ['code' => '800.100.155', 'description' => 'transaction declined (amount exceeds credit)']];

        $this->travelTo($end->copy()->subHours(12));
        $this->artisan('billing:renew');
        $sub = $this->sub();
        $this->assertSame(1, $sub->renew_attempts);
        $this->assertNotNull($sub->next_renew_at);
        $this->assertStringContainsString('الرصيد أو الحد غير كافٍ', $sub->renew_error);
        $this->assertSame('800.100.155', OnlinePayment::where('recurring', true)->sole()->result_code);
        Notification::assertSentTo($this->owner(), RenewalResult::class, fn ($n) => $n->kind === 'failed');
        $this->actingAs($this->owner())->get('/settings/subscription')->assertSee('تعذّر التجديد:')->assertSee('المحاولة التالية');

        $this->artisan('billing:renew');
        $this->assertSame(1, OnlinePayment::where('recurring', true)->count()); // ينتظر موعد المحاولة التالية

        foreach ([2, 3, 4] as $n) {
            $this->travel(25)->hours();
            $this->artisan('billing:renew');
            $this->assertSame($n, OnlinePayment::where('recurring', true)->count());
        }
        $sub = $this->sub();
        $this->assertNull($sub->next_renew_at);
        Notification::assertSentTo($this->owner(), RenewalResult::class, fn ($n) => $n->kind === 'stopped');
        Notification::assertSentTo(PlatformAdmin::where('email', 'platform@sabeel.test')->first(), PlatformEvent::class);

        $this->travel(5)->hours();
        $this->artisan('billing:renew');
        $this->assertSame(4, OnlinePayment::where('recurring', true)->count());
        $this->assertSame('grace', $this->sub()->state()); // ما زالت المهلة، ثم يتوقف الدخول كأي اشتراك غير مدفوع

        // المالك يدفع يدويًا فيعود كل شيء طبيعيًا
        $this->paymentResult = $this->success();
        $this->payByCard();
        $this->assertSame(0, $this->sub()->renew_attempts);
        $this->assertNull($this->sub()->renew_error);
    }

    public function test_owner_stops_auto_renewal_or_removes_the_card(): void
    {
        $this->payByCard();
        $this->put('/settings/subscription/auto-renew', ['on' => 0])->assertSessionHas('status');
        $this->assertFalse($this->sub()->auto_renew);
        $this->travelTo($this->sub()->ends_at->copy()->subHours(2));
        $this->artisan('billing:renew');
        $this->assertSame(0, OnlinePayment::where('recurring', true)->count());

        $this->put('/settings/subscription/auto-renew', ['on' => 1]);
        $this->assertTrue($this->sub()->auto_renew);
        $card = PaymentCard::sole();
        $this->delete("/settings/subscription/cards/{$card->public_id}")->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_contains($r->url(), '/v1/registrations/REG-123456?entityId=ENT-CARD'));
        $this->assertSame(0, PaymentCard::count());
        $this->assertFalse($this->sub()->auto_renew);
        $this->put('/settings/subscription/auto-renew', ['on' => 1])->assertSessionHas('error');
    }

    public function test_cancelling_the_subscription_stops_auto_renewal(): void
    {
        $this->payByCard();
        $this->post('/settings/subscription/cancel', ['reason' => 'نغلق المحل', 'confirm' => '1'])->assertSessionHas('status');
        $this->assertFalse($this->sub()->auto_renew);
    }

    public function test_only_the_owner_pays_and_sees_their_own_payments(): void
    {
        $p = $this->startPayment();
        $cashier = User::where('establishment_id', '!=', $this->owner()->establishment_id)->where('role', 'owner')->first();
        $this->actingAs($cashier)->get("/settings/subscription/pay/{$p->public_id}")->assertNotFound();
        $this->actingAs($cashier)->get("/settings/subscription/pay/{$p->public_id}/result")->assertNotFound();
        $staff = User::where('establishment_id', $cashier->establishment_id)->where('role', '!=', 'owner')->first();
        $this->actingAs($staff)->post('/settings/subscription/pay', ['purpose' => 'subscription', 'plan_id' => Plan::current()->id, 'cycle' => 'monthly', 'method' => 'card'])->assertForbidden();
    }

    public function test_paid_addon_needs_a_subscription_paid_online(): void
    {
        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->first();
        $this->actingAs($admin, 'platform')->put('/admin/addons', ['prices' => ['hr' => ['monthly' => 49, 'yearly' => 490]]])->assertSessionHas('status');
        $this->actingAs($admin, 'platform')->get('/admin/addons')->assertOk()->assertSee('مدفوعة');
        Once::flush();
        $owner = $this->owner();
        $this->assertTrue(Addons::isPaid('hr'));
        $this->assertFalse(Addons::on($owner->establishment, 'hr'));

        $this->actingAs($owner)->get('/settings/addons')->assertOk()->assertSee('49.00')->assertSee('اشترك')->assertSee('الاشتراك في «الموارد البشرية»');
        $this->put('/settings/addons/hr', ['on' => 1])->assertSessionHas('error');

        $this->post('/settings/subscription/pay', ['purpose' => 'addon', 'addon' => 'hr', 'cycle' => 'monthly', 'method' => 'mada', 'save_card' => '1'])->assertSessionHasNoErrors();
        $p = OnlinePayment::latest('id')->first();
        $this->assertSame('addon', $p->purpose);
        $this->assertEquals(49, (float) $p->amount);
        $this->paymentResult = $this->success('49.00');
        $this->get("/settings/subscription/pay/{$p->public_id}/result")->assertSee('تم الدفع بنجاح')->assertSee('فُعّلت الإضافة');

        Once::flush();
        $owner->establishment->refresh();
        $asub = AddonSubscription::where('establishment_id', $owner->establishment_id)->where('addon_key', 'hr')->sole();
        $this->assertTrue($asub->isActive());
        $this->assertTrue($asub->auto_renew);
        $this->assertTrue(Addons::on($owner->establishment, 'hr'));
        $this->assertSame('pending', $this->sub()->status); // دفع الإضافة لا يدفع الاشتراك
        $this->get('/hr')->assertOk();

        // تتجدد الإضافة من البطاقة نفسها عند نهاية مدتها
        $this->travelTo($asub->ends_at->copy()->subHours(1));
        $this->artisan('billing:renew');
        $this->assertTrue(AddonSubscription::find($asub->id)->ends_at->gt($asub->ends_at));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/v1/registrations/') && $r['amount'] === '49.00' && $r['entityId'] === 'ENT-MADA');

        $this->actingAs($admin, 'platform')->get('/admin/payments')->assertOk()->assertSee($p->merchant_reference)->assertSee('بيئة الاختبار');
        $this->actingAs($admin, 'platform')->get('/admin/stores/'.$owner->establishment->public_id)->assertOk()->assertSee('الدفع الإلكتروني والتجديد التلقائي')->assertSee('الموارد البشرية');
    }

    public function test_simulator_runs_the_whole_flow_without_hyperpay(): void
    {
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null], 'hyperpay.recurring_entities' => []]);
        Http::fake(fn () => Http::response([], 500)); // لا اتصال خارجي
        $p = $this->startPayment('card');
        $this->get("/settings/subscription/pay/{$p->public_id}")->assertOk()->assertSee('وضع المحاكاة')->assertSee('/payments/simulator/widget/'.$p->checkout_id, false);
        $this->get('/payments/simulator/widget/'.$p->checkout_id)->assertOk()->assertHeader('Content-Type', 'application/javascript; charset=UTF-8');
        $this->postJson('/payments/simulator/'.$p->checkout_id, ['number' => '5105 1051 0510 5100', 'month' => '12', 'year' => '2031', 'holder' => 'Saad'])->assertOk();
        $this->get("/settings/subscription/pay/{$p->public_id}/result")->assertSee('تم الدفع بنجاح');
        $this->assertSame('active', $this->sub()->status);
        $this->assertSame('5100', PaymentCard::sole()->last4);

        // هذه البطاقة يُرفض تجديدها في المحاكي
        $this->travelTo($this->sub()->ends_at->copy()->subHours(2));
        $this->artisan('billing:renew');
        $this->assertSame(1, $this->sub()->renew_attempts);

        config(['hyperpay.mode' => 'test']);
        $this->get('/payments/simulator/widget/'.$p->checkout_id)->assertNotFound();
    }

    public function test_terms_explain_auto_renewal_and_card_storage(): void
    {
        $this->get('/terms')->assertOk()->assertSee('التجديد التلقائي')->assertSee('HyperPay');
        $this->get('/en/terms')->assertOk()->assertSee('Automatic renewal');
    }

    public function test_result_codes_are_classified_like_hyperpay(): void
    {
        $this->assertSame('paid', HyperPay::classify('000.000.000'));
        $this->assertSame('paid', HyperPay::classify('000.100.110'));
        $this->assertSame('paid', HyperPay::classify('000.400.000'));
        $this->assertSame('failed', HyperPay::classify('000.400.030'));
        $this->assertSame('pending', HyperPay::classify('000.200.000'));
        $this->assertSame('pending', HyperPay::classify('800.400.500'));
        $this->assertSame('failed', HyperPay::classify('800.100.151'));
        $this->assertSame('failed', HyperPay::classify('100.396.101'));
        $this->assertSame('failed', HyperPay::classify(null));
    }
}
