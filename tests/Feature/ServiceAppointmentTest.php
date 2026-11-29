<?php

namespace Tests\Feature;

use App\Http\Controllers\ServiceAppointmentController;
use App\Models\Location;
use App\Models\ServiceAppointment;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ServiceAppointmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_settings_public_page_capacity_and_arrival(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $branch = $owner->branchIds()->first();
        $center = Location::create(['branch_id' => $branch, 'type' => 'service_center', 'service_kind' => 'device', 'code' => 'SC9', 'name' => 'صيانة الجوالات', 'is_sellable' => true, 'is_active' => true]);
        $tz = config('app.display_timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-01 08:00', $tz)); // الثلاثاء
        $day = '2026-12-02';

        // بلا تفعيل: الصفحة العامة 404، وصفحة الموظف تعمل
        $link = ServiceAppointmentController::url($center);
        $this->get($link)->assertNotFound();
        $this->actingAs($owner)->get(route('work-orders.appointments'))->assertOk()->assertSee('صيانة الجوالات')->assertSee('غير مفعّل');

        // الإعداد: 10:00–12:00 كل ساعة، موعدان في الوقت نفسه، الأربعاء فقط
        $this->put(route('work-orders.appointments.settings', $center), ['on' => 1, 'from' => '10:00', 'to' => '12:00', 'slot' => 60, 'capacity' => 2, 'days' => [3]])->assertSessionHasNoErrors();
        $this->assertTrue($center->fresh()->booking()['on']);
        $this->put(route('work-orders.appointments.settings', $center), ['on' => 1, 'from' => '12:00', 'to' => '10:00', 'slot' => 60, 'capacity' => 2])->assertSessionHasErrors('to');

        // الصفحة العامة: الأربعاء بوقتين، والرابط بلا توقيع مرفوض
        auth()->logout();
        $this->get(route('book.show', $center))->assertForbidden();
        $this->get($link)->assertOk()->assertSee('صيانة الجوالات')->assertSee('10:00')->assertSee('11:00')->assertDontSee('12:00');
        $post = \Illuminate\Support\Facades\URL::signedRoute('book.store', ['location' => $center->id]);
        $this->post($post, ['date' => '2026-12-03', 'time' => '10:00', 'customer_name' => 'سارة', 'customer_phone' => '0551234567'])->assertSessionHasErrors('time'); // الخميس مغلق
        $this->post($post, ['date' => $day, 'time' => '10:00', 'customer_name' => 'سارة', 'customer_phone' => '٠٥٥١٢٣٤٥٦٧', 'item' => 'آيفون 12'])->assertOk()->assertSee('حُجز موعدك');
        $this->post($post, ['date' => $day, 'time' => '10:00', 'customer_name' => 'علي', 'customer_phone' => '0559876543'])->assertOk();
        // امتلأ الوقت (السعة 2)
        $this->post($post, ['date' => $day, 'time' => '10:00', 'customer_name' => 'منى', 'customer_phone' => '0550000001'])->assertSessionHasErrors('time');
        $this->assertSame(['11:00' => 2], app(\App\Services\AppointmentService::class)->slots($center->fresh(), $day));
        $a = ServiceAppointment::where('customer_name', 'سارة')->firstOrFail();
        $this->assertSame(['online', '0551234567', '10:00'], [$a->source, $a->customer_phone, $a->starts_at->timezone($tz)->format('H:i')]);

        // الموظف يحجز خارج السعة، ويرى اليوم، ثم الحضور يفتح أمر شغل بنوع المركز ورقم الدور
        $this->actingAs($owner)->post(route('work-orders.appointments.store'), ['location_id' => $center->id, 'date' => $day, 'time' => '10:00', 'customer_name' => 'منى', 'customer_phone' => '0550000001'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('work-orders.appointments.store'), ['location_id' => $center->id, 'date' => $day, 'time' => '10:20', 'customer_name' => 'منى', 'customer_phone' => '0550000001'])->assertSessionHasErrors('time');
        $this->get(route('work-orders.appointments', ['date' => $day]))->assertOk()->assertSee('سارة')->assertSee('منى')->assertSee('حجز إلكتروني');
        $this->post(route('work-orders.appointments.status', $a), ['status' => 'arrived'])->assertRedirect();
        $wo = WorkOrder::latest('id')->firstOrFail();
        $this->assertSame(['device', $center->id, 'آيفون 12', 1], [$wo->kind, $wo->location_id, $wo->item, $wo->queue_no]);
        $this->assertSame(['arrived', $wo->id], [$a->fresh()->status, $a->fresh()->work_order_id]);
        $this->post(route('work-orders.appointments.status', $a), ['status' => 'arrived'])->assertSessionHasErrors('status');
        $b = ServiceAppointment::where('customer_name', 'علي')->firstOrFail();
        $this->post(route('work-orders.appointments.status', $b), ['status' => 'cancelled'])->assertSessionHasNoErrors();
        // الإلغاء يُتيح الوقت من جديد (بعد إلغاء موعد الموظف الزائد عن السعة)
        $this->post(route('work-orders.appointments.status', ServiceAppointment::where('customer_name', 'منى')->firstOrFail()), ['status' => 'cancelled'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->post($post, ['date' => $day, 'time' => '10:00', 'customer_name' => 'ريم', 'customer_phone' => '0550000002'])->assertSessionHasNoErrors();
        Carbon::setTestNow();
    }
}
