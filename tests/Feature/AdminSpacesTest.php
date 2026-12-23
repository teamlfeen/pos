<?php

namespace Tests\Feature;

use App\Models\DataRequest;
use App\Models\PlatformAdmin;
use App\Models\PlatformRole;
use App\Platform\AdminNav;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** لوحة المنصة بمساحتين «لوحة التحكم» و«الإعدادات» (TAS-3421)، وقائمة الملف في الشريط العلوي */
class AdminSpacesTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
    }

    private function member(string $role, string $email): PlatformAdmin
    {
        $r = PlatformRole::where('name', $role)->firstOrFail();

        return PlatformAdmin::create(['name' => 'سارة '.$role, 'email' => $email, 'password' => 'Secret#12345', 'role_id' => $r->id, 'department_id' => $r->department_id]);
    }

    public function test_the_active_space_follows_the_current_page(): void
    {
        foreach (['admin.dashboard', 'admin.stores.index', 'admin.stores.show', 'admin.plans.index', 'admin.support.index', 'admin.store-payments.show', 'admin.lfeen-points.index'] as $route) {
            $this->assertSame('control', AdminNav::spaceOf($route), $route);
        }
        foreach (['admin.settings', 'admin.shipping.edit', 'admin.nafath.test', 'admin.ai-assistants.edit', 'admin.team.index', 'admin.store-settings.edit', 'admin.data-requests.index'] as $route) {
            $this->assertSame('settings', AdminNav::spaceOf($route), $route);
        }
        $this->assertNull(AdminNav::spaceOf('admin.security'));
        $this->assertNull(AdminNav::spaceOf('dashboard'));
    }

    public function test_each_space_has_its_own_sidebar_and_the_switcher_marks_the_active_one(): void
    {
        $this->actingAs($this->admin, 'platform');

        $this->get(route('admin.stores.index'))->assertOk()
            ->assertSee('data-admin-spaces', false)
            // زر واحد يعرض المساحة الأخرى فقط (TAS-3867)
            ->assertSee('data-admin-space="settings"', false)->assertDontSee('data-admin-space="control"', false)
            ->assertSee('data-admin-space-nav="control"', false)
            ->assertSee(route('admin.settings'))
            ->assertSee('تذاكر الدعم')->assertDontSee('>الرسائل النصية<', false)->assertDontSee('>الفريق والصلاحيات<', false);

        $this->get(route('admin.sms.edit'))->assertOk()
            ->assertSee('data-admin-space="control"', false)->assertDontSee('data-admin-space="settings"', false)
            ->assertSee('data-admin-space-nav="settings"', false)
            ->assertSee('>الرسائل النصية<', false)->assertSee('>الفريق والصلاحيات<', false)->assertSee('كل الإعدادات')
            ->assertDontSee('>تذاكر الدعم<', false);
    }

    public function test_settings_home_lists_every_setting_with_its_state(): void
    {
        DataRequest::create(['type' => 'delete', 'name' => 'عميل تجربة', 'email' => 'c@example.com']);
        $new = DataRequest::where('status', 'new')->count();

        $this->actingAs($this->admin, 'platform')->get(route('admin.settings'))->assertOk()
            ->assertSee('data-settings-summary', false)->assertSee('التكاملات المفعّلة')
            ->assertSee('data-settings-card="admin.shipping.edit"', false)->assertSee('data-settings-card="admin.ai-assistants.edit"', false)
            ->assertSee('data-settings-card="admin.team.index"', false)->assertSee('data-settings-card="admin.store-settings.edit"', false)
            ->assertSee('data-settings-card="admin.data-requests.index"', false)
            ->assertSee('data-settings-state', false)
            ->assertSee($new.' طلب جديد')->assertSee('يختار كل تاجر وقت حجز الكمية');

        $this->post(route('locale'), ['locale' => 'en']);
        $this->get(route('admin.settings'))->assertOk()->assertSee('Active integrations')->assertSee('All settings')->assertDontSee('التكاملات المفعّلة');
    }

    public function test_settings_space_shows_only_pages_the_admin_opens_and_disappears_when_empty(): void
    {
        // مسؤول التكاملات: التكاملات وإعدادات المتاجر، بلا الفريق وطلبات البيانات
        $tech = $this->member('مسؤول التكاملات', 'tech@lfeen.test');
        $this->actingAs($tech, 'platform')->get(route('admin.settings'))->assertOk()
            ->assertSee('data-settings-card="admin.nafath.edit"', false)->assertSee('data-settings-card="admin.store-settings.edit"', false)
            ->assertDontSee('data-settings-card="admin.team.index"', false)->assertDontSee('data-settings-card="admin.data-requests.index"', false);

        // المحاسب لا يفتح أي صفحة في الإعدادات: لا مبدّل ولا رئيسية
        $accountant = $this->member('محاسب', 'acc@lfeen.test');
        $this->assertSame(['control'], array_keys(AdminNav::spaces($accountant)));
        $this->actingAs($accountant, 'platform')->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('data-admin-spaces', false)->assertDontSee(route('admin.settings'));
        $this->get(route('admin.settings'))->assertForbidden();

        // موظف خدمة العملاء يرى طلبات البيانات فقط في الإعدادات
        $cs = $this->member('موظف خدمة العملاء', 'cs@lfeen.test');
        $this->actingAs($cs, 'platform')->get(route('admin.settings'))->assertOk()
            ->assertSee('data-settings-card="admin.data-requests.index"', false)
            ->assertDontSee('data-settings-section="integrations"', false)->assertDontSee('data-settings-card="admin.team.index"', false);
    }

    public function test_profile_menu_in_the_top_bar_holds_name_role_security_and_logout(): void
    {
        $page = $this->actingAs($this->admin, 'platform')->get(route('admin.dashboard'))->assertOk();
        $page->assertSee('data-admin-profile', false)
            ->assertSeeInOrder(['<header', 'data-admin-profile', 'data-admin-name', $this->admin->name, 'data-admin-role', 'data-admin-security', 'data-admin-logout', 'تسجيل الخروج', '</header>'], false);
        // لم يعد اسم المشرف والخروج في أسفل القائمة الجانبية
        $html = $page->getContent();
        $aside = substr($html, strpos($html, '<aside'), strpos($html, '</aside>') - strpos($html, '<aside'));
        $this->assertStringNotContainsString(route('admin.logout'), $aside);
        $this->assertStringNotContainsString('data-admin-security', $aside);

        $this->post(route('admin.logout'))->assertRedirect();
        $this->assertGuest('platform');
    }
}
