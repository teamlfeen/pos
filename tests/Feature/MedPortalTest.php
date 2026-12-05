<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Brand;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** بوابة لفين الطبي على med.lfeen.com، وإخراج القسم الطبي من قائمة pos (TAS-3064) */
class MedPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'app.url' => 'https://pos.lfeen.com',
            'brand.hosts' => ['pos' => 'pos.lfeen.com', 'admin' => 'adminpos.lfeen.com', 'store' => 'store.lfeen.com', 'menu' => 'menu.lfeen.com', 'mcp' => 'msps.lfeen.com', 'med' => 'med.lfeen.com'],
        ]);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment;
        foreach (['medical', 'lab', 'appointments'] as $key) {
            \App\Support\Addons::enableFor($est, $key);
        }
    }

    public function test_med_host_root_opens_reception_and_login_carries_its_brand(): void
    {
        $this->get('https://med.lfeen.com/')->assertRedirect('/medical');
        $this->get('https://med.lfeen.com/medical')->assertRedirect();
        $this->get('https://med.lfeen.com/login')->assertOk()
            ->assertSee('لفين الطبي')->assertSee('أدر مجمعك الطبي من شاشة واحدة')->assertDontSee('أدر متجرك بثقة من شاشة واحدة');
        // نطاق pos يبقى بهوية لفين
        $this->get('https://pos.lfeen.com/login')->assertOk()->assertSee('أدر متجرك بثقة من شاشة واحدة')->assertDontSee('data-med-brand', false);
    }

    public function test_medical_pages_on_pos_redirect_to_med_host(): void
    {
        $this->get('https://pos.lfeen.com/medical')->assertStatus(301)->assertRedirect('https://med.lfeen.com/medical');
        $this->get('https://pos.lfeen.com/medical/patients?q=x')->assertRedirect('https://med.lfeen.com/medical/patients?q=x');
        $this->get('https://pos.lfeen.com/lab')->assertRedirect('https://med.lfeen.com/lab');
        // المواعيد عامة (صالونات ومستشارون…) فتبقى على pos
        $this->actingAs($this->owner)->get('https://pos.lfeen.com/appointments')->assertOk();
        // لوحة المنصة من بوابة الطبي إلى نطاقها
        $this->get('https://med.lfeen.com/admin')->assertRedirect('https://adminpos.lfeen.com/admin');
    }

    public function test_sidebar_shows_medical_on_med_host_only(): void
    {
        $this->actingAs($this->owner);
        $med = $this->get('https://med.lfeen.com/medical')->assertOk()->getContent();
        $this->assertStringContainsString('https://med.lfeen.com/medical/patients', $med);
        $this->assertStringContainsString('/lab', $med);
        $this->assertStringContainsString('/appointments', $med);
        $this->assertStringNotContainsString('https://med.lfeen.com/purchases', $med);
        $this->assertStringNotContainsString('href="https://med.lfeen.com/pos"', $med);

        $pos = $this->get('https://pos.lfeen.com/products')->assertOk()->getContent();
        $this->assertStringNotContainsString('/medical/patients', $pos);
        $this->assertStringNotContainsString('href="https://pos.lfeen.com/lab"', $pos);
        $this->assertStringContainsString('https://pos.lfeen.com/appointments', $pos);
    }

    public function test_without_med_host_medical_stays_in_the_pos_menu(): void
    {
        config(['brand.hosts.med' => null]);
        $this->actingAs($this->owner);
        $this->get('https://pos.lfeen.com/medical')->assertOk();
        $this->assertStringContainsString('/medical/patients', $this->get('https://pos.lfeen.com/products')->getContent());
    }

    public function test_brand_name_and_pos_links_follow_the_host(): void
    {
        $this->get('https://med.lfeen.com/login');
        $this->assertTrue(Brand::onMed());
        $this->assertSame('لفين الطبي', Brand::name('ar'));
        $this->assertSame('LFEEN Medical', Brand::name('en'));
        $this->assertSame('https://pos.lfeen.com/pos?rx=V-1', Brand::posUrl('https://med.lfeen.com/pos?rx=V-1'));
        $this->assertContains('med.lfeen.com', Brand::hosts());

        $this->get('https://pos.lfeen.com/login');
        $this->assertFalse(Brand::onMed());
        $this->assertSame('https://pos.lfeen.com/pos', Brand::posUrl('https://pos.lfeen.com/pos'));
    }
}
