<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\EstablishmentDomain;
use App\Models\Plan;
use App\Models\User;
use App\Services\MenuSlug;
use App\Support\StoreDomain;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** امتداد رابط المنيو ونطاقه الخاص (TAS-3044): الشروط، والتحويل من الرمز، ونطاق المنصة والنطاق الخاص، وأداتا المساعد */
class MenuSlugTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'app.url' => 'https://pos.lfeen.com',
            'brand.hosts' => ['pos' => 'pos.lfeen.com', 'admin' => 'adminpos.lfeen.com', 'store' => 'store.lfeen.com', 'menu' => 'menu.lfeen.com', 'mcp' => 'msps.lfeen.com'],
        ]);
        $this->signupStore([
            'store_name' => 'كوكي مي', 'owner_name' => 'سالم', 'email' => 'cookie@food.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'cookie@food.test')->first();
        $this->branch = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first()->branch;
        auth()->logout();
    }

    protected function tearDown(): void
    {
        StoreDomain::setCurrent(null);
        parent::tearDown();
    }

    private function setSlug(string $slug)
    {
        return $this->actingAs($this->owner)->from(route('menu-settings.index'))->put(route('menu-settings.link', $this->branch), ['menu_slug' => $slug]);
    }

    public function test_merchant_sets_a_slug_and_the_old_token_link_redirects_to_it(): void
    {
        $token = $this->branch->menu_token;
        $this->setSlug('  Cookie_Me ')->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame('cookie-me', $this->branch->fresh()->menu_slug);
        $this->assertSame('https://menu.lfeen.com/cookie-me', $this->branch->fresh()->menuUrl());
        auth()->logout();

        $this->get('https://menu.lfeen.com/cookie-me')->assertOk()->assertSee('كوكي مي');
        // رموز QR المطبوعة بالرمز تبقى تعمل: تحويل دائم مع الاستعلام
        $this->get("https://menu.lfeen.com/{$token}?lang=en")->assertStatus(301)->assertRedirect('https://menu.lfeen.com/cookie-me?lang=en');
        $this->get("https://pos.lfeen.com/m/{$token}")->assertRedirect();
        // الطلب والحالة يقبلان الامتداد والرمز
        $this->getJson('https://menu.lfeen.com/m/cookie-me/status')->assertOk();
        $this->getJson("https://menu.lfeen.com/m/{$token}/status")->assertOk();

        // الإزالة تعيد الرابط بالرمز ويتوقف الامتداد
        $this->setSlug('')->assertSessionHasNoErrors();
        $this->assertNull($this->branch->fresh()->menu_slug);
        auth()->logout();
        $this->get("https://menu.lfeen.com/{$token}")->assertOk();
        $this->get('https://menu.lfeen.com/m/cookie-me')->assertNotFound();
    }

    public function test_slug_rules_reject_bad_reserved_and_taken_names(): void
    {
        foreach (['ab', 'with space!', 'ab!c', str_repeat('a', 31), 'عربي'] as $bad) {
            $this->setSlug($bad)->assertSessionHasErrors('menu_slug');
        }
        $this->setSlug('admin')->assertSessionHasErrors(['menu_slug' => 'هذا الاسم محجوز للمنصة، فاختر اسمًا آخر.']);
        $other = tap($this->branch->replicate(['public_id']), fn ($b) => $b->forceFill(['name' => 'فرع آخر', 'code' => 'OTH', 'menu_slug' => 'taken'])->save());
        $this->assertNull(MenuSlug::invalidReason('taken', $other));
        $this->setSlug('taken')->assertSessionHasErrors('menu_slug');
        $this->assertNull($this->branch->fresh()->menu_slug);
    }

    public function test_another_merchant_cannot_change_the_slug(): void
    {
        $stranger = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->actingAs($stranger)->put(route('menu-settings.link', $this->branch), ['menu_slug' => 'hijack'])->assertNotFound();
        $this->assertNull($this->branch->fresh()->menu_slug);
    }

    public function test_custom_menu_domain_opens_the_branch_by_its_slug(): void
    {
        $this->branch->forceFill(['menu_slug' => 'cookieme'])->save();
        EstablishmentDomain::query()->create(['establishment_id' => $this->owner->establishment_id, 'purpose' => 'menu', 'domain' => 'menu.cookieme.sa', 'verified_at' => now(), 'ssl_ok_at' => now()]);

        $this->assertSame('https://menu.cookieme.sa/cookieme', StoreDomain::route('branch.menu', 'cookieme', true, $this->owner->establishment));
        $this->get('https://menu.cookieme.sa/cookieme')->assertOk()->assertSee('كوكي مي');
        $this->get('https://menu.cookieme.sa/')->assertRedirect('/m/cookieme');
        // امتداد فرع منشأة أخرى لا يُفتح على هذا النطاق
        StoreDomain::setCurrent(null);
        $stranger = Branch::where('establishment_id', '!=', $this->owner->establishment_id)->firstOrFail();
        $stranger->forceFill(['menu_slug' => 'other-shop'])->save();
        $this->get('https://menu.cookieme.sa/other-shop')->assertNotFound();
    }

    public function test_settings_page_shows_the_slug_form_and_domain_status(): void
    {
        $this->actingAs($this->owner)->get(route('menu-settings.index'))->assertOk()
            ->assertSee('امتداد الرابط')->assertSee('menu.lfeen.com/')->assertSee('نطاق خاص للمنيو')->assertSee('ربط نطاق');
        $this->setSlug('cookieme');
        $this->actingAs($this->owner)->get(route('menu-settings.index'))->assertSee('https://menu.lfeen.com/cookieme')->assertSee('إزالة الامتداد');
    }

    public function test_assistant_reads_and_changes_the_menu_link(): void
    {
        EstablishmentDomain::query()->create(['establishment_id' => $this->owner->establishment_id, 'purpose' => 'menu', 'domain' => 'menu.cookieme.sa']);
        $token = $this->connect(['products.read', 'products.order']);
        $data = $this->ok($token, 'get_menu_link');
        $this->assertSame($this->branch->public_id, $data['branches'][0]['id']);
        $this->assertNull($data['branches'][0]['slug']);
        $this->assertSame('menu.cookieme.sa', $data['domain']['domain']);
        $this->assertFalse($data['domain']['dns_ok']);

        $dry = $this->ok($token, 'update_menu_link', ['branch' => $this->branch->public_id, 'slug' => 'cookieme', 'dry_run' => true]);
        $this->assertStringEndsWith('/cookieme', $dry['menu_url']);
        $this->assertNull($this->branch->fresh()->menu_slug);

        $this->ok($token, 'update_menu_link', ['branch' => $this->branch->public_id, 'slug' => 'cookieme']);
        $this->assertSame('cookieme', $this->branch->fresh()->menu_slug);
        $r = $this->tool($token, 'update_menu_link', ['branch' => $this->branch->public_id, 'slug' => 'login']);
        $this->assertTrue((bool) $r['error']);
        $this->assertStringContainsString('محجوز', $r['raw']);
    }

    private function connect(array $scopes): string
    {
        $redirect = 'https://chatgpt.com/connector_platform_oauth_redirect';
        $client = $this->postJson('https://msps.lfeen.com/oauth/register', ['client_name' => 'ChatGPT', 'redirect_uris' => [$redirect]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => $redirect, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's', 'scope' => implode(' ', $scopes)];
        $location = $this->actingAs($this->owner)->post('https://msps.lfeen.com/oauth/authorize', $params + ['decision' => 'approve', 'scopes' => $scopes, 'needs_approval' => 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);

        return $this->post('https://msps.lfeen.com/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => $redirect, 'code_verifier' => $verifier])->assertOk()->json('access_token');
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('https://msps.lfeen.com/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])->assertOk();

        return ['error' => $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true), 'raw' => $res->json('result.content.0.text')];
    }

    private function ok(string $token, string $name, array $args = []): array
    {
        $r = $this->tool($token, $name, $args);
        $this->assertFalse((bool) $r['error'], $r['raw'] ?? '');

        return $r['data'];
    }
}
