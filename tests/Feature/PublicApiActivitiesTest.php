<?php

namespace Tests\Feature;

use App\Models\ApiEvent;
use App\Models\Appointment;
use App\Models\AppointmentProvider;
use App\Models\BookableService;
use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Bookings;
use App\Services\RegisterSessionService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** موارد الأنشطة في الواجهة البرمجية العامة (TAS-3371، المرحلة 4): الحجوزات، وأوامر العمل، والشحنات، والمطعم، وأحداثها */
class PublicApiActivitiesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
    }

    private function newKey(array $scopes, ?User $as = null): string
    {
        $this->actingAs($as ?? $this->owner)->post(route('developers.keys.store'), ['name' => 'تكامل', 'scopes' => $scopes, 'rate_limit' => 600])->assertSessionHasNoErrors();

        return session('api_key')['value'];
    }

    private function api(string $key, string $method, string $uri, array $data = [])
    {
        if ($method === 'GET' && $data) {
            [$uri, $data] = [$uri.'?'.http_build_query($data), []];
        }
        $headers = ['Authorization' => 'Bearer '.$key, 'Accept-Language' => 'ar'] + (in_array($method, ['POST', 'PATCH'], true) ? ['Idempotency-Key' => 'k-'.uniqid('', true)] : []);

        return $this->withHeaders($headers)->json($method, '/api/public/v1'.$uri, $data);
    }

    private function hook(array $events, ?User $as = null): void
    {
        $this->actingAs($as ?? $this->owner)->post(route('developers.webhooks.store'), ['url' => 'https://hooks.example.com/lfeen', 'events' => $events])->assertSessionHasNoErrors();
    }

    private function signup(string $mode, string $email, array $over = []): User
    {
        $this->signupStore($over + [
            'store_name' => 'منشأة '.$mode, 'owner_name' => 'ماجد', 'email' => $email, 'phone' => '0501112255',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1',
            'business_mode' => $mode,
        ])->assertSessionHasNoErrors();
        auth()->logout();

        return User::where('email', $email)->firstOrFail();
    }

    public function test_bookings_services_availability_booking_and_its_lifecycle(): void
    {
        Http::fake();
        $day = CarbonImmutable::now(Bookings::tz())->addDays(2)->toDateString();
        $branch = $this->owner->branchIds()->first();
        $this->actingAs($this->owner)->post(route('appointments.setup.services.store'), [
            'name' => 'كشف جلدية', 'duration' => 30, 'price' => 200, 'modes' => 'in_person', 'prepay' => 'none', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $service = BookableService::sole();
        $this->actingAs($this->owner)->post(route('appointments.setup.providers.store'), [
            'branch_id' => $branch, 'name' => 'د. سارة', 'gap' => 0, 'capacity' => 1, 'modes' => 'in_person', 'is_active' => 1,
            'services' => [$service->id], 'hours' => collect(range(0, 6))->mapWithKeys(fn ($d) => [$d => [['09:00', '12:00']]])->all(),
        ])->assertSessionHasNoErrors();
        $doctor = AppointmentProvider::sole();
        $this->hook(['booking.created', 'booking.updated']);

        // مفتاح بلا نطاق الحجوزات لا يصل إليها
        $this->api($this->newKey(['products:read']), 'GET', '/bookings')->assertStatus(403)->assertJsonPath('error.type', 'permission_error');
        $key = $this->newKey(['bookings:write']);

        $this->api($key, 'GET', '/booking-services')->assertOk()
            ->assertJsonPath('data.0.id', $service->public_id)->assertJsonPath('data.0.price', '200.00')->assertJsonPath('data.0.providers.0.id', $doctor->public_id);
        $slots = $this->api($key, 'GET', "/booking-services/{$service->public_id}/availability", ['date' => $day])->assertOk()
            ->assertJsonPath('providers.0.provider', $doctor->public_id)->json('providers.0.slots');
        $this->assertContains('10:00', $slots);
        $this->assertNotContains('12:00', $slots);

        $body = ['service' => $service->public_id, 'date' => $day, 'time' => '10:00', 'customer_name' => 'خالد العتيبي', 'customer_phone' => '0551234567'];
        $b = $this->api($key, 'POST', '/bookings', $body)->assertCreated()
            ->assertJsonPath('object', 'booking')->assertJsonPath('status', 'booked')->assertJsonPath('source', 'api')
            ->assertJsonPath('provider', $doctor->public_id)->assertJsonPath('customer_phone', '0551234567')->json();
        // الوقت نفسه لم يعد متاحًا
        $this->api($key, 'POST', '/bookings', $body)->assertStatus(422)->assertJsonPath('error.param', 'time');
        $this->api($key, 'POST', '/bookings', ['service' => 'nope'] + $body)->assertNotFound()->assertJsonPath('error.param', 'service');
        $this->assertNotContains('10:00', $this->api($key, 'GET', "/booking-services/{$service->public_id}/availability", ['date' => $day])->json('providers.0.slots'));

        $this->api($key, 'POST', "/bookings/{$b['id']}/reschedule", ['date' => $day, 'time' => '11:00'])->assertOk()
            ->assertJsonPath('starts_at', CarbonImmutable::parse($day.' 11:00', Bookings::tz())->utc()->toIso8601ZuluString());
        $this->api($key, 'POST', "/bookings/{$b['id']}/status", ['status' => 'arrived'])->assertOk()->assertJsonPath('status', 'arrived');
        $this->api($key, 'POST', "/bookings/{$b['id']}/status", ['status' => 'cancelled'])->assertStatus(422)->assertJsonPath('error.param', 'status');

        $other = $this->api($key, 'POST', '/bookings', ['time' => '09:00'] + $body)->assertCreated()->json('id');
        $this->api($key, 'POST', "/bookings/$other/cancel", ['reason' => 'طلب العميل'])->assertOk()
            ->assertJsonPath('status', 'cancelled')->assertJsonPath('cancel_reason', 'طلب العميل');
        $this->api($key, 'GET', '/bookings', ['status' => 'cancelled'])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other);
        $this->assertSame(2, Appointment::where('source', 'api')->count());

        // الأحداث: الإنشاء، ثم إعادة الجدولة (starts_at) وتغيّر الحالة بقيمها السابقة
        $events = ApiEvent::where('type', 'like', 'booking.%')->orderBy('id')->get();
        $this->assertSame(['booking.created', 'booking.updated', 'booking.updated', 'booking.created', 'booking.updated'], $events->pluck('type')->all());
        $this->assertSame(CarbonImmutable::parse($day.' 10:00', Bookings::tz())->utc()->toIso8601ZuluString(), $events[1]->data['previous_attributes']['starts_at']);
        $this->assertSame(['status' => 'booked'], $events[2]->data['previous_attributes']);
    }

    public function test_work_orders_are_created_updated_and_moved_through_their_statuses(): void
    {
        $key = $this->newKey(['work_orders:write']);
        $branch = $this->owner->establishment->branches()->firstOrFail();
        $part = Product::where('establishment_id', $this->owner->establishment_id)->where('price', '>', 0)->orderBy('id')->firstOrFail();

        $this->api($key, 'POST', '/work-orders', ['branch' => $branch->public_id, 'problem' => 'لا يعمل'])->assertStatus(422)->assertJsonPath('error.param', 'item');
        $this->api($key, 'POST', '/work-orders', ['branch' => 'nope', 'item' => 'جوال', 'problem' => 'لا يعمل'])->assertNotFound()->assertJsonPath('error.param', 'branch');
        $o = $this->api($key, 'POST', '/work-orders', [
            'branch' => $branch->public_id, 'kind' => 'device', 'item' => 'آيفون 15', 'identifier' => '356789', 'problem' => 'الشاشة مكسورة',
            'customer_name' => 'ماجد', 'customer_phone' => '+966551234567', 'estimate' => 450, 'promised_on' => now()->addDays(3)->toDateString(),
            'tasks' => [['type' => 'repair', 'text' => 'تغيير الشاشة']], 'items' => [['product' => $part->public_id, 'quantity' => 1]],
        ])->assertCreated()->assertJsonPath('object', 'work_order')->assertJsonPath('status', 'new')->assertJsonPath('kind', 'device')
            ->assertJsonPath('customer_phone', '0551234567')->assertJsonPath('estimate', '450.00')->assertJsonPath('tasks.0.text', 'تغيير الشاشة')
            ->assertJsonPath('items.0.product', $part->public_id)->assertJsonPath('items_total', number_format((float) $part->price, 2, '.', ''))->json();

        $this->api($key, 'POST', "/work-orders/{$o['id']}/status", ['status' => 'in_progress'])->assertOk()->assertJsonPath('status', 'in_progress');
        // «جاهز» يحتاج تقرير الفني
        $this->api($key, 'POST', "/work-orders/{$o['id']}/status", ['status' => 'ready'])->assertStatus(422)->assertJsonPath('error.param', 'report');
        $this->api($key, 'PATCH', "/work-orders/{$o['id']}", ['report' => 'غُيّرت الشاشة وفُحص الجهاز'])->assertOk()
            ->assertJsonPath('report', 'غُيّرت الشاشة وفُحص الجهاز')->assertJsonPath('item', 'آيفون 15');
        $this->api($key, 'POST', "/work-orders/{$o['id']}/status", ['status' => 'ready'])->assertOk()->assertJsonPath('status', 'ready');
        // التسليم بعد تحصيل الفاتورة فقط
        $this->api($key, 'POST', "/work-orders/{$o['id']}/status", ['status' => 'delivered'])->assertStatus(422)->assertJsonPath('error.param', 'status');

        $this->api($key, 'GET', '/work-orders', ['status' => 'ready'])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $o['id']);
        $this->api($key, 'GET', '/work-orders/'.$o['id'])->assertOk()->assertJsonPath('number', WorkOrder::where('public_id', $o['id'])->value('number'));
        $this->api($key, 'GET', '/work-orders/nope')->assertNotFound()->assertJsonPath('error.code', 'resource_missing');
    }

    public function test_a_courier_quotes_creates_and_tracks_shipments_with_their_events(): void
    {
        Http::fake();
        $courier = $this->signup('courier', 'ship@courier.test', ['business_kind' => 'courier']);
        $this->hook(['shipment.created', 'shipment.updated'], $courier);
        $key = $this->newKey(['shipments:write'], $courier);

        $this->api($key, 'GET', '/shipment-types', ['limit' => 100])->assertOk()->assertJsonFragment(['code' => 'PARCEL']);
        // «داخل المدينة»: 20 حتى 5 كجم + 7 كجم × 2 + رسوم التحصيل 10
        $this->api($key, 'GET', '/shipping-rates', ['type' => 'PARCEL', 'from' => 'الرياض', 'to' => 'رياض', 'weight' => 12, 'cod_amount' => 100])->assertOk()
            ->assertJsonPath('total', '44.00')->assertJsonPath('rate_card', 'داخل المدينة');

        $body = ['type' => 'PARCEL', 'reference' => 'ORD-77', 'cod_amount' => 100,
            'sender' => ['name' => 'متجر الورد', 'phone' => '0551112233', 'city' => 'الرياض'],
            'receiver' => ['name' => 'سارة العتيبي', 'phone' => '0559876543', 'city' => 'رياض', 'national_address' => 'rrrd 2929'],
            'pieces' => [['weight' => 3, 'length' => 50, 'width' => 40, 'height' => 30], ['weight' => 2]]];
        $this->api($key, 'POST', '/shipments', array_replace_recursive($body, ['receiver' => ['national_address' => '']]))
            ->assertStatus(422)->assertJsonPath('error.param', 'receiver.national_address');
        $this->api($key, 'POST', '/shipments', ['type' => 'NOPE'] + $body)->assertStatus(422)->assertJsonPath('error.param', 'type');
        $s = $this->api($key, 'POST', '/shipments', $body)->assertCreated()
            ->assertJsonPath('object', 'shipment')->assertJsonPath('status', 'created')->assertJsonPath('price', '44.00')->assertJsonPath('chargeable_weight', 12)
            ->assertJsonPath('receiver.national_address', 'RRRD2929')->assertJsonPath('pieces.1.barcode', fn ($b) => str_ends_with($b, '-02'))->json();

        $this->api($key, 'POST', "/shipments/{$s['id']}/status", ['status' => 'delivered'])->assertStatus(422)->assertJsonPath('error.param', 'status');
        $this->api($key, 'POST', "/shipments/{$s['id']}/status", ['status' => 'picked_up'])->assertOk()->assertJsonPath('status', 'picked_up');
        // البحث برقم الملصق، وسجل الحالات
        $this->api($key, 'GET', '/shipments/'.$s['number'])->assertOk()->assertJsonPath('id', $s['id'])
            ->assertJsonPath('events.*.status', ['created', 'picked_up']);
        $this->api($key, 'GET', '/shipments', ['reference' => 'ORD-77'])->assertOk()->assertJsonCount(1, 'data');

        $events = ApiEvent::where('establishment_id', $courier->establishment_id)->orderBy('id')->get();
        $this->assertSame(['shipment.created', 'shipment.updated'], $events->pluck('type')->all());
        $this->assertSame(['status' => 'created'], $events[1]->data['previous_attributes']);
        // شحنات المنشأة لا تظهر لمفتاح منشأة أخرى
        $this->api($this->newKey(['shipments:read']), 'GET', '/shipments/'.$s['id'])->assertNotFound();
    }

    public function test_restaurant_tables_orders_and_kitchen_tickets(): void
    {
        Http::fake();
        \App\Platform\ActivityAccess::saveDefaults(false, [], false);
        $chef = $this->signup('restaurant', 'chef@food.test');
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $chef->establishment_id))->firstOrFail();
        app(RegisterSessionService::class)->open($register, 0, $chef);
        $this->actingAs($chef)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $burger = Product::where(['establishment_id' => $chef->establishment_id, 'sku' => 'B1'])->firstOrFail();
        $table = \App\Models\DiningTable::where(['branch_id' => $register->branch_id, 'name' => 'طاولة 1'])->firstOrFail();
        $this->hook(['kitchen_ticket.updated'], $chef);
        $this->actingAs($chef)->postJson(route('restaurant.orders.store'), ['cash_register_id' => $register->id, 'service' => 'dine_in', 'table_id' => $table->id,
            'items' => [['product_id' => $burger->id, 'quantity' => 2, 'note' => 'بدون بصل']], 'total' => 60])->assertSuccessful();
        $key = $this->newKey(['restaurant:write'], $chef);

        $tables = collect($this->api($key, 'GET', '/dining-tables', ['limit' => 100])->assertOk()->json('data'))->keyBy('id');
        $this->assertTrue($tables[$table->public_id]['occupied']);
        $order = $this->api($key, 'GET', '/restaurant-orders', ['status' => 'open'])->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.table', $table->public_id)->assertJsonPath('data.0.items.0.product', $burger->public_id)
            ->assertJsonPath('data.0.items.0.note', 'بدون بصل')->assertJsonPath('data.0.total', '60.00')->json('data.0');
        $this->assertSame($order['id'], $tables[$table->public_id]['open_order']);
        $ticket = $order['kitchen_tickets'][0]['id'];

        $this->api($key, 'GET', '/kitchen-tickets', ['status' => 'new'])->assertOk()->assertJsonPath('data.0.id', $ticket)
            ->assertJsonPath('data.0.restaurant_order', $order['id'])->assertJsonPath('data.0.items.0.quantity', 2);
        $this->api($key, 'POST', "/kitchen-tickets/$ticket/advance")->assertOk()->assertJsonPath('status', 'preparing');
        $this->api($key, 'POST', "/kitchen-tickets/$ticket/advance", ['status' => 'ready'])->assertOk()->assertJsonPath('status', 'ready')
            ->assertJsonPath('ready_at', fn ($v) => $v !== null);
        $this->api($key, 'GET', '/restaurant-orders/'.$order['id'])->assertOk()->assertJsonPath('kitchen_tickets.0.status', 'ready');

        $events = ApiEvent::where('establishment_id', $chef->establishment_id)->orderBy('id')->get();
        $this->assertSame(['kitchen_ticket.updated', 'kitchen_ticket.updated'], $events->pluck('type')->all());
        $this->assertSame(['status' => 'preparing'], $events[1]->data['previous_attributes']);
        // مفتاح القراءة لا يقدّم التذاكر
        $this->api($this->newKey(['restaurant:read'], $chef), 'POST', "/kitchen-tickets/$ticket/advance")->assertStatus(403);
    }
}
