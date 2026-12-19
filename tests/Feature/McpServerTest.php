<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Establishment;
use App\Models\Location;
use App\Models\McpChange;
use App\Models\McpGrant;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** ربط المساعدات الذكية عبر MCP (TAS-2839): OAuth بـ PKCE، والأدوات حسب الصلاحيات، وسجل التعديلات والموافقة والتراجع */
class McpServerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->store = OnlineStore::where('establishment_id', $this->owner->establishment_id)->first()
            ?? OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->owner->establishment->branches()->value('id'),
                'location_id' => Location::value('id'), 'slug' => 'mcp-shop', 'name' => 'متجر', 'is_active' => true, 'pickup' => true]);
        OnlineStore::where('establishment_id', $this->owner->establishment_id)->whereKeyNot($this->store->id)->delete();
    }

    /** تسجيل العميل والموافقة وتبادل الرمز كما يفعل Claude — [access, refresh] */
    private function connect(array $scopes, bool $approval = false): array
    {
        $client = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 'xyz', 'scope' => implode(' ', $scopes)];
        $this->actingAs($this->owner)->get('/oauth/authorize?'.http_build_query($params))->assertOk()->assertSee('Claude')->assertSee('مدير متجر')->assertSee('بيانات العملاء والرقم الموحد');
        $location = $this->post('/oauth/authorize', $params + ['decision' => 'approve', 'scopes' => $scopes, 'needs_approval' => $approval ? 1 : 0])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::REDIRECT.'?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $this->assertSame('xyz', $q['state']);
        auth()->logout();

        // الرمز مرة واحدة، وبالـ verifier الصحيح فقط
        $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_verifier' => 'wrong'.$verifier])->assertStatus(400);
        $code2 = $this->reauthorize($params, $scopes, $approval);
        $tok = $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $code2, 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier])->assertOk();
        $this->assertSame('Bearer', $tok->json('token_type'));
        $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $code2, 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier])->assertStatus(400);

        return [$tok->json('access_token'), $tok->json('refresh_token')];
    }

    private function reauthorize(array $params, array $scopes, bool $approval): string
    {
        $location = $this->actingAs($this->owner)->post('/oauth/authorize', $params + ['decision' => 'approve', 'scopes' => $scopes, 'needs_approval' => $approval ? 1 : 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);

        return $q['code'];
    }

    private function rpc(string $token, string $method, array $params = [], int $id = 1)
    {
        return $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params]);
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        $res = $this->rpc($token, 'tools/call', ['name' => $name, 'arguments' => $args])->assertOk();

        return ['error' => $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true)];
    }

    public function test_discovery_metadata_and_unauthenticated_requests(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJsonPath('resource', url('/mcp'));
        // ‎/msp مرادف (رابط الموصل يُكتب كذلك أحيانًا)
        $this->getJson('/.well-known/oauth-protected-resource/msp')->assertOk()->assertJsonPath('resource', url('/msp'));
        $this->assertStringContainsString('oauth-protected-resource/msp', $this->postJson('/msp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])->assertStatus(401)->headers->get('WWW-Authenticate'));
        $meta = $this->getJson('/.well-known/oauth-authorization-server')->assertOk();
        $this->assertSame(['S256'], $meta->json('code_challenge_methods_supported'));
        $this->assertSame(url('/oauth/register'), $meta->json('registration_endpoint'));

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])->assertStatus(401)
            ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="'.url('/.well-known/oauth-protected-resource').'"');
        $this->withHeader('Authorization', 'Bearer nope')->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertStatus(401);
        $this->postJson('/oauth/register', ['redirect_uris' => ['http://evil.example/cb']])->assertStatus(400);

        // رابط رجوع غير مسجل: صفحة خطأ لا تحويل
        $client = $this->postJson('/oauth/register', ['client_name' => 'X', 'redirect_uris' => [self::REDIRECT]])->json('client_id');
        $this->actingAs($this->owner)->get('/oauth/authorize?'.http_build_query(['client_id' => $client, 'redirect_uri' => 'https://evil.example/cb', 'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256']))
            ->assertStatus(400)->assertSee('غير صالح');
        // الكاشير بلا صلاحية الإعدادات لا يربط
        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->get('/oauth/authorize?'.http_build_query(['client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256']))->assertForbidden();
    }

    public function test_the_assistant_has_one_name_set_in_config_for_the_connection_the_instructions_and_the_page(): void
    {
        config(['brand.assistant' => 'سند', 'brand.assistant_en' => 'Sanad']);
        $this->assertSame('Sanad', \App\Support\Brand::assistant('en'));
        [$token] = $this->connect(['store.read']);
        $init = $this->rpc($token, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'claude']])->assertOk();
        $this->assertSame('lfeen-pos', $init->json('result.serverInfo.name'));
        $this->assertStringStartsWith('سند · ', $init->json('result.serverInfo.title'));
        $this->assertStringStartsWith('أنت «سند»، مساعد التاجر', $init->json('result.instructions'));
        $this->assertStringContainsString('daily_brief', $init->json('result.instructions'));
        $this->assertStringContainsString('explain', $init->json('result.instructions'));
        $this->actingAs(User::where('email', 'admin@sabeel.test')->first())->get(route('ai-assistants.index'))->assertOk()->assertSee('«سند» مساعدك', false);
    }

    public function test_protocol_and_tools_follow_the_chosen_scopes(): void
    {
        [$token, $refresh] = $this->connect(['store.read', 'products.read']);
        $init = $this->rpc($token, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'claude']])->assertOk();
        $this->assertSame('2025-06-18', $init->json('result.protocolVersion'));
        $this->assertArrayHasKey('tools', $init->json('result.capabilities'));
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);

        $names = array_column($this->rpc($token, 'tools/list')->json('result.tools'), 'name');
        $this->assertContains('get_store_design', $names);
        $this->assertContains('list_products', $names);
        $this->assertNotContains('save_product', $names);
        $this->assertNotContains('dashboard_summary', $names);
        $this->assertNotContains('undo_change', $names);

        $stores = $this->tool($token, 'list_stores');
        $this->assertFalse($stores['error']);
        $this->assertSame($this->store->public_id, $stores['data'][0]['id']);
        $design = $this->tool($token, 'get_store_design', ['device' => 'mobile'])['data'];
        $this->assertSame('mobile', $design['device']);
        $this->assertArrayHasKey('sections', $design['design']);
        $this->assertGreaterThan(0, $this->tool($token, 'list_products', ['search' => ''])['data']['total']);

        $denied = $this->tool($token, 'save_product', ['name' => 'X', 'price' => 1]);
        $this->assertTrue($denied['error']);
        $this->assertStringContainsString('صلاحية', $denied['data']['error']);
        $this->rpc($token, 'nope/method')->assertJsonPath('error.code', -32601);

        // منشأة أخرى لا تُرى: الربط مقيد بمنشأته
        $other = Establishment::create(['name' => 'منشأة أخرى']);
        $foreign = Product::withTemplates()->create(['establishment_id' => $other->id, 'sku' => 'F1', 'name' => 'أجنبي', 'type' => 'stock', 'unit' => 'pcs', 'price' => 1, 'cost' => 0]);
        $this->assertTrue($this->tool($token, 'get_product', ['product' => $foreign->public_id])['error']);

        // التجديد يدوّر الرمز، والقديم لا يُقبل مرة أخرى
        $new = $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $refresh])->assertOk()->json('access_token');
        $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $refresh])->assertStatus(400);
        $this->rpc($new, 'ping')->assertOk();

        // تقليص الصلاحيات من الإعدادات يسري فورًا، وإلغاء الربط يوقف الرمز
        $grant = McpGrant::firstOrFail();
        $this->actingAs($this->owner)->put(route('ai-assistants.update', $grant), ['scopes' => ['products.read']])->assertRedirect();
        auth()->logout();
        $this->assertNotContains('get_store_design', array_column($this->rpc($new, 'tools/list')->json('result.tools'), 'name'));
        $this->actingAs($this->owner)->delete(route('ai-assistants.destroy', $grant))->assertRedirect();
        auth()->logout();
        $this->rpc($new, 'ping')->assertStatus(401);
    }

    public function test_writes_are_logged_and_can_be_undone(): void
    {
        [$token] = $this->connect(['store.read', 'store.design', 'products.read', 'products.write', 'products.order', 'dashboard.read']);

        $cat = $this->tool($token, 'save_category', ['name' => 'عطور شتوية', 'name_en' => 'Winter perfumes'])['data'];
        $this->assertSame('applied', $cat['status']);
        $made = $this->tool($token, 'save_product', ['name' => 'عطر العود', 'name_en' => 'Oud perfume', 'price' => 120, 'category' => $cat['category_id']]);
        $this->assertFalse($made['error'], json_encode($made['data'], JSON_UNESCAPED_UNICODE));
        $product = Product::where('public_id', $made['data']['product_id'])->firstOrFail();
        $this->assertSame('عطر العود', $product->name);
        $this->assertEquals(120, $product->price);
        $this->assertSame($this->owner->establishment_id, $product->establishment_id);

        $this->tool($token, 'save_product', ['product' => $product->public_id, 'price' => 99]);
        $this->assertEquals(99, $product->fresh()->price);
        $bad = $this->tool($token, 'save_product', ['product' => $product->public_id, 'price' => -5]);
        $this->assertTrue($bad['error']);

        // التصميم: dry_run لا يحفظ، والمفتاح غير المسموح يُرفض، والتعديل يُنشر ويُتراجع عنه
        $sections = [['key' => 'featured', 'on' => true, 'title' => 'مختارات الشتاء'], ['key' => 'banners', 'on' => false]];
        $dry = $this->tool($token, 'update_store_design', ['design' => ['sections' => $sections], 'dry_run' => true])['data'];
        $this->assertTrue($dry['dry_run']);
        $this->assertNull($this->store->fresh()->design);
        // صفحة السلة (TAS-2756): مشتركة للجهازين، والقيم غير المعروفة تعود إلى الافتراضي
        $cart = $this->tool($token, 'update_store_design', ['design' => ['cart' => ['layout' => 'below', 'free_bar' => true, 'tone' => 'nope']], 'device' => 'mobile', 'dry_run' => true])['data']['result']['cart'];
        $this->assertSame(['below', true, true, 'info'], [$cart['layout'], $cart['free_bar'], $cart['coupon'], $cart['tone']]);
        $this->assertTrue($this->tool($token, 'update_store_design', ['design' => ['banners' => []]])['error']);
        $res = $this->tool($token, 'update_store_design', ['design' => ['sections' => $sections], 'summary' => 'رئيسية الشتاء'])['data'];
        $this->assertSame('applied', $res['status']);
        $live = collect($this->store->fresh()->designed('desktop')['sections'])->keyBy('key');
        $this->assertSame('مختارات الشتاء', $live['featured']['title']);
        $this->assertFalse($live['banners']['on']);

        $this->tool($token, 'set_featured_products', ['products' => [$product->public_id]]);
        $this->assertSame([$product->id], $this->store->fresh()->designed()['featured']);
        $this->assertFalse($this->tool($token, 'reorder_categories', ['order' => [$cat['category_id']]])['error']);
        $this->assertSame(1, (int) Category::where('public_id', $cat['category_id'])->value('sort'));
        $colors = $this->tool($token, 'set_brand_colors', ['primary' => '#0f766e', 'secondary' => '#f59e0b'])['data'];
        $this->assertSame('#0f766e', $this->owner->establishment->fresh()->settings['theme']['light']['primary']);
        $this->assertSame('applied', $colors['status']);

        $page = $this->tool($token, 'save_page', ['title' => 'قصتنا', 'title_en' => 'Our story', 'blocks' => [['type' => 'hero', 'title' => 'عطور منذ 1990', 'title_en' => 'Perfumes since 1990'], ['type' => 'evil', 'x' => 1]], 'show_in' => ['footer']])['data'];
        $this->assertSame('applied', $page['status']);
        $saved = $this->store->pages()->findOrFail($page['page_id']);
        $this->assertSame(['hero'], array_column($saved->blocks, 'type'));
        $this->get($page['url'])->assertOk()->assertSee('عطور منذ 1990');

        $summary = $this->tool($token, 'dashboard_summary', ['period' => 'month'])['data'];
        $this->assertArrayHasKey('net_sales', $summary);

        // السجل والتراجع: آخر تعديل للتصميم أولًا، ثم ما قبله
        $changes = $this->tool($token, 'list_changes')['data'];
        $this->assertGreaterThanOrEqual(8, count($changes));
        $featured = McpChange::where('tool', 'set_featured_products')->firstOrFail();
        $design = McpChange::where('tool', 'update_store_design')->firstOrFail();
        $blocked = $this->tool($token, 'undo_change', ['change' => $design->public_id]);
        $this->assertTrue($blocked['error']); // تغيّر التصميم بعده (الأصناف المميزة)
        $this->assertFalse($this->tool($token, 'undo_change', ['change' => $featured->public_id])['error']);
        $this->assertFalse($this->tool($token, 'undo_change', ['change' => $design->public_id])['error']);
        $this->assertNull($this->store->fresh()->design);
        $newProduct = McpChange::where('tool', 'save_product')->oldest('id')->firstOrFail();
        $this->assertTrue($this->tool($token, 'undo_change', ['change' => $newProduct->public_id])['error']); // عُدّل سعره بعده
        $priceChange = McpChange::where('tool', 'save_product')->latest('id')->firstOrFail();
        $this->tool($token, 'undo_change', ['change' => $priceChange->public_id]);
        $this->assertEquals(120, $product->fresh()->price);
        $this->tool($token, 'undo_change', ['change' => $newProduct->public_id]);
        $this->assertNull(Product::withTemplates()->find($product->id));
        $g = $this->tool($token, 'save_product', ['name' => 'عصير برتقال', 'price' => 4]);
        $this->assertFalse($g['error'], json_encode($g['data'], JSON_UNESCAPED_UNICODE)); // رمز المحذوف لا يُعاد استخدامه
        $g0 = $g['data']['product_id'];
        $gp = Product::where('public_id', $g0)->firstOrFail();
        // البقالة (TAS-2970): المسببات والحجم وخطوة الكمية والقيمة الغذائية، والقائمة الفارغة تمسح
        $g = $this->tool($token, 'save_product', ['product' => $g0, 'allergens' => ['milk', 'nuts'], 'net_amount' => 330, 'net_unit' => 'ml', 'pack_count' => 6,
            'order_step' => 2, 'order_max' => 24, 'nutrition' => ['energy' => 140, 'sugars' => 35, 'caffeine' => 32, 'bogus' => 1], 'calories' => 140]);
        $this->assertFalse($g['error'], json_encode($g['data'], JSON_UNESCAPED_UNICODE));
        $fresh = $gp->fresh();
        $this->assertSame(['milk', 'nuts'], $fresh->allergens);
        $this->assertSame('6 × 330 '.__('مل'), $fresh->sizeLabel());
        $this->assertEquals(['energy' => 140, 'sugars' => 35, 'caffeine' => 32], $fresh->nutrition); // والكافيين للحقائق الغذائية (TAS-3642)
        $this->assertEquals(140, $fresh->calories);
        $this->assertEquals(['step' => 2, 'min' => 2, 'max' => 24, 'weighed' => false], $fresh->orderRules());
        $this->assertTrue($this->tool($token, 'save_product', ['product' => $g0, 'allergens' => ['plastic']])['error']);
        $this->tool($token, 'save_product', ['product' => $g0, 'allergens' => [], 'net_amount' => 0]);
        $this->assertNull($gp->fresh()->allergens);
        $this->assertNull($gp->fresh()->net_unit);

        $this->actingAs($this->owner)->get(route('ai-assistants.index'))->assertOk()->assertSee('Claude')->assertSee(url('/mcp'));
        $this->get(route('ai-assistants.index', ['tab' => 'history']))->assertOk()->assertSee('قصتنا');
    }

    public function test_changes_wait_for_the_merchant_when_approval_is_required(): void
    {
        [$token] = $this->connect(['store.read', 'store.design'], approval: true);
        $evil = $this->tool($token, 'update_store_design', ['design' => ['announcements' => [['text' => 'x', 'link' => 'javascript:alert(1)']]]]);
        $this->assertTrue($evil['error']);
        $res = $this->tool($token, 'update_store_design', ['design' => ['sections' => [['key' => 'announcement', 'on' => true]], 'announcements' => [['text' => 'الأكثر طلبًا هذا الأسبوع', 'link' => '/s/'.$this->store->slug.'/products']]]])['data'];
        $this->assertSame('pending', $res['status']);
        $this->assertNull($this->store->fresh()->design);
        $this->get(route('store.show', $this->store->slug))->assertOk()->assertDontSee('الأكثر طلبًا هذا الأسبوع');
        $this->get($res['preview_url'])->assertOk()->assertSee('الأكثر طلبًا هذا الأسبوع');
        $this->get(route('store.mcp-preview', [$this->store->slug, $res['change_id']]))->assertForbidden(); // بلا توقيع

        // تعديل ثانٍ يبني على المعلّق، والصفحة الجديدة تُعاين قبل إنشائها
        $this->tool($token, 'update_store_design', ['design' => ['announce_close' => true]]);
        $page = $this->tool($token, 'save_page', ['title' => 'العروض', 'blocks' => [['type' => 'cta', 'title' => 'خصم الشتاء']]])['data'];
        $this->assertNull($page['page_id']);
        $this->get($page['preview_url'])->assertOk()->assertSee('خصم الشتاء');

        $this->actingAs($this->owner)->get(route('ai-assistants.index'))->assertOk()->assertSee('بانتظار موافقتك')->assertSee('اعتماد ونشر');
        $second = McpChange::where('tool', 'update_store_design')->latest('id')->firstOrFail();
        $this->post(route('ai-assistants.changes', $second), ['action' => 'approve'])->assertRedirect();
        $d = $this->store->fresh()->designed('desktop');
        $this->assertTrue($d['announce_close']);
        $this->assertSame('الأكثر طلبًا هذا الأسبوع', $d['announcements'][0]['text']);
        $pageChange = McpChange::where('tool', 'save_page')->firstOrFail();
        $this->post(route('ai-assistants.changes', $pageChange), ['action' => 'reject'])->assertRedirect();
        $this->assertSame(0, $this->store->pages()->where('title', 'العروض')->count());
        $this->post(route('ai-assistants.changes', $pageChange), ['action' => 'approve'])->assertSessionHas('error');
    }
}
