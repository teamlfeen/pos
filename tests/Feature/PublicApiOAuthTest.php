<?php

namespace Tests\Feature;

use App\Models\ApiApp;
use App\Models\ApiKey;
use App\Models\ApiWebhook;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** OAuth للتطبيقات الخارجية (TAS-3371، المرحلة 5): تسجيل التطبيق، والموافقة بالنطاقات، والرموز وتدويرها، والإلغاء من الطرفين */
class PublicApiOAuthTest extends TestCase
{
    use RefreshDatabase;

    private User $developer;

    private User $merchant;

    private const CB = 'https://app.example.com/oauth/callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->developer = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->signupStore([
            'store_name' => 'متجر التاجر', 'owner_name' => 'سعد', 'email' => 'merchant@shop.test', 'phone' => '0501112266',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'retail',
        ])->assertSessionHasNoErrors();
        auth()->logout();
        $this->merchant = User::where('email', 'merchant@shop.test')->firstOrFail();
    }

    /** @return array{0: ApiApp, 1: string} */
    private function register(array $scopes = ['products:read', 'webhooks:write']): array
    {
        $this->actingAs($this->developer)->post(route('developers.apps.store'), ['name' => 'مزامن التوصيل', 'description' => 'يزامن الطلبات مع نظام التوصيل',
            'website' => 'https://app.example.com', 'redirect_uris' => self::CB."\nhttp://localhost:3000/cb", 'scopes' => $scopes])->assertSessionHasNoErrors();

        return [ApiApp::latest('id')->firstOrFail(), session('app_secret')['value']];
    }

    private function authorizeUrl(ApiApp $app, array $over = []): string
    {
        return route('oauth-apps.authorize', $over + ['client_id' => $app->client_id, 'redirect_uri' => self::CB, 'response_type' => 'code',
            'scope' => 'products:read webhooks:write', 'state' => 'xyz', 'code_challenge' => $this->challenge(), 'code_challenge_method' => 'S256']);
    }

    private function challenge(string $verifier = 'verifier-0123456789-abcdefghijklmnopqrstuvwxyz'): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    private function code(ApiApp $app, array $over = []): string
    {
        $params = [];
        parse_str(parse_url($this->authorizeUrl($app, $over), PHP_URL_QUERY), $params);
        $to = $this->actingAs($this->merchant)->post(route('oauth-apps.approve'), $params + ['decision' => 'approve'])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::CB.'?', $to);
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->assertSame('xyz', $q['state']);
        auth()->logout();

        return $q['code'];
    }

    private function token(array $data)
    {
        return $this->postJson(route('oauth-apps.token'), $data);
    }

    private function api(string $token, string $method, string $uri, array $data = [])
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept-Language' => 'ar'] + ($method === 'POST' ? ['Idempotency-Key' => 'k-'.uniqid('', true)] : []))
            ->json($method, '/api/public/v1'.$uri, $data);
    }

    public function test_the_developer_registers_an_app_with_a_secret_shown_once(): void
    {
        $this->actingAs($this->developer)->post(route('developers.apps.store'), ['name' => 'س', 'redirect_uris' => 'http://evil.example.com/cb', 'scopes' => ['products:read']])
            ->assertSessionHasErrors('redirect_uris');
        $this->post(route('developers.apps.store'), ['name' => 'س', 'redirect_uris' => self::CB.'#x', 'scopes' => ['products:read']])->assertSessionHasErrors('redirect_uris');
        $this->post(route('developers.apps.store'), ['name' => 'س', 'redirect_uris' => self::CB])->assertSessionHasErrors('scopes');

        [$app, $secret] = $this->register(['products:write']);
        $this->assertStringStartsWith('lf_app_', $app->client_id);
        $this->assertStringStartsWith('lf_sec_', $secret);
        $this->assertSame(['products:read', 'products:write'], $app->scopes);
        $this->assertNotSame($secret, $app->secret_hash);
        $this->assertSame([self::CB, 'http://localhost:3000/cb'], $app->redirect_uris);
        $this->get(route('developers.apps.index'))->assertOk()->assertSee($app->client_id)->assertSee($secret)->assertSee('مزامن التوصيل');
        $this->get(route('developers.apps.index'))->assertDontSee($secret);

        // تطبيق مطوّر آخر لا يُعدَّل من منشأة غيره
        $this->actingAs($this->merchant)->put(route('developers.apps.update', $app), ['name' => 'x', 'redirect_uris' => self::CB, 'scopes' => ['products:read']])->assertNotFound();
    }

    public function test_the_merchant_approves_and_the_app_calls_the_api_with_rotating_tokens(): void
    {
        [$app, $secret] = $this->register();

        // الموافقة: التطبيق ونطاقاته، والطلب غير الصالح لا يُحوَّل إلى رابط غير مسجّل
        $this->actingAs($this->merchant)->get($this->authorizeUrl($app))->assertOk()->assertSee('مزامن التوصيل')->assertSee(__('قراءة المنتجات'))
            ->assertSee(__('إدارة Webhooks'))->assertDontSee($this->developer->establishment->name);
        $this->get($this->authorizeUrl($app, ['redirect_uri' => 'https://evil.example.com/cb']))->assertStatus(400);
        $this->get($this->authorizeUrl($app, ['scope' => 'customers:read']))->assertRedirect(self::CB.'?error=invalid_scope&state=xyz');
        $params = [];
        parse_str(parse_url($this->authorizeUrl($app), PHP_URL_QUERY), $params);
        $this->post(route('oauth-apps.approve'), $params + ['decision' => 'deny'])->assertRedirect(self::CB.'?error=access_denied&state=xyz');
        $this->assertSame(0, ApiKey::whereNotNull('api_app_id')->count());
        auth()->logout();

        $code = $this->code($app);
        $verifier = 'verifier-0123456789-abcdefghijklmnopqrstuvwxyz';
        $body = ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::CB, 'code_verifier' => $verifier, 'client_id' => $app->client_id];
        $this->token($body + ['client_secret' => 'lf_sec_wrong'])->assertStatus(401)->assertJsonPath('error', 'invalid_client');
        $this->token(['code_verifier' => 'wrong'] + $body + ['client_secret' => $secret])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        // الرمز لمرة واحدة: المحاولة الفاشلة استهلكته
        $code = $this->code($app);
        $t = $this->withBasicAuth($app->client_id, $secret)->postJson(route('oauth-apps.token'), ['code' => $code] + array_diff_key($body, ['client_id' => 1]))
            ->assertOk()->assertJsonPath('token_type', 'Bearer')->assertJsonPath('expires_in', 3600)
            ->assertJsonPath('scope', 'products:read webhooks:read webhooks:write')->assertJsonPath('account.id', $this->merchant->establishment->public_id)->json();
        $this->assertStringStartsWith('lf_oat_', $t['access_token']);
        $this->token(['code' => $code] + $body + ['client_secret' => $secret])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        // الوصول بمنشأة التاجر ونطاقات الموافقة فقط
        $this->api($t['access_token'], 'GET', '/me')->assertOk()->assertJsonPath('id', $this->merchant->establishment->public_id)
            ->assertJsonPath('key.app.client_id', $app->client_id)->assertJsonPath('key.auth', 'oauth');
        $this->api($t['access_token'], 'GET', '/products')->assertOk();
        $this->api($t['access_token'], 'GET', '/customers')->assertStatus(403)->assertJsonPath('error.code', 'insufficient_scope');
        $this->api('lf_oat_'.str_repeat('a', 48), 'GET', '/me')->assertStatus(401);

        // التجديد يدوّر رمز التجديد
        $r = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token'], 'client_id' => $app->client_id, 'client_secret' => $secret])->assertOk()->json();
        $this->assertNotSame($t['refresh_token'], $r['refresh_token']);
        $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token'], 'client_id' => $app->client_id, 'client_secret' => $secret])->assertStatus(400);
        $this->api($r['access_token'], 'GET', '/me')->assertOk();

        // الموافقة الثانية تحدّث الربط نفسه ولا تنشئ ربطًا جديدًا، والربط لا يظهر بين المفاتيح
        $this->code($app);
        $this->assertSame(1, ApiKey::whereNotNull('api_app_id')->count());
        $this->actingAs($this->merchant)->get(route('developers.index'))->assertOk()->assertDontSee('مزامن التوصيل');
        $this->get(route('developers.apps.index'))->assertOk()->assertSee('مزامن التوصيل')->assertSee('يزامن الطلبات مع نظام التوصيل');

        // إلغاء رمز من خادم التطبيق
        $this->postJson(route('oauth-apps.revoke'), ['token' => $r['access_token'], 'client_id' => $app->client_id, 'client_secret' => $secret])->assertOk();
        $this->api($r['access_token'], 'GET', '/me')->assertStatus(401);
    }

    public function test_disconnecting_stops_tokens_and_removes_the_apps_webhooks_and_narrowing_the_app_narrows_connections(): void
    {
        [$app, $secret] = $this->register();
        $t = $this->token(['grant_type' => 'authorization_code', 'code' => $this->code($app), 'redirect_uri' => self::CB,
            'code_verifier' => 'verifier-0123456789-abcdefghijklmnopqrstuvwxyz', 'client_id' => $app->client_id, 'client_secret' => $secret])->assertOk()->json();
        $this->api($t['access_token'], 'POST', '/webhooks', ['url' => 'https://app.example.com/hooks', 'events' => ['order.created']])->assertCreated();
        $hook = ApiWebhook::where('establishment_id', $this->merchant->establishment_id)->sole();
        $this->assertNotNull($hook->api_key_id);

        // تضييق نطاقات التطبيق يضيّق الربط القائم
        $this->actingAs($this->developer)->put(route('developers.apps.update', $app), ['name' => 'مزامن التوصيل', 'redirect_uris' => self::CB, 'scopes' => ['products:read']])
            ->assertSessionHasNoErrors();
        $key = ApiKey::whereNotNull('api_app_id')->sole();
        $this->assertSame(['products:read'], $key->scopes);
        $this->api($t['access_token'], 'GET', '/webhooks')->assertStatus(403);

        // التاجر يلغي الربط: تتوقف الرموز وتُحذف نقاط التطبيق
        $this->actingAs($this->developer)->post(route('developers.connections.revoke', $key))->assertNotFound();
        $this->actingAs($this->merchant)->post(route('developers.connections.revoke', $key))->assertRedirect();
        $this->api($t['access_token'], 'GET', '/me')->assertStatus(401);
        $this->assertNull(ApiWebhook::find($hook->id));
        $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token'], 'client_id' => $app->client_id, 'client_secret' => $secret])->assertStatus(400);

        // ربط جديد ثم حذف المطوّر تطبيقه: يُلغى كل ربط
        $t = $this->token(['grant_type' => 'authorization_code', 'code' => $this->code($app, ['scope' => 'products:read']), 'redirect_uri' => self::CB,
            'code_verifier' => 'verifier-0123456789-abcdefghijklmnopqrstuvwxyz', 'client_id' => $app->client_id, 'client_secret' => $secret])->assertOk()->json();
        $this->actingAs($this->developer)->delete(route('developers.apps.destroy', $app))->assertRedirect();
        $this->assertSame(0, ApiKey::whereNotNull('api_app_id')->whereNull('revoked_at')->count());
        $this->api($t['access_token'], 'GET', '/me')->assertStatus(401);
    }
}
