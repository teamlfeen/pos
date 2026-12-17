<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use App\Support\Brand;
use App\Support\StoreDomain;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** هوية لفين ونطاقات المنصة: pos وadminpos وstore وmenu وmsps على lfeen.com، وتحويل النطاق القديم (TAS-2915) */
class PlatformHostsTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'app.url' => 'https://pos.lfeen.com',
            'brand.hosts' => ['pos' => 'pos.lfeen.com', 'admin' => 'adminpos.lfeen.com', 'store' => 'store.lfeen.com', 'menu' => 'menu.lfeen.com', 'mcp' => 'msps.lfeen.com'],
            'brand.legacy_hosts' => 'pos.roydigi.com',
        ]);
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'pro-shop', 'name' => 'متجر الاحتراف', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
    }

    protected function tearDown(): void
    {
        StoreDomain::setCurrent(null);
        parent::tearDown();
    }

    public function test_customer_conversation_lives_on_the_store_host_and_its_form_posts_to_the_same_host(): void
    {
        // كان الرابط يُفتح على pos.lfeen.com والنموذج يُرسل إلى store.lfeen.com فتنتهي الجلسة (419)
        $c = \App\Models\Conversation::create(['establishment_id' => $this->store->establishment_id, 'online_store_id' => $this->store->id, 'channel' => 'customer', 'subject' => 'سؤال']);
        $this->get("https://pos.lfeen.com/c/{$c->access_token}")->assertStatus(301)->assertRedirect("https://store.lfeen.com/c/{$c->access_token}");
        $page = $this->get("https://store.lfeen.com/c/{$c->access_token}")->assertOk();
        $this->assertStringContainsString('action="/c/'.$c->access_token.'"', $page->getContent());
        $this->post("https://store.lfeen.com/c/{$c->access_token}", ['body' => 'مرحبًا'])->assertRedirect();
        $this->assertSame(1, $c->messages()->count());
    }

    public function test_lfeen_pay_return_pages_stay_on_the_store_host(): void
    {
        // كانت ‎/lfp/…‎ تُحوَّل 301 إلى pos.lfeen.com، فيرى عميل المتجر نطاق لوحة التحكم أثناء الدفع وبعده
        foreach (['pay', 'return', 'status'] as $page) {
            $r = $this->get("https://store.lfeen.com/lfp/abcdefghijklmnopqrst/{$page}");
            $this->assertNotSame(301, $r->getStatusCode(), $page);
        }
        $this->assertStringStartsWith('https://store.lfeen.com/lfp/', StoreDomain::route('store.lfp.return', 'abcdefghijklmnopqrst'));
    }

    public function test_store_opens_on_its_short_link_and_platform_links_point_there(): void
    {
        $slug = $this->store->slug;
        $this->get("https://store.lfeen.com/{$slug}")->assertOk()->assertSee($this->store->name);
        $this->get("https://store.lfeen.com/s/{$slug}")->assertOk();
        // صفحة داخلية بالرابط المختصر
        $this->get("https://store.lfeen.com/{$slug}/products")->assertOk();
        // من نطاق اللوحة يُحوَّل إلى نطاق المتجر
        $this->get("https://pos.lfeen.com/s/{$slug}?ref=x")->assertRedirect("https://store.lfeen.com/{$slug}?ref=x")->assertStatus(301);
        // والرابط المختصر على نطاق اللوحة كذلك، دون صفحات اللوحة نفسها ولا اسم غير موجود
        $this->get("https://pos.lfeen.com/{$slug}?ref=x")->assertRedirect("https://store.lfeen.com/{$slug}?ref=x")->assertStatus(301);
        $this->get("https://pos.lfeen.com/{$slug}/products")->assertRedirect("https://store.lfeen.com/{$slug}/products");
        $this->get('https://pos.lfeen.com/no-such-store-x')->assertNotFound();
        $this->store->update(['slug' => 'login']);
        $this->get('https://pos.lfeen.com/login')->assertOk();
        $this->store->update(['slug' => $slug]);
        // الروابط العامة المبنية للمتجر تأخذ النطاق المختصر
        $this->assertSame("https://store.lfeen.com/{$slug}", StoreDomain::route('store.show', $slug, true, $this->store->establishment));
        // صفحة ليست للمتجر تُحوَّل إلى نطاق اللوحة، وجذره إلى الصفحة الرئيسية
        $this->get('https://store.lfeen.com/login')->assertRedirect('https://pos.lfeen.com/login');
        $this->get('https://store.lfeen.com/')->assertRedirect('https://pos.lfeen.com/');
        $this->get('https://store.lfeen.com/no-such-store-x')->assertRedirect('https://pos.lfeen.com/no-such-store-x');
    }

    public function test_menu_opens_on_its_short_link(): void
    {
        $branch = Branch::query()->where('establishment_id', $this->store->establishment_id)->firstOrFail();
        $branch->forceFill(['menu_token' => $token = Str::random(32)])->save();

        $direct = $this->get("https://menu.lfeen.com/m/{$token}")->getStatusCode();
        $this->get("https://menu.lfeen.com/{$token}")->assertStatus($direct);
        $this->get("https://pos.lfeen.com/m/{$token}")->assertRedirect("https://menu.lfeen.com/{$token}");
        $this->assertSame("https://menu.lfeen.com/{$token}", StoreDomain::route('branch.menu', $token, true, $branch->establishment));
    }

    public function test_admin_and_mcp_hosts_serve_their_pages_only(): void
    {
        $this->get('https://adminpos.lfeen.com/')->assertRedirect('/admin');
        $this->get('https://adminpos.lfeen.com/admin/login')->assertOk();
        $this->get('https://adminpos.lfeen.com/pricing')->assertRedirect('https://pos.lfeen.com/pricing');
        $this->get('https://pos.lfeen.com/admin/login')->assertRedirect('https://adminpos.lfeen.com/admin/login');

        $this->getJson('https://msps.lfeen.com/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJsonPath('resource', 'https://msps.lfeen.com/mcp');
        $this->get('https://msps.lfeen.com/login')->assertOk();
        $this->get('https://msps.lfeen.com/dashboard')->assertRedirect('https://pos.lfeen.com/dashboard');
        $this->assertSame('https://msps.lfeen.com/mcp', Brand::mcpUrl());

        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->actingAs($owner)->get('https://pos.lfeen.com'.route('ai-assistants.index', [], false))->assertOk()->assertSee('https://msps.lfeen.com/mcp');
    }

    public function test_legacy_host_redirects_pages_but_keeps_machine_endpoints(): void
    {
        $slug = $this->store->slug;
        $this->get('https://pos.roydigi.com/login?x=1')->assertStatus(301)->assertRedirect('https://pos.lfeen.com/login?x=1');
        $this->get("https://pos.roydigi.com/s/{$slug}")->assertRedirect("https://store.lfeen.com/{$slug}");
        $this->get('https://pos.roydigi.com/admin')->assertRedirect('https://adminpos.lfeen.com/admin');
        // الواجهات البرمجية وبيانات OAuth والطلبات غير GET لا تُحوَّل
        $this->getJson('https://pos.roydigi.com/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJsonPath('resource', 'https://pos.roydigi.com/mcp');
        $this->getJson('https://pos.roydigi.com/api/v1/me')->assertUnauthorized();
        $this->post('https://pos.roydigi.com/login', ['email' => 'x@y.z', 'password' => 'bad'])->assertRedirect();
        $this->assertNotSame(301, $this->post('https://pos.roydigi.com/login', ['email' => 'x@y.z', 'password' => 'bad'])->getStatusCode());
    }

    public function test_certificates_are_allowed_for_platform_hosts_only(): void
    {
        foreach (['pos.lfeen.com', 'store.lfeen.com', 'menu.lfeen.com', 'msps.lfeen.com', 'adminpos.lfeen.com', 'pos.roydigi.com'] as $host) {
            $this->get('/api/caddy/ask?domain='.$host)->assertOk();
        }
        $this->get('/api/caddy/ask?domain=evil.lfeen.com')->assertNotFound();
        // نطاقات lfeen.com محجوزة فلا يأخذها متجر
        $this->assertNotNull(StoreDomain::invalidReason('shop.lfeen.com'));
    }

    public function test_brand_name_and_logo_follow_the_locale(): void
    {
        $this->assertSame('لفين', Brand::name('ar'));
        $this->assertSame('LFEEN', Brand::name('en'));
        $this->get('https://pos.lfeen.com/login')->assertOk()->assertSee('brand/favicon.png', false)->assertSee('lfeen.com')->assertDontSee('roydigi');
        $this->get('https://pos.lfeen.com/')->assertOk()->assertDontSee('RoyDigi')->assertDontSee('roydigi');
    }

    public function test_links_built_on_the_admin_host_use_the_host_of_their_page(): void
    {
        // BUG-3857: رابط المسوّق المنسوخ من لوحة المنصة كان adminpos.lfeen.com/r/…
        \Illuminate\Support\Facades\URL::forceRootUrl('https://adminpos.lfeen.com');
        \Illuminate\Support\Facades\URL::forceScheme('https');
        try {
            $this->assertSame('https://pos.lfeen.com/r/OM1', route('marketer.ref', 'OM1'));
            $this->assertSame('https://pos.lfeen.com/signup?type=restaurant', route('signup', ['type' => 'restaurant']));
            $this->assertSame('https://store.lfeen.com/s/pro-shop', route('store.show', 'pro-shop'));
            // صفحات لوحة المنصة والمشتركة والنماذج تبقى على نطاقها
            $this->assertSame('https://adminpos.lfeen.com/admin/marketers', route('admin.marketers.index'));
            $this->assertSame('https://adminpos.lfeen.com/terms', route('terms'));
            $this->assertSame('https://adminpos.lfeen.com/admin/marketers', route('admin.marketers.store'));
        } finally {
            \Illuminate\Support\Facades\URL::forceRootUrl(null);
            \Illuminate\Support\Facades\URL::forceScheme(null);
        }
        // على نطاق اللوحة (pos) وعلى غير نطاقات المنصة لا يتغير شيء
        \Illuminate\Support\Facades\URL::forceRootUrl('https://pos.lfeen.com');
        $this->assertSame('http://pos.lfeen.com/r/OM1', route('marketer.ref', 'OM1'));
        \Illuminate\Support\Facades\URL::forceRootUrl(null);
        $this->assertSame('http://localhost:8000/r/OM1', route('marketer.ref', 'OM1'));
    }

    public function test_admin_marketer_page_shows_the_referral_link_on_the_pos_host(): void
    {
        $m = \App\Models\Marketer::create(['name' => 'Omar', 'phone' => '0555777111', 'code' => 'OM1', 'status' => 'approved']);
        $admin = \App\Models\PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get('https://adminpos.lfeen.com/admin/marketers/'.$m->public_id)->assertOk()
            ->assertSee('https://pos.lfeen.com/r/OM1')->assertDontSee('adminpos.lfeen.com/r/');
    }
}
