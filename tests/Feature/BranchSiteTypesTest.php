<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\Location;
use App\Models\User;
use App\Support\ActivityCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** طلب حسن (02/12): أنواع الفروع والمواقع حسب النشاط — لا «مركز صيانة» لبقالة، والمحل والمستودع لكل نشاط */
class BranchSiteTypesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Activity $grocery;

    private Activity $repair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $est = $this->owner->establishment_id;
        $this->grocery = Activity::create(['establishment_id' => $est, 'name' => 'بقالة الحي', 'mode' => 'retail', 'kind' => 'grocery', 'is_active' => true]);
        $this->repair = Activity::create(['establishment_id' => $est, 'name' => 'صيانة الجوالات', 'mode' => 'retail', 'kind' => 'device_repair', 'is_active' => true]);
    }

    private function branch(Activity $a, string $type, string $code)
    {
        return $this->actingAs($this->owner)->post(route('manage.store', 'branch'), ['activity_id' => $a->id, 'code' => $code, 'name' => 'فرع '.$code, 'site_type' => $type, 'is_active' => 1]);
    }

    public function test_catalog_rules(): void
    {
        $this->assertSame(['store', 'warehouse', 'office', 'factory', 'cloud'], ActivityCatalog::siteTypes(Branch::SITE_TYPES, ['grocery']));
        $this->assertContains('service_center', ActivityCatalog::siteTypes(Branch::SITE_TYPES, ['device_repair']));
        $this->assertContains('showroom', ActivityCatalog::siteTypes(Branch::SITE_TYPES, ['car_dealer']));
        $this->assertNotContains('factory', ActivityCatalog::siteTypes(Branch::SITE_TYPES, ['car_dealer']));
        $this->assertSame(array_keys(Branch::SITE_TYPES), ActivityCatalog::siteTypes(Branch::SITE_TYPES, [])); // بلا نشاط معروف: كل الأنواع
        $this->assertTrue(ActivityCatalog::allowsSite('service_center', ['grocery', 'mobiles'])); // يكفي نشاط واحد يناسبه
    }

    public function test_branch_type_must_fit_its_activity_but_an_old_type_is_kept(): void
    {
        $this->branch($this->grocery, 'service_center', 'G1')->assertSessionHasErrors('site_type');
        $this->branch($this->grocery, 'showroom', 'G2')->assertSessionHasErrors('site_type');
        $this->branch($this->grocery, 'factory', 'G3')->assertSessionHasNoErrors();
        $this->branch($this->repair, 'service_center', 'R1')->assertSessionHasNoErrors();

        // الورشة وأوامر الشغل مختارة صراحة: مركز الصيانة لأي نشاط
        $this->owner->establishment->update(['addons' => ['workshop']]);
        $this->branch($this->grocery, 'service_center', 'G4')->assertSessionHasNoErrors();
        $this->owner->establishment->update(['addons' => null]);

        // فرع قديم نوعه لا يناسب نشاطه: يُحفظ بلا تغيير، ولا يُسمح بالانتقال إلى نوع آخر غير مناسب
        $old = Branch::create(['establishment_id' => $this->owner->establishment_id, 'activity_id' => $this->grocery->id, 'code' => 'OLD', 'name' => 'قديم', 'site_type' => 'service_center', 'is_active' => true]);
        $this->put(route('manage.update', ['branch', $old->id]), ['activity_id' => $this->grocery->id, 'code' => 'OLD', 'name' => 'قديم بعد التعديل', 'site_type' => 'service_center', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->put(route('manage.update', ['branch', $old->id]), ['activity_id' => $this->grocery->id, 'code' => 'OLD', 'name' => 'قديم', 'site_type' => 'showroom', 'is_active' => 1])->assertSessionHasErrors('site_type');
    }

    public function test_service_center_location_only_for_fitting_branches(): void
    {
        $g = Branch::create(['establishment_id' => $this->owner->establishment_id, 'activity_id' => $this->grocery->id, 'code' => 'GG', 'name' => 'بقالة', 'site_type' => 'store', 'is_active' => true]);
        $r = Branch::create(['establishment_id' => $this->owner->establishment_id, 'activity_id' => $this->repair->id, 'code' => 'RR', 'name' => 'صيانة', 'site_type' => 'store', 'is_active' => true]);
        $loc = fn (Branch $b, string $type, string $code) => $this->actingAs($this->owner)->post(route('manage.store', 'location'), ['branch_id' => $b->id, 'type' => $type, 'service_kind' => 'device', 'code' => $code, 'name' => 'موقع '.$code, 'is_sellable' => 1, 'is_active' => 1]);

        $loc($g, 'service_center', 'S1')->assertSessionHasErrors('type');
        $loc($g, 'showroom', 'S2')->assertSessionHasNoErrors(); // المعرض هنا صالة البيع
        $loc($g, 'warehouse', 'S3')->assertSessionHasNoErrors();
        $loc($r, 'service_center', 'S4')->assertSessionHasNoErrors();
        $this->assertSame(1, Location::where('type', 'service_center')->where('branch_id', $r->id)->count());

        // النافذة تعرف الأنواع المناسبة لكل نشاط ولكل فرع
        $html = $this->get(route('branches.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-sites="store,warehouse,office,factory,cloud">بقالة الحي<', $html);
        $this->assertStringContainsString('&quot;'.$g->id.'&quot;:[&quot;showroom&quot;,&quot;warehouse&quot;]', $html);
    }
}
