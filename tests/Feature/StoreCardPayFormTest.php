<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Payments\HyperPay;
use App\Payments\Simulator;
use App\Services\LfeenPay;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * نموذج الدفع الواحد (TAS-3015): «بطاقة بنكية» واحدة، ولا checkout قبل «تأكيد ودفع الآن»، وEntity العلامة التي عرفها المتصفح،
 * ثم إرسال البطاقة إلى البوابة على الـ checkout نفسه و3DS، والنتيجة من payment-status فقط.
 */
class StoreCardPayFormTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'card-form-shop', 'name' => 'متجر البطاقة', 'is_active' => true, 'pickup' => true, 'delivery' => true,
            'addons' => ['store_online_payment', 'store_bnpl', 'store_lfeen_pay'], 'payments_status' => 'approved', 'payment_settings' => ['lfeen_pay' => ['customer' => true]]]); // «يدفع عني شخص آخر» يفعّله التاجر (BUG-5244)
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl', 'store_lfeen_pay'])->delete();
        $this->product = Product::where('establishment_id', $owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
    }

    private function order(string $payment = 'card'): OnlineOrder
    {
        $this->postJson(route('store.order', $this->store->slug), [
            'name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $payment,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        ])->assertCreated();

        return OnlineOrder::latest('id')->first();
    }

    public function test_card_order_opens_one_form_and_creates_no_checkout_until_the_customer_confirms(): void
    {
        $order = $this->order();
        $this->assertSame(0, OnlinePayment::where('online_order_id', $order->id)->count());

        $page = $this->get(route('store.pay', $order->public_token))->assertOk()
            ->assertSee('data-pay-options', false)->assertSee('بطاقة بنكية')->assertSee('data-brands="mada card"', false)
            ->assertSee('data-net="mada"', false)->assertSee('data-net="visa"', false)->assertSee('data-net="mastercard"', false)
            ->assertSee('تأكيد ودفع الآن')->assertSee(route('store.pay.card', $order->public_token), false)
            ->assertDontSee('data-pay="mada"', false)->assertDontSee('data-pay="card"', false);
        // بادئات مدى للتعرف في المتصفح، وحقول البطاقة بلا name فلا تُرسل إلى خادمنا
        $this->assertStringContainsString('588845', html_entity_decode($page->getContent()));
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*\sname="[^>]*data-cc=/', $page->getContent());
        $this->assertSame(0, OnlinePayment::count());
    }

    public function test_confirming_a_mada_card_creates_the_checkout_with_the_mada_entity_and_pays_through_3ds(): void
    {
        $order = $this->order();
        $s = $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'mada'])->assertOk()->json();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertSame('mada', $p->method);
        $this->assertSame('sim-mada', $p->entity_id);
        $this->assertNotNull($p->checkout_id);
        $this->assertSame(route('payments.simulator.pay', $p->checkout_id), $s['pay']);
        $this->assertSame(route('store.link.result', $p->link_token), $s['result']);
        $this->assertSame(route('store.link', $p->link_token), $s['fallback']);

        // البطاقة من المتصفح إلى البوابة مباشرة، فتطلب 3DS
        // كما يصل من نموذج المتصفح فعلًا: PHP يحوّل card.number إلى card_number
        // إرسال نموذج كالمتصفح (TAS-3091): البوابة تحوّله إلى 3DS
        $this->post($s['pay'], ['paymentBrand' => 'MADA', 'card_number' => '4464040000000007', 'card_holder' => 'SARA AHMED', 'card_expiryMonth' => '12', 'card_expiryYear' => '2031', 'card_cvv' => '123', 'shopperResultUrl' => $s['result']])
            ->assertRedirect(route('payments.simulator.3ds', $p->checkout_id));

        // قبل 3DS لا شيء مدفوع
        $this->get($s['result']);
        $this->assertSame('initiated', $p->fresh()->status);
        $this->assertSame('pending_payment', $order->fresh()->status);

        $this->pass3ds($p->checkout_id)->assertRedirect($s['result']);
        $this->get($s['result'])->assertRedirect(route('store.track', $order->public_token));
        $this->assertSame('paid', $p->fresh()->status);
        $this->assertSame('MADA', $p->fresh()->brand);
        $this->assertSame('new', $order->fresh()->status);
    }

    public function test_the_simulator_answers_json_when_asked_and_never_redirects_a_rejected_card_off_site(): void
    {
        $order = $this->order();
        $s = $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'card'])->assertOk()->json();
        $this->post($s['pay'], ['paymentBrand' => 'MADA', 'card.number' => '4464040000000007', 'shopperResultUrl' => 'https://evil.example/x'])->assertStatus(400);

        $s = $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'card'])->assertOk()->json();
        $p = OnlinePayment::where('online_order_id', $order->id)->latest('id')->first();
        $this->post($s['pay'], ['paymentBrand' => 'VISA', 'card.number' => '4111111111111111', 'card.expiryMonth' => '12', 'card.expiryYear' => '2031', 'card.cvv' => '123', 'shopperResultUrl' => $s['result']], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('result.code', '000.200.000')->assertJsonPath('redirect.url', route('payments.simulator.3ds', $p->checkout_id));
    }

    public function test_visa_goes_with_the_cards_entity_and_a_cancelled_3ds_does_not_pay(): void
    {
        $order = $this->order();
        $s = $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'card'])->assertOk()->json();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertSame('sim-card', $p->entity_id);

        // علامة لا تطابق الـ entity ترفضها البوابة، والنتيجة من الخادم بالسبب
        $this->post($s['pay'], ['paymentBrand' => 'MADA', 'card.number' => '4464040000000007', 'shopperResultUrl' => $s['result']])->assertRedirect($s['result']);
        $this->get($s['result'])->assertRedirect(route('store.checkout', $order->store->slug).'?resume='.$order->public_token)->assertSessionHas('pay_error', 'بيانات البطاقة غير صحيحة.');
        $this->assertSame('failed', $p->fresh()->status);

        // محاولة جديدة = checkout جديد
        $s = $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'card'])->assertOk()->json();
        $p = OnlinePayment::where('online_order_id', $order->id)->latest('id')->first();
        $this->post($s['pay'], ['paymentBrand' => 'VISA', 'card.number' => '4111111111111111', 'card.holder' => 'SARA AHMED', 'card.expiryMonth' => '12', 'card.expiryYear' => '2031', 'card.cvv' => '123', 'shopperResultUrl' => $s['result']])->assertRedirect(route('payments.simulator.3ds', $p->checkout_id));
        $this->pass3ds($p->checkout_id, 'cancel')->assertRedirect($s['result']);
        $this->get($s['result'])->assertRedirect(route('store.checkout', $order->store->slug).'?resume='.$order->public_token)->assertSessionHas('pay_error', 'أُلغيت العملية قبل إتمامها.');
        $this->assertSame('failed', $p->fresh()->status);
        $this->assertSame('pending_payment', $order->fresh()->status);
        // ويعود إلى النموذج ليجرب بطاقة أخرى
        $this->get(route('store.pay', $order->public_token))->assertOk()->assertSee('تأكيد ودفع الآن');
    }

    public function test_the_card_endpoint_validates_the_brand_and_the_order(): void
    {
        $order = $this->order();
        $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'visa'])->assertUnprocessable();
        $this->store->update(['payment_settings' => ['card' => ['on' => false]]]);
        $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'mada'])->assertUnprocessable()->assertJsonStructure(['message']);
        $this->assertSame(0, OnlinePayment::count());
    }

    public function test_bnpl_and_apple_pay_stay_in_the_same_form(): void
    {
        $order = $this->order();
        $this->get(route('store.pay', $order->public_token))->assertSee('value="applepay"', false)->assertSee('value="tabby"', false)->assertSee('value="tamara"', false);
        $this->post(route('store.pay.start', $order->public_token), ['method' => 'tabby'])->assertRedirect();
        $this->assertSame('tabby', OnlinePayment::where('online_order_id', $order->id)->sole()->provider);
    }

    /** BUG-3266: Apple Pay في الصفحة نفسها — الاختيار يحمّل أداة البوابة بعلامة APPLEPAY تحت الخيار، بلا صفحة ثانية */
    public function test_apple_pay_loads_its_button_in_the_same_page(): void
    {
        $order = $this->order();
        $this->get(route('store.pay', $order->public_token))->assertOk()->assertSee('data-applepay hidden', false);
        $s = $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'applepay'])->assertOk()->json();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertSame('applepay', $p->method);
        $this->assertSame('APPLEPAY', $s['brands']);
        $this->assertStringContainsString($p->checkout_id, $s['widget']);
        $this->assertSame(route('store.link.result', $p->link_token), $s['result']);
        $this->assertArrayNotHasKey('pay', $s);
    }

    /** BUG-3266: نطاق غير موثق لدى Apple لا يظهر فيه خيار Apple Pay (إلا في المحاكي)، ويظهر بعد رفع ملف التوثيق */
    public function test_apple_pay_is_hidden_until_the_domain_file_is_uploaded(): void
    {
        $store = $this->order()->store;
        $brands = fn () => collect(app(\App\Services\StorePayments::class)->methodTree($store))->firstWhere('key', 'bank_card')['children'] ?? [];
        $this->assertContains('applepay', array_column($brands(), 'brand')); // المحاكي
        config(['hyperpay.mode' => 'test', 'hyperpay.token' => 'tok', 'hyperpay.entities' => ['mada' => 'e1', 'card' => 'e2', 'applepay' => 'e3', 'default' => 'e2']]);
        $this->assertNotContains('applepay', array_column($brands(), 'brand'));
        $this->assertContains('card', array_column($brands(), 'brand'));
        \App\Models\PlatformSetting::put('apple_pay', ['domain_file' => str_repeat('a', 64)]);
        $this->assertContains('applepay', array_column($brands(), 'brand'));
    }

    public function test_lfeen_pay_link_uses_the_same_form_and_confirms_on_the_payer_page(): void
    {
        $order = $this->order('lfeen_pay');
        $req = LfeenPay::byToken(DB::table('pay_requests')->where('online_order_id', $order->id)->value('token'));
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-pay-options', false)->assertSee(route('store.lfeen.card-start', $req->token), false);
        $this->assertSame(0, OnlinePayment::count());
        $s = $this->postJson(route('store.lfeen.card-start', $req->token), ['brand' => 'card'])->assertOk()->json();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertSame('sim-card', $p->entity_id);
        $this->assertSame(route('store.link.result', $p->link_token), $s['result']);
    }

    public function test_subscription_pays_with_one_bank_card_option_and_the_checkout_starts_on_pay_now(): void
    {
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $plan = Plan::where('is_active', true)->get()->first(fn (Plan $p) => $p->price($p->cycles()[0]) > 0);
        $this->actingAs($owner)->get(route('subscription.show'))->assertOk()->assertSee('data-pay-options', false)->assertSee('بطاقة بنكية')
            ->assertSee('data-brands="mada card"', false)->assertDontSee('value="applepay"', false); // بلا Apple Pay للاشتراكات (TAS-3067)
        $this->assertSame(0, OnlinePayment::count());

        $s = $this->actingAs($owner)->postJson(route('subscription.pay'), ['purpose' => 'subscription', 'plan_id' => $plan->id, 'cycle' => $plan->cycles()[0], 'method' => 'card', 'save_card' => '1'])
            ->assertOk()->json();
        $p = OnlinePayment::sole();
        $this->assertSame(['card', 'sim-card', true], [$p->method, $p->entity_id, (bool) $p->save_card]);
        $this->assertSame(route('subscription.result', $p), $s['result']);
        $this->assertSame(route('subscription.checkout', $p), $s['fallback']);

        $this->post($s['pay'], ['paymentBrand' => 'MASTER', 'card.number' => '5105105105105100', 'card.holder' => 'SARA AHMED', 'card.expiryMonth' => '12', 'card.expiryYear' => '2031', 'card.cvv' => '123', 'shopperResultUrl' => $s['result']])->assertRedirect(route('payments.simulator.3ds', $p->checkout_id));
        $this->pass3ds($p->checkout_id)->assertRedirect($s['result']);
        $this->actingAs($owner)->get($s['result'])->assertOk();
        $this->assertSame('paid', $p->fresh()->status);
    }

    public function test_mada_bins_come_from_config(): void
    {
        config(['hyperpay.mada_bins' => ['123456', '123456', 654321]]);
        $this->assertSame(['123456', '654321'], HyperPay::madaBins());
    }

    /** TAS-3036: صفحة تحقق مستقلة كصفحة البنك (الجهة، والمبلغ، وآخر 4 أرقام، ورمز التجربة)، والرمز الخاطئ يرفض بسبب واضح */
    public function test_3ds_page_shows_the_payment_and_a_wrong_code_declines_with_a_clear_reason(): void
    {
        $order = $this->order();
        $s = $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'mada'])->assertOk()->json();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->post($s['pay'], ['paymentBrand' => 'MADA', 'card.number' => '4464040000000007', 'card.expiryMonth' => '12', 'card.expiryYear' => '2031', 'card.cvv' => '123', 'shopperResultUrl' => $s['result']])->assertRedirect(route('payments.simulator.3ds', $p->checkout_id));

        $code = app(Simulator::class)->threeDs($p->checkout_id)['code'];
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->get(route('payments.simulator.3ds', $p->checkout_id))->assertOk()
            ->assertSee('متجر البطاقة')->assertSee('200.00')->assertSee('•••• 0007')->assertSee('مدى')->assertSee($code)
            ->assertSee('name="code"', false)->assertSee('data-verify-confirm', false)->assertSee('data-verify-cancel', false);

        // بلغة المتجر التي اختارها العميل
        $this->withSession(['store_lang' => 'en'])->get(route('payments.simulator.3ds', $p->checkout_id))->assertOk()->assertSee('Card verification')->assertSee('Pay to');
        $this->flushSession();

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->post(route('payments.simulator.3ds.decide', $p->checkout_id), ['action' => 'verify', 'code' => $wrong])->assertRedirect($s['result']);
        $this->get($s['result'])->assertRedirect(route('store.checkout', $order->store->slug).'?resume='.$order->public_token)->assertSessionHas('pay_error', 'رمز التحقق غير صحيح، فلم يعتمد البنك العملية.');
        $this->assertSame(['failed', '100.380.401'], [$p->fresh()->status, $p->fresh()->result_code]);
        $this->assertSame('pending_payment', $order->fresh()->status);
        // لا قرار ثانٍ على الصفحة نفسها
        $this->get(route('payments.simulator.3ds', $p->checkout_id))->assertNotFound();
        $this->post(route('payments.simulator.3ds.decide', $p->checkout_id), ['action' => 'verify', 'code' => $code])->assertNotFound();
    }

    public function test_the_embedded_simulator_form_also_goes_through_3ds_before_the_result(): void
    {
        $order = $this->order();
        $s = $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'card'])->assertOk()->json();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->postJson(route('payments.simulator.submit', $p->checkout_id), ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031', 'return' => $s['result']])
            ->assertOk()->assertJsonPath('redirect', route('payments.simulator.3ds', $p->checkout_id));
        $this->get($s['result']);
        $this->assertSame('initiated', $p->fresh()->status);
        $this->pass3ds($p->checkout_id)->assertRedirect($s['result']);
        $this->get($s['result'])->assertRedirect(route('store.track', $order->public_token));
        $this->assertSame('paid', $p->fresh()->status);
    }

    public function test_a_wrong_3ds_code_on_the_subscription_shows_the_reason_on_the_result_page(): void
    {
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $plan = Plan::where('is_active', true)->get()->first(fn (Plan $p) => $p->price($p->cycles()[0]) > 0);
        $s = $this->actingAs($owner)->postJson(route('subscription.pay'), ['purpose' => 'subscription', 'plan_id' => $plan->id, 'cycle' => $plan->cycles()[0], 'method' => 'card'])->assertOk()->json();
        $p = OnlinePayment::sole();
        $this->post($s['pay'], ['paymentBrand' => 'VISA', 'card.number' => '4111111111111111', 'card.expiryMonth' => '12', 'card.expiryYear' => '2031', 'card.cvv' => '123', 'shopperResultUrl' => $s['result']])->assertRedirect(route('payments.simulator.3ds', $p->checkout_id));
        $this->get(route('payments.simulator.3ds', $p->checkout_id))->assertOk()->assertSee(config('app.name'))->assertSee('•••• 1111');
        $this->pass3ds($p->checkout_id, 'verify', 'abc')->assertRedirect($s['result']);
        $this->actingAs($owner)->get($s['result'])->assertOk()->assertSee('رمز التحقق غير صحيح، فلم يعتمد البنك العملية.');
        $this->assertSame('failed', $p->fresh()->status);
    }
}
