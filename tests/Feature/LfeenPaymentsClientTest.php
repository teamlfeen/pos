<?php

namespace Tests\Feature;

use App\Models\LfeenPaymentCall;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Payments\LfeenPayments\Client;
use App\Payments\LfeenPayments\LfeenPaymentsException;
use App\Payments\LfeenPayments\Mock;
use App\Payments\LfeenPayments\Settings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** بوابة دفع لفين، المرحلة 1 (TAS-2851): التوكن وتجديده، والأسرار المشفرة بمفتاح مستقل، واختبار الاتصال، وRequest-Id، وRetry-After */
class LfeenPaymentsClientTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['lfeenpay.mode' => 'mock', 'lfeenpay.client_id' => null, 'lfeenpay.client_secret' => null, 'lfeenpay.scope' => null, 'lfeenpay.encryption_key' => null]);
        $this->admin = PlatformAdmin::query()->firstOrFail();
    }

    private function save(array $lp, ?string $mode = null, array $clear = [])
    {
        return $this->actingAs($this->admin, 'platform')->put(route('admin.store-payments.lfeen-payments'), ['mode' => $mode, 'lp' => $lp, 'clear' => $clear]);
    }

    public function test_mock_issues_a_token_once_and_reuses_it_until_two_minutes_before_expiry(): void
    {
        $lp = app(Client::class);
        $this->assertTrue($lp->configured());

        $client = $lp->client();
        $this->assertSame('cli_test_sabeel_mock', $client['id']);
        $this->assertStringStartsWith('req_mock_', $client['_request_id']);
        $lp->client();
        $this->assertSame(1, LfeenPaymentCall::where('path', '/oauth/token')->count());
        $this->assertSame(2, LfeenPaymentCall::where('path', '/client')->where('status', 200)->count());
        $this->assertSame(0, LfeenPaymentCall::whereNull('request_id')->count());

        // قبل الانتهاء بأقل من دقيقتين يُطلب توكن جديد
        $this->travel(3600 - 100)->seconds();
        $lp->client();
        $this->assertSame(2, LfeenPaymentCall::where('path', '/oauth/token')->count());
    }

    public function test_a_rejected_token_is_renewed_once_and_the_call_retried(): void
    {
        $lp = app(Client::class);
        $lp->client();
        Mock::revokeTokens();

        $this->assertSame('cli_test_sabeel_mock', $lp->client()['id']);
        $this->assertSame(1, LfeenPaymentCall::where('path', '/client')->where('code', 'invalid_token')->count());
        $this->assertSame(2, LfeenPaymentCall::where('path', '/oauth/token')->count());
    }

    public function test_a_token_rejected_twice_is_not_retried_forever(): void
    {
        Http::fake([
            '*/oauth/token' => Http::response(['access_token' => 'x', 'expires_in' => 3600]),
            '*/client' => Http::response(['error' => ['code' => 'invalid_token', 'message' => 'bad']], 401, ['Request-Id' => 'req_1']),
        ]);
        config(['lfeenpay.mode' => 'test', 'lfeenpay.client_id' => 'cli_test_abc', 'lfeenpay.client_secret' => 's']);

        try {
            app(Client::class)->client();
            $this->fail('expected exception');
        } catch (LfeenPaymentsException $e) {
            $this->assertSame('invalid_token', $e->errorCode);
            $this->assertSame('req_1', $e->requestId);
        }
        Http::assertSentCount(4); // توكن + نداء، ثم توكن جديد + نداء، ولا أكثر
    }

    public function test_wrong_secret_reports_invalid_client_by_code(): void
    {
        $this->save(['client_id' => 'cli_test_sabeel_mock', 'client_secret' => 'wrong'])->assertSessionHasNoErrors();

        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.lfeen-payments.check'))->assertSessionHas('warning');
        $r = session('lp_check');
        $this->assertFalse($r['ok']);
        $this->assertSame('invalid_client', $r['code']);
        $this->assertSame(401, $r['status']);
    }

    public function test_connection_check_from_the_platform_panel(): void
    {
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.lfeen-payments.check'))->assertSessionHas('status');
        $r = session('lp_check');
        $this->assertTrue($r['ok']);
        $this->assertContains('payments.write', $r['client']['scopes']);
        $this->assertNotEmpty($r['request_id']);

        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))
            ->assertOk()->assertSee('data-lfeen-payments="mock"', false)->assertSee('data-lp-calls', false)->assertSee($r['request_id']);
    }

    public function test_secret_is_encrypted_with_an_independent_key_and_never_shown(): void
    {
        $this->save(['client_id' => 'cli_test_shop1', 'client_secret' => 'sec_test_TOPSECRET', 'scope' => 'payments.write'], 'test')->assertSessionHasNoErrors();

        $raw = DB::table('platform_settings')->where('key', Settings::KEY)->value('value');
        $this->assertStringNotContainsString('TOPSECRET', $raw);
        $stored = json_decode($raw, true)['client_secret'];
        $this->assertStringStartsWith('lp1:', $stored);
        // مفتاح التطبيق وحده لا يفكّه
        $this->assertNull(rescue(fn () => Crypt::decryptString(substr($stored, 4)), null, false));
        $this->assertSame('sec_test_TOPSECRET', Settings::value('client_secret'));

        // مفتاح مستقل صريح: المحفوظ بالمفتاح المشتق لم يعد يُقرأ
        config(['lfeenpay.encryption_key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->assertNull(Settings::value('client_secret'));
        config(['lfeenpay.encryption_key' => null]);

        $page = $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk();
        $page->assertDontSee('TOPSECRET')->assertSee(Settings::fingerprint('sec_test_TOPSECRET'));

        // الحقل الفارغ يبقي السر، والحذف يعيده إلى الإعداد
        $this->save(['client_id' => 'cli_test_shop1'], 'test');
        $this->assertSame('sec_test_TOPSECRET', Settings::value('client_secret'));
        $this->save([], 'test', ['client_secret']);
        $this->assertNull(Settings::value('client_secret'));
    }

    public function test_client_id_prefix_must_match_the_environment(): void
    {
        $this->save(['client_id' => 'cli_test_shop1'], 'live')->assertSessionHasErrors('lp.client_id');
        $this->save(['client_id' => 'cli_live_shop1'], 'test')->assertSessionHasErrors('lp.client_id');
        $this->save(['client_id' => 'shop1'], 'test')->assertSessionHasErrors('lp.client_id');
        $this->save(['client_id' => 'cli_live_shop1', 'base_url' => 'http://insecure.example'], 'live')->assertSessionHasErrors('lp.base_url');
        $this->save(['client_id' => 'cli_live_shop1'], 'live')->assertSessionHasNoErrors();
        $this->assertSame('live', Settings::mode());
    }

    public function test_changing_credentials_drops_the_cached_token(): void
    {
        $lp = app(Client::class);
        $lp->client();
        $this->assertNotNull($lp->tokenExpiresAt());
        $this->save(['scope' => 'payments.read'], 'mock');
        $this->assertNull($lp->tokenExpiresAt());
    }

    public function test_real_environment_sends_client_credentials_and_request_id(): void
    {
        Http::fake([
            'https://test-api.lfeen.com/api/lfeen-payments/v1/oauth/token' => Http::response(['access_token' => 'at_1', 'token_type' => 'Bearer', 'expires_in' => 900, 'scope' => 'payments.write']),
            'https://test-api.lfeen.com/api/lfeen-payments/v1/client' => Http::response(['id' => 'cli_test_abc', 'name' => 'Sabeel'], 200, ['Request-Id' => 'req_live_1']),
        ]);
        config(['lfeenpay.mode' => 'test', 'lfeenpay.client_id' => 'cli_test_abc', 'lfeenpay.client_secret' => 'sec', 'lfeenpay.scope' => 'payments.write']);

        $r = app(Client::class)->check();
        $this->assertTrue($r['ok']);
        $this->assertSame('req_live_1', $r['request_id']);
        Http::assertSent(fn (Request $req) => str_ends_with($req->url(), '/oauth/token') && $req['grant_type'] === 'client_credentials'
            && $req['client_id'] === 'cli_test_abc' && $req['client_secret'] === 'sec' && $req['scope'] === 'payments.write' && $req->hasHeader('Request-Id'));
        Http::assertSent(fn (Request $req) => str_ends_with($req->url(), '/client') && $req->header('Authorization')[0] === 'Bearer at_1');
        $this->assertSame('req_live_1', LfeenPaymentCall::where('path', '/client')->value('request_id'));
    }

    public function test_retry_after_short_wait_retries_a_read_once_and_long_wait_reaches_the_caller(): void
    {
        Sleep::fake();
        $lp = app(Client::class);
        $lp->token();

        Mock::throttleNext(2);
        $this->assertSame('cli_test_sabeel_mock', $lp->client()['id']);
        Sleep::assertSleptTimes(1);

        Mock::throttleNext(30);
        try {
            $lp->client();
            $this->fail('expected exception');
        } catch (LfeenPaymentsException $e) {
            $this->assertSame(429, $e->status);
            $this->assertSame('rate_limited', $e->errorCode);
            $this->assertSame(30, $e->retryAfter);
        }
        Sleep::assertSleptTimes(1);
    }

    public function test_connection_failure_is_a_clear_code(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('down'));
        config(['lfeenpay.mode' => 'test', 'lfeenpay.client_id' => 'cli_test_abc', 'lfeenpay.client_secret' => 'sec']);

        $r = app(Client::class)->check();
        $this->assertFalse($r['ok']);
        $this->assertSame('connection_failed', $r['code']);
        $this->assertSame('connection_failed', LfeenPaymentCall::value('code'));
    }

    public function test_only_platform_admins_reach_the_settings(): void
    {
        $this->put(route('admin.store-payments.lfeen-payments'), ['mode' => 'live'])->assertRedirect();
        $this->post(route('admin.store-payments.lfeen-payments.check'))->assertRedirect();
        $this->assertNull(PlatformSetting::get(Settings::KEY)['mode'] ?? null);
    }
}
