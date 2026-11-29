<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeExitVisa;
use App\Models\EmployeeLeave;
use App\Models\User;
use App\Services\DutyStatus;
use App\Services\EndOfServiceService;
use App\Services\HrService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TAS-2683: فلتر الجنسيات الفعلية، والحالة الوظيفية وحالة الدوام، ورصيد الإجازات الاختياري، وتأشيرة الخروج والعودة */
class EmployeeStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        // الأربعاء 25 نوفمبر 2026، 10:00 الرياض
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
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
            'name' => 'موظف تجربة', 'nationality' => 'SA', 'hire_date' => '2026-01-01', 'basic_salary' => 6000, 'housing_allowance' => 0,
            'transport_allowance' => 0, 'other_allowance' => 0, 'shift_start' => '09:00', 'shift_end' => '17:00', 'weekly_off' => [5, 6],
        ]);
    }

    public function test_nationality_filter_lists_only_nationalities_present_with_counts(): void
    {
        $this->employee(['name' => 'كينية أولى', 'nationality' => 'KE']);
        $this->employee(['name' => 'كينية ثانية', 'nationality' => 'KE']);
        $kenyans = Employee::where('establishment_id', $this->owner->establishment_id)->where('nationality', 'KE')->where('status', 'active')->count();

        $page = $this->actingAs($this->owner)->get(route('hr.index'))->assertOk();
        $page->assertSee('<option value="KE" >كيني ('.$kenyans.')</option>', false);
        $absent = collect(array_keys(Employee::NATIONALITIES))->first(fn ($c) => ! Employee::where('establishment_id', $this->owner->establishment_id)->where('nationality', $c)->exists());
        $page->assertDontSee('<option value="'.$absent.'" >', false); // خيارات الفلتر (نافذة الموظف فيها كل الجنسيات)

        $this->actingAs($this->owner)->get(route('hr.index', ['nationality' => 'KE']))->assertOk()
            ->assertSee('كينية أولى')->assertSee('كينية ثانية')
            ->assertViewHas('employees', fn ($p) => $p->total() === $kenyans);
        // الرابط القديم «سعودي» ما زال يعمل
        $this->actingAs($this->owner)->get(route('hr.index', ['nationality' => 'saudi']))
            ->assertViewHas('employees', fn ($p) => collect($p->items())->every(fn ($e) => $e->nationality === 'SA'));
    }

    public function test_duty_status_is_separate_from_employment_status_and_filterable(): void
    {
        $present = $this->employee(['name' => 'حاضر اليوم']);
        app(HrService::class)->punch($present, 'in', $this->owner);
        $absent = $this->employee(['name' => 'غائب اليوم']);
        $later = $this->employee(['name' => 'دوامه مسائي', 'shift_start' => '16:00', 'shift_end' => '23:00']);
        $off = $this->employee(['name' => 'يوم راحته', 'weekly_off' => [3]]);
        $onLeave = $this->employee(['name' => 'في إجازة مرضية']);
        EmployeeLeave::create(['establishment_id' => $onLeave->establishment_id, 'employee_id' => $onLeave->id, 'type' => 'sick', 'starts_on' => '2026-11-24', 'ends_on' => '2026-11-26', 'days' => 3, 'status' => 'approved']);
        $abroad = $this->employee(['name' => 'مسافر بتأشيرة', 'nationality' => 'EG']);
        EmployeeExitVisa::create(['establishment_id' => $abroad->establishment_id, 'employee_id' => $abroad->id, 'type' => 'single', 'departs_on' => '2026-11-20', 'duration_days' => 30]);
        $suspended = $this->employee(['name' => 'موقوف عن العمل', 'status' => 'suspended']);

        $duty = DutyStatus::for(collect([$present, $absent, $later, $off, $onLeave, $abroad, $suspended]));
        $this->assertSame('present', $duty[$present->id]['key']);
        $this->assertSame('absent', $duty[$absent->id]['key']);
        $this->assertSame('not_yet', $duty[$later->id]['key']);
        $this->assertSame('off', $duty[$off->id]['key']);
        $this->assertSame('leave', $duty[$onLeave->id]['key']);
        $this->assertSame('abroad', $duty[$abroad->id]['key']);
        $this->assertStringContainsString('2026-12-20', $duty[$abroad->id]['note']);
        $this->assertArrayNotHasKey($suspended->id, $duty); // الموقوف بلا حالة دوام

        $this->actingAs($this->owner)->get(route('hr.index'))->assertOk()->assertSee('الحالة الوظيفية')->assertSee('الدوام اليوم')->assertSee('خارج المملكة');
        $this->actingAs($this->owner)->get(route('hr.index', ['duty' => 'abroad']))
            ->assertViewHas('employees', fn ($p) => $p->total() === 1 && $p->items()[0]->is($abroad));
        $this->actingAs($this->owner)->get(route('hr.index', ['duty' => 'absent']))
            ->assertViewHas('employees', fn ($p) => collect($p->items())->contains(fn ($e) => $e->is($absent)) && ! collect($p->items())->contains(fn ($e) => $e->is($present)));
        $this->actingAs($this->owner)->get(route('hr.index', ['status' => 'suspended']))
            ->assertViewHas('employees', fn ($p) => collect($p->items())->contains(fn ($e) => $e->is($suspended)));
        // الملف ونافذة التفاصيل
        $this->actingAs($this->owner)->get(route('hr.employees.show', $abroad))->assertOk()->assertSee('على رأس العمل')->assertSee('خارج المملكة')->assertSee('تأشيرة الخروج والعودة');
        $this->actingAs($this->owner)->withHeader('X-Peek', '1')->get(route('hr.employees.show', $present))->assertOk()->assertSee('مداوم');
        // صفحة الحضور لا تعدّ المسافر غائبًا
        $this->actingAs($this->owner)->get(route('hr.attendance'))->assertOk()->assertViewHas('abroad', fn ($a) => $a->has($abroad->id));
    }

    public function test_leave_balance_can_be_turned_off_for_the_establishment(): void
    {
        $e = $this->employee(['hire_date' => '2026-10-01']); // رصيده نحو 3.2 يوم
        $leave = ['employee_id' => $e->id, 'type' => 'annual', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-10', 'approve' => 1];
        $this->actingAs($this->owner)->post(route('hr.leaves.store'), $leave)->assertSessionHasErrors('ends_on');

        $this->actingAs($this->owner)->put(route('hr.settings'), ['leave_balance' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($e->fresh()->tracksLeaveBalance());
        $this->actingAs($this->owner)->post(route('hr.leaves.store'), $leave)->assertSessionHasNoErrors();
        $this->assertSame(10, (int) $e->leaves()->where('type', 'annual')->value('days'));

        $this->actingAs($this->owner)->get(route('hr.employees.show', $e))->assertOk()->assertDontSee('رصيد الإجازة السنوية');
        $this->assertSame(0.0, (float) app(EndOfServiceService::class)->quote($e->fresh(), '2026-11-25', 'contract_end')['leave_days']);
        // نموذج الموظف بلا حقل الإجازة السنوية يُحفظ
        $this->actingAs($this->owner)->put(route('hr.employees.update', $e), $e->formValues() + ['weekly_off' => [5]])->assertSessionHasNoErrors();
        // الرصيد في API تطبيق الموظف null
        $this->actingAs($this->owner)->put(route('hr.settings'), ['leave_balance' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($e->fresh()->tracksLeaveBalance());
    }

    public function test_exit_reentry_visa_lifecycle_and_document_alert(): void
    {
        $e = $this->employee(['name' => 'عامل مسافر', 'nationality' => 'IN']);
        $this->actingAs($this->owner)->post(route('hr.exit-visas.store', $e), ['type' => 'single', 'number' => 'ER123', 'issued_on' => '2026-11-10', 'departs_on' => '2026-11-05', 'duration_days' => 30])
            ->assertSessionHasErrors('departs_on');
        $this->actingAs($this->owner)->post(route('hr.exit-visas.store', $e), ['type' => 'single', 'number' => 'ER123', 'issued_on' => '2026-11-10', 'duration_days' => 30])
            ->assertSessionHasNoErrors();
        $visa = $e->exitVisas()->first();
        $this->assertSame('issued', $visa->state());
        $this->assertNull($visa->return_by);
        $this->assertNotSame('abroad', DutyStatus::forOne($e)['key']); // لم يغادر بعد
        // تأشيرة ثانية مع قائمة: مرفوضة
        $this->actingAs($this->owner)->post(route('hr.exit-visas.store', $e), ['type' => 'multiple', 'duration_days' => 90])->assertSessionHasErrors('number');

        // غادر قبل 20 يومًا بمدة 30: العودة بعد 10 أيام = تنبيه وثائق
        $this->actingAs($this->owner)->put(route('hr.exit-visas.update', $visa), ['type' => 'single', 'number' => 'ER123', 'issued_on' => '2026-11-01', 'departs_on' => '2026-11-05', 'duration_days' => 30])
            ->assertSessionHasNoErrors();
        $visa->refresh();
        $this->assertSame('2026-12-05', $visa->return_by->toDateString());
        $this->assertSame('out', $visa->state());
        $this->assertSame('abroad', DutyStatus::forOne($e)['key']);
        $alerts = $e->fresh()->documentAlerts();
        $this->assertSame([10], collect($alerts)->filter(fn ($a) => str_contains($a[0], 'تأشيرة'))->pluck(2)->all());
        $this->actingAs($this->owner)->get(route('hr.index', ['docs' => 'expiring']))->assertSee('عامل مسافر')->assertSee('العودة من التأشيرة');
        // لا تُلغى بعد المغادرة
        $this->actingAs($this->owner)->post(route('hr.exit-visas.action', [$visa, 'cancel']))->assertStatus(422);

        // تجاوز المدة
        Carbon::setTestNow(Carbon::parse('2026-12-08 10:00', config('app.display_timezone')));
        $this->assertSame('overdue', $visa->fresh()->state());
        $this->assertSame(-3, collect($e->fresh()->documentAlerts())->last()[2]);

        // العودة
        $this->actingAs($this->owner)->post(route('hr.exit-visas.action', [$visa, 'return']), ['returned_on' => '2026-11-01'])->assertSessionHasErrors('returned_on');
        $this->actingAs($this->owner)->post(route('hr.exit-visas.action', [$visa, 'return']), ['returned_on' => '2026-12-07'])->assertSessionHasNoErrors();
        $this->assertSame('returned', $visa->fresh()->state());
        $this->assertNotSame('abroad', DutyStatus::forOne($e)['key']);
        $this->assertEmpty(collect($e->fresh()->documentAlerts())->filter(fn ($a) => str_contains($a[0], 'تأشيرة')));
    }

    public function test_visa_routes_are_scoped_and_need_manage_permission(): void
    {
        $e = $this->employee();
        $visa = EmployeeExitVisa::create(['establishment_id' => $e->establishment_id, 'employee_id' => $e->id, 'type' => 'single', 'duration_days' => 30]);
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->actingAs($other)->post(route('hr.exit-visas.action', [$visa, 'cancel']))->assertStatus($other->can('hr') ? 404 : 403);
        }
        $cashier = User::where('establishment_id', $this->owner->establishment_id)->get()->first(fn ($u) => ! $u->can('hr-employees-manage'));
        $this->assertNotNull($cashier);
        $this->actingAs($cashier)->post(route('hr.exit-visas.action', [$visa, 'cancel']))->assertForbidden();
        $this->actingAs($cashier)->put(route('hr.settings'), ['leave_balance' => 0])->assertForbidden();
        $this->assertNull($visa->fresh()->cancelled_at);

        $this->actingAs($this->owner)->post(route('hr.exit-visas.action', [$visa, 'cancel']))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $visa->fresh()->state());
    }
}
