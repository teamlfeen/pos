<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الواجهة البرمجية العامة، المرحلة 2 (TAS-3371): المواقع والمخزون، والعملاء والولاء، والفواتير عبر SaleService، والطلبات الإلكترونية */
class PublicApiCommerceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::with('branch')->whereHas('openSession')->whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->firstOrFail();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('has_variants', false)->whereNull('parent_id')
            ->where('track_serials', false)->where('track_batches', false)->where('price', '>', 0)
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->register->location_id)->where('quantity', '>=', 5)->pluck('product_id'))->firstOrFail();
    }

    private function newKey(array $scopes): string
    {
        $this->actingAs($this->owner)->post(route('developers.keys.store'), ['name' => 'تكامل', 'scopes' => $scopes, 'rate_limit' => 600])
            ->assertSessionHasNoErrors();

        return session('api_key')['value'];
    }

    private function api(string $key, string $method, string $uri, array $data = [])
    {
        if ($method === 'GET' && $data) {
            [$uri, $data] = [$uri.'?'.http_build_query($data), []];
        }
        $headers = ['Authorization' => 'Bearer '.$key, 'Accept-Language' => 'ar'] + ($method === 'POST' ? ['Idempotency-Key' => 'k-'.uniqid('', true)] : []);

        return $this->withHeaders($headers)->json($method, '/api/public/v1'.$uri, $data);
    }

    private function qty(int $locationId): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $locationId, 'product_id' => $this->product->id])->value('quantity');
    }

    public function test_scopes_are_enforced_per_resource(): void
    {
        $key = $this->newKey(['products:read']);
        $this->api($key, 'GET', '/customers')->assertStatus(403)->assertJsonPath('error.code', 'insufficient_scope');
        $this->api($key, 'GET', '/stock')->assertStatus(403);
        $this->api($key, 'GET', '/invoices')->assertStatus(403);
        $this->api($key, 'GET', '/orders')->assertStatus(403);

        $read = $this->newKey(['inventory:read']);
        $this->api($read, 'POST', '/stock/adjustments', ['product' => $this->product->public_id, 'location' => 'x', 'quantity' => 1])->assertStatus(403);
    }

    public function test_branches_locations_and_stock_with_adjustments(): void
    {
        $key = $this->newKey(['inventory:write']);
        $loc = DB::table('locations')->find($this->register->location_id);
        $this->api($key, 'GET', '/branches')->assertOk()->assertJsonPath('object', 'list')->assertJsonFragment(['id' => $this->register->branch->public_id, 'object' => 'branch']);
        $this->api($key, 'GET', '/locations', ['branch' => $this->register->branch->public_id])->assertOk()->assertJsonFragment(['id' => $loc->public_id, 'object' => 'location']);
        $this->api($key, 'GET', '/registers')->assertOk()->assertJsonFragment(['id' => $this->register->public_id, 'session_open' => true]);

        $before = $this->qty($loc->id);
        $this->api($key, 'GET', '/stock/'.$this->product->public_id)->assertOk()->assertJsonPath('product', $this->product->public_id)
            ->assertJsonFragment(['location' => $loc->public_id, 'quantity' => $before]);
        $list = $this->api($key, 'GET', '/stock', ['location' => $loc->public_id, 'product' => $this->product->public_id])->assertOk();
        $this->assertCount(1, $list->json('data'));
        $this->assertCount(1, $list->json('data.0.levels'));

        // جرد: الكمية الفعلية، ثم فرق بالسالب، والخصم فوق الرصيد مرفوض
        $this->api($key, 'POST', '/stock/adjustments', ['product' => $this->product->public_id, 'location' => $loc->public_id, 'quantity' => 40, 'reorder_level' => 5])
            ->assertCreated()->assertJsonPath('levels.0.quantity', 40)->assertJsonPath('levels.0.reorder_level', 5);
        $this->assertSame(40.0, $this->qty($loc->id));
        $this->assertDatabaseHas('stock_movements', ['product_id' => $this->product->id, 'location_id' => $loc->id, 'reason' => 'adjustment', 'quantity' => 40 - $before, 'user_id' => $this->owner->id]);
        $this->api($key, 'POST', '/stock/adjustments', ['product' => $this->product->public_id, 'location' => $loc->public_id, 'change' => -15])->assertCreated();
        $this->assertSame(25.0, $this->qty($loc->id));
        $this->api($key, 'POST', '/stock/adjustments', ['product' => $this->product->public_id, 'location' => $loc->public_id, 'change' => -26])
            ->assertStatus(422)->assertJsonPath('error.code', 'insufficient_stock');
        $this->api($key, 'POST', '/stock/adjustments', ['product' => $this->product->public_id, 'location' => $loc->public_id, 'quantity' => 1, 'change' => 1])
            ->assertStatus(422)->assertJsonPath('error.type', 'invalid_request_error');

        // updated_since: ما تغيّر رصيده بعد الوقت فقط
        $this->api($key, 'GET', '/stock', ['product' => $this->product->public_id, 'updated_since' => now()->subMinute()->toIso8601String()])->assertJsonCount(1, 'data');
        $this->api($key, 'GET', '/stock', ['product' => $this->product->public_id, 'updated_since' => now()->addMinute()->toIso8601String()])->assertJsonCount(0, 'data');

        // موقع منشأة أخرى غير موجود لهذا المفتاح
        $other = DB::table('locations')->whereNotIn('branch_id', DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->pluck('id'))->value('public_id');
        if ($other) {
            $this->api($key, 'POST', '/stock/adjustments', ['product' => $this->product->public_id, 'location' => $other, 'quantity' => 1])->assertNotFound();
        }
    }

    public function test_customers_crud_dedupe_by_phone_and_loyalty_points(): void
    {
        $key = $this->newKey(['customers:write']);
        $c = $this->api($key, 'POST', '/customers', ['name' => 'سارة التكامل', 'phone' => '+966 55 123 4567', 'email' => 'sara@example.com', 'birth_date' => '1995-04-02'])
            ->assertCreated()->assertJsonPath('object', 'customer')->assertJsonPath('phone', '0551234567')->assertJsonPath('kind', 'individual')
            ->assertJsonPath('wallet.points', 0)->json();
        $party = Party::where('public_id', $c['id'])->firstOrFail();
        $this->assertTrue((bool) $party->is_customer);

        $this->api($key, 'POST', '/customers', ['name' => 'مكرر', 'phone' => '0551234567'])->assertStatus(409)->assertJsonPath('error.code', 'phone_taken')
            ->assertJsonPath('error.param', 'phone');
        $this->api($key, 'POST', '/customers', ['name' => 'x', 'phone' => '12345'])->assertStatus(422)->assertJsonPath('error.param', 'phone');

        $this->api($key, 'PATCH', '/customers/'.$c['id'], ['kind' => 'company', 'vat_number' => '300000000000003'])->assertOk()
            ->assertJsonPath('vat_number', '300000000000003')->assertJsonPath('name', 'سارة التكامل');
        $this->api($key, 'GET', '/customers', ['phone' => '0551234567'])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $c['id']);

        $this->api($key, 'POST', '/customers/'.$c['id'].'/points', ['points' => 300, 'note' => 'تعويض'])->assertCreated()->assertJsonPath('points', 300)
            ->assertJsonPath('points_value', '15.00');
        $this->api($key, 'POST', '/customers/'.$c['id'].'/points', ['points' => -500, 'note' => 'خصم'])->assertStatus(422);
        $this->assertDatabaseHas('loyalty_transactions', ['party_id' => $party->id, 'points' => 300, 'user_id' => $this->owner->id]);
        $this->api($key, 'GET', '/customers/'.$c['id'])->assertOk()->assertJsonPath('loyalty_points', 300)->assertJsonPath('wallet.points', 300);

        // خصمان متزامنان بـ 200 من رصيد 300: كل منهما قرأ الرصيد قبل أن يُحفظ الآخر
        $stale = Party::find($party->id);
        app(\App\Services\Loyalty::class)->adjust(Party::find($party->id), -200, 'خصم أول', $this->owner);
        try {
            app(\App\Services\Loyalty::class)->adjust($stale, -200, 'خصم ثانٍ', $this->owner);
            $this->fail('الخصم الثاني جعل الرصيد سالبًا');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('points', $e->errors());
        }
        $this->assertSame(100, (int) $party->fresh()->loyalty_points);

        // عميل منشأة أخرى (أو مورّد) لا يظهر
        $supplier = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', false)->value('public_id');
        if ($supplier) {
            $this->api($key, 'GET', '/customers/'.$supplier)->assertNotFound();
        }
    }

    public function test_invoice_is_issued_through_sale_service_with_stock_and_payments(): void
    {
        $key = $this->newKey(['sales:write', 'customers:read']);
        $loc = $this->register->location_id;
        $before = $this->qty($loc);
        $customer = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->where('kind', 'individual')->firstOrFail();

        $methods = $this->api($key, 'GET', '/payment-methods')->assertOk()->json();
        $this->assertSame(['cash', 'card', 'transfer', 'credit'], $methods['methods']);
        $bank = collect($methods['accounts'])->firstWhere('type', 'bank');
        $this->assertNotNull($bank);

        $price = (float) $this->product->price;
        $this->api($key, 'POST', '/invoices', [
            'register' => $this->register->public_id, 'customer' => $customer->public_id,
            'items' => [['product' => $this->product->public_id, 'quantity' => 2, 'price' => $price]],
            'payments' => [['method' => 'transfer', 'amount' => 999999, 'account' => $bank['id'], 'reference' => 'TRX-1']],
        ])->assertStatus(422)->assertJsonPath('error.param', 'payments');

        $total = $this->api($key, 'POST', '/invoices', [
            'register' => $this->register->public_id, 'customer' => $customer->public_id,
            'items' => [['product' => $this->product->public_id, 'quantity' => 2, 'price' => $price]],
            'payments' => [['method' => 'cash', 'amount' => 999999]],
        ])->assertCreated()->assertJsonPath('object', 'invoice')->assertJsonPath('kind', 'sale')->assertJsonPath('customer', $customer->public_id)
            ->assertJsonPath('items.0.product', $this->product->public_id)->assertJsonPath('items.0.quantity', 2)->assertJsonPath('payment_status', 'paid')->json();
        $this->assertSame($before - 2, $this->qty($loc));
        $invoice = Invoice::where('public_id', $total['id'])->firstOrFail();
        $this->assertSame($this->owner->id, (int) $invoice->user_id);
        $this->assertSame($this->register->id, (int) $invoice->cash_register_id);
        $this->assertStringContainsString('/i/', $total['url']);

        // التحويل بمبلغ الفاتورة تمامًا (الباقي للنقد فقط)
        $exact = round((float) $invoice->total / 2, 2);
        $this->api($key, 'POST', '/invoices', ['register' => $this->register->public_id, 'items' => [['product' => $this->product->public_id, 'quantity' => 1, 'price' => $price]],
            'payments' => [['method' => 'transfer', 'amount' => $exact, 'account' => $bank['id'], 'reference' => 'TRX-2']]])
            ->assertCreated()->assertJsonPath('payments.0.method', 'transfer')->assertJsonPath('payments.0.account', $bank['id'])->assertJsonPath('payments.0.reference', 'TRX-2');

        // الآجل يحتاج عميلًا، والصندوق والجهاز من المنشأة نفسها
        $this->api($key, 'POST', '/invoices', ['register' => $this->register->public_id, 'items' => [['product' => $this->product->public_id, 'quantity' => 1]],
            'payments' => [['method' => 'credit', 'amount' => 1000]]])->assertStatus(422)->assertJsonPath('error.param', 'payments');
        $this->api($key, 'POST', '/invoices', ['register' => $this->register->public_id, 'items' => [['product' => $this->product->public_id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => 10, 'terminal' => 'nope']]])->assertStatus(422)->assertJsonPath('error.code', 'terminal_missing');
        $this->api($key, 'POST', '/invoices', ['register' => 'nope', 'items' => [['product' => $this->product->public_id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 10]]])->assertNotFound()->assertJsonPath('error.param', 'register');

        $this->api($key, 'GET', '/invoices/'.$total['id'])->assertOk()->assertJsonPath('number', $invoice->number);
        $this->api($key, 'GET', '/invoices', ['customer' => $customer->public_id])->assertOk()->assertJsonFragment(['id' => $total['id']]);
    }

    public function test_orders_enter_online_orders_and_can_be_cancelled(): void
    {
        $key = $this->newKey(['orders:write']);
        $this->api($key, 'POST', '/orders', ['external_id' => 'X', 'customer_name' => 'x', 'customer_phone' => '0550000000', 'fulfilment' => 'pickup',
            'items' => [['product' => $this->product->public_id, 'quantity' => 1]]])->assertStatus(409)->assertJsonPath('error.code', 'store_missing');
        $store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'api-shop', 'name' => 'متجر التكامل', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $body = ['external_id' => 'SHOP-1001', 'external_number' => '1001', 'customer_name' => 'خالد', 'customer_phone' => '0559876543',
            'fulfilment' => 'delivery', 'address' => 'الرياض، حي النخيل', 'delivery_fee' => 15, 'paid' => true,
            'items' => [['product' => $this->product->public_id, 'quantity' => 1, 'price' => 50]]];

        $this->api($key, 'POST', '/orders', ['fulfilment' => 'delivery'] + array_diff_key($body, ['address' => 1]))->assertStatus(422)->assertJsonPath('error.param', 'address');
        $o = $this->api($key, 'POST', '/orders', $body)->assertCreated()->assertJsonPath('object', 'order')->assertJsonPath('status', 'new')
            ->assertJsonPath('source', 'api')->assertJsonPath('external_id', 'SHOP-1001')->assertJsonPath('store', $store->public_id)
            ->assertJsonPath('paid', true)->assertJsonPath('items.0.product', $this->product->public_id)->json();
        $order = OnlineOrder::where('public_id', $o['id'])->firstOrFail();
        $this->assertSame('api', $order->source);
        $this->assertNotNull($order->party_id); // العميل بالجوال
        $this->api($key, 'POST', '/orders', $body)->assertStatus(409)->assertJsonPath('error.code', 'order_exists');

        $this->api($key, 'GET', '/orders', ['source' => 'api'])->assertOk()->assertJsonCount(1, 'data');
        $this->api($key, 'GET', '/orders', ['external_id' => 'SHOP-1001'])->assertOk()->assertJsonPath('data.0.id', $o['id']);
        $this->api($key, 'GET', '/orders/'.$o['id'])->assertOk()->assertJsonPath('customer_phone', '0559876543');

        $this->api($key, 'POST', '/orders/'.$o['id'].'/cancel', [])->assertStatus(422)->assertJsonPath('error.param', 'reason');
        $this->api($key, 'POST', '/orders/'.$o['id'].'/cancel', ['reason' => 'أُلغي في المتجر'])->assertOk()->assertJsonPath('status', 'cancelled');
        $this->api($key, 'POST', '/orders/'.$o['id'].'/cancel', ['reason' => 'مرة أخرى'])->assertStatus(409);

        // طلبات المتجر نفسه تُلغى من مصدرها
        $own = OnlineOrder::where('establishment_id', $this->owner->establishment_id)->whereNull('source')->where('status', 'new')->value('public_id');
        if ($own) {
            $this->api($key, 'POST', '/orders/'.$own.'/cancel', ['reason' => 'x'])->assertStatus(409)->assertJsonPath('error.code', 'order_not_cancellable');
        }
    }

    public function test_financial_accounts_get_public_ids(): void
    {
        $this->assertSame(0, FinancialAccount::whereNull('public_id')->count());
    }
}
