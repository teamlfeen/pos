<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\StoreWalletEntry;
use App\Models\User;
use App\Payments\Tamara;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * تمارا حسب قائمة الفحص الرسمية (TAS-3070): فحص الأهلية قبل الدفع، وحقول الجلسة والخصم والشحن، والاعتماد عند Approved ثم التحصيل،
 * والإلغاء عند اختلاف المبلغ، والاسترداد عبر تمارا ومطابقة استرداد بوابة الشركاء، والإشعارات الموقّعة، والودجت بالمفتاح العام ولغة الموقع.
 */
class TamaraIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const INELIGIBLE = '0504591298';

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'tamara-shop', 'name' => 'متجر تمارا', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
    }

    private function order(string $phone = '0551112233', string $payment = 'tamara', int $qty = 2)
    {
        return $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة أحمد', 'phone' => $phone, 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $payment,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]]]);
    }

    private function platformKeys(array $extra = []): void
    {
        PlatformSetting::put('store_payments', ['tamara' => $extra + ['token' => 'tm_platform', 'notification_key' => 'nk_platform', 'public_key' => 'pk-sandbox-1', 'live' => false]]);
    }

    private static function jwt(array $claims, string $key): string
    {
        $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $h = $b64(json_encode(['typ' => 'JWT', 'alg' => 'HS256']));
        $c = $b64(json_encode($claims));

        return $h.'.'.$c.'.'.$b64(hash_hmac('sha256', $h.'.'.$c, $key, true));
    }

    public function test_an_ineligible_customer_sees_tamara_greyed_out_and_cannot_start_it(): void
    {
        // المحاكي يتبع أرقام التجربة الرسمية: 966504591298 غير مؤهل
        $this->assertFalse(app(StorePayments::class)->bnpl($this->store, 'tamara')->eligible(200, self::INELIGIBLE));
        $this->assertTrue(app(StorePayments::class)->bnpl($this->store, 'tamara')->eligible(200, '0501234567'));
        $this->assertTrue(app(StorePayments::class)->bnpl($this->store, 'tamara')->eligible(200, null));

        $this->order(self::INELIGIBLE, 'on_delivery')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $order->update(['status' => 'pending_payment']);
        $html = $this->get(route('store.pay', $order->public_token))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="tamara"[^>]*disabled/', $html);
        $this->assertStringContainsString('تمارا غير متاحة لهذا الرقم الآن. اختر طريقة دفع أخرى.', $html);
        $this->assertDoesNotMatchRegularExpression('/value="tabby"[^>]*disabled/', $html);

        $this->post(route('store.pay.start', $order->public_token), ['method' => 'tamara'])->assertRedirect()->assertSessionHas('error', 'تمارا غير متاحة لهذا الرقم الآن. اختر طريقة دفع أخرى.');
        $this->assertNull(OnlinePayment::where('online_order_id', $order->id)->whereNotNull('gateway_id')->first());

        // إتمام الطلب: الحساب يُرجع الطريقة المعطّلة بسببها مع جوال العميل
        $q = $this->postJson(route('store.quote', $this->store->slug), ['items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'phone' => self::INELIGIBLE])->assertOk();
        $this->assertSame('تمارا غير متاحة لهذا الرقم الآن. اختر طريقة دفع أخرى.', $q->json('bnpl_off.tamara'));
        $this->assertSame([], (array) $this->postJson(route('store.quote', $this->store->slug), ['items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'phone' => '0501234567'])->json('bnpl_off'));
    }

    public function test_eligibility_check_follows_the_official_contract_and_shows_tamara_when_it_fails(): void
    {
        $this->platformKeys();
        Http::fake(['api.tamara.co/pre-checkout/v1/eligibility' => Http::sequence()->push(['is_eligible' => false])->push([], 500)]);
        $tm = app(StorePayments::class)->bnpl($this->store, 'tamara');
        $this->assertFalse($tm->eligible(250, '0551112233'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/pre-checkout/v1/eligibility') && $r['order'] == ['amount' => 250, 'currency' => 'SAR']
            && $r['customer'] === ['phone_number' => '966551112233'] && $r->hasHeader('Authorization', 'Bearer tm_platform'));
        $this->assertFalse($tm->eligible(250, '0551112233')); // من الذاكرة المؤقتة
        $this->assertTrue($tm->eligible(260, '0551112233'));  // تعذّر الرد: تظهر تمارا
    }

    public function test_the_session_carries_item_discounts_shipping_and_the_risk_profile(): void
    {
        $this->platformKeys();
        Http::fake(['api.tamara.co/checkout' => Http::response(['order_id' => 'tm-1', 'checkout_url' => 'https://checkout-sandbox.tamara.co/x'])]);
        $p = new OnlinePayment(['amount' => 195, 'currency' => 'SAR', 'merchant_reference' => 'SBS-REF-1']);
        (new Tamara(StorePayments::platform()['tamara']))->start($p, [
            'name' => 'سارة أحمد علي', 'phone' => '0551112233', 'email' => null, 'city' => 'الرياض', 'address' => 'حي النخيل', 'number' => 'ON-77',
            'items' => [['name' => 'قميص', 'sku' => 'SH-1', 'quantity' => 2.0, 'price' => 90, 'total' => 180, 'discount' => 20, 'promotion' => 'عرض الجمعة'], ['name' => 'جبن', 'sku' => 'CH', 'quantity' => 0.5, 'price' => 0, 'total' => 0]],
            'shipping' => 15, 'mobile' => false, 'delivery_method' => 'Home Delivery', 'store_code' => 'tamara-shop',
            'risk' => ['since' => '2026-01-10', 'orders' => 3, 'first_paid' => '2026-02-01 10:00:00', 'last_paid' => '2026-11-30 10:00:00', 'orders_24h' => 1],
            'success' => 'https://s', 'failure' => 'https://f', 'cancel' => 'https://c', 'notify' => 'https://n',
        ]);
        Http::assertSent(function (HttpRequest $r) {
            $i = $r['items'][0];

            return $r['total_amount'] == ['amount' => 195, 'currency' => 'SAR'] && $r['shipping_amount']['amount'] == 15 && $r['order_number'] === 'ON-77'
                && $i['quantity'] === 2 && $i['unit_price']['amount'] == 100 && $i['discount_amount']['amount'] == 20 && $i['total_amount']['amount'] == 180
                && $r['items'][1]['quantity'] === 1 // الكمية الكسرية سطر واحد
                && $r['discount'] == ['name' => 'عرض الجمعة', 'amount' => ['amount' => 20, 'currency' => 'SAR']]
                && $r['consumer']['last_name'] === 'أحمد علي' && $r['consumer']['phone_number'] === '966551112233' && $r['platform'] === 'LFEEN Store' && $r['is_mobile'] === false
                && $r['risk_assessment']['account_creation_date'] === '10-01-2026' && $r['risk_assessment']['total_order_count'] === 3
                && $r['risk_assessment']['date_first_paid'] === '01-02-2026' && $r['risk_assessment']['date_last_paid'] === '30-11-2026' && $r['risk_assessment']['order_count_last_24h'] === 1
                && $r['additional_data'] === ['delivery_method' => 'Home Delivery', 'store_code' => 'tamara-shop'] && ! isset($r['merchant_url']['notification']);
        });
    }

    public function test_approved_is_authorised_then_captured_and_the_order_reaches_the_merchant(): void
    {
        $res = $this->order()->assertCreated();
        $p = OnlinePayment::where('online_order_id', OnlineOrder::latest('id')->value('id'))->sole();
        $this->assertStringContainsString('/o/sim/sim-tamara-', $res->json('url'));
        \App\Payments\BnplSimulator::decide($p->gateway_id, true); // العميل دفع الدفعة الأولى → approved
        $this->postJson(route('payments.bnpl.notify', 'tamara'), ['order_id' => $p->gateway_id, 'event_type' => 'order_approved'])->assertOk();
        $p->refresh();
        $this->assertSame('paid', $p->status);
        $this->assertSame('fully_captured', \App\Payments\BnplSimulator::find($p->gateway_id)['status']);
        $this->assertSame('new', $p->order->fresh()->status);
    }

    /** طلب حسن #51 و#52: تراجع العميل في تمارا لا يجعل الدفعة «قيد التأكيد»، والمحاولة التالية تفتح صفحة الدفع */
    public function test_a_customer_who_backs_out_of_tamara_can_pay_again(): void
    {
        $this->order()->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $payments = app(\App\Services\StorePayments::class);

        // المتابعة أو صفحة الرجوع تسأل تمارا والطلب عندها new: تبقى الدفعة مفتوحة
        $this->assertSame('initiated', $payments->verify($p)->status);

        // دفعة علقت «قيد التأكيد» قبل الإصلاح: المحاولة الجديدة تغلقها وتبدأ جلسة جديدة بدل الرفض
        $p->update(['status' => 'pending']);
        $new = $payments->createLink($order->fresh(), 'tamara');
        $this->assertSame(['failed', 'abandoned'], [$p->fresh()->status, $p->fresh()->result_message]);
        $this->assertSame('initiated', $new->status);
        $this->assertNotSame($p->id, $new->id);

        // ما دفعه العميل فعلًا لا يُلغى: يُعتمد ويُرفض بدء دفعة أخرى
        $paid = $payments->checkout($new, '127.0.0.1');
        $new->refresh();
        \App\Payments\BnplSimulator::decide($new->gateway_id, true);
        try {
            $payments->createLink($order->fresh(), 'tamara');
            $this->fail('expected a validation error');
        } catch (\Illuminate\Validation\ValidationException) {
        }
        $this->assertSame('paid', $new->fresh()->status);
    }

    public function test_an_authorised_order_with_a_different_amount_is_cancelled_at_tamara(): void
    {
        $this->platformKeys();
        $ref = null;
        Http::fake([
            'api.tamara.co/pre-checkout/*' => Http::response(['is_eligible' => true]),
            'api.tamara.co/checkout' => function (HttpRequest $r) use (&$ref) {
                $ref = $r['order_reference_id'];

                return Http::response(['order_id' => 'tm-x', 'checkout_url' => 'https://checkout-sandbox.tamara.co/x']);
            },
            'api.tamara.co/orders/tm-x' => function () use (&$ref) {
                return Http::response(['order_id' => 'tm-x', 'order_reference_id' => $ref, 'status' => 'authorised', 'total_amount' => ['amount' => 1, 'currency' => 'SAR']]);
            },
            'api.tamara.co/orders/tm-x/cancel' => Http::response(['order_id' => 'tm-x', 'status' => 'canceled']),
        ]);
        $this->order()->assertCreated();
        $p = OnlinePayment::where('online_order_id', OnlineOrder::latest('id')->value('id'))->sole();
        $this->postJson(route('payments.bnpl.notify', 'tamara').'?tamaraToken='.self::jwt(['exp' => time() + 600], 'nk_platform'), ['order_id' => 'tm-x', 'event_type' => 'order_authorised'])->assertOk();
        $this->assertSame('failed', $p->fresh()->status);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/orders/tm-x/cancel') && $r['total_amount']['amount'] == 1);
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/payments/capture'));
    }

    public function test_platform_webhooks_must_carry_a_token_signed_with_the_platform_notification_key(): void
    {
        $this->platformKeys();
        $url = route('payments.bnpl.notify', 'tamara');
        $this->postJson($url, ['order_id' => 'none', 'event_type' => 'order_approved'])->assertStatus(401);
        $this->postJson($url.'?tamaraToken='.self::jwt(['exp' => time() + 600], 'wrong'), ['order_id' => 'none'])->assertStatus(401);
        $this->postJson($url.'?tamaraToken='.self::jwt(['exp' => time() + 600], 'nk_platform'), ['order_id' => 'none'])->assertOk();
        $this->postJson($url, ['order_id' => 'none'], ['Authorization' => 'Bearer '.self::jwt(['exp' => time() + 600], 'nk_platform')])->assertOk();
    }

    public function test_refunds_go_through_tamara_and_a_partner_portal_refund_is_booked_once(): void
    {
        $this->order()->assertCreated();
        $p = OnlinePayment::where('online_order_id', OnlineOrder::latest('id')->value('id'))->sole();
        \App\Payments\BnplSimulator::decide($p->gateway_id, true);
        $this->postJson(route('payments.bnpl.notify', 'tamara'), ['order_id' => $p->gateway_id, 'event_type' => 'order_approved'])->assertOk();
        $this->assertSame('paid', $p->fresh()->status);

        // استرداد جزئي من المتجر: عبر تمارا (simplified-refund) ويُسجَّل مرة، وإشعار order_refunded بعده لا يكرره
        $order = $p->order->fresh();
        $this->assertTrue(app(StorePayments::class)->refundPart($order, 50, 'إرجاع صنف'));
        $this->postJson(route('payments.bnpl.notify', 'tamara'), ['order_id' => $p->gateway_id, 'event_type' => 'order_refunded'])->assertOk();
        $this->assertEquals(50, (float) $p->fresh()->refunded_amount);
        $this->assertSame(1, StoreWalletEntry::where('online_payment_id', $p->id)->where('kind', 'refund')->count());

        // استرداد من بوابة شركاء تمارا (30): يصل بالإشعار فيُسجَّل فرقه
        $sim = \App\Payments\BnplSimulator::find($p->gateway_id);
        \Illuminate\Support\Facades\Cache::put('bnplsim:'.$p->gateway_id, ['refunded' => 80.0] + $sim, now()->addDay());
        $this->postJson(route('payments.bnpl.notify', 'tamara'), ['order_id' => $p->gateway_id, 'event_type' => 'order_refunded'])->assertOk();
        $this->postJson(route('payments.bnpl.notify', 'tamara'), ['order_id' => $p->gateway_id, 'event_type' => 'order_refunded'])->assertOk();
        $this->assertEquals(80, (float) $p->fresh()->refunded_amount);
        $this->assertEquals(-30.0, (float) StoreWalletEntry::where('online_payment_id', $p->id)->where('kind', 'refund')->latest('id')->value('amount'));
    }

    public function test_the_refund_uses_the_simplified_refund_endpoint_with_a_merchant_refund_id(): void
    {
        $this->platformKeys();
        Http::fake(['api.tamara.co/payments/simplified-refund/tm-r' => Http::response(['status' => 'partially_refunded'])]);
        $p = new OnlinePayment(['amount' => 100, 'currency' => 'SAR', 'merchant_reference' => 'SBS-R', 'gateway_id' => 'tm-r']);
        $this->assertTrue((new Tamara(StorePayments::platform()['tamara']))->refund($p, 40, 'إرجاع'));
        Http::assertSent(fn (HttpRequest $r) => $r['total_amount'] == ['amount' => 40, 'currency' => 'SAR'] && $r['comment'] === 'إرجاع' && str_starts_with($r['merchant_refund_id'], 'SBS-R-R'));
    }

    public function test_the_widget_uses_the_public_key_of_the_account_and_the_site_language(): void
    {
        $this->platformKeys();
        Http::fake(['api.tamara.co/*' => Http::response(['is_eligible' => true])]);
        $url = route('store.product', [$this->store->slug, $this->product->public_id]);
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('<tamara-widget type="tamara-summary" inline-type="2" amount="100.00">', $html);
        // المتاجر على الإنتاج فقط: سكربت الإنتاج حتى لو حُفظت البيئة تجربةً
        $this->assertStringContainsString('https://cdn.tamara.co/widget-v2/tamara-widget.js', $html);
        $this->assertStringNotContainsString('cdn-sandbox.tamara.co', $html);
        $this->assertStringContainsString('publicKey: "pk-sandbox-1"', $html);
        $this->assertStringContainsString('lang: "ar"', $html);
        $this->followingRedirects()->get($url.'?lang=en')->assertOk()->assertSee('lang: "en"', false);

        // بلا مفتاح عام: لا ودجت
        $this->platformKeys(['public_key' => null]);
        $this->get($url)->assertOk()->assertDontSee('<tamara-widget', false)->assertDontSee('tamara-widget.js', false);
    }
}
