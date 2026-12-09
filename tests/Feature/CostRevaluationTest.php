<?php

namespace Tests\Feature;

use App\Accounting\Ledger;
use App\Accounting\LedgerAudit;
use App\Models\CostRevaluation;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\StockService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** BUG-3571: تغيّر متوسط التكلفة يعيد تقييم الكمية الموجودة، فيبقى حساب المخزون = الكمية × التكلفة */
class CostRevaluationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->location = Location::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->orderBy('id')->first();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('has_variants', false)->where('cost', '>', 0)->orderBy('id')->first();
        $this->actingAs($this->owner);
    }

    private function audit(): array
    {
        return collect(LedgerAudit::run($this->owner->establishment_id))->keyBy('key')->all();
    }

    private function onHand(): float
    {
        return (float) DB::table('stock_levels')->where('product_id', $this->product->id)->sum('quantity');
    }

    public function test_manual_cost_change_revalues_stock_on_hand_and_survives_rebuild(): void
    {
        $this->assertTrue($this->audit()['inventory']['ok']);
        $q = $this->onHand();
        $this->assertGreaterThan(0, $q);

        $old = (float) $this->product->cost;
        $this->product->update(['cost' => $old + 7.5]);

        $r = CostRevaluation::where('product_id', $this->product->id)->sole();
        $this->assertSame('manual', $r->reason);
        $this->assertEqualsWithDelta($q * 7.5, (float) $r->value, 0.01);
        $this->assertTrue($this->audit()['inventory']['ok'], json_encode($this->audit()['inventory'], JSON_UNESCAPED_UNICODE));

        app(Ledger::class)->rebuild($this->owner->establishment_id);
        $this->assertTrue($this->audit()['inventory']['ok']);
    }

    public function test_cost_change_on_negative_stock_keeps_the_books_matching(): void
    {
        // ما حدث في في اي بي: بيع والرصيد سالب بالتكلفة الحالية، ثم تغيّرت التكلفة إلى 0
        $c = (float) $this->product->cost;
        app(StockService::class)->move($this->location->id, $this->product, -($this->onHand() + 2), 'adjust', null, $this->owner, null, true);
        $this->assertEqualsWithDelta(-2, $this->onHand(), 0.001);
        $this->assertTrue($this->audit()['inventory']['ok']);

        $this->product->update(['cost' => 0]);
        $this->assertEqualsWithDelta(2 * $c, (float) CostRevaluation::where('product_id', $this->product->id)->sole()->value, 0.01);
        $this->assertTrue($this->audit()['inventory']['ok'], json_encode($this->audit()['inventory'], JSON_UNESCAPED_UNICODE));
    }

    public function test_purchase_on_negative_stock_revalues_the_difference(): void
    {
        $c = (float) $this->product->cost;
        app(StockService::class)->move($this->location->id, $this->product, -($this->onHand() + 2), 'adjust', null, $this->owner, null, true);
        $supplier = Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->first();

        app(PurchaseService::class)->create([
            'party_id' => $supplier->id, 'location_id' => $this->location->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 5, 'unit_cost' => 80]],
        ], $this->owner);

        $this->assertEqualsWithDelta(3, $this->onHand(), 0.001);
        $this->assertEqualsWithDelta(80, (float) $this->product->fresh()->cost, 0.0001);
        // الدفاتر: -2c ثم +400، والفعلي 3 × 80 = 240 ⇒ إعادة تقييم 240 − (400 − 2c)
        $this->assertEqualsWithDelta(2 * $c - 160, (float) CostRevaluation::where(['product_id' => $this->product->id, 'reason' => 'purchase'])->sole()->value, 0.01);
        $this->assertTrue($this->audit()['inventory']['ok'], json_encode($this->audit()['inventory'], JSON_UNESCAPED_UNICODE));
    }

    public function test_normal_purchase_records_no_revaluation(): void
    {
        $supplier = Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->first();
        app(PurchaseService::class)->create([
            'party_id' => $supplier->id, 'location_id' => $this->location->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 4, 'unit_cost' => 130]],
        ], $this->owner);

        $this->assertSame(0, CostRevaluation::count());
        $this->assertTrue($this->audit()['inventory']['ok']);
    }

    public function test_zero_value_document_without_cost_is_not_reported_as_missing_an_entry(): void
    {
        $supplier = Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->first();
        $p = app(PurchaseService::class)->create([
            'party_id' => $supplier->id, 'location_id' => $this->location->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_cost' => 10]],
        ], $this->owner);
        DB::table('journal_entries')->where(['source_type' => 'purchase', 'source_id' => $p->id])->delete();
        $this->assertFalse($this->audit()['missing']['ok'], 'مستند له قيمة بلا قيد يُكتشف');

        // مستند صفري بلا تكلفة (كما في في اي بي): لا قيد له أصلًا
        DB::table('purchases')->where('id', $p->id)->update(['subtotal' => 0, 'vat' => 0, 'total' => 0]);
        DB::table('purchase_items')->where('purchase_id', $p->id)->update(['unit_cost' => 0]);
        $this->assertTrue($this->audit()['missing']['ok'], json_encode($this->audit()['missing'], JSON_UNESCAPED_UNICODE));
    }
}
