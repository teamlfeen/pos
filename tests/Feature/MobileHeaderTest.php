<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TAS-2849: رأس لوحة التحكم على الجوال — قائمة الشاشات بدل صف التبويبات، والشعار أو الاسم المختصر مكان الحرف */
class MobileHeaderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_short_brand_keeps_short_names_and_cuts_long_ones_by_words(): void
    {
        $est = new Establishment(['name' => 'متجر سبيل']);
        $this->assertSame('متجر سبيل', $est->shortBrand('ar'));

        $est->brand_name = 'في اي بي | VIP';
        $this->assertSame('في اي بي', $est->shortBrand('ar'));
        $this->assertSame('VIP', $est->shortBrand('en'));

        $est->brand_name = 'مؤسسة النخبة للتجارة والمقاولات';
        $this->assertSame('النخبة', $est->shortBrand('ar'));

        $est->brand_name = 'مؤسسة سبيل التجارية';
        $this->assertSame('سبيل', $est->shortBrand('ar'));
        $est->brand_name = 'Sabeel Trading Est.';
        $this->assertSame('Sabeel', $est->shortBrand('en'));

        $est->brand_name = 'سوبرماركتالعائلةالسعيدة';
        $this->assertSame('سوبرمارك…', $est->shortBrand('ar'));
    }

    public function test_mobile_menu_shows_current_screen_and_all_screens(): void
    {
        $html = $this->actingAs($this->owner)->get(route('invoices.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/id="mMenu"[^>]*sm:hidden/', $html);
        // الزر يعرض الشاشة الحالية
        $summary = str($html)->after('id="mMenu"')->before('</summary>');
        $this->assertStringContainsString('الفواتير والمرتجعات', $summary);
        // القائمة فيها كل الشاشات بأقسامها ورابط الإعدادات في آخرها
        $menu = (string) str($html)->after('id="mMenu"')->before('</details>');
        $this->assertStringContainsString(route('pos'), $menu);
        $this->assertStringContainsString(route('products'), $menu);
        $this->assertStringContainsString('المخزون', $menu);
        $this->assertStringContainsString(route('settings.home'), $menu);
        // صف التبويبات القديم لا يظهر على الجوال، ويبقى للتابلت
        $this->assertMatchesRegularExpression('/id="mobileNav" class="[^"]*\bhidden\b[^"]*sm:flex[^"]*lg:hidden/', $html);
        // زر الإعدادات في الرأس للشاشات الأكبر فقط
        $this->assertMatchesRegularExpression('/class="hidden [^"]*sm:flex[^"]*" title="الإعدادات" data-to-settings/', $html);
    }

    public function test_settings_area_menu_lists_settings_and_links_back_to_dashboard(): void
    {
        $html = $this->actingAs($this->owner)->get(route('settings.home'))->assertOk()->getContent();
        $menu = (string) str($html)->after('id="mMenu"')->before('</details>');

        $this->assertStringContainsString(route('branches.index'), $menu);
        $this->assertStringContainsString(route('dashboard'), $menu);
        $this->assertStringNotContainsString(route('pos'), $menu);
    }

    public function test_brand_slot_shows_short_name_without_logo_and_logo_when_uploaded(): void
    {
        $est = $this->owner->establishment;
        $est->update(['brand_name' => 'مؤسسة النخبة للتجارة والمقاولات']);
        $brand = (string) str($this->actingAs($this->owner)->get(route('dashboard'))->getContent())->after('id="mBrand"')->before('</a>');
        $this->assertStringContainsString('النخبة</span>', $brand);
        $this->assertStringNotContainsString('<img', $brand);

        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/x.png']])]);
        $brand = (string) str($this->actingAs($this->owner->fresh())->get(route('dashboard'))->getContent())->after('id="mBrand"')->before('</a>');
        $this->assertStringContainsString('<img', $brand);
        $this->assertStringContainsString('max-h-9', $brand);
    }

    public function test_english_menu_is_translated(): void
    {
        $this->owner->forceFill(['ui_prefs' => ['locale' => 'en'] + ($this->owner->ui_prefs ?? [])])->save();
        $html = $this->actingAs($this->owner->fresh())->withSession(['locale' => 'en'])->get(route('dashboard'))->assertOk()->getContent();
        $summary = (string) str($html)->after('id="mMenu"')->before('</summary>');

        $this->assertStringContainsString('Dashboard', $summary);
        $this->assertStringContainsString('aria-label="Menu"', $summary);
    }
}
