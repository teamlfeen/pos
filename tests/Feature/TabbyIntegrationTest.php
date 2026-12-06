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
use App\Payments\BnplSimulator;
use App\Payments\Tabby;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * تابي حسب قائمة الفحص الرسمية (TAS-3071): فحص ما قبل الدفع برسائل الرفض الرسمية، وسجل المشتري وطلباته السابقة في الجلسة،
 * والتحصيل الكامل بعد مطابقة المبلغ (والمخالف يُغلق بلا تحصيل)، ورسائل الإلغاء والرفض، والاسترداد ومطابقة استرداد لوحة تابي،
 * وتسجيل رابط إشعارات المنصة، والودجت بالمفتاح العام ولغة الموقع.
 */
class TabbyIntegrationTest extends TestCase
{
    use RefreshDatabase;

    /** رقم تابي الرسمي للرفض في بيئة التجربة */
    private const REJECTED = '0500000002';

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'tabby-shop', 'name' => 'متجر تابي', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
    }

    private function order(string $phone = '0551112233', string $payment = 'tabby', int $qty = 2)
    {
        return $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة أحمد', 'phone' => $phone, 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $payment,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]]]);
    }

    private function platformKeys(array $extra = []): void
    {
        PlatformSetting::put('store_payments', ['tabby' => $extra + ['secret_key' => 'sk_test_p', 'merchant_code' => 'LFEEN', 'public_key' => 'pk_test_p', 'live' => false]]);
    }

    private function paid(): OnlinePayment
    {
        $this->order()->assertCreated();
        $p = OnlinePayment::where('online_order_id', OnlineOrder::latest('id')->value('id'))->sole();
        BnplSimulator::decide($p->gateway_id, true);
        $this->postJson(route('payments.bnpl.notify', 'tabby'), ['id' => $p->gateway_id, 'status' => 'authorized'])->assertOk();

        return $p->fresh();
    }

    public function test_a_rejected_customer_sees_tabby_greyed_out_with_the_official_message_and_cannot_start_it(): void
    {
        $msg = Tabby::REJECTIONS['not_available'];
        $this->assertSame($msg, app(StorePayments::class)->bnpl($this->store, 'tabby')->rejection(200, self::REJECTED));
        $this->assertNull(app(StorePayments::class)->bnpl($this->store, 'tabby')->rejection(200, '0500000001'));
        $this->assertNull(app(StorePayments::class)->bnpl($this->store, 'tabby')->rejection(200, null));

        $this->order(self::REJECTED, 'on_delivery')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $order->update(['status' => 'pending_payment']);
        $html = $this->get(route('store.pay', $order->public_token))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="tabby"[^>]*disabled/', $html);
        $this->assertStringContainsString($msg, $html);
        $this->post(route('store.pay.start', $order->public_token), ['method' => 'tabby'])->assertRedirect()->assertSessionHas('error', $msg);
        $this->assertNull(OnlinePayment::where('online_order_id', $order->id)->whereNotNull('gateway_id')->first());

        // إتمام الطلب: الحساب يُرجع سبب الرفض، ومبلغ فوق الحد له رسالته
        $q = fn (string $phone, int $qty) => $this->postJson(route('store.quote', $this->store->slug), ['items' => [['product_id' => $this->product->id, 'quantity' => $qty]], 'phone' => $phone])->assertOk();
        $this->assertSame($msg, $q(self::REJECTED, 1)->json('bnpl_off.tabby'));
        $this->assertSame(Tabby::REJECTIONS['order_amount_too_high'], $q('0500000001', 60)->json('bnpl_off.tabby'));
        $this->assertNull($q('0500000001', 1)->json('bnpl_off.tabby'));
    }

    public function test_pre_scoring_sends_the_buyer_and_shows_tabby_when_the_check_fails(): void
    {
        $this->platformKeys();
        Http::fake(['api.tabby.sa/api/v2/checkout' => Http::sequence()
            ->push(['status' => 'rejected', 'configuration' => ['products' => ['installments' => ['rejection_reason' => 'order_amount_too_low']]]])
            ->push([], 500)]);
        $tb = app(StorePayments::class)->bnpl($this->store, 'tabby');
        $this->assertSame(Tabby::REJECTIONS['order_amount_too_low'], $tb->rejection(5, '0551112233'));
        Http::assertSent(fn (HttpRequest $r) => $r['payment']['amount'] === '5.00' && $r['payment']['currency'] === 'SAR' && $r['payment']['buyer'] === ['phone' => '966551112233']
            && $r['merchant_code'] === 'LFEEN' && $r['lang'] === 'ar' && $r->hasHeader('Authorization', 'Bearer sk_test_p'));
        $this->assertSame(Tabby::REJECTIONS['order_amount_too_low'], $tb->rejection(5, '0551112233')); // من الذاكرة المؤقتة
        $this->assertNull($tb->rejection(6, '0551112233')); // تعذّر الرد: تظهر تابي
    }

    public function test_the_session_carries_buyer_history_order_history_and_meta(): void
    {
        // طلب سابق مكتمل لنفس الجوال يدخل سجل المشتري
        $this->order('0551112233', 'on_delivery')->assertCreated();
        OnlineOrder::latest('id')->first()->update(['status' => 'completed']);
        $this->platformKeys();
        Http::fake(['api.tabby.sa/api/v2/checkout' => Http::response(['status' => 'created', 'payment' => ['id' => 'pay-h'], 'configuration' => ['available_products' => ['installments' => [['web_url' => 'https://checkout.tabby.ai/h']]]]])]);
        $this->order()->assertCreated();
        $number = OnlineOrder::latest('id')->value('number');
        Http::assertSent(function (HttpRequest $r) use ($number) {
            $pay = $r['payment'] ?? [];
            if (! isset($pay['order']['reference_id'])) {
                return false; // فحص ما قبل الدفع
            }

            return $pay['buyer_history']['loyalty_level'] === 0 && isset($pay['buyer_history']['registered_since'])
                && count($pay['order_history']) === 1 && $pay['order_history'][0]['status'] === 'complete' && $pay['order_history'][0]['amount'] === '200.00' && $pay['order_history'][0]['payment_method'] === 'cod'
                && $pay['meta'] === ['order_id' => $number, 'customer' => '966551112233']
                && $pay['order']['items'][0]['unit_price'] === '100.00' && $pay['order']['items'][0]['category'] === 'general' && $pay['order']['shipping_amount'] === '0.00';
        });
    }

    public function test_authorized_is_captured_in_full_with_a_reference_and_the_order_reaches_the_merchant(): void
    {
        $p = $this->paid();
        $this->assertSame('paid', $p->status);
        $sim = BnplSimulator::find($p->gateway_id);
        $this->assertSame('CLOSED', $sim['status']);
        $this->assertSame([$p->merchant_reference.'-C'], array_keys($sim['captures']));
        $this->assertSame('new', $p->order->fresh()->status);

        // إشعار مكرر بعد الحسم لا يحصّل مرة أخرى
        $this->postJson(route('payments.bnpl.notify', 'tabby'), ['id' => $p->gateway_id, 'status' => 'closed', 'captures' => [['amount' => '200.00']]])->assertOk();
        $this->assertCount(1, BnplSimulator::find($p->gateway_id)['captures']);
    }

    public function test_an_authorized_payment_with_a_different_amount_is_closed_without_capture(): void
    {
        $this->order()->assertCreated();
        $p = OnlinePayment::where('online_order_id', OnlineOrder::latest('id')->value('id'))->sole();
        BnplSimulator::decide($p->gateway_id, true);
        \Illuminate\Support\Facades\Cache::put('bnplsim:'.$p->gateway_id, ['amount' => '150.00'] + BnplSimulator::find($p->gateway_id), now()->addDay());
        $this->postJson(route('payments.bnpl.notify', 'tabby'), ['id' => $p->gateway_id, 'status' => 'authorized'])->assertOk();
        $this->assertSame('failed', $p->fresh()->status);
        $sim = BnplSimulator::find($p->gateway_id);
        $this->assertSame('CLOSED', $sim['status']);
        $this->assertSame([], $sim['captures']);
        $this->assertSame('pending_payment', $p->order->fresh()->status);
    }

    public function test_closed_without_any_capture_is_not_paid(): void
    {
        $this->platformKeys();
        $p = new OnlinePayment(['amount' => 100, 'currency' => 'SAR', 'merchant_reference' => 'SBS-X', 'gateway_id' => 'pay-x']);
        Http::fake(['api.tabby.sa/api/v2/payments/pay-x' => Http::response(['id' => 'pay-x', 'status' => 'CLOSED', 'amount' => '100.00', 'order' => ['reference_id' => 'SBS-X'], 'captures' => []])]);
        $this->assertSame('failed', (new Tabby(StorePayments::platform()['tabby']))->confirm($p)['status']);
    }

    public function test_cancel_and_rejection_returns_show_the_official_tabby_messages(): void
    {
        $this->order()->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->get(route('store.pay.back', [$order->public_token, $p->public_id, 'cancel']).'?payment_id='.$p->gateway_id)
            ->assertRedirect(route('store.checkout', $order->store->slug).'?resume='.$order->public_token)->assertSessionHas('pay_error', Tabby::CANCELLED);

        $this->post(route('store.pay.start', $order->public_token), ['method' => 'tabby'])->assertRedirect();
        $p2 = OnlinePayment::where('online_order_id', $order->id)->latest('id')->first();
        BnplSimulator::decide($p2->gateway_id, false);
        $this->get(route('store.pay.back', [$order->public_token, $p2->public_id, 'failure']).'?payment_id='.$p2->gateway_id)
            ->assertRedirect(route('store.checkout', $order->store->slug).'?resume='.$order->public_token)->assertSessionHas('pay_error', Tabby::REJECTIONS['not_available']);
    }

    public function test_refunds_go_through_tabby_with_a_reference_and_a_dashboard_refund_is_booked_once(): void
    {
        $p = $this->paid();
        $this->assertTrue(app(StorePayments::class)->refundPart($p->order->fresh(), 50, 'إرجاع صنف'));
        $this->assertEquals(50, (float) $p->fresh()->refunded_amount);
        $this->assertStringStartsWith($p->merchant_reference.'-R', array_keys(BnplSimulator::find($p->gateway_id)['refunds'])[0]);

        // إشعار الاسترداد نفسه لا يكرره، واسترداد من لوحة تابي (30) يُسجَّل فرقه مرة واحدة
        $hook = fn () => $this->postJson(route('payments.bnpl.notify', 'tabby'), ['id' => $p->gateway_id, 'status' => 'closed', 'refunds' => [['amount' => '50.00']]])->assertOk();
        $hook();
        $sim = BnplSimulator::find($p->gateway_id);
        $sim['refunds']['dash'] = ['amount' => '30.00'];
        \Illuminate\Support\Facades\Cache::put('bnplsim:'.$p->gateway_id, $sim, now()->addDay());
        $hook();
        $hook();
        $this->assertEquals(80, (float) $p->fresh()->refunded_amount);
        $this->assertSame(2, StoreWalletEntry::where('online_payment_id', $p->id)->where('kind', 'refund')->count());
    }

    public function test_a_refund_reference_comes_from_the_order_so_a_retry_is_not_refunded_twice(): void
    {
        $p = $this->paid();
        $first = Tabby::refundReference($p, 50);
        $this->assertSame($p->merchant_reference.'-R0-5000', $first);
        $this->assertSame($first, Tabby::refundReference($p->fresh(), 50)); // إعادة المحاولة بالرقم نفسه
        $this->assertTrue(app(StorePayments::class)->refundPart($p->order->fresh(), 50, 'إرجاع صنف'));
        $this->assertTrue(app(StorePayments::class)->refundPart($p->order->fresh(), 50, 'إرجاع صنف آخر'));
        $this->assertSame([$first, $p->merchant_reference.'-R5000-5000'], array_keys(BnplSimulator::find($p->gateway_id)['refunds']));
        $this->assertEquals(100, (float) $p->fresh()->refunded_amount);
    }

    public function test_a_rejection_at_session_creation_shows_the_tabby_message_and_is_not_reported_as_an_error(): void
    {
        $this->platformKeys();
        Exceptions::fake();
        Http::fake(['api.tabby.sa/api/v2/checkout' => Http::sequence()
            ->push(['status' => 'created', 'configuration' => ['products' => ['installments' => ['rejection_reason' => null]]]]) // فحص ما قبل الدفع
            ->push(['status' => 'rejected', 'configuration' => ['available_products' => [], 'products' => ['installments' => ['rejection_reason' => 'order_amount_too_high']]]])]);
        $res = $this->order()->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->assertSame(route('store.pay', $order->public_token), $res->json('url'));
        $this->assertSame(Tabby::REJECTIONS['order_amount_too_high'], session('error'));
        $this->assertSame('REJECTED', OnlinePayment::where('online_order_id', $order->id)->sole()->result_code);
        Exceptions::assertNothingReported();
    }

    public function test_tabby_uses_the_standard_name_the_ksa_domain_and_a_cart_snippet(): void
    {
        $this->platformKeys();
        Http::fake(['api.tabby.sa/*' => Http::response(['status' => 'created'])]);
        $this->assertStringStartsWith('https://api.tabby.sa/', Tabby::URL);
        $this->assertStringStartsWith('https://checkout.tabby.sa/', Tabby::PROMO_JS);
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('ادفع لاحقًا مع تابي');
        $this->followingRedirects()->get(route('store.checkout', $this->store->slug).'?lang=en')->assertOk()->assertSee('Pay later with Tabby');
        $html = $this->get(route('store.cart', $this->store->slug))->assertOk()->getContent();
        $this->assertStringContainsString('data-tabby="cart"', $html);
        $this->assertStringContainsString("source: el.dataset.tabby === 'cart' ? 'cart' : 'product'", $html);
        // TabbyCard يأخذ المفتاح العام ورمز التاجر كذلك (مشتركان في الإعداد)
        $this->assertMatchesRegularExpression('/const o = \{[^}]*publicKey: "pk_test_p", merchantCode: "LFEEN"\}/', $html);
    }

    public function test_platform_check_registers_the_platform_webhook(): void
    {
        $this->platformKeys();
        Http::fake(['api.tabby.sa/api/v1/webhooks' => Http::sequence()->push([])->push(['id' => 'hook-1', 'url' => route('payments.bnpl.notify', 'tabby')])]);
        $this->actingAs(\App\Models\PlatformAdmin::query()->firstOrFail(), 'platform')->post(route('admin.store-payments.bnpl.check', 'tabby'))->assertRedirect()->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r['url'] === route('payments.bnpl.notify', 'tabby') && $r['is_test'] === false && ! isset($r['header']) && $r->hasHeader('X-Merchant-Code', 'LFEEN'));
        $this->assertSame('hook-1', PlatformSetting::get('store_payments')['tabby']['webhook_id']);
    }

    public function test_the_widgets_use_the_public_key_merchant_code_and_the_site_language(): void
    {
        $this->platformKeys();
        Http::fake(['api.tabby.sa/*' => Http::response(['status' => 'created'])]);
        $url = route('store.product', [$this->store->slug, $this->product->public_id]);
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('data-tabby="promo" data-price="100.00"', $html);
        $this->assertStringContainsString(Tabby::PROMO_JS, $html);
        $this->assertStringContainsString('publicKey: "pk_test_p", merchantCode: "LFEEN"', $html);
        $this->assertStringContainsString('lang: "ar"', $html);
        $this->followingRedirects()->get($url.'?lang=en')->assertOk()->assertSee('lang: "en"', false);
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('data-tabby="card"', false)->assertSee(Tabby::CARD_JS, false);

        // بلا مفتاح عام: لا ودجت
        $this->platformKeys(['public_key' => null]);
        $this->get($url)->assertOk()->assertDontSee('data-tabby=', false)->assertDontSee('tabby-promo.js', false);
    }

    public function test_the_platform_panel_saves_the_tabby_public_key(): void
    {
        $this->actingAs(\App\Models\PlatformAdmin::query()->firstOrFail(), 'platform')->put(route('admin.store-payments.update'), ['card_fee_percent' => 2.5, 'card_fee_fixed' => 1, 'bnpl_fee_percent' => 7, 'hold_days' => 7, 'payout_weekday' => 0,
            'tabby' => ['secret_key' => 'sk_x', 'merchant_code' => 'LF', 'public_key' => 'pk_x']])->assertRedirect();
        $this->assertSame('pk_x', StorePayments::platform()['tabby']['public_key']);
    }
}
