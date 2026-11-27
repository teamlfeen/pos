<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StoreIntegration;
use App\Models\User;
use App\Services\OnlineOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StoreIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private OnlineStore $store;

    private Product $product;

    private FinancialAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['services.zid.client_id' => 'cid', 'services.zid.client_secret' => 'csecret']);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'zid-shop', 'name' => 'متجر زد', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->pluck('product_id'))->firstOrFail();
        $this->product->update(['sku' => 'ZID-001', 'price' => 40, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->where(['location_id' => $this->store->location_id, 'product_id' => $this->product->id])->update(['quantity' => 10]);
        $this->bank = FinancialAccount::where('establishment_id', $this->owner->establishment_id)->where('type', 'bank')->firstOrFail();
    }

    private function connected(): StoreIntegration
    {
        return StoreIntegration::create([
            'establishment_id' => $this->owner->establishment_id, 'online_store_id' => $this->store->id, 'provider' => 'zid',
            'status' => 'connected', 'credentials' => ['authorization' => 'jwt', 'access_token' => 'mgr', 'refresh_token' => 'r1'],
            'token_expires_at' => now()->addYear(), 'external_store_id' => '37213', 'webhook_token' => str_repeat('a', 48),
            'settlement_account_id' => $this->bank->id,
        ]);
    }

    private function zidOrder(array $over = []): array
    {
        return array_replace_recursive([
            'id' => 68340124, 'code' => 'rEXuB20myr', 'order_status' => ['code' => 'new'], 'payment_status' => 'paid',
            'customer' => ['name' => 'سارة محمد', 'mobile' => '966551234567'], 'order_total' => '92.00',
            'shipping' => ['method' => ['code' => 'pickup']],
            'products' => [['sku' => 'ZID-001', 'name' => 'منتج', 'quantity' => 2, 'price' => 46], ['sku' => 'NOPE', 'name' => 'غير معروف', 'quantity' => 1, 'price' => 5]],
        ], $over);
    }

    public function test_connect_flow_exchanges_code_reads_store_and_subscribes_webhooks(): void
    {
        Http::fake([
            'oauth.zid.sa/oauth/token' => Http::response(['token_type' => 'Bearer', 'expires_in' => 94608000, 'authorization' => 'jwt-1', 'access_token' => 'mgr-1', 'refresh_token' => 'ref-1']),
            'api.zid.sa/v1/managers/account/profile' => Http::response(['user' => ['store' => ['id' => 37213, 'title' => 'متجر سبيل']]]),
            'api.zid.sa/v1/managers/webhooks' => Http::response(['id' => 1]),
        ]);

        $res = $this->actingAs($this->owner)->post(route('integrations.save', 'zid'), ['online_store_id' => $this->store->id, 'settlement_account_id' => $this->bank->id, 'import_orders' => 1, 'sync_stock' => 1, 'connect' => 1]);
        $url = $res->headers->get('Location');
        $this->assertStringStartsWith('https://oauth.zid.sa/oauth/authorize?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame('cid', $q['client_id']);
        $this->assertSame(route('integrations.callback', 'zid'), $q['redirect_uri']);

        // state مزور مرفوض قبل صرف الكود
        $this->get(route('integrations.callback', ['zid', 'code' => 'c', 'state' => 'forged']))->assertForbidden();
        Http::assertNothingSent();

        $this->get(route('integrations.callback', ['zid', 'code' => 'the-code', 'state' => $q['state']]))->assertRedirect(route('integrations.index'))->assertSessionHas('status');
        $i = StoreIntegration::firstOrFail();
        $this->assertSame('connected', $i->status);
        $this->assertSame(['authorization' => 'jwt-1', 'access_token' => 'mgr-1', 'refresh_token' => 'ref-1'], $i->credentials);
        $this->assertSame('37213', $i->external_store_id);
        $this->assertNull($i->oauth_state);
        $this->assertStringNotContainsString('jwt-1', DB::table('store_integrations')->value('credentials')); // مشفّر

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth/token') && $r['grant_type'] === 'authorization_code' && $r['code'] === 'the-code' && $r['client_secret'] === 'csecret');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'account/profile') && $r->hasHeader('Authorization', 'Bearer jwt-1') && $r->hasHeader('X-Manager-Token', 'mgr-1'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'managers/webhooks') && $r['event'] === 'order.create' && $r['target_url'] === route('integrations.webhook', ['zid', $i->webhook_token]));

        $this->get(route('integrations.index'))->assertOk()->assertSee('متجر سبيل')->assertSee('مربوط');
    }

    public function test_connect_needs_app_credentials(): void
    {
        config(['services.zid.client_id' => null]);
        $this->actingAs($this->owner)->post(route('integrations.save', 'zid'), ['online_store_id' => $this->store->id, 'connect' => 1])->assertSessionHasErrors('connect');
        $this->assertSame(1, StoreIntegration::count()); // الإعدادات محفوظة
        $this->get(route('integrations.index'))->assertOk()->assertSee('Client ID');
    }

    public function test_webhook_imports_order_once_reserves_stock_and_follows_cancellation(): void
    {
        $i = $this->connected();
        $hook = route('integrations.webhook', ['zid', $i->webhook_token]);

        $this->postJson($hook, $this->zidOrder())->assertOk();
        $order = OnlineOrder::where('source', 'zid')->firstOrFail();
        $this->assertSame('68340124', $order->external_id);
        $this->assertSame('rEXuB20myr', $order->external_number);
        $this->assertSame('pickup', $order->fulfilment);
        $this->assertSame('0551234567', $order->customer_phone);
        $this->assertTrue($order->paid_online);
        $this->assertEquals(92, $order->total); // سعر زد، لا سعر النظام (40)
        $this->assertCount(1, $order->items);
        $this->assertStringContainsString('غير معروف', $order->notes);
        $this->assertStringContainsString('بلا SKU', $i->fresh()->last_error);

        // التكرار لا ينشئ طلبًا ثانيًا
        $this->postJson($hook, $this->zidOrder())->assertOk();
        $this->assertSame(1, OnlineOrder::count());

        // الإلغاء في زد يلغي الطلب حتى بعد قبوله
        $order->update(['status' => 'accepted']);
        $this->postJson($hook, $this->zidOrder(['order_status' => ['code' => 'cancelled']]))->assertOk();
        $this->assertSame('cancelled', $order->fresh()->status);

        // رمز خاطئ، وطلب بلا أصناف مطابقة
        $this->postJson(route('integrations.webhook', ['zid', str_repeat('b', 48)]), $this->zidOrder())->assertNotFound();
        $this->postJson($hook, ['id' => 5, 'code' => 'X5', 'products' => [['sku' => 'NOPE', 'quantity' => 1, 'price' => 3]]])->assertOk()->assertJsonPath('order', null);
        $this->assertStringContainsString('X5', $i->fresh()->last_error);
    }

    public function test_concurrent_duplicate_webhook_returns_existing_order(): void
    {
        $i = $this->connected();
        $real = app(OnlineOrderService::class);
        // إشعار متزامن أنشأ الطلب قبل هذا الطلب مباشرة، فيصطدم الإنشاء بالقيد الفريد
        $this->mock(OnlineOrderService::class)->shouldReceive('placeExternal')->once()->andReturnUsing(function (...$args) use ($real) {
            $real->placeExternal(...$args);
            throw new UniqueConstraintViolationException('sqlite', 'insert', [], new \Exception('UNIQUE constraint failed'));
        });

        $this->postJson(route('integrations.webhook', ['zid', $i->webhook_token]), $this->zidOrder())->assertOk()->assertJsonPath('ok', true)->assertJsonPath('order', fn ($n) => filled($n));
        $this->assertSame(1, OnlineOrder::where('source', 'zid')->count());
    }

    public function test_stock_push_sends_available_after_reservations_in_chunks(): void
    {
        $i = $this->connected();
        $this->postJson(route('integrations.webhook', ['zid', $i->webhook_token]), $this->zidOrder())->assertOk(); // يحجز 2
        Http::fake(['api.zid.sa/v1/products/' => Http::response([])]);

        $this->actingAs($this->owner)->post(route('integrations.sync', 'zid'))->assertSessionHas('status');

        Http::assertSent(function (Request $r) {
            if ($r->method() !== 'PATCH') {
                return false;
            }
            $line = collect($r->data())->firstWhere('sku', 'ZID-001');

            return $line && $line['quantity'] === 8 && $line['is_infinite'] === false && count($r->data()) <= 50
                && $r->hasHeader('Store-Id', '37213') && $r->hasHeader('Role', 'Manager');
        });
        $this->assertNotNull($i->fresh()->last_stock_sync_at);
    }

    public function test_paid_order_is_invoiced_as_transfer_to_settlement_account(): void
    {
        $i = $this->connected();
        $this->postJson(route('integrations.webhook', ['zid', $i->webhook_token]), $this->zidOrder())->assertOk();
        $order = OnlineOrder::firstOrFail();

        $res = $this->actingAs($this->owner)->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => 92]]])->assertCreated();
        $invoice = Invoice::findOrFail($res->json('id'));
        $this->assertEquals(92, $invoice->total);
        $pay = $invoice->payments()->sole();
        $this->assertSame('transfer', $pay->method);
        $this->assertSame($this->bank->id, $pay->financial_account_id);
        $this->assertSame($this->bank->id, CashMovement::find($pay->cash_movement_id)->financial_account_id);
    }

    public function test_cashier_cannot_open_integrations(): void
    {
        $cashier = User::where('establishment_id', $this->owner->establishment_id)->where('id', '!=', $this->owner->id)->get()->first(fn ($u) => ! $u->can('settings'));
        $this->actingAs($cashier)->get(route('integrations.index'))->assertForbidden();
    }
}
