<?php

namespace Tests\Feature;

use App\Mcp\Assistants;
use App\Models\McpGrant;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** أزرار «الربط مع ChatGPT» و«الربط مع Claude» (TAS-3061): الرابط المباشر أو الطريقة اليدوية، وحالة «متصل» المحفوظة، وإلغاء الربط */
class AiAssistantConnectTest extends TestCase
{
    use RefreshDatabase;

    private const CHATGPT = 'https://chatgpt.com/connector_platform_oauth_redirect';

    private const CLAUDE = 'https://claude.ai/api/mcp/auth_callback';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    /** ما يفعله المساعد بعد الضغط على الزر: تسجيل العميل، وموافقة التاجر بقالب، وتبادل الرمز — [client_id, access, refresh] */
    private function connect(string $redirect, string $name, ?User $user = null): array
    {
        $client = $this->postJson('/oauth/register', ['client_name' => $name, 'redirect_uris' => [$redirect]])->assertCreated()->json('client_id');
        $verifier = str_repeat('k', 50);
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => $redirect, 'state' => 's1', 'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')];
        $location = $this->actingAs($user ?? $this->owner)->post('/oauth/authorize', $params + ['decision' => 'approve', 'template' => 'designer'])->assertRedirect()->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $tok = $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => $redirect, 'code_verifier' => $verifier])->assertOk();

        return [$client, $tok->json('access_token'), $tok->json('refresh_token')];
    }

    private function admin()
    {
        return $this->actingAs(PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail(), 'platform');
    }

    public function test_buttons_fall_back_to_the_manual_mcp_link_when_no_plugin_link_is_set(): void
    {
        $page = $this->actingAs($this->owner)->get(route('ai-assistants.index'))->assertOk()
            ->assertSee('الربط مع ChatGPT')->assertSee('الربط مع Claude')->assertSee('غير مربوط')->assertSee('الربط اليدوي برابط MCP');
        // الطريقة اليدوية: تفتح إعدادات الموصلات في المساعد، وتنسخ رابط MCP من الصفحة
        $html = $page->getContent();
        $this->assertMatchesRegularExpression('#href="https://claude\.ai/settings/connectors"[^>]*data-connect data-manual#', $html);
        $this->assertMatchesRegularExpression('#href="https://chatgpt\.com/\#settings/Connectors"[^>]*data-connect data-manual#', $html);
        $this->assertStringContainsString('data-mcp-url', $html);
    }

    public function test_the_button_opens_the_direct_plugin_link_and_rejects_foreign_links(): void
    {
        config(['services.ai_assistants.chatgpt' => 'https://chatgpt.com/apps/lfeen-pos', 'services.ai_assistants.claude' => 'https://evil.example/claude']);
        $this->assertSame('https://chatgpt.com/apps/lfeen-pos', Assistants::link('chatgpt'));
        $this->assertNull(Assistants::link('claude')); // ليس على نطاق Claude: يُهمل ويرجع الزر إلى الطريقة اليدوية

        $html = $this->actingAs($this->owner)->get(route('ai-assistants.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#href="https://chatgpt\.com/apps/lfeen-pos" target="_blank" rel="noopener" class="btn btn-primary" data-connect>#', $html);
        $this->assertMatchesRegularExpression('#href="https://claude\.ai/settings/connectors"[^>]*data-manual#', $html);
    }

    public function test_after_approval_the_assistant_shows_connected_and_stays_connected_through_refresh(): void
    {
        $this->actingAs($this->owner)->getJson(route('ai-assistants.status'))->assertOk()
            ->assertJsonPath('chatgpt.connected', false)->assertJsonPath('claude.connected', false);
        auth()->logout();

        [, $access, $refresh] = $this->connect(self::CHATGPT, 'ChatGPT');
        $grant = McpGrant::whereNull('revoked_at')->latest('id')->first();
        $this->actingAs($this->owner)->getJson(route('ai-assistants.status'))->assertOk()
            ->assertJsonPath('chatgpt.connected', true)->assertJsonPath('chatgpt.latest', $grant->public_id)->assertJsonPath('claude.connected', false);
        $this->get(route('ai-assistants.index'))->assertOk()->assertSee('متصل')->assertSee($this->owner->name)->assertSee('مصمم')
            ->assertSee('#grant-'.$grant->public_id, false)->assertSee(route('ai-assistants.disconnect', 'chatgpt'), false);
        auth()->logout();

        // الاتصال يستمر بتجديد الرمز (والقديم لا يُستعمل مرتين)، دون موافقة جديدة
        foreach (range(1, 2) as $i) {
            $tok = $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $refresh])->assertOk();
            $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $refresh])->assertStatus(400);
            [$access, $refresh] = [$tok->json('access_token'), $tok->json('refresh_token')];
        }
        $this->withHeader('Authorization', 'Bearer '.$access)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertOk();
        $this->assertSame(1, McpGrant::whereNull('revoked_at')->count());
        $this->actingAs($this->owner)->getJson(route('ai-assistants.status'))->assertJsonPath('chatgpt.connected', true)->assertJsonPath('chatgpt.count', 1);
    }

    public function test_disconnect_revokes_only_that_assistant_and_its_tokens(): void
    {
        [, $gptAccess, $gptRefresh] = $this->connect(self::CHATGPT, 'ChatGPT');
        $this->connect(self::CHATGPT, 'ChatGPT'); // المساعد سجّل نفسه مرة ثانية: اتصالان للمساعد نفسه
        [, $claudeAccess] = $this->connect(self::CLAUDE, 'Claude');
        $this->actingAs($this->owner)->getJson(route('ai-assistants.status'))->assertJsonPath('chatgpt.count', 2)->assertJsonPath('claude.count', 1);

        $this->delete(route('ai-assistants.disconnect', 'chatgpt'))->assertRedirect()->assertSessionHas('status');
        $this->getJson(route('ai-assistants.status'))->assertJsonPath('chatgpt.connected', false)->assertJsonPath('claude.connected', true);
        $this->get(route('ai-assistants.index', ['tab' => 'history']))->assertSee('ألغى ربط «ChatGPT»');
        auth()->logout();

        $this->withHeader('Authorization', 'Bearer '.$gptAccess)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertStatus(401);
        $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $gptRefresh])->assertStatus(400);
        $this->withHeader('Authorization', 'Bearer '.$claudeAccess)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertOk();
        $this->actingAs($this->owner)->delete('/settings/ai-assistants/assistant/gemini')->assertNotFound();
    }

    public function test_status_and_disconnect_need_settings_and_stay_inside_the_establishment(): void
    {
        $this->connect(self::CLAUDE, 'Claude');
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->getJson(route('ai-assistants.status'))->assertForbidden();
        $this->actingAs($cashier)->delete(route('ai-assistants.disconnect', 'claude'))->assertForbidden();

        // منشأة أخرى لا ترى اتصال هذه المنشأة ولا تلغيه
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->get()->first(fn ($u) => $u->can('settings'));
        if ($other) {
            $this->actingAs($other)->getJson(route('ai-assistants.status'))->assertJsonPath('claude.connected', false);
            $this->actingAs($other)->delete(route('ai-assistants.disconnect', 'claude'))->assertSessionHas('status');
        }
        $this->assertSame(1, McpGrant::whereNull('revoked_at')->count());
    }

    public function test_assistant_is_recognised_from_its_redirect_links(): void
    {
        $client = fn (array $uris, string $name = 'x') => new \App\Models\McpClient(['name' => $name, 'redirect_uris' => $uris]);
        $this->assertSame('chatgpt', Assistants::of($client([self::CHATGPT])));
        $this->assertSame('chatgpt', Assistants::of($client(['https://chat.openai.com/aip/g-1/oauth/callback'])));
        $this->assertSame('claude', Assistants::of($client(['https://claude.com/api/mcp/auth_callback'])));
        $this->assertNull(Assistants::of($client(['https://notclaude.ai/cb'])));
        $this->assertNull(Assistants::of($client(['https://example.com/cb'], 'Cursor')));
        $this->assertSame('claude', Assistants::of($client(['http://localhost:6274/cb'], 'Claude Desktop')));
    }

    public function test_platform_admin_sets_the_direct_links(): void
    {
        $this->get(route('admin.ai-assistants.edit'))->assertRedirect();
        $this->admin()->get(route('admin.ai-assistants.edit'))->assertOk()->assertSee('رابط إضافة ChatGPT')->assertSee('ربط يدوي')->assertSee(\App\Support\Brand::mcpUrl());

        $this->admin()->put(route('admin.ai-assistants.update'), ['chatgpt' => 'https://evil.example/app', 'claude' => 'http://claude.ai/x'])->assertSessionHasErrors(['chatgpt', 'claude']);
        $this->admin()->put(route('admin.ai-assistants.update'), ['chatgpt' => 'https://chatgpt.com/apps/lfeen-pos', 'claude' => ''])->assertSessionHas('status');
        $this->assertSame(['chatgpt' => 'https://chatgpt.com/apps/lfeen-pos'], PlatformSetting::get('ai_assistants'));
        $this->admin()->get(route('admin.ai-assistants.edit'))->assertSee('رابط مباشر');

        $html = $this->actingAs($this->owner)->get(route('ai-assistants.index'))->getContent();
        $this->assertStringContainsString('href="https://chatgpt.com/apps/lfeen-pos"', $html);

        // تفريغ الحقلين يرجع الأزرار إلى الطريقة اليدوية
        $this->admin()->put(route('admin.ai-assistants.update'), ['chatgpt' => '', 'claude' => ''])->assertSessionHas('status');
        $this->assertNull(Assistants::link('chatgpt'));
    }
}
