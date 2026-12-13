<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Brand;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** النظام كله تطبيقًا مثبّتًا من الآيباد والجوال (TAS-3446): ملف التطبيق، وميتا Apple، والعامل وصفحة «لا يوجد اتصال»، ودعوة التثبيت */
class InstallableAppTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $this->seed(DatabaseSeeder::class);

        return User::where('email', 'admin@sabeel.test')->firstOrFail();
    }

    public function test_the_manifest_opens_the_dashboard_standalone_with_the_platform_name_and_real_icons(): void
    {
        $r = $this->get(route('app.manifest'))->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('id', '/')->assertJsonPath('scope', '/')
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('start_url', route('dashboard', ['source' => 'app'], false))
            ->assertJsonPath('name', 'نظام '.Brand::name('ar'))->assertJsonPath('short_name', Brand::name('ar'))->assertJsonPath('lang', 'ar')->assertJsonPath('dir', 'rtl');

        foreach ([...$r->json('icons'), ['src' => '/brand/apple-touch-icon.png']] as $icon) {
            $this->assertFileExists(public_path(ltrim(parse_url($icon['src'], PHP_URL_PATH), '/')));
        }
        $this->assertContains('maskable', array_column($r->json('icons'), 'purpose'));
        $this->assertContains('512x512', array_column($r->json('icons'), 'sizes'));
        $this->assertSame([route('pos', [], false), route('invoices.index', [], false)], array_column($r->json('shortcuts'), 'url'));
    }

    public function test_the_manifest_follows_the_users_language(): void
    {
        $owner = $this->owner();
        $owner->forceFill(['ui_prefs' => ['locale' => 'en']])->save();

        $this->actingAs($owner)->get(route('app.manifest'))->assertOk()
            ->assertJsonPath('name', 'LFEEN System')->assertJsonPath('short_name', 'LFEEN')->assertJsonPath('lang', 'en')->assertJsonPath('dir', 'ltr')
            ->assertJsonPath('description', 'Point of sale, inventory, accounting and e-invoicing in one app.')
            ->assertJsonPath('shortcuts.0.name', 'Point of sale');
    }

    public function test_every_system_page_is_installable_full_screen_with_the_install_invitation(): void
    {
        $r = $this->actingAs($this->owner())->get(route('dashboard'))->assertOk();

        $r->assertSee('<link rel="manifest" href="'.route('app.manifest', [], false).'">', false)
            ->assertSee('<meta name="apple-mobile-web-app-capable" content="yes">', false)
            ->assertSee('<meta name="apple-mobile-web-app-title" content="'.Brand::name().'">', false)
            ->assertSee('<link rel="apple-touch-icon" sizes="180x180"', false)
            ->assertSee("navigator.serviceWorker.register('/sw.js', {scope: '/'})", false)
            // الدعوة: زر «تثبيت» لأندرويد، وخطوتا الإضافة إلى الشاشة الرئيسية للآيباد والآيفون، وتُخفى في التطبيق المثبّت
            ->assertSee('data-install-app', false)->assertSee('data-install-go', false)->assertSee('data-install-ios', false)
            ->assertSee('beforeinstallprompt')->assertSee("(display-mode: standalone)")
            ->assertSee(__('ثبّت :name على جهازك', ['name' => 'نظام '.Brand::name()]))->assertSee('اختر «إضافة إلى الشاشة الرئيسية» ثم «إضافة»')
            ->assertSee('data-install-open', false)->assertSee(__('تثبيت التطبيق'));

        // نقطة البيع: الدعوة لا تظهر فيها وحدها (تغطي زر الدفع)، ولها عاملها الأضيق
        $this->get(route('pos'))->assertOk()->assertSee('data-install-app', false)->assertSee("['pos', 'rentals.pos']", false);
    }

    public function test_the_login_page_is_installable_but_customer_pages_sharing_its_head_are_not(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('<link rel="manifest" href="'.route('app.manifest', [], false).'">', false)
            ->assertSee("register('/sw.js'", false);

        $this->get(route('password.request'))->assertOk()->assertSee('rel="manifest"', false);
    }

    public function test_the_worker_and_the_offline_page_exist_in_both_languages(): void
    {
        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("const OFFLINE = '/offline.html'", $sw);
        $this->assertStringContainsString("req.mode === 'navigate'", $sw);

        $offline = file_get_contents(public_path('offline.html'));
        $this->assertStringContainsString('لا يوجد اتصال بالإنترنت', $offline);
        $this->assertStringContainsString('No internet connection', $offline);
        $this->assertStringContainsString('localStorage.appLang', $offline);
        $this->assertStringContainsString("classList.add('dark')", $offline);
    }
}
