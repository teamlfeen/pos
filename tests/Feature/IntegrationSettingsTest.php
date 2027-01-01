<?php

namespace Tests\Feature;

use App\Models\NafathRequest;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Platform\AdminNav;
use App\Services\Nafath;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** نفاذ والتحقق من الآيبان في «التكاملات» بلوحة المنصة (TAS-3050) */
class IntegrationSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://nafath.test';

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = PlatformAdmin::query()->firstOrFail();
        config(['nafath.mode' => 'off', 'nafath.base_url' => null, 'nafath.app_id' => null, 'nafath.app_key' => null, 'nafath.platform_ip' => null, 'nafath.require_proxy' => false, 'nafath.proxy' => null]);
    }

    public function test_integrations_group_lists_nafath_absher_and_iban_verification(): void
    {
        $routes = collect(AdminNav::groups()['التكاملات'])->pluck(0)->all();
        $this->assertSame(['admin.shipping.edit', 'admin.sms.edit', 'admin.mail.edit', 'admin.maps.edit', 'admin.nafath.edit', 'admin.absher.edit', 'admin.iban-verification.edit', 'admin.ai-assistants.edit', 'admin.ai-models.edit'], $routes);
        $this->assertSame('admin.nafath.edit', AdminNav::active('admin.nafath.test'));

        $this->actingAs($this->admin, 'platform')->get(route('admin.nafath.edit'))->assertOk()
            ->assertSee(route('admin.iban-verification.edit'))->assertSee('data-nafath-mode="off"', false)->assertSee('data-last-check="none"', false);
    }

    public function test_saved_settings_override_config_and_keys_stay_hidden(): void
    {
        config(['nafath.base_url' => 'https://env.nafath.test', 'nafath.service' => 'EnvService']);
        $admin = $this->actingAs($this->admin, 'platform');
        $admin->put(route('admin.nafath.update'), ['mode' => 'live', 'nf' => ['base_url' => 'http://insecure.test']])->assertSessionHasErrors('nf.base_url');
        $admin->put(route('admin.nafath.update'), ['mode' => 'live', 'nf' => ['platform_ip' => 'not-an-ip']])->assertSessionHasErrors('nf.platform_ip');
        $admin->put(route('admin.nafath.update'), ['mode' => 'live', 'nf' => ['app_id' => 'nf-id', 'app_key' => 'nf-secret-key', 'platform_ip' => '203.0.113.9']])->assertSessionHasNoErrors();

        $this->assertSame('live', Nafath::mode());
        $this->assertTrue(Nafath::enabled(), 'الرابط من إعداد الخادم والمفاتيح من اللوحة');
        $this->assertSame('https://env.nafath.test', Nafath::value('base_url'));
        $this->assertSame('nf-secret-key', Nafath::value('app_key'));
        $this->assertStringStartsWith('enc:', PlatformSetting::get('nafath')['app_key']);

        // الحقل الفارغ يبقي المفتاح، وclear يعيد كل شيء إلى إعداد الخادم
        $admin->put(route('admin.nafath.update'), ['mode' => 'live', 'nf' => ['app_key' => '', 'service' => 'PanelService']]);
        $this->assertSame(['nf-secret-key', 'PanelService'], [Nafath::value('app_key'), Nafath::value('service')]);
        $admin->get(route('admin.nafath.edit'))->assertOk()->assertSee('data-nafath-mode="live"', false)->assertDontSee('nf-secret-key')->assertSee('PanelService');

        $admin->put(route('admin.nafath.update'), ['mode' => '', 'clear' => 1]);
        $this->assertSame(['off', null, 'EnvService'], [Nafath::mode(), Nafath::value('app_key'), Nafath::value('service')]);
    }

    public function test_live_probe_sends_the_saved_keys_and_reads_the_status(): void
    {
        Http::fake([
            self::BASE.'/api/v1/mfa/request?*' => Http::response(['transId' => 'probe-trans', 'random' => '57']),
            self::BASE.'/api/v1/mfa/request/status' => Http::response(['status' => 'COMPLETED']),
        ]);
        Nafath::save('live', ['base_url' => self::BASE, 'app_id' => 'nf-id', 'app_key' => 'nf-key', 'platform_ip' => '203.0.113.9']);
        $admin = $this->actingAs($this->admin, 'platform');

        $admin->post(route('admin.nafath.test'), ['id_number' => '1234'])->assertSessionHasErrors('id_number');
        $admin->post(route('admin.nafath.test'), ['id_number' => '1000000008'])->assertSessionHas('nf_probe.random', '57');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/mfa/request?') && $r['nationalId'] === '1000000008'
            && $r->header('APP-ID')[0] === 'nf-id' && $r->header('APP-KEY')[0] === 'nf-key' && str_ends_with($r->header('X-Forwarded-For')[0], ',203.0.113.9'));
        $this->assertSame(0, NafathRequest::count(), 'الاختبار لا يُسجَّل على أي منشأة');

        $admin->post(route('admin.nafath.test.status'))->assertSessionHas('nf_probe.status', 'COMPLETED');
        $admin->get(route('admin.nafath.edit'))->assertOk()->assertSee('data-nafath-probe="COMPLETED"', false)->assertSee('data-last-check="ok"', false);

        // تغيير المفاتيح يمسح نتيجة الفحص السابق
        $admin->put(route('admin.nafath.update'), ['mode' => 'live', 'nf' => ['app_key' => 'new-key']]);
        $this->assertNull(Nafath::saved()['check']);
    }

    public function test_refused_probe_is_recorded_as_failed_and_disabled_nafath_is_not_called(): void
    {
        Http::fake([self::BASE.'/*' => Http::response(['code' => 'INVALID_APP'], 401)]);
        $admin = $this->actingAs($this->admin, 'platform');
        $admin->post(route('admin.nafath.test'), ['id_number' => '1000000008'])->assertSessionHas('error');
        Http::assertNothingSent();

        Nafath::save('live', ['base_url' => self::BASE, 'app_id' => 'nf-id', 'app_key' => 'nf-key']);
        $admin->post(route('admin.nafath.test'), ['id_number' => '1000000008'])->assertSessionHas('error')->assertSessionMissing('nf_probe');
        $this->assertSame([false, 'http 401 INVALID_APP'], [Nafath::saved()['check']['ok'], Nafath::saved()['check']['note']]);
        $admin->get(route('admin.nafath.edit'))->assertSee('data-last-check="failed"', false);
        $admin->post(route('admin.nafath.test.status'))->assertNotFound();
    }

    public function test_store_verification_uses_the_keys_saved_in_the_panel(): void
    {
        Http::fake([self::BASE.'/api/v1/mfa/request?*' => Http::response(['transId' => 't-1', 'random' => '12'])]);
        Nafath::save('live', ['base_url' => self::BASE, 'app_id' => 'panel-id', 'app_key' => 'panel-key']);
        $owner = User::where('email', 'admin@lfeen.test')->firstOrFail();

        app(Nafath::class)->start($owner->establishment, $owner, '1000000008', null);
        Http::assertSent(fn (Request $r) => $r->header('APP-ID')[0] === 'panel-id' && $r->header('APP-KEY')[0] === 'panel-key');
        $this->actingAs($this->admin, 'platform')->get(route('admin.nafath.edit'))->assertSee($owner->establishment->name);
    }

    public function test_mock_mode_is_refused_on_production(): void
    {
        Nafath::save('mock', []);
        $this->app['env'] = 'production';
        $this->assertSame('off', Nafath::mode(), 'المحفوظ تجريبي لا يعمل على الإنتاج');
        // خارج بيئة الاختبار يُفحص رمز CSRF
        $admin = $this->actingAs($this->admin, 'platform')->withSession(['_token' => 'tok']);
        $admin->put(route('admin.nafath.update'), ['_token' => 'tok', 'mode' => 'mock'])->assertSessionHasErrors('mode');
        $admin->put(route('admin.iban-verification.update'), ['_token' => 'tok', 'mode' => 'mock'])->assertSessionHasErrors('mode');
        $admin->get(route('admin.nafath.edit'))->assertOk()->assertDontSee('<option value="mock"', false);
    }

    public function test_pages_need_a_platform_admin(): void
    {
        $this->get(route('admin.nafath.edit'))->assertRedirect();
        $this->get(route('admin.iban-verification.edit'))->assertRedirect();
        $this->put(route('admin.nafath.update'), ['mode' => 'live'])->assertRedirect();
        $this->assertSame('off', Nafath::mode());
    }
}
