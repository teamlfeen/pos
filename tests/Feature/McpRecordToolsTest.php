<?php

namespace Tests\Feature;

use App\Mcp\Access;
use App\Models\Location;
use App\Models\McpChange;
use App\Models\McpGrant;
use App\Models\Party;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\PartyPhones;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-3632: المساعد يضيف العملاء والموردين ويجرد الرصيد وينشئ عروض الأسعار — بمعاينة وموافقة وتراجع */
class McpRecordToolsTest extends TestCase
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

    private function connect(string $template = 'full'): array
    {
        $client = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's'];
        $location = $this->actingAs($this->owner)->post('/oauth/authorize', $params + ['decision' => 'approve', 'template' => $template, 'needs_approval' => 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $token = $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier])->assertOk()->json('access_token');

        return [$token, McpGrant::latest('id')->first()];
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])->assertOk();

        return ['error' => (bool) $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true)];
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
    }

    private function stocked(): Product
    {
        return Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->whereNull('parent_id')->where('has_variants', false)->firstOrFail();
    }

    private function location(): Location
    {
        return Location::whereIn('branch_id', $this->owner->branchIds())->where('is_active', true)->orderBy('id')->firstOrFail();
    }

    private function level(Location $loc, Product $p): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $loc->id, 'product_id' => $p->id])->value('quantity');
    }

    public function test_customer_needs_the_customer_data_lock_and_is_removed_on_undo(): void
    {
        [$token, $grant] = $this->connect('full');
        $this->assertNotContains('save_customer', $this->names($token));
        $this->assertContains('save_supplier', $this->names($token));
        $this->assertTrue($this->tool($token, 'save_customer', ['customer_name' => 'عميل'])['error']);

        $this->setAccess($grant, ['customers' => 'write'], ['customers', 'business_ids']);
        $this->assertContains('save_customer', $this->names($token));
        $count = Party::count();
        $dry = $this->ok($token, 'save_customer', ['customer_name' => 'شركة الأفق', 'kind' => 'company', 'customer_phone' => '0551234599', 'vat_number' => '300000000000003', 'dry_run' => true]);
        $this->assertSame('شركة الأفق', $dry['party']['customer_name']);
        $this->assertSame($count, Party::count());

        $res = $this->ok($token, 'save_customer', ['customer_name' => 'شركة الأفق', 'kind' => 'company', 'customer_phone' => '0551234599', 'customer_email' => 'ofq@example.com', 'vat_number' => '300000000000003', 'credit_limit' => 5000]);
        $party = Party::where('establishment_id', $this->owner->establishment_id)->where('name', 'شركة الأفق')->firstOrFail();
        $this->assertTrue((bool) $party->is_customer);
        $this->assertFalse((bool) $party->is_supplier);
        $this->assertSame('company', $party->kind);
        $this->assertStringStartsWith('C-', $party->code);
        $this->assertSame($party->code, $res['party']['code']);
        $this->assertEquals(5000, (float) $party->credit_limit);

        // الجوال لا يتكرر بين طرفين
        $dup = $this->tool($token, 'save_customer', ['customer_name' => 'آخر', 'customer_phone' => '+966551234599']);
        $this->assertTrue($dup['error']);

        $this->ok($token, 'undo_change', ['change' => $res['change_id']]);
        $this->assertSoftDeleted($party);

        // طرف له رصيد بعد إضافته لا يُحذف بالتراجع
        $res = $this->ok($token, 'save_customer', ['customer_name' => 'عميل آجل']);
        Party::where('name', 'عميل آجل')->update(['balance' => 50]);
        $this->assertTrue($this->tool($token, 'undo_change', ['change' => $res['change_id']])['error']);
        $this->assertNotSoftDeleted(Party::where('name', 'عميل آجل')->first());
    }

    public function test_supplier_is_added_with_its_contact(): void
    {
        [$token] = $this->connect('full');
        $res = $this->ok($token, 'save_supplier', ['name' => 'مؤسسة التوريد', 'phone' => '0559876501', 'email' => 'po@supply.test', 'payment_terms_days' => 30]);
        $s = Party::where('establishment_id', $this->owner->establishment_id)->where('name', 'مؤسسة التوريد')->firstOrFail();
        $this->assertTrue((bool) $s->is_supplier);
        $this->assertFalse((bool) $s->is_customer);
        $this->assertStringStartsWith('S-', $s->code);
        $this->assertSame('مؤسسة التوريد', $res['party']['name']);
        $this->assertSame(PartyPhones::normalize('0559876501'), $s->phone);
        $this->assertSame(30, (int) $s->payment_terms_days);
        $this->assertContains('مؤسسة التوريد', collect($this->ok($token, 'list_suppliers', ['search' => 'التوريد'])['suppliers'])->pluck('name')->all());

        // يُستعمل مباشرة في أمر شراء
        $this->ok($token, 'save_purchase_order', ['supplier' => $s->public_id, 'items' => [['product' => $this->stocked()->public_id, 'quantity' => 2]], 'dry_run' => true]);
        $this->assertTrue($this->tool($token, 'save_supplier', ['name' => ''])['error']);
    }

    public function test_adjust_stock_posts_the_difference_and_undo_reverses_it(): void
    {
        [$token] = $this->connect('full');
        $p = $this->stocked();
        $loc = $this->location();
        $before = $this->level($loc, $p);
        $target = $before + 7;

        $dry = $this->ok($token, 'adjust_stock', ['items' => [['product' => $p->public_id, 'location' => $loc->public_id, 'counted' => $target]], 'dry_run' => true]);
        $this->assertEquals(7, $dry['items'][0]['difference']);
        $this->assertEquals($before, $this->level($loc, $p));

        $res = $this->ok($token, 'adjust_stock', ['items' => [['product' => $p->public_id, 'location' => $loc->public_id, 'counted' => $target]]]);
        $this->assertEquals($target, $this->level($loc, $p));
        $this->assertTrue(StockMovement::where('product_id', $p->id)->where('location_id', $loc->id)->where('reason', 'adjustment')->exists());
        $this->assertEquals(7, McpChange::where('public_id', $res['change_id'])->first()->after['items'][0]['applied']);

        // بيع بعد الجرد يبقى: التراجع يعكس الفرق نفسه لا الرصيد القديم
        DB::table('stock_levels')->where(['location_id' => $loc->id, 'product_id' => $p->id])->decrement('quantity', 2);
        $this->ok($token, 'undo_change', ['change' => $res['change_id']]);
        $this->assertEquals($before - 2, $this->level($loc, $p));

        $this->assertTrue($this->tool($token, 'adjust_stock', ['items' => [['product' => $p->public_id, 'location' => 'nope', 'counted' => 1]]])['error']);
        $this->assertTrue($this->tool($token, 'adjust_stock', ['items' => [['product' => $p->public_id, 'location' => $loc->public_id, 'counted' => -1]]])['error']);
    }

    public function test_adjust_stock_waits_for_approval(): void
    {
        [$token, $grant] = $this->connect('full');
        $this->setAccess($grant, ['inventory' => 'approve', 'catalog' => 'read']);
        $p = $this->stocked();
        $loc = $this->location();
        $before = $this->level($loc, $p);
        $res = $this->ok($token, 'adjust_stock', ['items' => [['product' => $p->public_id, 'location' => $loc->public_id, 'counted' => $before + 3]]]);
        $this->assertSame('pending', $res['status']);
        $this->assertEquals($before, $this->level($loc, $p));

        $this->actingAs($this->owner)->post(route('ai-assistants.changes', McpChange::where('public_id', $res['change_id'])->first()), ['action' => 'approve'])->assertSessionMissing('error');
        $this->assertEquals($before + 3, $this->level($loc, $p));
    }

    public function test_quotation_is_priced_by_the_service_and_cancelled_on_undo(): void
    {
        [$token] = $this->connect('full');
        $customer = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->firstOrFail();
        $p = $this->stocked();
        $count = Quotation::count();

        $dry = $this->ok($token, 'save_quotation', ['customer' => $customer->code, 'items' => [['product' => $p->public_id, 'quantity' => 3, 'price' => 10]], 'dry_run' => true]);
        $this->assertEquals(30, $dry['total']); // السعر المرسل شامل الضريبة كسعر النظام
        $this->assertSame($count, Quotation::count());

        $res = $this->ok($token, 'save_quotation', ['customer' => $customer->code, 'items' => [['product' => $p->public_id, 'quantity' => 3, 'price' => 10]], 'valid_until' => now()->addDays(7)->toDateString(), 'notes' => 'شامل التوصيل']);
        $q = Quotation::latest('id')->firstOrFail();
        $this->assertSame('draft', $q->status);
        $this->assertSame($customer->id, $q->party_id);
        $this->assertSame($res['quotation']['number'], $q->number);
        $this->assertEquals($dry['total'], (float) $q->total);
        $this->assertContains($q->number, collect($this->ok($token, 'list_quotations')['quotations'])->pluck('number')->all());

        $this->ok($token, 'undo_change', ['change' => $res['change_id']]);
        $this->assertSame('cancelled', $q->fresh()->status);

        // اسم مشترٍ غير مسجل من بيانات العملاء: مقفل حتى يفتحه المالك
        $this->assertTrue($this->tool($token, 'save_quotation', ['customer_name' => 'زائر', 'items' => [['product' => $p->public_id, 'quantity' => 1]]])['error']);
        $this->assertTrue($this->tool($token, 'save_quotation', ['items' => [['product' => $p->public_id, 'quantity' => 1]]])['error']);
    }
}
