<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\OrderEvent;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\Role;
use App\Models\User;
use App\Platform\ActivityAccess;
use App\Services\BranchChannels;
use App\Services\RegisterSessionService;
use App\Services\RestaurantOrders;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-3928: الطلب الملغي لا يُحضَّر، والإلغاء من المطبخ بسبب، وسجل الطلب، والاسترجاع من صفحة الطلب */
class OrderCancelTimelineTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        ActivityAccess::saveDefaults(false, [], false);
        $this->signupStore([
            'store_name' => 'مطعم السجل', 'owner_name' => 'سالم', 'email' => 'log@food.test', 'phone' => '0501112255',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'log@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->update(['channels' => json_encode(['shop', 'menu'])]);
        BranchChannels::forget();
    }

    private function order(): RestaurantOrder
    {
        $table = DiningTable::where('branch_id', $this->register->branch_id)->orderBy('id')->firstOrFail();
        $this->actingAs($this->owner)->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'dine_in', 'table_id' => $table->id, 'guests' => 2,
            'items' => [['product_id' => $this->burger->id, 'quantity' => 2]]])->assertSessionHasNoErrors();

        return RestaurantOrder::latest('id')->firstOrFail();
    }

    private function feed(): array
    {
        return $this->actingAs($this->owner)->getJson(route('kitchen.feed', ['branch' => $this->register->branch_id]))->assertOk()->json('tickets');
    }

    public function test_a_cancelled_order_leaves_the_kitchen_and_only_its_void_slip_waits_for_acknowledgement(): void
    {
        $order = $this->order();
        $ticket = KitchenTicket::where('restaurant_order_id', $order->id)->firstOrFail();
        $this->postJson(route('kitchen.tickets.update', $ticket))->assertOk()->assertJson(['status' => 'preparing']);

        app(RestaurantOrders::class)->cancel($order, $this->owner, null, 'طلب العميل الإلغاء');

        $this->assertSame(KitchenTicket::CANCELLED, $ticket->fresh()->status);
        $feed = $this->feed();
        $this->assertCount(1, $feed); // تذكرة الإلغاء وحدها، لا التذكرة الأصلية بزر «جاهز»
        $this->assertTrue($feed[0]['void_slip']);
        $this->assertFalse($feed[0]['can_cancel']);
        $this->assertSame('new', $feed[0]['status']);

        $this->postJson($feed[0]['update_url'], ['status' => 'served'])->assertOk(); // «تم الاطلاع»
        $this->assertSame([], array_values(array_filter($this->feed(), fn ($t) => $t['status'] !== 'served')));
        $this->assertTrue(OrderEvent::where(['restaurant_order_id' => $order->id, 'event' => 'kitchen_ack'])->exists());
        $this->assertSame('طلب العميل الإلغاء', OrderEvent::where(['restaurant_order_id' => $order->id, 'event' => 'cancelled'])->value('note'));
    }

    public function test_the_kitchen_cancels_an_order_with_a_reason_and_needs_the_approve_permission(): void
    {
        $order = $this->order();
        $feed = $this->feed();
        $this->assertTrue($feed[0]['can_cancel']);
        $this->assertFalse($feed[0]['void_slip']);

        $cook = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'الطاهي', 'email' => 'cook@log.test', 'password' => 'Secret123', 'role' => 'employee',
            'role_id' => Role::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'المطبخ'])->value('id')]);
        $cook->branches()->attach($this->register->branch_id);
        $this->assertFalse($this->actingAs($cook)->getJson(route('kitchen.feed'))->assertOk()->json('tickets.0.can_cancel')); // الطاهي بلا صلاحية الاعتماد لا يرى الزر
        $this->postJson($feed[0]['cancel_url'], ['reason' => 'تأخر التحضير'])->assertForbidden();

        $this->actingAs($this->owner)->postJson($feed[0]['cancel_url'], [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson($feed[0]['cancel_url'], ['reason' => 'نفد أحد الأصناف'])->assertOk()->assertJsonPath('message', __('رُفض الطلب رقم :n.', ['n' => $order->number])); // تذكرة جديدة = «رفض» (TAS-3929)

        $this->assertSame('cancelled', $order->fresh()->status);
        $event = OrderEvent::where(['restaurant_order_id' => $order->id, 'event' => 'cancelled'])->firstOrFail();
        $this->assertSame('نفد أحد الأصناف', $event->note);
        $this->assertSame($this->owner->id, $event->user_id);
        $this->postJson($feed[0]['cancel_url'], ['reason' => 'مرة ثانية'])->assertStatus(422); // لم يعد مفتوحًا
    }

    public function test_menu_orders_page_cancels_with_a_reason_and_shows_the_order_history(): void
    {
        $order = $this->order();
        $this->get(route('menu-orders.index'))->assertOk()->assertSee('data-menu-cancel', false)->assertSee(route('menu-orders.timeline', $order), false);
        $this->post(route('menu-orders.action', [$order, 'cancel']))->assertSessionHasErrors('reason');
        $this->post(route('menu-orders.action', [$order, 'cancel']), ['reason' => 'طلب مكرر'])->assertSessionHasNoErrors();

        $rows = collect($this->getJson(route('menu-orders.timeline', $order))->assertOk()->json('rows'));
        $titles = $rows->pluck('title');
        $this->assertSame(__('أُنشئ الطلب'), $titles->first());
        $this->assertContains(__('أُرسل إلى المطبخ'), $titles);
        $this->assertContains(__('أُرسل الإلغاء إلى المطبخ'), $titles);
        $cancel = $rows->firstWhere('title', __('أُلغي الطلب'));
        $this->assertSame('طلب مكرر', $cancel['note']);
        $this->assertSame($this->owner->name, $cancel['by']);
    }

    public function test_a_paid_order_offers_a_return_that_opens_the_invoice_credit_note(): void
    {
        DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->update(['channels' => json_encode(['menu']), 'site_type' => 'cloud',
            'menu_ordering' => json_encode(['pickup' => ['on' => true]])]);
        BranchChannels::forget();
        \App\Models\RegisterSession::whereNull('closed_at')->update(['closed_at' => now()]);
        $this->actingAs($this->owner)->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'pickup', 'name' => 'منى', 'phone' => '0551112233',
            'items' => [['product_id' => $this->burger->id, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $order = RestaurantOrder::latest('id')->firstOrFail();
        $this->post(route('menu-orders.action', [$order, 'complete']), ['method' => 'cash'])->assertSessionHas('status');
        $invoice = $order->fresh()->invoice;
        $this->get(route('menu-orders.index', ['tab' => 'paid']))->assertOk()->assertSee(route('invoices.show', [$invoice, 'return' => 1]), false);
        $this->get(route('invoices.show', [$invoice, 'return' => 1]))->assertOk()->assertSee("getElementById('dlg-return').showModal()", false);
    }

    public function test_the_menu_settings_link_is_no_longer_under_sales(): void
    {
        $html = $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->getContent();
        $sales = mb_substr($html, mb_strpos($html, __('المبيعات')), 4000);
        $this->assertStringNotContainsString(route('menu-settings.index'), mb_substr($sales, 0, mb_strpos($sales, __('الطلبات')) ?: 4000));
    }
}
