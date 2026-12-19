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

/** حساب التاجر الخاص في تابي وتمارا: التحقق من المفاتيح، ورابط إشعارات لكل متجر ومزود يُتحقق من سرّه أو توقيعه (TAS-3011) */
class StoreBnplOwnAccountTest extends TestCase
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
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'own-bnpl', 'name' => 'متجر الحساب الخاص', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'addons' => ['store_online_payment', 'store_bnpl']]);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
    }

    private function saveTabby(array $extra = [])
    {
        return $this->actingAs($this->owner)->put(route('online-stores.payments.update', [$this->store, 'tabby']), $extra + [
            'on' => 1, 'mode' => 'own', 'live' => 0, 'secret_key' => 'sk_test_own', 'public_key' => 'pk_test_own', 'merchant_code' => 'OWNSHOP',
        ]);
    }

    private function saveTamara(array $over = []): void
    {
        $this->actingAs($this->owner, 'web')->put(route('online-stores.payments.update', [$this->store, 'tamara']), $over + ['on' => 1, 'mode' => 'own', 'live' => 0, 'token' => 'tm_token', 'notification_key' => 'tm_notify_key'])
            ->assertSessionHasNoErrors();
    }

    private static function jwt(array $claims, string $key): string
    {
        $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $head = $b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $b64(json_encode($claims));

        return $head.'.'.$body.'.'.$b64(hash_hmac('sha256', $head.'.'.$body, $key, true));
    }

    public function test_tabby_check_validates_keys_and_registers_the_store_webhook_with_its_secret(): void
    {
        $this->saveTabby()->assertSessionHasNoErrors();
        $secret = StorePayments::setting($this->store->fresh(), 'tabby')['webhook_secret'];
        $this->assertSame(48, strlen($secret));
        $url = StorePayments::webhookUrl($this->store, 'tabby');

        Http::fake(['api.tabby.sa/api/v1/webhooks' => fn (HttpRequest $r) => $r->method() === 'GET' ? Http::response([]) : Http::response(['id' => 'wh_1', 'url' => $r['url']])]);
        $this->post(route('online-stores.payments.check', [$this->store, 'tabby']))->assertRedirect(route('online-stores.payments', $this->store))->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r['url'] === $url && $r['is_test'] === false
            && $r['header'] === ['title' => 'X-Webhook-Secret', 'value' => $secret] && $r->hasHeader('X-Merchant-Code', 'OWNSHOP') && $r->hasHeader('Authorization', 'Bearer sk_test_own'));
        $s = StorePayments::setting($this->store->fresh(), 'tabby');
        $this->assertSame('wh_1', $s['webhook_id']);
        $this->assertTrue($s['checked']['ok']);
        $this->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('data-pay-check="ok"', false)->assertSee($url, false);

        // حفظ بلا تغيير يُبقي السر ونتيجة التحقق، وتغيير المفتاح يُسقط النتيجة
        $this->saveTabby(['secret_key' => ''])->assertSessionHasNoErrors();
        $this->assertSame($secret, StorePayments::setting($this->store->fresh(), 'tabby')['webhook_secret']);
        $this->assertTrue(StorePayments::setting($this->store->fresh(), 'tabby')['checked']['ok']);
        $this->saveTabby(['secret_key' => 'sk_test_new']);
        $this->assertNull(StorePayments::setting($this->store->fresh(), 'tabby')['checked'] ?? null);
    }

    public function test_tabby_check_reports_rejected_keys(): void
    {
        $this->saveTabby();
        Http::fake(['api.tabby.sa/*' => Http::response(['error' => 'unauthorized'], 401)]);
        $this->post(route('online-stores.payments.check', [$this->store, 'tabby']))->assertSessionHas('error', 'رفضت تابي المفتاح السري أو رمز التاجر.');
        $this->assertFalse(StorePayments::setting($this->store->fresh(), 'tabby')['checked']['ok']);
        $this->get(route('online-stores.payments', $this->store))->assertSee('data-pay-check="failed"', false);
    }

    public function test_a_long_tamara_token_is_kept_whole_and_pasted_prefixes_and_breaks_are_removed(): void
    {
        // رمز تمارا (JWT) أطول من 600 حرف: كان يُقطع فترفضه تمارا «Invalid credentials»
        $long = 'eyJhbGciOiJSUzI1NiJ9.'.str_repeat('a', 900).'.'.str_repeat('b', 342);
        $this->saveTamara(['token' => "Bearer {$long}\n"]);
        Http::fake(['api.tamara.co/checkout/payment-types*' => Http::response([['name' => 'PAY_BY_INSTALMENTS']]), 'api.tamara.co/webhooks' => Http::response(['webhook_id' => 'wh-own'])]);
        $this->post(route('online-stores.payments.check', [$this->store, 'tamara']))->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://api.tamara.co/checkout/payment-types') && $r->hasHeader('Authorization', 'Bearer '.$long));

        // تابي: رمز التاجر مع كل طلب، لا مع فحص الإشعارات وحده
        $this->saveTabby();
        Http::fake(['api.tabby.sa/*' => Http::response(['status' => 'created'])]);
        app(StorePayments::class)->bnpl($this->store->fresh(), 'tabby')->eligible(300, '0551234567');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'api.tabby.sa/api/v2') && $r->hasHeader('X-Merchant-Code', 'OWNSHOP'));
    }

    public function test_tamara_check_needs_a_valid_token_and_the_notification_key(): void
    {
        $this->saveTamara();
        Http::fake(['api.tamara.co/checkout/payment-types*' => Http::response([['name' => 'PAY_BY_INSTALMENTS']]), 'api.tamara.co/webhooks' => Http::response(['webhook_id' => 'wh-own'])]);
        $this->post(route('online-stores.payments.check', [$this->store, 'tamara']))->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://api.tamara.co/checkout/payment-types') && $r->hasHeader('Authorization', 'Bearer tm_token'));
        // TAS-3070: رابط إشعارات المتجر يُسجَّل لدى تمارا بالأحداث السبعة (لا رابط إشعار في الجلسة)
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.tamara.co/webhooks' && $r->method() === 'POST' && $r['url'] === StorePayments::webhookUrl($this->store, 'tamara')
            && $r['type'] === 'order' && $r['events'] === \App\Payments\Tamara::EVENTS);
        $s = StorePayments::setting($this->store->fresh(), 'tamara');
        $this->assertTrue($s['checked']['ok']);
        $this->assertSame('wh-own', $s['webhook_id']);
        // الفحص التالي يجد الرابط المسجّل نفسه فلا يسجّله مرة أخرى، والحفظ يُبقي رقمه
        $this->saveTamara(['token' => '']);
        $this->assertSame('wh-own', StorePayments::setting($this->store->fresh(), 'tamara')['webhook_id']);
        Http::fake(['api.tamara.co/checkout/payment-types*' => Http::response([['name' => 'PAY_BY_INSTALMENTS']]),
            'api.tamara.co/webhooks/wh-own' => Http::response(['webhook_id' => 'wh-own', 'url' => StorePayments::webhookUrl($this->store, 'tamara'), 'events' => \App\Payments\Tamara::EVENTS])]);
        $this->post(route('online-stores.payments.check', [$this->store, 'tamara']))->assertSessionHas('status');
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_contains($r->url(), '/webhooks'));
    }

    public function test_tamara_check_uses_production_only(): void
    {
        $this->saveTamara(); // حتى لو أُرسلت البيئة تجربةً: المتاجر على الإنتاج فقط
        $this->assertTrue(StorePayments::setting($this->store->fresh(), 'tamara')['live']);
        Http::fake(['api-sandbox.tamara.co/*' => Http::response([['name' => 'PAY_BY_INSTALMENTS']]), 'api.tamara.co/*' => Http::response(['message' => 'Invalid credentials'], 401)]);
        $this->post(route('online-stores.payments.check', [$this->store, 'tamara']))
            ->assertSessionHas('error', 'رفضت تمارا رمز الواجهة في بيئة الإنتاج. أنشئ رمزًا جديدًا من بوابة تمارا للتجار (الإعدادات ← API) وانسخه كاملًا، أو اطلب من تمارا تفعيل وصول حسابك إلى الواجهة البرمجية.');
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'sandbox'));
        $s = StorePayments::setting($this->store->fresh(), 'tamara');
        $this->assertTrue($s['live']);
        $this->assertFalse($s['checked']['ok']);
        // لا خيار للبيئة في صفحة التاجر
        $this->get(route('online-stores.payments', $this->store))->assertOk()->assertDontSee('name="live"', false);
    }

    public function test_a_real_account_is_always_production_and_only_the_platform_makes_a_test_account(): void
    {
        $admin = \App\Models\PlatformAdmin::query()->firstOrFail();
        $est = $this->store->establishment;
        $url = fn () => (fn () => $this->url())->call(app(StorePayments::class)->bnpl($this->store->fresh(), 'tamara'));

        // حساب حقيقي (الأصل): الإنتاج حتى لو أرسل التاجر live=0، ولا خيار للبيئة عنده
        $this->saveTamara();
        $this->assertSame('https://api.tamara.co', $url());
        $this->get(route('online-stores.payments', $this->store))->assertOk()->assertDontSee('data-env-choice', false)->assertDontSee('data-sandbox', false);

        // حساب تجريبي ببيئة التجربة فقط: الحساب الخاص وفحصه على التجربة
        $this->actingAs($admin, 'platform')->put(route('admin.stores.payment-env', $est), ['kind' => 'test', 'envs' => ['test']])->assertSessionHas('status');
        $this->actingAs($admin, 'platform')->get(route('admin.stores.show', $est))->assertOk()->assertSee('data-payment-env="test"', false);
        $this->assertSame('https://api-sandbox.tamara.co', $url());
        Http::fake(['api.tamara.co/*' => Http::response(['message' => 'Invalid credentials'], 401),
            'api-sandbox.tamara.co/checkout/payment-types*' => Http::response([['name' => 'PAY_BY_INSTALMENTS']]), 'api-sandbox.tamara.co/webhooks' => Http::response(['webhook_id' => 'wh-test'])]);
        $this->actingAs($this->owner, 'web')->post(route('online-stores.payments.check', [$this->store, 'tamara']))->assertSessionHas('status');
        Http::assertNotSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://api.tamara.co/'));
        $this->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('data-sandbox', false)->assertDontSee('data-env-choice', false);

        // البيئتان متاحتان: التاجر يختار، والأصل الإنتاج
        $this->actingAs($admin, 'platform')->withSession(['locale' => 'en'])->put(route('admin.stores.payment-env', $est), ['kind' => 'test', 'envs' => ['live', 'test']])
            ->assertSessionHas('status', fn (string $s) => str_contains($s, 'Production, Test'));
        $this->get(route('admin.stores.show', $est))->assertSee('Test account · Production, Test');
        session()->forget('locale');
        $this->actingAs($this->owner, 'web')->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('data-env-choice', false);
        $this->saveTamara(['live' => 1]);
        $this->assertSame('https://api.tamara.co', $url());
        $this->saveTamara(['live' => 0]);
        $this->assertSame('https://api-sandbox.tamara.co', $url());

        // حساب المنصة على الإنتاج دائمًا، حتى في الحساب التجريبي
        $this->actingAs($this->owner, 'web')->put(route('online-stores.payments.update', [$this->store, 'tamara']), ['on' => 1, 'mode' => 'platform']);
        \App\Models\PlatformSetting::put('store_payments', ['tamara' => ['token' => 'platform_token', 'notification_key' => 'nk', 'live' => false]]);
        $this->assertSame('https://api.tamara.co', $url());

        // العودة إلى حساب حقيقي: الإنتاج وحده، ويتجاهل اختيار التاجر السابق
        $this->saveTamara(['live' => 0]);
        $this->actingAs($admin, 'platform')->put(route('admin.stores.payment-env', $est), ['kind' => 'live'])->assertSessionHas('status');
        $this->assertSame('https://api.tamara.co', $url());
        // التاجر لا يصل إلى مسار المنصة
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner, 'web')->put(route('admin.stores.payment-env', $est), ['kind' => 'test', 'envs' => ['test']])->assertRedirect();
        $this->assertSame('live', \App\Platform\PaymentEnv::kind($est->fresh()));
    }

    public function test_only_the_owner_checks_and_only_for_the_own_account(): void
    {
        $this->actingAs($this->owner)->post(route('online-stores.payments.check', [$this->store, 'tabby']))->assertSessionHas('error');
        $this->post(route('online-stores.payments.check', [$this->store, 'card']))->assertNotFound();
    }

    public function test_tabby_store_webhook_rejects_a_wrong_secret_and_confirms_the_payment_with_the_right_one(): void
    {
        $this->saveTabby();
        $secret = StorePayments::setting($this->store->fresh(), 'tabby')['webhook_secret'];
        $ref = null;
        Http::fake([
            'api.tabby.sa/api/v2/checkout' => function (HttpRequest $r) use (&$ref) {
                $ref = $r['payment']['order']['reference_id'];

                return Http::response(['status' => 'created', 'payment' => ['id' => 'pay-own', 'status' => 'CREATED'], 'configuration' => ['available_products' => ['installments' => [['web_url' => 'https://checkout.tabby.ai/own']]]]]);
            },
            'api.tabby.sa/api/v2/payments/pay-own' => function () use (&$ref) {
                return Http::response(['id' => 'pay-own', 'status' => 'AUTHORIZED', 'amount' => '200.00', 'order' => ['reference_id' => $ref]]);
            },
            'api.tabby.sa/api/v2/payments/pay-own/captures' => Http::response(['id' => 'pay-own', 'status' => 'CLOSED']),
        ]);
        auth()->logout();
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => 'tabby',
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertCreated();
        $p = OnlinePayment::where('online_order_id', OnlineOrder::latest('id')->value('id'))->sole();
        $this->assertSame('own', $p->mode);
        $url = StorePayments::webhookUrl($this->store, 'tabby');

        $this->postJson($url, ['id' => 'pay-own', 'status' => 'authorized'], ['X-Webhook-Secret' => 'wrong'])->assertStatus(401);
        $this->postJson($url, ['id' => 'pay-own', 'status' => 'authorized'])->assertStatus(401);
        $this->assertNotSame('paid', $p->fresh()->status);
        $this->postJson($url, ['id' => 'pay-own', 'status' => 'authorized'], ['X-Webhook-Secret' => $secret])->assertOk();
        $this->assertSame('paid', $p->fresh()->status);

        // TAS-3089: مال الحساب الخاص يصل التاجر من تابي مباشرة: بلا عمولة منصة ولا حركة في محفظتها، والفاتورة على مستحقات تابي في دفاتره
        $this->assertEquals(0.0, (float) $p->fresh()->fee);
        $this->assertSame(0, \App\Models\StoreWalletEntry::count());
        $this->assertSame(['store_tabby', 'bnpl'], [StorePayments::account($p->fresh())->system_key, StorePayments::account($p->fresh())->type]);
        $this->assertNull(StorePayments::availableAt($p->fresh()));
    }

    public function test_tamara_store_webhook_accepts_only_a_token_signed_with_the_notification_key(): void
    {
        $this->saveTamara();
        $url = StorePayments::webhookUrl($this->store, 'tamara');
        $good = self::jwt(['iat' => time(), 'exp' => time() + 3600, 'iss' => 'Tamara'], 'tm_notify_key');
        $this->postJson($url.'?tamaraToken='.$good, ['order_id' => 'none', 'event_type' => 'order_approved'])->assertOk();
        $this->postJson($url, ['order_id' => 'none'], ['Authorization' => 'Bearer '.$good])->assertOk();
        $this->postJson($url.'?tamaraToken='.self::jwt(['exp' => time() + 3600], 'other_key'), ['order_id' => 'none'])->assertStatus(401);
        $this->postJson($url.'?tamaraToken='.self::jwt(['exp' => time() - 3600], 'tm_notify_key'), ['order_id' => 'none'])->assertStatus(401);
        $this->postJson($url, ['order_id' => 'none'])->assertStatus(401);
    }

    /** TAS-3070: جلسة تمارا بحقولها الإلزامية في الوثائق (risk_assessment وplatform وis_mobile) وبلا رابط إشعار */
    public function test_own_account_orders_send_tamara_the_required_session_fields(): void
    {
        $this->saveTamara();
        Http::fake(['api.tamara.co/checkout' => Http::response(['order_id' => 'tm-own', 'checkout_url' => 'https://checkout.tamara.co/own'])]);
        auth()->logout();
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => 'tamara',
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]]], ['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Mobile'])->assertCreated();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout') && ! isset($r['merchant_url']['notification'])
            && $r['is_mobile'] === true && $r['platform'] === 'LFEEN Store' && $r['risk_assessment']['total_order_count'] === 0 && $r['risk_assessment']['date_first_paid'] === null
            && preg_match('/^\d{2}-\d{2}-\d{4}$/', $r['risk_assessment']['account_creation_date']) && $r['additional_data']['delivery_method'] === 'Click and Collect');
    }
    /** TAS-3067: تمارا ترفض المفاتيح عند بدء الدفعة → الطريقة تُحجب عن العملاء ويرى التاجر السبب، وتعود بعد فحص ناجح */
    public function test_rejected_keys_hide_the_method_until_a_successful_check(): void
    {
        $this->saveTamara();
        Http::fake(['api.tamara.co/checkout' => Http::response(['message' => 'Invalid credentials'], 401)]);
        auth()->logout();
        $res = $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => 'tamara',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertCreated();
        $this->assertStringContainsString('/pay', $res->json('url'));
        $store = $this->store->fresh();
        $chk = StorePayments::keyCheck($store, 'tamara');
        $this->assertFalse($chk['ok']);
        $this->assertStringContainsString('Invalid credentials', $chk['message']);
        $this->assertNotContains('tamara', app(StorePayments::class)->methods($store));
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => 'tamara',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertUnprocessable();
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('data-pay-blocked', false)->assertSee('Invalid credentials');

        Http::fake(['api.tamara.co/checkout/payment-types*' => Http::response([['name' => 'PAY_BY_INSTALMENTS']]), 'api.tamara.co/webhooks' => Http::response(['webhook_id' => 'wh-1'])]);
        $this->post(route('online-stores.payments.check', [$this->store, 'tamara']))->assertSessionHas('status');
        $this->assertContains('tamara', app(StorePayments::class)->methods($this->store->fresh()));
    }

    /** TAS-3067: حساب المنصة — الرفض يحجب تمارا عن كل متاجر المنصة، والفحص من لوحة المنصة يعيدها، وتغيير المفاتيح يُسقط النتيجة */
    public function test_platform_keys_check_from_the_admin_panel(): void
    {
        $this->store->update(['payments_status' => 'approved']);
        \App\Models\PlatformSetting::put('store_payments', ['tamara' => ['token' => 'platform_token', 'notification_key' => 'nk', 'live' => false]]);
        $this->assertContains('tamara', app(StorePayments::class)->methods($this->store->fresh()));
        StorePayments::recordCheck(null, 'tamara', false, 'Invalid credentials');
        $this->assertNotContains('tamara', app(StorePayments::class)->methods($this->store->fresh()));
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->assertSee(__('متوقفة مؤقتًا لدى المنصة'));

        $admin = \App\Models\PlatformAdmin::query()->firstOrFail();
        Http::fake(['api-sandbox.tamara.co/*' => Http::response([['name' => 'PAY_BY_INSTALMENTS']]),
            'api.tamara.co/checkout/payment-types*' => Http::sequence()->push([], 401)->push([['name' => 'PAY_BY_INSTALMENTS']]), 'api.tamara.co/webhooks' => Http::response(['webhook_id' => 'wh-platform']),
            'api.tamara.co/*' => Http::response(['message' => 'Invalid credentials'], 401)]);
        $this->actingAs($admin, 'platform')->post(route('admin.store-payments.bnpl.check', 'tamara'))->assertSessionHas('error');
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()->assertSee('data-bnpl-check="tamara"', false)->assertDontSee('name="tamara[live]"', false)->assertSee(__('مرفوضة ومحجوبة عن العملاء'));
        $this->actingAs($admin, 'platform')->post(route('admin.store-payments.bnpl.check', 'tamara'))->assertSessionHas('status');
        $this->assertTrue(StorePayments::keyCheck($this->store->fresh(), 'tamara')['ok']);
        $this->assertContains('tamara', app(StorePayments::class)->methods($this->store->fresh()));
        // رابط إشعارات المنصة مسجّل لدى تمارا ورقمه محفوظ
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.tamara.co/webhooks' && $r['url'] === route('payments.bnpl.notify', 'tamara'));
        $this->assertSame('wh-platform', StorePayments::platform()['tamara']['webhook_id']);
    }
    /** TAS-3067: صفحة الطلب عند التاجر تبيّن المحفظة التي استقبلت المبلغ */
    public function test_the_order_page_shows_which_wallet_received_the_payment(): void
    {
        $this->saveTamara();
        Http::fake(['api.tamara.co/checkout' => Http::response(['order_id' => 'tm-own', 'checkout_url' => 'https://checkout.tamara.co/own'])]);
        auth()->logout();
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => 'tamara',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $p = OnlinePayment::latest('id')->first();
        $this->assertSame('own', $p->mode);
        $order->forceFill(['paid_online' => true, 'online_payment_id' => $p->id])->save();
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertSee('data-pay-wallet="own"', false)->assertSee(__('إلى حسابك لدى المزوّد'));
        $p->forceFill(['mode' => 'platform'])->save();
        $this->get(route('online-orders.show', $order))->assertSee('data-pay-wallet="platform"', false);
    }

    /** إيقاف تابي من لوحة المنصة (TAS-3203) يوقف حساب المنصة والاشتراكات، ويبقى حساب التاجر الخاص يعمل (طلب حسن 17/12)، ولا يمس تمارا */
    public function test_the_platform_switch_stops_the_platform_tabby_account_only(): void
    {
        config(['hyperpay.billing_online' => true]);
        $this->saveTabby()->assertSessionHasNoErrors();
        $payments = app(StorePayments::class);
        $this->assertContains('tabby', $payments->methods($this->store->fresh()));
        $before = app(\App\Payments\Billing::class)->methods();

        $admin = \App\Models\PlatformAdmin::query()->firstOrFail();
        $base = ['card_fee_percent' => 2.5, 'card_fee_fixed' => 1, 'bnpl_fee_percent' => 7, 'hold_days' => 3, 'payout_weekday' => 0];
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.update'), $base + ['tabby' => ['on' => 0], 'tamara' => ['on' => 1]])->assertSessionHasNoErrors();
        $this->assertTrue(StorePayments::switchedOff('tabby'));
        $this->assertFalse(StorePayments::switchedOff('tamara'));
        // حساب التاجر الخاص لا يتأثر
        $this->assertContains('tabby', $payments->methods($this->store->fresh()));
        $this->assertFalse(StorePayments::platformBlocked($this->store->fresh(), 'tabby'));
        $this->actingAs($this->owner, 'web')->get(route('online-stores.payments', $this->store))->assertOk()->assertDontSee('data-pay-blocked', false);
        // اشتراكات المنصة والمتجر الذي يدفع بحساب المنصة: موقوفة
        $this->assertNotContains('tabby', app(\App\Payments\Billing::class)->methods());
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()->assertSee('data-bnpl-off', false);
        $own = $this->store->fresh()->payment_settings;
        $this->store->forceFill(['payment_settings' => ['tabby' => ['on' => true, 'mode' => 'platform']] + (array) $own])->save();
        $this->assertTrue(StorePayments::platformBlocked($this->store->fresh(), 'tabby'));
        $this->assertNotContains('tabby', $payments->methods($this->store->fresh()));
        $this->actingAs($this->owner, 'web')->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('data-pay-blocked', false);
        $this->store->forceFill(['payment_settings' => $own])->save();

        // حفظ الإعداد دون الحقل يُبقي الإيقاف، والتفعيل يعيده
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.update'), $base)->assertSessionHasNoErrors();
        $this->assertTrue(StorePayments::switchedOff('tabby'));
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.update'), $base + ['tabby' => ['on' => 1]])->assertSessionHasNoErrors();
        $this->assertContains('tabby', $payments->methods($this->store->fresh()));
        $this->assertSame($before, app(\App\Payments\Billing::class)->methods());
    }
}
