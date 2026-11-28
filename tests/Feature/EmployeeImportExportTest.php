<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\DataImport;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Services\EmployeeImport;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** تصدير الموظفين واستيرادهم (بنفس الأعمدة)، وربط الموظف بحساب دخول من ملفه */
class EmployeeImportExportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->branch = Branch::where('code', 'MAIN')->first();
    }

    private function csv(array $rows): UploadedFile
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF");
        foreach ($rows as $r) {
            fputcsv($h, $r);
        }
        rewind($h);

        return UploadedFile::fake()->createWithContent('employees.csv', stream_get_contents($h));
    }

    private function import(UploadedFile $file, string $mode = 'create'): DataImport
    {
        $this->actingAs($this->owner)->post(route('imports.store'), ['type' => 'employees', 'file' => $file])->assertRedirect();
        $import = DataImport::latest('id')->firstOrFail();
        $this->assertSame('employees', $import->type);
        if ($mode !== 'create') {
            $this->put(route('imports.update', $import), ['mode' => $mode, 'mapping' => $import->mapping()])->assertRedirect();
        }
        $this->get(route('imports.show', $import))->assertOk();
        $this->post(route('imports.run', $import))->assertRedirect();

        return $import->fresh();
    }

    public function test_import_creates_employees_with_defaults_and_new_department(): void
    {
        $import = $this->import($this->csv([
            ['اسم الموظف', 'رقم الهوية', 'الجوال', 'القسم', 'الراتب', 'بدل السكن', 'الجنسية', 'تاريخ التعيين'],
            ['فهد العتيبي', '1023456789', '551112233', 'المستودع', '4,500', '1125', 'سعودي', '2025-02-01'],
            ['Ramesh Kumar', '2334455667', '', '', '2200', '', 'هندي', ''],
            ['بدون هوية صحيحة', '12345', '', '', '3000', '', 'سعودي', ''],
        ]));

        $this->assertSame(2, $import->created_count);
        $fahd = Employee::where('id_number', '1023456789')->firstOrFail();
        $this->assertSame(['0551112233', 'SA', 'national_id', 'male', 'full_time', 'active', '2025-02-01', $this->branch->id], [$fahd->phone, $fahd->nationality, $fahd->id_type, $fahd->gender, $fahd->employment_type, $fahd->status, $fahd->hire_date->toDateString(), $fahd->branch_id]);
        $this->assertEquals([4500, 1125], [(float) $fahd->basic_salary, (float) $fahd->housing_allowance]);
        $this->assertSame('المستودع', Department::find($fahd->department_id)->name);
        $this->assertMatchesRegularExpression('/^EMP-\d{4}$/', $fahd->code);

        $ramesh = Employee::where('id_number', '2334455667')->firstOrFail();
        $this->assertSame(['IN', 'iqama'], [$ramesh->nationality, $ramesh->id_type]);
        $this->assertSame(now(config('app.display_timezone'))->toDateString(), $ramesh->hire_date->toDateString());

        $error = collect($import->results)->firstWhere('action', 'error');
        $this->assertStringContainsString('10 أرقام', implode(' ', $error['messages']));
    }

    public function test_exported_file_reimports_to_update_existing_employees(): void
    {
        $this->import($this->csv([['الاسم', 'رقم الهوية', 'الراتب الأساسي'], ['نورة القحطاني', '1099988877', '6000']]));
        $nora = Employee::where('id_number', '1099988877')->firstOrFail();

        $csv = $this->get(route('hr.index', ['export' => 'csv']))->assertOk();
        $content = $csv->streamedContent() ?: $csv->getContent();
        $this->assertStringContainsString('الرقم الوظيفي', $content);
        $this->assertStringContainsString('نورة القحطاني', $content);
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $this->get(route('hr.index', ['export' => 'xlsx']))->headers->get('Content-Type'));

        // نعدّل الراتب في صف التصدير ونعيده بوضع التحديث
        $row = EmployeeImport::row($nora->fresh());
        $row[array_search('basic_salary', array_keys(EmployeeImport::FIELDS), true)] = '7200';
        $import = $this->import($this->csv([array_column(EmployeeImport::FIELDS, 0), $row]), 'upsert');

        $this->assertSame([0, 1], [$import->created_count, $import->updated_count]);
        $this->assertEquals(7200, (float) $nora->fresh()->basic_salary);
        $this->assertSame(1, Employee::where('id_number', '1099988877')->count());
    }

    public function test_employee_gets_a_new_login_account_linked_both_ways(): void
    {
        $role = Role::where('establishment_id', $this->owner->establishment_id)->firstOrFail();
        $dept = Department::create(['branch_id' => $this->branch->id, 'code' => 'T1', 'name' => 'المبيعات']);
        $this->actingAs($this->owner)->post(route('hr.employees.store'), [
            'name' => 'ريم الشهري', 'gender' => 'female', 'nationality' => 'SA', 'branch_id' => $this->branch->id, 'department_id' => $dept->id,
            'employment_type' => 'full_time', 'status' => 'active', 'hire_date' => '2026-11-01', 'id_type' => 'national_id', 'phone' => '0554443322',
            'basic_salary' => 5000, 'annual_leave_days' => 21, 'shift_start' => '09:00', 'shift_end' => '17:00',
            'user_id' => 'new', 'account_email' => 'reem@example.test', 'account_password' => 'Reem12345', 'account_role_id' => $role->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $e = Employee::where('name', 'ريم الشهري')->firstOrFail();
        $this->assertSame($dept->id, $e->department_id);
        $user = User::where('email', 'reem@example.test')->firstOrFail();
        $this->assertSame([$user->id, 'ريم الشهري', '0554443322', $role->id], [$e->user_id, $user->name, $user->phone, $user->role_id]);
        $this->assertSame([$this->branch->id], $user->branches()->pluck('branches.id')->all());

        $this->get(route('users.index'))->assertOk()->assertSee($e->code.' · ريم الشهري');
        $this->get(route('hr.employees.show', $e))->assertOk()->assertSee('reem@example.test');

        // بريد مستخدم موجود مرفوض
        $this->post(route('hr.employees.store'), ['name' => 'آخر', 'user_id' => 'new', 'account_email' => 'reem@example.test', 'account_password' => 'Reem12345', 'account_role_id' => $role->id])
            ->assertSessionHasErrors('account_email');
    }
}
