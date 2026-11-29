<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** روابط التفاصيل بمعرّف عشوائي لا يُخمَّن بدل الرقم المتسلسل (طلب حسن) */
class PublicIdTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_detail_links_use_the_random_id_and_reject_sequential_numbers(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $main = Branch::where('code', 'MAIN')->firstOrFail();
        $emp = Employee::create([
            'establishment_id' => $owner->establishment_id, 'branch_id' => $main->id, 'code' => 'EMP-P1', 'name' => 'سالم الروابط',
            'hire_date' => '2024-01-01', 'basic_salary' => 4000, 'annual_leave_days' => 21,
        ]);
        Employee::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $main->id, 'code' => 'EMP-P2', 'name' => 'موظف ثانٍ', 'hire_date' => '2024-01-01', 'basic_salary' => 3000, 'annual_leave_days' => 21]);
        $party = Party::where('establishment_id', $owner->establishment_id)->firstOrFail();

        $this->assertMatchesRegularExpression('/^[a-z0-9]{20}$/', $emp->public_id);
        $this->assertNotSame($emp->public_id, Employee::where('id', '!=', $emp->id)->value('public_id'));
        $this->assertSame(url('/hr/employees/'.$emp->public_id), route('hr.employees.show', $emp));

        $this->actingAs($owner);
        $this->get('/hr/employees/'.$emp->public_id)->assertOk()->assertSee($emp->name);
        $this->get('/hr/employees/'.$emp->id)->assertNotFound();
        $this->get('/parties/'.$party->public_id)->assertOk();
        $this->get('/parties/'.$party->id)->assertNotFound();

        // القائمة تربط بالمعرّف العام لا بالرقم
        $this->get(route('hr.index'))->assertOk()->assertSee('/hr/employees/'.$emp->public_id, false)
            ->assertDontSee('/hr/employees/'.$emp->id.'"', false);
    }

    public function test_new_and_copied_records_get_their_own_id(): void
    {
        $product = Product::firstOrFail();
        $copy = $product->replicate(['sku']);
        $copy->sku = 'COPY-1';
        $copy->save();

        $this->assertNotNull($copy->public_id);
        $this->assertNotSame($product->public_id, $copy->public_id);
        $this->assertSame(0, Invoice::whereNull('public_id')->count());
    }

    public function test_app_api_paths_take_the_key_and_reject_numbers(): void
    {
        $token = $this->postJson('/api/v1/auth/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123', 'device_name' => 'test'])->json('token');
        $auth = ['Authorization' => 'Bearer '.$token];
        $party = Party::where('is_customer', true)->firstOrFail();

        $list = $this->getJson('/api/v1/customers?q='.urlencode($party->name), $auth)->assertOk()->json('data');
        $this->assertSame($party->public_id, collect($list)->firstWhere('id', $party->id)['key']);
        $this->getJson('/api/v1/customers/'.$party->public_id.'/account', $auth)->assertOk()->assertJsonPath('data.key', $party->public_id);
        $this->getJson('/api/v1/customers/'.$party->id.'/account', $auth)->assertNotFound();
    }
}
