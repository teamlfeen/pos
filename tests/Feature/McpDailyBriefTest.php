<?php

namespace Tests\Feature;

use App\Mcp\Access;
use App\Models\CashRegister;
use App\Models\McpGrant;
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
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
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

    private function setAccess(McpGrant $grant, array $modes): void
    {
        $this->actingAs($this->owner)->put(route('ai-assistants.update', $grant), ['access' => $modes + array_fill_keys(array_keys(Access::SECTIONS), 'off'), 'unlocks' => []])->assertSessionHas('status');
        auth()->logout();
    }

    /** صنف نفد (الكمية صفر وحد إعادة الطلب 5) في أول موقع للمنشأة */
    private function outOfStock(int $establishmentId, string $name): Product
    {
        $row = DB::table('stock_levels as s')->join('products as p', 'p.id', '=', 's.product_id')->where('p.establishment_id', $establishmentId)->select('s.location_id', 's.product_id')->first();
        DB::table('stock_levels')->where(['location_id' => $row->location_id, 'product_id' => $row->product_id])->update(['quantity' => 0, 'reorder_level' => 5]);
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
        $other = User::where('email', 'restaurant@sabeel.test')->firstOrFail();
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
}
