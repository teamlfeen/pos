<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportController;
use App\Models\Activity;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\DiningSection;
use App\Models\DiningTable;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\Role;
use App\Models\User;
use App\Platform\ActivityAccess;
use App\Reports\ReportContext;
use App\Reports\Sales\SalesByService;
use App\Services\RegisterSessionService;
use App\Services\RestaurantOrders;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Support\Addons;
use App\Support\DateRange;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RestaurantModeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    private Product $juice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        ActivityAccess::saveDefaults(false, [], false); // تعديل النشاط المباشر؛ القفل بطلب في ActivityChangesTest (TAS-3141)
        $this->signup('restaurant', 'chef@food.test')->assertRedirect(route('onboarding', 'identity'));
        auth()->logout();
        $this->owner = User::where('email', 'chef@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        foreach ([['B1', 'برجر لحم', 30], ['J1', 'عصير برتقال', 10]] as [$sku, $name, $price]) {
            $this->actingAs($this->owner)->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'type' => 'service', 'unit' => 'حبة', 'price' => $price, 'is_active' => 1])->assertSessionHasNoErrors();
        }
        [$this->burger, $this->juice] = [Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first(), Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'J1'])->first()];
    }

    private function signup(string $mode, string $email): TestResponse
    {
        return $this->signupStore([
            'store_name' => 'مطعم الاختبار', 'owner_name' => 'سالم', 'email' => $email, 'phone' => '0501112244',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1',
            'business_mode' => $mode,
        ]);
    }

    private function table(int $n = 1): DiningTable
    {
        return DiningTable::where(['branch_id' => $this->register->branch_id, 'name' => 'طاولة '.$n])->firstOrFail();
    }

    private function send(array $items, array $over = [], ?RestaurantOrder $order = null): TestResponse
    {
        $body = $over + ['cash_register_id' => $this->register->id, 'service' => 'dine_in', 'table_id' => $this->table()->id, 'items' => $items, 'total' => 0];

        return $order
            ? $this->actingAs($this->owner)->putJson(route('restaurant.orders.update', $order), $body + ['revision' => $order->revision])
            : $this->actingAs($this->owner)->postJson(route('restaurant.orders.store'), $body);
    }

    private function lastOrder(): RestaurantOrder
    {
        return RestaurantOrder::where('branch_id', $this->register->branch_id)->latest('id')->firstOrFail();
    }

    private function tickets()
    {
        return KitchenTicket::where('branch_id', $this->register->branch_id);
    }

    private function ticketItems(): array
    {
        return $this->tickets()->latest('id')->first()->items;
    }

    public function test_signup_asks_the_business_type_and_restaurant_starts_ready(): void
    {
        auth()->logout();
        // الفئة في خطوة الإعداد الأخيرة (TAS-2919)، و?type=restaurant من صفحة التعريف يختارها مسبقًا
        $data = ['store_name' => 'مطعم آخر', 'owner_name' => 'سالم', 'email' => 'other@food.test', 'phone' => '0501112255', 'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'terms' => '1', 'until' => 'setup'];
        $this->signupStore($data)->assertOk()->assertSee('name="business_mode" value="retail"', false)->assertSee('name="business_mode" value="restaurant"', false)
            ->assertDontSee('value="retail" class="mt-1" checked', false);
        $this->get('/signup?restart=1&type=restaurant')->assertOk()->assertSee('name="business_mode" value="restaurant"', false);
        $this->signupStore(['business_mode' => 'restaurant'] + $data)->assertSee('value="restaurant" class="mt-1" checked', false);
        $this->post('/signup/setup', ['site_type' => 'store', 'plan' => Plan::SINGLE, 'cycle' => 'monthly'])->assertSessionHasErrors('business_mode');

        $est = $this->owner->establishment;
        $this->assertSame('restaurant', $est->business_mode);
        $this->assertSame([...Addons::STARTER_RESTAURANT, 'signage'], $est->addons); // شاشات العرض تبدأ مع المطعم (TAS-3379)
        $this->assertSame('restaurant', $this->register->branch->activity->mode);
        $this->assertSame('touch', $this->register->pos_mode);
        $this->assertSame('الصالة', $this->register->location->name);
        $this->assertSame(10, DiningTable::where('branch_id', $this->register->branch_id)->count());
        $this->assertSame(5, Category::where('establishment_id', $est->id)->count());
        $this->assertTrue(Role::where(['establishment_id' => $est->id, 'name' => 'المطبخ'])->exists());

        // التجزئة كما كانت
        $this->signup('retail', 'shop@retail.test')->assertRedirect();
        $retail = User::where('email', 'shop@retail.test')->first()->establishment;
        $this->assertSame('retail', $retail->business_mode);
        $this->assertSame(Addons::STARTER, $retail->addons);
        $this->assertSame(0, DiningTable::where('establishment_id', $retail->id)->count());
        $this->assertSame('keys', CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $retail->id))->value('pos_mode'));
    }

    public function test_pos_and_menu_switch_to_restaurant_mode_only_for_restaurant_branches(): void
    {
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('rTablesDlg', false)->assertSee('إرسال للمطبخ')->assertSee('function askReason(x)', false)->assertSee('تأكيد الرفض')->assertSee('orders?register='.$this->register->id, false);
        $this->actingAs($this->owner)->get(route('dashboard'))->assertSee(route('kitchen.index'), false);

        // متجر التجزئة في السيدر (كل الإضافات مفعّلة) لا يتغير
        $retail = User::where('email', 'admin@lfeen.test')->first();
        $reg = CashRegister::whereIn('branch_id', $retail->branchIds())->first();
        $this->actingAs($retail)->get(route('pos', ['register' => $reg->id]))->assertOk()->assertDontSee('rTablesDlg', false)->assertDontSee('إرسال للمطبخ');
        $this->actingAs($retail)->get(route('dashboard'))->assertDontSee(route('kitchen.index'), false);

        // إيقاف الإضافة يعيد نقطة البيع العادية ويغلق الشاشات
        $this->owner->establishment->update(['addons' => ['promotions']]);
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertDontSee('rTablesDlg', false);
        $this->actingAs($this->owner)->get(route('kitchen.index'))->assertRedirect();
    }

    public function test_restaurant_categories_sit_in_a_side_column_or_a_row_above_the_items_per_register(): void
    {
        // TAS-3112: الافتراضي عمود جانبي، والصندوق يختار صفًا أفقيًا فوق الأصناف
        $this->assertSame('side', $this->register->fresh()->cat_layout);
        $side = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $this->assertStringContainsString('<nav id="rCats" class="card', $side);
        $this->assertStringContainsString('lg:grid-cols-[9.5rem_minmax(0,1fr)_20rem]', $side);

        $this->put(route('manage.update', ['register', $this->register->id]), ['cat_layout' => 'oops'] + $this->registerFields())->assertSessionHasErrors('cat_layout');
        $this->put(route('manage.update', ['register', $this->register->id]), ['cat_layout' => 'top'] + $this->registerFields())->assertSessionHasNoErrors();
        $this->assertSame('top', $this->register->fresh()->cat_layout);
        $top = $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $this->assertStringContainsString('<nav id="rCats" class="rcats-top card', $top);
        $this->assertStringNotContainsString('lg:grid-cols-[9.5rem_minmax(0,1fr)_20rem]', $top);
        $this->assertSame(1, substr_count($top, 'id="rCats"'));
        // الصف داخل العمود الرئيسي قبل الأصناف
        $this->assertGreaterThan(strpos($top, 'id="posMain"'), strpos($top, 'id="rCats"'));
        $this->assertLessThan(strpos($top, 'id="tilesBox"'), strpos($top, 'id="rCats"'));
    }

    private function registerFields(): array
    {
        return $this->register->fresh()->only(['branch_id', 'location_id', 'cash_account_id', 'code', 'name', 'printer_type', 'pos_mode']) + ['is_active' => 1, 'auto_print' => 0];
    }

    public function test_restaurant_pos_shows_categories_items_and_the_order_panel_while_retail_keeps_its_layout(): void
    {
        // TAS-2968: عمود الفئات، والأصناف ظاهرة دائمًا، والسلة داخل لوحة الطلب بعد العميل
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('id="rCats"', false)->assertSee('pos-rest', false)->assertSee('const REST = true', false)->getContent();
        $this->assertDoesNotMatchRegularExpression('/id="tilesBox" class="[^"]*hidden/', $html);
        $this->assertGreaterThan(strpos($html, 'id="sideCard"'), strpos($html, 'id="cartCard"'));
        $this->assertLessThan(strpos($html, 'id="tTotal"'), strpos($html, 'id="cartCard"'));
        $this->assertSame(1, substr_count($html, 'id="cartCard"'));
        // TAS-2988: السلة قائمة أسطر مضغوطة (لا جدول)، ومعها قائمة ⋮ ونافذة الصنف
        $this->assertSame(1, substr_count($html, 'id="cart"'));
        $this->assertStringContainsString('<div id="cart" role="list"', $html);
        $this->assertStringNotContainsString('<tbody id="cart">', $html);
        $this->assertStringContainsString('id="rItemDlg"', $html);
        $this->assertStringContainsString('id="rLineMenu"', $html);

        $retail = User::where('email', 'admin@lfeen.test')->first();
        $reg = CashRegister::whereIn('branch_id', $retail->branchIds())->first();
        $html = $this->actingAs($retail)->get(route('pos', ['register' => $reg->id]))->assertOk()
            ->assertDontSee('id="rCats"', false)->assertDontSee('pos-rest', false)->assertSee('const REST = false', false)->getContent();
        $this->assertMatchesRegularExpression('/id="tilesBox" class="[^"]*hidden/', $html);
        $this->assertLessThan(strpos($html, 'id="posSide"'), strpos($html, 'id="cartCard"'));
        $this->assertSame(1, substr_count($html, 'id="cartCard"'));
        $this->assertStringContainsString('<tbody id="cart">', $html);
        $this->assertStringNotContainsString('id="rItemDlg"', $html);
    }

    public function test_sending_to_kitchen_sends_only_what_changed(): void
    {
        $r = $this->send([['product_id' => $this->burger->id, 'quantity' => 2, 'note' => 'بدون بصل'], ['product_id' => $this->juice->id, 'quantity' => 1]], ['guests' => 3])
            ->assertCreated()->assertJsonPath('order.number', 1)->assertJsonPath('order.place', 'طاولة 1');
        $this->assertNotNull($r->json('ticket_url'));
        $order = $this->lastOrder();
        $this->assertSame(3, $order->guests);
        $this->assertEquals([['name' => 'برجر لحم', 'unit' => 'حبة', 'qty' => 2, 'note' => 'بدون بصل'], ['name' => 'عصير برتقال', 'unit' => 'حبة', 'qty' => 1, 'note' => null]], $this->ticketItems());

        // الطاولة مشغولة لطلب آخر
        $this->send([['product_id' => $this->juice->id, 'quantity' => 1]])->assertStatus(422)->assertJsonValidationErrors('table_id');

        // زيادة العصير: التذكرة الثانية فيها الفرق فقط
        $this->send([['product_id' => $this->burger->id, 'quantity' => 2, 'note' => 'بدون بصل'], ['product_id' => $this->juice->id, 'quantity' => 3]], [], $order)->assertOk()->assertJsonPath('order.revision', 2);
        $this->assertEquals([['name' => 'عصير برتقال', 'unit' => 'حبة', 'qty' => 2, 'note' => null]], $this->ticketItems());
        $this->assertSame(2, $this->tickets()->latest('id')->first()->seq);

        // نسخة قديمة من جهاز آخر تُرفض
        $this->send([['product_id' => $this->juice->id, 'quantity' => 1]], [], $order)->assertStatus(422)->assertJsonValidationErrors('order');

        // حذف العصير وتغيير ملاحظة البرجر: إلغاء القديم وإضافة الجديد
        $order->refresh();
        $this->send([['product_id' => $this->burger->id, 'quantity' => 2, 'note' => 'حار']], [], $order)->assertOk();
        $items = collect($this->ticketItems());
        $this->assertEquals(['qty' => 2, 'note' => 'حار'], collect($items->firstWhere('note', 'حار'))->only('qty', 'note')->all());
        $this->assertTrue($items->firstWhere('note', 'بدون بصل')['void']);
        $this->assertSame(3.0, (float) $items->firstWhere('name', 'عصير برتقال')['qty']);
        $this->assertTrue($items->firstWhere('name', 'عصير برتقال')['void']);

        // بلا تغيير: لا تذكرة
        $count = KitchenTicket::count();
        $order->refresh();
        $this->send([['product_id' => $this->burger->id, 'quantity' => 2, 'note' => 'حار']], [], $order)->assertOk()->assertJsonPath('ticket_url', null);
        $this->assertSame($count, KitchenTicket::count());

        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertOk()
            ->assertJsonPath('orders.0.number', 1)->assertJsonPath('tables.0.order_id', $order->id);
        $this->actingAs($this->owner)->get(route('restaurant.tickets.print', $this->tickets()->first()))->assertOk()->assertSee('#1')->assertSee('بدون بصل')->assertSee('طاولة 1');
    }

    public function test_a_larger_unit_is_sold_from_the_restaurant_cart_and_reaches_the_kitchen_and_invoice(): void
    {
        // TAS-4024: الصنف الذي له وحدة أكبر (إبريق = 4 أكواب) يُختار من نافذة السطر في السلة المختصرة
        $jug = $this->juice->units()->create(['establishment_id' => $this->owner->establishment_id, 'name' => 'إبريق', 'factor' => 4, 'price' => 30]);
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $this->assertStringContainsString('id="rItemUnits"', $html);
        $this->assertTrue(str_contains($html, '"name":"إبريق"') || str_contains($html, '"name":'.json_encode('إبريق')));

        $this->send([['product_id' => $this->juice->id, 'unit_id' => $jug->id, 'quantity' => 1]])->assertCreated();
        $this->assertEquals([['name' => 'عصير برتقال', 'unit' => 'إبريق', 'qty' => 1, 'note' => null]], $this->ticketItems());
        $order = $this->lastOrder();
        $items = [['product_id' => $this->juice->id, 'unit_id' => $jug->id, 'quantity' => 1]];
        $id = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => 30]],
            'restaurant' => ['order_id' => $order->id, 'revision' => $order->revision, 'service' => 'dine_in', 'table_id' => $this->table()->id, 'items' => $items],
        ])->assertCreated()->json('id');
        $line = Invoice::findOrFail($id)->items()->first();
        $this->assertSame([$jug->id, 4.0], [(int) $line->product_unit_id, (float) $line->unit_factor]);
        $this->assertEqualsWithDelta(30, (float) Invoice::findOrFail($id)->total, 0.01);
    }

    public function test_paying_the_order_closes_it_frees_the_table_and_sends_the_rest(): void
    {
        $this->send([['product_id' => $this->burger->id, 'quantity' => 1]])->assertCreated();
        $order = $this->lastOrder();
        $r = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->burger->id, 'quantity' => 1], ['product_id' => $this->juice->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100]],
            'restaurant' => ['order_id' => $order->id, 'revision' => $order->revision, 'service' => 'dine_in', 'table_id' => $this->table()->id,
                'items' => [['product_id' => $this->burger->id, 'quantity' => 1], ['product_id' => $this->juice->id, 'quantity' => 1]]],
        ])->assertCreated();
        $this->assertNotNull($r->json('kitchen_url'));
        $this->assertEquals([['name' => 'عصير برتقال', 'unit' => 'حبة', 'qty' => 1, 'note' => null]], $this->ticketItems());
        $order->refresh();
        $invoice = Invoice::where('number', $r->json('number'))->firstOrFail();
        $this->assertSame('paid', $order->status);
        $this->assertSame($invoice->id, $order->invoice_id);
        $this->assertSame(1, $invoice->meta['restaurant']['number']);
        $this->assertSame('طاولة 1', $invoice->meta['restaurant']['table']);
        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertJsonCount(0, 'orders')->assertJsonPath('tables.0.order_id', null);

        // الطلب المدفوع لا يُدفع مرة ثانية، ولا يُنشأ منه فاتورة
        $before = Invoice::count();
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->juice->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 20]],
            'restaurant' => ['order_id' => $order->id, 'service' => 'dine_in', 'items' => [['product_id' => $this->juice->id, 'quantity' => 1]]],
        ])->assertStatus(422);
        $this->assertSame($before, Invoice::count());
    }

    public function test_takeaway_paid_directly_reaches_the_kitchen(): void
    {
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->burger->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => 100]],
            'restaurant' => ['service' => 'takeaway', 'items' => [['product_id' => $this->burger->id, 'quantity' => 2, 'note' => 'صوص إضافي']]],
        ])->assertCreated();
        $order = $this->lastOrder();
        $this->assertSame(['takeaway', 'paid', null], [$order->service, $order->status, $order->dining_table_id]);
        $this->assertSame('صوص إضافي', $this->ticketItems()[0]['note']);
    }

    public function test_takeaway_is_paid_before_the_kitchen_by_default_and_rules_are_set_per_service(): void
    {
        // السفري (الافتراضي: الدفع قبل التحضير) يُحفظ ولا يصل المطبخ
        $r = $this->send([['product_id' => $this->burger->id, 'quantity' => 2]], ['service' => 'takeaway', 'table_id' => null])->assertCreated()
            ->assertJsonPath('order.held', true)->assertJsonPath('ticket_url', null);
        $order = $this->lastOrder();
        $this->assertSame(0, $this->tickets()->count());
        // التعديل يبقيه محجوزًا، والإلغاء لا يرسل تذكرة
        $this->send([['product_id' => $this->burger->id, 'quantity' => 3]], ['service' => 'takeaway', 'table_id' => null], $order)->assertOk()->assertJsonPath('order.held', true);
        $this->assertSame(0, $this->tickets()->count());

        // الدفع يرسل الطلب كله إلى المطبخ
        $order->refresh();
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->burger->id, 'quantity' => 3]], 'payments' => [['method' => 'cash', 'amount' => 200]],
            'restaurant' => ['order_id' => $order->id, 'revision' => $order->revision, 'service' => 'takeaway', 'items' => [['product_id' => $this->burger->id, 'quantity' => 3]]],
        ])->assertCreated();
        $this->assertEquals(3.0, (float) $this->ticketItems()[0]['qty']);
        $this->assertFalse($order->fresh()->held);

        // المحجوز يُلغى بلا تذكرة
        $this->send([['product_id' => $this->juice->id, 'quantity' => 1]], ['service' => 'takeaway', 'table_id' => null])->assertCreated();
        $count = $this->tickets()->count();
        $held = $this->lastOrder();
        $this->actingAs($this->owner)->postJson(route('restaurant.orders.cancel', $held), ['revision' => $held->revision])->assertOk();
        $this->assertSame($count, $this->tickets()->count());

        // المحلي «قبل التحضير» من الإعدادات، والسفري «بعد التحضير»
        $this->actingAs($this->owner)->post(route('restaurant.tables.pay-rules'), ['dine_in' => 'before', 'takeaway' => 'after', 'delivery' => 'after'])->assertSessionHasNoErrors();
        $this->assertSame(['dine_in' => 'before', 'takeaway' => 'after', 'pickup' => 'after', 'delivery' => 'after'], RestaurantOrder::payRules($this->owner->establishment->fresh()));
        $this->send([['product_id' => $this->juice->id, 'quantity' => 1]], ['service' => 'takeaway', 'table_id' => null])->assertCreated()->assertJsonPath('order.held', false);
        $this->assertSame($count + 1, $this->tickets()->count());
        $this->send([['product_id' => $this->juice->id, 'quantity' => 2]])->assertCreated()->assertJsonPath('order.held', true);
        $this->assertSame($count + 1, $this->tickets()->count());
        $this->actingAs($this->owner)->post(route('restaurant.tables.pay-rules'), ['dine_in' => 'soon', 'takeaway' => 'after', 'delivery' => 'after'])->assertSessionHasErrors('dine_in');
    }

    public function test_kitchen_screen_moves_tickets_through_their_steps(): void
    {
        $this->send([['product_id' => $this->burger->id, 'quantity' => 1]])->assertCreated();
        $cook = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'الطاهي', 'email' => 'cook@food.test', 'password' => 'Secret123', 'role' => 'employee',
            'role_id' => Role::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'المطبخ'])->value('id')]);
        $cook->branches()->attach($this->register->branch_id);

        $this->actingAs($cook)->get(route('kitchen.index'))->assertOk()->assertSee(str_replace('/', '\\/', route('kitchen.feed', ['branch' => $this->register->branch_id])), false);
        $feed = $this->actingAs($cook)->getJson(route('kitchen.feed'))->assertOk()->assertJsonPath('tickets.0.status', 'new')->assertJsonPath('tickets.0.place', 'طاولة 1');
        $url = $feed->json('tickets.0.update_url');
        foreach (['preparing', 'ready', 'served'] as $step) {
            $this->actingAs($cook)->postJson($url)->assertOk()->assertJsonPath('status', $step);
        }
        $t = $this->tickets()->firstOrFail();
        $this->assertNotNull($t->started_at);
        $this->assertNotNull($t->served_at);
        $this->actingAs($cook)->postJson($url, ['status' => 'ready'])->assertOk()->assertJsonPath('status', 'ready'); // تراجع خطوة

        // الطاهي لا يبيع ولا يفتح طلبات
        $this->actingAs($cook)->postJson(route('restaurant.orders.store'), ['cash_register_id' => $this->register->id, 'service' => 'takeaway', 'items' => [['product_id' => $this->burger->id, 'quantity' => 1]]])->assertForbidden();
        // منشأة أخرى لا ترى التذاكر
        $other = User::where('email', 'admin@lfeen.test')->first();
        $this->actingAs($other)->postJson($url)->assertNotFound();
    }

    public function test_cancelling_a_sent_order_needs_a_manager_and_voids_it_in_the_kitchen(): void
    {
        $this->send([['product_id' => $this->burger->id, 'quantity' => 2]])->assertCreated();
        $order = $this->lastOrder();
        $cashier = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'الكاشير', 'email' => 'cash@food.test', 'password' => 'Secret123', 'role' => 'employee',
            'role_id' => Role::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'كاشير'])->value('id')]);
        $cashier->branches()->attach($this->register->branch_id);
        $this->actingAs($cashier)->postJson(route('restaurant.orders.cancel', $order))->assertForbidden();

        $this->actingAs($this->owner)->postJson(route('restaurant.orders.cancel', $order), ['revision' => $order->revision])->assertOk();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertEquals([['name' => 'برجر لحم', 'unit' => 'حبة', 'qty' => 2, 'note' => null, 'void' => true]], $this->ticketItems());
        // الطاولة تفرغ لطلب جديد
        $this->send([['product_id' => $this->juice->id, 'quantity' => 1]])->assertCreated()->assertJsonPath('order.number', 2);
    }

    public function test_tables_are_managed_per_branch(): void
    {
        $branch = $this->register->branch_id;
        $this->actingAs($this->owner)->get(route('restaurant.tables.index'))->assertOk()->assertSee('طاولة 10')->assertSee('الصالة');
        $section = DiningSection::where('branch_id', $branch)->firstOrFail();
        $this->actingAs($this->owner)->post(route('restaurant.tables.bulk'), ['dining_section_id' => $section->id, 'prefix' => 'طاولة', 'from' => 11, 'to' => 13, 'seats' => 6])->assertSessionHasNoErrors();
        $this->assertEquals(['طاولة 11', 'طاولة 12', 'طاولة 13'], DiningTable::where(['branch_id' => $branch, 'seats' => 6])->orderBy('sort')->pluck('name')->all());
        $this->actingAs($this->owner)->post(route('restaurant.tables.store'), ['dining_section_id' => $section->id, 'name' => 'ركن العائلة', 'seats' => 8])->assertSessionHasNoErrors();

        $t = DiningTable::where('name', 'ركن العائلة')->firstOrFail();
        $this->actingAs($this->owner)->put(route('restaurant.tables.update', $t), ['dining_section_id' => $section->id, 'name' => 'ركن العائلات', 'seats' => 10, 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertSame(['ركن العائلات', 10, false], [$t->fresh()->name, $t->fresh()->seats, $t->fresh()->is_active]);

        // الطاولة المشغولة لا تُحذف
        $this->send([['product_id' => $this->juice->id, 'quantity' => 1]])->assertCreated();
        $this->actingAs($this->owner)->delete(route('restaurant.tables.destroy', $this->table()))->assertSessionHas('error');
        $this->assertNotNull($this->table()->fresh());
        $this->actingAs($this->owner)->delete(route('restaurant.tables.destroy', $t))->assertSessionHas('status');
        $this->assertNull($t->fresh());

        // فرع منشأة أخرى ممنوع
        $other = Establishment::where('name', '!=', $this->owner->establishment->name)->first();
        $otherBranch = $other->branches()->first();
        $this->actingAs($this->owner)->post(route('restaurant.tables.floors.store'), ['branch_id' => $otherBranch->id, 'name' => 'x'])->assertNotFound();
        $this->assertTrue(Activity::where(['establishment_id' => $this->owner->establishment_id, 'mode' => 'restaurant'])->exists());
    }

    public function test_activity_categories_are_switched_on_and_off(): void
    {
        $retail = User::where('email', 'admin@lfeen.test')->first();
        $est = $retail->establishment;
        $this->actingAs($retail)->get(route('structure'))->assertOk()->assertSee(route('manage.activity-mode', 'restaurant'), false)
            ->assertSee('+ نشاط فرعي في التجزئة')->assertDontSee('+ نشاط فرعي في المطاعم والمقاهي'); // الإضافة تحت الفئة المفعّلة فقط

        // تفعيل المطعم يعيد النشاط الموجود (لا ينشئ نسخة ثانية)
        $before = Activity::where(['establishment_id' => $est->id, 'mode' => 'restaurant'])->count();
        $this->actingAs($retail)->put(route('manage.activity-mode', 'restaurant'), ['on' => 1])->assertRedirect();
        $this->assertSame($before, Activity::where(['establishment_id' => $est->id, 'mode' => 'restaurant'])->count());
        $this->assertTrue(Activity::where(['establishment_id' => $est->id, 'mode' => 'restaurant'])->first()->is_active);

        // الإيقاف: بلا فروع يُوقف، وعليه فروع يُرفض، وآخر نشاط فعّال يُرفض
        $this->actingAs($retail)->put(route('manage.activity-mode', 'restaurant'), ['on' => 0])->assertSessionHas('status');
        $this->assertFalse(Activity::where(['establishment_id' => $est->id, 'mode' => 'restaurant'])->first()->is_active);
        $this->actingAs($retail)->put(route('manage.activity-mode', 'retail'), ['on' => 0])->assertSessionHas('error');
        $this->assertTrue(Activity::where(['establishment_id' => $est->id, 'mode' => 'retail'])->first()->is_active);

        // مطعم لم يكن له نشاط تجزئة: التفعيل ينشئه مرة واحدة، والمطعم بفروعه لا يُوقف
        $this->actingAs($this->owner)->put(route('manage.activity-mode', 'retail'), ['on' => 1])->assertRedirect();
        $this->actingAs($this->owner)->put(route('manage.activity-mode', 'retail'), ['on' => 1]);
        $this->assertSame(1, Activity::where(['establishment_id' => $this->owner->establishment_id, 'mode' => 'retail'])->count());
        $this->actingAs($this->owner)->put(route('manage.activity-mode', 'restaurant'), ['on' => 0])->assertSessionHas('error');

        // غير المالك ممنوع
        $cashier = User::create(['establishment_id' => $est->id, 'name' => 'ك', 'email' => 'k@x.test', 'password' => 'Secret123', 'role' => 'cashier']);
        $this->actingAs($cashier)->put(route('manage.activity-mode', 'restaurant'), ['on' => 1])->assertForbidden();
    }

    public function test_restaurant_reports_split_sales_by_service_and_table_with_guests(): void
    {
        $pay = fn (array $items, array $restaurant) => $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => 500]], 'restaurant' => $restaurant + ['items' => $items],
        ])->assertCreated();
        $two = [['product_id' => $this->burger->id, 'quantity' => 2]];
        $dine = $pay($two, ['service' => 'dine_in', 'table_id' => $this->table(2)->id, 'guests' => 2]);
        $pay([['product_id' => $this->juice->id, 'quantity' => 1]], ['service' => 'takeaway']);

        // المرتجع يُنسب إلى طلب فاتورته الأصلية
        $inv = Invoice::where('number', $dine->json('number'))->firstOrFail();
        app(ReturnService::class)->create($inv, $this->register, ['items' => [['invoice_item_id' => $inv->items()->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash']], $this->owner);

        $this->actingAs($this->owner)->get(route('reports.index'))->assertSee('المبيعات حسب نوع الطلب')->assertSee('المبيعات حسب الطاولة');
        $rows = fn (string $key) => (new (collect(ReportController::REPORTS)->first(fn ($c) => $c::key() === $key)))
            ->rows(new ReportContext(request(), $this->owner, DateRange::fromRequest(request())))->keyBy('name');
        $this->actingAs($this->owner);
        $svc = $rows('sales-by-service');
        $sale = (float) $inv->total;
        $this->assertEquals([1, $sale, round($sale / 2, 2), 2, round($sale / 2, 2)], [$svc['محلي']['count'], $svc['محلي']['sales'], $svc['محلي']['returns'], $svc['محلي']['guests'], $svc['محلي']['per_guest']]);
        $this->assertSame(1, $svc['سفري']['count']);
        $this->assertNull($svc['سفري']['per_guest']);
        $tables = $rows('sales-by-table');
        $this->assertSame(2, collect($tables)->first(fn ($r, $name) => str_ends_with($name, 'طاولة 2'))['guests']);
        $this->actingAs($this->owner)->get(route('reports.show', 'sales-by-table'))->assertOk()->assertSee('طاولة 2')->assertSee('متوسط الشخص');

        // متجر التجزئة بلا إضافة المطعم لا يرى التقريرين
        auth()->logout();
        $this->signup('retail', 'shop2@retail.test');
        $retail = User::where('email', 'shop2@retail.test')->first();
        $this->assertFalse(Addons::on($retail->establishment, 'restaurant'));
        $this->actingAs($retail)->get(route('reports.index'))->assertDontSee('المبيعات حسب نوع الطلب');
        $this->actingAs($retail)->get(route('reports.show', 'sales-by-service'))->assertNotFound();
    }

    public function test_splitting_the_bill_pays_part_and_keeps_the_rest_open(): void
    {
        $this->send([['product_id' => $this->burger->id, 'quantity' => 3, 'note' => 'بدون بصل'], ['product_id' => $this->juice->id, 'quantity' => 2]], ['guests' => 3])->assertCreated();
        $order = $this->lastOrder();
        $sent = $this->tickets()->count();
        $pay = fn (array $items, RestaurantOrder $o, array $over = []) => $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => array_map(fn ($i) => array_diff_key($i, ['note' => 1]), $items), 'payments' => [['method' => 'cash', 'amount' => 500]],
            'restaurant' => $over + ['split' => true, 'order_id' => $o->id, 'revision' => $o->revision, 'service' => 'dine_in', 'table_id' => $this->table()->id, 'guests' => 3, 'items' => $items],
        ]);

        // الشخص الأول: برجر وعصير، والباقي يبقى مفتوحًا على الطاولة ولا يصل المطبخ شيء
        $first = $pay([['product_id' => $this->burger->id, 'quantity' => 1, 'note' => 'بدون بصل'], ['product_id' => $this->juice->id, 'quantity' => 1]], $order)->assertCreated();
        $order->refresh();
        $inv1 = Invoice::where('number', $first->json('number'))->firstOrFail();
        $this->assertSame('open', $order->status);
        $this->assertSame($sent, $this->tickets()->count());
        $this->assertEquals([2, 1], array_column($order->items, 'quantity'));
        $this->assertEquals([2, 1], array_column($order->items, 'sent'));
        $this->assertEquals((float) $inv1->total, (float) $order->paid);
        $this->assertSame($order->id, $inv1->restaurant_order_id);
        $this->assertTrue($inv1->meta['restaurant']['part']);
        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertJsonPath('tables.0.order_id', $order->id)->assertJsonPath('orders.0.paid', fn ($v) => abs($v - $inv1->total) < 0.001);
        $this->actingAs($this->owner)->get(route('invoices.print', $inv1))->assertOk()->assertSee('جزء من الحساب');

        // لا يُدفع أكثر مما بقي، ولا صنف ليس في الطلب، ولا أصناف تخالف الفاتورة
        $before = Invoice::count();
        $pay([['product_id' => $this->juice->id, 'quantity' => 2]], $order)->assertStatus(422)->assertJsonValidationErrors('items');
        $pay([['product_id' => $this->burger->id, 'quantity' => 1]], $order)->assertStatus(422); // بلا الملاحظة = سطر آخر
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->juice->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 500]],
            'restaurant' => ['split' => true, 'order_id' => $order->id, 'service' => 'dine_in', 'table_id' => $this->table()->id, 'items' => [['product_id' => $this->burger->id, 'quantity' => 2, 'note' => 'بدون بصل']]],
        ])->assertStatus(422);
        $this->assertSame($before, Invoice::count());

        // الشخص الثاني يدفع كل الباقي فيُغلق الطلب وتفرغ الطاولة
        $last = $pay([['product_id' => $this->burger->id, 'quantity' => 2, 'note' => 'بدون بصل'], ['product_id' => $this->juice->id, 'quantity' => 1]], $order)->assertCreated();
        $order->refresh();
        $inv2 = Invoice::where('number', $last->json('number'))->firstOrFail();
        $this->assertSame('paid', $order->status);
        $this->assertSame($inv2->id, $order->invoice_id);
        $this->assertEquals(round((float) $inv1->total + (float) $inv2->total, 2), (float) $order->total);
        $this->assertSame($sent, $this->tickets()->count());
        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertJsonCount(0, 'orders');

        // التقرير: فاتورتان لطلب واحد، والأشخاص يُحسبون مرة واحدة
        $this->actingAs($this->owner);
        $svc = (new SalesByService)->rows(new ReportContext(request(), $this->owner, DateRange::fromRequest(request())))->keyBy('name');
        $this->assertEquals([2, 3], [$svc['محلي']['count'], $svc['محلي']['guests']]);
        $this->assertEquals(round(((float) $inv1->total + (float) $inv2->total) / 3, 2), $svc['محلي']['per_guest']);
    }

    public function test_splitting_equally_pays_a_share_of_every_line(): void
    {
        $this->send([['product_id' => $this->burger->id, 'quantity' => 1], ['product_id' => $this->juice->id, 'quantity' => 2]])->assertCreated();
        $order = $this->lastOrder();
        $share = [['product_id' => $this->burger->id, 'quantity' => 0.5], ['product_id' => $this->juice->id, 'quantity' => 1]];
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => $share, 'payments' => [['method' => 'cash', 'amount' => 500]],
            'restaurant' => ['split' => true, 'order_id' => $order->id, 'revision' => $order->revision, 'service' => 'dine_in', 'table_id' => $this->table()->id, 'items' => $share],
        ])->assertCreated();
        $order->refresh();
        $this->assertSame('open', $order->status);
        $this->assertEquals([0.5, 1], array_column($order->items, 'quantity'));

        // الإصدار القديم من جهاز آخر يُرفض
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => $share, 'payments' => [['method' => 'cash', 'amount' => 500]],
            'restaurant' => ['split' => true, 'order_id' => $order->id, 'revision' => $order->revision - 1, 'service' => 'dine_in', 'items' => $share],
        ])->assertStatus(422)->assertJsonValidationErrors('order');
    }

    public function test_the_bill_prints_the_open_order_at_invoice_prices(): void
    {
        $this->send([['product_id' => $this->burger->id, 'quantity' => 2], ['product_id' => $this->juice->id, 'quantity' => 1]], ['guests' => 2])->assertCreated();
        $order = $this->lastOrder();
        $url = $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->json('orders.0.bill_url');
        $this->assertSame(route('restaurant.orders.bill', $order), $url);

        // الإجمالي المطبوع = إجمالي الفاتورة عند الدفع
        $lines = app(SaleService::class)->priceLines($this->owner->establishment, [['product_id' => $this->burger->id, 'quantity' => 2], ['product_id' => $this->juice->id, 'quantity' => 1]], $this->register->branch_id);
        $total = number_format(array_sum(array_column($lines, 'line_total')), 2);
        $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('الحساب')->assertSee('ليست فاتورة')->assertSee('#'.$order->number)
            ->assertSee('برجر لحم')->assertSee($total)->assertSee('نصيب الشخص (2)')->assertDontSee('المتبقي');

        // بعد دفع جزء: المتبقي وما دُفع
        $part = [['product_id' => $this->juice->id, 'quantity' => 1]];
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => $part, 'payments' => [['method' => 'cash', 'amount' => 100]],
            'restaurant' => ['split' => true, 'order_id' => $order->id, 'revision' => $order->revision, 'service' => 'dine_in', 'table_id' => $this->table()->id, 'guests' => 2, 'items' => $part],
        ])->assertCreated();
        $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('المتبقي')->assertSee('دُفع من الطلب سابقًا')->assertDontSee('عصير برتقال');

        // الطلب المغلق لا حساب له
        $order->refresh()->update(['status' => 'paid']);
        $this->actingAs($this->owner)->get($url)->assertNotFound();
    }

    public function test_delivery_orders_carry_the_customer_phone_and_address_to_the_ticket_bill_and_invoice(): void
    {
        $items = [['product_id' => $this->burger->id, 'quantity' => 1]];
        $this->send($items, ['service' => 'delivery', 'table_id' => null, 'delivery' => ['phone' => ' 0559876543 ', 'name' => 'أبو فهد', 'address' => 'حي النرجس، شارع 12، بجوار المسجد']])->assertCreated()
            ->assertJsonPath('order.delivery.phone', '0559876543');
        $order = $this->lastOrder();
        $ticket = $this->tickets()->latest('id')->first();
        $this->actingAs($this->owner)->get(route('restaurant.tickets.print', $ticket))->assertOk()->assertSee('0559876543')->assertSee('حي النرجس، شارع 12، بجوار المسجد')->assertSee('أبو فهد');
        $this->actingAs($this->owner)->get(route('restaurant.orders.bill', $order))->assertOk()->assertSee('0559876543')->assertSee('بجوار المسجد');

        // تعديل بلا بيانات التوصيل (تطبيق النادل) يحتفظ بها، والدفع ينسخها إلى الفاتورة
        $this->send([['product_id' => $this->burger->id, 'quantity' => 2]], ['service' => 'delivery', 'table_id' => null], $order)->assertOk()->assertJsonPath('order.delivery.address', 'حي النرجس، شارع 12، بجوار المسجد');
        $order->refresh();
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->burger->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => 100]],
            'restaurant' => ['order_id' => $order->id, 'revision' => $order->revision, 'service' => 'delivery', 'delivery' => $order->delivery, 'items' => [['product_id' => $this->burger->id, 'quantity' => 2]]],
        ])->assertCreated();
        $invoice = Invoice::findOrFail($order->refresh()->invoice_id);
        $this->assertSame('0559876543', $invoice->meta['restaurant']['delivery']['phone']);
        $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'thermal']))->assertOk()->assertSee('0559876543')->assertSee('بجوار المسجد');
        $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->assertSee('بجوار المسجد');

        // ما يُترك فارغًا يُكمل من ملف العميل (الجوال وعنوان التوصيل الافتراضي)، والسفري لا يحمل بيانات توصيل
        $party = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'منيرة', 'phone' => '0501231234', 'is_customer' => true]);
        PartyAddress::create(['party_id' => $party->id, 'kind' => 'address', 'label' => 'البيت', 'city' => 'الرياض', 'district' => 'الملقا', 'is_default' => true]);
        $this->send($items, ['service' => 'delivery', 'table_id' => null, 'party_id' => $party->id, 'delivery' => ['phone' => null]])->assertCreated()
            ->assertJsonPath('order.delivery', ['name' => 'منيرة', 'phone' => '0501231234', 'address' => 'البيت — الرياض، الملقا']);
        $this->send($items, ['service' => 'takeaway', 'table_id' => null, 'delivery' => ['phone' => '0500000000']])->assertCreated()->assertJsonPath('order.delivery', null);
        $this->assertNull($this->lastOrder()->delivery);
    }

    public function test_pickup_order_by_phone_needs_the_mobile_and_carries_the_pickup_time(): void
    {
        $items = [['product_id' => $this->burger->id, 'quantity' => 1]];
        $this->send($items, ['service' => 'pickup', 'table_id' => null, 'delivery' => ['name' => 'أبو سالم']])->assertUnprocessable()->assertJsonValidationErrors('delivery.phone');
        $this->send($items, ['service' => 'pickup', 'table_id' => null, 'delivery' => ['phone' => '0551234567', 'time' => '25:00']])->assertUnprocessable()->assertJsonValidationErrors('delivery.time');
        $this->send($items, ['service' => 'pickup', 'table_id' => null, 'delivery' => ['phone' => '0551234567', 'name' => 'أبو سالم', 'time' => '19:30', 'address' => 'لا يُحفظ']])->assertCreated()
            ->assertJsonPath('order.delivery', ['name' => 'أبو سالم', 'phone' => '0551234567', 'time' => '19:30'])->assertJsonPath('order.service_label', 'استلام');
        $order = $this->lastOrder();
        $this->assertFalse($order->held); // الافتراضي: الدفع عند الاستلام، فيصل المطبخ فورًا
        $this->actingAs($this->owner)->get(route('restaurant.tickets.print', $this->tickets()->latest('id')->first()))->assertOk()->assertSee('الاستلام 19:30')->assertSee('0551234567');
        $this->get(route('restaurant.orders.bill', $order))->assertOk()->assertSee('وقت الاستلام')->assertSee('19:30');

        $this->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => 100]],
            'restaurant' => ['order_id' => $order->id, 'revision' => $order->revision, 'service' => 'pickup', 'delivery' => $order->delivery, 'items' => $items],
        ])->assertCreated();
        $invoice = Invoice::findOrFail($order->refresh()->invoice_id);
        $this->assertSame('19:30', $invoice->meta['restaurant']['delivery']['time']);
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal']))->assertOk()->assertSee('الاستلام')->assertSee('0551234567');
        $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->assertSee('Pickup time');

        // الإعداد: الاستلام «قبل التحضير» يحفظ الطلب حتى يُدفع
        $this->get(route('restaurant.tables.index', ['branch' => $this->register->branch_id]))->assertOk()->assertSee('pay-pickup', false);
        $this->post(route('restaurant.tables.pay-rules'), ['dine_in' => 'after', 'takeaway' => 'before', 'pickup' => 'before', 'delivery' => 'after'])->assertSessionHasNoErrors();
        $this->send($items, ['service' => 'pickup', 'table_id' => null, 'delivery' => ['phone' => '0551234567']])->assertCreated();
        $this->assertTrue($this->lastOrder()->held);
    }

    public function test_the_branch_offers_only_its_order_types_and_a_single_type_hides_the_bar(): void
    {
        // TAS-3699: أنواع الطلب لكل فرع من إعدادات الطاولات، ونوع واحد يُختار تلقائيًا بلا شريط
        $branch = $this->register->branch;
        $pos = fn () => $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $bar = fn (string $html) => preg_match('/<div class="([^"]*)" style="grid-template-columns[^"]*" role="radiogroup"/', $html, $m) ? $m[1] : '';
        $this->actingAs($this->owner)->get(route('restaurant.tables.index', ['branch' => $branch->id]))->assertOk()
            ->assertSee('أنواع الطلب في نقطة البيع')->assertSee('name="services[]" value="dine_in" class="rounded" checked', false);
        $this->assertStringContainsString('grid', $bar($pos()));

        $save = fn (array $svc, ?int $id = null) => $this->actingAs($this->owner)->post(route('restaurant.tables.pos-services'), ['branch_id' => $id ?? $branch->id, 'services' => $svc]);
        $save([])->assertSessionHasErrors('services');
        $save(['pickup', 'takeaway', 'nope'])->assertSessionHasErrors('services.2');
        $save(['pickup', 'takeaway'])->assertSessionHasNoErrors();
        $this->assertSame(['takeaway', 'pickup'], $branch->fresh()->pos_services); // بترتيب الأنواع
        $html = $pos();
        $this->assertStringContainsString('data-svc="takeaway"', $html);
        $this->assertStringNotContainsString('data-svc="dine_in"', $html);
        $this->assertStringContainsString('grid', $bar($html));
        $items = [['product_id' => $this->burger->id, 'quantity' => 1]];
        $this->send($items)->assertUnprocessable()->assertJsonValidationErrors('service'); // المحلي لم يعد متاحًا

        $save(['pickup'])->assertSessionHasNoErrors();
        $html = $pos();
        $this->assertStringContainsString('hidden', $bar($html));
        $this->assertStringContainsString('id="rCust"', $html);
        $this->assertStringContainsString('id="partyBox"', $html);

        // حقل عميل واحد: الجوال والاسم من ملف العميل المختار، وبلا عميل ولا جوال يُطلب أحدهما
        $party = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'رشا', 'phone' => '0507776655', 'is_customer' => true]);
        $this->send($items, ['service' => 'pickup', 'table_id' => null, 'delivery' => []])->assertUnprocessable()
            ->assertJsonValidationErrors(['delivery.phone' => 'اختر العميل أو اكتب جواله لطلب الاستلام.']);
        $this->send($items, ['service' => 'pickup', 'table_id' => null, 'party_id' => $party->id, 'delivery' => ['time' => '20:15']])->assertCreated()
            ->assertJsonPath('order.delivery', ['name' => 'رشا', 'phone' => '0507776655', 'time' => '20:15']);

        $save(array_keys(RestaurantOrder::SERVICES))->assertSessionHasNoErrors();
        $this->assertNull($branch->fresh()->pos_services); // الكل = الافتراضي

        // فرع منشأة أخرى مرفوض
        $other = CashRegister::whereIn('branch_id', User::where('email', 'admin@lfeen.test')->first()->branchIds())->first();
        $save(['takeaway'], $other->branch_id)->assertNotFound();

        // «استلام» نوعَ طلب بالإنجليزية Pickup، واستلام البضاعة يبقى Receive
        app()->setLocale('en');
        $this->assertSame(['Pickup', 'Receive'], [RestaurantOrder::serviceName('pickup'), __('استلام')]);
        app()->setLocale('ar');
        $this->assertSame('استلام', RestaurantOrder::serviceName('pickup'));
    }

    public function test_the_merchant_chooses_per_order_type_whether_the_customer_field_shows(): void
    {
        // TAS-3699: حقل العميل ظاهر افتراضيًا في كل الأنواع، والتاجر يخفيه لكل نوع من إعدادات الطاولات
        $branch = $this->register->branch;
        $all = array_keys(RestaurantOrder::SERVICES);
        $this->assertSame($all, RestaurantOrders::customerField($branch));
        $this->actingAs($this->owner)->get(route('restaurant.tables.index', ['branch' => $branch->id]))->assertOk()
            ->assertSee('حقل العميل')->assertSee('name="customer[]" value="takeaway" class="rounded" checked', false);

        $save = fn (array $svc, array $cust) => $this->actingAs($this->owner)->post(route('restaurant.tables.pos-services'), ['branch_id' => $branch->id, 'services' => $svc, 'customer' => $cust]);
        $save($all, ['pickup', 'delivery', 'bad'])->assertSessionHasErrors('customer.2');
        $save($all, ['pickup', 'delivery'])->assertSessionHasNoErrors();
        $this->assertSame(['dine_in', 'takeaway'], $branch->fresh()->pos_customer_off);
        $this->assertSame(['pickup', 'delivery'], RestaurantOrders::customerField($branch->fresh()));
        $this->actingAs($this->owner)->get(route('restaurant.tables.index', ['branch' => $branch->id]))->assertOk()
            ->assertSee('name="customer[]" value="takeaway" class="rounded" >', false)
            ->assertSee('name="customer[]" value="pickup" class="rounded" checked', false);
        // نقطة البيع تأخذ القائمة نفسها، والحقل يبقى في الصفحة لينتقل بين الأنواع
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('id="rCust"', false);
        $this->assertSame(['pickup', 'delivery'], $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->viewData('restaurant')['customer']);

        // الاستلام بلا حقل عميل: الجوال وحده يكفي
        $save(['takeaway', 'pickup'], ['takeaway'])->assertSessionHasNoErrors();
        $this->assertSame(['takeaway'], RestaurantOrders::customerField($branch->fresh()));
        $this->send([['product_id' => $this->burger->id, 'quantity' => 1]], ['service' => 'pickup', 'table_id' => null, 'delivery' => ['phone' => '0501112233']])->assertCreated()
            ->assertJsonPath('order.delivery.phone', '0501112233');

        // كل الأنواع ظاهرة = بلا إعداد
        $save($all, $all)->assertSessionHasNoErrors();
        $this->assertNull($branch->fresh()->pos_customer_off);
    }

    public function test_the_kitchen_marks_items_sold_out_for_its_branch(): void
    {
        $branch = $this->register->branch_id;
        $this->actingAs($this->owner)->get(route('kitchen.index'))->assertOk()->assertSee('الأصناف النافدة')->assertViewHas('menu', fn ($m) => $m->pluck('name')->contains('برجر لحم'));
        $this->actingAs($this->owner)->postJson(route('kitchen.sold-out'), ['branch' => $branch, 'product_id' => $this->burger->id, 'sold_out' => true])
            ->assertOk()->assertJsonPath('sold_out', [$this->burger->id]);
        $this->actingAs($this->owner)->getJson(route('kitchen.feed', ['branch' => $branch]))->assertOk()->assertJsonPath('sold_out', [$this->burger->id]);
        // الكاشير يراه نافدًا، والخادم يرفض طلبه
        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertJsonPath('sold_out', [$this->burger->id]);
        $this->send([['product_id' => $this->burger->id, 'quantity' => 1]])->assertUnprocessable();
        $this->actingAs($this->owner)->postJson(route('kitchen.sold-out'), ['branch' => $branch, 'product_id' => $this->burger->id, 'sold_out' => false])->assertOk()->assertJsonPath('sold_out', []);

        // فرع منشأة أخرى أو صنفها مرفوض
        $other = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', '!=', $this->owner->establishment_id))->first();
        $this->actingAs($this->owner)->postJson(route('kitchen.sold-out'), ['branch' => $other->branch_id, 'product_id' => $this->burger->id, 'sold_out' => true])->assertNotFound();
        $foreign = Product::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        $this->actingAs($this->owner)->postJson(route('kitchen.sold-out'), ['branch' => $branch, 'product_id' => $foreign->id, 'sold_out' => true])->assertNotFound();
    }

    public function test_online_orders_reach_the_kitchen_when_accepted_and_close_with_their_invoice(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'food-shop', 'name' => 'مطعم أونلاين', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $place = fn (string $how) => OnlineOrder::where('number', $this->postJson(route('store.order', $store->slug), [
            'name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => $how, 'consent' => 1, 'address' => 'حي الياسمين، شارع 5',
            'items' => [['product_id' => $this->burger->id, 'quantity' => 2]],
        ])->assertCreated()->json('number'))->firstOrFail();

        // التوصيل: القبول يرسله إلى المطبخ ببيانات العميل، ولا يظهر في «الطاولات»
        $online = $place('delivery');
        $this->assertSame(0, $this->tickets()->count());
        $this->actingAs($this->owner)->post(route('online-orders.action', [$online, 'accept']))->assertRedirect();
        $order = RestaurantOrder::where('online_order_id', $online->id)->firstOrFail();
        $this->assertSame(['delivery', 'open', '0551112233', 'حي الياسمين، شارع 5'], [$order->service, $order->status, $order->delivery['phone'], $order->delivery['address']]);
        $this->assertStringContainsString($online->number, $order->notes);
        $this->assertSame([2.0, 'برجر لحم'], [(float) $this->ticketItems()[0]['qty'], $this->ticketItems()[0]['name']]);
        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertJsonCount(0, 'orders');
        $this->send([['product_id' => $this->burger->id, 'quantity' => 1]], ['service' => 'delivery', 'table_id' => null], $order)->assertUnprocessable();

        // الفاتورة تغلقه وتحمل رقمه
        $this->actingAs($this->owner)->postJson(route('online-orders.invoice', $online), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => 200]]])->assertCreated();
        $order->refresh();
        $this->assertSame('paid', $order->status);
        $this->assertSame($order->id, Invoice::findOrFail($order->invoice_id)->restaurant_order_id);
        $this->assertSame(1, $this->tickets()->count());

        // الإلغاء بعد القبول يُلغي ما في المطبخ بتذكرة
        $pickup = $place('pickup');
        $this->actingAs($this->owner)->post(route('online-orders.action', [$pickup, 'accept']))->assertRedirect();
        $linked = RestaurantOrder::where('online_order_id', $pickup->id)->first();
        $this->assertSame(['pickup', ['name' => 'سارة', 'phone' => '0551112233']], [$linked->service, $linked->delivery]); // الاستلام ببيانات الزبون بلا عنوان
        $this->actingAs($this->owner)->post(route('online-orders.action', [$pickup, 'cancel']), ['reason' => 'نفدت الكمية'])->assertRedirect();
        $this->assertSame('cancelled', RestaurantOrder::where('online_order_id', $pickup->id)->value('status'));
        $this->assertTrue((bool) ($this->ticketItems()[0]['void'] ?? false));

        // فاتورة مباشرة قبل القبول: يصل المطبخ ويُغلق معًا
        $direct = $place('pickup');
        $this->actingAs($this->owner)->postJson(route('online-orders.invoice', $direct), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => 200]]])->assertCreated();
        $this->assertSame('paid', RestaurantOrder::where('online_order_id', $direct->id)->value('status'));
        $this->assertSame(4, $this->tickets()->count());
    }

    public function test_a_sold_out_item_cannot_be_ordered_until_tomorrow(): void
    {
        $this->send([['product_id' => $this->burger->id, 'quantity' => 1]])->assertCreated();
        $order = $this->lastOrder();
        $mark = fn (bool $out) => $this->actingAs($this->owner)->postJson(route('restaurant.sold-out'), ['register' => $this->register->id, 'product_id' => $this->burger->id, 'sold_out' => $out]);
        $mark(true)->assertOk()->assertJsonPath('sold_out', [$this->burger->id]);
        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertJsonPath('sold_out', [$this->burger->id]);

        // لا يُطلب من جديد (حفظًا أو بيعًا مباشرًا)، وما طُلب قبل نفاده يُدفع ويُلغى عاديًا
        $this->send([['product_id' => $this->burger->id, 'quantity' => 2]], [], $order)->assertStatus(422)->assertJsonValidationErrors('items');
        $this->send([['product_id' => $this->burger->id, 'quantity' => 1], ['product_id' => $this->juice->id, 'quantity' => 1]], [], $order)->assertOk();
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->burger->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 100]],
            'restaurant' => ['service' => 'takeaway', 'items' => [['product_id' => $this->burger->id, 'quantity' => 1]]],
        ])->assertStatus(422);
        $order->refresh();
        $items = [['product_id' => $this->burger->id, 'quantity' => 1], ['product_id' => $this->juice->id, 'quantity' => 1]];
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => 100]],
            'restaurant' => ['order_id' => $order->id, 'revision' => $order->revision, 'service' => 'dine_in', 'table_id' => $this->table()->id, 'items' => $items],
        ])->assertCreated();

        // يعود متاحًا في اليوم التالي، أو بإلغاء «نفد»
        $this->travel(1)->days();
        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertJsonPath('sold_out', []);
        $this->travelBack();
        $mark(false)->assertOk()->assertJsonPath('sold_out', []);
        $this->send([['product_id' => $this->burger->id, 'quantity' => 1]], ['table_id' => $this->table(2)->id])->assertCreated();

        // صنف منشأة أخرى = 404
        $this->actingAs($this->owner)->postJson(route('restaurant.sold-out'), ['register' => $this->register->id, 'product_id' => Product::where('establishment_id', '!=', $this->owner->establishment_id)->value('id'), 'sold_out' => true])->assertNotFound();
    }
}
