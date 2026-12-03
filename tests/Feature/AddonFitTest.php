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
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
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

    public function test_clothing_store_sees_its_addons_first_and_restaurant_under_others(): void
    {
        $this->setKind('clothing');
        $split = AddonFit::split($this->owner->establishment->fresh());
        $this->assertContains('tourist', $split['fit']);
        $this->assertContains('promotions', $split['fit']);
        $this->assertContains('restaurant', $split['other']);
        $this->assertContains('warranty', $split['other']);
        $this->assertContains('vehicles', $split['other']);

        $html = $this->actingAs($this->owner->fresh())->get(route('addons.index'))->assertOk()->getContent();
        $others = substr($html, strpos($html, 'data-addons-other'));
        $this->assertStringContainsString('data-addon-key="restaurant"', $others);
        $this->assertStringNotContainsString('data-addon-key="tourist"', $others);
        $this->assertStringContainsString('data-addon-key="tourist"', substr($html, 0, strpos($html, 'data-addons-other')));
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

    public function test_platform_edits_the_map_for_an_addon(): void
    {
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.addons.index'))->assertOk()->assertSee('data-fit="warranty"', false);

        $this->actingAs($admin, 'platform')->put(route('admin.addons.fit', 'warranty'), ['sectors' => ['fashion', 'nope'], 'kinds' => ['tailoring']])->assertSessionHasNoErrors();
        $this->assertSame(['all' => false, 'sectors' => ['fashion'], 'kinds' => ['tailoring'], 'start' => ['electronics', 'mobiles', 'computers', 'appliances']], AddonFit::rule('warranty'));
        $this->assertTrue(AddonFit::fits('warranty', ['clothing']));
        $this->assertFalse(AddonFit::fits('warranty', ['mobiles']));

        $this->actingAs($admin, 'platform')->put(route('admin.addons.fit', 'warranty'), ['restore' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(AddonFit::fits('warranty', ['mobiles']));
        $this->actingAs($admin, 'platform')->put(route('admin.addons.fit', 'unknown'), ['all' => 1])->assertNotFound();
    }
}
