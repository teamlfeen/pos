<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الصلاحيات الفرعية داخل الأقسام: تعمل مع القسم فقط، وتُخفي ما لا يُسمح به من القائمة والصفحات */
class SubPermissionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function userWith(array $permissions): User
    {
        $role = Role::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'دور '.uniqid(), 'permissions' => $permissions]);
        $u = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'مستخدم', 'email' => uniqid().'@t.local', 'role' => 'staff', 'role_id' => $role->id, 'password' => 'x']);
        $u->branches()->attach(Branch::where('establishment_id', $this->owner->establishment_id)->pluck('id'));

        return $u;
    }

    public function test_child_needs_parent_and_defaults_expand(): void
    {
        $this->assertFalse($this->userWith(['hr-payroll'])->can('hr-payroll'));
        $this->assertTrue($this->userWith(['hr', 'hr-payroll'])->can('hr-payroll'));
        $this->assertTrue($this->owner->can('advance-special'));
        $manager = Role::where('establishment_id', $this->owner->establishment_id)->where('name', 'مدير فرع')->first();
        $this->assertContains('hr-payroll', $manager->permissions);
        $this->assertContains('advance-special', $manager->permissions);
        $this->assertNotContains('advance-special', Role::expand(['hr']));
        $this->assertContains('stock-cost', Role::expand(['stock']));
    }

    public function test_hr_sections_follow_sub_permissions(): void
    {
        $u = $this->userWith(['hr', 'hr-attendance']);
        $this->actingAs($u)->get(route('hr.index'))->assertOk()->assertDontSee('+ موظف')->assertDontSee('الرواتب الشهرية')
            ->assertSee(route('hr.attendance'))->assertDontSee(route('hr.payroll'));
        $this->actingAs($u)->get(route('hr.attendance'))->assertOk();
        $this->actingAs($u)->get(route('hr.payroll'))->assertForbidden();
        $this->actingAs($u)->get(route('hr.advances'))->assertForbidden();
        $this->actingAs($u)->get(route('hr.eos'))->assertForbidden();
        $this->actingAs($u)->post(route('hr.employees.store'), ['name' => 'x'])->assertForbidden();
    }

    public function test_reports_and_cost_follow_sub_permissions(): void
    {
        $u = $this->userWith(['reports', 'reports-sales', 'stock']);
        $this->actingAs($u)->get(route('reports.index'))->assertOk()->assertSee(route('reports.show', 'discount-approvals'))->assertDontSee(route('reports.show', 'stock-valuation'));
        $this->actingAs($u)->get(route('reports.show', 'stock-valuation'))->assertForbidden();

        $noCost = $this->userWith(['stock']);
        $noCost->roleModel->update(['permissions' => ['stock', 'stock-count']]);
        $this->actingAs($noCost->fresh())->get(route('products'))->assertOk()->assertDontSee('قيمة المخزون (بالتكلفة)');
        $this->actingAs($this->owner)->get(route('products'))->assertSee('قيمة المخزون (بالتكلفة)');
        $this->actingAs($this->owner)->get(route('roles.index'))->assertOk()->assertSee('data-children="hr"', false)->assertSee('رؤية الرواتب والبدلات');
    }
}
