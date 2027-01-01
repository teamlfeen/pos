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
use App\Models\TableRequest;
use App\Models\User;
use App\Platform\ActivityAccess;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** نوعا الطاولات (TAS-3937): المرقمة تُشغل بطلب واحد، ومنطقة الجلوس بلا ترقيم تأخذ طلبات كثيرة بوصف مكان كل طلب */
class OpenSeatingTablesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $coffee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        ActivityAccess::saveDefaults(false, [], false);
        $this->signupStore([
            'store_name' => 'مقهى الحديقة', 'owner_name' => 'سالم', 'email' => 'open@food.test', 'phone' => '0501113937',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1',
            'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'open@food.test')->firstOrFail();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->firstOrFail();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'قهوة عربية', 'sku' => 'C1', 'type' => 'service', 'unit' => 'حبة', 'price' => 20, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->coffee = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'C1'])->firstOrFail();
    }

    private function area(array $over = []): DiningTable
    {
        $section = DiningSection::where('branch_id', $this->register->branch_id)->firstOrFail();
        $this->actingAs($this->owner)->post(route('restaurant.tables.store'), $over + ['dining_section_id' => $section->id, 'name' => 'الجلسات الخارجية', 'open_seating' => '1'])
            ->assertSessionHasNoErrors();

        return DiningTable::where(['branch_id' => $this->register->branch_id, 'name' => $over['name'] ?? 'الجلسات الخارجية'])->firstOrFail();
    }

    private function send(array $over): TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('restaurant.orders.store'), $over + ['cash_register_id' => $this->register->id, 'service' => 'dine_in',
            'items' => [['product_id' => $this->coffee->id, 'quantity' => 1]], 'total' => 0]);
    }

    private function orders(): TestResponse
    {
        return $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertOk();
    }

    public function test_the_tables_page_sets_up_an_open_area_with_optional_capacity(): void
    {
        $area = $this->area();
        $this->assertTrue($area->open_seating);
        $this->assertSame(0, (int) $area->seats); // بلا حد
        $this->assertNull($area->min_seats);

        // المرقمة ما زالت تطلب السعة
        $section = DiningSection::where('branch_id', $this->register->branch_id)->firstOrFail();
        $this->actingAs($this->owner)->post(route('restaurant.tables.store'), ['dining_section_id' => $section->id, 'name' => 'T99'])->assertSessionHasErrors('seats');

        // سعة اختيارية، والتعديل يعيدها طاولة مرقمة
        $this->actingAs($this->owner)->put(route('restaurant.tables.update', $area), ['dining_section_id' => $section->id, 'name' => 'الجلسات الخارجية', 'open_seating' => '1', 'seats' => 30])->assertSessionHasNoErrors();
        $this->assertSame(30, (int) $area->fresh()->seats);
        $this->actingAs($this->owner)->get(route('restaurant.tables.index'))->assertOk()->assertSee('منطقة بلا ترقيم')->assertSee('منطقة جلوس بلا ترقيم');
        $this->actingAs($this->owner)->put(route('restaurant.tables.update', $area), ['dining_section_id' => $section->id, 'name' => 'الجلسات الخارجية', 'seats' => 4])->assertSessionHasNoErrors();
        $this->assertFalse($area->fresh()->open_seating);

        // والإنشاء الجماعي يبقى طاولات مرقمة
        $this->actingAs($this->owner)->post(route('restaurant.tables.bulk'), ['dining_section_id' => $section->id, 'prefix' => 'B', 'from' => 1, 'to' => 2, 'seats' => 4])->assertSessionHasNoErrors();
        $this->assertFalse(DiningTable::where(['branch_id' => $this->register->branch_id, 'name' => 'B1'])->firstOrFail()->open_seating);
    }

    public function test_an_open_area_takes_many_orders_each_with_its_place_while_a_numbered_table_stays_busy(): void
    {
        $area = $this->area();
        $a = RestaurantOrder::findOrFail($this->send(['table_id' => $area->id, 'seat_label' => 'قرب النافذة'])->assertCreated()->json('order.id'));
        $b = RestaurantOrder::findOrFail($this->send(['table_id' => $area->id, 'seat_label' => 'أبو خالد'])->assertCreated()->json('order.id'));
        $c = RestaurantOrder::findOrFail($this->send(['table_id' => $area->id])->assertCreated()->json('order.id')); // الوصف اختياري
        $this->assertSame('الجلسات الخارجية · قرب النافذة', $a->place());
        $this->assertSame('الجلسات الخارجية · أبو خالد', $b->place());
        $this->assertSame('الجلسات الخارجية', $c->place());

        // المرقمة: طلب واحد
        $t1 = DiningTable::where(['branch_id' => $this->register->branch_id, 'open_seating' => false])->orderBy('id')->firstOrFail();
        $this->send(['table_id' => $t1->id])->assertCreated();
        $this->send(['table_id' => $t1->id])->assertStatus(422)->assertJsonValidationErrors('table_id');

        // نقطة البيع: المنطقة غير مشغولة وطلباتها الثلاثة عليها، والطاولة المرقمة مشغولة بطلبها
        $r = $this->orders();
        $tables = collect($r->json('tables'));
        $row = $tables->firstWhere('id', $area->id);
        $this->assertTrue($row['open']);
        $this->assertNull($row['order_id']);
        $this->assertEqualsCanonicalizing([$a->id, $b->id, $c->id], $row['orders']);
        $this->assertNotNull($tables->firstWhere('id', $t1->id)['order_id']);
        $this->assertSame('الجلسات الخارجية · قرب النافذة', collect($r->json('orders'))->firstWhere('id', $a->id)['place']);

        // تعديل الطلب بلا وصف في الطلب يبقي مكانه، وتغيير الوصف يُحفظ
        $this->send([])->assertCreated(); // طلب محلي بلا طاولة لا يتأثر
        $this->actingAs($this->owner)->putJson(route('restaurant.orders.update', $a), ['cash_register_id' => $this->register->id, 'service' => 'dine_in', 'table_id' => $area->id,
            'items' => [['product_id' => $this->coffee->id, 'quantity' => 2]], 'total' => 0, 'revision' => $a->fresh()->revision])->assertOk();
        $this->assertSame('قرب النافذة', $a->fresh()->seat_label);

        // شاشة المطبخ وتذكرته، والفاتورة: المكان كاملًا
        $ticket = KitchenTicket::where('restaurant_order_id', $a->id)->firstOrFail();
        $this->actingAs($this->owner)->get(route('restaurant.tickets.print', $ticket))->assertOk()->assertSee('الجلسات الخارجية · قرب النافذة');
        $this->actingAs($this->owner)->getJson(route('kitchen.feed', ['station' => 'main']))->assertOk()->assertJsonFragment(['place' => 'الجلسات الخارجية · أبو خالد']);
        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->coffee->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 50]],
            'restaurant' => ['order_id' => $b->id, 'revision' => $b->fresh()->revision, 'service' => 'dine_in', 'table_id' => $area->id, 'seat_label' => 'أبو خالد',
                'items' => [['product_id' => $this->coffee->id, 'quantity' => 1]]],
        ])->assertCreated();
        $invoice = Invoice::where('number', $res->json('number'))->firstOrFail();
        $this->assertSame('الجلسات الخارجية · أبو خالد', $invoice->meta['restaurant']['table']);
        $this->actingAs($this->owner)->get(route('invoices.print', $invoice))->assertOk()->assertSee('الجلسات الخارجية · أبو خالد');

        // بطاقة «الطاولات المشغولة» لا تعد المنطقة
        $this->assertSame('open', $a->fresh()->status);
        $this->actingAs($this->owner)->get(route('restaurant.tables.index'))->assertOk()->assertSee('طلبان مفتوحان');
    }

    public function test_guests_scanning_the_area_code_write_their_place_and_each_place_gets_its_own_order(): void
    {
        $this->actingAs($this->owner)->post(route('restaurant.tables.qr-mode'), ['mode' => 'confirm'])->assertSessionHasNoErrors();
        $area = $this->area();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
        $this->get(route('table.menu', $area->qr_token))->assertOk()->assertSee('id="mPlace"', false);
        $order = fn (array $extra) => $this->postJson(route('table.order', $area->qr_token), ['items' => [['product_id' => $this->coffee->id, 'quantity' => 1]]] + $extra);

        $order([])->assertStatus(422)->assertJsonValidationErrors('place'); // المكان إجباري على رمز المنطقة
        $one = $order(['place' => 'قرب النافذة'])->assertCreated()->json('id');
        $two = $order(['place' => 'أبو خالد'])->assertCreated()->json('id');
        $three = $order(['place' => 'قرب النافذة'])->assertCreated()->json('id');
        $this->assertSame('قرب النافذة', TableRequest::findOrFail($one)->place);
        $this->orders()->assertJsonPath('requests.0.table', 'الجلسات الخارجية · قرب النافذة');

        $accept = fn ($id) => $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', TableRequest::findOrFail($id)), ['register' => $this->register->id])->assertOk()->json('order.id');
        $o1 = $accept($one);
        $o2 = $accept($two);
        $o3 = $accept($three);
        $this->assertNotSame($o1, $o2); // مكانان: طلبان
        $this->assertSame($o1, $o3); // المكان نفسه: يُضاف إلى طلبه
        $this->assertSame('الجلسات الخارجية · أبو خالد', RestaurantOrder::findOrFail($o2)->place());
        auth()->logout();

        // حالة الضيف: طلب جهازه فقط، لا طلب زبون آخر في المنطقة
        $this->getJson(route('table.status', $area->qr_token).'?ids='.$two)->assertOk()->assertJsonPath('order.number', RestaurantOrder::find($o2)->number);
        $this->getJson(route('table.status', $area->qr_token))->assertOk()->assertJsonPath('order', null);

        // الاستدعاء لكل مكان على حدة
        $this->postJson(route('table.call', $area->qr_token), ['kind' => 'waiter'])->assertStatus(422);
        $w1 = $this->postJson(route('table.call', $area->qr_token), ['kind' => 'waiter', 'place' => 'قرب النافذة'])->assertCreated()->json('id');
        $w2 = $this->postJson(route('table.call', $area->qr_token), ['kind' => 'waiter', 'place' => 'أبو خالد'])->assertCreated()->json('id');
        $this->assertNotSame($w1, $w2);
        $this->assertSame($w1, $this->postJson(route('table.call', $area->qr_token), ['kind' => 'waiter', 'place' => 'قرب النافذة'])->json('id'));
    }

    public function test_english_labels(): void
    {
        $this->area();
        $this->actingAs($this->owner)->withHeader('Accept-Language', 'en')->get(route('restaurant.tables.index', ['lang' => 'en']));
        app()->setLocale('en');
        $this->assertSame('Open seating area (no numbers)', __('منطقة جلوس بلا ترقيم'));
        $this->assertSame('2 open orders', trans_choice('{1} طلب مفتوح|{2} طلبان مفتوحان|[3,10] :count طلبات مفتوحة|[11,*] :count طلبًا مفتوحًا', 2));
    }
}
