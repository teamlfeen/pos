<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** رابط الدفع الموحّد /pay/{token} وواجهته العامة link/checkout/verify، وشجرة طرق الدفع، والمطابقة الدورية، كما في باك إقامتك (TAS-2822) */
class StorePaymentLinkTest extends TestCase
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
            'slug' => 'link-shop', 'name' => 'متجر الرابط', 'is_active' => true, 'pickup' => true, 'delivery' => true,
            'addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->product = Product::where('establishment_id', $owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
    }

    /** يضع الطلب، والبطاقة البنكية يؤكدها العميل في نموذج الدفع الواحد فيُنشأ الـ checkout حينها (TAS-3015) */
    private function place(string $payment, array $extra = [])
    {
        $res = $this->postJson(route('store.order', $this->store->slug), $extra + [
            'name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $payment,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        ]);
        if ($payment === 'card' && ($extra['brand'] ?? null) !== 'applepay' && $res->status() === 201) {
            $this->postJson(route('store.pay.card', OnlineOrder::latest('id')->value('public_token')), ['brand' => $extra['brand'] ?? 'mada'])->assertOk();
        }

        return $res;
    }

    public function test_card_order_opens_the_unified_link_and_the_public_api_follows_it_to_the_end(): void
    {
        $url = $this->place('card', ['brand' => 'mada'])->assertCreated()->json('url');
        $order = OnlineOrder::latest('id')->first();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertSame(route('store.pay', $order->public_token), $url); // نموذج الدفع الواحد، والـ checkout بعد التأكيد (TAS-3015)
        $url = route('store.link', $p->link_token);
        $this->assertMatchesRegularExpression('#/pay/[A-Za-z0-9_-]{43}$#', $url);
        $this->assertEqualsWithDelta(30, now()->diffInMinutes($p->link_expires_at), 1);

        $this->get($url)->assertOk()->assertSee('/payments/simulator/widget/'.$p->checkout_id, false)->assertSee('data-brands="MADA"', false)
            ->assertSee(route('store.link.result', $p->link_token), false);

        $this->getJson(route('api.payments.link', $p->link_token))->assertOk()->assertJson([
            'orderNumber' => $order->number, 'amount' => 200, 'currencyCode' => 'SAR', 'method' => 'mada', 'methodLabel' => 'مدى', 'provider' => 'HyperPay',
            'hyperPayBrands' => 'MADA', 'status' => 'CheckoutCreated', 'canPay' => true, 'requiredPayerFields' => [], 'applePay' => null, 'unavailableReasonCode' => null,
        ]);
        // الاستدعاء المكرر يعيد الجلسة نفسها
        $c = $this->postJson(route('api.payments.checkout', $p->link_token))->assertOk()->assertJson(['checkoutId' => $p->checkout_id, 'hyperPayBrands' => 'MADA', 'checkoutUrl' => null])->json();
        $this->assertStringContainsString($p->checkout_id, $c['checkoutWidgetUrl']);
        $this->postJson(route('api.payments.checkout', $p->link_token))->assertJson(['checkoutId' => $p->checkout_id]);
        $this->assertSame(1, OnlinePayment::where('online_order_id', $order->id)->count());

        $this->postJson('/payments/simulator/'.$p->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->getJson(route('api.payments.verify', $p->link_token))->assertOk()->assertJson(['isSuccessful' => true, 'paymentStatus' => 'Paid', 'orderConfirmed' => true, 'requiresReconciliation' => false]);
        $this->getJson(route('api.payments.verify', $p->link_token))->assertJson(['isSuccessful' => true, 'paymentStatus' => 'Paid']);
        $this->assertSame('new', $order->fresh()->status);

        $this->getJson(route('api.payments.link', $p->link_token))->assertJson(['status' => 'Paid', 'canPay' => false, 'unavailableReasonCode' => 'ALREADY_PROCESSED']);
        $this->postJson(route('api.payments.checkout', $p->link_token))->assertStatus(409)->assertJson(['errorCode' => 'ALREADY_PROCESSED']);
        $this->get($url)->assertRedirect(route('store.track', $order->public_token));
    }

    public function test_declined_card_on_the_link_returns_to_the_pay_page_with_the_reason(): void
    {
        $this->place('card')->assertCreated();
        $p = OnlinePayment::latest('id')->first();
        $this->postJson('/payments/simulator/'.$p->checkout_id, ['number' => '4000 0000 0000 0002', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.link.result', $p->link_token))->assertRedirect(route('store.checkout', $p->order->store->slug).'?resume='.$p->order->public_token)->assertSessionHas('pay_error');
        $this->getJson(route('api.payments.verify', $p->link_token))->assertJson(['isSuccessful' => false, 'paymentStatus' => 'Failed'])->assertJsonPath('errorMessage', fn ($m) => is_string($m) && $m !== '');
    }

    public function test_expired_link_shows_why_and_refuses_checkout(): void
    {
        $this->place('tabby')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $p = app(StorePayments::class)->createLink($order, 'card', 'applepay');
        $this->getJson(route('api.payments.link', $p->link_token))->assertJson(['status' => 'Pending', 'canPay' => true, 'applePay' => ['brand' => 'APPLEPAY', 'countryCode' => 'SA']]);

        $this->travel(StorePayments::LINK_MINUTES + 1)->minutes();
        $this->getJson(route('api.payments.link', $p->link_token))->assertOk()->assertJson(['status' => 'Expired', 'canPay' => false, 'unavailableReasonCode' => 'TOKEN_EXPIRED']);
        $this->postJson(route('api.payments.checkout', $p->link_token))->assertStatus(410)->assertJson(['errorCode' => 'TOKEN_EXPIRED']);
        $this->get(route('store.link', $p->link_token))->assertRedirect(route('store.pay', $order->public_token))->assertSessionHas('error', 'انتهت صلاحية رابط الدفع.');
        $this->assertNull($p->fresh()->checkout_id);
    }

    public function test_a_new_link_ends_the_older_one_and_a_payment_in_progress_blocks_new_links(): void
    {
        $this->place('tabby')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $first = OnlinePayment::where('online_order_id', $order->id)->sole();
        $second = app(StorePayments::class)->createLink($order, 'tamara');
        // جلسة تابي السابقة التي لم يكملها العميل تُلغى لدى المزود وتُغلق (طلب حسن #51)
        $this->getJson(route('api.payments.link', $first->link_token))->assertJson(['canPay' => false]);
        $this->assertSame(['failed', 'abandoned'], [$first->fresh()->status, $first->fresh()->result_message]);
        $this->getJson(route('api.payments.link', $second->link_token))->assertJson(['status' => 'Pending', 'canPay' => true, 'provider' => 'Tamara', 'hyperPayBrands' => null]);

        $second->update(['status' => 'pending']);
        $this->post(route('store.pay.start', $order->public_token), ['method' => 'card', 'brand' => 'mada'])
            ->assertRedirect(route('store.pay', $order->public_token))->assertSessionHas('error', 'دفعة سابقة لهذا الطلب قيد التأكيد. انتظر نتيجتها قبل محاولة أخرى.');
    }

    public function test_bnpl_link_page_continues_to_the_provider(): void
    {
        $this->place('tamara')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $p = app(StorePayments::class)->createLink($order, 'tabby');
        $this->get(route('store.link', $p->link_token))->assertOk()->assertSee('data-bnpl-link', false)->assertSee('المتابعة إلى تابي');
        $res = $this->post(route('store.link.start', $p->link_token))->assertRedirect();
        $this->assertSame($p->fresh()->redirect_url, $res->headers->get('Location'));
        $this->postJson(route('api.payments.checkout', $p->link_token))->assertOk()->assertJson(['checkoutUrl' => $p->fresh()->redirect_url, 'checkoutId' => null, 'provider' => 'Tabby']);
    }

    public function test_checkout_rechecks_the_method_and_the_amount(): void
    {
        $this->place('tabby')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $svc = app(StorePayments::class);

        $p = $svc->createLink($order, 'tamara');
        $this->store->update(['payment_settings' => ['tamara' => ['on' => false]]]);
        $this->getJson(route('api.payments.link', $p->link_token))->assertJson(['canPay' => false, 'unavailableReasonCode' => 'METHOD_DISABLED']);
        $this->postJson(route('api.payments.checkout', $p->link_token))->assertStatus(409)->assertJson(['errorCode' => 'METHOD_DISABLED']);

        $p = $svc->createLink($order, 'tabby');
        $order->update(['total' => 150]);
        $this->postJson(route('api.payments.checkout', $p->link_token))->assertStatus(409)->assertJson(['errorCode' => 'AMOUNT_CHANGED']);
        $this->getJson(route('api.payments.link', $p->link_token))->assertJson(['canPay' => false, 'status' => 'Expired']);
    }

    public function test_unknown_token_is_not_found(): void
    {
        $token = str_repeat('a', 43);
        $this->getJson(route('api.payments.link', $token))->assertNotFound()->assertJson(['errorCode' => 'LINK_NOT_FOUND']);
        $this->postJson(route('api.payments.checkout', $token))->assertNotFound();
        $this->getJson(route('api.payments.verify', $token))->assertNotFound();
        $this->get('/pay/'.$token)->assertNotFound();
    }

    public function test_methods_are_a_tree_and_a_disabled_parent_hides_its_children(): void
    {
        $svc = app(StorePayments::class);
        $tree = $svc->methodTree($this->store);
        $this->assertSame(['bank_card', 'pay_later'], array_column($tree, 'key'));
        $this->assertSame(['mada', 'card', 'applepay'], array_column($tree[0]['children'], 'brand'));
        $this->assertSame(['tabby', 'tamara'], array_column($tree[1]['children'], 'method'));

        $this->store->update(['payment_settings' => ['card' => ['on' => false], 'tabby' => ['on' => false]]]);
        $tree = $svc->methodTree($this->store->fresh());
        $this->assertSame(['pay_later'], array_column($tree, 'key'));
        $this->assertSame(['tamara'], array_column($tree[0]['children'], 'method'));

        $this->place('tamara')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        OnlinePayment::where('online_order_id', $order->id)->update(['status' => 'failed']);
        $this->get(route('store.pay', $order->public_token))->assertOk()->assertSee('data-pay-group="pay_later"', false)->assertDontSee('data-pay-group="bank_card"', false)->assertSee('ادفع لاحقًا');
    }

    public function test_default_entity_serves_visa_and_mastercard_and_the_sweep_settles_a_late_card_payment(): void
    {
        config(['hyperpay.mode' => 'test', 'hyperpay.token' => 'T', 'hyperpay.entities' => ['mada' => 'E-MADA', 'card' => null, 'applepay' => null, 'default' => 'E-DEFAULT']]);
        $this->assertSame(['mada', 'card'], app(StorePayments::class)->cardBrands($this->store));
        $state = '000.200.000';
        Http::fake([
            'eu-test.oppwa.com/v1/checkouts' => Http::response(['id' => 'CHK9', 'result' => ['code' => '000.200.100']]),
            'eu-test.oppwa.com/v1/checkouts/CHK9/payment*' => function () use (&$state) {
                return Http::response(['id' => 'PAY9', 'amount' => '200.00', 'currency' => 'SAR', 'paymentBrand' => 'VISA',
                    'merchantTransactionId' => OnlinePayment::latest('id')->value('merchant_reference'), 'result' => ['code' => $state]]);
            },
        ]);
        $this->place('card', ['brand' => 'card'])->assertCreated();
        $p = OnlinePayment::latest('id')->first();
        $this->assertSame('E-DEFAULT', $p->entity_id);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/checkouts') && $r['entityId'] === 'E-DEFAULT');

        // 3DS لم يُحسم بعد: قيد التأكيد، ولا يُغلق مع الطلب المتروك
        $this->getJson(route('api.payments.verify', $p->link_token))->assertJson(['paymentStatus' => 'Processing', 'requiresReconciliation' => true]);
        $this->travel(StorePayments::EXPIRE_MINUTES + 1)->minutes();
        $this->artisan('store-payments:reconcile')->assertSuccessful();
        $this->assertSame('pending', $p->fresh()->status);
        $this->assertSame('unpaid', $p->order->fresh()->status);

        // المطابقة الدورية تلتقط النجاح المتأخر فيعود الطلب جديدًا
        $state = '000.000.000';
        $this->artisan('store-payments:reconcile')->assertSuccessful();
        $this->assertSame('paid', $p->fresh()->status);
        $this->assertSame('new', $p->order->fresh()->status);
    }
}
