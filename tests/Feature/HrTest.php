<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Employee;
use App\Models\EmployeeLeave;
use App\Models\FinancialAccount;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\HrService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        // الأربعاء 25 نوفمبر 2026، 09:00 الرياض
        Carbon::setTestNow(Carbon::parse('2026-11-25 09:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->branch = Branch::where('code', 'MAIN')->first();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function employee(array $attrs = []): Employee
    {
        return Employee::create($attrs + [
            'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->branch->id, 'code' => 'EMP-'.random_int(1000, 9999),
            'name' => 'موظف تجربة', 'nationality' => 'SA', 'hire_date' => '2026-01-01', 'basic_salary' => 6000, 'housing_allowance' => 1500,
            'transport_allowance' => 0, 'other_allowance' => 0, 'shift_start' => '09:00', 'shift_end' => '17:00', 'weekly_off' => [5, 6],
        ]);
    }

    public function test_owner_adds_employee_with_documents_and_validation(): void
    {
        $base = [
            'name' => 'سارة الدوسري', 'gender' => 'female', 'nationality' => 'SA', 'branch_id' => $this->branch->id, 'employment_type' => 'full_time',
            'status' => 'active', 'hire_date' => '2026-11-01', 'id_type' => 'national_id', 'id_number' => '1098765432', 'id_expiry' => '2026-12-10',
            'basic_salary' => 5000, 'housing_allowance' => 1250, 'annual_leave_days' => 21, 'shift_start' => '09:00', 'shift_end' => '17:00',
            'weekly_off' => [5], 'gosi_registered' => 1,
        ];
        $this->actingAs($this->owner)->post(route('hr.employees.store'), $base + ['iban' => 'SA12'])->assertSessionHasErrors('iban');

        $this->actingAs($this->owner)->post(route('hr.employees.store'), $base + ['iban' => 'SA03 8000 0000 6080 1016 7519'])->assertRedirect();
        $e = Employee::where('id_number', '1098765432')->firstOrFail();
        $this->assertSame('SA0380000000608010167519', $e->iban);
        $this->assertMatchesRegularExpression('/^EMP-\d{4}$/', $e->code);
        $this->assertSame([['الهوية الوطنية', 15]], array_map(fn ($a) => [$a[0], $a[2]], $e->documentAlerts()));
        // السعودي: 9.75% على الموظف و11.75% على المنشأة من (الأساسي + السكن)
        $this->assertEquals([609.38, 734.38], $e->gosi());

        $this->actingAs($this->owner)->get(route('hr.index'))->assertOk()->assertSee('سارة الدوسري')->assertSee('تنبيهات الوثائق');
        $this->actingAs($this->owner)->get(route('hr.employees.show', $e))->assertOk()->assertSee('1098765432')->assertSee('data-tabs="employee"', false)->assertSee('#tab-attendance', false);
    }

    public function test_employee_peek_window_shows_documents_with_expiry_badges(): void
    {
        $e = $this->employee(['id_type' => 'iqama', 'id_number' => '2412345678', 'id_expiry' => '2026-11-20', 'passport_number' => 'P1234567',
            'passport_expiry' => '2026-12-15', 'insurance_expiry' => '2027-06-01']);

        $docs = $e->documents();
        $this->assertSame(['bad', -5], [$docs['id_expiry']['tone'], $docs['id_expiry']['left']]);
        $this->assertSame('warn', $docs['passport_expiry']['tone']);
        $this->assertSame('good', $docs['insurance_expiry']['tone']);
        $this->assertNull($docs['work_permit_expiry']['tone']);

        $this->actingAs($this->owner)->get(route('hr.employees.show', $e), ['X-Peek' => '1'])->assertOk()
            ->assertDontSee('data-tabs="employee"', false)->assertSee('data-peek-title', false)
            ->assertSee('إقامة')->assertSee('منتهية منذ 5 يوم')->assertSee('تنتهي بعد 20 يوم')->assertSee('P1234567')->assertSee('وثائق منتهية')
            ->assertSee(route('hr.employees.show', $e));
        $this->actingAs($this->owner)->get(route('hr.index'))->assertSee('data-peek="'.route('hr.employees.show', $e).'"', false);
    }

    public function test_staff_without_hr_permission_is_blocked(): void
    {
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->get(route('hr.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('hr.payroll'))->assertForbidden();
    }

    public function test_punch_measures_late_and_overtime_by_shift(): void
    {
        $e = $this->employee();
        $hr = app(HrService::class);

        Carbon::setTestNow(Carbon::parse('2026-11-25 09:25', config('app.display_timezone')));
        $this->actingAs($this->owner)->post(route('hr.attendance.punch', $e), ['action' => 'in'])->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2026-11-25 18:10', config('app.display_timezone')));
        $hr->punch($e, 'out', $this->owner);

        $row = Attendance::where('employee_id', $e->id)->first();
        $this->assertSame(25, $row->late_minutes);
        $this->assertSame(70, $row->overtime_minutes);
        $this->assertSame(525, $row->worked_minutes);

        // تأخير داخل السماح (10 دقائق) ما يُحسب، والإضافي أقل من 15 دقيقة ما يُحسب
        $hr->saveDay($e, '2026-11-24', [['in' => '09:08', 'out' => '17:10']], null, $this->owner);
        $day = Attendance::where(['employee_id' => $e->id, 'date' => '2026-11-24'])->first();
        $this->assertSame(0, $day->late_minutes);
        $this->assertSame(0, $day->overtime_minutes);

        $this->expectExceptionMessage('تم تسجيل الانصراف');
        $hr->punch($e, 'out', $this->owner);
    }

    public function test_leave_respects_balance_and_overlap(): void
    {
        $e = $this->employee(['hire_date' => '2026-01-01', 'annual_leave_days' => 21]);
        $this->actingAs($this->owner)->post(route('hr.leaves.store'), [
            'employee_id' => $e->id, 'type' => 'annual', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-30', 'approve' => 1,
        ])->assertSessionHasErrors('ends_on'); // الرصيد حوالي 19 يوم فقط

        $this->actingAs($this->owner)->post(route('hr.leaves.store'), [
            'employee_id' => $e->id, 'type' => 'annual', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-05',
        ])->assertSessionHasNoErrors();
        $leave = EmployeeLeave::where('employee_id', $e->id)->firstOrFail();
        $this->assertSame('pending', $leave->status);
        $this->assertSame(5, $leave->days);

        $this->actingAs($this->owner)->post(route('hr.leaves.store'), [
            'employee_id' => $e->id, 'type' => 'sick', 'starts_on' => '2026-12-04', 'ends_on' => '2026-12-06',
        ])->assertSessionHasErrors('starts_on');

        $this->actingAs($this->owner)->post(route('hr.leaves.decide', [$leave, 'approved']))->assertSessionHasNoErrors();
        $this->assertSame(5, $e->leaveBalance()['taken']);
    }

    public function test_payroll_deducts_absence_late_unpaid_leave_and_pays_from_account(): void
    {
        $e = $this->employee(['hire_date' => '2026-01-01', 'basic_salary' => 6000, 'housing_allowance' => 1500]);
        $hr = app(HrService::class);
        // من 16 نوفمبر لليوم (الأربعاء 25): أيام العمل بدون الجمعة والسبت = 16،17،18،19،22،23،24،25
        foreach (['2026-11-16', '2026-11-17', '2026-11-22', '2026-11-23', '2026-11-25'] as $d) {
            $hr->saveDay($e, $d, [['in' => '09:00', 'out' => '17:00']], null, $this->owner);
        }
        $hr->saveDay($e, '2026-11-24', [['in' => '09:30', 'out' => '17:00']], null, $this->owner); // تأخير 30 دقيقة
        $hr->requestLeave($e, ['type' => 'unpaid', 'starts_on' => '2026-11-18', 'ends_on' => '2026-11-18', 'approve' => true], $this->owner);
        // 19 نوفمبر غياب بدون عذر

        $run = $hr->generatePayroll($this->owner->establishment_id, '2026-11', $this->branch->id, $this->owner);
        $item = $run->items()->where('employee_id', $e->id)->firstOrFail();
        $daily = 7500 / 30;
        $this->assertSame(1, $item->absent_days);
        $this->assertSame(1, $item->unpaid_leave_days);
        $this->assertSame(30, $item->late_minutes);
        $this->assertEquals(round(2 * $daily, 2), (float) $item->absence_deduction);
        $this->assertEquals(round(30 * $daily / 480, 2), (float) $item->late_deduction);
        $this->assertEquals(731.25, (float) $item->gosi_employee);
        $this->assertEquals(round(7500 - (float) $item->absence_deduction - (float) $item->late_deduction - 731.25, 2), (float) $item->net);

        // سلفة قبل الاعتماد، وبعد الاعتماد ما يتعدل
        $netBefore = (float) $item->net;
        $hr->adjust($item, ['other_deductions' => 400, 'deductions_note' => 'سلفة']);
        $this->assertEquals(round($netBefore - 400, 2), (float) $item->fresh()->net);
        $this->actingAs($this->owner)->post(route('hr.payroll.action', [$run, 'approve']))->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('hr.payroll.items.update', $item), ['additions' => 100])->assertSessionHasErrors('run');

        // الصرف من نقدية فرع رصيدها ما يكفي يُرفض، ومن البنك ينجح ويسجّل مصروف رواتب
        $cash = FinancialAccount::where('type', 'cash')->where('branch_id', $this->branch->id)->first();
        $cash->update(['balance' => 10]);
        $this->actingAs($this->owner)->post(route('hr.payroll.action', [$run, 'pay']), ['financial_account_id' => $cash->id])->assertSessionHasErrors('financial_account_id');

        $bank = FinancialAccount::where('type', 'bank')->orderBy('id')->first();
        $before = (float) $bank->balance;
        $this->actingAs($this->owner)->post(route('hr.payroll.action', [$run, 'pay']), ['financial_account_id' => $bank->id])->assertSessionHasNoErrors();
        $run->refresh();
        $this->assertSame('paid', $run->status);
        $this->assertEqualsWithDelta($before - (float) $run->total_net, (float) $bank->fresh()->balance, 0.01);
        $this->assertSame($run->items()->where('net', '>', 0)->count(), CashMovement::where(['source_type' => 'payroll_run', 'source_id' => $run->id, 'expense_type' => 'salaries'])->count());

        $this->actingAs($this->owner)->get(route('hr.payroll.show', $run))->assertOk()->assertSee($e->name);
        $this->actingAs($this->owner)->get(route('hr.payroll.slips', [$run, 'employee' => $e->id]))->assertOk()->assertSee('قسيمة راتب')->assertSee('سلفة');

        // مسير ثاني لنفس الشهر يتعارض
        $this->actingAs($this->owner)->post(route('hr.payroll.store'), ['month' => '2026-11'])->assertSessionHasErrors('month');
    }

    /** BUG-4277: طلب متزامن أنشأ مسير الشهر بعد الفحص الأول وقبل المعاملة، فيُرفض هذا ولا يتكرر المسير */
    public function test_payroll_created_meanwhile_by_a_concurrent_request_is_not_duplicated(): void
    {
        $this->employee();
        $hr = app(HrService::class);
        $est = $this->owner->establishment_id;
        $once = false;
        Employee::retrieved(function () use (&$once, $hr, $est) {
            if (! $once) {
                $once = true;
                $hr->generatePayroll($est, '2026-11', null, $this->owner);
            }
        });

        try {
            $hr->generatePayroll($est, '2026-11', null, $this->owner);
            $this->fail('created a second payroll for the same month');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertSame('يوجد مسير لهذا الشهر يغطي نفس الموظفين.', collect($e->errors())->flatten()->first());
        }
        $this->assertSame(1, PayrollRun::where(['establishment_id' => $est, 'month' => '2026-11'])->count());
    }

    public function test_end_of_service_award_by_law(): void
    {
        $e = $this->employee(['hire_date' => '2019-11-26', 'basic_salary' => 8000, 'housing_allowance' => 2000]);
        $eos = $e->endOfService(false, Carbon::parse('2026-11-25'));
        // 7 سنوات: 5 × نصف شهر + 2 × شهر = 4.5 شهر × 10,000
        $this->assertEqualsWithDelta(45000, $eos['amount'], 60);
        $resign = $e->endOfService(true, Carbon::parse('2026-11-25'));
        $this->assertEqualsWithDelta(30000, $resign['amount'], 40); // 5-10 سنوات بالاستقالة: الثلثين
    }

    public function test_employee_checks_in_from_app(): void
    {
        $user = User::where('email', 'employee@sabeel.test')->first();
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Employee@123', 'device_name' => 'test'])->json('token');
        $auth = ['Authorization' => 'Bearer '.$token];

        $this->getJson('/api/v1/attendance', $auth)->assertNotFound(); // غير مربوط بملف موظف

        $e = $this->employee(['user_id' => $user->id, 'name' => 'موظف الصالة']);
        $this->getJson('/api/v1/attendance', $auth)->assertOk()->assertJsonPath('data.today.can_check_in', true)->assertJsonPath('data.employee.code', $e->code);

        Carbon::setTestNow(Carbon::parse('2026-11-25 09:40', config('app.display_timezone')));
        $this->postJson('/api/v1/attendance/check-in', [], $auth)->assertOk()
            ->assertJsonPath('data.today.check_in', '09:40')->assertJsonPath('data.today.late_minutes', 40)->assertJsonPath('data.today.can_check_out', true);
        $this->postJson('/api/v1/attendance/check-in', [], $auth)->assertStatus(422);
        $this->assertSame('app', Attendance::where('employee_id', $e->id)->value('source'));
    }

    public function test_hr_pages_render_without_data(): void
    {
        $run = PayrollRun::first();
        $this->assertNull($run); // بيانات الموظفين التجريبية تنزل خارج الاختبارات فقط
        $this->actingAs($this->owner)->get(route('hr.attendance'))->assertOk();
        $this->actingAs($this->owner)->get(route('hr.leaves'))->assertOk();
        $this->actingAs($this->owner)->get(route('hr.payroll'))->assertOk();
    }

    public function test_department_filter_and_form_list_the_branch_departments(): void
    {
        $dept = \App\Models\Department::whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->actingAs($this->owner)->get(route('hr.index'))->assertOk()
            ->assertSee('<option value="'.$dept->id.'"', false)->assertSee($dept->name);
    }
}
