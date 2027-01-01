<?php

namespace Tests\Feature;

use App\Integrations\Stores\StoreSync;
use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StoreIntegration;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SallaIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['services.salla.client_id' => 'sid', 'services.salla.client_secret' => 'ssecret', 'services.salla.webhook_secret' => null]);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'salla-shop', 'name' => 'متجر سلة', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->pluck('product_id'))->firstOrFail();
        $product->update(['sku' => 'SAL-001', 'price' => 40, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->where(['location_id' => $this->store->location_id, 'product_id' => $product->id])->update(['quantity' => 10]);
    }

    private function connected(array $over = []): StoreIntegration
    {
        return StoreIntegration::create($over + [
            'establishment_id' => $this->owner->establishment_id, 'online_store_id' => $this->store->id, 'provider' => 'salla',
            'status' => 'connected', 'credentials' => ['access_token' => 'at-1', 'refresh_token' => 'rt-1'],
            'token_expires_at' => now()->addDays(10), 'external_store_id' => '1305146709', 'webhook_token' => str_repeat('s', 48),
        ]);
    }

    /** على شكل مثال وثائق سلة (webhook-events/orders) */
    private function sallaOrder(array $data = [], string $event = 'order.created'): array
    {
        return ['event' => $event, 'merchant' => 1305146709, 'created_at' => 'Sun Jun 26 2022 12:21:48 GMT+0300', 'data' => array_replace_recursive([
            'id' => 2116149737, 'reference_id' => 41027662,
            'status' => ['id' => 1, 'name' => 'قيد التنفيذ', 'slug' => 'in_progress'],
            'payment_method' => 'mada', 'is_pending_payment' => false,
            'amounts' => ['shipping_cost' => ['amount' => 15], 'total' => ['amount' => 107]],
            'shipping' => ['type' => 'shipment', 'address' => ['city' => 'جدة', 'shipping_address' => ' شارع ابو امية الضمري، الزهراء']],
            'customer' => ['first_name' => 'محمد', 'last_name' => 'علي', 'mobile' => 501806978, 'mobile_code' => '+966'],
            'items' => [
                ['name' => 'منتج', 'sku' => 'SAL-001', 'quantity' => 2, 'amounts' => ['price_without_tax' => ['amount' => 40], 'tax' => ['amount' => ['amount' => 6]], 'total' => ['amount' => 92]]],
                ['name' => 'غير معروف', 'sku' => 'NOPE', 'quantity' => 1, 'amounts' => ['total' => ['amount' => 5]]],
            ],
        ], $data)];
    }

    public function test_connect_flow_uses_salla_oauth_and_registers_order_webhooks(): void
    {
        Http::fake([
            'accounts.salla.sa/oauth2/token' => Http::response(['access_token' => 'ory_at_1', 'expires_in' => 1209599, 'refresh_token' => 'ory_rt_1', 'scope' => 'orders.read_write offline_access', 'token_type' => 'bearer']),
            'accounts.salla.sa/oauth2/user/info' => Http::response(['status' => 200, 'success' => true, 'data' => ['id' => 9, 'name' => 'Test User', 'merchant' => ['id' => 1305146709, 'name' => 'متجر سبيل على سلة']]]),
            'api.salla.dev/admin/v2/webhooks/subscribe' => Http::response(['status' => 201, 'success' => true, 'data' => ['id' => 1]], 201),
        ]);

        $url = $this->actingAs($this->owner)->post(route('integrations.save', 'salla'), ['online_store_id' => $this->store->id, 'import_orders' => 1, 'sync_stock' => 1, 'connect' => 1])->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.salla.sa/oauth2/auth?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame('sid', $q['client_id']);
        $this->assertSame('code', $q['response_type']);
        $this->assertStringContainsString('offline_access', $q['scope']);

        $this->get(route('integrations.callback', ['salla', 'code' => 'c', 'state' => 'forged']))->assertForbidden();
        Http::assertNothingSent();

        $this->get(route('integrations.callback', ['salla', 'code' => 'the-code', 'scope' => 'offline_access', 'state' => $q['state']]))->assertRedirect(route('integrations.index'));
        $i = StoreIntegration::where('provider', 'salla')->firstOrFail();
        $this->assertSame('connected', $i->status);
        $this->assertNull($i->last_error);
        $this->assertSame(['access_token' => 'ory_at_1', 'refresh_token' => 'ory_rt_1'], $i->credentials);
        $this->assertSame('1305146709', $i->external_store_id);
        $this->assertSame('متجر سبيل على سلة', $i->external_store_name);
        $this->assertTrue($i->token_expires_at->between(now()->addDays(13), now()->addDays(14)));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth2/token') && $r['grant_type'] === 'authorization_code' && $r['client_secret'] === 'ssecret');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'user/info') && $r->hasHeader('Authorization', 'Bearer ory_at_1'));
        foreach (['order.created', 'order.status.updated', 'order.payment.updated', 'order.cancelled'] as $event) {
            Http::assertSent(fn (Request $r) => str_contains($r->url(), 'webhooks/subscribe') && $r['event'] === $event && $r['version'] === 2
                && $r['url'] === route('integrations.webhook', ['salla', $i->webhook_token]) && $r->hasHeader('Authorization', 'Bearer ory_at_1'));
        }
        $this->get(route('integrations.index'))->assertOk()->assertSee('متجر سبيل على سلة');
    }

    public function test_webhook_maps_salla_order_and_follows_payment_and_cancellation(): void
    {
        $i = $this->connected();
        $hook = route('integrations.webhook', ['salla', $i->webhook_token]);

        // تحويل بنكي بانتظار المراجعة: غير مدفوع بعد
        $this->postJson($hook, $this->sallaOrder(['payment_method' => 'bank', 'status' => ['slug' => 'under_review']]))->assertOk();
        $order = OnlineOrder::where('source', 'salla')->firstOrFail();
        $this->assertSame('2116149737', $order->external_id);
        $this->assertSame('41027662', $order->external_number);
        $this->assertSame('delivery', $order->fulfilment);
        $this->assertSame('0501806978', $order->customer_phone);
        $this->assertSame('محمد علي', $order->customer_name);
        $this->assertFalse((bool) $order->paid_online);
        $this->assertEquals(107, $order->total);
        $this->assertEquals(46, $order->items->sole()->price); // 92 ÷ 2 شاملة الضريبة
        $this->assertStringContainsString('غير معروف', $order->notes);

        // تأكيد الدفع
        $this->postJson($hook, $this->sallaOrder(['payment_method' => 'bank', 'status' => ['slug' => 'in_progress']], 'order.payment.updated'))->assertOk();
        $this->assertTrue($order->fresh()->paid_online);
        $this->assertSame(1, OnlineOrder::count());

        // الإلغاء
        $this->postJson($hook, $this->sallaOrder(['status' => ['slug' => 'canceled']], 'order.status.updated'))->assertOk();
        $this->assertSame('cancelled', $order->fresh()->status);

        // أحداث غير الطلبات تُتجاهل
        $this->postJson($hook, ['event' => 'app.installed', 'merchant' => 1, 'data' => ['id' => 77]])->assertOk()->assertJsonPath('order', null);
        $this->assertSame(1, OnlineOrder::count());
    }

    public function test_cash_on_delivery_and_pickup_branch(): void
    {
        $i = $this->connected();
        $this->postJson(route('integrations.webhook', ['salla', $i->webhook_token]), $this->sallaOrder(['payment_method' => 'cod', 'pickup_branch' => ['id' => 1345871747, 'name' => 'Branch']]))->assertOk();
        $order = OnlineOrder::sole();
        $this->assertSame('pickup', $order->fulfilment);
        $this->assertFalse((bool) $order->paid_online);
    }

    public function test_webhook_signature_is_checked_when_secret_is_set(): void
    {
        config(['services.salla.webhook_secret' => 'whsec']);
        $i = $this->connected();
        $hook = route('integrations.webhook', ['salla', $i->webhook_token]);
        $body = json_encode($this->sallaOrder());

        $this->call('POST', $hook, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SALLA_SIGNATURE' => 'bad'], $body)->assertUnauthorized();
        $this->call('POST', $hook, [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertUnauthorized();
        $this->assertSame(0, OnlineOrder::count());

        $this->call('POST', $hook, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SALLA_SIGNATURE' => hash_hmac('sha256', $body, 'whsec')], $body)->assertOk();
        $this->assertSame(1, OnlineOrder::count());
    }

    public function test_stock_push_overwrites_by_sku_and_refreshes_expiring_token_once(): void
    {
        $i = $this->connected(['token_expires_at' => now()->addDay()]);
        $this->postJson(route('integrations.webhook', ['salla', $i->webhook_token]), $this->sallaOrder())->assertOk(); // يحجز 2
        Http::fake([
            'accounts.salla.sa/oauth2/token' => Http::response(['access_token' => 'at-2', 'expires_in' => 1209599, 'refresh_token' => 'rt-2']),
            'api.salla.dev/admin/v2/products/quantities/bulk' => Http::response(['status' => 200, 'success' => true]),
        ]);

        $this->actingAs($this->owner)->post(route('integrations.sync', 'salla'))->assertSessionHas('status');
        $i->refresh();
        $this->assertSame(['access_token' => 'at-2', 'refresh_token' => 'rt-2'], $i->credentials);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth2/token') && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'rt-1');
        Http::assertSent(function (Request $r) {
            $line = collect($r['products'] ?? [])->firstWhere('identifer', 'SAL-001');

            return str_contains($r->url(), 'quantities/bulk') && $line && $line['identifer_type'] === 'sku' && $line['quantity'] === 8
                && $line['mode'] === 'overwrite' && $r->hasHeader('Authorization', 'Bearer at-2');
        });

        // توكن جديد صالح: لا تجديد ثانٍ (refresh token يُستخدم مرة واحدة)
        app(StoreSync::class)->ensureFresh($i);
        Http::assertSentCount(2);
    }

    /** منتج على شكل وثائق سلة (GET /products) */
    private function sallaProduct(array $over = []): array
    {
        return array_replace_recursive(['id' => 1, 'name' => 'زيت الأرغان', 'sku' => 'ARG-1', 'price' => ['amount' => 70, 'currency' => 'SAR'],
            'regular_price' => ['amount' => 90], 'sale_price' => ['amount' => 70], 'quantity' => 12, 'unlimited_quantity' => false, 'status' => 'sale',
            'main_image' => 'https://cdn.salla.sa/a.jpg', 'images' => [['url' => 'https://cdn.salla.sa/a.jpg'], ['url' => 'https://cdn.salla.sa/b.jpg']],
            'categories' => [['name' => 'زيوت'], ['name' => 'عروض']], 'description' => '<p>زيت طبيعي</p>', 'weight' => 250, 'weight_type' => 'g'], $over);
    }

    public function test_owner_imports_salla_products_into_a_reviewed_import_matching_by_sku_then_unique_name(): void
    {
        $i = $this->connected();
        $existing = Product::where('sku', 'SAL-001')->firstOrFail();
        Http::fake(['api.salla.dev/admin/v2/products*' => fn (Request $r) => Http::response(str_contains($r->url(), 'page=1') ? [
            'data' => [
                $this->sallaProduct(),
                // بلا SKU: يُطابق بالاسم الفريد مع الصنف الموجود
                $this->sallaProduct(['id' => 2, 'name' => $existing->name, 'sku' => '', 'price' => ['amount' => 55], 'regular_price' => ['amount' => 55], 'sale_price' => ['amount' => 0], 'unlimited_quantity' => true, 'quantity' => null]),
            ], 'pagination' => ['totalPages' => 2]] : [
            'data' => [$this->sallaProduct(['id' => 3, 'name' => 'حناء مخفية', 'sku' => 'HEN-1', 'status' => 'hidden', 'categories' => []])], 'pagination' => ['totalPages' => 2]])]);

        $this->actingAs($this->owner)->get(route('integrations.index'))->assertOk()->assertSee('استيراد المنتجات من سلة');
        $res = $this->post(route('integrations.products', 'salla'))->assertRedirect()->assertSessionHas('status');
        $import = \App\Models\DataImport::latest('id')->first();
        $res->assertRedirect(route('imports.show', $import));
        $this->assertSame('upsert', $import->mode);
        $this->assertSame(3, $import->total_rows);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/products') && $r->hasHeader('Authorization', 'Bearer at-1'));

        $rows = collect(app(\App\Services\DataImporter::class)->analyze($import))->keyBy('label');
        $this->assertSame('create', $rows['زيت الأرغان']['action']);
        $this->assertSame(['name' => 'زيت الأرغان', 'sku' => 'ARG-1'], array_intersect_key($rows['زيت الأرغان']['data'], ['name' => 1, 'sku' => 1]));
        $this->assertEquals(70, $rows['زيت الأرغان']['data']['price']);
        $this->assertEquals(90, $rows['زيت الأرغان']['data']['compare_price']);
        $this->assertSame('update', $rows[$existing->name]['action']);
        $this->assertSame($existing->id, $rows[$existing->name]['id']);
        $this->assertStringContainsString('طوبق بالاسم', implode(' ', $rows[$existing->name]['warnings']));
        $this->assertSame('create', $rows['حناء مخفية']['action']);

        $this->get(route('imports.show', $import))->assertOk()->assertSee('زيت الأرغان');
    }

    public function test_salla_order_line_without_a_matching_sku_is_matched_by_unique_name(): void
    {
        $i = $this->connected(['import_orders' => true]);
        $existing = Product::where('sku', 'SAL-001')->firstOrFail();
        $order = app(StoreSync::class)->importOrder($i, $this->sallaOrder(['items' => [
            ['name' => $existing->name, 'sku' => '', 'quantity' => 1, 'amounts' => ['total' => ['amount' => 46]]],
            ['name' => 'غير معروف', 'sku' => 'NOPE', 'quantity' => 1, 'amounts' => ['total' => ['amount' => 5]]],
        ]]));
        $this->assertNotNull($order, (string) $i->fresh()->last_error);
        $this->assertSame([$existing->id], $order->items()->pluck('product_id')->all());
    }
}
