<?php

namespace Tests\Feature;

use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Payments\HyperPay;
use App\Payments\HyperPaySettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** مفاتيح HyperPay لحساب المنصة من لوحة المنصة، وما في .env احتياطي، وزر «تحقق» (TAS-2949) */
class HyperPaySettingsTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['hyperpay.mode' => 'test', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null], 'hyperpay.recurring_entities' => ['mada' => null, 'card' => null], 'hyperpay.webhook_secret' => null]);
        $this->admin = PlatformAdmin::query()->firstOrFail();
    }

    private function save(array $hp, ?string $mode = null, array $clear = [])
    {
        return $this->actingAs($this->admin, 'platform')->put(route('admin.store-payments.hyperpay'), ['mode' => $mode, 'hp' => $hp, 'clear' => $clear]);
    }

    public function test_without_saved_keys_the_env_config_is_used_unchanged(): void
    {
        $this->assertFalse(app(HyperPay::class)->enabled());

        config(['hyperpay.token' => 'env-token', 'hyperpay.entities.mada' => 'envMada']);
        $hp = app(HyperPay::class);
        $this->assertTrue($hp->enabled());
        $this->assertSame(['mada'], $hp->methods());
        $this->assertSame('envMada', $hp->entity('mada'));
        $this->assertSame('test', $hp->mode());
    }

    public function test_saved_keys_are_encrypted_take_precedence_and_blank_keeps_saved(): void
    {
        config(['hyperpay.token' => 'env-token', 'hyperpay.entities.mada' => 'envMada', 'hyperpay.entities.card' => 'envCard']);

        $this->save(['token' => 'panel-token-123', 'entities_mada' => 'panelMada', 'entities_applepay' => 'panelApple', 'webhook_secret' => 'ABCDEF0123'], 'live')
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status');

        $raw = DB::table('platform_settings')->where('key', 'hyperpay')->value('value');
        $this->assertStringNotContainsString('panel-token-123', $raw);
        $this->assertStringNotContainsString('ABCDEF0123', $raw);

        $hp = app(HyperPay::class);
        $this->assertSame('live', $hp->mode());
        $this->assertSame(['mada', 'card', 'applepay'], $hp->methods());
        $this->assertSame('panelMada', $hp->entity('mada'));
        $this->assertSame('envCard', $hp->entity('card')); // غير محفوظ → من .env
        $this->assertSame('panel-token-123', HyperPaySettings::value('token'));
        $this->assertSame('ABCDEF0123', HyperPaySettings::value('webhook_secret'));

        // الحقل الفارغ يبقي المحفوظ، والبيئة الفارغة تعود إلى إعداد الخادم
        $this->save(['token' => '', 'entities_mada' => ''])->assertSessionHasNoErrors();
        $this->assertSame('panel-token-123', HyperPaySettings::value('token'));
        $this->assertSame('panelMada', app(HyperPay::class)->entity('mada'));
        $this->assertSame('test', app(HyperPay::class)->mode());

        // «حذف المحفوظ» يعيد الحقل إلى .env
        $this->save([], null, ['token', 'entities_mada'])->assertSessionHasNoErrors();
        $this->assertSame('env-token', HyperPaySettings::value('token'));
        $this->assertSame('envMada', app(HyperPay::class)->entity('mada'));
        $this->assertSame('panelApple', app(HyperPay::class)->entity('applepay'));
    }

    public function test_settings_page_shows_the_section_without_revealing_secrets(): void
    {
        $this->save(['token' => 'panel-token-123', 'entities_card' => 'cardEntity42', 'webhook_secret' => 'ABCDEF0123']);

        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()
            ->assertSee('data-hyperpay', false)->assertSee('cardEntity42')->assertSee('•••••••• محفوظ')
            ->assertDontSee('panel-token-123')->assertDontSee('ABCDEF0123')
            ->assertSee(route('payments.webhook'));
    }

    public function test_webhook_uses_the_saved_secret(): void
    {
        $secret = str_repeat('A1', 32);
        $this->save(['webhook_secret' => $secret]);
        [$body, $iv, $tag] = HyperPay::encryptWebhook(['type' => 'PAYMENT'], $secret);

        $this->assertSame(['type' => 'PAYMENT'], HyperPay::decryptWebhook($body, $iv, $tag));
    }

    public function test_invalid_values_are_rejected(): void
    {
        $this->save(['webhook_secret' => 'not-hex!', 'entities_mada' => 'bad id/1'], 'prod')
            ->assertSessionHasErrors(['hp.webhook_secret', 'hp.entities_mada', 'mode']);
        $this->assertSame([], PlatformSetting::get('hyperpay'));
    }

    public function test_only_platform_admins_can_save_or_check(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->actingAs($owner)->put(route('admin.store-payments.hyperpay'), ['hp' => ['token' => 'x']])->assertRedirect();
        $this->actingAs($owner)->post(route('admin.store-payments.hyperpay.check'))->assertRedirect();
        $this->assertSame([], PlatformSetting::get('hyperpay'));
    }

    public function test_check_creates_a_test_checkout_per_method_and_reports_each_result(): void
    {
        $this->save(['token' => 'panel-token-123', 'entities_mada' => 'goodMada', 'entities_card' => 'badCard']);
        Http::fake(['eu-test.oppwa.com/v1/checkouts' => fn (Request $r) => $r['entityId'] === 'goodMada'
            ? Http::response(['id' => 'CHK1', 'result' => ['code' => '000.200.100', 'description' => 'successfully created checkout']])
            : Http::response(['result' => ['code' => '800.900.300', 'description' => 'invalid authentication information']], 401)]);

        $res = $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.hyperpay.check'));
        $res->assertRedirect()->assertSessionHas('warning');
        $check = session('hp_check');
        $this->assertTrue($check['results']['mada']['ok']);
        $this->assertFalse($check['results']['card']['ok']);
        $this->assertSame('800.900.300', $check['results']['card']['code']);

        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer panel-token-123') && $r['amount'] === '1.00' && $r['paymentType'] === 'DB' && $r['testMode'] === 'INTERNAL');
        Http::assertSentCount(2);

        $this->actingAs($this->admin, 'platform')->withSession(['hp_check' => $check])->get(route('admin.store-payments.index', ['tab' => 'settings']))
            ->assertSee('data-hp-result="mada" data-ok="1"', false)->assertSee('data-hp-result="card" data-ok="0"', false);
    }

    public function test_check_without_token_explains_what_is_missing(): void
    {
        Http::fake();
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.hyperpay.check'))->assertSessionHas('error', 'أدخل رمز الوصول (Access token) أولًا.');
        Http::assertNothingSent();
    }
}
