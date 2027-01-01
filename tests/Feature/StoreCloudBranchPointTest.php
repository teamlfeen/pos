<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** صفحة «مواقع الفروع» لمتجر فرعه سحابي (TAS-3771): تظهر نقطة الاستلام بدل 404 */
class StoreCloudBranchPointTest extends TestCase
{
    use RefreshDatabase;

    public function test_cloud_branch_shows_its_pickup_points_on_the_store_branches_page(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        // كل فروع المنشأة سحابية، وفرع المتجر له نقطتا استلام إحداهما موقوفة
        Branch::where('establishment_id', $owner->establishment_id)->update(['site_type' => 'cloud']);
        $branch = Branch::findOrFail($register->branch_id);
        $branch->forceFill(['menu_ordering' => ['point' => ['on' => true], 'points' => [
            ['id' => 'p1', 'on' => true, 'name' => 'بوابة النخيل', 'address' => 'طريق الملك فهد، الرياض', 'map' => 'https://maps.google.com/?q=24.7,46.6', 'hours' => '9 صباحًا – 11 مساءً', 'lat' => 24.7, 'lng' => 46.6],
            ['id' => 'p2', 'on' => false, 'name' => 'نقطة موقوفة'],
        ]]])->save();
        $store = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $branch->id, 'location_id' => $register->location_id,
            'slug' => 'cloud-shop', 'name' => 'متجر سحابي', 'is_active' => true, 'pickup' => true]);

        $html = $this->get(route('store.branches', [$store->slug], false))->assertOk()
            ->assertSee('بوابة النخيل')->assertSee('طريق الملك فهد، الرياض')->assertSee('نقطة استلام')->assertSee('ساعات الاستلام:')->assertSee('9 صباحًا – 11 مساءً')
            ->assertSee('https://maps.google.com/?q=24.7,46.6', false)->assertDontSee('نقطة موقوفة')->getContent();
        // معرّف النقطة سالب فلا يتعارض مع معرّفات الفروع في الخريطة
        $this->assertStringContainsString('data-branch="-'.($branch->id * 100 + 1).'"', $html);

        // بلا نقاط استلام: لا شيء يُعرض، فتبقى الصفحة مخفية
        $branch->forceFill(['menu_ordering' => ['point' => ['on' => false]]])->save();
        $this->get(route('store.branches', [$store->slug], false))->assertNotFound();
    }
}
