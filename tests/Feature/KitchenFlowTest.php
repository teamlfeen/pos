<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\Role;
use App\Models\TableRequest;
use App\Models\User;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** طريقة وصول الطلب إلى المطبخ لكل فرع (TAS-2969): طباعة واحدة، ويدوي، ومباشر للطابعة، وشاشة المطبخ */
class KitchenFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $waiter;

    private CashRegister $register;

    private Product $grill;

    private Product $coffee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الاختبار', 'owner_name' => 'سالم', 'email' => 'flow@food.test', 'phone' => '0501112244',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        auth()->logout();
        $this->owner = User::where('email', 'flow@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $est = $this->owner->establishment_id;
        foreach ([['G1', 'مشويات مشكلة', 'لحوم'], ['C1', 'قهوة', 'مشروبات']] as [$sku, $name, $cat]) {
            $this->actingAs($this->owner)->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'type' => 'service', 'unit' => 'حبة', 'price' => 20, 'is_active' => 1])->assertSessionHasNoErrors();
            Product::where(['establishment_id' => $est, 'sku' => $sku])->firstOrFail()->update(['category_id' => Category::create(['establishment_id' => $est, 'name' => $cat])->id]);
        }
        [$this->grill, $this->coffee] = [Product::where(['establishment_id' => $est, 'sku' => 'G1'])->first(), Product::where(['establishment_id' => $est, 'sku' => 'C1'])->first()];
        // قسمان: المشويات والمشروبات
        $this->actingAs($this->owner)->post(route('restaurant.stations.store'), ['name' => 'المشويات', 'categories' => [$this->grill->category_id]])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('restaurant.stations.store'), ['name' => 'المشروبات', 'categories' => [$this->coffee->category_id]])->assertSessionHasNoErrors();
        $this->waiter = User::create(['establishment_id' => $est, 'name' => 'النادل', 'email' => 'waiter@food.test', 'password' => 'Secret123', 'role' => 'employee',
            'role_id' => Role::where(['establishment_id' => $est, 'name' => 'كاشير'])->value('id')]);
        $this->waiter->branches()->attach($this->register->branch_id);
        auth()->logout();
    }

    private function flow(string $flow): void
    {
        $this->actingAs($this->owner)->put(route('restaurant.stations.flow'), ['flow' => [$this->register->branch_id => $flow]])->assertSessionHasNoErrors();
        $this->assertSame($flow, Branch::find($this->register->branch_id)->kitchen_flow);
    }

    private function table(int $n = 1): DiningTable
    {
        return DiningTable::where(['branch_id' => $this->register->branch_id, 'name' => 'طاولة '.$n])->firstOrFail();
    }

    private function items(int $grill = 1, int $coffee = 1): array
    {
        return array_values(array_filter([
            $grill ? ['product_id' => $this->grill->id, 'quantity' => $grill] : null,
            $coffee ? ['product_id' => $this->coffee->id, 'quantity' => $coffee] : null,
        ]));
    }

    private function cashierSend(array $items, ?RestaurantOrder $order = null): TestResponse
    {
        $body = ['cash_register_id' => $this->register->id, 'service' => 'dine_in', 'table_id' => $order?->dining_table_id ?? $this->table()->id, 'items' => $items, 'total' => 0];

        return $order
            ? $this->actingAs($this->owner)->putJson(route('restaurant.orders.update', $order), $body + ['revision' => $order->revision])
            : $this->actingAs($this->owner)->postJson(route('restaurant.orders.store'), $body);
    }

    private function waiterSend(array $items, ?RestaurantOrder $order = null): TestResponse
    {
        Sanctum::actingAs($this->waiter);
        $body = ['cash_register_id' => $this->register->id, 'service' => 'dine_in', 'table_id' => $order?->dining_table_id ?? $this->table(2)->id, 'items' => $items];

        return $order
            ? $this->postJson('/api/v1/restaurant/orders/'.$order->public_id, $body + ['revision' => $order->revision])
            : $this->postJson('/api/v1/restaurant/orders', $body);
    }

    private function tickets()
    {
        return KitchenTicket::where('branch_id', $this->register->branch_id);
    }

    public function test_the_setting_lists_restaurant_branches_and_keeps_the_old_behaviour_by_default(): void
    {
        $this->assertNull(Branch::find($this->register->branch_id)->kitchen_flow);
        $this->actingAs($this->owner)->get(route('restaurant.stations.index'))->assertOk()
            ->assertSee('طريقة وصول الطلب إلى المطبخ')->assertSee('طباعة واحدة عند الكاشير')->assertSee('يدوي من الكاشير')
            ->assertSee('إرسال مباشر لطابعة كل قسم')->assertSee('name="flow['.$this->register->branch_id.']" value="screen" class="mt-0.5 shrink-0" checked', false);
        $this->actingAs($this->owner)->put(route('restaurant.stations.flow'), ['flow' => [$this->register->branch_id => 'fax']])->assertSessionHasErrors('flow.'.$this->register->branch_id);

        // فرع منشأة أخرى لا يتغير
        $other = Branch::where('establishment_id', '!=', $this->owner->establishment_id)->firstOrFail();
        $this->actingAs($this->owner)->put(route('restaurant.stations.flow'), ['flow' => [$other->id => 'single']])->assertSessionHasNoErrors();
        $this->assertNull($other->fresh()->kitchen_flow);

        // الافتراضي «شاشة المطبخ»: تذكرة لكل قسم، والكاشير يطبع حسب جهازه
        $this->cashierSend($this->items())->assertCreated()->assertJsonPath('kitchen_print', 'device')->assertJsonCount(2, 'ticket_urls');
        $this->assertSame(2, $this->tickets()->count());
    }

    public function test_single_print_makes_one_ticket_printed_at_the_cashier_and_waiter_orders_wait(): void
    {
        $this->flow('single');
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('\\u0022flow\\u0022:\\u0022single\\u0022', false);

        $this->cashierSend($this->items(2, 1))->assertCreated()->assertJsonPath('kitchen_print', 'always')->assertJsonCount(1, 'ticket_urls');
        $t = $this->tickets()->sole();
        $this->assertNull($t->kitchen_station_id);
        $this->assertCount(2, $t->items);

        // النادل: يُحفظ الطلب ولا يصل المطبخ حتى يرسله الكاشير
        $res = $this->waiterSend($this->items(1, 0))->assertCreated()->assertJsonPath('order.waiting', true)->assertJsonCount(0, 'ticket_urls');
        $order = RestaurantOrder::findOrFail($res->json('order.id'));
        $this->assertSame(1, $this->tickets()->count());
        $this->assertFalse((bool) $order->held);
        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertOk()->assertJsonFragment(['id' => $order->id, 'waiting' => true]);
    }

    public function test_manual_sends_only_from_the_cashier_with_a_ticket_per_section(): void
    {
        $this->flow('manual');
        $this->cashierSend($this->items())->assertCreated()->assertJsonPath('kitchen_print', 'device')->assertJsonCount(2, 'ticket_urls');
        $this->assertSame(2, $this->tickets()->whereNotNull('kitchen_station_id')->count());

        // النادل يفتح الطلب ويضيف إليه: ما وصل يبقى، والجديد ينتظر الكاشير
        $res = $this->waiterSend($this->items(1, 0))->assertCreated();
        $order = RestaurantOrder::findOrFail($res->json('order.id'));
        $order = RestaurantOrder::findOrFail($this->waiterSend($this->items(2, 1), $order)->assertOk()->assertJsonPath('order.waiting', true)->json('order.id'));
        $this->assertSame(2, $this->tickets()->count());
        $this->assertEquals(0, collect($order->items)->sum('sent'));

        // إنقاص ما وصل المطبخ من النادل مرفوض في هذه الطريقة
        $this->cashierSend($this->items(1, 0), $order)->assertOk(); // الكاشير يرسل (ويحذف القهوة قبل وصولها)
        $order->refresh();
        $this->assertSame(3, $this->tickets()->count());
        $this->assertFalse($order->awaitsCashier());
        $this->waiterSend([], $order)->assertStatus(422);
        $this->waiterSend($this->items(0, 1), $order)->assertStatus(422)->assertJsonValidationErrors('items');

        // الكاشير يرسل الفرق وحده: ما أضافه النادل
        $order = RestaurantOrder::findOrFail($this->waiterSend($this->items(1, 1), $order)->assertOk()->json('order.id'));
        $this->assertTrue($order->awaitsCashier());
        $this->cashierSend($this->items(1, 1), $order)->assertOk()->assertJsonCount(1, 'ticket_urls');
        $last = $this->tickets()->latest('id')->first();
        $this->assertSame([['name' => 'قهوة', 'qty' => 1.0]], array_map(fn ($i) => ['name' => $i['name'], 'qty' => (float) $i['qty']], $last->items));
    }

    public function test_manual_keeps_guest_qr_orders_for_the_cashier_even_in_direct_mode(): void
    {
        $this->flow('manual');
        auth()->logout();
        $t = $this->table(4);
        $this->get('/t/'.$t->qr_token)->assertOk()->assertDontSee('يصل طلبك إلى المطبخ مباشرة');
        $id = $this->postJson(route('table.order', $t->qr_token), ['items' => [['product_id' => $this->coffee->id, 'quantity' => 1]]])->assertCreated()->json('id');
        $this->assertSame('pending', TableRequest::findOrFail($id)->status);
        $this->assertSame(0, $this->tickets()->count());

        // النادل يقبله من التطبيق: يُضاف إلى طلب الطاولة وينتظر الكاشير
        Sanctum::actingAs($this->waiter);
        $this->postJson('/api/v1/restaurant/requests/'.TableRequest::findOrFail($id)->public_id.'/accept', ['register' => $this->register->id])->assertOk()->assertJsonPath('order.waiting', true);
        $this->assertSame(0, $this->tickets()->count());
    }

    public function test_printer_sends_straight_away_and_the_cashier_does_not_print(): void
    {
        $this->flow('printer');
        $this->cashierSend($this->items())->assertCreated()->assertJsonPath('kitchen_print', 'none')->assertJsonCount(2, 'ticket_urls');
        $this->waiterSend($this->items(1, 0))->assertCreated()->assertJsonPath('order.waiting', false);
        $this->assertSame(3, $this->tickets()->count());
        // جهاز القسم يطبع تلقائيًا ما لم يُطفئها
        $this->actingAs($this->owner)->get(route('kitchen.index'))->assertOk()->assertSee('?? "on"', false);
    }

    public function test_screen_sends_straight_away_and_kitchen_auto_print_stays_off(): void
    {
        $this->flow('screen');
        $this->waiterSend($this->items())->assertCreated()->assertJsonPath('order.waiting', false);
        $this->assertSame(2, $this->tickets()->count());
        $this->actingAs($this->owner)->get(route('kitchen.index'))->assertOk()->assertSee('?? "off"', false);
        $this->actingAs($this->owner)->get(route('kitchen.feed', ['branch' => $this->register->branch_id]))->assertOk()->assertJsonCount(2, 'tickets');
    }

    public function test_the_merchant_chooses_one_combined_ticket_with_station_headings_instead_of_a_ticket_per_station(): void
    {
        $b = $this->register->branch_id;
        $this->actingAs($this->owner)->get(route('restaurant.stations.index'))->assertOk()->assertSee('تذكرة التحضير')
            ->assertSee('name="ticket['.$b.']" value="split" class="mt-0.5 shrink-0" checked', false)->assertSee('تذكرة واحدة مجمّعة');
        $this->actingAs($this->owner)->put(route('restaurant.stations.flow'), ['flow' => [$b => 'screen'], 'ticket' => [$b => 'mixed']])->assertSessionHasErrors('ticket.'.$b);
        $this->actingAs($this->owner)->put(route('restaurant.stations.flow'), ['flow' => [$b => 'screen'], 'ticket' => [$b => 'combined']])->assertSessionHasNoErrors();
        $this->assertSame('combined', Branch::find($b)->kitchen_ticket);

        // الكاشير والنادل: تذكرة واحدة للمطبخ العام، وأصنافها بترتيب الأقسام تحت أسمائها
        $this->cashierSend($this->items(2, 1))->assertCreated()->assertJsonCount(1, 'ticket_urls')->assertJsonCount(1, 'ticket_keys');
        $t = $this->tickets()->sole();
        $this->assertNull($t->kitchen_station_id);
        $this->assertSame([['مشويات مشكلة', 'المشويات'], ['قهوة', 'المشروبات']], array_map(fn ($i) => [$i['name'], $i['station']], $t->items));
        $this->waiterSend($this->items(1, 1))->assertCreated()->assertJsonCount(1, 'ticket_urls');
        $this->assertSame(2, $this->tickets()->count());

        // الطباعة والشاشة تعرضان عنوان كل قسم فوق أصنافه
        $this->actingAs($this->owner)->get(route('restaurant.tickets.print', $t))->assertOk()
            ->assertSeeInOrder(['<tr class="sec"><td colspan="2"><span>المشويات</span>', 'مشويات مشكلة', '<tr class="sec"><td colspan="2"><span>المشروبات</span>', 'قهوة'], false);
        $this->actingAs($this->owner)->getJson(route('kitchen.feed', ['branch' => $b]))->assertOk()->assertJsonFragment(['name' => 'قهوة', 'station' => 'المشروبات']);

        // قسم واحد في الإرسال: بلا عناوين
        $order = RestaurantOrder::findOrFail($t->restaurant_order_id);
        $this->cashierSend($this->items(3, 1), $order->fresh())->assertOk()->assertJsonCount(1, 'ticket_urls');
        $this->assertArrayNotHasKey('station', $this->tickets()->latest('id')->first()->items[0]);

        // والعودة إلى «تذكرة لكل قسم»
        $this->actingAs($this->owner)->put(route('restaurant.stations.flow'), ['flow' => [$b => 'screen'], 'ticket' => [$b => 'split']])->assertSessionHasNoErrors();
        $this->cashierSend($this->items(4, 2), $order->fresh())->assertOk()->assertJsonCount(2, 'ticket_urls');
    }

    public function test_single_print_always_combines_and_titles_the_sections(): void
    {
        $this->flow('single'); // خيار التذكرة معطّل في الصفحة فلا يُرسل
        $this->cashierSend($this->items())->assertCreated()->assertJsonCount(1, 'ticket_urls');
        $this->assertSame(['المشويات', 'المشروبات'], array_column($this->tickets()->sole()->items, 'station'));
    }
}
