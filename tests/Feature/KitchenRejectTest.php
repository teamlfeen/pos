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

/** TAS-3929: رفض الطلب الجديد من شاشة المطبخ، والمدفوع منه يُرد بمرتجع كامل من فاتورته */
class KitchenRejectTest extends TestCase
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
            'store_name' => 'مطعم الرفض', 'owner_name' => 'سالم', 'email' => 'reject@food.test', 'phone' => '0501112266',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'reject@food.test')->first();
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

    public function test_the_kitchen_rejects_a_new_open_order(): void
    {
        $order = $this->order();
        $feed = $this->feed();
        $this->assertSame('new', $feed[0]['status']);
        $this->assertFalse($feed[0]['paid']);
        $this->postJson($feed[0]['cancel_url'], ['reason' => 'نفد أحد الأصناف'])->assertOk()->assertJsonPath('message', __('رُفض الطلب رقم :n.', ['n' => $order->number]))->assertJsonPath('return_url', null);
        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_the_kitchen_rejects_a_paid_order_and_opens_a_full_return_of_its_invoice(): void
    {
        DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->update(['channels' => json_encode(['menu']), 'site_type' => 'cloud',
            'menu_ordering' => json_encode(['pickup' => ['on' => true]])]);
        BranchChannels::forget();
        $this->actingAs($this->owner)->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'pickup', 'name' => 'منى', 'phone' => '0551112233',
            'items' => [['product_id' => $this->burger->id, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $order = RestaurantOrder::latest('id')->firstOrFail();
        $this->post(route('menu-orders.action', [$order, 'complete']), ['method' => 'cash'])->assertSessionHas('status');
        $order->refresh();
        $this->assertSame('paid', $order->status);
        $invoice = $order->invoice;

        $feed = $this->feed();
        $this->assertCount(1, $feed);
        $this->assertTrue($feed[0]['paid']);
        $this->assertTrue($feed[0]['can_cancel']); // المدفوع يُرفض أيضًا (كان الزر مخفيًا عنه)

        $res = $this->postJson($feed[0]['cancel_url'], ['reason' => 'خطأ في الطلب'])->assertOk()
            ->assertJsonPath('message', __('رُفض الطلب رقم :n. أصدر مرتجع الفاتورة :inv لرد المبلغ.', ['n' => $order->number, 'inv' => $invoice->number]));
        $url = $res->json('return_url');
        $this->assertStringContainsString('all=1', $url);

        $this->assertSame('paid', $order->fresh()->status); // الفاتورة صادرة: يُرد المبلغ بالمرتجع لا بإلغاء الطلب
        $this->assertSame([], $this->feed()); // خرج من المطبخ
        $this->assertSame(__('من المطبخ: :reason', ['reason' => 'خطأ في الطلب']), OrderEvent::where(['restaurant_order_id' => $order->id, 'event' => 'rejected'])->value('note'));

        // صفحة الفاتورة تفتح المرتجع بكل الكمية وبالسبب
        $this->get($url)->assertOk()->assertSee("getElementById('dlg-return').showModal()", false)
            ->assertSee('max="2" step="any" value="2"', false)->assertSee(__('رفضه المطبخ: :reason', ['reason' => 'خطأ في الطلب']), false);

        $this->postJson($feed[0]['cancel_url'], ['reason' => 'مرة ثانية'])->assertStatus(422); // لم يعد في المطبخ

        // فرع بلا محل: المرتجع من صندوق القناة بلا وردية، كما صدرت الفاتورة منه
        \App\Models\RegisterSession::whereNull('closed_at')->update(['closed_at' => now()]);
        $channel = CashRegister::channel($this->register->branch);
        $this->get($url)->assertSee('value="'.$channel->id.'"', false)->assertDontSee(__('لا يوجد صندوق بوردية مفتوحة في الفرع'));
        $this->post(route('invoices.returns', $invoice), ['cash_register_id' => $channel->id, 'items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 2]],
            'refund' => ['method' => 'cash'], 'reason' => 'رفضه المطبخ'])->assertSessionHasNoErrors();
        $note = \App\Models\Invoice::where(['original_invoice_id' => $invoice->id, 'kind' => 'credit_note'])->firstOrFail();
        $this->assertEquals((float) $invoice->total, (float) $note->total);
        $this->assertNull($note->register_session_id);
    }

    public function test_a_ticket_older_than_a_day_shows_its_fixed_time_not_a_growing_duration(): void
    {
        $this->actingAs($this->owner)->get(route('kitchen.index'))->assertOk()->assertSee('return s < 86400 ? duration(s) : stamp(iso);', false)->assertSee('el.textContent = age(el.dataset.at)', false);
    }

    public function test_every_ticket_carries_its_invoice_or_menu_number_and_its_order_and_update_dates(): void
    {
        $order = $this->order();
        \App\Models\TableRequest::create(['establishment_id' => $order->establishment_id, 'branch_id' => $order->branch_id, 'dining_table_id' => $order->dining_table_id,
            'kind' => 'order', 'service' => 'dine_in', 'status' => 'accepted', 'restaurant_order_id' => $order->id, 'items' => []]);
        $ref = \App\Support\MenuReceipt::ref($order->menuRequest()->firstOrFail());
        $t = $this->feed()[0];
        $this->assertSame([[__('طلب المنيو'), $ref]], $t['refs']);
        $this->assertSame($order->created_at->toIso8601String(), $t['ordered_at']);
        $this->assertNotEmpty($t['updated_at']);
        $this->get(route('kitchen.index'))->assertSee('data-ticket-meta', false);

        // بعد الدفع: رقم الفاتورة مع رقم طلب المنيو، وآخر تحديث يتقدّم
        $this->travel(5)->minutes();
        DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->update(['channels' => json_encode(['menu']), 'site_type' => 'cloud']);
        BranchChannels::forget();
        \App\Models\RegisterSession::whereNull('closed_at')->update(['closed_at' => now()]);
        $this->post(route('menu-orders.action', [$order, 'complete']), ['method' => 'cash'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertNotNull($order->invoice_id);
        $t = $this->feed()[0];
        $this->assertSame([[__('الفاتورة'), $order->invoice->number], [__('طلب المنيو'), $ref]], $t['refs']);
        $this->assertGreaterThan($t['ordered_at'], $t['updated_at']);
        $ticket = KitchenTicket::where('restaurant_order_id', $order->id)->firstOrFail();
        $tz = config('app.display_timezone');
        $this->get(route('restaurant.tickets.print', $ticket))->assertOk()->assertSee($ref)->assertSee(__('تاريخ الطلب'))
            ->assertSee($order->created_at->timezone($tz)->format('d/m/Y H:i:s'))->assertSee($order->lastUpdate($ticket)->timezone($tz)->format('d/m/Y H:i:s'));
    }

    /** TAS-3934: جهة الطلب بتسميتها على التذكرة */
    public function test_the_ticket_names_who_sent_the_order(): void
    {
        $order = $this->order();
        $this->assertSame(__('الكاشير: :name', ['name' => 'سالم']), $this->feed()[0]['by']);

        \App\Models\TableRequest::create(['establishment_id' => $order->establishment_id, 'branch_id' => $order->branch_id, 'dining_table_id' => $order->dining_table_id,
            'kind' => 'order', 'service' => 'dine_in', 'status' => 'accepted', 'restaurant_order_id' => $order->id, 'items' => []]);
        $this->assertSame(__('المنيو'), $this->feed()[0]['by']);

        $order->online_order_id = 999999; // بلا حفظ: يكفي لمعرفة الجهة
        $this->assertSame(__('المتجر الإلكتروني'), $order->sender('سالم'));
    }

    /** TAS-3934: تذاكر الطلبات المدفوعة من يوم سابق تُفصل في «من أيام سابقة» وتُغلق «قُدّم» دفعة واحدة، ورفضها ينبّه إلى أنها قد تكون سُلّمت */
    public function test_paid_tickets_from_a_previous_day_are_set_apart_and_closed_together(): void
    {
        DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->update(['channels' => json_encode(['menu']), 'site_type' => 'cloud',
            'menu_ordering' => json_encode(['pickup' => ['on' => true]])]);
        BranchChannels::forget();
        $place = function () {
            $this->actingAs($this->owner)->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'pickup', 'name' => 'منى', 'phone' => '0551112233',
                'items' => [['product_id' => $this->burger->id, 'quantity' => 1]]])->assertSessionHasNoErrors();

            return RestaurantOrder::latest('id')->firstOrFail();
        };
        $old = $place();
        $this->post(route('menu-orders.action', [$old, 'complete']), ['method' => 'cash'])->assertSessionHasNoErrors();
        $old->refresh();
        $this->assertSame('paid', $old->status);
        $this->assertFalse($this->feed()[0]['stale']); // اليوم نفسه: في طابور اليوم

        $this->travel(1)->days();
        $open = $place(); // طلب مفتوح جديد لا يُفصل
        $feed = collect($this->feed())->keyBy(fn ($t) => $t['paid'] ? 'old' : 'open'); // الرقم اليومي يبدأ من جديد
        $this->assertTrue($feed['old']['stale']);
        $this->assertFalse($feed['open']['stale']);
        $this->get(route('kitchen.index'))->assertOk()->assertSee('id="kStale"', false)->assertSee(__('من أيام سابقة'))->assertSee('id="kCxWarn"', false);

        $this->postJson(route('kitchen.stale.close'), ['branch' => $this->register->branch_id])->assertOk()->assertJsonPath('closed', 1);
        $this->assertSame('served', KitchenTicket::where('restaurant_order_id', $old->id)->value('status'));
        $this->assertSame('new', KitchenTicket::where('restaurant_order_id', $open->id)->value('status')); // طابور اليوم كما هو
        $this->assertTrue(OrderEvent::where(['restaurant_order_id' => $old->id, 'event' => 'kitchen_served', 'user_id' => $this->owner->id])->exists());
        $this->assertSame('paid', $old->fresh()->status); // لا مرتجع ولا إلغاء
        $this->postJson(route('kitchen.stale.close'), ['branch' => $this->register->branch_id])->assertOk()->assertJsonPath('closed', 0);

        // موظف بلا صلاحية المطبخ لا يغلقها
        $cashier = User::factory()->create(['establishment_id' => $this->owner->establishment_id]);
        $this->actingAs($cashier)->postJson(route('kitchen.stale.close'), ['branch' => $this->register->branch_id])->assertForbidden();
    }

    /** TAS-3934: تلميح بأن التصنيفات الجاهزة («مفرزن»، «جاهز») تُضبط على «لا تُرسل إلى المطبخ» */
    public function test_ready_made_categories_are_suggested_to_skip_the_kitchen(): void
    {
        $est = $this->owner->establishment_id;
        $frozen = \App\Models\Category::create(['establishment_id' => $est, 'name' => 'بكجات مفرزن']);
        \App\Models\Category::create(['establishment_id' => $est, 'name' => 'وجبات اليوم']);
        $this->actingAs($this->owner)->get(route('restaurant.stations.index'))->assertOk()->assertSee('data-ready-hint', false)->assertSee(__('مقترح'))->assertSee('بكجات مفرزن');

        $frozen->forceFill(['skip_kitchen' => true])->save();
        $this->get(route('restaurant.stations.index'))->assertOk()->assertDontSee('data-ready-hint', false);
    }
}
