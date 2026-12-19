<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AppointmentProvider;
use App\Models\BookableService;
use App\Models\Establishment;
use App\Models\ProviderTimeOff;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Bookings;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** مواعيد الورش ومراكز الصيانة (TAS-3146): الحجز لسيارة أو أكثر، والسعة بعدد السيارات، والأيام الممتلئة، والاستلام إلى أوامر شغل */
class WorkshopAppointmentsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private BookableService $oil;

    private BookableService $check;

    private AppointmentProvider $bay;

    private string $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->day = CarbonImmutable::now(Bookings::tz())->addDays(2)->toDateString();
        Bookings::save($this->est, array_merge(Bookings::settings($this->est), ['vehicles' => true, 'max_vehicles' => 3]));
        $this->est->refresh();

        foreach ([['تغيير زيت', 30, 100], ['فحص شامل', 60, 150]] as [$name, $dur, $price]) {
            $this->actingAs($this->owner)->post(route('appointments.setup.services.store'), [
                'name' => $name, 'duration' => $dur, 'price' => $price, 'modes' => 'in_person', 'prepay' => 'none', 'is_active' => 1,
            ])->assertSessionHasNoErrors();
        }
        $this->oil = BookableService::where('name', 'تغيير زيت')->sole();
        $this->check = BookableService::where('name', 'فحص شامل')->sole();
        $hours = collect(range(0, 6))->mapWithKeys(fn ($d) => [$d => [['08:00', '12:00']]])->all();
        $this->actingAs($this->owner)->post(route('appointments.setup.providers.store'), [
            'branch_id' => $this->owner->branchIds()->first(), 'name' => 'قسم الميكانيكا', 'gap' => 0, 'capacity' => 3, 'modes' => 'in_person', 'is_active' => 1,
            'services' => [$this->oil->id, $this->check->id], 'hours' => $hours,
        ])->assertSessionHasNoErrors();
        $this->bay = AppointmentProvider::sole();
        auth()->logout();
    }

    private function bookCars(array $cars, string $time = '09:00')
    {
        return $this->post(route('booking.store', $this->est->public_id), [
            'service' => $this->oil->public_id, 'provider' => $this->bay->public_id, 'mode' => 'in_person',
            'date' => $this->day, 'time' => $time, 'customer_name' => 'فهد القحطاني', 'customer_phone' => '0551234567', 'vehicles' => $cars,
        ]);
    }

    public function test_car_dealer_with_a_service_center_gets_vehicle_booking(): void
    {
        // معرض سيارات يضيف مركز صيانة: إضافة «حجز المواعيد» تناسبه، والحجز بالسيارات يعمل تلقائيًا (لا يبقى على حجز السيارة الواحدة)
        \App\Models\Activity::where('establishment_id', $this->est->id)->update(['kind' => 'car_dealer']);
        $this->est->forceFill(['business_kind' => 'car_dealer'])->save();
        Bookings::save($this->est, array_merge(Bookings::settings($this->est), ['vehicles' => null]));
        $this->assertTrue(\App\Support\AddonFit::fits('appointments', ['car_dealer']));
        $this->assertFalse(Bookings::settings($this->est->fresh())['vehicles']);

        \App\Models\Location::create(['branch_id' => $this->owner->branchIds()->first(), 'type' => 'service_center', 'code' => 'SVC', 'name' => 'مركز الصيانة', 'is_active' => true]);
        $this->assertTrue(Bookings::settings($this->est->fresh())['vehicles']);

        // صفحة مواعيد الصيانة القديمة تدل على «حجز المواعيد»
        $this->actingAs($this->owner)->get(route('work-orders.appointments'))->assertOk()->assertSee('data-appointments-upgrade', false);
    }

    public function test_multi_vehicle_booking_takes_longest_duration_sums_price_and_stores_each_car(): void
    {
        $this->bookCars([
            ['make' => 'تويوتا كامري 2022', 'plate' => 'abc 1234', 'service' => $this->oil->public_id, 'note' => 'صوت في المحرك'],
            ['make' => 'هيونداي النترا', 'service' => $this->check->public_id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $a = Appointment::sole();
        $this->assertSame(2, (int) $a->units);
        $this->assertSame($this->check->id, $a->bookable_service_id);
        $this->assertSame(60, (int) $a->starts_at->diffInMinutes($a->ends_at));
        $this->assertSame('250.00', (string) $a->price);
        $this->assertSame('ABC 1234', $a->vehicles[0]['plate']);
        $this->assertSame('فحص شامل', $a->vehicles[1]['service']);
        $this->get(Bookings::manageUrl($a))->assertOk()->assertSee('هيونداي النترا')->assertSee('ABC 1234');
    }

    public function test_capacity_is_counted_by_vehicles_and_overbooking_is_refused(): void
    {
        $this->bookCars([['make' => 'كامري'], ['make' => 'يوكن']])->assertSessionHasNoErrors();
        $b = app(Bookings::class);
        // السعة 3: بقي مكان لسيارة واحدة في 09:00
        $this->assertContains('09:00', $b->slots($this->bay, $this->oil, $this->day, false, null, 1));
        $this->assertNotContains('09:00', $b->slots($this->bay, $this->oil, $this->day, false, null, 2));
        $this->assertContains('10:00', $b->slots($this->bay, $this->oil, $this->day, false, null, 3));
        $this->assertSame([], $b->slots($this->bay, $this->oil, $this->day, false, null, 4));

        $this->bookCars([['make' => 'سوناتا'], ['make' => 'أكورد']])->assertSessionHasErrors('time');
        $this->bookCars([['make' => 'سوناتا']])->assertSessionHasNoErrors();
        $this->assertSame(2, Appointment::count());
    }

    public function test_public_page_offers_car_count_and_marks_full_days_unavailable(): void
    {
        ProviderTimeOff::create(['appointment_provider_id' => $this->bay->id,
            'starts_at' => CarbonImmutable::parse($this->day, Bookings::tz())->timezone(config('app.timezone')),
            'ends_at' => CarbonImmutable::parse($this->day, Bookings::tz())->endOfDay()->timezone(config('app.timezone'))]);
        $url = route('booking.show', ['establishment' => $this->est->public_id, 'service' => $this->oil->public_id, 'cars' => 2]);
        $this->get($url)->assertOk()
            ->assertSee('data-cars="3"', false)->assertSee('data-full="'.$this->day.'"', false)
            ->assertSee('name="vehicles[1][make]"', false)->assertDontSee('name="vehicles[2][make]"', false);

        // خدمة أطول للسيارة الثانية: آخر بداية صباحية 11:00 (فحص 60 دقيقة حتى 12:00) بدل 11:30
        $this->get(route('booking.show', ['establishment' => $this->est->public_id, 'service' => $this->oil->public_id, 'cars' => 2, 'v' => $this->oil->public_id.','.$this->check->public_id]))->assertOk()
            ->assertSee('data-car-service', false)->assertSee('value="'.$this->check->public_id.'" selected', false);
        $next = CarbonImmutable::parse($this->day, Bookings::tz())->addDay()->toDateString();
        $long = app(Bookings::class)->slots($this->bay, $this->oil, $next, false, null, 2, 60);
        $this->assertContains('11:00', $long);
        $this->assertNotContains('11:30', $long);
        $this->assertSame('سيارتان', Bookings::carsLabel(2));
        $this->assertSame('11 سيارة', Bookings::carsLabel(11));

        Bookings::save($this->est, array_merge(Bookings::settings($this->est), ['vehicles' => false]));
        $this->get($url)->assertOk()->assertDontSee('data-cars', false)->assertDontSee('vehicles[0][make]', false);
        $this->bookCars([['make' => 'كامري']])->assertSessionHasErrors('vehicles');
    }

    public function test_receiving_opens_a_work_order_per_car(): void
    {
        $this->bookCars([['make' => 'تويوتا كامري', 'plate' => 'ABC 1234', 'note' => 'تسريب زيت'], ['make' => 'نيسان باترول', 'plate' => 'XYZ 99', 'service' => $this->check->public_id]]);
        $a = Appointment::sole();

        $this->actingAs($this->owner)->post(route('appointments.receive', $a))->assertRedirect(route('work-orders.index'));
        $orders = WorkOrder::where('appointment_id', $a->id)->orderBy('id')->get();
        $this->assertCount(2, $orders);
        $this->assertSame(['تويوتا كامري', 'نيسان باترول'], $orders->pluck('item')->all());
        $this->assertSame(['ABC 1234', 'XYZ 99'], $orders->pluck('identifier')->all());
        $this->assertStringContainsString('تغيير زيت — تسريب زيت', $orders[0]->problem);
        $this->assertStringContainsString('فحص شامل', $orders[1]->problem);
        $this->assertSame('vehicle', $orders[0]->kind);
        $this->assertSame('arrived', $a->fresh()->status);

        $this->actingAs($this->owner)->post(route('appointments.receive', $a))->assertSessionHasErrors('status');
        $this->assertSame(2, WorkOrder::where('appointment_id', $a->id)->count());
        $this->actingAs($this->owner)->get(route('appointments.index', ['date' => $this->day]))->assertOk()->assertSee($orders[1]->number);
    }

    public function test_staff_books_cars_from_dialog_and_reschedule_keeps_cars_and_duration(): void
    {
        $this->actingAs($this->owner)->post(route('appointments.store'), [
            'service_id' => $this->oil->id, 'provider_id' => $this->bay->id, 'mode' => 'in_person', 'date' => $this->day, 'time' => '08:00',
            'customer_name' => 'سعد', 'customer_phone' => '0559876543',
            'vehicles' => [['make' => 'لكزس', 'plate' => '', 'service_id' => $this->check->id], ['make' => '', 'plate' => ''], ['make' => 'كيا', 'service_id' => $this->oil->id]],
        ])->assertSessionHasNoErrors();
        $a = Appointment::sole();
        $this->assertSame(2, (int) $a->units);
        $this->assertSame(60, (int) $a->starts_at->diffInMinutes($a->ends_at));

        $json = $this->getJson(route('appointments.slots', ['service' => $this->oil->id, 'provider' => $this->bay->id, 'date' => $this->day, 'services' => [$this->oil->id, $this->oil->id]]))->json('times');
        $this->assertNotContains('08:00', $json); // سيارتان + سيارتا الموعد > 3
        $this->assertContains('09:00', $json);

        $this->actingAs($this->owner)->post(route('appointments.reschedule', $a), ['date' => $this->day, 'time' => '10:00'])->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame(2, (int) $a->units);
        $this->assertSame(60, (int) $a->starts_at->diffInMinutes($a->ends_at));
        $this->actingAs($this->owner)->get(route('appointments.index', ['date' => $this->day]))->assertOk()
            ->assertSee('data-capacity', false)->assertSee('2/3')->assertSee(__('استلام السيارات وفتح أوامر الشغل'));
    }
}
