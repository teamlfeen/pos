<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Platform\AdminNav;
use App\Platform\StoreScope;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TAS-3877: نطاق المتاجر في لوحة المنصة (الإنتاج أو التجربة أو الكل) بجوار «المتاجر»، ويُطبّق على القوائم والأرقام */
class AdminStoreScopeTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $admin;

    private Establishment $real;

    private Establishment $demo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $this->real = Establishment::create(['name' => 'متجر حقيقي للفحص']);
        $this->demo = Establishment::create(['name' => 'متجر معاينة للفحص']);
        $this->demo->forceFill(['is_demo' => true])->save();
    }

    private function asAdmin(?string $scope = null)
    {
        $this->actingAs($this->admin, 'platform');

        return $scope ? $this->withCookie(StoreScope::COOKIE, $scope) : $this;
    }

    public function test_production_is_the_default_and_hides_demo_stores(): void
    {
        $this->asAdmin()->get(route('admin.stores.index'))->assertOk()
            ->assertSee('متجر حقيقي للفحص')->assertDontSee('متجر معاينة للفحص')
            ->assertSee('data-store-scope="live"', false)
            ->assertSee('data-scope-option="demo"', false)
            ->assertDontSee('data-scope-banner', false);
    }

    public function test_demo_scope_lists_only_demo_stores_and_warns(): void
    {
        $this->asAdmin('demo')->get(route('admin.stores.index'))->assertOk()
            ->assertSee('متجر معاينة للفحص')->assertDontSee('متجر حقيقي للفحص')
            ->assertSee('data-store-scope="demo"', false)
            ->assertSee('data-scope-banner', false)
            ->assertSee('data-nav-scope', false);
    }

    public function test_all_scope_lists_both(): void
    {
        $this->asAdmin('all')->get(route('admin.stores.index'))->assertOk()
            ->assertSee('متجر معاينة للفحص')->assertSee('متجر حقيقي للفحص');
    }

    public function test_an_unknown_cookie_value_falls_back_to_production(): void
    {
        $this->asAdmin('everything')->get(route('admin.stores.index'))->assertOk()
            ->assertSee('متجر حقيقي للفحص')->assertDontSee('متجر معاينة للفحص');
    }

    public function test_choosing_a_scope_is_saved_on_the_device_and_returns_to_the_page(): void
    {
        $this->asAdmin()->from(route('admin.stores.index'))->post(route('admin.store-scope'), ['scope' => 'demo'])
            ->assertRedirect(route('admin.stores.index'))
            ->assertCookie(StoreScope::COOKIE, 'demo');
    }

    public function test_an_invalid_scope_is_rejected(): void
    {
        $this->asAdmin()->from(route('admin.stores.index'))->post(route('admin.store-scope'), ['scope' => 'prod'])
            ->assertSessionHasErrors('scope')->assertCookieMissing(StoreScope::COOKIE);
    }

    public function test_the_scope_needs_a_platform_login(): void
    {
        $this->post(route('admin.store-scope'), ['scope' => 'demo'])->assertRedirect(route('admin.login'));
    }

    public function test_dropdown_counts_each_scope(): void
    {
        $demo = Establishment::where('is_demo', true)->count();
        $all = Establishment::count();
        $this->asAdmin();
        $this->get(route('admin.stores.index'));
        $this->assertSame(['live' => $all - $demo, 'demo' => $demo, 'all' => $all], StoreScope::counts());
    }

    public function test_dashboard_numbers_follow_the_scope(): void
    {
        $demoTotal = Establishment::where('is_demo', true)->count();
        $this->asAdmin('demo')->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('total', $demoTotal)
            ->assertSee('data-store-scope="demo"', false)
            ->assertSee('data-admin-states', false);
        $this->asAdmin('live')->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('total', Establishment::where('is_demo', false)->count());
    }

    public function test_action_counts_follow_the_scope(): void
    {
        $this->demo->forceFill(['legal_status' => 'pending'])->save();
        $live = Establishment::where('is_demo', false)->where('legal_status', 'pending')->count();
        $legal = function (string $scope) {
            request()->cookies->set(StoreScope::COOKIE, $scope);
            request()->attributes->remove('admin_nav_counts');

            return AdminNav::counts()['detail']['legal'];
        };
        $this->assertSame($live, $legal('live'));
        $this->assertSame(1, $legal('demo'));
        $this->assertSame($live + 1, $legal('all'));
    }

    public function test_state_tabs_filter_and_count_within_the_scope(): void
    {
        $this->asAdmin('all')->get(route('admin.stores.index', ['state' => 'none']))->assertOk()
            ->assertSee('data-state-tab="none"', false)
            ->assertSee('متجر معاينة للفحص')->assertSee('متجر حقيقي للفحص')
            ->assertViewHas('stateCounts', fn ($c) => $c['none'] >= 2);
    }

    public function test_new_store_dialog_preselects_demo_in_demo_scope(): void
    {
        $this->asAdmin('demo')->get(route('admin.stores.index'))
            ->assertSee('data-demo-toggle checked', false);
        $this->asAdmin('live')->get(route('admin.stores.index'))
            ->assertDontSee('data-demo-toggle checked', false);
    }
}
