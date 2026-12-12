<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** رابط الدفع من تطبيق الموظف (TAS-3306): الخيار في إجمالي السلة، والبيع بالرابط، ثم المتابعة حتى تصدر الفاتورة وتُطبع على الجهاز */
class PosPayLinkApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'app-link', 'name' => 'متجر الرابط', 'is_active' => true, 'pickup' => true,
            'addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
    }

    private function items(): array
    {
        return [['product_id' => $this->product->id, 'quantity' => 1]];
    }

    public function test_total_lists_the_link_options_only_when_online_payment_is_enabled(): void
    {
        $link = $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/total', ['cash_register_id' => $this->register->id, 'items' => $this->items()])
            ->assertOk()->json('data.pay_link');
        $this->assertNotEmpty($link['methods']);
        $this->assertSame(['tabby', 'tamara'], array_column($link['later'], 'key'));
        $this->assertContains('whatsapp', array_column($link['send'], 'key'));
        $this->assertNotEmpty($link['minutesOptions']);

        $this->store->update(['addons' => []]);
        $this->assertNull($this->postJson('/api/v1/pos/total', ['cash_register_id' => $this->register->id, 'items' => $this->items()])->assertOk()->json('data.pay_link'));
    }

    public function test_sale_by_link_waits_for_payment_then_returns_the_invoice_with_its_device_receipt(): void
    {
        $before = Invoice::count();
        $data = $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/sales', [
            'cash_register_id' => $this->register->id, 'client_uuid' => '7b0c3f1e-8a52-4d1e-9c4a-2f6b1d3e5a70', 'items' => $this->items(),
            'payments' => [['method' => 'link', 'amount' => 100000]],
            'pay_link' => ['methods' => ['cards'], 'phone' => '0551234567', 'via' => 'qr', 'minutes' => 30],
        ])->assertCreated()->json();
        $req = PayRequest::sole();
        $this->assertTrue($data['pending']);
        $this->assertSame($req->id, $data['pay_request_id']);
        $this->assertStringStartsWith('data:image/', $data['pay_link']['qr']);
        $this->assertSame('qr', $data['sent']['via']);
        $this->assertSame($before, Invoice::count());

        // المحاولة نفسها بعد انقطاع الرد لا تنشئ رابطًا ثانيًا
        $this->postJson('/api/v1/pos/sales', [
            'cash_register_id' => $this->register->id, 'client_uuid' => '7b0c3f1e-8a52-4d1e-9c4a-2f6b1d3e5a70', 'items' => $this->items(),
            'payments' => [['method' => 'link', 'amount' => 100000]], 'pay_link' => ['methods' => ['cards'], 'phone' => '0551234567'],
        ])->assertCreated()->assertJsonPath('pay_request_id', $req->id);
        $this->assertSame(1, PayRequest::count());

        $this->getJson('/api/v1/pos/pay-links/'.$req->id)->assertOk()->assertJsonPath('pending', true)->assertJsonPath('pay_link.state', 'open')->assertJsonPath('invoice', null);
        $this->postJson('/api/v1/pos/pay-links/'.$req->id.'/send', ['via' => 'whatsapp'])->assertOk()->assertJsonPath('pay_link.via', 'whatsapp');
        $this->postJson('/api/v1/pos/pay-links/'.$req->id.'/expiry', ['minutes' => 60])->assertOk();

        // العميل يدفع بمدى من الرابط
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::sole();
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]))->assertRedirect();

        $invoice = Invoice::where('cash_register_id', $this->register->id)->latest('id')->firstOrFail();
        $paid = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/pos/pay-links/'.$req->id)->assertOk()->json();
        $this->assertFalse($paid['pending']);
        $this->assertSame('paid', $paid['pay_link']['state']);
        $this->assertSame([$invoice->number, $invoice->public_id], [$paid['invoice']['number'], $paid['invoice']['key']]);
        $this->assertNotEmpty($paid['invoice']['print']['url']);
    }

    public function test_cancel_and_foreign_links(): void
    {
        $id = $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/sales', [
            'cash_register_id' => $this->register->id, 'items' => $this->items(),
            'payments' => [['method' => 'link', 'amount' => 100000]], 'pay_link' => ['methods' => ['cards'], 'phone' => '0551234567'],
        ])->assertCreated()->json('pay_request_id');
        $this->postJson('/api/v1/pos/pay-links/'.$id.'/cancel')->assertOk()->assertJsonPath('pay_link.state', 'cancelled');
        $this->postJson('/api/v1/pos/pay-links/'.$id.'/send', ['via' => 'whatsapp'])->assertUnprocessable();

        // رابط على صندوق لا يصل إليه الموظف
        $other = User::factory()->create();
        $this->actingAs($other, 'sanctum')->getJson('/api/v1/pos/pay-links/'.$id)->assertNotFound();
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/pos/pay-links/999999')->assertNotFound();
    }
}
