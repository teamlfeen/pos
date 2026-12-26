<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\RegisterSession;
use App\Models\User;
use App\Services\BranchChannels;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** فاتورة طلب المتجر في فرع بلا محل (TAS-3923): على صندوق القناة الداخلي، بلا وردية، ولا يظهر الصندوق للتاجر */
class ChannelRegisterTest extends TestCase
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
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null]]);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'channel-shop', 'name' => 'متجر القناة', 'is_active' => true, 'pickup' => true, 'delivery' => true,
            'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        // صنف له رصيد بقيده في موقع المتجر، ليبقى فحص الدفاتر متوازنًا
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->where('quantity', '>=', 10)->pluck('product_id'))->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
    }

    /** فروع المنشأة متجر إلكتروني فقط (بعد وضع الطلب، فالاستلام من الفرع يحتاج مقرًا)، وكل الورديات مغلقة: لا صندوق يعمل ولا نقطة بيع */
    private function storeOnly(): void
    {
        DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->update(['channels' => json_encode(['store']), 'site_type' => 'cloud']);
        BranchChannels::forget();
        RegisterSession::whereNull('closed_at')->update(['closed_at' => now()]);
    }

    private function place(string $payment): OnlineOrder
    {
        $this->postJson(route('store.order', $this->store->slug), [
            'name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $payment,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        ])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        if ($payment === 'card') {
            $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'mada'])->assertOk();
            $p = OnlinePayment::where('online_order_id', $order->id)->sole();
            $this->postJson('/payments/simulator/'.$p->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
            $this->get(route('store.pay.result', [$order->public_token, $p->public_id]));
        }

        return $order->fresh();
    }

    public function test_paid_order_in_a_store_only_branch_is_invoiced_without_a_register_or_shift(): void
    {
        $order = $this->place('card');
        $this->storeOnly();
        $this->assertTrue($order->paid_online);

        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()
            ->assertSee('data-channel-invoice', false)->assertSee('تم التسليم وإصدار الفاتورة')
            ->assertDontSee('افتح وردية على صندوق')->assertDontSee('تحصيل في ');
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'complete']))->assertSessionHasNoErrors();

        $invoice = Invoice::where('online_order_id', $order->id)->sole();
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertNull($invoice->register_session_id);
        $this->assertTrue($invoice->cashRegister->is_channel);
        // المدفوع في المتجر على حساب محفظة المدفوعات حتى يُحوَّل
        $wallet = FinancialAccount::where('establishment_id', $order->establishment_id)->where('system_key', 'store_wallet')->sole();
        $this->assertSame($wallet->id, $invoice->payments()->sole()->financial_account_id);
        $this->assertEquals(200.0, (float) $wallet->fresh()->balance);

        // صندوق القناة واحد للفرع ولا يظهر للتاجر في أي قائمة صناديق
        $this->assertSame(1, CashRegister::withoutGlobalScope(CashRegister::CHANNEL)->where('is_channel', true)->count());
        $this->assertFalse(CashRegister::where('is_channel', true)->exists());
        $this->assertNull(CashRegister::find($invoice->cash_register_id));
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk();

        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('accounting:check'), \Illuminate\Support\Facades\Artisan::output());
    }

    public function test_pay_on_pickup_order_collects_the_balance_in_cash_or_by_transfer(): void
    {
        $order = $this->place('on_delivery');
        $second = $this->place('on_delivery');
        $this->storeOnly();
        $this->assertGreaterThan(0, $order->dueOnDelivery());

        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'complete']))->assertSessionHasErrors('method');
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'complete']), ['method' => 'cash'])->assertSessionHasNoErrors();
        $pay = Invoice::where('online_order_id', $order->id)->sole()->payments()->sole();
        $this->assertSame('cash', $pay->method);
        $this->assertSame(CashRegister::channel($order->branch)->cash_account_id, $pay->movement->financial_account_id);

        $bank = FinancialAccount::create(['establishment_id' => $this->owner->establishment_id, 'type' => 'bank', 'name' => 'بنك القناة']);
        $this->actingAs($this->owner)->post(route('online-orders.action', [$second, 'complete']), ['method' => 'transfer', 'financial_account_id' => $bank->id])->assertSessionHasErrors('reference');
        $this->actingAs($this->owner)->post(route('online-orders.action', [$second, 'complete']), ['method' => 'transfer', 'financial_account_id' => $bank->id, 'reference' => 'TR-77'])->assertSessionHasNoErrors();
        $this->assertSame($bank->id, Invoice::where('online_order_id', $second->id)->sole()->payments()->sole()->financial_account_id);

        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('accounting:check'), \Illuminate\Support\Facades\Artisan::output());
    }

    public function test_a_branch_with_a_shop_keeps_collecting_from_the_point_of_sale(): void
    {
        $order = $this->place('on_delivery');
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertDontSee('data-channel-invoice', false)->assertSee('تحصيل في ');
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'complete']), ['method' => 'cash'])->assertSessionHasErrors('order');
        $this->assertFalse(CashRegister::withoutGlobalScope(CashRegister::CHANNEL)->where('is_channel', true)->exists());
    }

    public function test_staff_app_collects_a_store_only_order_on_the_channel_register(): void
    {
        $order = $this->place('card');
        $this->storeOnly();
        $res = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/pos/store-orders/'.$order->public_id)->assertOk();
        $this->assertCount(1, $res->json('data.registers'));
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/store-orders/'.$order->public_id.'/collect', ['cash_register_id' => $res->json('data.registers.0.id')])->assertOk();
        $this->assertTrue(Invoice::where('online_order_id', $order->id)->sole()->cashRegister->is_channel);
    }
}
