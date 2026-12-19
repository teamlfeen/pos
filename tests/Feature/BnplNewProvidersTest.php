<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\User;
use App\Payments\Bnpl;
use App\Payments\BnplSimulator;
use App\Payments\Mispay;
use App\Payments\Neo;
use App\Services\PosPayLinks;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * MISpay وNEO (TAS-3613) بالسلوك نفسه الذي لتابي وتمارا: موقوفان حتى تشغّلهما المنصة، ثم زر مستقل في إتمام الطلب،
 * والدفع والاسترداد على المحاكي، وعقد الواجهة الرسمية لكل منهما (رمز MISpay المشفّر، وتحصيل NEO بعد الاعتماد)، والإشعارات.
 */
class BnplNewProvidersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'bnpl-shop', 'name' => 'متجر التقسيط', 'is_active' => true, 'pickup' => true, 'addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
    }

    private function switchOn(string ...$providers): void
    {
        PlatformSetting::put('store_payments', array_fill_keys($providers, ['on' => true]) + PlatformSetting::get('store_payments'));
    }

    private function order(string $payment)
    {
        return $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $payment,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]]]);
    }

    private function payment(): OnlinePayment
    {
        return OnlinePayment::where('online_order_id', OnlineOrder::latest('id')->value('id'))->sole();
    }

    /** العميل يوافق في صفحة المزود (المحاكي) ويعود إلى رابط المتجر */
    private function approveAndReturn(string $simId): void
    {
        $url = BnplSimulator::decide($simId, true);
        $this->get($url)->assertRedirect();
    }

    public function test_new_providers_stay_off_until_the_platform_switches_them_on(): void
    {
        $pay = app(StorePayments::class);
        $this->assertSame([], array_values(array_intersect(['mispay', 'neo'], $pay->methods($this->store))));
        $this->assertFalse(StorePayments::listed($this->store, 'mispay'));
        $this->order('mispay')->assertStatus(422);
        $html = $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-pay-row="mispay"', $html);
        $this->assertStringNotContainsString('data-pay-row="neo"', $html);

        $this->switchOn('mispay', 'neo');
        $this->assertContains('mispay', $pay->methods($this->store));
        $this->assertContains('neo', $pay->methods($this->store));
        $html = $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->getContent();
        $this->assertStringContainsString('data-pay-row="mispay"', $html);
        $this->assertStringContainsString('data-pay-row="neo"', $html);
        // زر مستقل لكل مزود في إتمام الطلب بشعاره، بلا عدد دفعات لم يعلنه المزود
        $checkout = $this->get(route('store.checkout', $this->store->slug))->assertOk()->getContent();
        $this->assertStringContainsString('data-pay="mispay"', $checkout);
        $this->assertStringContainsString('data-pay="neo"', $checkout);
        $this->assertStringContainsString('ادفع لاحقًا مع MISpay', $checkout);
        $this->assertStringContainsString('images/pay/mispay.png', $checkout);
        $this->assertStringContainsString('data-pay-icon="neo"', $checkout);
        $this->followingRedirects()->get(route('store.checkout', $this->store->slug).'?lang=en')->assertOk()->assertSee('Pay later with NEO');
        // رابط الدفع من نقطة البيع: طريقة عادية تصل صفحة الرابط، لا رسالة من المزود
        $this->assertContains('mispay', PosPayLinks::METHODS);
        $this->assertNotContains('mispay', PosPayLinks::DIRECT);
        $this->assertContains('neo', array_column(app(PosPayLinks::class)->available($this->store), 'key'));
        // المنيو الإلكتروني: خيار مستقل لكل مزود جاهز
        $this->assertSame(['mispay'], app(\App\Services\MenuPayments::class)->ready($this->store)['mispay'] ?? null);
        $this->assertContains('neo', \App\Services\MenuPayments::ONLINE);

        // الإيقاف من المنصة يحجبه عن المتاجر بحسابها، ويبقى استرداد السابق
        PlatformSetting::put('store_payments', ['mispay' => ['on' => false]] + PlatformSetting::get('store_payments'));
        $this->assertNotContains('mispay', $pay->methods($this->store));
    }

    public function test_mispay_pays_on_the_simulator_and_refunds_through_mispay(): void
    {
        $this->switchOn('mispay');
        $res = $this->order('mispay')->assertCreated();
        $this->assertStringContainsString('/o/sim/sim-mispay-', $res->json('url'));
        $p = $this->payment();
        $this->assertSame('mispay', $p->provider);
        $this->get(route('store.pay.simulate', $p->gateway_id))->assertOk()->assertSee('MISpay');
        $this->approveAndReturn($p->gateway_id);
        $p->refresh();
        $this->assertSame('paid', $p->status);
        $this->assertSame('new', $p->order->fresh()->status);

        // استرداد جزئي عبر MISpay برقم الشراء (checkoutId)، ثم الباقي، ولا يتجاوز المبلغ
        $this->assertTrue(app(StorePayments::class)->refundPart($p->order->fresh(), 50, 'إرجاع صنف'));
        $this->assertEquals(50, (float) $p->fresh()->refunded_amount);
        $this->assertEquals(50, BnplSimulator::find($p->gateway_id)['refunded']);
        $this->assertTrue(app(StorePayments::class)->refundPart($p->order->fresh(), 150, 'إرجاع الباقي'));
        $this->assertEquals(200, (float) $p->fresh()->refunded_amount);
    }

    public function test_a_cancelled_mispay_checkout_fails_and_returns_the_customer_to_checkout(): void
    {
        $this->switchOn('mispay');
        $this->order('mispay')->assertCreated();
        $p = $this->payment();
        $this->get(BnplSimulator::decide($p->gateway_id, false))->assertRedirect();
        $this->assertSame('failed', $p->fresh()->status);
    }

    public function test_neo_is_captured_after_approval_and_refunds_through_neo(): void
    {
        $this->switchOn('neo');
        $res = $this->order('neo')->assertCreated();
        $this->assertStringContainsString('/o/sim/sim-neo-', $res->json('url'));
        $p = $this->payment();
        $this->assertSame($p->merchant_reference, $p->gateway_id); // الطلب لدى NEO بمرجعنا
        // قبل الاعتماد لا يوجد الطلب لدى NEO: تبقى الدفعة مفتوحة
        app(StorePayments::class)->verify($p);
        $this->assertNotSame('paid', $p->fresh()->status);

        $sim = \Illuminate\Support\Facades\Cache::get('bnplsim:neo-ref:'.$p->merchant_reference);
        $this->approveAndReturn($sim);
        $this->assertSame('paid', $p->fresh()->status);
        $this->assertSame('COMPLETED', BnplSimulator::find($sim)['status']); // حُصِّل فورًا بعد الاعتماد

        $this->assertTrue(app(StorePayments::class)->refundPart($p->order->fresh(), 80, 'إرجاع'));
        $this->assertEquals(80, (float) $p->fresh()->refunded_amount);
        $this->assertEquals(80, BnplSimulator::find($sim)['refunded']);
    }

    public function test_a_pos_link_paid_with_mispay_is_refunded_through_mispay_on_return(): void
    {
        $this->switchOn('mispay');
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => [['method' => 'link', 'amount' => 100000]], 'pay_link' => ['methods' => ['mispay'], 'phone' => '0559998877'],
        ])->assertCreated();
        $req = \App\Models\PayRequest::sole();
        $to = $this->post(route('store.lfeen.start', $req->token), ['method' => 'mispay'])->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/o/sim/sim-mispay-', $to);
        $p = OnlinePayment::sole();
        $this->get(BnplSimulator::decide($p->gateway_id, true))->assertRedirect();
        $this->assertSame('paid', $p->fresh()->status);
        $invoice = \App\Models\Invoice::findOrFail($req->fresh()->invoice_id);

        $this->actingAs($this->owner)->postJson(route('pos.returns.store'), [
            'cash_register_id' => $register->id, 'invoice_id' => $invoice->id,
            'items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'bnpl'],
        ])->assertCreated();
        $this->assertEquals(100, (float) $p->fresh()->refunded_amount);
        $this->assertEquals(100, BnplSimulator::find($p->gateway_id)['refunded']);
    }

    public function test_mispay_follows_the_official_contract_with_an_encrypted_token(): void
    {
        $secret = 'app-secret-1';
        $this->assertSame('{"a":1}', Mispay::decrypt(Mispay::encrypt('{"a":1}', $secret), $secret));
        $this->assertNull(Mispay::decrypt(Mispay::encrypt('{"a":1}', $secret), 'other'));

        Http::fake([
            'api.mispay.co/v1/api/token' => Http::response(['status' => 'success', 'result' => ['token' => Mispay::encrypt(json_encode(['token' => 'jwt-live', 'expiration' => '2030-01-01T00:00:00Z']), $secret)]]),
            'api.mispay.co/v1/api/start-checkout' => Http::response(['status' => 'success', 'result' => ['url' => 'https://pay.mispay.co/c/1', 'trackId' => 'trk-1']]),
        ]);
        $client = new Mispay(['app_id' => 'app-1', 'app_secret' => $secret]);
        $this->assertSame(['ok' => true, 'message' => null], $client->check('https://x.test/hook', null));
        $p = new OnlinePayment(['amount' => 230, 'currency' => 'SAR', 'merchant_reference' => 'SBS-M1']);
        $this->assertSame(['trk-1', 'https://pay.mispay.co/c/1'], $client->start($p, [
            'name' => 'سارة أحمد', 'phone' => '0551112233', 'email' => null, 'city' => 'الرياض', 'address' => 'حي النخيل', 'number' => 'W-7', 'shipping' => 30.0,
            'items' => [['name' => 'قهوة', 'sku' => 'C1', 'quantity' => 2.0, 'price' => 100.0, 'total' => 200.0]],
            'success' => 'https://shop.test/back/success', 'cancel' => 'https://shop.test/back/cancel', 'failure' => 'https://shop.test/back/failure', 'notify' => 'https://shop.test/n',
        ]));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/token') && $r->hasHeader('x-app-id', 'app-1') && $r->hasHeader('x-app-secret', $secret));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/start-checkout') && $r->hasHeader('Authorization', 'Bearer jwt-live') && $r->hasHeader('x-app-id', 'app-1')
            && $r['orderId'] === 'SBS-M1' && $r['version'] === 'v1.2' && $r['purchaseAmount'] === '230.00' && $r['totalPrice'] === '200.00' && $r['shippingAmount'] === '30.00' && $r['vat'] === '0'
            && $r['customerDetails']['mobileNumber'] === '+966551112233' && $r['orderDetails']['items'][0] === ['sku' => 'C1', 'nameArabic' => 'قهوة', 'quantity' => '2', 'unitPrice' => '100.00']
            && $r['callbackUri'] === 'https://shop.test/back/success');
    }

    public function test_mispay_reports_rejected_credentials(): void
    {
        Http::fake(['api.mispay.co/v1/api/token' => Http::response(['status' => 'error : 400', 'result' => 'ExceptionType.ME03'], 400)]);
        $r = (new Mispay(['app_id' => 'app-1', 'app_secret' => 'bad']))->check('https://x.test/hook', null);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('معرّف التطبيق أو سرّه', $r['message']);
    }

    public function test_neo_follows_the_spotii_contract(): void
    {
        Http::fake([
            'api-bnpl.neo.sa/auth/api/v1.0/merchant/authentication/' => Http::response(['token' => 'neo-tok']),
            'api-bnpl.neo.sa/api/v1.0/orders/SBS-N1/' => Http::response(['reference' => 'SBS-N1', 'total' => '150.00', 'currency' => 'SAR', 'status' => 'OPENED', 'total_refund' => '0']),
            'api-bnpl.neo.sa/api/v1.0/orders/SBS-N1/capture/' => Http::response(['status' => 'SUCCESS', 'amount' => '150.00', 'type' => 'CAPTURE']),
        ]);
        $client = new Neo(['public_key' => 'pk', 'private_key' => 'sk']);
        $p = new OnlinePayment(['amount' => 150, 'currency' => 'SAR', 'merchant_reference' => 'SBS-N1', 'gateway_id' => 'SBS-N1']);
        $this->assertSame('paid', $client->confirm($p)['status']);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/merchant/authentication/') && $r['public_key'] === 'pk' && $r['private_key'] === 'sk');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/orders/SBS-N1/capture/') && $r->hasHeader('Authorization', 'Bearer neo-tok'));
    }

    public function test_webhooks_are_only_triggers_and_are_authenticated_per_provider(): void
    {
        // MISpay: من عناوينها المعلنة وبمعرّف التطبيق نفسه
        $mis = new Mispay(['app_id' => 'app-1', 'app_secret' => 's']);
        $hook = fn (string $ip, array $body) => Request::create('/hook', 'POST', $body, server: ['REMOTE_ADDR' => $ip]);
        $this->assertTrue($mis->authentic($hook('34.166.244.41', ['appId' => 'app-1', 'orderId' => 'X', 'code' => 'MP00'])));
        $this->assertFalse($mis->authentic($hook('34.166.244.41', ['appId' => 'other'])));
        $this->assertFalse($mis->authentic($hook('10.0.0.9', ['appId' => 'app-1'])));
        $this->assertSame(['merchant_reference', 'X'], Mispay::notified($hook('1.1.1.1', ['orderId' => 'X'])));
        $this->assertTrue(Mispay::refundNotice($hook('1.1.1.1', ['code' => 'MP03'])));
        // NEO: سرّ المتجر في رابط الإشعارات
        $neo = new Neo(['public_key' => 'pk', 'private_key' => 'sk', 'webhook_secret' => 'sec-1']);
        $this->assertSame('https://s.test/n?key=sec-1', Neo::hookUrl('https://s.test/n', 'sec-1'));
        $this->assertTrue($neo->authentic(Request::create('/n?key=sec-1', 'POST')));
        $this->assertFalse($neo->authentic(Request::create('/n?key=wrong', 'POST')));

        // إشعار حساب المنصة يحسم الدفعة بسؤال المزود، لا بما في الإشعار
        $this->switchOn('mispay');
        $this->order('mispay')->assertCreated();
        $p = $this->payment();
        $this->postJson(route('payments.bnpl.notify', 'mispay'), ['orderId' => $p->merchant_reference, 'code' => 'MP00', 'appId' => 'sim'])->assertOk();
        $this->assertNotSame('paid', $p->fresh()->status); // لم يوافق العميل بعد
        BnplSimulator::decide($p->gateway_id, true);
        $this->postJson(route('payments.bnpl.notify', 'mispay'), ['orderId' => $p->merchant_reference, 'code' => 'MP00', 'appId' => 'sim'])->assertOk();
        $this->assertSame('paid', $p->fresh()->status);
    }

    public function test_the_platform_saves_keys_encrypted_and_switches_each_provider(): void
    {
        $admin = \App\Models\PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()
            ->assertSee('name="mispay[app_secret]"', false)->assertSee('name="neo[private_key]"', false)->assertSee('data-bnpl-check="neo"', false);
        $base = ['card_fee_percent' => 2.5, 'card_fee_fixed' => 1, 'bnpl_fee_percent' => 7, 'hold_days' => 3, 'payout_weekday' => 0];
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.update'), $base + [
            'mispay' => ['on' => 1, 'app_id' => 'app-9', 'app_secret' => 'secret-9'], 'neo' => ['on' => 0, 'public_key' => 'pk-9', 'private_key' => 'sk-9'], 'mispay_fee_percent' => 5,
        ])->assertSessionHasNoErrors();
        $raw = PlatformSetting::get('store_payments');
        $this->assertStringStartsWith('enc:', $raw['mispay']['app_secret']);
        $this->assertSame('app-9', $raw['mispay']['app_id']);
        $this->assertSame('secret-9', StorePayments::platform()['mispay']['app_secret']);
        $this->assertTrue(StorePayments::platform()['mispay']['on']);
        $this->assertTrue(StorePayments::switchedOff('neo'));
        $this->assertEquals(5.0, StorePayments::bnplFeePercent('mispay'));
        $this->assertSame(['tabby', 'tamara', 'mispay', 'neo'], Bnpl::keys());
    }
}
