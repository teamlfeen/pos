<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Models\User;
use App\Services\MenuOrdering;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** المنيو الإلكتروني: صفحة الإعدادات وطرق الطلب لكل فرع، والطلب من قائمة الفرع بنوعه حتى نقطة البيع والمطبخ */
class MenuOrderingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم المنيو', 'owner_name' => 'سالم', 'email' => 'menu@food.test', 'phone' => '0501112266',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'menu@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function enable(array $ordering): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->register->branch), ['ordering' => $ordering])->assertSessionHasNoErrors()->assertSessionHas('status');
        auth()->logout();
    }

    private function order(array $data)
    {
        return $this->postJson(route('branch.menu.order', $this->register->branch->menu_token), $data + ['items' => [['product_id' => $this->burger->id, 'quantity' => 2]]]);
    }

    private function accept(int $id)
    {
        return $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', TableRequest::findOrFail($id)), ['register' => $this->register->id])->assertOk();
    }

    public function test_menu_page_is_in_the_sidebar_saves_methods_and_explains_how_to_enable_it(): void
    {
        $branch = $this->register->branch;
        $this->actingAs($this->owner)->get(route('menu-settings.index'))->assertOk()
            ->assertSee('طرق الطلب')->assertSee('استلام من السيارة')->assertSee('للعرض فقط')->assertSee($branch->menuUrl());
        $this->get(route('sales-policies.index'))->assertSee(route('menu-settings.index')); // في قائمة الإعدادات، لا تحت المبيعات (TAS-3928)
        $this->get(route('domains.index'))->assertSee('إعدادات المنيو وطرق الطلب')->assertSee($branch->menuUrl());

        $this->put(route('menu-settings.update', $branch), ['ordering' => [
            'pickup' => ['on' => 1, 'minutes' => 15, 'schedule' => 1],
            'delivery' => ['on' => 1, 'minutes' => 40, 'fee' => 12, 'min' => 50, 'area' => 'شمال الرياض'],
        ]])->assertRedirect(route('menu-settings.index', ['branch' => $branch->id]))->assertSessionHas('status');
        $s = $branch->fresh()->menu_ordering;
        $this->assertTrue($s['pickup']['on']);
        $this->assertFalse($s['curbside']['on']);
        $this->assertEquals(12.0, $s['delivery']['fee']);
        $this->assertSame('شمال الرياض', $s['delivery']['area']);
        $this->get(route('menu-settings.index'))->assertSee('الطلب متاح');
        $this->put(route('menu-settings.update', $branch), ['ordering' => ['delivery' => ['on' => 1, 'fee' => -3]]])->assertSessionHasErrors('ordering.delivery.fee');

        // فرع ليس مطعمًا: الصفحة تشرح خطوات التفعيل
        $branch->activity->update(['mode' => 'retail']);
        $this->get(route('menu-settings.index'))->assertOk()->assertSee('فعّل المنيو الإلكتروني في خطوتين')->assertSee(route('branches.index'));
    }

    public function test_branch_menu_asks_for_the_way_first_and_stays_view_only_without_methods(): void
    {
        $token = $this->register->branch->menu_token;
        $this->get('/m/'.$token)->assertOk()->assertDontSee('كيف تحب أن تطلب؟')->assertDontSee('إرسال الطلب');
        $this->order(['method' => 'pickup', 'name' => 'أحمد', 'phone' => '0551234567'])->assertForbidden();

        $this->enable(['pickup' => ['on' => 1, 'minutes' => 15], 'curbside' => ['on' => 1], 'delivery' => ['on' => 1, 'fee' => 10]]);
        $this->get('/m/'.$token)->assertOk()->assertSee('كيف تحب أن تطلب؟')->assertSee('استلام من المحل')->assertSee('استلام من السيارة')
            ->assertSee('رسوم التوصيل 10 ⃁')->assertSee('إرسال الطلب')->assertDontSee('data-way="dine_in"', false);
        $this->order(['method' => 'dine_in', 'name' => 'أحمد'])->assertStatus(422)->assertJsonValidationErrors('method');
    }

    public function test_pickup_order_waits_for_the_cashier_then_reaches_the_kitchen_with_the_customer(): void
    {
        $this->enable(['pickup' => ['on' => 1, 'schedule' => 1]]);
        $this->order(['method' => 'pickup', 'name' => 'أحمد'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $id = $this->order(['method' => 'pickup', 'name' => 'أحمد', 'phone' => '055 123 4567', 'notes' => 'صوص إضافي'])->assertCreated()->json('id');
        $req = TableRequest::findOrFail($id);
        $this->assertSame(['pending', 'pickup', null], [$req->status, $req->service, $req->dining_table_id]);
        $this->assertEquals(60.0, (float) $req->total);
        $this->assertSame('0551234567', $req->contact['phone']);
        $this->assertSame(0, KitchenTicket::where('branch_id', $this->register->branch_id)->count());
        $this->assertSame(1, $this->owner->notifications()->count());

        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertOk()
            ->assertJsonPath('requests.0.table', 'استلام من المحل')->assertJsonPath('requests.0.service', 'pickup')
            ->assertJsonPath('requests.0.contact', 'أحمد — 0551234567');
        auth()->logout();
        $this->getJson(route('branch.menu.status', $this->register->branch->menu_token).'?ids='.$id)->assertJsonPath('requests.0.status', 'pending');

        $order = RestaurantOrder::findOrFail($this->accept($id)->json('order.id'));
        $this->assertSame('pickup', $order->service);
        $this->assertNull($order->dining_table_id);
        $this->assertEquals(['name' => 'أحمد', 'phone' => '0551234567'], $order->delivery);
        $this->assertStringContainsString('صوص إضافي', $order->notes);
        $this->assertSame(1, KitchenTicket::where('restaurant_order_id', $order->id)->count());
        auth()->logout();
        $this->getJson(route('branch.menu.status', $this->register->branch->menu_token).'?ids='.$id)
            ->assertJsonPath('requests.0.status', 'accepted')->assertJsonPath('requests.0.number', $order->number)->assertJsonPath('requests.0.ready', false);
        KitchenTicket::where('restaurant_order_id', $order->id)->update(['status' => 'ready']);
        $this->getJson(route('branch.menu.status', $this->register->branch->menu_token).'?ids='.$id)->assertJsonPath('requests.0.ready', true);
    }

    public function test_curbside_needs_the_car_and_it_shows_on_the_order_and_ticket(): void
    {
        $this->enable(['curbside' => ['on' => 1]]);
        $this->order(['method' => 'curbside', 'name' => 'سارة', 'phone' => '0559998877'])->assertStatus(422)->assertJsonValidationErrors(['car.model', 'car.color', 'car.plate']);
        $id = $this->order(['method' => 'curbside', 'name' => 'سارة', 'phone' => '0559998877', 'car' => ['model' => 'كامري', 'color' => 'أبيض', 'plate' => 'ABC 1234'], 'spot' => 'الموقف 4'])->assertCreated()->json('id');
        $order = RestaurantOrder::findOrFail($this->accept($id)->json('order.id'));
        $this->assertSame('pickup', $order->service);
        $this->assertSame('سارة — 0559998877 — كامري — أبيض — لوحة ABC 1234 — الموقف: الموقف 4', $order->deliveryLine());
        $this->assertStringContainsString('استلام من السيارة', $order->notes);
    }

    public function test_delivery_checks_the_minimum_and_adds_the_fee_outside_the_kitchen(): void
    {
        $this->enable(['delivery' => ['on' => 1, 'fee' => 12, 'min' => 100]]);
        $this->order(['method' => 'delivery', 'name' => 'خالد', 'phone' => '0551112222', 'address' => 'حي النرجس، شارع 5'])->assertStatus(422)->assertJsonValidationErrors('items');
        $this->enable(['delivery' => ['on' => 1, 'fee' => 12, 'min' => 50]]);
        $this->order(['method' => 'delivery', 'name' => 'خالد', 'phone' => '0551112222'])->assertStatus(422)->assertJsonValidationErrors('address');
        $id = $this->order(['method' => 'delivery', 'name' => 'خالد', 'phone' => '0551112222', 'address' => 'حي النرجس، شارع 5', 'lat' => 24.8, 'lng' => 46.6])->assertCreated()->json('id');
        $this->assertEquals(72.0, (float) TableRequest::find($id)->total);
        $order = RestaurantOrder::findOrFail($this->accept($id)->json('order.id'));
        $this->assertSame('delivery', $order->service);
        $this->assertEquals(72.0, (float) $order->total);
        $this->assertSame('حي النرجس، شارع 5', $order->delivery['address']);
        $this->assertStringContainsString('maps.google.com/?q=24.8,46.6', $order->delivery['map']);
        $fee = collect($order->items)->firstWhere('name', 'رسوم التوصيل');
        $this->assertEquals(12.0, (float) $fee['price']);
        $ticket = KitchenTicket::where('restaurant_order_id', $order->id)->sole();
        $this->assertSame(['برجر لحم'], array_column($ticket->items, 'name'));
    }

    public function test_delivery_terms_show_the_zone_fees_and_minimum_instead_of_free(): void
    {
        $this->assertSame(['رسوم التوصيل 15 ⃁', 'الحد الأدنى للطلب 50 ⃁'], MenuOrdering::deliveryTerms([['fee' => 15, 'min' => 50]]));
        $this->assertSame(['توصيل مجاني'], MenuOrdering::deliveryTerms([['fee' => 0, 'min' => 0]]));
        $this->assertSame(['رسوم التوصيل من 10 ⃁', 'مجاني للطلب فوق 200 ⃁', 'الحد الأدنى للطلب حسب المنطقة'],
            MenuOrdering::deliveryTerms([['fee' => 10, 'min' => 0, 'free_over' => 150], ['fee' => 20, 'min' => 40, 'free_over' => 200]]));
        $this->assertSame(['توصيل مجاني لبعض المناطق، ورسومه في غيرها من 8 ⃁'], MenuOrdering::deliveryTerms([['fee' => 0, 'min' => 0], ['fee' => 8, 'min' => 0, 'free_over' => null]]));

        // كوكي مي: الرسوم والحد في المنطقة والإعداد العام صفر (BUG-3296)
        $this->register->branch->update(['lat' => 24.7, 'lng' => 46.6]);
        $this->enable(['delivery' => ['on' => 1, 'fee' => 0, 'min' => 0, 'zones' => json_encode([['name' => 'قريب', 'shape' => 'circle', 'radius' => 1, 'fee' => 15, 'min' => 50]])]]);
        $this->assertSame(['رسوم التوصيل 15 ⃁', 'الحد الأدنى للطلب 50 ⃁'], MenuOrdering::forMenu($this->register->branch->fresh())['methods']['delivery']['terms']);
        $this->get(route('branch.menu', $this->register->branch->menu_token))->assertOk()
            ->assertSee('رسوم التوصيل 15 ⃁ · الحد الأدنى للطلب 50 ⃁', false)->assertDontSee('<span data-delivery-terms>توصيل مجاني', false);
    }

    public function test_delivery_gift_and_address_notes_reach_the_order_the_ticket_and_survive_pos_edits(): void
    {
        $this->register->branch->update(['lat' => 24.7, 'lng' => 46.6]);
        $this->enable(['delivery' => ['on' => 1, 'fee' => 0, 'min' => 0, 'zones' => json_encode([['name' => 'قريب', 'shape' => 'circle', 'radius' => 3, 'fee' => 9, 'min' => 0]])]]);
        // شريط البحث في خريطة التوصيل وحقول الهدية والعناوين المحفوظة (TAS-3122)
        $this->get(route('branch.menu', $this->register->branch->menu_token))->assertOk()
            ->assertSee('id="mAddr"', false)->assertSee('data-deliver-for', false)->assertSee('التوصيل لي')->assertSee('id="mWhere"', false)->assertSee('data-map-search', false)->assertSee('id="fGift"', false)->assertSee('id="fLandmark"', false)->assertSee('id="fAddrs"', false)->assertDontSee('id="fLoc"', false);

        $base = ['method' => 'delivery', 'name' => 'خالد', 'phone' => '0551112222', 'address' => 'حي الورود، شارع 3', 'lat' => 24.71, 'lng' => 46.6];
        $this->order($base + ['gift' => ['card' => 'مبروك']])->assertStatus(422)->assertJsonValidationErrors(['gift.name', 'gift.phone']);
        // خارج المناطق مرفوض حتى مع الهدية، والرسوم من المنطقة
        $this->order(['lat' => 25.5] + $base + ['gift' => ['name' => 'سارة', 'phone' => '0559998877']])->assertStatus(422)->assertJsonValidationErrors('lat');
        $id = $this->order($base + ['landmark' => 'الشقة 4، بجوار الصيدلية', 'gift' => ['name' => 'سارة', 'phone' => '055 999 8877', 'card' => 'كل عام وأنتِ بخير', 'hide_price' => true]])->assertCreated()->json('id');
        $req = TableRequest::find($id);
        $this->assertEquals(['name' => 'سارة', 'phone' => '0559998877', 'card' => 'كل عام وأنتِ بخير', 'hide_price' => true], $req->contact['gift']);
        $this->assertSame('الشقة 4، بجوار الصيدلية', $req->contact['landmark']);
        $this->assertEquals(69.0, (float) $req->total);
        $this->assertStringContainsString('هدية إلى سارة (0559998877) — لا يُرفق السعر — البطاقة: كل عام وأنتِ بخير', MenuOrdering::line($req));

        $order = RestaurantOrder::findOrFail($this->accept($id)->json('order.id'));
        $this->assertSame('سارة', $order->delivery['gift']['name']);
        $this->assertSame('الشقة 4، بجوار الصيدلية', $order->delivery['landmark']);
        $ticket = KitchenTicket::where('restaurant_order_id', $order->id)->sole();
        $this->actingAs($this->owner)->get(route('restaurant.tickets.print', $ticket))->assertOk()
            ->assertSee('مستلم الهدية')->assertSee('0559998877')->assertSee('البطاقة: كل عام وأنتِ بخير')->assertSee('لا تُرفق الفاتورة ولا السعر مع الطلب')->assertSee('علامة مميزة: الشقة 4، بجوار الصيدلية');
        // تعديل الطلب في نقطة البيع لا يرسل الهدية، فتبقى
        $this->assertSame('سارة', app(\App\Services\RestaurantOrders::class)->save($this->owner, $this->register, ['service' => 'delivery', 'items' => [['product_id' => $this->burger->id, 'quantity' => 3]],
            'delivery' => ['name' => 'خالد', 'phone' => '0551112222', 'address' => 'حي الورود، شارع 3']], $order->fresh())[0]->delivery['gift']['name']);
    }

    public function test_delivery_map_uses_the_platform_google_key_and_the_cart_shows_item_thumbnails(): void
    {
        $this->register->branch->update(['lat' => 24.7, 'lng' => 46.6]);
        $this->enable(['delivery' => ['on' => 1, 'zones' => json_encode([['name' => 'قريب', 'shape' => 'circle', 'radius' => 3, 'fee' => 9, 'min' => 0]])]]);
        $url = route('branch.menu', $this->register->branch->menu_token);
        // بلا مفتاح: خريطة OpenStreetMap وبحثها، ولا مفتاح في الصفحة
        $this->get($url)->assertOk()->assertDontSee('name="maps-key"', false)->assertSee('data-map-search', false);

        // مفتاح Google من لوحة المنصة (TAS-3151) يصل صفحة المنيو فترسم به الخريطة والبحث
        $admin = \App\Models\PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->put(route('admin.maps.update'), ['key' => 'AIzaSyTestKey_0123456789abcdefghij'])->assertSessionHas('status');
        $this->actingAs($admin, 'platform')->get(route('admin.maps.edit'))->assertOk()->assertSee('Places API (New)');
        auth('platform')->logout();
        $this->get($url)->assertOk()->assertSee('<meta name="maps-key" content="AIzaSyTestKey_0123456789abcdefghij">', false);

        // صورة الصنف المصغرة في السلة، وبلا صورة شعار المتجر أو أول حرف من اسمه
        $this->burger->update(['image_path' => 'products/burger.jpg']);
        $page = $this->get($url)->assertOk()->assertSee('data-cart-thumb', false)->assertSee('const LOGO = null', false);
        $this->assertMatchesRegularExpression('~u0022thumb\\\\u0022:\\\\u0022[^,]*products\\W+t\\W+burger\.jpg~', $page->getContent());
    }

    public function test_cloud_branch_delivers_around_its_kitchen_location_or_pickup_point_without_showing_it(): void
    {
        // BUG-3291: الفرع السحابي لا يحفظ موقعًا، فكانت كل دائرة توصيل ترفض كل عنوان
        $branch = $this->register->branch;
        $branch->forceFill(['site_type' => 'cloud'])->save();
        $zones = json_encode([['name' => 'قريب', 'shape' => 'circle', 'radius' => 2, 'fee' => 7, 'min' => 0]]);
        $this->enable(['delivery' => ['on' => 1, 'zones' => $zones], 'point' => ['on' => 1, 'name' => 'بوابة 2', 'lat' => 24.7, 'lng' => 46.6]]);
        $this->assertNull($branch->fresh()->lat);
        $this->assertEquals(['lat' => 24.7, 'lng' => 46.6, 'hidden' => true], MenuOrdering::origin($branch->fresh()));
        $base = ['method' => 'delivery', 'name' => 'خالد', 'phone' => '0551112222', 'address' => 'حي الورود'];
        $this->order($base + ['lat' => 24.71, 'lng' => 46.6])->assertCreated();
        // كوكي مي: الاستلام من النقطة موقوف وموقعها محفوظ، فيبقى مركز التوصيل
        $this->enable(['delivery' => ['on' => 1, 'zones' => $zones], 'point' => ['on' => 0, 'lat' => 24.7, 'lng' => 46.6]]);
        $this->assertEquals(['lat' => 24.7, 'lng' => 46.6, 'hidden' => true], MenuOrdering::origin($branch->fresh()));
        // موقع المطبخ من محرر المناطق يُحفظ في إعدادات الطلب لا في الفرع، ويبقى عند الحفظ التالي
        $this->enable(['delivery' => ['on' => 1, 'zones' => $zones], 'lat' => 21.5, 'lng' => 39.2]);
        $this->enable(['delivery' => ['on' => 1, 'zones' => $zones]]);
        $this->assertNull($branch->fresh()->lat);
        $this->assertEquals(['lat' => 21.5, 'lng' => 39.2, 'hidden' => true], MenuOrdering::origin($branch->fresh()));
        $this->order($base + ['lat' => 24.71, 'lng' => 46.6, 'phone' => '0551112223'])->assertStatus(422)->assertJsonValidationErrors('lat');
        $this->order($base + ['lat' => 21.51, 'lng' => 39.2, 'phone' => '0551112224'])->assertCreated();
    }

    public function test_gift_is_ignored_outside_delivery(): void
    {
        $this->enable(['pickup' => ['on' => 1]]);
        $id = $this->order(['method' => 'pickup', 'name' => 'خالد', 'phone' => '0551112222', 'gift' => ['name' => 'سارة', 'phone' => '0559998877'], 'landmark' => 'x'])->assertCreated()->json('id');
        $this->assertArrayNotHasKey('gift', TableRequest::find($id)->contact);
        $this->assertArrayNotHasKey('landmark', TableRequest::find($id)->contact);
    }

    public function test_dine_in_joins_the_table_order_or_opens_one_without_a_table(): void
    {
        $this->enable(['dine_in' => ['on' => 1]]);
        $table = DiningTable::where(['branch_id' => $this->register->branch_id, 'name' => 'طاولة 3'])->firstOrFail();
        $this->get('/m/'.$this->register->branch->menu_token)->assertSee('طاولة 3');
        $other = DiningTable::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => CashRegister::where('id', '!=', $this->register->id)->value('branch_id') ?? $this->register->branch_id, 'name' => 'غريبة', 'is_active' => false]);
        $this->order(['method' => 'dine_in', 'name' => 'منى', 'table_id' => $other->id])->assertStatus(422)->assertJsonValidationErrors('table_id');

        $id = $this->order(['method' => 'dine_in', 'name' => 'منى', 'table_id' => $table->id, 'guests' => 2])->assertCreated()->json('id');
        $order = RestaurantOrder::findOrFail($this->accept($id)->json('order.id'));
        $this->assertSame([$table->id, 'dine_in', 2], [$order->dining_table_id, $order->service, $order->guests]);
        $this->assertStringContainsString('منى', $order->notes);
        auth()->logout();

        $id2 = $this->order(['method' => 'dine_in', 'name' => 'ليلى'])->assertCreated()->json('id');
        $order2 = RestaurantOrder::findOrFail($this->accept($id2)->json('order.id'));
        $this->assertNotSame($order->id, $order2->id);
        $this->assertSame(['dine_in', null], [$order2->service, $order2->dining_table_id]);
        $this->assertStringContainsString('ليلى', $order2->notes);
    }

    public function test_pending_orders_per_phone_are_limited(): void
    {
        $this->enable(['pickup' => ['on' => 1]]);
        foreach (range(1, 3) as $i) {
            $this->order(['method' => 'pickup', 'name' => 'أحمد', 'phone' => '0551234567'])->assertCreated();
            $this->app['cache']->flush(); // حد الطلبات في الدقيقة له اختباره في الطاولات
        }
        $this->order(['method' => 'pickup', 'name' => 'أحمد', 'phone' => '0551234567'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->order(['method' => 'pickup', 'name' => 'علي', 'phone' => '0557654321'])->assertCreated();
    }
}
