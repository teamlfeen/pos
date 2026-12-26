<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Support\ActivityCatalog;
use App\Support\AddonFit;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ربط الإضافات بنوع النشاط (TAS-2951) */
class AddonFitTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
    }

    /** المنشأة بنشاط واحد فعّال وإضافات محددة */
    private function setKind(string $kind, ?array $addons = ['promotions']): void
    {
        $est = $this->owner->establishment;
        Activity::where('establishment_id', $est->id)->update(['is_active' => false]);
        Activity::create(['establishment_id' => $est->id, 'mode' => ActivityCatalog::modeOf($kind), 'kind' => $kind, 'name' => $kind, 'is_active' => true]);
        $est->update(['addons' => $addons, 'business_kind' => $kind]);
    }

    public function test_map_uses_only_known_sectors_kinds_and_addons(): void
    {
        $kinds = ActivityCatalog::kinds();
        foreach (AddonFit::MAP as $key => $rule) {
            $this->assertArrayHasKey($key, Addons::ALL);
            foreach ($rule['kinds'] ?? [] as $k) {
                $this->assertArrayHasKey($k, $kinds, "$key: $k");
            }
            foreach ($rule['sectors'] ?? [] as $s) {
                $this->assertArrayHasKey($s, ActivityCatalog::SECTORS, "$key: $s");
            }
        }
        $this->assertSame([], array_diff(array_keys(Addons::ALL), array_keys(AddonFit::MAP)), 'كل إضافة لها قاعدة');
    }

    public function test_clothing_store_sees_only_its_addons_and_never_unrelated_ones(): void
    {
        $this->setKind('clothing');
        $split = AddonFit::split($this->owner->establishment->fresh());
        $this->assertContains('tourist', $split['fit']);
        $this->assertContains('promotions', $split['fit']);
        $this->assertContains('restaurant', $split['other']);
        $this->assertContains('warranty', $split['other']);
        $this->assertContains('vehicles', $split['other']);

        // ما لا يخص النشاط لا يظهر أبدًا، ولا تحت «إضافات أخرى» (طلب حسن 05/12)
        $html = $this->actingAs($this->owner->fresh())->get(route('addons.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-addon-key="tourist"', $html);
        $this->assertStringNotContainsString('data-addon-key="restaurant"', $html);
        $this->assertStringNotContainsString('data-addon-key="vehicles"', $html);
        $this->assertStringNotContainsString('data-addons-other', $html);
        $this->assertStringContainsString('data-addons-hidden="'.count($split['other']).'"', $html);
    }

    public function test_unrelated_addon_cannot_be_enabled_trialled_or_bought_but_an_enabled_one_can_be_stopped(): void
    {
        $this->setKind('grocery', ['promotions', 'restaurant']);
        $this->actingAs($this->owner->fresh());
        // تأجير المعدات لبقالة: لا يُفعَّل
        $this->assertFalse(AddonFit::allowed($this->owner->establishment->fresh(), 'rental'));
        $this->put(route('addons.update', 'rental'), ['on' => 1])->assertSessionHas('error');
        $this->assertNotContains('rental', $this->owner->establishment->fresh()->addons);
        // المفعّل من قبل يظهر ويمكن إيقافه
        $html = $this->get(route('addons.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-addon-key="restaurant"', $html);
        $this->put(route('addons.update', 'restaurant'), ['on' => 0])->assertSessionHas('status');
        $this->assertNotContains('restaurant', $this->owner->establishment->fresh()->addons);
        // وبعد إيقافه لا يُعاد تفعيله لنشاط لا يخصه
        $this->put(route('addons.update', 'restaurant'), ['on' => 1])->assertSessionHas('error');
    }

    public function test_enabled_addon_always_shows_with_the_suitable_ones_and_activity_change_updates_the_split(): void
    {
        $this->setKind('clothing', ['promotions', 'restaurant']);
        $this->assertContains('restaurant', AddonFit::split($this->owner->establishment->fresh())['fit']);

        $this->setKind('restaurant', ['restaurant', 'promotions']);
        $split = AddonFit::split($this->owner->establishment->fresh());
        $this->assertContains('production', $split['fit']);
        $this->assertContains('tourist', $split['other']);
    }

    public function test_no_known_activity_hides_nothing_and_legacy_null_addons_has_no_suggestions(): void
    {
        $est = $this->owner->establishment;
        Activity::where('establishment_id', $est->id)->update(['is_active' => false]);
        $est->update(['business_kind' => null, 'addons' => ['promotions']]);
        $this->assertSame([], AddonFit::split($est->fresh())['other']);

        $this->setKind('butcher', null);
        $this->assertSame([], AddonFit::suggestions($this->owner->establishment->fresh()));
    }

    public function test_onboarding_suggests_activity_addons_and_signup_starters_follow_the_activity(): void
    {
        $this->setKind('butcher');
        $s = AddonFit::suggestions($this->owner->establishment->fresh());
        $this->assertContains('scale', $s);
        $this->assertContains('batches', $s);
        $this->assertNotContains('promotions', $s, 'ما يناسب الكل ليس اقتراحًا خاصًا بالنشاط');
        $this->actingAs($this->owner->fresh())->get(route('onboarding', 'activity'))->assertOk()->assertSee('data-addon-suggest="scale"', false);

        $this->assertSame(['scale'], AddonFit::starters('butcher'));
        $this->assertEqualsCanonicalizing(['serials', 'warranty'], AddonFit::starters('mobiles'));
        $this->assertSame([], AddonFit::starters('clothing'));
    }

    public function test_retail_menu_fits_only_retail_activities_not_a_restaurant_mode_sweets_shop(): void
    {
        // طلب حسن 06/12: محل حلويات بوضع المطعم له منيو المطعم، فلا يُقترح له «المنيو الإلكتروني للتجزئة»
        $this->setKind('sweets');
        $est = $this->owner->establishment->fresh();
        Activity::where(['establishment_id' => $est->id, 'is_active' => true])->update(['mode' => 'retail']);
        $this->assertTrue(AddonFit::allowed($est, 'digital_menu'));
        Activity::where(['establishment_id' => $est->id, 'is_active' => true])->update(['mode' => 'restaurant']);
        $est = $est->fresh(); // الأنشطة تُقرأ مرة لكل نسخة منشأة في الطلب (Activity::active)، والتحديث الجماعي بلا أحداث
        $this->assertFalse(AddonFit::allowed($est, 'digital_menu'));
        $this->assertContains('digital_menu', AddonFit::split($est)['other']);
        $this->assertNotContains('digital_menu', AddonFit::suggestions($est));
        $this->assertTrue(AddonFit::allowed($est, 'online_store'));
    }

    public function test_platform_edits_the_map_for_an_addon(): void
    {
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.addons.index'))->assertOk()->assertSee('data-fit="warranty"', false);

        $this->actingAs($admin, 'platform')->put(route('admin.addons.fit', 'warranty'), ['sectors' => ['fashion', 'nope'], 'kinds' => ['tailoring']])->assertSessionHasNoErrors();
        $this->assertSame(['all' => false, 'sectors' => ['fashion'], 'kinds' => ['tailoring'], 'start' => ['electronics', 'mobiles', 'computers', 'appliances', 'home_maintenance']], AddonFit::rule('warranty'));
        $this->assertTrue(AddonFit::fits('warranty', ['clothing']));
        $this->assertFalse(AddonFit::fits('warranty', ['mobiles']));

        $this->actingAs($admin, 'platform')->put(route('admin.addons.fit', 'warranty'), ['restore' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(AddonFit::fits('warranty', ['mobiles']));
        $this->actingAs($admin, 'platform')->put(route('admin.addons.fit', 'unknown'), ['all' => 1])->assertNotFound();
    }
}
