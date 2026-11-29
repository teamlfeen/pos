<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupplierAccountApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_storekeeper_sees_supplier_balances_and_account_without_customer_actions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $store = User::where('email', 'store@sabeel.test')->firstOrFail();
        $supplier = Party::where('establishment_id', $store->establishment_id)->where('is_supplier', true)->where('balance', '<', 0)->firstOrFail();
        Sanctum::actingAs($store);

        $list = $this->getJson('/api/v1/suppliers')->assertOk()->json('data');
        $this->assertSame($supplier->id, collect($list)->firstWhere('id', $supplier->id)['id']);
        $this->assertLessThan(0, $list[0]['balance']); // المستحق علينا أول

        $acc = $this->getJson('/api/v1/suppliers/'.$supplier->public_id.'/account')->assertOk()
            ->assertJsonPath('data.side', 'suppliers')->assertJsonPath('data.collect', null)->assertJsonPath('data.statement_url', null)->assertJsonPath('data.reminder_url', null);
        $this->assertGreaterThan(0, collect($acc->json('data.buckets'))->sum('amount')); // أعمار المستحق للمورد
        $this->assertNotEmpty($acc->json('data.movements'));
        // الرصيد الختامي في الكشف = رصيد المورد (المردود يقلّل المستحق)
        $this->assertEqualsWithDelta((float) $supplier->balance, $acc->json('data.movements.0.balance'), 0.01);
        $this->postJson('/api/v1/customers/'.$supplier->public_id.'/statement-link')->assertStatus($supplier->is_customer ? 200 : 403);

        // الموظف بدون صلاحية مشتريات ما يشوف الموردين
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('email', 'driver@sabeel.test')->firstOrFail());
        $this->getJson('/api/v1/suppliers')->assertForbidden();
        $this->getJson('/api/v1/suppliers/'.$supplier->public_id.'/account')->assertForbidden();
    }
}
