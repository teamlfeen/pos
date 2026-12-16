<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\InvoiceRequest;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\SerialNumber;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\ReturnService;
use App\Services\StockTransferService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SerialNumbersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $supplier;

    private Product $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->supplier = Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->first();
        $this->actingAs($this->owner)->post(route('products.store'), [
            'name' => 'جوال اختبار 128', 'sku' => 'PH-T', 'type' => 'stock', 'unit' => 'حبة', 'price' => 1000, 'cost' => 700, 'is_active' => 1, 'track_serials' => 1,
        ])->assertSessionHasNoErrors();
        $this->phone = Product::where('sku', 'PH-T')->firstOrFail();
    }

    private function receive(string $serials, int $qty): Purchase
    {
        return app(PurchaseService::class)->create(['party_id' => $this->supplier->id, 'location_id' => $this->register->location_id,
            'items' => [['product_id' => $this->phone->id, 'quantity' => $qty, 'unit_cost' => 700, 'serials' => $serials]]], $this->owner);
    }

    private function sell(array $serials, float $qty, ?int $party = null)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $party,
            'items' => [['product_id' => $this->phone->id, 'quantity' => $qty, 'serials' => $serials]],
            'payments' => [['method' => 'cash', 'amount' => $qty * 1000]],
        ]);
    }

    private function sn(string $serial): SerialNumber
    {
        return SerialNumber::where('serial', $serial)->firstOrFail();
    }

    public function test_purchase_registers_each_serial_and_rejects_wrong_count_or_duplicates(): void
    {
        $this->assertTrue($this->phone->track_serials);
        $this->expectsValidation(fn () => $this->receive('A1', 2), 'items'); // رقم واحد لقطعتين
        $p = $this->receive("a1\n A2, a3", 3);
        $this->assertSame(['A1', 'A2', 'A3'], $p->items->first()->serials);
        $s = $this->sn('A2');
        $this->assertSame(['in_stock', $this->register->location_id, $p->id, $this->supplier->id], [$s->status, $s->location_id, $s->purchase_id, $s->supplier_id]);
        $this->assertEqualsWithDelta(700, (float) $s->cost, 0.001);
        // نفس الرقم وهو في المخزون = مرفوض
        $this->expectsValidation(fn () => $this->receive('A3', 1), 'items');
        $this->assertSame(1, SerialNumber::where('serial', 'A3')->count());
    }

    public function test_sale_return_and_resale_track_the_exact_piece(): void
    {
        $this->receive("S1\nS2\nS3", 3);
        $customer = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->first();

        // رقم مو موجود أو من صنف ثاني = مرفوض
        $this->sell(['ZZZ'], 1)->assertStatus(422);
        $this->sell(['S2'], 1, $customer->id)->assertCreated();
        $inv = Invoice::where('kind', 'sale')->latest('id')->first();
        $this->assertSame(['S2'], $inv->items->first()->serials);
        $this->assertSame('S2', $inv->items->first()->serial_number);
        $this->assertSame(['sold', $inv->id, $customer->id], [$this->sn('S2')->status, $this->sn('S2')->invoice_id, $this->sn('S2')->party_id]);
        // ما ينباع مرتين
        $this->sell(['S2'], 1)->assertStatus(422);

        // بدون اختيار = الأقدم (S1)
        $this->sell([], 1)->assertCreated();
        $this->assertSame('sold', $this->sn('S1')->status);
        $this->assertSame('in_stock', $this->sn('S3')->status);

        // المرتجع يرجع نفس القطعة للمخزون، ورقم ما انباع على الفاتورة مرفوض
        $this->expectsValidation(fn () => app(ReturnService::class)->create($inv, $this->register, ['items' => [['invoice_item_id' => $inv->items->first()->id, 'quantity' => 1, 'serials' => ['S3']]], 'refund' => ['method' => 'cash']], $this->owner), 'items');
        $note = app(ReturnService::class)->create($inv, $this->register, ['items' => [['invoice_item_id' => $inv->items->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash']], $this->owner);
        $this->assertSame(['S2'], $note->items->first()->fresh()->serials);
        $this->assertSame(['in_stock', null], [$this->sn('S2')->status, $this->sn('S2')->invoice_id]);
        $this->sell(['S2'], 1)->assertCreated();

        // سجل القطعة: شراء ← بيع ← مرتجع ← بيع
        $this->assertSame([1, -1, 1, -1], $this->sn('S2')->moves()->orderBy('id')->pluck('direction')->all());
        $this->actingAs($this->owner)->get(route('serials.show', ['serial' => 'S2']))->assertOk()
            ->assertSee('مرتجع بيع')->assertSee($inv->number)->assertSee('مباع');
        // البحث برقم كامل يفتح القطعة
        $this->actingAs($this->owner)->get(route('serials.index', ['q' => 's3']))->assertRedirect(route('serials.show', ['serial' => 'S3']));
        $this->actingAs($this->owner)->get(route('serials.index'))->assertOk()->assertSee('S3')->assertDontSee('>S1<', false);
        $this->actingAs($this->owner)->get(route('invoices.show', $inv))->assertOk()->assertSee('S2');
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('"sn":["S3"]', false);
    }

    public function test_piece_history_links_only_documents_the_viewer_may_open(): void
    {
        $p = $this->receive('K1', 1);
        $this->sell(['K1'], 1)->assertCreated();
        $inv = \App\Models\Invoice::latest('id')->firstOrFail();
        $this->actingAs($this->owner)->get(route('serials.show', ['serial' => 'K1']))->assertOk()
            ->assertSee(route('purchases.show', $p), false)->assertSee(route('invoices.show', $inv), false);

        // الكاشير يرى رقم فاتورة الشراء بلا رابط (صفحتها 403 له)، ورابط فاتورة البيع يبقى
        $cashier = User::where('email', 'cashier@sabeel.test')->firstOrFail();
        $this->assertFalse($cashier->can('purchase'));
        $this->actingAs($cashier)->get(route('serials.show', ['serial' => 'K1']))->assertOk()
            ->assertSee($p->number)->assertDontSee(route('purchases.show', $p), false)->assertSee(route('invoices.show', $inv), false);
        $this->get(route('purchases.show', $p))->assertForbidden();
    }

    public function test_transfer_moves_pieces_in_transit_and_purchase_return_sends_chosen_ones_back(): void
    {
        $p = $this->receive("T1\nT2\nT3\nT4", 4);
        $to = Location::where('id', '!=', $this->register->location_id)->first();
        $t = app(StockTransferService::class)->transfer(['from_location_id' => $this->register->location_id, 'to_location_id' => $to->id, 'items' => [['product_id' => $this->phone->id, 'quantity' => 2]]], $this->owner);
        $this->assertSame(['in_transit', 'in_transit', 'in_stock'], [$this->sn('T1')->status, $this->sn('T2')->status, $this->sn('T3')->status]);
        app(StockTransferService::class)->receive($t->fresh(), [], null, $this->owner);
        $this->assertSame(['in_stock', $to->id], [$this->sn('T1')->status, $this->sn('T1')->location_id]);

        // مردود المشتريات: القطعة المختارة من نفس الفاتورة وفي نفس الموقع
        $this->expectsValidation(fn () => app(PurchaseService::class)->createReturn($p, ['lines' => [$p->items->first()->id => 1], 'serials' => [$p->items->first()->id => ['T1']], 'reason' => 'damaged'], $this->owner), 'items');
        app(PurchaseService::class)->createReturn($p, ['lines' => [$p->items->first()->id => 1], 'serials' => [$p->items->first()->id => ['T4']], 'reason' => 'damaged'], $this->owner);
        $this->assertSame(['supplier_return', null], [$this->sn('T4')->status, $this->sn('T4')->location_id]);
        $this->assertSame('in_stock', $this->sn('T3')->status);
        $this->assertEqualsWithDelta(1, (float) DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->phone->id])->value('quantity'), 0.001);
        // الكمية الكسرية لصنف متتبَّع مرفوضة، والبيع بدون اختيار يأخذ القطعة الباقية
        $this->sell([], 0.5)->assertStatus(422);
        $this->sell([], 1)->assertCreated();
        $this->assertSame('sold', $this->sn('T3')->status);
    }

    public function test_transfer_with_manually_chosen_pieces_from_the_form(): void
    {
        $this->receive("M1\nM2\nM3", 3);
        $to = Location::where('id', '!=', $this->register->location_id)->first();
        $this->actingAs($this->owner)->get(route('transfers.index'))->assertOk()->assertSee('M3');
        $this->actingAs($this->owner)->post(route('transfers.store'), [
            'from_location_id' => $this->register->location_id, 'to_location_id' => $to->id,
            'items' => [['product_id' => $this->phone->id, 'quantity' => 2, 'serials' => ['M3', 'M2']]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['in_stock', 'in_transit', 'in_transit'], [$this->sn('M1')->status, $this->sn('M2')->status, $this->sn('M3')->status]);
        $t = \App\Models\StockTransfer::latest('id')->first();
        $this->assertEqualsCanonicalizing(['M2', 'M3'], $t->items[0]['serials']);
        $this->get(route('transfers.show', $t))->assertOk()->assertSee('M3');
        $this->get(route('transfers.voucher', [$t, 'issue']))->assertOk()->assertSee('M2');
        // أكثر من الكمية، أو قطعة مو موجودة في المصدر → مرفوض
        $this->post(route('transfers.store'), ['from_location_id' => $this->register->location_id, 'to_location_id' => $to->id,
            'items' => [['product_id' => $this->phone->id, 'quantity' => 1, 'serials' => ['M1', 'M2']]]])->assertSessionHasErrors('items');
        $this->post(route('transfers.store'), ['from_location_id' => $this->register->location_id, 'to_location_id' => $to->id,
            'items' => [['product_id' => $this->phone->id, 'quantity' => 1, 'serials' => ['M2']]]])->assertSessionHasErrors('items');
        app(StockTransferService::class)->receive($t->fresh(), [], null, $this->owner);
        $this->assertSame([$to->id, 'in_stock'], [$this->sn('M3')->location_id, $this->sn('M3')->status]);
        $this->assertEqualsCanonicalizing(['M2', 'M3'], $t->fresh()->items[0]['serials']);
    }

    public function test_app_dispatch_of_transfer_request_with_chosen_pieces(): void
    {
        $this->receive("D1\nD2\nD3", 3);
        $to = Location::where('id', '!=', $this->register->location_id)->whereIn('branch_id', $this->owner->branchIds())->first();
        $r = app(\App\Services\TransferRequestService::class)->submit(['from_location_id' => $this->register->location_id, 'to_location_id' => $to->id,
            'items' => [['product_id' => $this->phone->id, 'quantity' => 2]]], $this->owner, 'app');
        \Laravel\Sanctum\Sanctum::actingAs($this->owner);
        $item = $this->getJson("/api/v1/transfer-requests/{$r->public_id}")->assertOk()->json('data.items.0');
        $this->assertTrue($item['track']);
        $this->assertSame(['D1', 'D2', 'D3'], $item['sn']);
        $this->postJson("/api/v1/transfer-requests/{$r->public_id}/dispatch", ['quantities' => [$item['item_id'] => 2], 'serials' => [$item['item_id'] => ['D3', 'D1']]])
            ->assertOk()->assertJsonPath('data.status', 'sent');
        $this->assertSame(['in_transit', 'in_stock', 'in_transit'], [$this->sn('D1')->status, $this->sn('D2')->status, $this->sn('D3')->status]);
        $this->assertEqualsCanonicalizing(['D1', 'D3'], $this->getJson("/api/v1/transfer-requests/{$r->public_id}")->json('data.items.0.serials'));
    }

    public function test_staff_invoice_request_collected_with_chosen_serial(): void
    {
        $this->receive("R1\nR2", 2);
        $req = InvoiceRequest::create([
            'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'cash_register_id' => $this->register->id,
            'number' => 'REQ-T-1', 'requested_by' => $this->owner->id, 'status' => 'pending', 'estimated_total' => 1000,
            'items' => [['product_id' => $this->phone->id, 'quantity' => 1, 'discount' => 0]],
        ]);
        $this->actingAs($this->owner)->postJson(url("/invoice-requests/{$req->public_id}/accept"), [
            'items' => [['product_id' => $this->phone->id, 'serials' => ['R2']]], 'payments' => [['method' => 'cash', 'amount' => 1000]],
        ])->assertCreated();
        $this->assertSame(['sold', 'in_stock'], [$this->sn('R2')->status, $this->sn('R1')->status]);
    }

    public function test_imei_check_digit(): void
    {
        $this->assertTrue(SerialNumber::validImei('490154203237518'));
        $this->assertFalse(SerialNumber::validImei('490154203237517'));
        $this->assertSame(['AB12', 'CD34'], SerialNumber::parse(" ab12 \n\ncd34,AB12"));
    }

    private function expectsValidation(\Closure $fn, string $key): void
    {
        try {
            $fn();
            $this->fail('expected validation error');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }
}
