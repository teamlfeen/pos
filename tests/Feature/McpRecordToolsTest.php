<?php

namespace Tests\Feature;

use App\Mcp\Access;
use App\Models\Location;
use App\Models\McpChange;
use App\Models\McpGrant;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\StockTransfer;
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

    public function test_purchase_order_is_received_in_part_and_returned_on_undo(): void
    {
        [$token] = $this->connect('full');
        $supplier = Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->firstOrFail();
        $p = $this->stocked();
        $this->ok($token, 'save_purchase_order', ['supplier' => $supplier->public_id, 'items' => [['product' => $p->public_id, 'quantity' => 10, 'unit_cost' => 5]]]);
        $po = PurchaseOrder::with('items')->latest('id')->firstOrFail();
        $loc = Location::findOrFail($po->location_id);
        $stock = $this->level($loc, $p);
        $purchases = Purchase::count();

        $dry = $this->ok($token, 'receive_purchase_order', ['order' => $po->number, 'items' => [['product' => $p->public_id, 'quantity' => 4]], 'dry_run' => true]);
        $this->assertEquals(4, $dry['items'][0]['quantity']);
        $this->assertEquals(6, $dry['items'][0]['remaining_after']);
        $this->assertSame($purchases, Purchase::count());
        $this->assertTrue($this->tool($token, 'receive_purchase_order', ['order' => $po->number, 'items' => [['product' => $p->public_id, 'quantity' => 11]]])['error']);

        $res = $this->ok($token, 'receive_purchase_order', ['order' => $po->number, 'items' => [['product' => $p->public_id, 'quantity' => 4]], 'supplier_invoice_number' => 'INV-77']);
        $purchase = Purchase::where('purchase_order_id', $po->id)->where('kind', '!=', 'purchase_return')->firstOrFail();
        $this->assertSame($purchase->number, $res['purchase']['number']);
        $this->assertSame('INV-77', $purchase->supplier_invoice_number);
        $this->assertSame('partial', $po->fresh()->status);
        $this->assertEquals($stock + 4, $this->level($loc, $p));

        // التراجع: مرتجع شراء بالكمية نفسها، والأمر يعود كما كان قبل الاستلام
        $this->ok($token, 'undo_change', ['change' => $res['change_id']]);
        $this->assertEquals($stock, $this->level($loc, $p));
        $this->assertTrue(Purchase::where('original_purchase_id', $purchase->id)->exists());
        $this->assertSame('sent', $po->fresh()->status);
        $this->assertEquals(0, (float) $po->items()->first()->received_quantity);

        // بلا items يُستلم كل الباقي
        $this->ok($token, 'receive_purchase_order', ['order' => $po->number]);
        $this->assertSame('received', $po->fresh()->status);
        $this->assertTrue($this->tool($token, 'receive_purchase_order', ['order' => $po->number])['error']);
    }

    public function test_stock_transfer_moves_between_locations_and_undo_moves_it_back(): void
    {
        [$token] = $this->connect('full');
        $p = $this->stocked();
        $from = $this->location();
        $to = Location::whereIn('branch_id', $this->owner->branchIds())->where('is_active', true)->whereKeyNot($from->id)->orderBy('id')->first()
            ?? Location::create(['branch_id' => $from->branch_id, 'name' => 'مستودع التحويل', 'is_active' => true]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $from->id, 'product_id' => $p->id], ['quantity' => 50]);
        $toBefore = $this->level($to, $p);

        $dry = $this->ok($token, 'transfer_stock', ['from_location' => $from->public_id, 'to_location' => $to->public_id, 'items' => [['product' => $p->public_id, 'quantity' => 5]], 'dry_run' => true]);
        $this->assertEquals(50, $dry['items'][0]['from_before']);
        $this->assertEquals(50, $this->level($from, $p));

        $res = $this->ok($token, 'transfer_stock', ['from_location' => $from->public_id, 'to_location' => $to->public_id, 'items' => [['product' => $p->public_id, 'quantity' => 5]]]);
        $this->assertSame('received', $res['transfer']['status']);
        $this->assertEquals(45, $this->level($from, $p));
        $this->assertEquals($toBefore + 5, $this->level($to, $p));
        $this->ok($token, 'undo_change', ['change' => $res['change_id']]);
        $this->assertEquals(50, $this->level($from, $p));
        $this->assertEquals($toBefore, $this->level($to, $p));

        // مرسل فقط: ينتظر استلام الوجهة، والتراجع يلغيه
        $res = $this->ok($token, 'transfer_stock', ['from_location' => $from->public_id, 'to_location' => $to->public_id, 'items' => [['product' => $p->public_id, 'quantity' => 2]], 'receive' => false]);
        $this->assertSame('sent', $res['transfer']['status']);
        $this->assertEquals(48, $this->level($from, $p));
        $this->ok($token, 'undo_change', ['change' => $res['change_id']]);
        $this->assertSame('cancelled', StockTransfer::where('public_id', $res['transfer']['id'])->value('status'));
        $this->assertEquals(50, $this->level($from, $p));

        $this->assertTrue($this->tool($token, 'transfer_stock', ['from_location' => $from->public_id, 'to_location' => $from->public_id, 'items' => [['product' => $p->public_id, 'quantity' => 1]]])['error']);
    }

    public function test_quotation_moves_through_its_statuses_and_undo_restores_the_previous_one(): void
    {
        [$token] = $this->connect('full');
        $customer = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->firstOrFail();
        $p = $this->stocked();
        $this->ok($token, 'save_quotation', ['customer' => $customer->code, 'items' => [['product' => $p->public_id, 'quantity' => 1, 'price' => 10]], 'valid_until' => now()->addDays(7)->toDateString()]);
        $q = Quotation::latest('id')->firstOrFail();

        $dry = $this->ok($token, 'update_quotation', ['quotation' => $q->number, 'action' => 'accept', 'dry_run' => true]);
        $this->assertSame(['draft', 'accepted'], [$dry['status_before'], $dry['status_after']]);
        $this->assertSame('draft', $q->fresh()->status);

        $sent = $this->ok($token, 'update_quotation', ['quotation' => $q->number, 'action' => 'send']);
        $this->assertSame('sent', $q->fresh()->status);
        $order = $this->ok($token, 'update_quotation', ['quotation' => $q->public_id, 'action' => 'order']);
        $this->assertSame('order_draft', $q->fresh()->status);
        $this->assertNotNull($q->fresh()->order_number);

        $this->ok($token, 'undo_change', ['change' => $order['change_id']]);
        $this->assertSame('sent', $q->fresh()->status);
        $this->assertNull($q->fresh()->order_number);
        // تراجع قديم بعد أن تغيّر العرض يُرفض
        $this->ok($token, 'update_quotation', ['quotation' => $q->number, 'action' => 'reject', 'reason' => 'السعر مرتفع']);
        $this->assertTrue($this->tool($token, 'undo_change', ['change' => $sent['change_id']])['error']);
        $this->assertSame('rejected', $q->fresh()->status);
        $this->assertTrue($this->tool($token, 'update_quotation', ['quotation' => $q->number, 'action' => 'accept'])['error']);
        $this->assertTrue($this->tool($token, 'update_quotation', ['quotation' => $q->number, 'action' => 'fly'])['error']);
    }

    public function test_dry_run_and_submit_reject_what_would_fail_on_approval(): void
    {
        [$token] = $this->connect('full');
        $p = $this->stocked();
        $from = $this->location();
        $to = Location::whereIn('branch_id', $this->owner->branchIds())->where('is_active', true)->whereKeyNot($from->id)->orderBy('id')->first()
            ?? Location::create(['branch_id' => $from->branch_id, 'name' => 'مستودع التحويل', 'is_active' => true]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $from->id, 'product_id' => $p->id], ['quantity' => 17]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $to->id, 'product_id' => $p->id], ['quantity' => 0]);
        $changes = McpChange::count();

        // كمية أكبر من الرصيد: ترفضها المعاينة والإرسال، ولا يُنشأ تعديل ينتظر الموافقة
        $big = ['from_location' => $from->public_id, 'to_location' => $to->public_id, 'items' => [['product' => $p->public_id, 'quantity' => 500]]];
        $this->assertTrue($this->tool($token, 'transfer_stock', $big + ['dry_run' => true])['error']);
        $this->assertTrue($this->tool($token, 'transfer_stock', $big)['error']);
        $this->assertEquals(17, $this->level($from, $p));
        $this->assertSame(0, StockTransfer::count());
        $this->assertSame($changes, McpChange::count());

        $customer = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->firstOrFail();
        $this->ok($token, 'save_quotation', ['customer' => $customer->code, 'items' => [['product' => $p->public_id, 'quantity' => 2, 'price' => 10]], 'valid_until' => now()->addDays(7)->toDateString()]);
        $q = Quotation::latest('id')->firstOrFail();
        $changes = McpChange::count();

        // أمر البيع يحفظ موعد التسليم، والتأكيد من موقع بلا رصيد يُرفض قبل الموافقة
        $this->ok($token, 'update_quotation', ['quotation' => $q->number, 'action' => 'order', 'delivery_on' => now()->addDays(8)->toDateString()]);
        $this->assertSame(now()->addDays(8)->toDateString(), $q->fresh()->delivery_on?->toDateString());
        $changes = McpChange::count();
        $this->assertTrue($this->tool($token, 'update_quotation', ['quotation' => $q->number, 'action' => 'confirm', 'location' => $to->public_id, 'dry_run' => true])['error']);
        $this->assertTrue($this->tool($token, 'update_quotation', ['quotation' => $q->number, 'action' => 'confirm', 'location' => $to->public_id])['error']);
        $this->assertSame('order_draft', $q->fresh()->status);
        $this->assertSame($changes, McpChange::count());

        // عرض ملغى لا يُرسل
        $this->ok($token, 'update_quotation', ['quotation' => $q->number, 'action' => 'cancel', 'reason' => 'اختبار']);
        $changes = McpChange::count();
        $this->assertTrue($this->tool($token, 'update_quotation', ['quotation' => $q->number, 'action' => 'send', 'dry_run' => true])['error']);
        $this->assertTrue($this->tool($token, 'update_quotation', ['quotation' => $q->number, 'action' => 'send'])['error']);
        $this->assertSame($changes, McpChange::count());
        $this->assertSame('cancelled', $q->fresh()->status);
    }

    public function test_list_purchases_shows_the_received_purchase_with_its_supplier(): void
    {
        [$token] = $this->connect('full');
        $supplier = Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->firstOrFail();
        $this->ok($token, 'save_purchase_order', ['supplier' => $supplier->public_id, 'items' => [['product' => $this->stocked()->public_id, 'quantity' => 3, 'unit_cost' => 5]]]);
        $res = $this->ok($token, 'receive_purchase_order', ['order' => PurchaseOrder::latest('id')->value('number')]);

        $row = collect($this->ok($token, 'list_purchases')['purchases'])->firstWhere('number', $res['purchase']['number']);
        $this->assertNotNull($row, json_encode($this->ok($token, 'list_purchases'), JSON_UNESCAPED_UNICODE));
        $this->assertSame($supplier->public_id, $row['supplier']['id']);
    }

    public function test_new_tools_follow_sections_and_permissions(): void
    {
        [$token, $grant] = $this->connect('full');
        foreach (['receive_purchase_order', 'transfer_stock', 'update_quotation'] as $tool) {
            $this->assertContains($tool, $this->names($token));
        }
        $this->setAccess($grant, ['purchases' => 'read', 'inventory' => 'read', 'accounting' => 'read']);
        $this->assertEmpty(array_intersect(['receive_purchase_order', 'transfer_stock', 'update_quotation'], $this->names($token)));
    }
}

