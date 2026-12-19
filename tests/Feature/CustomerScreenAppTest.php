<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DisplayPairing;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** شاشة العميل تطبيق ويب يُثبَّت ويفتح بملء الشاشة على الشاشة المربوطة نفسها (TAS-3430) */
class CustomerScreenAppTest extends TestCase
{
    use RefreshDatabase;

    /** شاشة مربوطة بصندوق مفتوح بكود الرابط الموحد */
    private function pairedScreen(): DisplayPairing
    {
        $this->seed(DatabaseSeeder::class);
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->whereIn('branch_id', $cashier->branchIds())->first();
        $this->get(route('screens.code'))->assertOk();
        $p = DisplayPairing::where('origin', 'screen')->latest('id')->firstOrFail();
        $this->actingAs($cashier)->postJson(route('pos.screens.claim'), ['register' => $register->id, 'code' => $p->short_code])->assertOk();
        auth()->logout();

        return $p->refresh();
    }

    private function assertAppManifest(\Illuminate\Testing\TestResponse $r): void
    {
        $r->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('id', '/cs')->assertJsonPath('scope', '/')
            ->assertJsonPath('display', 'fullscreen')->assertJsonPath('display_override', ['fullscreen', 'standalone']);
        foreach ($r->json('icons') as $icon) {
            $this->assertFileExists(public_path(ltrim(parse_url($icon['src'], PHP_URL_PATH), '/')));
        }
        $this->assertSame(['192x192', '512x512'], array_column($r->json('icons'), 'sizes'));
    }

    public function test_the_code_page_is_an_installable_full_screen_app_with_an_install_guide(): void
    {
        $r = $this->get(route('screens.code'))->assertOk();
        $r->assertSee('<link rel="manifest" href="'.route('screens.code.manifest').'">', false)
            ->assertSee('<meta name="apple-mobile-web-app-capable" content="yes">', false)
            ->assertSee('black-translucent')->assertSee('viewport-fit=cover')
            ->assertSee('data-install-guide', false)->assertSee(__('إضافة إلى الشاشة الرئيسية'))->assertSee(__('الوصول الموجّه'));

        // تطبيق «لفين plus» أولًا (TAS-3445): يفتح وحده بعد التشغيل، ورابط تنزيله، ووضع التطبيق الواحد للآيباد
        $r->assertSee('data-guide-app', false)->assertSee('href="'.route('screens.apk').'"', false)
            ->assertSee('استخدام هذا الجهاز شاشةً للعميل')->assertSee('Start Single App Mode');
        $this->assertLessThan(strpos($r->getContent(), 'إضافة إلى الشاشة الرئيسية'), strpos($r->getContent(), 'data-guide-app'));

        $m = $this->get(route('screens.code.manifest'));
        $this->assertAppManifest($m);
        $m->assertJsonPath('start_url', '/cs')->assertJsonPath('name', __('شاشة العميل').' — '.\App\Support\Brand::name());
    }

    /** رابط قصير لتطبيق شاشة العميل لأندرويد (TAS-3445): ‏/cs.apk يُنزّل الملف باسم واضح، وبلا ملف 404 */
    public function test_the_short_apk_link_downloads_the_customer_display_app(): void
    {
        $this->assertSame(url('/cs.apk'), route('screens.apk'));
        $file = public_path('downloads/lfeen-cs.apk');
        $made = ! is_file($file);
        if ($made) {
            @mkdir(dirname($file), 0777, true);
            file_put_contents($file, 'PK-test');
        }
        try {
            $r = $this->get('/cs.apk')->assertOk()->assertHeader('content-type', 'application/vnd.android.package-archive');
            $this->assertStringContainsString('lfeen-customer-display.apk', (string) $r->headers->get('content-disposition'));
        } finally {
            if ($made) {
                unlink($file);
            }
        }
        if ($made) {
            $this->get('/cs.apk')->assertNotFound();
        }
    }

    public function test_the_installed_screen_opens_the_paired_screen_itself(): void
    {
        $p = $this->pairedScreen();
        $manifest = route('screens.manifest', $p->secret);

        // صفحة الشاشة تشير إلى ملفها، فالأيقونة المثبّتة منها تفتحها مباشرة (والتطبيق في iOS له كوكيز منفصلة عن Safari)
        $this->get(route('screens.show', $p->secret))->assertOk()
            ->assertSee('<link rel="manifest" href="'.$manifest.'">', false)->assertSee('viewport-fit=cover');

        $m = $this->get($manifest);
        $this->assertAppManifest($m);
        $brand = \App\Support\BranchBrand::name($p->register->branch, $p->register->branch->establishment);
        $m->assertJsonPath('start_url', '/screen/'.$p->secret)->assertJsonPath('name', __('شاشة العميل').' — '.$brand)
            ->assertJsonPath('short_name', $brand);

        // بعد فك الربط يفتح التطبيق الرابط الموحد فيظهر كود جديد
        $p->update(['status' => 'revoked']);
        $this->get($manifest)->assertOk()->assertJsonPath('start_url', '/cs');
        $this->get('/screen/'.str_repeat('a', 48).'/manifest.webmanifest')->assertOk()->assertJsonPath('start_url', '/cs');
    }

    /** شاشة العميل تتكيف مع أي شاشة (BUG-4064): خط أساسي يتبع الشاشة، والسلة عمودان في أي شاشة أفقية */
    public function test_the_customer_screen_scales_to_any_screen(): void
    {
        $p = $this->pairedScreen();
        $this->get(route('screens.code'))->assertOk()->assertSee('<html class="cs-fluid"', false);
        $this->get(route('screens.show', $p->secret))->assertOk()->assertSee('<html class="cs-fluid"', false)
            ->assertSee('landscape:grid-cols-5', false)->assertDontSee('lg:grid-cols-5', false);

        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('html.cs-fluid { font-size: clamp(11px, 2vmin, 40px); }', $css);
        $this->assertStringContainsString('@supports not (height: 100dvh)', $css);
    }

    public function test_the_manifest_follows_the_language(): void
    {
        $this->get(route('screens.code.manifest'))->assertJsonPath('lang', 'ar')->assertJsonPath('dir', 'rtl');
        $this->withSession(['locale' => 'en'])->get(route('screens.code.manifest'))
            ->assertJsonPath('lang', 'en')->assertJsonPath('dir', 'ltr')->assertJsonPath('name', 'Customer display — '.\App\Support\Brand::name());
    }
}
