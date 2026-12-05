<?php

namespace Tests\Feature;

use App\Models\NafathCall;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\Nafath;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** نفاذ من خادم لفين المسجَّل في القائمة البيضاء (TAS-3073): كل الطلبات عبر خادم الخروج، وكل نداء مسجَّل بلا أسرار */
class NafathEgressTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://nafath.test';

    private const PROXY = 'http://pos:proxy-pass@198.51.100.7:3128';

    private PlatformAdmin $admin;

    /** خيارات Guzzle لكل نداء وصل إلى نفاذ */
    private array $options = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = PlatformAdmin::query()->firstOrFail();
        config(['nafath.mode' => 'live', 'nafath.base_url' => self::BASE, 'nafath.app_id' => 'nf-id', 'nafath.app_key' => 'nf-key',
            'nafath.platform_ip' => '203.0.113.9', 'nafath.require_proxy' => true, 'nafath.proxy' => null]);
        Http::fake(function ($request, array $options) {
            $this->options[] = $options;

            return match (true) {
                str_ends_with($request->url(), '/api/v1/mfa/jwk') => Http::response(['keys' => [['kid' => 'k1']]]),
                str_contains($request->url(), '/api/v1/mfa/request/status') => Http::response(['status' => 'WAITING']),
                default => Http::response(['transId' => 'trans-1', 'random' => '42']),
            };
        });
    }

    public function test_live_mode_stays_off_until_the_lfeen_egress_server_is_set(): void
    {
        $this->assertFalse(Nafath::enabled());
        $this->assertSame('direct', Nafath::via());
        $admin = $this->actingAs($this->admin, 'platform');
        $admin->get(route('admin.nafath.edit'))->assertOk()->assertSee('data-nafath-via="direct"', false)->assertSee('الوضع الحقيقي موقوف حتى يُضبط خادم الخروج.');
        $admin->post(route('admin.nafath.ping'))->assertSessionHas('error');
        Http::assertNothingSent();

        // الحقل سرّي: يُحفظ مشفّرًا ولا يظهر في الصفحة، والمعروض المضيف والمنفذ فقط
        $admin->put(route('admin.nafath.update'), ['mode' => 'live', 'nf' => ['proxy' => 'ftp://198.51.100.7']])->assertSessionHasErrors('nf.proxy');
        $admin->put(route('admin.nafath.update'), ['mode' => 'live', 'nf' => ['proxy' => self::PROXY]])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('enc:', PlatformSetting::get('nafath')['proxy']);
        $this->assertTrue(Nafath::enabled());
        $this->assertSame('198.51.100.7:3128', Nafath::proxyHost());
        $admin->get(route('admin.nafath.edit'))->assertOk()->assertSee('data-nafath-via="proxy"', false)
            ->assertSee('198.51.100.7:3128')->assertDontSee('proxy-pass');

        // بلا اشتراط الوسيط (بيئة التطوير) يعمل الحقيقي مباشرة كما كان
        config(['nafath.require_proxy' => false]);
        $admin->put(route('admin.nafath.update'), ['mode' => 'live', 'clear' => 1]);
        $this->assertTrue(Nafath::enabled());
    }

    public function test_every_call_goes_through_the_proxy_and_is_logged_without_secrets(): void
    {
        config(['nafath.proxy' => self::PROXY]);
        $admin = $this->actingAs($this->admin, 'platform');

        $admin->post(route('admin.nafath.ping'))->assertSessionHas('status', 'وصل الاتصال إلى نفاذ عبر خادم لفين (198.51.100.7:3128).');
        $admin->post(route('admin.nafath.test'), ['id_number' => '1000000008'])->assertSessionHas('nf_probe.random', '42');
        $admin->post(route('admin.nafath.test.status'))->assertSessionHas('nf_probe.status', 'WAITING');

        // التوثيق من المتجر يخرج من المسار نفسه
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        app(Nafath::class)->start($owner->establishment, $owner, '1000000008', '10.0.0.5');

        $this->assertCount(4, $this->options);
        foreach ($this->options as $o) {
            $this->assertSame(['http' => self::PROXY, 'https' => self::PROXY], $o['proxy'] ?? null);
        }
        $this->assertSame(['jwk', 'request', 'status', 'request'], NafathCall::orderBy('id')->pluck('action')->all());
        $this->assertSame(['proxy'], NafathCall::distinct()->pluck('via')->all());
        $this->assertSame(4, NafathCall::where('status', 200)->count());

        $page = $admin->get(route('admin.nafath.edit'))->assertOk()->assertSee('data-nafath-calls', false)->assertSee('مفاتيح التوقيع')
            ->assertSee('data-last-check="ok"', false);
        $page->assertDontSee('proxy-pass')->assertDontSee('nf-key');
    }

    public function test_connection_failure_is_logged_without_the_proxy_password(): void
    {
        config(['nafath.proxy' => self::PROXY]);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 7: Failed to connect to '.self::PROXY.' after 3 ms'));

        $this->actingAs($this->admin, 'platform')->post(route('admin.nafath.ping'))->assertSessionHas('error');

        $call = NafathCall::sole();
        $this->assertSame('jwk', $call->action);
        $this->assertNull($call->status);
        $this->assertFalse($call->ok());
        $this->assertStringNotContainsString('proxy-pass', $call->error);
        $this->assertSame(false, PlatformSetting::get('nafath')['check']['ok']);
    }

    public function test_ping_route_needs_a_platform_admin(): void
    {
        $this->post(route('admin.nafath.ping'))->assertRedirect();
        Http::assertNothingSent();
    }
}
