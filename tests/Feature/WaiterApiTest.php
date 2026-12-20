<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\ModifierGroup;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** وضع النادل في تطبيق الموظف: الطاولات، وطلب الطاولة والإرسال للمطبخ، والطلب نفسه يُفتح ويُدفع من نقطة البيع */
class WaiterApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $waiter;

    private CashRegister $register;

    private Product $burger;

    private Product $juice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الاختبار', 'owner_name' => 'سالم', 'email' => 'chef@food.test', 'phone' => '0501112244',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        auth()->logout();
        $this->owner = User::where('email', 'chef@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        foreach ([['B1', 'برجر لحم', 30], ['J1', 'عصير برتقال', 10]] as [$sku, $name, $price]) {
            $this->actingAs($this->owner)->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'type' => 'service', 'unit' => 'حبة', 'price' => $price, 'is_active' => 1])->assertSessionHasNoErrors();
        }
        [$this->burger, $this->juice] = [Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first(), Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'J1'])->first()];
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), [
            'name' => 'الحجم', 'required' => '1', 'max_select' => '1',
            'options' => [['name' => 'عادي', 'price' => '', 'is_default' => '1'], ['name' => 'كبير', 'price' => '5']],
            'products' => [$this->burger->id],
        ])->assertSessionHasNoErrors();
        $this->waiter = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'النادل', 'email' => 'waiter@food.test', 'password' => 'Secret123', 'role' => 'employee',
            'role_id' => Role::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'كاشير'])->value('id')]);
        $this->waiter->branches()->attach($this->register->branch_id);
        auth()->logout();
    }

    private function table(int $n = 1): DiningTable
    {
        return DiningTable::where(['branch_id' => $this->register->branch_id, 'name' => 'طاولة '.$n])->firstOrFail();
    }

    private function option(string $name): int
    {
        return ModifierGroup::where('name', 'الحجم')->firstOrFail()->options()->where('name', $name)->value('id');
    }

    public function test_waiter_sees_tables_and_the_menu_with_modifiers(): void
    {
        Sanctum::actingAs($this->waiter);
        $this->getJson('/api/v1/registers')->assertOk()->assertJsonPath('data.0.restaurant', true)
            ->assertJsonPath('data.0.services', ['dine_in', 'takeaway', 'pickup', 'delivery']);
        // الفرع السحابي (طلب حسن 20/12): أنواع الطلب كما في الويب — التوصيل فقط ما لم يُفعّل الاستلام
        $this->register->branch->forceFill(['site_type' => 'cloud'])->save();
        $this->getJson('/api/v1/registers')->assertOk()->assertJsonPath('data.0.services', ['delivery']);
        $this->register->branch->forceFill(['site_type' => 'store'])->save();
        $this->getJson('/api/v1/restaurant?register_id='.$this->register->id)->assertOk()
            ->assertJsonPath('data.enabled', true)->assertJsonCount(10, 'data.tables')->assertJsonPath('data.tables.0.order_id', null);
        $burger = collect($this->getJson('/api/v1/products?register_id='.$this->register->id)->assertOk()->json('data'))->firstWhere('id', $this->burger->id);
        $this->assertSame('الحجم', $burger['modifiers'][0]['name']);
        $this->assertSame(1, $burger['modifiers'][0]['min']);
        $this->assertEquals(['عادي', 'كبير'], array_column($burger['modifiers'][0]['options'], 'name'));
    }

    public function test_waiter_sends_a_table_order_to_the_kitchen_and_the_pos_sees_it(): void
    {
        Sanctum::actingAs($this->waiter);
        $body = ['cash_register_id' => $this->register->id, 'service' => 'dine_in', 'table_id' => $this->table(3)->id, 'guests' => 2];
        // الإضافة الإجبارية مطلوبة، والسعر والخصم من النادل يُتجاهلان
        $this->postJson('/api/v1/restaurant/orders', $body + ['items' => [['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => []]]])->assertStatus(422);
        $res = $this->postJson('/api/v1/restaurant/orders', $body + ['total' => 1, 'items' => [
            ['product_id' => $this->burger->id, 'quantity' => 2, 'price' => 1, 'discount' => 20, 'note' => 'بدون بصل', 'modifiers' => [$this->option('كبير')]],
            ['product_id' => $this->juice->id, 'quantity' => 1],
        ]])->assertCreated()->assertJsonPath('order.number', 1)->assertJsonPath('order.place', 'طاولة 3')->assertJsonPath('order.user', 'النادل');
        $this->assertEquals(80, $res->json('order.total')); // 2 × (30 + 5) + 10
        $order = RestaurantOrder::findOrFail($res->json('order.id'));
        $this->assertArrayNotHasKey('price', $order->items[0]);
        $this->assertArrayNotHasKey('discount', $order->items[0]);
        $this->assertSame(1, KitchenTicket::where('restaurant_order_id', $order->id)->count());

        // الطاولة مشغولة في الخريطة، وتظهر في «الطاولات» بنقطة البيع
        $this->getJson('/api/v1/restaurant?register_id='.$this->register->id)->assertJsonPath('data.tables.2.order_id', $order->id);
        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertOk()->assertJsonPath('orders.0.id', $order->id);

        // تعديل: عصير إضافي فقط يصل المطبخ، والنسخة القديمة تُرفض
        Sanctum::actingAs($this->waiter);
        $lines = [['product_id' => $this->burger->id, 'quantity' => 2, 'note' => 'بدون بصل', 'modifiers' => [$this->option('كبير')]], ['product_id' => $this->juice->id, 'quantity' => 2]];
        $this->postJson('/api/v1/restaurant/orders/'.$order->public_id, $body + ['revision' => $order->revision, 'items' => $lines])->assertOk()->assertJsonPath('order.total', 90);
        $this->assertEquals([['name' => 'عصير برتقال', 'unit' => 'حبة', 'qty' => 1, 'note' => null]], KitchenTicket::where('restaurant_order_id', $order->id)->latest('id')->first()->items);
        $this->postJson('/api/v1/restaurant/orders/'.$order->public_id, $body + ['revision' => $order->revision, 'items' => $lines])->assertStatus(422);
        $this->getJson('/api/v1/restaurant/orders/'.$order->public_id)->assertOk()->assertJsonPath('order.revision', 2);

        // الإلغاء بعد وصول المطبخ للمدير فقط
        $this->postJson('/api/v1/restaurant/orders/'.$order->public_id.'/cancel')->assertForbidden();
    }

    public function test_tablet_cashier_sells_a_takeaway_order_and_gets_its_number_and_kitchen_ticket(): void
    {
        // الكاشير اللوحي للمقهى (TAS-3624): البيع المباشر يفتح طلب السفري ويغلقه، ويرجع رقمه للنداء ومفتاح تذكرة المطبخ لطابعة الجهاز
        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/registers/'.$this->register->id.'/session', ['opening_cash' => 0])->assertCreated();
        $line = ['product_id' => $this->burger->id, 'quantity' => 2, 'note' => 'بدون بصل', 'modifiers' => [$this->option('كبير')]];
        $sale = $this->postJson('/api/v1/pos/sales', [
            'cash_register_id' => $this->register->id, 'client_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'items' => [$line], 'restaurant' => ['service' => 'takeaway', 'items' => [$line]],
            'payments' => [['method' => 'cash', 'amount' => 100]],
        ])->assertCreated();

        $this->assertEquals(70, $sale->json('total'));
        $order = RestaurantOrder::where('branch_id', $this->register->branch_id)->sole();
        $this->assertSame(['paid', 'takeaway'], [$order->status, $order->service]);
        $sale->assertJsonPath('restaurant.number', $order->number)->assertJsonPath('restaurant.service', 'takeaway');
        $ticket = KitchenTicket::where('restaurant_order_id', $order->id)->sole();
        $this->assertSame([$ticket->public_id], $sale->json('kitchen_keys'));
        $this->getJson('/api/v1/print/kitchen/'.$ticket->public_id)->assertOk()->assertJsonPath('data.dots', 384);
    }

    public function test_retail_registers_have_no_waiter_mode(): void
    {
        $employee = User::where('email', 'cashier@sabeel.test')->firstOrFail();
        $register = CashRegister::forUser($employee)->firstOrFail();
        Sanctum::actingAs($employee);
        $this->getJson('/api/v1/registers')->assertOk()->assertJsonPath('data.0.restaurant', false)->assertJsonPath('data.0.services', []);
        $this->getJson('/api/v1/restaurant?register_id='.$register->id)->assertOk()->assertJsonPath('data.enabled', false);
        $this->postJson('/api/v1/restaurant/orders', ['cash_register_id' => $register->id, 'service' => 'takeaway', 'items' => [['product_id' => Product::where('establishment_id', $employee->establishment_id)->value('id'), 'quantity' => 1]]])->assertStatus(422);
        // طلب مطعم من منشأة أخرى غير موجود
        Sanctum::actingAs($this->waiter);
        $this->postJson('/api/v1/restaurant/orders', ['cash_register_id' => $this->register->id, 'service' => 'takeaway', 'items' => [['product_id' => $this->juice->id, 'quantity' => 1]]])->assertCreated();
        Sanctum::actingAs($employee);
        $this->getJson('/api/v1/restaurant/orders/'.RestaurantOrder::latest('id')->value('id'))->assertNotFound();
    }

    public function test_waiter_is_notified_when_the_kitchen_marks_the_order_ready(): void
    {
        Sanctum::actingAs($this->waiter);
        $order = $this->postJson('/api/v1/restaurant/orders', ['cash_register_id' => $this->register->id, 'service' => 'dine_in', 'table_id' => $this->table(2)->id,
            'items' => [['product_id' => $this->juice->id, 'quantity' => 2]]])->assertCreated()->json('order');
        $ticket = KitchenTicket::where('restaurant_order_id', $order['id'])->firstOrFail();

        $this->actingAs($this->owner)->postJson(route('kitchen.tickets.update', $ticket))->assertJsonPath('status', 'preparing');
        $this->assertSame(0, $this->waiter->notifications()->count());
        $this->actingAs($this->owner)->postJson(route('kitchen.tickets.update', $ticket))->assertJsonPath('status', 'ready');
        $this->actingAs($this->owner)->postJson(route('kitchen.tickets.update', $ticket), ['status' => 'preparing'])->assertOk();
        $this->actingAs($this->owner)->postJson(route('kitchen.tickets.update', $ticket), ['status' => 'ready'])->assertOk();
        $this->assertSame(2, $this->waiter->notifications()->count()); // كل مرة يصير فيها «جاهز»

        Sanctum::actingAs($this->waiter);
        $this->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.0.title', 'الطلب #1 جاهز: طاولة 2')->assertJsonPath('data.0.body', '2 × عصير برتقال')->assertJsonPath('data.0.ref_type', 'restaurant_order');
    }
}
