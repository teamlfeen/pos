<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\KitchenTicket;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Models\User;
use App\Services\MenuOrdering;
use App\Services\OrderTimeline;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-3935: طلب المنيو منشئه العميل والقناة لا من قبِله، والقبول التلقائي أو اليدوي لكل فرع */
class MenuOrderOriginTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->signupStore([
            'store_name' => 'مطعم المصدر', 'owner_name' => 'ميهاد', 'email' => 'origin@food.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'origin@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->register->openSession || app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function enable(array $ordering): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->register->branch), ['ordering' => $ordering])->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function order(array $data)
    {
        return $this->postJson(route('branch.menu.order', $this->register->branch->menu_token), $data + ['items' => [['product_id' => $this->burger->id, 'quantity' => 2]]]);
    }

    private function titles(RestaurantOrder $order): array
    {
        return array_column(OrderTimeline::restaurant($order->fresh()), 'by', 'title');
    }

    public function test_a_manually_accepted_menu_order_starts_with_the_customer_and_names_who_accepted_it(): void
    {
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 15]]);
        $this->assertSame('manual', MenuOrdering::acceptMode($this->register->branch->fresh())); // الافتراضي كما كان
        $this->order(['method' => 'pickup', 'name' => 'شهد', 'phone' => '0530731034'])->assertCreated();
        $req = TableRequest::sole();
        $this->assertSame('pending', $req->status);
        $this->assertNull($req->restaurant_order_id);

        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk();
        $order = RestaurantOrder::findOrFail($req->fresh()->restaurant_order_id);
        $rows = OrderTimeline::restaurant($order);
        $this->assertSame(__('طلبه العميل :name من :channel', ['name' => 'شهد', 'channel' => __('المنيو')]), $rows[0]['title']);
        $this->assertNull($rows[0]['by']);
        $titles = $this->titles($order);
        $this->assertSame('ميهاد', $titles[__('قبله')]);
        $this->assertArrayNotHasKey(__('أُنشئ الطلب'), $titles); // من قبِله ليس منشئه

        // قائمة الطلبات: القناة لا اسم الموظف
        $this->get(route('menu-orders.index'))->assertOk()->assertSee(__('طلبه العميل، وقبله :name', ['name' => 'ميهاد']));
        $this->assertSame(__('المنيو'), $order->fresh()->sender('ميهاد')); // وتذكرة المطبخ (TAS-3934)
    }

    public function test_auto_accept_sends_the_order_to_the_kitchen_with_no_staff_and_the_setting_is_saved(): void
    {
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 15], 'accept' => 'auto']);
        $branch = $this->register->branch->fresh();
        $this->assertSame('auto', MenuOrdering::acceptMode($branch));
        $this->actingAs($this->owner)->get(route('menu-settings.index', ['branch' => $branch->id]))->assertOk()->assertSee('data-accept-mode', false)->assertSee(__('تلقائيًا فور وصول الطلب'));
        auth()->logout();

        $this->order(['method' => 'pickup', 'name' => 'شهد', 'phone' => '0530731034'])->assertCreated();
        $req = TableRequest::sole();
        $this->assertSame('accepted', $req->status);
        $this->assertNull($req->handled_by);
        $order = RestaurantOrder::findOrFail($req->restaurant_order_id);
        $this->assertNull($order->user_id);
        $this->assertTrue(KitchenTicket::where('restaurant_order_id', $order->id)->exists());
        $titles = $this->titles($order);
        $this->assertArrayHasKey(__('قُبل تلقائيًا'), $titles);
        $this->assertNull($titles[__('قُبل تلقائيًا')]);
        $this->assertArrayHasKey(__('طلبه العميل :name من :channel', ['name' => 'شهد', 'channel' => __('المنيو')]), $titles);
    }

    public function test_a_card_paid_order_is_auto_accepted_only_after_the_payment_and_is_marked_paid(): void
    {
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'pay-menu', 'name' => 'حساب الدفع', 'is_active' => false, 'payment_only' => true, 'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 15], 'accept' => 'auto']);

        $this->order(['method' => 'pickup', 'name' => 'شهد', 'phone' => '0530731034', 'pay' => 'cards'])->assertCreated();
        $this->assertNull(TableRequest::sole()->restaurant_order_id); // لا يُقبل قبل الدفع
        $pay = PayRequest::sole();
        $this->post(route('store.lfeen.start', $pay->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::where('pay_request_id', $pay->id)->latest('id')->firstOrFail();
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$pay->token, $p->public_id]))->assertRedirect();

        $req = TableRequest::sole();
        $this->assertSame('accepted', $req->status);
        $order = RestaurantOrder::findOrFail($req->restaurant_order_id);
        $rows = OrderTimeline::restaurant($order);
        $this->assertSame(__('مدفوع إلكترونيًا'), $rows[0]['note']);
        $this->assertTrue(KitchenTicket::where('restaurant_order_id', $order->id)->exists());
    }

    /** لوحة المتابعة: بانتظار القبول، ثم في المطبخ، ثم جاهز، ثم بانتظار التسليم، والمتأخر في عموده */
    public function test_the_order_board_follows_each_order_through_its_stages(): void
    {
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 15]]);
        $this->order(['method' => 'pickup', 'name' => 'شهد', 'phone' => '0530731034'])->assertCreated();
        $req = TableRequest::sole();
        $this->actingAs($this->owner);
        // المتابعة صفحة مستقلة (TAS-3941): لها رابط في القائمة، وصفحة الطلبات بلا تبويبها، والرابط القديم يحوّل إليها
        $this->get(route('menu-orders.tracking'))->assertOk()->assertSee('data-order-board', false)->assertSee(__('بانتظار التسليم'))->assertSee('mo-history', false)
            ->assertSee('menu-orders?tab=pending', false);
        $this->get(route('menu-orders.index', ['tab' => 'board']))->assertRedirect(route('menu-orders.tracking'));
        $this->get(route('menu-orders.index'))->assertOk()->assertDontSee('data-order-board', false)->assertSee(route('menu-orders.tracking'), false);
        $board = fn () => $this->getJson(route('menu-orders.board'))->assertOk()->json();
        $b = $board();
        $this->assertSame(1, $b['counts']['pending']);
        $this->assertSame('شهد', $b['stages']['pending'][0]['customer']);

        $this->travel(6)->minutes(); // أكثر من مهلة القبول
        $this->assertSame(1, $board()['counts']['late']);

        $this->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk();
        $order = RestaurantOrder::findOrFail($req->fresh()->restaurant_order_id);
        $mine = fn ($stage) => collect($board()['stages'][$stage])->firstWhere('number', $order->number);
        $this->assertNotNull($mine('kitchen'));
        $this->assertSame(__('المنيو'), $mine('kitchen')['channel']);

        $this->travel(16)->minutes(); // أطول من مدة التحضير (15)
        $this->assertSame(__('في المطبخ'), $mine('late')['stage_label']);

        $ticket = KitchenTicket::where('restaurant_order_id', $order->id)->firstOrFail();
        app(\App\Services\RestaurantOrders::class)->advance($ticket, 'ready', $this->owner);
        $this->assertNotNull($mine('ready'));
        app(\App\Services\RestaurantOrders::class)->advance($ticket->fresh(), 'served', $this->owner);
        $this->assertNotNull($mine('delivery'));
    }
}
