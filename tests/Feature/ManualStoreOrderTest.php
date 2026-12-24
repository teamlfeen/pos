<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerDeposit;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\Product;
use App\Models\RegisterSession;
use App\Models\User;
use App\Services\BranchChannels;
use App\Services\OnlineOrderService;
use App\Services\PrepaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «طلب جديد» يدوي في طلبات المتجر (TAS-3924): بمستوى نقطة البيع، ويدخل مراحل المتجر وتصدر فاتورته عند التسليم */
class ManualStoreOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'manual-shop', 'name' => 'متجر الطلبات', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'min_order' => 500, 'delivery_fee' => 15]);
        // صنف له رصيد بقيده في موقع المتجر، ليبقى فحص الدفاتر متوازنًا
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->where('quantity', '>=', 10)->pluck('product_id'))->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null, 'no_discount' => false, 'min_price' => null]);
    }

    private function data(array $more = []): array
    {
        return $more + [
            'online_store_id' => $this->store->id, 'name' => 'خالد سالم', 'phone' => '0551234567', 'fulfilment' => 'pickup', 'payment' => 'later',
            'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'discount' => 10]],
        ];
    }

    public function test_staff_order_with_line_and_order_discounts_enters_the_store_stages_and_is_invoiced_at_its_price(): void
    {
        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data(['order_discount' => 20, 'notes' => 'يتصل قبل الحضور']))->assertRedirect()->assertSessionHas('status');
        $order = OnlineOrder::with('items')->latest('id')->firstOrFail();

        // 2 × 100 − 10 على السطر − 20 على الطلب، ولا يُفرض الحد الأدنى للطلب في المتجر (500)
        $this->assertEquals(170, $order->total);
        $this->assertSame('new', $order->status);
        $this->assertSame($this->owner->id, $order->created_by);
        $this->assertSame('خالد سالم', $order->customer_name);
        $this->assertNotNull($order->party_id);
        $this->assertEquals(30, $order->items->sole()->discount);

        $this->get(route('online-orders.index'))->assertOk()->assertSee($order->number);
        $invoice = app(OnlineOrderService::class)->invoice($order, $this->register, [['method' => 'cash', 'amount' => 170]], $this->owner);
        $this->assertEquals(170, $invoice->total);
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_paying_now_with_several_methods_is_a_customer_deposit_deducted_from_the_order_invoice(): void
    {
        $bank = \App\Models\FinancialAccount::where('establishment_id', $this->owner->establishment_id)->where('type', 'bank')->where('is_active', true)->firstOrFail();
        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data([
            'fulfilment' => 'delivery', 'address' => 'حي النرجس، شارع 12', 'delivery_fee' => 20, 'payment' => 'now',
            'payments' => [['method' => 'cash', 'amount' => 50], ['method' => 'transfer', 'amount' => 30, 'financial_account_id' => $bank->id, 'reference' => 'TR-77']],
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $order = OnlineOrder::latest('id')->firstOrFail();

        $this->assertEquals(210, $order->total); // 190 + توصيل 20 حدده الموظف
        $this->assertEquals(80, $order->deposit_paid);
        $this->assertEquals(130, $order->dueOnDelivery());
        $this->assertSame(2, CustomerDeposit::where('party_id', $order->party_id)->count());

        $invoice = app(OnlineOrderService::class)->invoice($order, $this->register, [['method' => 'cash', 'amount' => 130]], $this->owner);
        $this->assertEquals(210, $invoice->total);
        $this->assertEquals(210, $invoice->paid);
        $this->assertEquals(80, $invoice->payments()->where('method', 'deposit')->sum('amount'));
        $this->assertEquals(0, app(PrepaymentService::class)->available($order->party));
    }

    public function test_fully_paid_order_in_a_store_only_branch_takes_the_payment_on_the_channel_register_and_closes_without_collection(): void
    {
        DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->update(['channels' => json_encode(['store']), 'site_type' => 'cloud']);
        BranchChannels::forget();
        RegisterSession::whereNull('closed_at')->update(['closed_at' => now()]);

        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data(['payment' => 'now', 'payments' => [['method' => 'cash', 'amount' => 190]]]))->assertSessionHasNoErrors();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertTrue($order->settledUpfront());
        $this->assertTrue((bool) CashRegister::withoutGlobalScope(CashRegister::CHANNEL)->find(CustomerDeposit::where('party_id', $order->party_id)->sole()->cash_register_id)->is_channel);

        $this->post(route('online-orders.action', [$order, 'complete']))->assertSessionHas('status');
        $this->assertEquals(190, Invoice::where('online_order_id', $order->id)->sole()->total);
    }

    public function test_payment_link_waits_for_the_customer_to_pay(): void
    {
        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data(['payment' => 'link']))->assertSessionHasErrors('payment');
        $this->assertSame(0, OnlineOrder::count());

        $this->store->update(['addons' => ['store_online_payment', 'store_lfeen_pay'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_lfeen_pay'])->delete();
        $this->post(route('online-orders.store'), $this->data(['payment' => 'link']))->assertRedirect();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertSame('pending_payment', $order->status);
        $this->assertSame('merchant', PayRequest::where('online_order_id', $order->id)->sole()->source);
    }

    public function test_discounts_follow_the_user_limit_and_final_price_products(): void
    {
        $cashier = User::where('email', 'cashier@lfeen.test')->first();
        $cashier->roleModel?->update(['max_discount_percent' => 5]);
        $this->actingAs($cashier)->post(route('online-orders.store'), $this->data(['items' => [['product_id' => $this->product->id, 'quantity' => 1, 'discount' => 20]]]))->assertSessionHasErrors('items');

        $this->product->update(['no_discount' => true]);
        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data())->assertSessionHasErrors('items');
        $this->post(route('online-orders.store'), $this->data(['items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'order_discount' => 5]))->assertSessionHasErrors('order_discount');
        $this->assertSame(0, OnlineOrder::count());
    }

    public function test_preview_prices_like_the_order_and_delivery_needs_an_address(): void
    {
        $this->actingAs($this->owner)->postJson(route('online-orders.manual.preview'), $this->data(['order_discount' => 20, 'fulfilment' => 'delivery']))
            ->assertOk()->assertJsonPath('totals.total', 185)->assertJsonPath('totals.fee', 15)->assertJsonPath('totals.discount', 30);
        $this->post(route('online-orders.store'), $this->data(['fulfilment' => 'delivery']))->assertSessionHasErrors('address');
    }
}
