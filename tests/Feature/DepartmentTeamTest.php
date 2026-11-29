<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** القسم: الفرع ثم مكانه من مواقع الفرع، ونوعه ووصفه، ومدير وأعضاء (الموظف في أكثر من قسم) */
class DepartmentTeamTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->branch = Branch::where('establishment_id', $this->owner->establishment_id)->orderBy('id')->firstOrFail();
    }

    private function employee(string $name, ?int $departmentId = null): Employee
    {
        return Employee::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->branch->id, 'department_id' => $departmentId,
            'code' => 'T-'.mb_substr(md5($name), 0, 6), 'name' => $name, 'hire_date' => '2025-01-01']);
    }

    public function test_department_saves_type_place_description_manager_and_members(): void
    {
        $emps = collect(['سارة', 'فهد', 'نورة'])->map(fn ($n) => $this->employee($n));
        $emps[1]->departments()->attach(Department::where('branch_id', $this->branch->id)->value('id'), ['role' => 'member']);
        $loc = Location::where('branch_id', $this->branch->id)->where('type', 'warehouse')->firstOrFail();
        $this->actingAs($this->owner)->post(route('manage.store', 'department'), [
            'branch_id' => $this->branch->id, 'type' => 'service', 'code' => 'SRV', 'name' => 'خدمة العملاء', 'location_id' => $loc->id,
            'description' => 'استقبال طلبات الصيانة', 'is_active' => 1,
            'manager_employee_id' => $emps[0]->id, 'members' => [$emps[0]->id, $emps[1]->id, $emps[2]->id],
        ])->assertSessionHasNoErrors();

        $d = Department::where('branch_id', $this->branch->id)->where('code', 'SRV')->firstOrFail();
        $this->assertSame('service', $d->type);
        $this->assertSame('استقبال طلبات الصيانة', $d->description);
        $this->assertSame($loc->id, $d->location_id);
        $this->assertSame($emps[0]->id, $d->managerEmployee()?->id);
        $this->assertSame($emps[0]->user_id, $d->manager_id);
        $this->assertEqualsCanonicalizing([$emps[1]->id, $emps[2]->id], $d->members->where('pivot.role', 'member')->pluck('id')->all());

        // الموظف نفسه في أكثر من قسم
        $this->assertGreaterThanOrEqual(2, $emps[1]->departments()->count());

        // التعديل: مدير آخر، وإزالة عضو
        $this->put(route('manage.update', ['department', $d->id]), [
            'branch_id' => $this->branch->id, 'type' => 'service', 'code' => 'SRV', 'name' => 'خدمة العملاء', 'is_active' => 1,
            'manager_employee_id' => $emps[1]->id, 'members' => [$emps[2]->id],
        ])->assertSessionHasNoErrors();
        $d->refresh()->load('members');
        $this->assertSame($emps[1]->id, $d->managerEmployee()?->id);
        $this->assertEqualsCanonicalizing([$emps[1]->id, $emps[2]->id], $d->members->pluck('id')->all());

        $this->get(route('branches.show', $this->branch), ['X-Peek' => '1'])->assertOk()->assertSee('خدمة العملاء')->assertSee(__('المدير: :name', ['name' => $emps[1]->name]));
    }

    public function test_place_must_belong_to_the_branch_and_employees_to_the_establishment(): void
    {
        $other = Location::where('branch_id', '!=', $this->branch->id)->firstOrFail();
        $this->actingAs($this->owner)->post(route('manage.store', 'department'), [
            'branch_id' => $this->branch->id, 'type' => 'sales', 'code' => 'X1', 'name' => 'قسم', 'location_id' => $other->id,
        ])->assertSessionHasErrors('location_id');
        $this->post(route('manage.store', 'department'), [
            'branch_id' => $this->branch->id, 'type' => 'unknown', 'code' => 'X2', 'name' => 'قسم', 'members' => [999999],
        ])->assertSessionHasErrors(['type', 'members.0']);
    }

    public function test_primary_department_from_hr_becomes_a_membership(): void
    {
        $deptId = Department::where('branch_id', $this->branch->id)->value('id');
        $this->actingAs($this->owner);
        $e = $this->employee('ريم', $deptId);
        $e->joinPrimaryDepartment();
        $e->joinPrimaryDepartment(); // مرة واحدة فقط
        $this->assertSame(1, $e->departments()->whereKey($deptId)->count());
    }
}
