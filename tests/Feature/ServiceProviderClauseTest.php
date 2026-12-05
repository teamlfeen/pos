<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** طلب حسن (03/12): بند «يحق للتاجر تزويد مزوّد الخدمة (منصة لفين، شركة حلول المسافر الذكي) ببيانات الطلبات» في الشروط والخصوصية وسياسات المتجر */
class ServiceProviderClauseTest extends TestCase
{
    use RefreshDatabase;

    public function test_terms_privacy_and_store_policies_name_the_service_provider(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->get(route('terms'))->assertOk()->assertSee('يحق للتاجر تزويد طرف ثالث هو مزوّد الخدمة')->assertSee('شركة حلول المسافر الذكي');
        $this->get(route('privacy'))->assertOk()->assertSee('عملاء المتاجر: يحق للتاجر تزويد مزوّد الخدمة')->assertSee('شركة حلول المسافر الذكي');
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $store = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'clause-shop', 'name' => 'متجر البند', 'is_active' => true, 'pickup' => true]);
        $this->get(route('store.policies', $store->slug))->assertOk()->assertSee('data-store-policy="data"', false)
            ->assertSee('يحق للمتجر تزويد طرف ثالث هو مزوّد الخدمة')->assertSee('شركة حلول المسافر الذكي');
    }
}
