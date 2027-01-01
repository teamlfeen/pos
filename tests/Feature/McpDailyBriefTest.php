<?php

namespace Tests\Feature;

use App\Mcp\Access;
use App\Mcp\Explain;
use App\Mcp\Tools;
use App\Models\CashRegister;
use App\Models\McpChange;
use App\Models\McpGrant;
use App\Models\MerchantReminder;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-3627: ملخص يوم التاجر وأولوياته من بيانات منشأته فقط، وبحسب صلاحية الربط */
class McpDailyBriefTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
    }

    private function connect(User $user, string $template = 'full'): array
    {
        $client = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's'];
        $location = $this->actingAs($user)->post('/oauth/authorize', $params + ['decision' => 'approve', 'template' => $template, 'needs_approval' => 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $token = $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier])->assertOk()->json('access_token');

        return [$token, McpGrant::latest('id')->first()];
    }

    private function brief(string $token): array
    {
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'daily_brief', 'arguments' => []]])->assertOk();
        $this->assertFalse($res->json('result.isError'), (string) $res->json('result.content.0.text'));

        return json_decode($res->json('result.content.0.text'), true);
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])->assertOk();

        return ['error' => (bool) $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true)];
    }

    private function names(string $token): array
    {
        return collect($this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'))->pluck('name')->all();
    }

    private function setAccess(McpGrant $grant, array $modes): void
    {
        $this->actingAs($this->owner)->put(route('ai-assistants.update', $grant), ['access' => $modes + array_fill_keys(array_keys(Access::SECTIONS), 'off'), 'unlocks' => []])->assertSessionHas('status');
        auth()->logout();
    }

    /** صنف نفد (حد إعادة الطلب 5) في أول موقع للمنشأة، وكميته أقل من كل كميات المنشأة فيبقى ضمن أول 10 نواقص مهما كانت البيانات التجريبية */
    private function outOfStock(int $establishmentId, string $name): Product
    {
        $levels = DB::table('stock_levels as s')->join('products as p', 'p.id', '=', 's.product_id')->where('p.establishment_id', $establishmentId);
        $row = (clone $levels)->whereNull('p.deleted_at')->where('p.type', 'stock')->where('p.is_active', true)->where('p.name', 'not like', 'صنف %')->select('s.location_id', 's.product_id')->first();
        $quantity = min(0, (float) (clone $levels)->min('s.quantity') - 1);
        DB::table('stock_levels')->where(['location_id' => $row->location_id, 'product_id' => $row->product_id])->update(['quantity' => $quantity, 'reorder_level' => 5]);
        Product::withTemplates()->whereKey($row->product_id)->update(['name' => $name]);

        return Product::withTemplates()->find($row->product_id);
    }

    public function test_brief_ranks_todays_priorities_from_real_data_without_customer_details(): void
    {
        [$token, $grant] = $this->connect($this->owner);
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('branch', fn ($b) => $b->where('establishment_id', $est))->firstOrFail();
        $store = OnlineStore::create(['establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id, 'stock_source' => 'location',
            'slug' => 'brief-shop', 'name' => 'متجر الملخص', 'is_active' => true, 'pickup' => true, 'delivery' => false, 'require_login' => false]);
        $customer = Party::create(['establishment_id' => $est, 'kind' => 'individual', 'code' => 'C-BRF', 'is_customer' => true, 'name' => 'عميل سري جدًا', 'phone' => '0501112233']);
        $order = OnlineOrder::create(['establishment_id' => $est, 'online_store_id' => $store->id, 'branch_id' => $store->branch_id, 'location_id' => $store->location_id,
            'party_id' => $customer->id, 'number' => 'W-BRIEF-1', 'customer_name' => $customer->name, 'customer_phone' => $customer->phone, 'fulfilment' => 'pickup',
            'status' => 'new', 'subtotal' => 80, 'total' => 80]);
        $order->forceFill(['created_at' => now()->subMinutes(40)])->save();
        $this->outOfStock($est, 'صنف نافد للملخص');
        Promotion::create(['establishment_id' => $est, 'name' => 'عرض ينتهي قريبًا', 'type' => 'percent', 'value' => 10, 'is_active' => true, 'scope' => 'all', 'ends_at' => now()->addDay()]);

        $brief = $this->brief($token);
        $this->assertSame(now(config('app.display_timezone'))->toDateString(), $brief['date']);
        $this->assertArrayHasKey('yesterday_same_time', $brief['sales']);
        $this->assertSame('W-BRIEF-1', $brief['orders']['new'][0]['number']);
        $this->assertGreaterThanOrEqual(40, $brief['orders']['oldest_new_waiting_minutes']);
        $this->assertGreaterThanOrEqual(1, $brief['stock']['out']);
        $this->assertContains('صنف نافد للملخص', array_column($brief['stock']['items'], 'name'));
        $this->assertContains('عرض ينتهي قريبًا', array_column($brief['promotions']['ending_soon'], 'name'));
        $json = json_encode($brief, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('عميل سري جدًا', $json);
        $this->assertStringNotContainsString('0501112233', $json);

        // الترتيب: طلب جديد متأخر ← صنف نفد ← … ← عرض ينتهي، ولكل بند أداة متاحة لهذا الربط
        $tools = array_column($brief['priorities'], 'tool');
        $this->assertSame('update_order_status', $tools[0]);
        $this->assertSame('high', $brief['priorities'][0]['urgency']);
        $this->assertSame('get_stock', $tools[1]);
        $this->assertSame('save_promotion', end($tools));
    }

    public function test_sections_follow_the_connection_access_and_pending_changes_show_up(): void
    {
        [$token, $grant] = $this->connect($this->owner);
        $this->setAccess($grant, ['dashboard' => 'read', 'promotions' => 'approve']);
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'save_promotion', 'arguments' => ['name' => 'عرض بانتظار الموافقة', 'type' => 'percent', 'value' => 5, 'scope' => 'all']]])->assertOk();
        $this->assertSame('pending', json_decode($res->json('result.content.0.text'), true)['status'] ?? null);

        $brief = $this->brief($token);
        $this->assertArrayNotHasKey('orders', $brief);
        $this->assertArrayNotHasKey('stock', $brief);
        $this->assertArrayHasKey('promotions', $brief);
        $this->assertSame(1, $brief['approvals']['pending']);
        $this->assertContains('list_changes', array_column($brief['priorities'], 'tool'));

        // بلا قسم لوحة التحكم لا تظهر الأداة أصلًا
        $this->setAccess($grant, ['catalog' => 'read']);
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'daily_brief', 'arguments' => []]]);
        $this->assertTrue($res->json('result.isError'));
    }

    public function test_two_merchants_each_see_only_their_own_day(): void
    {
        $other = User::where('email', 'restaurant@lfeen.test')->firstOrFail();
        $this->assertNotSame($this->owner->establishment_id, $other->establishment_id);
        [$mine] = $this->connect($this->owner);
        [$theirs] = $this->connect($other);
        $this->outOfStock($other->establishment_id, 'خامة المطعم النافدة');
        Promotion::create(['establishment_id' => $other->establishment_id, 'name' => 'عرض المطعم الخاص', 'type' => 'percent', 'value' => 10, 'is_active' => true, 'scope' => 'all', 'ends_at' => now()->addDay()]);

        $their = json_encode($this->brief($theirs), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('خامة المطعم النافدة', $their);
        $this->assertStringContainsString('عرض المطعم الخاص', $their);
        $own = json_encode($this->brief($mine), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('خامة المطعم النافدة', $own);
        $this->assertStringNotContainsString('عرض المطعم الخاص', $own);
    }

    public function test_reminders_are_created_done_undone_and_deleted_through_the_change_log(): void
    {
        [$token] = $this->connect($this->owner);
        $tz = config('app.display_timezone');
        $dry = $this->tool($token, 'save_reminder', ['title' => 'اطلب الحليب', 'due_at' => now($tz)->addDay()->format('Y-m-d').' 09:30', 'dry_run' => true]);
        $this->assertTrue($dry['data']['dry_run']);
        $this->assertSame(0, MerchantReminder::count());

        $made = $this->tool($token, 'save_reminder', ['title' => 'اطلب الحليب', 'notes' => 'من المورد المعتاد', 'due_at' => now($tz)->addDay()->format('Y-m-d').' 09:30', 'priority' => 'high'])['data'];
        $this->assertSame('applied', $made['status']);
        $this->assertSame(now($tz)->addDay()->format('Y-m-d').' 09:30', $made['reminder']['due_at']);
        $id = $made['reminder']['id'];
        $this->assertSame([$id], array_column($this->tool($token, 'list_reminders')['data']['reminders'], 'id'));

        $done = $this->tool($token, 'save_reminder', ['reminder' => $id, 'done' => true])['data'];
        $this->assertNotNull(MerchantReminder::where('public_id', $id)->value('done_at'));
        $this->assertSame([], $this->tool($token, 'list_reminders')['data']['reminders']);
        $this->assertSame([$id], array_column($this->tool($token, 'list_reminders', ['status' => 'done'])['data']['reminders'], 'id'));
        $this->assertFalse($this->tool($token, 'undo_change', ['change' => $done['change_id']])['error']);
        $this->assertNull(MerchantReminder::where('public_id', $id)->value('done_at'));

        $gone = $this->tool($token, 'save_reminder', ['reminder' => $id, 'delete' => true])['data'];
        $this->assertSame(0, MerchantReminder::count());
        $u = $this->tool($token, 'undo_change', ['change' => $gone['change_id']]); $this->assertFalse($u['error'], json_encode($u, JSON_UNESCAPED_UNICODE));
        $back = MerchantReminder::where('public_id', $id)->firstOrFail();
        $this->assertSame('اطلب الحليب', $back->title);
        $this->assertSame('high', $back->priority);

        $fresh = $this->tool($token, 'save_reminder', ['title' => 'تذكير عابر'])['data'];
        $this->assertFalse($this->tool($token, 'undo_change', ['change' => $fresh['change_id']])['error']); // التراجع عن الإنشاء يحذفه
        $this->assertFalse(MerchantReminder::where('title', 'تذكير عابر')->exists());
        $this->assertTrue($this->tool($token, 'save_reminder', ['title' => ''])['error']);
    }

    public function test_reminders_follow_access_and_overdue_ones_lead_the_day(): void
    {
        [$token, $grant] = $this->connect($this->owner);
        $this->setAccess($grant, ['dashboard' => 'approve']);
        $pending = $this->tool($token, 'save_reminder', ['title' => 'بانتظار الموافقة'])['data'];
        $this->assertSame('pending', $pending['status']);
        $this->assertSame(0, MerchantReminder::count());
        $this->actingAs($this->owner)->post(route('ai-assistants.changes', McpChange::where('public_id', $pending['change_id'])->first()), ['action' => 'approve'])->assertRedirect();
        auth()->logout();
        $this->assertSame(1, MerchantReminder::count());

        $this->setAccess($grant, ['dashboard' => 'read']);
        $this->assertContains('list_reminders', $this->names($token));
        $this->assertNotContains('save_reminder', $this->names($token));

        $est = $this->owner->establishment_id;
        MerchantReminder::create(['establishment_id' => $est, 'title' => 'جدّد السجل التجاري', 'due_at' => now()->subHours(3), 'priority' => 'high']);
        MerchantReminder::create(['establishment_id' => $est, 'title' => 'اتصل بالمورد', 'due_at' => now(config('app.display_timezone'))->endOfDay()->subMinute(), 'priority' => 'medium']);
        MerchantReminder::create(['establishment_id' => $est, 'title' => 'منجز من قبل', 'due_at' => now()->subDay(), 'done_at' => now()]);
        $brief = $this->brief($token);
        $this->assertSame(['جدّد السجل التجاري'], array_column($brief['reminders']['overdue'], 'title'));
        $this->assertSame(['اتصل بالمورد'], array_column($brief['reminders']['today'], 'title'));
        $this->assertSame('جدّد السجل التجاري', $brief['priorities'][0]['title']);
        $this->assertSame('high', $brief['priorities'][0]['urgency']);
        $this->assertNull($brief['priorities'][0]['tool']); // القراءة فقط: لا أداة تعديل لهذا الربط

        // تذكيرات منشأة أخرى لا تظهر ولا تُعدَّل
        $other = User::where('email', 'restaurant@lfeen.test')->firstOrFail();
        $foreign = MerchantReminder::create(['establishment_id' => $other->establishment_id, 'title' => 'تذكير المطعم الخاص', 'due_at' => now()->subHour()]);
        $this->assertStringNotContainsString('تذكير المطعم الخاص', json_encode($this->brief($token), JSON_UNESCAPED_UNICODE));
        $this->setAccess($grant, ['dashboard' => 'write']);
        $this->assertTrue($this->tool($token, 'save_reminder', ['reminder' => $foreign->public_id, 'done' => true])['error']);
        $this->assertNull($foreign->fresh()->done_at);
    }

    public function test_a_date_only_reminder_lasts_the_whole_day_and_many_overdue_ones_fold_into_one_priority(): void
    {
        [$token, $grant] = $this->connect($this->owner);
        $this->setAccess($grant, ['dashboard' => 'write']);
        $tz = config('app.display_timezone');
        $made = $this->tool($token, 'save_reminder', ['title' => 'جرد الثلاجة', 'due_at' => now($tz)->toDateString()])['data'];
        $this->assertSame(now($tz)->toDateString(), $made['reminder']['due_at']);
        $this->assertTrue($made['reminder']['all_day']);
        $this->assertFalse($made['reminder']['overdue']);
        $brief = $this->brief($token);
        $this->assertSame([], $brief['reminders']['overdue']);
        $this->assertSame(['جرد الثلاجة'], array_column($brief['reminders']['today'], 'title'));

        // بعد انقضاء يومه فقط يصير متأخرًا
        $est = $this->owner->establishment_id;
        MerchantReminder::create(['establishment_id' => $est, 'title' => 'تذكير الأمس', 'due_at' => now($tz)->subDay()->endOfDay()]);
        $this->assertSame(['تذكير الأمس'], array_column($this->brief($token)['reminders']['overdue'], 'title'));
        MerchantReminder::where('title', 'تذكير الأمس')->delete();

        foreach (range(1, 5) as $i) {
            MerchantReminder::create(['establishment_id' => $est, 'title' => "متأخر $i", 'due_at' => now()->subHours(10 - $i)]);
        }
        $brief = $this->brief($token);
        $this->assertCount(5, $brief['reminders']['overdue']);
        $titles = array_column($brief['priorities'], 'title');
        $this->assertSame(['متأخر 1', 'متأخر 2', 'متأخر 3', 'تذكيرات متأخرة أخرى'], array_slice($titles, 0, 4));
        $this->assertNotContains('متأخر 4', $titles);
        $this->assertSame('list_reminders', $brief['priorities'][3]['tool']);
    }

    public function test_stock_shortages_skip_deleted_inactive_and_service_products_like_the_dashboard_alert(): void
    {
        [$token] = $this->connect($this->owner);
        $est = $this->owner->establishment_id;
        $gone = $this->outOfStock($est, 'صنف محذوف نافد');
        $gone->delete();
        $this->outOfStock($est, 'صنف موقوف نافد')->forceFill(['is_active' => false])->save();
        $this->outOfStock($est, 'صنف نافد فعلًا');
        $brief = $this->brief($token);
        $names = array_column($brief['stock']['items'], 'name');
        $this->assertContains('صنف نافد فعلًا', $names);
        $this->assertNotContains('صنف محذوف نافد', $names);
        $this->assertNotContains('صنف موقوف نافد', $names);
        $json = json_encode($brief, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('صنف محذوف نافد', $json);
    }

    public function test_explain_answers_from_fixed_texts_and_offers_only_the_tools_this_connection_has(): void
    {
        foreach (Explain::TOPICS as $key => [$title, $route, $text, $tools]) {
            $this->assertTrue(\Illuminate\Support\Facades\Route::has($route), $key.': '.$route);
            $this->assertSame([], array_diff($tools, array_keys(Tools::definitions())), $key);
            $this->assertNotSame($text, __($text, [], 'en'), $key.' بلا ترجمة');
        }
        [$token, $grant] = $this->connect($this->owner);
        $this->assertCount(count(Explain::TOPICS), $this->tool($token, 'explain')['data']['topics']);
        $inv = $this->tool($token, 'explain', ['topic' => 'inventory'])['data'];
        $this->assertSame(route('products'), $inv['screen']);
        $this->assertSame(['get_stock', 'set_reorder_levels', 'adjust_stock'], $inv['tools']);
        $this->assertTrue($this->tool($token, 'explain', ['topic' => 'nope'])['error']);

        // ربط بقسم واحد للقراءة يرى explain، ولا تُقترح عليه أدوات لا يملكها
        $this->setAccess($grant, ['catalog' => 'read']);
        $this->assertContains('explain', $this->names($token));
        $this->assertSame([], $this->tool($token, 'explain', ['topic' => 'inventory'])['data']['tools']);
    }
}
