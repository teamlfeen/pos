<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountTransferService;
use App\Services\OnlineOrderService;
use App\Services\RegisterSessionService;
use App\Services\SaleService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeliveryDriversTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $driver;

    private OnlineStore $store;

    private CashRegister $register;

    private Product $product;

    private OnlineOrderService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->with('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'drv-shop', 'name' => 'متجر', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'delivery_fee' => 10]);
        $this->product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->where('quantity', '>=', 10)->pluck('product_id'))->firstOrFail();
        $this->product->update(['price' => 50, 'tax_rate_id' => null, 'vat_rate' => null]);
        $this->driver = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'ماجد المندوب', 'email' => 'driver@test.sa', 'role' => 'employee',
            'role_id' => Role::where('establishment_id', $this->owner->establishment_id)->where('name', 'مندوب توصيل')->value('id'), 'password' => 'Driver@123', 'phone' => '0550001111']);
        $this->driver->branches()->attach($this->register->branch_id);
        $this->svc = app(OnlineOrderService::class);
    }

    private function outOrder(?int $driverId = null): OnlineOrder
    {
        $o = $this->svc->place($this->store, ['name' => 'هند', 'phone' => '0551234567', 'fulfilment' => 'delivery', 'address' => 'حي الورود',
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]]]);
        $this->svc->accept($o, $this->owner);

        return $this->svc->dispatch($o, $this->owner, $driverId ?? $this->driver->id);
    }

    public function test_dispatch_assigns_a_driver_from_the_branch_and_notifies_them(): void
    {
        $this->assertTrue(OnlineOrderService::drivers($this->owner->establishment_id, $this->register->branch_id)->contains('id', $this->driver->id));
        $order = $this->outOrder();
        $this->assertSame($this->driver->id, $order->driver_id);
        $this->assertNotNull($order->assigned_at);
        $this->assertSame('delivery', $this->driver->notifications()->first()->data['kind']);

        // موظف بدون صلاحية التوصيل ما ينعيّن
        $employee = User::where('email', 'employee@lfeen.test')->first();
        $this->expectException(ValidationException::class);
        $this->svc->assign($order, $this->owner, $employee->id);
    }

    public function test_cash_delivery_goes_to_driver_custody_then_to_the_drawer_on_settlement(): void
    {
        $session = $this->register->openSession;
        $before = app(RegisterSessionService::class)->summary($session)['expected_cash'];
        $a = $this->outOrder();
        $b = $this->outOrder();

        $invoice = $this->svc->deliver($a, $this->driver, 'cash');
        $this->svc->deliver($b, $this->driver, 'cash');
        $a->refresh();
        $this->assertSame('completed', $a->status);
        $this->assertSame($invoice->id, $a->invoice_id);
        $this->assertEquals(110, $invoice->total);
        $this->assertSame('cash', $a->collected_method);
        $this->assertTrue($a->inCustody());
        $custody = FinancialAccount::where('custodian_id', $this->driver->id)->firstOrFail();
        $this->assertEquals(220, $custody->fresh()->balance);
        $mv = CashMovement::where('source_type', 'invoice')->where('source_id', $invoice->id)->first();
        $this->assertSame($custody->id, $mv->financial_account_id);
        $this->assertNull($mv->register_session_id);
        // الدرج ما تغيّر
        $this->assertEquals($before, app(RegisterSessionService::class)->summary($session)['expected_cash']);

        // تسليم طلب واحد للصندوق
        $t = $this->svc->settle($this->driver, $this->register, [$a->id], $this->owner);
        $this->assertEquals(110, $t->amount);
        $this->assertEquals(110, $custody->fresh()->balance);
        $this->assertEquals($before + 110, app(RegisterSessionService::class)->summary($session)['expected_cash']);
        $this->assertFalse($a->fresh()->inCustody());
        $this->assertTrue($b->fresh()->inCustody());
        // ما يتسلّم مرتين
        try {
            $this->svc->settle($this->driver, $this->register, [$a->id], $this->owner);
            $this->fail('settled twice');
        } catch (ValidationException) {
        }

        // إلغاء السند يرجّع الطلب للعهدة
        app(AccountTransferService::class)->cancel($t, $this->owner, 'خطأ');
        $this->assertTrue($a->fresh()->inCustody());
        $this->assertEquals(220, $custody->fresh()->balance);
    }

    public function test_card_delivery_goes_to_the_terminal_and_needs_no_settlement(): void
    {
        $terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->where('is_active', true)->where('integration', '!=', 'integrated')->firstOrFail();
        $order = $this->outOrder();
        $invoice = $this->svc->deliver($order, $this->driver, 'card', $terminal->id);
        $this->assertSame('card', $order->fresh()->collected_method);
        $this->assertFalse($order->fresh()->inCustody());
        $this->assertSame($terminal->id, CashMovement::where('source_type', 'invoice')->where('source_id', $invoice->id)->value('payment_terminal_id'));
        $this->assertNull(FinancialAccount::where('custodian_id', $this->driver->id)->first());
    }

    public function test_delivery_needs_an_open_shift_and_an_assigned_driver(): void
    {
        $o = $this->svc->place($this->store, ['name' => 'هند', 'phone' => '0551234567', 'fulfilment' => 'delivery', 'address' => 'حي الورود', 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]]);
        $this->svc->accept($o, $this->owner);
        $o = $this->svc->dispatch($o, $this->owner);
        $this->assertNull($o->driver_id);
        try {
            $this->svc->deliver($o, $this->owner, 'cash');
            $this->fail('no driver');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('عيّن مندوب', $e->getMessage());
        }
        // متطفل: custody_account_id من الطلب يتجاهل
        $this->assertArrayNotHasKey('custody_account_id', app(SaleService::class)->normalizePayments([['method' => 'cash', 'amount' => 5, 'custody_account_id' => 1]], 5, null)[0]);
    }

    public function test_web_screens_assign_deliver_and_settle(): void
    {
        $order = $this->outOrder();
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertSee('ماجد المندوب')->assertSee('تم التسليم وإصدار الفاتورة');
        $this->post(route('online-orders.action', [$order, 'deliver']), ['method' => 'cash'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('completed', $order->fresh()->status);
        $this->get(route('online-orders.drivers'))->assertOk()->assertSee('ماجد المندوب')->assertSee('110.00');
        $this->post(route('online-orders.drivers.settle', $this->driver), ['cash_register_id' => $this->register->id, 'orders' => [$order->id]])->assertRedirect(route('online-orders.drivers'))->assertSessionHasNoErrors();
        $this->assertNotNull($order->fresh()->driver_settlement_id);
        $this->get(route('online-orders.show', $order))->assertOk()->assertSee('سُلّم للصندوق');
        $this->get(route('reports.show', 'driver-deliveries'))->assertOk()->assertSee('ماجد المندوب')->assertSee('110.00');

        // الكاشير بدون صلاحية التوصيل يقدر يشوف، والموظف بدون بيع لا
        $this->actingAs(User::where('email', 'employee@lfeen.test')->first())->get(route('online-orders.drivers'))->assertForbidden();
    }

    /** فرع بلا محل (TAS-3923): التسليم على صندوق القناة، والعهدة تُستلم إلى نقدية الفرع بلا وردية ولا ذكر للصندوق */
    public function test_store_only_branch_settles_custody_into_the_branch_cash_without_a_shift(): void
    {
        $order = $this->outOrder();
        DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->update(['channels' => json_encode(['store']), 'site_type' => 'cloud']);
        \App\Services\BranchChannels::forget();
        \App\Models\RegisterSession::whereNull('closed_at')->update(['closed_at' => now()]);

        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'deliver']), ['method' => 'cash'])->assertSessionHasNoErrors();
        $channel = CashRegister::channel($order->branch);
        $cash = FinancialAccount::find($channel->cash_account_id);
        $this->get(route('online-orders.drivers'))->assertOk()->assertSee('110.00')->assertSee('value="'.$channel->id.'"', false)->assertSee($cash->name)
            ->assertDontSee('افتح وردية على صندوق')->assertDontSee('نقدية الصندوق');
        $this->post(route('online-orders.drivers.settle', $this->driver), ['cash_register_id' => $this->register->id, 'orders' => [$order->id]])->assertNotFound();
        $this->post(route('online-orders.drivers.settle', $this->driver), ['cash_register_id' => $channel->id, 'orders' => [$order->id]])->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($m) => str_contains($m, $cash->name) && ! str_contains($m, $channel->name));

        $transfer = \App\Models\AccountTransfer::find($order->fresh()->driver_settlement_id);
        $this->assertSame($cash->id, $transfer->to_account_id);
        $this->assertEquals(110.0, (float) $transfer->amount);
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('accounting:check'), \Illuminate\Support\Facades\Artisan::output());
    }

    public function test_driver_app_lists_picks_up_and_delivers(): void
    {
        $o = $this->svc->place($this->store, ['name' => 'هند', 'phone' => '0551234567', 'fulfilment' => 'delivery', 'address' => 'حي الورود', 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]]);
        $this->svc->accept($o, $this->owner);
        $this->svc->assign($o, $this->owner, $this->driver->id);
        Sanctum::actingAs($this->driver);

        $list = $this->getJson('/api/v1/deliveries')->assertOk();
        $this->assertSame($o->number, $list->json('data.0.number'));
        $this->assertTrue($list->json('data.0.can_pickup'));
        $this->assertFalse($list->json('data.0.can_deliver'));
        $this->assertEquals(60, $list->json('data.0.total'));
        $this->assertStringContainsString('google.com/maps', $list->json('data.0.map_url'));

        $this->postJson("/api/v1/deliveries/{$o->public_id}/deliver", ['method' => 'cash'])->assertUnprocessable();
        $this->postJson("/api/v1/deliveries/{$o->public_id}/pickup")->assertOk()->assertJsonPath('data.status', 'out_for_delivery');
        $this->postJson("/api/v1/deliveries/{$o->public_id}/deliver", ['method' => 'card'])->assertUnprocessable()->assertJsonValidationErrors('payment_terminal_id');
        $res = $this->postJson("/api/v1/deliveries/{$o->public_id}/deliver", ['method' => 'cash'])->assertOk();
        $this->assertTrue($res->json('data.in_custody'));
        $this->assertNotNull($res->json('data.invoice.url'));
        $this->assertEquals(60, $this->getJson('/api/v1/deliveries')->json('custody.amount'));

        // طلب مندوب ثاني ما يشوفه، والموظف بدون صلاحية ممنوع
        $other = $this->outOrder($this->driver->id);
        $other->update(['driver_id' => null]);
        $this->getJson("/api/v1/deliveries/{$other->public_id}")->assertNotFound();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('email', 'employee@lfeen.test')->first());
        $this->getJson('/api/v1/deliveries')->assertForbidden();
    }

    public function test_driver_list_puts_orders_on_the_road_first_and_arrival_prepares_a_whatsapp_message(): void
    {
        $waiting = $this->svc->place($this->store, ['name' => 'سلمى', 'phone' => '0559998887', 'fulfilment' => 'delivery', 'address' => 'حي الياسمين', 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]]);
        $this->svc->accept($waiting, $this->owner);
        $this->svc->assign($waiting, $this->owner, $this->driver->id);
        $later = $this->outOrder();
        $first = $this->outOrder();
        $first->update(['out_at' => now()->subMinutes(30)]);
        Sanctum::actingAs($this->driver);

        $list = $this->getJson('/api/v1/deliveries')->assertOk();
        $this->assertSame([$first->id, $later->id, $waiting->id], collect($list->json('data'))->pluck('id')->all());
        $this->assertTrue($list->json('data.0.can_arrive'));

        $this->postJson("/api/v1/deliveries/{$waiting->public_id}/arrived")->assertUnprocessable(); // لسا ما طلع
        $res = $this->postJson("/api/v1/deliveries/{$first->public_id}/arrived")->assertOk();
        $this->assertNotNull($first->fresh()->arrived_at);
        $this->assertFalse($res->json('data.can_arrive'));
        $this->assertStringStartsWith('https://wa.me/966551234567?text=', $res->json('whatsapp_url'));
        $this->assertStringContainsString(rawurlencode($first->number), $res->json('whatsapp_url'));
        $this->get(route('store.track', $first->public_token))->assertOk()->assertSee('وصل المندوب إلى موقعك');

        $later->update(['eta_minutes' => 20, 'out_at' => now()->subMinutes(25)]);
        $this->assertTrue($later->fresh()->isLate());
        $this->actingAs($this->owner)->get(route('online-orders.index', ['status' => 'out_for_delivery']))->assertOk()->assertSee('متأخر');
        $this->actingAs($this->owner)->get(route('online-orders.show', $later))->assertOk()->assertSee('متأخر عن مدة المنطقة');
    }
}
