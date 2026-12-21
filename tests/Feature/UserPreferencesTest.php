<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\UserPrefs;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** صفحة التفضيلات (TAS-2768) */
class UserPreferencesTest extends TestCase
{
    use RefreshDatabase;

    private function form(array $over = []): array
    {
        return $over + [
            'nav_collapsed' => '0', 'nav_expand' => 'hover', 'nav_pos_collapse' => '1',
            'theme' => 'light', 'font_size' => 'md', 'density' => 'comfortable',
            'locale' => 'ar', 'date_format' => 'ymd', 'time_format' => '12', 'digits' => 'latn',
            'pos_mode' => 'register', 'pos_auto_print' => 'register', 'pos_sounds' => '1',
            'bell_sound' => '0', 'home' => 'dashboard',
        ];
    }

    public function test_page_saves_only_changes_and_applies_them_to_the_layout(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@lfeen.test')->first();

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee(route('preferences'), false);
        $this->get(route('preferences'))->assertOk()->assertSee('pref-nav', false)->assertSee('name="nav_expand" value="hover" class="sr-only" required checked', false);

        // كل الافتراضي = لا يُخزَّن شيء
        $this->put(route('preferences.update'), $this->form())->assertRedirect()->assertSessionHas('status');
        $this->assertArrayNotHasKey('p', $owner->fresh()->ui_prefs ?? []);

        $this->put(route('preferences.update'), $this->form([
            'nav_collapsed' => '1', 'nav_expand' => 'click', 'font_size' => 'lg', 'density' => 'compact', 'theme' => 'dark',
            'date_format' => 'dmy', 'time_format' => '24', 'locale' => 'en', 'pos_mode' => 'touch', 'pos_sounds' => '0', 'bell_hide' => ['stock', 'stock', 'team'],
        ]))->assertRedirect();
        $p = UserPrefs::get($owner->fresh());
        $this->assertTrue($p['nav_collapsed']);
        $this->assertSame(['click', 'lg', 'compact', 'dark', 'dmy', 'touch'], [$p['nav_expand'], $p['font_size'], $p['density'], $p['theme'], $p['date_format'], $p['pos_mode']]);
        $this->assertSame('24', $p['time_format']);
        $this->assertFalse($p['pos_sounds']);
        $this->assertSame(['stock', 'team'], $p['bell_hide']);
        $this->assertSame('en', $owner->fresh()->ui_prefs['locale']);
        $this->assertEqualsCanonicalizing(['nav_collapsed', 'nav_expand', 'theme', 'font_size', 'density', 'date_format', 'time_format', 'pos_mode', 'pos_sounds', 'bell_hide'], array_keys($owner->fresh()->ui_prefs['p']));

        // القالب: الفئات على <html> قبل الرسم، والتفضيلات للسكربت
        $this->get(route('dashboard'))->assertOk()
            ->assertSee('class="nav-rail nav-click fs-lg density-compact"', false)
            ->assertSee('"date_format":"dmy"', false)->assertSee('"theme":"dark"', false);

        // قيم خارج الخيارات مرفوضة
        $this->put(route('preferences.update'), $this->form(['font_size' => 'xl', 'home' => 'admin.dashboard', 'bell_hide' => ['x']]))
            ->assertSessionHasErrors(['font_size', 'home', 'bell_hide.0']);
    }

    public function test_header_buttons_save_theme_and_sidebar_quickly(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cashier = User::where('email', 'cashier@lfeen.test')->first();

        $this->actingAs($cashier)->postJson(route('me.preferences'), ['theme' => 'dark'])->assertNoContent();
        $this->postJson(route('me.preferences'), ['nav_collapsed' => true])->assertNoContent();
        $this->assertEquals(['theme' => 'dark', 'nav_collapsed' => true], $cashier->fresh()->ui_prefs['p']);
        // الحفظ السريع لا يقبل غير هذين، ولا قيمًا خاطئة
        $this->postJson(route('me.preferences'), ['home' => 'pos'])->assertUnprocessable();
        $this->postJson(route('me.preferences'), ['theme' => 'pink'])->assertUnprocessable();
        $this->postJson(route('me.preferences'), ['theme' => 'light', 'nav_collapsed' => false])->assertNoContent(); // الفاتح هو الافتراضي (طلب حسن #41)
        $this->assertArrayNotHasKey('p', $cashier->fresh()->ui_prefs ?? []);
        auth()->logout();
        $this->postJson(route('me.preferences'), ['theme' => 'dark'])->assertUnauthorized();
    }

    public function test_choosing_system_after_dark_is_not_overridden_by_the_browser_copy(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $this->assertFalse(UserPrefs::themeSet($owner), 'مستخدم لم يختر بعد: يُنقل اختيار متصفحه القديم مرة');
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('"theme_set":false', false);

        // داكن ثم «حسب الجهاز» من التفضيلات: الافتراضي لا يُخزَّن، لكن الاختيار محفوظ فلا يرتد إلى داكن (TAS-2768)
        $this->put(route('preferences.update'), $this->form(['theme' => 'dark']))->assertRedirect();
        $this->put(route('preferences.update'), $this->form(['theme' => 'system']))->assertRedirect();
        $owner->refresh();
        $this->assertSame('system', UserPrefs::value($owner, 'theme'));
        $this->assertTrue(UserPrefs::themeSet($owner));
        $this->get(route('dashboard'))->assertOk()->assertSee('"theme":"system"', false)->assertSee('"theme_set":true', false)
            ->assertSee('!P.theme_set && localStorage.theme', false);
    }

    public function test_pos_follows_user_preference_over_register_setting(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $this->actingAs($owner);

        // الافتراضي: القائمة تُطوى في نقطة البيع ولا تُطوى في غيرها
        $register = \App\Models\CashRegister::whereHas('openSession')->first();
        $this->get(route('pos', ['register' => $register->id]))->assertOk()->assertSee('class="nav-rail"', false)->assertSee('const SOUNDS = true', false);
        $this->get(route('invoices.index'))->assertOk()->assertDontSee('class="nav-rail', false);

        UserPrefs::save($owner, ['nav_pos_collapse' => false, 'pos_mode' => 'touch', 'pos_auto_print' => 'on', 'pos_sounds' => false]);
        $this->get(route('pos', ['register' => $register->id]))->assertOk()->assertDontSee('class="nav-rail', false)
            ->assertSee('let TOUCH = true', false)->assertSee('const AUTO_PRINT = true', false)->assertSee('const SOUNDS = false', false);
    }

    public function test_bell_hides_chosen_groups(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $alerts = [['key' => 'low_stock', 'level' => 'info'], ['key' => 'orders_late', 'level' => 'bad'], ['key' => 'leaves', 'level' => 'info']];

        $this->assertCount(3, UserPrefs::bellAlerts($owner, $alerts));
        UserPrefs::save($owner, ['bell_hide' => ['stock', 'team']]);
        $this->assertSame(['orders_late'], array_column(UserPrefs::bellAlerts($owner->fresh(), $alerts), 'key'));
    }

    public function test_login_opens_the_chosen_home_page_unless_another_page_was_requested(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@lfeen.test')->first();
        UserPrefs::save($owner, ['home' => 'invoices.index']);
        $this->assertArrayHasKey('pos', UserPrefs::homes($owner));

        $this->post(route('login'), ['email' => 'admin@lfeen.test', 'password' => 'Admin@123'])->assertRedirect(route('invoices.index'));
        auth()->logout();

        // من الجذر: يُعامل كطلب الصفحة الافتراضية
        $this->withSession(['url.intended' => route('dashboard')])->post(route('login'), ['email' => 'admin@lfeen.test', 'password' => 'Admin@123'])->assertRedirect(route('invoices.index'));
        auth()->logout();

        // صفحة محددة طُلبت قبل الدخول: يعود إليها
        $this->get(route('products'));
        $this->post(route('login'), ['email' => 'admin@lfeen.test', 'password' => 'Admin@123'])->assertRedirect(route('products'));
    }
}
