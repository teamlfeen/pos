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

    private function saveTamara(): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.payments.update', [$this->store, 'tamara']), ['on' => 1, 'mode' => 'own', 'live' => 0, 'token' => 'tm_token', 'notification_key' => 'tm_notify_key'])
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

        Http::fake(['api.tabby.ai/api/v1/webhooks' => fn (HttpRequest $r) => $r->method() === 'GET' ? Http::response([]) : Http::response(['id' => 'wh_1', 'url' => $r['url']])]);
        $this->post(route('online-stores.payments.check', [$this->store, 'tabby']))->assertRedirect(route('online-stores.payments', $this->store))->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r['url'] === $url && $r['is_test'] === true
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
        Http::fake(['api.tabby.ai/*' => Http::response(['error' => 'unauthorized'], 401)]);
        $this->post(route('online-stores.payments.check', [$this->store, 'tabby']))->assertSessionHas('error', 'رفضت تابي المفتاح السري أو رمز التاجر.');
        $this->assertFalse(StorePayments::setting($this->store->fresh(), 'tabby')['checked']['ok']);
        $this->get(route('online-stores.payments', $this->store))->assertSee('data-pay-check="failed"', false);
    }

    public function test_tamara_check_needs_a_valid_token_and_the_notification_key(): void
    {
        $this->saveTamara();
        Http::fake(['api-sandbox.tamara.co/checkout/payment-types*' => Http::response([['name' => 'PAY_BY_INSTALMENTS']])]);
        $this->post(route('online-stores.payments.check', [$this->store, 'tamara']))->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://api-sandbox.tamara.co/checkout/payment-types') && $r->hasHeader('Authorization', 'Bearer tm_token'));
        $this->assertTrue(StorePayments::setting($this->store->fresh(), 'tamara')['checked']['ok']);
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
            'api.tabby.ai/api/v2/checkout' => function (HttpRequest $r) use (&$ref) {
                $ref = $r['payment']['order']['reference_id'];

                return Http::response(['status' => 'created', 'payment' => ['id' => 'pay-own', 'status' => 'CREATED'], 'configuration' => ['available_products' => ['installments' => [['web_url' => 'https://checkout.tabby.ai/own']]]]]);
            },
            'api.tabby.ai/api/v2/payments/pay-own' => function () use (&$ref) {
                return Http::response(['id' => 'pay-own', 'status' => 'AUTHORIZED', 'amount' => '200.00', 'order' => ['reference_id' => $ref]]);
            },
            'api.tabby.ai/api/v2/payments/pay-own/captures' => Http::response(['id' => 'pay-own', 'status' => 'CLOSED']),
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

    public function test_own_account_orders_send_tamara_the_store_webhook(): void
    {
        $this->saveTamara();
        Http::fake(['api-sandbox.tamara.co/checkout' => Http::response(['order_id' => 'tm-own', 'checkout_url' => 'https://checkout.tamara.co/own'])]);
        auth()->logout();
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => 'tamara',
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertCreated();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout') && $r['merchant_url']['notification'] === StorePayments::webhookUrl($this->store, 'tamara'));
    }
}
