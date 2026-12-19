<?php

namespace Tests\Feature;

use App\Models\EstablishmentDomain;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Support\StoreDomain;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** ملف توثيق نطاق Apple Pay من لوحة المنصة يُقدَّم على كل النطاقات (TAS-2815) */
class ApplePayDomainTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/.well-known/apple-developer-merchantid-domain-association';

    private PlatformAdmin $admin;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['hyperpay.mode' => 'simulator']);
        $this->admin = PlatformAdmin::query()->firstOrFail();
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
    }

    protected function tearDown(): void
    {
        StoreDomain::setCurrent(null);
        parent::tearDown();
    }

    private function guest(): void
    {
        auth()->forgetGuards();
        auth()->shouldUse('web');
    }

    private function upload(string $content, string $name = 'apple-developer-merchantid-domain-association')
    {
        return $this->actingAs($this->admin, 'platform')->put(route('admin.store-payments.apple-pay'), ['domain_file' => UploadedFile::fake()->createWithContent($name, $content)]);
    }

    public function test_file_is_served_on_platform_and_verified_establishment_domains(): void
    {
        $this->get('http://localhost'.self::PATH)->assertNotFound();

        $content = "7B227073704964223A2246364438413734\n";
        $this->upload($content)->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->guest(); // Apple تطلب الملف بلا جلسة

        $this->get('http://localhost'.self::PATH)->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertSeeText(trim($content));

        EstablishmentDomain::create(['establishment_id' => $this->owner->establishment_id, 'purpose' => 'store', 'domain' => 'shop.applepay.test', 'verified_at' => now()]);
        EstablishmentDomain::create(['establishment_id' => $this->owner->establishment_id, 'purpose' => 'main', 'domain' => 'pos.applepay.test', 'verified_at' => now()]);
        $this->get('http://shop.applepay.test'.self::PATH)->assertOk()->assertSeeText(trim($content));
        $this->get('http://pos.applepay.test'.self::PATH)->assertOk()->assertSeeText(trim($content));
        // نطاق غير مسجل لا يقدّم شيئًا
        $this->get('http://unknown.applepay.test'.self::PATH)->assertNotFound();
    }

    public function test_settings_tab_lists_domains_and_readiness(): void
    {
        EstablishmentDomain::create(['establishment_id' => $this->owner->establishment_id, 'purpose' => 'store', 'domain' => 'shop.applepay.test', 'verified_at' => now()]);
        EstablishmentDomain::create(['establishment_id' => $this->owner->establishment_id, 'purpose' => 'main', 'domain' => 'pending.applepay.test']);

        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()
            ->assertSee('data-apple-pay', false)->assertSee('shop.applepay.test')->assertDontSee('pending.applepay.test')
            ->assertSee('data-ap-check="missing"', false);

        $this->upload('ABCDEF0123');
        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()
            ->assertSee('data-ap-file', false)->assertDontSee('data-ap-check="missing"', false);
    }

    public function test_invalid_file_is_rejected_and_file_can_be_removed(): void
    {
        $this->upload("\x89PNG\r\n\x1a\n\x00\x00binary", 'logo.png')->assertSessionHasErrors('domain_file');
        $this->upload('   ')->assertSessionHasErrors('domain_file');
        $this->get('http://localhost'.self::PATH)->assertNotFound();

        $this->upload('ABCDEF0123')->assertSessionHasNoErrors();
        $this->get('http://localhost'.self::PATH)->assertOk();
        $this->actingAs($this->admin, 'platform')->put(route('admin.store-payments.apple-pay'), ['remove' => 1])->assertSessionHas('status');
        $this->get('http://localhost'.self::PATH)->assertNotFound();
    }

    public function test_only_platform_admins_can_upload(): void
    {
        $this->actingAs($this->owner)->put(route('admin.store-payments.apple-pay'), ['domain_file' => UploadedFile::fake()->createWithContent('f', 'ABC')])->assertRedirect();
        $this->get('http://localhost'.self::PATH)->assertNotFound();
    }
}
