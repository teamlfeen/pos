<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AppointmentProvider;
use App\Models\BookableService;
use App\Models\CashRegister;
use App\Models\CustomerDeposit;
use App\Models\Establishment;
use App\Models\MessageLog;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\User;
use App\Services\AutoReminders;
use App\Services\Bookings;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** حجز المواعيد (TAS-2981): الأوقات المتاحة من التقويم، والحجز حضوريًا وعن بعد، والعربون، والإلغاء وإعادة الجدولة، والتذكير، وشاشات الموظف */
class AppointmentsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private BookableService $service;

    private AppointmentProvider $doctor;

    private string $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->day = CarbonImmutable::now(Bookings::tz())->addDays(2)->toDateString();
        $branch = $this->owner->branchIds()->first();

        $this->actingAs($this->owner)->post(route('appointments.setup.services.store'), [
            'name' => 'كشف جلدية', 'name_en' => 'Dermatology visit', 'description_en' => 'Skin check-up', 'duration' => 30, 'price' => 200, 'modes' => 'both', 'prepay' => 'none', 'is_active' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->service = BookableService::sole();
        $this->assertSame('Skin check-up', $this->service->description_en);
        $hours = collect(range(0, 6))->mapWithKeys(fn ($d) => [$d => [['09:00', '12:00'], ['16:00', '18:00']]])->all();
        $this->actingAs($this->owner)->post(route('appointments.setup.providers.store'), [
            'branch_id' => $branch, 'name' => 'د. سارة', 'title' => 'استشارية جلدية', 'gap' => 10, 'capacity' => 1, 'modes' => 'both', 'is_active' => 1,
            'services' => [$this->service->id], 'hours' => $hours,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->doctor = AppointmentProvider::sole();
        auth()->logout();
    }

    private function bookPublic(array $over = [])
    {
        return $this->post(route('booking.store', $this->est->public_id), $over + [
            'service' => $this->service->public_id, 'provider' => $this->doctor->public_id, 'mode' => 'in_person',
            'date' => $this->day, 'time' => '10:00', 'customer_name' => 'خالد العتيبي', 'customer_phone' => '0551234567',
        ]);
    }

    public function test_slots_follow_working_periods_gap_capacity_and_time_off(): void
    {
        $b = app(Bookings::class);
        $slots = $b->slots($this->doctor, $this->service, $this->day);
        // 09:00–12:00 كل 15 دقيقة لخدمة 30 دقيقة: آخر بداية 11:30، ثم المساء
        $this->assertSame('09:00', $slots[0]);
        $this->assertContains('11:30', $slots);
        $this->assertNotContains('11:45', $slots);
        $this->assertContains('16:00', $slots);
        $this->assertNotContains('13:00', $slots);

        $this->bookPublic()->assertRedirect();
        $slots = $b->slots($this->doctor, $this->service, $this->day);
        // موعد 10:00–10:30 وفاصل 10 دقائق: لا يُحجز من 09:45 حتى 10:30
        $this->assertContains('09:15', $slots);
        foreach (['09:45', '10:00', '10:15', '10:30'] as $t) {
            $this->assertNotContains($t, $slots, $t);
        }
        $this->assertContains('10:45', $slots);

        // السعة 2: الوقت نفسه يقبل موعدًا ثانيًا
        $this->doctor->update(['capacity' => 2]);
        $this->assertContains('10:00', $b->slots($this->doctor->fresh(), $this->service, $this->day));
        $this->doctor->update(['capacity' => 1]);

        // إجازة المساء
        $this->actingAs($this->owner)->post(route('appointments.setup.time-off.store', $this->doctor), ['from' => $this->day.'T15:00', 'to' => $this->day.'T23:00', 'note' => 'مؤتمر'])
            ->assertSessionHasNoErrors();
        $this->assertNotContains('16:00', $b->slots($this->doctor->fresh(), $this->service, $this->day));
        $this->assertContains('11:00', $b->slots($this->doctor->fresh(), $this->service, $this->day));

        // اليوم الماضي ومهلة ما قبل الموعد
        $this->assertSame([], $b->slots($this->doctor, $this->service, CarbonImmutable::now(Bookings::tz())->subDay()->toDateString()));
    }

    public function test_public_in_person_booking_confirms_by_message_and_shows_the_customer_page(): void
    {
        $this->get(route('booking.show', $this->est->public_id))->assertOk()->assertSee('كشف جلدية')->assertSee('data-service="'.$this->service->public_id.'"', false);
        $this->get(route('booking.show', ['establishment' => $this->est->public_id, 'service' => $this->service->public_id, 'mode' => 'in_person']))
            ->assertOk()->assertSee('د. سارة')->assertSee('data-step="time"', false)->assertSee('value="10:00"', false)->assertSee('الدفع عند الموعد');

        $to = $this->bookPublic()->assertRedirect()->headers->get('Location');
        $a = Appointment::sole();
        $this->assertSame(['booked', 'online', 'in_person', '0551234567', null], [$a->status, $a->source, $a->mode, $a->customer_phone, $a->meeting_url]);
        $this->assertSame(Bookings::manageUrl($a), $to);
        $this->assertStringStartsWith('APT', $a->number);
        $this->assertSame($this->day.' 10:30', $a->ends_at->timezone(Bookings::tz())->format('Y-m-d H:i'));
        $msg = MessageLog::where('establishment_id', $this->est->id)->where('kind', 'appointment')->sole();
        $this->assertSame('0551234567', $msg->phone);

        $this->get($to)->assertOk()->assertSee('data-appointment="booked"', false)->assertSee('كشف جلدية')->assertSee($a->number)->assertSee('data-cancel', false)->assertSee('data-reschedule', false);
        $ics = $this->get(route('booking.ics', $a->token))->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
        $this->assertStringContainsString('BEGIN:VEVENT', $ics);
        $this->assertStringContainsString('SUMMARY:كشف جلدية — د. سارة', $ics);

        // الوقت نفسه لم يعد متاحًا لعميل آخر
        $this->bookPublic(['customer_phone' => '0559999999'])->assertSessionHasErrors('time');
        $this->assertSame(1, Appointment::count());
    }

    public function test_remote_booking_gets_a_video_room_or_the_providers_fixed_link(): void
    {
        $this->bookPublic(['mode' => 'remote'])->assertRedirect();
        $a = Appointment::sole();
        $this->assertSame('remote', $a->mode);
        $this->assertMatchesRegularExpression('#^https://meet\.jit\.si/Lfeen[A-Za-z0-9]{24}$#', $a->meeting_url);
        $this->assertStringContainsString(Bookings::manageUrl($a), Bookings::text($a, 'confirmed'));
        $this->get(Bookings::manageUrl($a))->assertOk()->assertSee('data-join', false)->assertSee('يعمل الزر قبل الموعد بعشر دقائق');
        $this->travelTo($a->starts_at->copy()->subMinutes(5));
        $this->get(Bookings::manageUrl($a))->assertOk()->assertSee($a->meeting_url);
        $this->travelBack();

        $this->doctor->update(['meeting_link' => 'https://meet.google.com/abc-defg-hij']);
        $this->bookPublic(['mode' => 'remote', 'time' => '11:00', 'customer_phone' => '0557777777'])->assertRedirect();
        $this->assertSame('https://meet.google.com/abc-defg-hij', Appointment::latest('id')->first()->meeting_url);

        // خدمة حضورية فقط لا تُحجز عن بعد
        $this->service->update(['modes' => 'in_person']);
        $this->bookPublic(['mode' => 'remote', 'time' => '16:00', 'customer_phone' => '0556666666'])->assertSessionHasErrors('mode');
    }

    public function test_deposit_is_paid_online_and_becomes_a_customer_deposit(): void
    {
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $register = CashRegister::whereIn('branch_id', $this->owner->branchIds())->where('is_active', true)->orderBy('id')->firstOrFail();
        OnlineStore::create(['require_login' => false, 'establishment_id' => $this->est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'clinic-pay', 'name' => 'العيادة', 'is_active' => true, 'pickup' => true, 'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment'])->delete();
        $this->service->update(['prepay' => 'deposit', 'deposit' => 50]);

        $this->get(route('booking.show', ['establishment' => $this->est->public_id, 'service' => $this->service->public_id]))->assertOk()->assertSee('متابعة إلى الدفع');
        $to = $this->bookPublic()->assertRedirect()->headers->get('Location');
        $a = Appointment::sole();
        $req = PayRequest::sole();
        $this->assertSame('pending_payment', $a->status);
        $this->assertTrue($a->hold_until->isFuture());
        $this->assertSame(route('store.lfeen', $req->token), $to);
        $this->assertSame([$a->id, 'open', '50.00', $a->number], [$req->appointment_id, $req->status, $req->amount, $req->reference()]);
        $this->assertSame(0, MessageLog::where('kind', 'appointment')->count()); // التأكيد بعد الدفع
        $this->get($to)->assertOk()->assertSee('data-appointment-link', false)->assertSee($a->number);

        // الوقت محجوز بانتظار الدفع
        $this->assertNotContains('10:00', app(Bookings::class)->slots($this->doctor, $this->service, $this->day));

        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::sole();
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]))->assertRedirect();

        $a->refresh();
        $this->assertSame(['booked', '50.00'], [$a->status, $a->paid]);
        $deposit = CustomerDeposit::findOrFail($a->customer_deposit_id);
        $this->assertSame([$a->party_id, '50.00', 'open'], [$deposit->party_id, $deposit->amount, $deposit->status]);
        $this->assertSame('0551234567', $a->party->phone);
        $this->assertSame('paid', $req->fresh()->status);
        $this->assertSame(1, MessageLog::where('kind', 'appointment')->count());
        $this->get(Bookings::manageUrl($a))->assertOk()->assertSee('data-appointment="booked"', false);
    }

    public function test_unpaid_hold_expires_and_frees_the_time(): void
    {
        $register = CashRegister::whereIn('branch_id', $this->owner->branchIds())->where('is_active', true)->orderBy('id')->firstOrFail();
        OnlineStore::create(['require_login' => false, 'establishment_id' => $this->est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'clinic-pay', 'name' => 'العيادة', 'is_active' => true, 'pickup' => true, 'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment'])->delete();
        $this->service->update(['prepay' => 'full']);
        $this->bookPublic()->assertRedirect();
        $a = Appointment::sole();
        $this->assertSame('200.00', $a->pay_amount);

        $this->travel(40)->minutes();
        $this->assertContains('10:00', app(Bookings::class)->slots($this->doctor, $this->service, $this->day));
        $this->get(Bookings::manageUrl($a))->assertOk()->assertSee('انتهت مهلة الدفع');
        $this->assertSame(1, app(Bookings::class)->expireUnpaid());
        $this->assertSame(['cancelled', 'cancelled'], [$a->fresh()->status, PayRequest::sole()->status]);
    }

    public function test_customer_cancels_and_reschedules_within_the_policy(): void
    {
        Bookings::save($this->est, ['max_reschedules' => 1] + Bookings::settings($this->est));
        $this->bookPublic()->assertRedirect();
        $a = Appointment::sole();

        $this->post(route('booking.reschedule', $a->token), ['date' => $this->day, 'time' => '16:30'])->assertRedirect(Bookings::manageUrl($a));
        $a->refresh();
        $this->assertSame(['16:30', 1], [$a->starts_at->timezone(Bookings::tz())->format('H:i'), $a->reschedules]);
        $this->assertContains('10:00', app(Bookings::class)->slots($this->doctor, $this->service, $this->day));
        // الحد مرة واحدة
        $this->post(route('booking.reschedule', $a->token), ['date' => $this->day, 'time' => '17:00'])->assertSessionHasErrors('time');

        // قبل الموعد بأقل من مهلة الإلغاء: لا يلغي بنفسه
        $this->travelTo($a->starts_at->copy()->subHours(3));
        $this->get(Bookings::manageUrl($a))->assertOk()->assertDontSee('data-cancel', false)->assertSee('مضى وقت الإلغاء');
        $this->post(route('booking.cancel', $a->token))->assertSessionHasErrors('status');
        $this->travelBack();

        $this->post(route('booking.cancel', $a->token))->assertRedirect();
        $this->assertSame('cancelled', $a->fresh()->status);
        $this->assertSame(3, MessageLog::where('kind', 'appointment')->count()); // تأكيد، وتغيير، وإلغاء
    }

    public function test_staff_calendar_booking_statuses_reschedule_and_reminders(): void
    {
        $this->actingAs($this->owner)->get(route('appointments.index', ['date' => $this->day]))->assertOk()->assertSee('د. سارة')->assertSee('data-public-link', false);
        $this->actingAs($this->owner)->get(route('appointments.setup', ['tab' => 'providers']))->assertOk()->assertSee('استشارية جلدية');
        $this->actingAs($this->owner)->get(route('appointments.setup', ['tab' => 'policy']))->assertOk()->assertSee(Bookings::publicUrl($this->est));
        $this->actingAs($this->owner)->getJson(route('appointments.slots', ['service' => $this->service->id, 'provider' => $this->doctor->id, 'date' => $this->day]))
            ->assertOk()->assertJsonPath('times.0', '09:00');

        $this->actingAs($this->owner)->post(route('appointments.store'), [
            'service_id' => $this->service->id, 'provider_id' => $this->doctor->id, 'mode' => 'in_person', 'date' => $this->day, 'time' => '09:00',
            'customer_name' => 'منى', 'customer_phone' => '0541112223',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $a = Appointment::sole();
        $this->assertSame(['staff', 'booked', '0.00'], [$a->source, $a->status, $a->pay_amount]);
        $this->actingAs($this->owner)->get(route('appointments.index', ['date' => $this->day]))->assertOk()->assertSee('منى')->assertSee('data-appointment="'.$a->public_id.'"', false);

        $this->actingAs($this->owner)->post(route('appointments.reschedule', $a), ['date' => $this->day, 'time' => '11:00'])->assertRedirect();
        $this->assertSame('11:00', $a->fresh()->starts_at->timezone(Bookings::tz())->format('H:i'));
        $this->assertSame(0, $a->fresh()->reschedules); // تغيير الموظف لا يُحسب على العميل

        $this->actingAs($this->owner)->post(route('appointments.status', $a), ['status' => 'arrived'])->assertRedirect();
        $this->assertSame('arrived', $a->fresh()->status);
        $this->actingAs($this->owner)->post(route('appointments.status', $a), ['status' => 'no_show'])->assertRedirect();
        $this->assertSame('no_show', $a->fresh()->status);
        $this->actingAs($this->owner)->post(route('appointments.status', $a), ['status' => 'booked'])->assertRedirect();

        // التذكير الآلي قبل الموعد
        AutoReminders::save($this->est, ['appointment' => ['on' => true, 'channel' => 'sms', 'hours' => 48, 'attempts' => 1]] + AutoReminders::settings($this->est));
        $this->travelTo($a->fresh()->starts_at->copy()->subHours(20));
        AutoReminders::run();
        $this->assertSame(1, MessageLog::where('kind', 'appointment_reminder')->count());
        AutoReminders::run();
        $this->assertSame(1, MessageLog::where('kind', 'appointment_reminder')->count());
        $this->travelBack();

        $this->actingAs($this->owner)->post(route('appointments.cancel', $a), ['reason' => 'اعتذر العميل'])->assertRedirect();
        $this->assertSame(['cancelled', 'اعتذر العميل'], [$a->fresh()->status, $a->fresh()->cancel_reason]);
        $this->actingAs($this->owner)->post(route('appointments.status', $a), ['status' => 'arrived'])->assertSessionHasErrors('status');

        $this->actingAs($this->owner)->get(route('message-credits.show'))->assertOk()->assertSee('data-rule="appointment"', false);
    }

    public function test_public_page_is_closed_when_the_addon_or_page_is_off(): void
    {
        Bookings::save($this->est, ['public' => false] + Bookings::settings($this->est));
        $this->get(route('booking.show', $this->est->public_id))->assertNotFound();
        Bookings::save($this->est, ['public' => true] + Bookings::settings($this->est));
        $this->est->forceFill(['addons' => ['online_store']])->save();
        $this->get(route('booking.show', $this->est->public_id))->assertNotFound();
        $this->actingAs($this->owner)->get(route('appointments.index'))->assertRedirect(route('addons.index', ['q' => 'حجز المواعيد']));
    }

    public function test_the_calendar_shows_provider_and_service_names_in_the_page_language(): void
    {
        $this->doctor->update(['name_en' => 'Dr. Sara', 'title_en' => 'Dermatology consultant']);
        $this->bookPublic();

        $this->actingAs($this->owner)->get(route('appointments.index', ['day' => $this->day]))->assertOk()->assertSee('د. سارة')->assertSee('استشارية جلدية')->assertSee('كشف جلدية');
        $this->actingAs($this->owner)->withSession(['locale' => 'en'])->get(route('appointments.index', ['day' => $this->day]))->assertOk()
            ->assertSee('Dr. Sara')->assertSee('Dermatology consultant')->assertSee('Dermatology visit')->assertDontSee('استشارية جلدية');
    }
}
