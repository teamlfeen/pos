<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\User;
use App\Services\HrService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الحضور بأكثر من فترة: الدوام المقسوم، والدخول والخروج أكثر من مرة، والدوام الليلي، والتعديل اليدوي، والتطبيق */
class AttendancePeriodsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    private HrService $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2026-11-25 08:00'); // الأربعاء
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->branch = Branch::where('code', 'MAIN')->first();
        $this->hr = app(HrService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, config('app.display_timezone')));
    }

    private function employee(array $attrs = []): Employee
    {
        return Employee::create($attrs + [
            'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->branch->id, 'code' => 'EMP-'.random_int(1000, 9999),
            'name' => 'موظف الفترتين', 'nationality' => 'SA', 'hire_date' => '2026-01-01', 'basic_salary' => 6000, 'housing_allowance' => 0,
            'transport_allowance' => 0, 'other_allowance' => 0, 'shift_start' => '09:00', 'shift_end' => '13:00', 'shift2_start' => '17:00', 'shift2_end' => '21:00', 'weekly_off' => [5, 6],
        ]);
    }

    private function day(Employee $e, string $date = '2026-11-25'): ?Attendance
    {
        return Attendance::with('punches')->where(['employee_id' => $e->id, 'date' => $date])->first();
    }

    public function test_split_shift_punches_twice_a_day_and_measures_each_period(): void
    {
        $e = $this->employee();
        $this->assertSame(480, $e->shiftMinutes());
        $this->assertSame('09:00–13:00 · 17:00–21:00', $e->shiftLabel());

        $this->at('2026-11-25 09:20');
        $this->actingAs($this->owner)->post(route('hr.attendance.punch', $e), ['action' => 'in'])->assertSessionHasNoErrors();
        $this->at('2026-11-25 13:00');
        $this->post(route('hr.attendance.punch', $e), ['action' => 'out'])->assertSessionHasNoErrors();
        $this->post(route('hr.attendance.punch', $e), ['action' => 'out'])->assertSessionHasErrors('attendance');
        $row = $this->day($e);
        $this->assertSame([20, 0, 220], [$row->late_minutes, $row->early_leave_minutes, $row->worked_minutes]);
        $this->assertSame('13:00', $row->check_out_at->timezone(config('app.display_timezone'))->format('H:i'));

        // الفترة المسائية: داخل السماح، وفترة مفتوحة تُفرغ الانصراف (حاضر الآن)
        $this->at('2026-11-25 17:05');
        $this->post(route('hr.attendance.punch', $e), ['action' => 'in'])->assertSessionHasNoErrors();
        $this->post(route('hr.attendance.punch', $e), ['action' => 'in'])->assertSessionHasErrors('attendance');
        $this->assertNull($this->day($e)->check_out_at);
        $this->get(route('hr.attendance'))->assertOk()->assertSee('حاضر الآن')->assertSee('09:00–13:00 · 17:00–21:00')->assertSee('تسجيل انصراف');

        $this->at('2026-11-25 21:40');
        $this->post(route('hr.attendance.punch', $e), ['action' => 'out'])->assertSessionHasNoErrors();
        $row = $this->day($e);
        $this->assertCount(2, $row->punches);
        $this->assertSame([20, 0, 220 + 275, 40], [$row->late_minutes, $row->early_leave_minutes, $row->worked_minutes, $row->overtime_minutes]);
        $this->get(route('hr.attendance'))->assertSee('حضور فترة جديدة')->assertSee('انصرف');

        // الشهر يجمع التأخير والإضافي من الفترات
        $month = $this->hr->calculate($e->fresh(), '2026-11');
        $this->assertSame(20, $month['late_minutes']);
        $this->assertSame(40, $month['overtime_minutes']);
    }

    public function test_break_inside_a_period_is_early_leave_and_missed_period_is_shown(): void
    {
        $e = $this->employee(['shift_end' => '17:00', 'shift2_start' => null, 'shift2_end' => null]);
        $this->actingAs($this->owner)->put(route('hr.attendance.save', $e), ['date' => '2026-11-24', 'periods' => [
            ['in' => '08:50', 'out' => '12:00'], ['in' => '13:00', 'out' => '17:20'],
        ]])->assertSessionHasNoErrors();
        $row = $this->day($e, '2026-11-24');
        $this->assertSame([0, 60, 190 + 260, 20], [$row->late_minutes, $row->early_leave_minutes, $row->worked_minutes, $row->overtime_minutes]);
        $this->assertSame('manual', $row->punches->first()->source);

        // دوام مقسوم حضر صباحه فقط
        $split = $this->employee(['code' => 'EMP-SPLIT']);
        $this->hr->saveDay($split, '2026-11-24', [['in' => '09:00', 'out' => '13:00']], null, $this->owner);
        $this->assertSame([1], $this->hr->missedPeriods($this->day($split, '2026-11-24'), $split));
        $this->get(route('hr.attendance', ['date' => '2026-11-24']))->assertSee('لم يحضر الفترة 2');
    }

    public function test_manual_periods_are_validated_and_clearing_deletes_the_day(): void
    {
        $e = $this->employee();
        $this->actingAs($this->owner);
        $save = fn (array $periods) => $this->put(route('hr.attendance.save', $e), ['date' => '2026-11-24', 'periods' => $periods]);
        $save([['in' => '09:00', 'out' => ''], ['in' => '17:00', 'out' => '21:00']])->assertSessionHasErrors('periods.0.out');
        $save([['in' => '', 'out' => '13:00']])->assertSessionHasErrors('periods.0.in');
        $save([['in' => '13:00', 'out' => '14:00'], ['in' => '07:00', 'out' => '08:00']])->assertSessionHasErrors('periods.1.in');
        $save([['in' => '09:00', 'out' => '13:00'], ['in' => '17:00', 'out' => '']])->assertSessionHasNoErrors();
        $this->assertNull($this->day($e, '2026-11-24')->check_out_at); // الأخيرة مفتوحة
        $this->assertSame(['periods[0][in]' => '09:00', 'periods[0][out]' => '13:00', 'periods[1][in]' => '17:00', 'periods[1][out]' => null],
            collect(Attendance::dayForm('2026-11-24', $this->day($e, '2026-11-24')))->only(['periods[0][in]', 'periods[0][out]', 'periods[1][in]', 'periods[1][out]'])->all());

        // الصيغة القديمة (حضور وانصراف) ما زالت مقبولة
        $this->put(route('hr.attendance.save', $e), ['date' => '2026-11-23', 'in' => '09:00', 'out' => '13:00'])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->day($e, '2026-11-23')->punches);

        $save([['in' => '', 'out' => '']])->assertSessionHasNoErrors();
        $this->assertNull($this->day($e, '2026-11-24'));
        $this->get(route('hr.employees.show', $e))->assertOk()->assertSee('إضافة فترة')->assertSee('09:00–13:00 · 17:00–21:00');
    }

    public function test_night_shift_check_out_after_midnight_closes_yesterday(): void
    {
        $e = $this->employee(['shift_start' => '22:00', 'shift_end' => '06:00', 'shift2_start' => null, 'shift2_end' => null]);
        $this->at('2026-11-25 22:00');
        $this->hr->punch($e, 'in', $this->owner);
        $this->at('2026-11-26 06:10');
        $this->hr->punch($e, 'out', $this->owner);
        $row = $this->day($e);
        $this->assertSame([490, 0, 0], [$row->worked_minutes, $row->late_minutes, $row->overtime_minutes]);
        $this->assertNull($this->day($e, '2026-11-26'));
    }

    public function test_second_period_must_not_overlap_the_first(): void
    {
        $e = $this->employee();
        $values = fn (array $over) => $over + $e->formValues() + ['establishment_id' => $e->establishment_id];
        $this->actingAs($this->owner)->put(route('hr.employees.update', $e), $values(['shift2_start' => '12:00', 'shift2_end' => '15:00']))->assertSessionHasErrors('shift2_start');
        $this->put(route('hr.employees.update', $e), $values(['shift2_start' => '16:00', 'shift2_end' => '']))->assertSessionHasErrors('shift2_end');
        $this->put(route('hr.employees.update', $e), $values(['shift2_start' => '16:00', 'shift2_end' => '20:00']))->assertSessionHasNoErrors();
        $this->assertSame('09:00–13:00 · 16:00–20:00', $e->fresh()->shiftLabel());
        $this->put(route('hr.employees.update', $e), $values(['shift2_start' => '', 'shift2_end' => '']))->assertSessionHasNoErrors();
        $this->assertSame('09:00–13:00', $e->fresh()->shiftLabel());
    }

    public function test_app_checks_in_again_after_checking_out(): void
    {
        $user = User::where('email', 'employee@sabeel.test')->first();
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Employee@123', 'device_name' => 'test'])->json('token');
        $auth = ['Authorization' => 'Bearer '.$token];
        $this->employee(['user_id' => $user->id]);

        $this->at('2026-11-25 09:00');
        $this->postJson('/api/v1/attendance/check-in', [], $auth)->assertOk();
        $this->at('2026-11-25 13:00');
        $this->postJson('/api/v1/attendance/check-out', [], $auth)->assertOk()
            ->assertJsonPath('data.today.can_check_in', true)->assertJsonPath('data.today.can_check_out', false)
            ->assertJsonPath('data.employee.shifts.1', ['start' => '17:00', 'end' => '21:00']);
        $this->at('2026-11-25 17:00');
        $this->postJson('/api/v1/attendance/check-in', [], $auth)->assertOk()
            ->assertJsonPath('data.today.periods', [['in' => '09:00', 'out' => '13:00'], ['in' => '17:00', 'out' => null]])
            ->assertJsonPath('data.today.check_out', null)->assertJsonPath('data.today.can_check_out', true);
    }
}
