<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\KitchenTicket;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Models\User;
use App\Services\MenuOrdering;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** إعدادات طرق الطلب في المنيو (TAS-2965): منطقة التوصيل، وخيارات الجلوس، وحقول السيارة، ونقطة الاستلام، والطلب المجدول */
class MenuOrderingOptionsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Branch $branch;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        // الثلاثاء 12:00 بتوقيت العرض
        $this->travelTo(Carbon::create(2026, 12, 1, 12, 0, 0, config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الخيارات', 'owner_name' => 'سالم', 'email' => 'opts@food.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'opts@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->branch = $this->register->branch;
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function enable(array $ordering): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->branch), ['ordering' => $ordering])->assertSessionHasNoErrors();
        auth()->logout();
        $this->branch->refresh();
    }

    private function order(array $data)
    {
        return $this->postJson(route('branch.menu.order', $this->branch->menu_token), $data + ['items' => [['product_id' => $this->burger->id, 'quantity' => 2]]]);
    }

    private function accept(int $id)
    {
        return $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', TableRequest::findOrFail($id)), ['register' => $this->register->id])->assertOk();
    }

    private function hours(string $from, string $to): void
    {
        $layout = (array) $this->branch->menu_layout;
        $layout['hours'] = ['on' => true, 'from' => $from, 'to' => $to, 'days' => [0, 1, 2, 3, 4, 5, 6]];
        $this->branch->forceFill(['menu_layout' => $layout])->save();
    }

    public function test_settings_page_shows_every_method_option_and_saves_them(): void
    {
        $this->actingAs($this->owner)->get(route('menu-settings.index'))->assertOk()
            ->assertSee('مناطق التوصيل')->assertSee('عوائل')->assertSee('جلسة معزولة')->assertSee('رقم اللوحة')->assertSee('نقطة الاستلام')->assertSee('الطلب المجدول');
        auth()->logout();
        $this->enable([
            'dine_in' => ['on' => 1, 'seating' => ['families'], 'sessions' => ['open', 'private'], 'guests' => 1, 'max_guests' => 8, 'timing' => 'both'],
            'curbside' => ['on' => 1, 'fields' => ['model' => 'off', 'color' => 'optional', 'plate' => 'required', 'spot' => 'off']],
            'delivery' => ['on' => 1, 'fee' => 10, 'zones' => json_encode([['name' => 'قريب', 'shape' => 'circle', 'radius' => 3, 'fee' => 5], ['shape' => 'polygon', 'points' => [[1, 1]]]])],
            'schedule' => ['slot' => 60, 'days' => 1, 'lead' => 45, 'capacity' => 2, 'hours' => 1],
            'point' => ['on' => 1, 'name' => 'بوابة 3 — مجمع المطابخ', 'address' => 'حي الملقا'],
            'lat' => 24.7, 'lng' => 46.6,
        ]);
        $s = MenuOrdering::settings($this->branch);
        $this->assertSame(['families'], $s['dine_in']['seating']);
        $this->assertSame(['open', 'private'], $s['dine_in']['sessions']);
        $this->assertSame(8, $s['dine_in']['max_guests']);
        $this->assertSame('both', $s['dine_in']['timing']);
        $this->assertSame(['model' => 'off', 'color' => 'optional', 'plate' => 'required', 'spot' => 'off'], $s['curbside']['fields']);
        $this->assertCount(1, $s['delivery']['zones']); // المضلع بنقطة واحدة يُهمل
        // الصيغة القديمة (days) تُحفظ مدة بالأيام (TAS-3637)
        $this->assertSame(['slot' => 60, 'ahead' => 1, 'unit' => 'day', 'lead' => 45, 'capacity' => 2, 'hours' => true, 'mode' => 'slots', 'times' => []], MenuOrdering::schedule($this->branch));
        $this->assertSame('بوابة 3 — مجمع المطابخ', MenuOrdering::point($this->branch)['name']);
        $this->assertEqualsWithDelta(24.7, $this->branch->lat, 0.0001);
    }

    public function test_delivery_zone_sets_the_fee_and_rejects_outside_locations(): void
    {
        $this->branch->forceFill(['lat' => 24.7, 'lng' => 46.6])->save();
        $square = [[24.80, 46.70], [24.80, 46.80], [24.90, 46.80], [24.90, 46.70]];
        $this->enable(['delivery' => ['on' => 1, 'fee' => 20, 'zones' => json_encode([
            ['name' => 'قريب', 'shape' => 'circle', 'radius' => 3, 'fee' => 7, 'min' => 50],
            ['name' => 'الشمال', 'shape' => 'polygon', 'points' => $square, 'fee' => 15],
        ])]]);
        $base = ['method' => 'delivery', 'name' => 'منى', 'phone' => '0551234500', 'address' => 'شارع 1'];
        $this->order($base)->assertStatus(422)->assertJsonValidationErrors('lat');
        $this->order($base + ['lat' => 25.5, 'lng' => 47.5])->assertStatus(422)->assertJsonValidationErrors('lat');

        $id = $this->order($base + ['lat' => 24.71, 'lng' => 46.61])->assertCreated()->json('id');
        $req = TableRequest::findOrFail($id);
        $this->assertSame(['قريب', 7], [$req->contact['zone'], (int) $req->contact['fee']]);
        $this->assertEquals(67.0, (float) $req->total);

        $id = $this->order(['phone' => '0551234501'] + $base + ['lat' => 24.85, 'lng' => 46.75])->assertCreated()->json('id');
        $this->assertSame('الشمال', TableRequest::findOrFail($id)->contact['zone']);
        // حد المنطقة الأدنى
        $this->order(['phone' => '0551234502', 'items' => [['product_id' => $this->burger->id, 'quantity' => 1]]] + $base + ['lat' => 24.71, 'lng' => 46.61])
            ->assertStatus(422)->assertJsonValidationErrors('items');
    }

    public function test_dine_in_offers_only_the_seating_the_merchant_enabled(): void
    {
        $this->enable(['dine_in' => ['on' => 1, 'seating' => ['families', 'individuals'], 'sessions' => ['private'], 'guests' => 1, 'max_guests' => 6]]);
        $this->get(route('branch.menu', $this->branch->menu_token))->assertOk()->assertSee('عوائل')->assertSee('جلسة معزولة')->assertDontSee('جلسة مكشوفة');
        $base = ['method' => 'dine_in', 'name' => 'أسرة خالد', 'guests' => 4];
        $this->order($base)->assertStatus(422)->assertJsonValidationErrors('seating');
        $this->order($base + ['seating' => 'families', 'session' => 'open'])->assertStatus(422)->assertJsonValidationErrors('session');
        $this->order(['guests' => 9, 'seating' => 'families'] + $base)->assertStatus(422)->assertJsonValidationErrors('guests');
        $id = $this->order($base + ['seating' => 'families'])->assertCreated()->json('id');
        $req = TableRequest::findOrFail($id);
        $this->assertSame(['عوائل', 'جلسة معزولة'], [$req->contact['seating'], $req->contact['session']]);
        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertOk()
            ->assertJsonPath('requests.0.contact', 'أسرة خالد — عوائل — جلسة معزولة');
        $order = RestaurantOrder::findOrFail($this->accept($id)->json('order.id'));
        $this->assertStringContainsString('عوائل — جلسة معزولة', $order->notes);
    }

    public function test_curbside_asks_for_the_fields_the_merchant_chose(): void
    {
        $this->enable(['curbside' => ['on' => 1, 'fields' => ['model' => 'off', 'color' => 'optional', 'plate' => 'required', 'spot' => 'off']]]);
        $base = ['method' => 'curbside', 'name' => 'فهد', 'phone' => '0551230000'];
        $this->order($base)->assertStatus(422)->assertJsonValidationErrors('car.plate')->assertJsonMissingValidationErrors(['car.model', 'car.color']);
        $id = $this->order($base + ['car' => ['plate' => 'أ ب ج 123']])->assertCreated()->json('id');
        $this->assertSame('لوحة أ ب ج 123', TableRequest::findOrFail($id)->contact['car']);
        $order = RestaurantOrder::findOrFail($this->accept($id)->json('order.id'));
        $this->assertSame('لوحة أ ب ج 123', $order->delivery['car']);
    }

    public function test_cloud_kitchen_pickup_point_replaces_the_shop(): void
    {
        $this->enable(['pickup' => ['on' => 1], 'point' => ['on' => 1, 'name' => 'بوابة 3 — مجمع المطابخ', 'address' => 'حي الملقا']]);
        $this->get(route('branch.menu', $this->branch->menu_token))->assertOk()->assertSee('بوابة 3 — مجمع المطابخ')->assertSee('حي الملقا');
        $id = $this->order(['method' => 'pickup', 'name' => 'سعد', 'phone' => '0551239999'])->assertCreated()->json('id');
        $this->assertSame('بوابة 3 — مجمع المطابخ', TableRequest::findOrFail($id)->contact['point']);
        $order = RestaurantOrder::findOrFail($this->accept($id)->json('order.id'));
        $this->assertStringContainsString('نقطة الاستلام: بوابة 3', $order->notes);
    }

    public function test_scheduled_order_reaches_the_kitchen_before_its_time_by_the_prep_minutes(): void
    {
        $this->hours('10:00', '22:00');
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 20, 'timing' => 'both'], 'schedule' => ['slot' => 30, 'days' => 1, 'lead' => 60, 'capacity' => 1, 'hours' => 1]]);
        $slots = MenuOrdering::slots($this->branch, 'pickup');
        $this->assertSame('13:00', $slots[0]['slots'][0]['time']); // 12:00 + ساعة
        $this->assertSame('21:30', last($slots[0]['slots'])['time']); // ضمن ساعات العمل
        $this->assertSame('غدًا', $slots[1]['label']);
        $this->assertSame('10:00', $slots[1]['slots'][0]['time']);

        $base = ['method' => 'pickup', 'name' => 'نورة', 'phone' => '0551231111', 'when' => 'scheduled'];
        $this->order($base + ['at' => '2026-12-01 12:30'])->assertStatus(422)->assertJsonValidationErrors('at'); // قبل المهلة
        $this->order($base + ['at' => '2026-12-01 23:00'])->assertStatus(422)->assertJsonValidationErrors('at'); // خارج الساعات
        $this->order($base + ['at' => '2026-12-03 13:00'])->assertStatus(422)->assertJsonValidationErrors('at'); // أبعد من الأيام المسموحة
        $id = $this->order($base + ['at' => '2026-12-01 14:00'])->assertCreated()->json('id');
        $this->assertSame('مجدول: اليوم 14:00 — نورة — 0551231111', MenuOrdering::line(TableRequest::findOrFail($id)));
        // السعة: نافذة واحدة لكل موعد
        $this->order(['phone' => '0551232222'] + $base + ['at' => '2026-12-01 14:00'])->assertStatus(422)->assertJsonValidationErrors('at');
        $this->assertNotContains('2026-12-01 14:00', collect(MenuOrdering::slots($this->branch, 'pickup'))->pluck('slots')->flatten(1)->pluck('at'));

        // التأكيد لا يرسل إلى المطبخ، والأمر يرسله عند 13:40 (14:00 − 20 دقيقة)
        $res = $this->accept($id)->assertJsonPath('order.scheduled', 'اليوم 14:00');
        $order = RestaurantOrder::findOrFail($res->json('order.id'));
        $this->assertTrue($order->held);
        $this->assertSame(0, KitchenTicket::where('restaurant_order_id', $order->id)->count());
        $this->assertSame('اليوم 14:00', $order->delivery['time']);
        $this->travelTo(Carbon::create(2026, 12, 1, 13, 30, 0, config('app.display_timezone')));
        $this->artisan('restaurant:release-scheduled')->assertSuccessful();
        $this->assertSame(0, KitchenTicket::where('restaurant_order_id', $order->id)->count());
        $this->travelTo(Carbon::create(2026, 12, 1, 13, 41, 0, config('app.display_timezone')));
        $this->artisan('restaurant:release-scheduled')->assertSuccessful();
        $this->assertSame(1, KitchenTicket::where('restaurant_order_id', $order->id)->count());
        $this->assertFalse($order->fresh()->held);
    }

    public function test_instant_order_stops_outside_hours_and_suggests_the_next_slot(): void
    {
        $this->hours('16:00', '23:00');
        $this->enable(['pickup' => ['on' => 1, 'timing' => 'both'], 'delivery' => ['on' => 1, 'timing' => 'now'], 'schedule' => ['slot' => 30, 'days' => 2, 'lead' => 30, 'hours' => 1]]);
        $this->order(['method' => 'pickup', 'name' => 'ريم', 'phone' => '0551233333'])->assertStatus(422)
            ->assertJsonValidationErrors(['items' => 'أقرب موعد متاح اليوم 16:00']);
        $this->order(['method' => 'delivery', 'name' => 'ريم', 'phone' => '0551233333', 'address' => 'شارع'])->assertStatus(422)
            ->assertJsonValidationErrors(['items' => 'الطلب من المنيو متاح']);
        $this->order(['method' => 'delivery', 'name' => 'ريم', 'phone' => '0551233333', 'address' => 'شارع', 'when' => 'scheduled', 'at' => '2026-12-01 16:00'])
            ->assertStatus(422)->assertJsonValidationErrors('at');
        $this->order(['method' => 'pickup', 'name' => 'ريم', 'phone' => '0551233333', 'when' => 'scheduled', 'at' => '2026-12-01 16:00'])->assertCreated();
    }

    public function test_merchant_sets_the_advance_limit_in_months_and_the_customer_picks_any_date_within_it(): void
    {
        // TAS-3637: شهران، والعميل يختار تاريخًا من التقويم؛ الأيام الأولى مع المنيو وما بعدها من /m/{token}/slots
        $this->hours('10:00', '22:00');
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 20, 'timing' => 'both'], 'delivery' => ['on' => 1, 'timing' => 'now'],
            'schedule' => ['slot' => 60, 'ahead' => 2, 'unit' => 'month', 'lead' => 30, 'capacity' => 1, 'hours' => 1]]);
        $this->assertSame(['slot' => 60, 'ahead' => 2, 'unit' => 'month', 'lead' => 30, 'capacity' => 1, 'hours' => true, 'mode' => 'slots', 'times' => []], MenuOrdering::schedule($this->branch));
        $this->assertSame('2027-02-01', MenuOrdering::lastDay($this->branch)->format('Y-m-d'));
        $this->assertSame('شهران', MenuOrdering::aheadText($this->branch));
        $this->assertCount(MenuOrdering::PRELOAD_DAYS + 1, MenuOrdering::slots($this->branch, 'pickup')); // اليوم + 7 أيام فقط
        $this->assertSame(['min' => '2026-12-01', 'max' => '2027-02-01', 'ahead' => 'شهران'], MenuOrdering::forMenu($this->branch)['methods']['pickup']['range']);

        $url = fn ($way, $date) => route('branch.menu.slots', [$this->branch->menu_token, 'way' => $way, 'date' => $date]);
        $this->getJson($url('pickup', '2027-01-20'))->assertOk()->assertJsonPath('day.date', '2027-01-20')->assertJsonPath('day.slots.0.time', '10:00');
        $this->getJson($url('pickup', '2027-02-02'))->assertOk()->assertJsonPath('day', null); // بعد الحد
        $this->getJson($url('pickup', '2026-11-30'))->assertOk()->assertJsonPath('day', null); // أمس
        $this->getJson($url('delivery', '2027-01-20'))->assertNotFound(); // فوري فقط
        $this->getJson($url('pickup', '20-01-2027'))->assertStatus(422);

        $base = ['method' => 'pickup', 'name' => 'هند', 'phone' => '0551235555', 'when' => 'scheduled'];
        $this->order($base + ['at' => '2027-02-02 12:00'])->assertStatus(422)->assertJsonValidationErrors(['at' => 'الطلب المسبق متاح حتى 01/02/2027 (شهران)']);
        $this->order($base + ['at' => '2027-01-20 23:00'])->assertStatus(422)->assertJsonValidationErrors('at'); // خارج الساعات
        $id = $this->order($base + ['at' => '2027-01-20 12:00'])->assertCreated()->json('id');
        // السعة بموعد الطلب البعيد نفسه
        $this->order(['phone' => '0551236666'] + $base + ['at' => '2027-01-20 12:00'])->assertStatus(422)->assertJsonValidationErrors('at');
        $this->assertNotContains('2027-01-20 12:00', collect($this->getJson($url('pickup', '2027-01-20'))->json('day.slots'))->pluck('at'));
        $this->order(['phone' => '0551236666'] + $base + ['at' => '2027-02-01 21:00'])->assertCreated(); // آخر يوم مسموح

        // يُحجز عند التأكيد ويصل المطبخ قبل موعده بمدة التحضير
        $res = $this->accept($id);
        $order = RestaurantOrder::findOrFail($res->json('order.id'));
        $this->assertTrue($order->held);
        $this->travelTo(Carbon::create(2027, 1, 20, 11, 41, 0, config('app.display_timezone')));
        $this->artisan('restaurant:release-scheduled')->assertSuccessful();
        $this->assertSame(1, KitchenTicket::where('restaurant_order_id', $order->id)->count());
    }

    public function test_advance_limit_in_days_and_a_year_and_the_settings_page(): void
    {
        $this->enable(['pickup' => ['on' => 1, 'timing' => 'scheduled'], 'schedule' => ['slot' => 30, 'ahead' => 3, 'unit' => 'day', 'lead' => 0, 'hours' => 0]]);
        $this->assertSame('2026-12-04', MenuOrdering::lastDay($this->branch)->format('Y-m-d'));
        $this->assertSame('3 أيام', MenuOrdering::aheadText($this->branch));
        $this->assertCount(4, MenuOrdering::slots($this->branch, 'pickup'));
        $base = ['method' => 'pickup', 'name' => 'هند', 'phone' => '0551237777', 'when' => 'scheduled'];
        $this->order($base + ['at' => '2026-12-05 10:00'])->assertStatus(422)->assertJsonValidationErrors('at');
        $this->order($base + ['at' => '2026-12-04 23:30'])->assertCreated();

        $this->enable(['pickup' => ['on' => 1, 'timing' => 'scheduled'], 'schedule' => ['slot' => 30, 'ahead' => 1, 'unit' => 'year', 'lead' => 0, 'hours' => 0]]);
        $this->assertSame(['ahead' => 1, 'unit' => 'year'], array_intersect_key(MenuOrdering::schedule($this->branch), array_flip(['ahead', 'unit'])));
        $this->assertSame('2027-12-01', MenuOrdering::lastDay($this->branch)->format('Y-m-d'));
        $this->assertSame('سنة', MenuOrdering::aheadText($this->branch));
        $this->order($base + ['phone' => '0551238888', 'at' => '2027-11-30 09:00'])->assertCreated();
        // الحد لكل وحدة: لا يتجاوز سنة
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->branch), ['ordering' => ['schedule' => ['ahead' => 400, 'unit' => 'day']]])->assertSessionHasErrors('ordering.schedule.ahead');
        $this->enable(['pickup' => ['on' => 1, 'timing' => 'scheduled'], 'schedule' => ['ahead' => 30, 'unit' => 'month']]);
        $this->assertSame(12, MenuOrdering::schedule($this->branch->refresh())['ahead']);
        $this->actingAs($this->owner)->get(route('menu-settings.index'))->assertOk()->assertSee('أقصى مدة للطلب المسبق')->assertSee('name="ordering[schedule][unit]"', false);
    }

    public function test_scheduled_only_method_requires_a_time(): void
    {
        $this->enable(['pickup' => ['on' => 1, 'timing' => 'scheduled']]);
        $this->order(['method' => 'pickup', 'name' => 'ريم', 'phone' => '0551234444'])->assertStatus(422)->assertJsonValidationErrors('at');
    }
}
