<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DiningSection;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\User;
use App\Platform\ActivityAccess;
use App\Services\RegisterSessionService;
use App\Services\Seating;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** طريقة الجلوس في «محلي» (TAS-3703): طاولات أو جلسات أو غرف، بقائمة منظمة أو إدخال حر، واسم مخصص، ورمز QR اختياري */
class DineInSeatingTest extends TestCase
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
            'store_name' => 'مقهى الجلسات', 'owner_name' => 'سالم', 'email' => 'seats@food.test', 'phone' => '0501113703',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1',
            'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'seats@food.test')->firstOrFail();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->firstOrFail();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'قهوة عربية', 'sku' => 'C1', 'type' => 'service', 'unit' => 'حبة', 'price' => 20, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'C1'])->firstOrFail();
    }

    private function seating(array $body): TestResponse
    {
        return $this->actingAs($this->owner)->post(route('restaurant.tables.pos-seating'), ['branch_id' => $this->register->branch_id] + $body);
    }

    /** جلسات بإدخال حر، وغرف بقائمة منظمة اسم وحدتها «كابينة» بلا رمز QR، مع الطاولات */
    private function threeWays(): void
    {
        $this->seating([
            'types' => ['table', 'session', 'room'],
            'mode' => ['table' => 'list', 'session' => 'free', 'room' => 'list'],
            'qr' => ['table' => '1'],
            'name' => ['room' => 'كابينة'], 'name_en' => ['room' => 'Cabin'],
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function orders(): TestResponse
    {
        return $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertOk();
    }

    private function room(string $name = 'كابينة 1'): DiningTable
    {
        $section = DiningSection::where('branch_id', $this->register->branch_id)->firstOrFail();
        $this->actingAs($this->owner)->post(route('restaurant.tables.store'), ['dining_section_id' => $section->id, 'name' => $name, 'seats' => 6, 'unit_type' => 'room'])->assertSessionHasNoErrors();

        return DiningTable::where(['branch_id' => $this->register->branch_id, 'name' => $name])->firstOrFail();
    }

    private function send(array $over): TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('restaurant.orders.store'), $over + ['cash_register_id' => $this->register->id, 'service' => 'dine_in',
            'items' => [['product_id' => $this->burger->id, 'quantity' => 1]], 'total' => 0]);
    }

    public function test_without_a_setting_the_branch_keeps_listed_tables_with_qr(): void
    {
        $this->assertNull($this->register->branch->pos_seating);
        $r = $this->orders()->assertJsonPath('seating', [['key' => 'table', 'mode' => 'list', 'unit' => 'طاولة', 'label' => 'طاولات']]);
        $this->assertSame('table', $r->json('tables.0.unit_type'));
        $this->assertSame(32, strlen((string) $r->json('tables.0.qr')));
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('اختر الطاولة');
        // صفحة الطاولات فيها بطاقة طريقة الجلوس لأن «محلي» مفعّل
        $this->actingAs($this->owner)->get(route('restaurant.tables.index'))->assertOk()->assertSee('طريقة الجلوس في «محلي»')->assertSee('الإدخال الحر: يكتب الكاشير الرقم أو الاسم بلا قائمة.');
    }

    public function test_the_merchant_sets_ways_modes_names_and_qr_per_way(): void
    {
        $this->threeWays();
        $set = $this->register->branch->fresh()->pos_seating;
        $this->assertEquals(['mode' => 'free', 'qr' => false], $set['session']); // MySQL يرتّب مفاتيح JSON
        $this->assertEquals(['mode' => 'list', 'qr' => false, 'name' => 'كابينة', 'name_en' => 'Cabin'], $set['room']);
        $this->assertSame(['table', 'room'], Seating::listTypes($this->register->branch->fresh()));

        // الكاشير يرى الطرق الثلاث بأسمائها، وزر الاختيار «اختر المكان»، ونموذج الإدخال الحر للجلسات فقط
        $this->orders()->assertJsonPath('seating.1', ['key' => 'session', 'mode' => 'free', 'unit' => 'جلسة', 'label' => 'جلسات'])
            ->assertJsonPath('seating.2.unit', 'كابينة');
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('اختر المكان')->assertSee('data-rfree="session"', false)->assertDontSee('data-rfree="table"', false);

        // طاولات منظمة فقط = الإعداد الافتراضي (null)، ولا بد من طريقة واحدة على الأقل
        $this->seating(['types' => ['table'], 'mode' => ['table' => 'list'], 'qr' => ['table' => '1']])->assertSessionHasNoErrors();
        $this->assertNull($this->register->branch->fresh()->pos_seating);
        $this->seating(['types' => []])->assertSessionHasErrors('types');
        $this->seating(['types' => ['sofa']])->assertSessionHasErrors('types.0');
    }

    public function test_a_free_session_is_typed_by_the_cashier_and_shows_on_ticket_and_invoice(): void
    {
        $this->threeWays();
        $this->send(['seat_type' => 'session', 'seat_label' => '4'])->assertCreated();
        $order = RestaurantOrder::where('branch_id', $this->register->branch_id)->latest('id')->firstOrFail();
        $this->assertNull($order->dining_table_id);
        $this->assertSame(['session', '4'], [$order->seat_type, $order->seat_label]);
        $this->assertSame('جلسة 4', $order->place());
        $this->orders()->assertJsonPath('orders.0.place', 'جلسة 4')->assertJsonPath('orders.0.seat_type', 'session')->assertJsonPath('orders.0.seat_label', '4');
        // شاشة الطاولات: المحلي بلا طاولة من القائمة في قسمه، لا تحت «السفري والتوصيل»
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSeeInOrder(['id="rTables"', 'id="rSeatsWrap"', 'الطلبات المحلية المفتوحة', 'السفري والتوصيل'], false);
        $ticket = KitchenTicket::where('restaurant_order_id', $order->id)->firstOrFail();
        $this->actingAs($this->owner)->get(route('restaurant.tickets.print', $ticket))->assertOk()->assertSee('جلسة 4');

        // الاسم الذي يكتبه الكاشير كما هو، والدفع يحمل المكان إلى الفاتورة
        $r = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->burger->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 50]],
            'restaurant' => ['order_id' => $order->id, 'revision' => $order->fresh()->revision, 'service' => 'dine_in', 'seat_type' => 'session', 'seat_label' => 'الجلسة الخارجية',
                'items' => [['product_id' => $this->burger->id, 'quantity' => 1]]],
        ])->assertCreated();
        $invoice = Invoice::where('number', $r->json('number'))->firstOrFail();
        $this->assertSame('الجلسة الخارجية', $invoice->meta['restaurant']['table']);
        $this->assertSame('session', $invoice->meta['restaurant']['seat_type']);
        $this->actingAs($this->owner)->get(route('invoices.print', $invoice))->assertOk()->assertSee('الجلسة الخارجية');
    }

    public function test_free_entry_is_refused_for_a_listed_or_disabled_way(): void
    {
        // الطاولات قائمة منظمة: لا رقم حر لها
        $this->send(['seat_type' => 'table', 'seat_label' => '9'])->assertStatus(422)->assertJsonValidationErrors('seat_label');
        $this->send(['seat_type' => 'session', 'seat_label' => '2'])->assertStatus(422)->assertJsonValidationErrors('seat_label');
        $this->threeWays();
        $this->send(['seat_type' => 'session', 'seat_label' => '2'])->assertCreated();
    }

    public function test_listed_rooms_carry_their_name_and_follow_the_way_switches(): void
    {
        $this->threeWays();
        $room = $this->room();
        $this->assertSame('room', $room->unit_type);
        $tables = collect($this->orders()->json('tables'));
        $row = $tables->firstWhere('id', $room->id);
        $this->assertSame(['room', 'كابينة', null], [$row['unit_type'], $row['unit'], $row['qr']]); // رمز الغرف موقوف
        $this->assertNotNull($tables->firstWhere('unit_type', 'table')['qr']);

        // رمز الغرفة لا يفتح قائمة ولا يُطبع، وقائمة الطاولة تعمل
        $this->get(route('table.menu', $room->qr_token))->assertNotFound();
        $this->actingAs($this->owner)->get(route('restaurant.tables.qr', ['branch' => $this->register->branch_id, 'table' => $room->id]))->assertNotFound();

        $this->send(['table_id' => $room->id])->assertCreated();
        $order = RestaurantOrder::where('dining_table_id', $room->id)->firstOrFail();
        $this->assertSame(['room', 'كابينة 1'], [$order->seat_type, $order->place()]);

        // التاجر يوقف الغرف: تختفي من نقطة البيع ولا يُفتح عليها طلب جديد، والطلب القائم يبقى
        $this->seating(['types' => ['table', 'session'], 'mode' => ['table' => 'list', 'session' => 'free'], 'qr' => ['table' => '1']])->assertSessionHasNoErrors();
        $this->assertNull(collect($this->orders()->json('tables'))->firstWhere('id', $room->id));
        $other = $this->room('كابينة 2');
        $this->send(['table_id' => $other->id])->assertStatus(422)->assertJsonValidationErrors('table_id');
        $this->actingAs($this->owner)->get(route('restaurant.tables.index'))->assertOk()->assertSee('غير مفعّلة');
    }

    public function test_the_staff_app_gets_the_ways_and_can_send_a_free_seat(): void
    {
        $this->threeWays();
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/restaurant?register_id='.$this->register->id)->assertOk()
            ->assertJsonPath('data.seating.1.mode', 'free')->assertJsonPath('data.seating.2.unit', 'كابينة');
        $this->postJson('/api/v1/restaurant/orders', ['cash_register_id' => $this->register->id, 'service' => 'dine_in', 'seat_type' => 'session', 'seat_label' => '12',
            'items' => [['product_id' => $this->burger->id, 'quantity' => 1]]])->assertCreated()->assertJsonPath('order.place', 'جلسة 12');
    }

    public function test_english_names_follow_the_custom_english_name(): void
    {
        $this->threeWays();
        app()->setLocale('en');
        $branch = $this->register->branch->fresh();
        $this->assertSame('Cabin', Seating::unit($branch, 'room'));
        $this->assertSame('Table', Seating::unit($branch, 'table'));
        $this->assertSame('Choose a place', Seating::pickLabel($branch));
    }
}
