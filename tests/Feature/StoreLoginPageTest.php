<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\User;
use App\Support\StoreDomain;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** صفحة الدخول على نطاق المتجر الخاص (TAS-2727): هوية المنشأة، وبلا تسجيل متجر ولا تسويق المنصة، والنطاق الرئيسي كما هو */
class StoreLoginPageTest extends TestCase
{
    use RefreshDatabase;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['platform.signup_enabled' => true]);
        $this->est = User::where('email', 'admin@sabeel.test')->firstOrFail()->establishment;
        $this->est->forceFill(['brand_name' => 'متجر النخبة'])->save();
        $this->est->domains()->create(['purpose' => 'main', 'domain' => 'vip.mystore.test', 'verified_at' => now()]);
    }

    protected function tearDown(): void
    {
        StoreDomain::setCurrent(null);
        parent::tearDown();
    }

    public function test_store_domain_login_shows_the_store_brand_without_signup_or_platform_marketing(): void
    {
        $r = $this->get('http://vip.mystore.test/login')->assertOk();

        $r->assertSee('<title>'.__('تسجيل الدخول').' — متجر النخبة</title>', false)
            ->assertSee('data-store-brand', false)
            ->assertSee('سجّل الدخول إلى حسابك في متجر النخبة.')
            // بلا شعار: أيقونة التبويب أول حرف من العلامة
            ->assertSee('data:image/svg+xml', false)
            ->assertDontSee('brand/favicon.png', false)
            ->assertDontSee('سجّل متجرك')
            ->assertDontSee('أدر متجرك بثقة من شاشة واحدة')
            ->assertDontSee('roydigi.com')
            // ما يخص الدخول يبقى: نسيت كلمة المرور، وتذكرني، واللغة، والوضع الداكن، والشروط
            ->assertSee(route('password.request'), false)
            ->assertSee('name="remember"', false)
            ->assertSee(route('locale'), false)
            ->assertSee('toggleTheme()', false)
            ->assertSee(route('terms'), false);

        // والشروط والخصوصية تُفتح على نطاق المتجر لأن الصفحة تربطها
        $this->get('http://vip.mystore.test/terms')->assertOk();
        $this->get('http://vip.mystore.test/privacy')->assertOk();
    }

    public function test_store_domain_login_uses_the_store_logo_and_appearance(): void
    {
        Storage::disk('local')->put('logos/vip.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        $this->est->forceFill(['settings' => array_replace_recursive($this->est->settings ?? [], [
            'invoice' => ['logo' => 'logos/vip.png'],
            'theme' => ['light' => ['primary' => '#0f766e'], 'dark' => ['primary' => '#5eead4'], 'font' => 'tahoma'],
        ])])->save();

        $r = $this->get('http://vip.mystore.test/login')->assertOk();
        $r->assertSee(e($this->est->tabIconUrl('light')), false)
            ->assertSee(e($this->est->tabIconUrl('dark')), false)
            ->assertSee('<img src="'.e($this->est->logoUrl()).'"', false)
            ->assertSee('id="est-custom-css"', false)
            ->assertSee('--color-brand-600:#0f766e', false)
            ->assertSee('html.dark{', false)->assertSee('--color-brand-600:#5eead4', false)
            ->assertSee('Tahoma', false);

        // ونسيت كلمة المرور بالهوية نفسها
        $this->get('http://vip.mystore.test/forgot-password')->assertOk()
            ->assertSee('— متجر النخبة</title>', false)
            ->assertSee('id="est-custom-css"', false)
            ->assertSee($this->est->logoUrl(), false);
    }

    public function test_signup_on_store_domain_goes_to_login(): void
    {
        $this->get('http://vip.mystore.test/signup')->assertRedirect('/login');
        $this->get('http://vip.mystore.test/signup?type=restaurant')->assertRedirect('/login');
        $this->get('http://vip.mystore.test/en/signup')->assertRedirect('/en/login');
        $this->post('http://vip.mystore.test/signup', ['name' => 'x'])->assertNotFound();
        $this->assertSame(1, \App\Models\EstablishmentDomain::where('domain', 'vip.mystore.test')->count());
    }

    public function test_store_domain_has_no_platform_marketing_pages(): void
    {
        // الصفحة التسويقية والرئيسية للزائر تحوّلان إلى الدخول بعلامة المنشأة (طلب حسن 01/12)
        $this->get('http://vip.mystore.test/welcome')->assertRedirect('/login');
        $this->get('http://vip.mystore.test/en')->assertRedirect('/en/login');
        $this->get('http://vip.mystore.test/')->assertRedirect('http://vip.mystore.test/login');
        // والنطاق الرئيسي للمنصة كما هو
        $this->get('http://localhost/welcome')->assertOk()->assertSee('سجّل متجرك');
    }

    public function test_main_domain_login_is_unchanged(): void
    {
        $this->est->forceFill(['settings' => array_replace_recursive($this->est->settings ?? [], ['theme' => ['light' => ['primary' => '#0f766e']]])])->save();

        $this->get('http://localhost/login')->assertOk()
            ->assertSee('<title>'.__('تسجيل الدخول').' — '.\App\Support\Brand::name().'</title>', false)
            ->assertSee('brand/favicon.png', false)
            ->assertSee('سجّل متجرك')
            ->assertSee('أدر متجرك بثقة من شاشة واحدة')
            ->assertDontSee('data-store-brand', false)
            ->assertDontSee('est-custom-css', false);
        $this->get('http://localhost/signup')->assertOk();
        $this->get('http://localhost/forgot-password')->assertOk()->assertSee('— '.\App\Support\Brand::name().'</title>', false);
    }
}
