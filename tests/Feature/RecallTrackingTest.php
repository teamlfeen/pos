<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductRecall;
use App\Models\PurchaseOrder;
use App\Models\SerialNumber;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\ReturnService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الاستدعاء على التتبع الحقيقي: دفعة القطع المرقمة من الاستلام، ونطاق الاستدعاء من القطع نفسها المباعة */
class RecallTrackingTest extends TestCase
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
            'name' => 'سماعة اختبار', 'sku' => 'HP-T', 'type' => 'stock', 'unit' => 'حبة', 'price' => 300, 'cost' => 150, 'is_active' => 1, 'track_serials' => 1,
        ])->assertSessionHasNoErrors();
        $this->phone = Product::where('sku', 'HP-T')->firstOrFail();
    }

    private function receive(string $serials, int $qty, ?string $lot): void
    {
        app(PurchaseService::class)->create(['party_id' => $this->supplier->id, 'location_id' => $this->register->location_id,
            'items' => [['product_id' => $this->phone->id, 'quantity' => $qty, 'unit_cost' => 150, 'serials' => $serials, 'batch_no' => $lot]]], $this->owner);
    }

    private function sell(array $serials, ?int $party = null): Invoice
    {
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $party,
            'items' => [['product_id' => $this->phone->id, 'quantity' => count($serials), 'serials' => $serials]],
            'payments' => [['method' => 'cash', 'amount' => count($serials) * 300]],
        ])->assertCreated();

        return Invoice::latest('id')->first();
    }

    private function recall(array $data): ProductRecall
    {
        $this->actingAs($this->owner)->post(route('recalls.store'), $data + ['product_id' => $this->phone->id, 'reason' => 'defect', 'action' => 'replace', 'block_sales' => 0])->assertSessionHasNoErrors();

        return ProductRecall::latest('id')->first();
    }

    public function test_serial_batch_recorded_on_receipt_and_recall_reaches_exact_pieces(): void
    {
        $this->receive("A1\nA2\nA3", 3, 'LOT-A');
        $this->receive("B1\nB2", 2, 'LOT-B');
        $this->assertSame('LOT-A', SerialNumber::where('serial', 'A2')->value('batch_no'));
        $this->assertSame('LOT-B', SerialNumber::where('serial', 'B1')->value('batch_no'));

        $c1 = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->first();
        $c2 = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->where('id', '!=', $c1->id)->first();
        $mixed = $this->sell(['A1', 'B1'], $c1->id); // قطعة من كل دفعة بنفس الفاتورة
        $onlyB = $this->sell(['B2'], $c2->id);
        $returned = $this->sell(['A2']);
        app(ReturnService::class)->create($returned, $this->register, ['items' => [['invoice_item_id' => $returned->items->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash']], $this->owner);

        // دفعة A: الفاتورة المختلطة بقطعة واحدة فقط، والمرتجعة ما تدخل، وفاتورة B ما تدخل
        $r = $this->recall(['batches' => 'lot-a']);
        $this->assertSame([$mixed->id], $r->contacts()->pluck('invoice_id')->all());
        $contact = $r->contacts()->first();
        $this->assertEqualsWithDelta(1, $contact->quantity, 0.001);
        $this->assertSame(['A1', 'LOT-A', $c1->id], [$contact->serial, $contact->batch_no, $contact->party_id]);
        // المخزون المتأثر: القطع الموجودة من نفس الدفعة (A2 رجعت بالمرتجع، وA3)
        $stock = app(\App\Services\RecallService::class)->stock($r, $this->owner->branchIds());
        $this->assertEqualsCanonicalizing(['A2', 'A3'], $stock->pluck('ref')->all());

        // دفعة B: عميلين
        $r = $this->recall(['batches' => 'LOT-B']);
        $this->assertEqualsCanonicalizing([$mixed->id, $onlyB->id], $r->contacts()->pluck('invoice_id')->all());
        $this->assertSame('B1', $r->contacts()->where('invoice_id', $mixed->id)->value('serial'));

        // رقم محدد
        $r = $this->recall(['serials' => 'b2']);
        $this->assertSame([$onlyB->id], $r->contacts()->pluck('invoice_id')->all());

        // التتبع للنافذة: الدفعتين بالمباع والمتوفر، والقطع المباعة لمين
        $t = $this->getJson(route('recalls.tracking', $this->phone))->assertOk()->json();
        $this->assertTrue($t['track_serials']);
        $byNo = collect($t['batches'])->keyBy('no');
        $this->assertSame([1.0, 2.0], [(float) $byNo['LOT-A']['sold'], (float) $byNo['LOT-A']['on_hand']]);
        $this->assertSame([2.0, 0.0], [(float) $byNo['LOT-B']['sold'], (float) $byNo['LOT-B']['on_hand']]);
        $this->assertEqualsCanonicalizing(['A1', 'B1', 'B2'], collect($t['serials'])->pluck('serial')->all());
        $this->assertSame($c2->name, collect($t['serials'])->firstWhere('serial', 'B2')['party']);
        $this->assertSame(3, $t['serials_total']);
    }

    public function test_tracking_endpoint_for_untracked_product_and_other_establishment(): void
    {
        $plain = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->whereNull('parent_id')->where('track_batches', false)->where('track_serials', false)->first();
        $this->actingAs($this->owner)->getJson(route('recalls.tracking', $plain))->assertOk()->assertJson(['track_batches' => false, 'track_serials' => false, 'batches' => [], 'serials' => []]);
        $dates = Product::where('establishment_id', $this->owner->establishment_id)->where('track_batches', true)->first();
        $this->assertNotEmpty($this->getJson(route('recalls.tracking', $dates))->json('batches'));
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->getJson(route('recalls.tracking', $plain))->assertForbidden();
        $this->actingAs($this->owner)->get(route('recalls.index'))->assertOk()->assertSee('id="rc-track"', false);
    }

    public function test_purchase_order_receipt_takes_serials_and_lot(): void
    {
        $this->actingAs($this->owner)->post(route('purchase-orders.store'), [
            'party_id' => $this->supplier->id, 'location_id' => $this->register->location_id, 'expected_on' => now()->addDays(3)->toDateString(), 'then' => 'send',
            'items' => [['product_id' => $this->phone->id, 'quantity' => 2, 'unit_cost' => 150]],
        ])->assertRedirect();
        $po = PurchaseOrder::with('items')->latest('id')->first();
        $item = $po->items->first();
        $this->get(route('purchase-orders.show', $po))->assertOk()->assertSee('name="serials['.$item->id.']"', false);
        $this->post(route('purchase-orders.receive', $po), ['lines' => [$item->id => 2]])->assertSessionHasErrors('items');
        $this->post(route('purchase-orders.receive', $po), ['lines' => [$item->id => 2], 'serials' => [$item->id => "P1\nP2"], 'batches' => [$item->id => ['batch_no' => 'LOT-P']]])->assertSessionHasNoErrors();
        $this->assertSame(['LOT-P', 'LOT-P'], SerialNumber::whereIn('serial', ['P1', 'P2'])->orderBy('serial')->pluck('batch_no')->all());
    }
}
