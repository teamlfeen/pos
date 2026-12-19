<?php

namespace Tests\Feature;

use App\Models\DataRequest;
use App\Models\PlatformAdmin;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Platform\AdminNav;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** تصميم لوحة المنصة (TAS-2948): القائمة الجانبية بمجموعاتها وعداداتها، وهوية لفين، والنظرة العامة، والإنجليزية */
class PlatformAdminDesignTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
    }

    public function test_every_page_has_the_grouped_sidebar_with_lfeen_branding(): void
    {
        $this->actingAs($this->admin, 'platform');
        // كل مساحة بمجموعاتها فقط (TAS-3421)
        $order = ['control' => ['المتاجر والاشتراكات', 'الدعم', 'المدفوعات'], 'settings' => ['التكاملات', 'المنصة']];
        foreach ($order as $space => $titles) {
            foreach (collect(AdminNav::groups($space))->flatten(1) as [$route, $label]) {
                $this->get(route($route))->assertOk()
                    ->assertSee('data-admin-side', false)->assertSee('data-admin-search', false)
                    ->assertSee('aria-label="لفين"', false)->assertDontSee('روي دي جي')
                    ->assertSee('data-admin-space-nav="'.$space.'"', false)->assertSeeInOrder($titles)
                    ->assertSee('aria-current="page"', false)->assertSee($label);
            }
        }
    }

    public function test_the_active_link_is_the_most_specific_route(): void
    {
        $this->assertSame('admin.store-payments.index', AdminNav::active('admin.store-payments.show'));
        $this->assertSame('admin.stores.index', AdminNav::active('admin.stores.show'));
        $this->assertSame('admin.shipping.edit', AdminNav::active('admin.shipping.edit'));
        $this->assertNull(AdminNav::active('dashboard'));
    }

    public function test_waiting_items_show_a_count_on_their_page_and_in_needs_action(): void
    {
        $page = fn () => $this->actingAs($this->admin, 'platform')->get(route('admin.dashboard'))->assertOk();
        $before = DataRequest::where('status', 'new')->count();

        DataRequest::create(['type' => 'delete', 'name' => 'عميل تجربة', 'email' => 'c@example.com']);
        DataRequest::create(['type' => 'export', 'name' => 'عميل آخر', 'email' => 'd@example.com']);

        $page()->assertSee('aria-label="بانتظار الإجراء: '.($before + 2).'"', false)
            ->assertSee('طلبات بيانات جديدة')
            ->assertSee('عميل تجربة'); // آخر النشاط
    }

    public function test_overview_shows_kpis_revenue_months_and_recent_activity(): void
    {
        $est = User::where('email', 'admin@sabeel.test')->firstOrFail()->establishment;
        SubscriptionPayment::create(['establishment_id' => $est->id, 'plan_id' => $est->subscription->plan_id, 'cycle' => 'monthly', 'amount' => 321.5, 'period_from' => now(), 'period_to' => now()->addMonth()]);

        $this->actingAs($this->admin, 'platform')->get(route('admin.dashboard'))->assertOk()
            ->assertSee('data-admin-kpis', false)->assertSee('المتاجر النشطة')->assertSee('اشتراكات منتظرة')->assertSee('الإيراد الشهري المتكرر')
            ->assertSee('data-admin-revenue', false)->assertSee('data-admin-activity', false)
            ->assertSee('دفعة اشتراك')->assertSee('321.50');
    }

    public function test_login_and_panel_switch_to_english(): void
    {
        $this->get(route('admin.login'))->assertOk()->assertSee('دخول مشرفي المنصة')->assertSee('aria-label="لفين"', false);

        $this->post(route('locale'), ['locale' => 'en'])->assertRedirect();
        $this->get(route('admin.login'))->assertOk()->assertSee('dir="ltr"', false)->assertSee('Platform admin sign-in');

        $this->actingAs($this->admin, 'platform')->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Stores &amp; subscriptions', false)->assertSee('Settings')->assertSee('Active stores')
            ->assertSee('Lfeen platform admin')->assertDontSee('المتاجر النشطة');
    }

    public function test_plans_show_in_the_page_language_without_the_internal_code(): void
    {
        // TAS-3102 (TAS-2948): الباقة بالإنجليزية من name_en وtagline_en، والرمز الداخلي لا يظهر
        $plan = \App\Models\Plan::query()->firstOrFail();
        $plan->update(['name' => 'الباقة الكاملة', 'name_en' => 'All-in-one', 'tagline' => 'كل شيء', 'tagline_en' => 'Everything', 'code' => 'internal-code']);
        $this->actingAs($this->admin, 'platform')->get(route('admin.plans.index'))->assertOk()->assertSee('الباقة الكاملة')->assertDontSee('dir="ltr">internal-code<', false); // يبقى في بيانات نافذة التعديل فقط
        $this->post(route('locale'), ['locale' => 'en']);
        $this->get(route('admin.plans.index'))->assertOk()->assertSee('>All-in-one<', false)->assertSee('Everything')->assertDontSee('>الباقة الكاملة<', false);
    }
}
