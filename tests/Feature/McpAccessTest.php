<?php

namespace Tests\Feature;

use App\Jobs\RefreshLoyaltyCards;
use App\Mcp\Access;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Employee;
use App\Models\Location;
use App\Models\McpCall;
use App\Models\McpChange;
use App\Models\McpClient;
use App\Models\McpGrant;
use App\Models\OnlineStore;
use App\Models\OnlineStoreZone;
use App\Models\Party;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Role;
use App\Models\User;
use App\Support\Alerts;
use App\Wallet\CardDesign;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** TAS-2967: صلاحيات المساعد بالأقسام، وأقفال البيانات الحساسة، والإيقاف، وسجل النشاط، وأدوات الأقسام الجديدة */
class McpAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    /** ربط بقالب جاهز من صفحة الموافقة */
    private function connect(string $template = 'full', bool $approval = false): array
    {
        $client = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's'];
        $this->actingAs($this->owner)->get('/oauth/authorize?'.http_build_query($params))->assertOk()->assertSee(__('مدير متجر'));
        $location = $this->post('/oauth/authorize', $params + ['decision' => 'approve', 'template' => $template, 'needs_approval' => $approval ? 1 : 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $token = $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier])->assertOk()->json('access_token');

        return [$token, McpGrant::latest('id')->first()];
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])->assertOk();

        return ['error' => $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true)];
    }

    private function ok(string $token, string $name, array $args = []): array
    {
        $r = $this->tool($token, $name, $args);
        $this->assertFalse($r['error'], $name.': '.json_encode($r['data'], JSON_UNESCAPED_UNICODE));

        return $r['data'];
    }

    private function names(string $token): array
    {
        return collect($this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'))->pluck('name')->all();
    }

    private function setAccess(McpGrant $grant, array $modes, array $unlocks = []): void
    {
        $this->actingAs($this->owner)->put(route('ai-assistants.update', $grant), ['access' => $modes + array_fill_keys(array_keys(Access::SECTIONS), 'off'), 'unlocks' => $unlocks])->assertSessionHas('status');
        auth()->logout();
        $grant->refresh();
    }

    public function test_template_sets_sections_and_keeps_sensitive_data_locked(): void
    {
        [$token, $grant] = $this->connect('read_only');
        $this->assertSame('read_only', $grant->template);
        $this->assertSame(array_fill_keys(array_keys(Access::SECTIONS), 'read'), $grant->modes()); // MySQL يعيد ترتيب مفاتيح JSON
        $this->assertSame([], $grant->unlocks);
        $names = $this->names($token);
        foreach (['list_reports', 'get_stock', 'list_promotions', 'list_branches', 'list_roles', 'get_business_settings', 'get_menu_design'] as $read) {
            $this->assertContains($read, $names);
        }
        foreach (['update_prices', 'save_promotion', 'update_store_design', 'undo_change', 'list_vehicle_leads'] as $hidden) {
            $this->assertNotContains($hidden, $names);
        }
        // الكتابة مرفوضة ومسجلة
        $r = $this->tool($token, 'update_prices', ['items' => []]);
        $this->assertTrue($r['error']);
        $this->assertSame('denied', McpCall::latest('id')->first()->outcome);
    }

    public function test_designer_template_and_needs_approval_turns_writes_into_approve(): void
    {
        [, $grant] = $this->connect('designer', true);
        $this->assertSame('approve', $grant->mode('store'));
        $this->assertSame('approve', $grant->mode('menu'));
        $this->assertSame('read', $grant->mode('catalog'));
        $this->assertSame('off', $grant->mode('orders'));
        $this->assertTrue($grant->allows('store.design'));
        $this->assertFalse($grant->allows('products.write'));
    }

    public function test_hidden_section_hides_its_tools_and_read_only_blocks_writes(): void
    {
        [$token, $grant] = $this->connect('full');
        $this->setAccess($grant, ['catalog' => 'read', 'dashboard' => 'read']);
        $names = $this->names($token);
        $this->assertContains('list_products', $names);
        $this->assertNotContains('save_product', $names);
        $this->assertNotContains('list_branches', $names);
        $this->assertNotContains('get_store_design', $names);
        $this->assertNotContains('undo_change', $names); // لا قسم للتعديل
        $this->assertTrue($this->tool($token, 'list_branches')['error']);
        $this->assertTrue($this->tool($token, 'save_product', ['name' => 'x', 'price' => 1])['error']);
    }

    public function test_approve_mode_holds_only_that_section_changes(): void
    {
        [$token, $grant] = $this->connect('full');
        $this->setAccess($grant, ['catalog' => 'approve', 'promotions' => 'write']);
        $p = Product::where('establishment_id', $this->owner->establishment_id)->where('has_variants', false)->whereNull('parent_id')->first();
        $old = (float) $p->price;
        $r = $this->ok($token, 'update_prices', ['items' => [['product' => $p->public_id, 'price' => $old + 5]]]);
        $this->assertSame('pending', $r['status']);
        $this->assertEquals($old, (float) $p->fresh()->price);
        $r = $this->ok($token, 'save_promotion', ['name' => 'خصم الخميس', 'type' => 'percent', 'value' => 10]);
        $this->assertSame('applied', $r['status']);
    }

    public function test_locked_fields_are_masked_in_replies_and_refused_in_inputs(): void
    {
        $est = $this->owner->establishment;
        $est->forceFill(['vat_number' => '300000000000003', 'cr_number' => '7001234567'])->save();
        [$token, $grant] = $this->connect('full');
        $data = $this->ok($token, 'get_business_settings');
        $this->assertSame(__('[محجوب]'), $data['vat_number']);
        $this->assertSame(__('[محجوب]'), $data['cr_number']);
        $this->assertStringNotContainsString('300000000000003', json_encode($data));

        $r = $this->tool($token, 'update_business_settings', ['vat_number' => '311111111111113']);
        $this->assertTrue($r['error']);
        $this->assertSame('locked', McpCall::latest('id')->first()->outcome);
        $this->assertSame('300000000000003', $est->fresh()->vat_number);
        // المدخلات في السجل محجوبة أيضًا
        $this->assertSame(__('[محجوب]'), McpCall::latest('id')->first()->args['vat_number']);

        // المالك يفتح القفل صراحة
        $this->setAccess($grant, $grant->modes(), ['business_ids']);
        $this->assertSame('300000000000003', $this->ok($token, 'get_business_settings')['vat_number']);
        $this->ok($token, 'update_business_settings', ['vat_number' => '311111111111113']);
        $this->assertSame('311111111111113', $est->fresh()->vat_number);
    }

    public function test_secrets_never_unlock_and_only_the_owner_opens_locks(): void
    {
        [, $grant] = $this->connect('full');
        $this->setAccess($grant, $grant->modes(), ['secrets', 'bank']);
        $this->assertSame(['bank'], $grant->unlocks);
        $this->assertFalse($grant->unlocked('secrets'));

        $manager = User::where('email', 'manager@sabeel.test')->first();
        if ($manager && $manager->can('settings') && ! $manager->isOwner()) {
            $this->actingAs($manager)->put(route('ai-assistants.update', $grant), ['access' => $grant->modes(), 'unlocks' => ['customers', 'identity']]);
            $this->assertSame(['bank'], $grant->fresh()->unlocks);
        }
        $this->assertTrue(McpChange::where('target_type', 'access')->where('mcp_grant_id', $grant->id)->exists());
    }

    public function test_pause_all_and_pause_one_stop_every_tool(): void
    {
        [$token, $grant] = $this->connect('read_only');
        $this->actingAs($this->owner)->post(route('ai-assistants.pause'), ['paused' => 1])->assertSessionHas('warning');
        auth()->logout();
        $r = $this->tool($token, 'list_branches');
        $this->assertTrue($r['error']);
        $this->assertSame('paused', McpCall::latest('id')->first()->outcome);
        $this->actingAs($this->owner)->post(route('ai-assistants.pause'), ['paused' => 0]);
        auth()->logout();
        $this->ok($token, 'list_branches');

        $this->actingAs($this->owner)->post(route('ai-assistants.pause-one', $grant), ['paused' => 1]);
        auth()->logout();
        $this->assertTrue($this->tool($token, 'list_branches')['error']);
        $this->assertNotNull($grant->fresh()->paused_at);
    }

    public function test_customers_hide_personal_data_until_unlocked(): void
    {
        $party = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->whereNotNull('phone')->first();
        [$token, $grant] = $this->connect('store_manager');
        $data = $this->ok($token, 'list_customers');
        $this->assertSame('locked', $data['personal_data']);
        $this->assertArrayNotHasKey('phone', $data['customers'][0]);
        $this->assertStringNotContainsString((string) $party->phone, json_encode($data, JSON_UNESCAPED_UNICODE));
        // البحث بالاسم لا يكشف شيئًا والقفل مغلق
        $found = collect($this->ok($token, 'list_customers', ['search' => mb_substr($party->name, 0, 4)])['customers'])->pluck('id');
        $this->assertNotContains($party->public_id, $found);
        $this->assertNotContains('list_vehicle_leads', $this->names($token));

        $this->setAccess($grant, $grant->modes(), ['customers']);
        $one = $this->ok($token, 'get_customer', ['customer' => $party->public_id]);
        $this->assertSame($party->phone, $one['phone']);
    }

    public function test_price_tool_previews_applies_and_undoes(): void
    {
        [$token] = $this->connect('full');
        $p = Product::where('establishment_id', $this->owner->establishment_id)->where('has_variants', false)->whereNull('parent_id')->first();
        $old = round((float) $p->price, 2);
        $dry = $this->ok($token, 'update_prices', ['items' => [['product' => $p->public_id, 'price' => 99.5]], 'dry_run' => true]);
        $this->assertEquals(99.5, $dry['prices'][0]['new']);
        $this->assertEquals($old, (float) $p->fresh()->price);
        $r = $this->ok($token, 'update_prices', ['items' => [['product' => $p->public_id, 'price' => 99.5]]]);
        $this->assertEquals(99.5, (float) $p->fresh()->price);
        $this->ok($token, 'undo_change', ['change' => $r['change_id']]);
        $this->assertEquals($old, (float) $p->fresh()->price);
    }

    public function test_promotion_coupon_create_and_undo(): void
    {
        [$token] = $this->connect('full');
        $r = $this->ok($token, 'save_promotion', ['name' => 'كود الشتاء', 'type' => 'amount', 'value' => 15, 'code' => 'winter-15', 'max_uses' => 50, 'starts_at' => '2026-12-01 00:00', 'ends_at' => '2027-01-01 00:00']);
        $promo = Promotion::where('code', 'WINTER-15')->firstOrFail();
        $this->assertSame(50, $promo->max_uses);
        $this->assertSame('WINTER-15', $r['promotion']['code']);
        $this->assertTrue($this->tool($token, 'save_promotion', ['name' => 'مكرر', 'type' => 'percent', 'value' => 5, 'code' => 'WINTER-15'])['error']);
        $this->assertSame(1, collect($this->ok($token, 'list_promotions', ['coupons' => true])['promotions'])->where('code', 'WINTER-15')->count());
        $this->ok($token, 'undo_change', ['change' => $r['change_id']]);
        $this->assertNull(Promotion::where('code', 'WINTER-15')->first());
    }

    /** TAS-2966: المساعد يقرأ تصميم بطاقة العميل ويعدّله، فتتحدث بطاقات المحافظ، ويتراجع عنه */
    public function test_loyalty_card_design_tools(): void
    {
        Queue::fake();
        [$token] = $this->connect('full');
        $g = $this->ok($token, 'get_loyalty_card_design');
        $this->assertContains('code128', $g['options']['barcode']);
        $this->assertSame('pattern', $g['design']['strip']);

        $this->assertTrue($this->tool($token, 'update_loyalty_card_design', ['design' => ['barcode' => 'pdf417']])['error']);
        $this->assertTrue($this->tool($token, 'update_loyalty_card_design', ['design' => ['logo' => 'wallet-cards/x.png']])['error']);
        $dry = $this->ok($token, 'update_loyalty_card_design', ['design' => ['title' => 'نادي التجربة'], 'dry_run' => true]);
        $this->assertSame('نادي التجربة', $dry['result']['design']['title']);
        $this->assertNull(CardDesign::for($this->owner->establishment->fresh())['title']);

        $r = $this->ok($token, 'update_loyalty_card_design', ['design' => ['template' => 'custom', 'bg' => '#123456', 'bg_style' => 'gradient', 'fields' => ['code', 'points'],
            'places' => ['code' => 'header'], 'labels' => ['points' => ['en' => 'Stars']], 'contacts' => ['website' => 'store.sa'], 'barcode' => 'code128']]);
        $d = CardDesign::for($this->owner->establishment->fresh());
        $this->assertSame(['custom', '#123456', 'gradient', ['code', 'points'], 'header', 'primary', 'Stars', 'https://store.sa', 'code128'],
            [$d['template'], $d['bg'], $d['bg_style'], $d['fields'], $d['places']['code'], $d['places']['points'], $d['labels']['points']['en'], $d['contacts']['website'], $d['barcode']]);
        Queue::assertPushed(RefreshLoyaltyCards::class);
        $this->ok($token, 'undo_change', ['change' => $r['change_id']]);
        $this->assertSame('brand', CardDesign::for($this->owner->establishment->fresh())['template']);
    }

    public function test_settings_tools_for_loyalty_pos_branch_register_and_zone(): void
    {
        [$token] = $this->connect('full');
        $r = $this->ok($token, 'update_loyalty_settings', ['enabled' => true, 'earn_rate' => 2]);
        $this->assertSame(2, (int) $this->owner->establishment->fresh()->settings['loyalty']['earn_rate']);
        $this->ok($token, 'undo_change', ['change' => $r['change_id']]);
        $this->assertNotSame(2, (int) ($this->owner->establishment->fresh()->settings['loyalty']['earn_rate'] ?? 1));

        $dry = $this->ok($token, 'update_pos_settings', ['discount_cap' => 15, 'invoice' => ['footer' => 'شكرًا لزيارتكم'], 'dry_run' => true]);
        $this->assertEquals(15, $dry['result']['policies']['discount_cap']);
        $this->assertNull($this->owner->establishment->fresh()->settings['policies']['discount_cap'] ?? null);
        $this->ok($token, 'update_pos_settings', ['discount_cap' => 15, 'pos' => ['credit' => true]]);
        $this->assertEquals(15, $this->owner->establishment->fresh()->settings['policies']['discount_cap']);
        // البيع بأقل من التكلفة بثلاث قيم (TAS-3045)، والقديم block_below_cost يُترجم إليها
        $this->ok($token, 'update_pos_settings', ['below_cost' => 'warn']);
        $this->assertSame(['warn', false], [$this->owner->establishment->fresh()->settings['below_cost'], $this->owner->establishment->fresh()->settings['block_below_cost']]);
        $this->assertSame('warn', $this->ok($token, 'get_pos_settings')['below_cost']);
        $this->ok($token, 'update_pos_settings', ['block_below_cost' => true]);
        $this->assertSame('block', $this->owner->establishment->fresh()->settings['below_cost']);

        $branches = $this->ok($token, 'list_branches')['branches'];
        $shop = collect($branches)->firstWhere('cloud', false);
        $this->ok($token, 'update_branch', ['branch' => $shop['id'], 'phone' => '0555555555', 'address' => ['city' => 'جدة']]);
        $this->assertSame('جدة', Branch::where('public_id', $shop['id'])->first()->address['city']);
        if ($cloud = collect($branches)->firstWhere('cloud', true)) {
            $this->assertTrue($this->tool($token, 'update_branch', ['branch' => $cloud['id'], 'address' => ['city' => 'جدة']])['error']);
        }
        $reg = collect($branches)->flatMap(fn ($b) => $b['registers'])->first();
        $this->ok($token, 'update_register', ['register' => $reg['id'], 'pos_mode' => 'touch']);
        $this->assertSame('touch', CashRegister::where('public_id', $reg['id'])->value('pos_mode'));

        if ($store = OnlineStore::where('establishment_id', $this->owner->establishment_id)->first()) {
            $z = $this->ok($token, 'save_shipping_zone', ['store' => $store->public_id, 'name' => 'شمال الرياض', 'fee' => 20, 'free_over' => 300]);
            $this->assertSame(1, OnlineStoreZone::where('online_store_id', $store->id)->where('name', 'شمال الرياض')->count());
            $this->ok($token, 'undo_change', ['change' => $z['change_id']]);
            $this->assertSame(0, OnlineStoreZone::where('online_store_id', $store->id)->where('name', 'شمال الرياض')->count());
        }
    }

    public function test_stock_reports_staff_and_roles(): void
    {
        [$token] = $this->connect('full');
        $stock = $this->ok($token, 'get_stock');
        $this->assertNotEmpty($stock['stock']);
        $row = $stock['stock'][0];
        $r = $this->ok($token, 'set_reorder_levels', ['items' => [['product' => $row['product'], 'location' => $row['location'], 'reorder_level' => 7]]]);
        $loc = Location::where('public_id', $row['location'])->value('id');
        $prod = Product::where('public_id', $row['product'])->value('id');
        $this->assertEquals(7, (float) DB::table('stock_levels')->where(['location_id' => $loc, 'product_id' => $prod])->value('reorder_level'));
        $this->ok($token, 'undo_change', ['change' => $r['change_id']]);

        $reports = collect($this->ok($token, 'list_reports')['reports'])->pluck('key');
        $this->assertContains('sales-summary', $reports);
        $this->assertNotContains('sales-by-customer', $reports); // تقرير بأسماء العملاء والقفل مغلق
        $run = $this->ok($token, 'run_report', ['report' => 'sales-by-product', 'from' => now()->subYear()->toDateString(), 'to' => now()->toDateString(), 'limit' => 5]);
        $this->assertNotEmpty($run['columns']);
        $this->assertLessThanOrEqual(5, count($run['rows']));

        Employee::where('establishment_id', $this->owner->establishment_id)->update(['id_number' => '1012345678']);
        $staff = $this->ok($token, 'list_staff');
        $this->assertStringNotContainsString('1012345678', json_encode($staff));

        $this->assertTrue($this->tool($token, 'save_role', ['name' => 'مساعد', 'permissions' => ['sell', 'settings']])['error']);
        $r = $this->ok($token, 'save_role', ['name' => 'مساعد مبيعات', 'permissions' => ['sell'], 'max_discount_percent' => 5]);
        $this->assertSame(['sell'], Role::where('name', 'مساعد مبيعات')->first()->permissions);
        if ($system = Role::where('establishment_id', $this->owner->establishment_id)->where('is_system', true)->first()) {
            $this->assertTrue($this->tool($token, 'save_role', ['role' => $system->public_id, 'permissions' => ['sell']])['error']);
        }
    }

    public function test_legacy_grant_keeps_exact_scopes_until_saved(): void
    {
        $client = $this->postJson('/oauth/register', ['client_name' => 'Old', 'redirect_uris' => [self::REDIRECT]])->json('client_id');
        $grant = McpGrant::create(['establishment_id' => $this->owner->establishment_id, 'user_id' => $this->owner->id, 'mcp_client_id' => McpClient::where('client_id', $client)->value('id'), 'scopes' => ['products.order', 'orders.fulfil']]);
        $this->assertTrue($grant->allows('products.order'));
        $this->assertFalse($grant->allows('products.write')); // لا يتوسع قبل الحفظ
        $this->assertSame('write', $grant->mode('catalog'));
        $this->assertFalse($grant->unlocked('customers'));
        $this->actingAs($this->owner)->get(route('ai-assistants.index'))->assertOk()->assertSee(__('هذا الربط على الصلاحيات القديمة'), false);
    }

    public function test_page_tabs_activity_log_and_alerts(): void
    {
        [$token, $grant] = $this->connect('read_only', true);
        $this->tool($token, 'update_prices', ['items' => []]);
        $this->ok($token, 'list_branches');
        $this->actingAs($this->owner);
        $this->get(route('ai-assistants.index'))->assertOk()->assertSee(__('الصلاحيات والأقفال'))->assertSee(__('بيانات العملاء'))->assertSee(__('إيقاف كل المساعدات فورًا'));
        $this->get(route('ai-assistants.index', ['tab' => 'activity']))->assertOk()->assertSee('list_branches')->assertSee(__('مرفوض: بلا صلاحية'));
        $this->get(route('ai-assistants.index', ['tab' => 'activity', 'outcome' => 'refused']))->assertOk()->assertSee('update_prices')->assertDontSee('<code class="text-xs" dir="ltr">list_branches</code>', false);
        $this->get(route('ai-assistants.index', ['tab' => 'history']))->assertOk();
        $this->withHeader('Accept-Language', 'en');
        Alerts::forget($this->owner);
        $this->assertContains('mcp_refused', collect(Alerts::for($this->owner))->pluck('key')->all());
    }
}
