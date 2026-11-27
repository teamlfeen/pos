<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductUnitsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
        DB::table('stock_levels')->update(['quantity' => 500]);
    }

    private function stock(Product $p, int $location): float
    {
        return (float) DB::table('stock_levels')->where(['product_id' => $p->id, 'location_id' => $location])->value('quantity');
    }

    private function productPayload(array $extra = []): array
    {
        return [
            'name' => 'ماء صحي', 'sku' => 'W-1', 'type' => 'stock', 'unit' => 'حبة', 'price' => 2, 'cost' => 1, 'is_active' => 1,
            'has_units' => 1,
            'units' => [
                3 => ['name' => 'شد', 'factor' => 12, 'price' => 20, 'barcode' => '6280000000012'],
                7 => ['name' => 'كرتون', 'factor' => 48, 'barcode' => '6280000000048', 'is_default_purchase' => 1],
            ],
            ...$extra,
        ];
    }

    public function test_product_form_saves_units_and_branch_prices_and_keeps_unit_ids_on_edit(): void
    {
        $branch = Branch::where('id', '!=', $this->register->branch_id)->first();
        $this->actingAs($this->owner)->post(route('products.store'), $this->productPayload([
            'branch_pricing' => 1,
            'branch_prices' => [$branch->id => ['base' => 2.5, 3 => 25, 7 => '']],
        ]))->assertSessionHasNoErrors();

        $p = Product::with('units', 'branchPrices')->where('sku', 'W-1')->first();
        $this->assertSame(['شد', 'كرتون'], $p->units->pluck('name')->all());
        [$pack, $carton] = $p->units;
        $this->assertTrue($carton->is_default_purchase);
        $this->assertSame(20.0, $p->salePrice($pack));
        $this->assertSame(96.0, $p->salePrice($carton)); // فاضي = 48 × 2
        $this->assertSame(25.0, $p->salePrice($pack, $branch->id));
        $this->assertSame(2.5, $p->salePrice(null, $branch->id));
        $this->assertSame(96.0, $p->salePrice($carton, $branch->id)); // بدون سعر فرع = العام
        $this->assertSame(2.0, $p->salePrice(null, $this->register->branch_id));

        // التعديل يحافظ على رقم الوحدة، والوحدة المحذوفة تنحذف
        $this->put(route('products.update', $p), $this->productPayload([
            'units' => [0 => ['id' => $pack->id, 'name' => 'شد', 'factor' => 12, 'price' => 21]],
            'branch_pricing' => 0,
        ]))->assertSessionHasNoErrors();
        $p->refresh()->load('units', 'branchPrices');
        $this->assertSame([$pack->id], $p->units->pluck('id')->all());
        $this->assertSame('21.00', $p->units[0]->price);
        $this->assertCount(0, $p->branchPrices);
        $this->assertFalse($p->branch_pricing);

        // إلغاء «أكثر من وحدة» يحذف الوحدات
        $this->put(route('products.update', $p), $this->productPayload(['has_units' => 0]))->assertSessionHasNoErrors();
        $this->assertCount(0, $p->units()->get());
    }

    public function test_unit_validation_rejects_duplicate_names_factor_one_and_taken_barcodes(): void
    {
        $this->actingAs($this->owner);
        $this->post(route('products.store'), $this->productPayload(['units' => [['name' => 'حبة', 'factor' => 6]]]))->assertSessionHasErrors('units');
        $this->post(route('products.store'), $this->productPayload(['units' => [['name' => 'علبة', 'factor' => 1]]]))->assertSessionHasErrors('units');
        $this->post(route('products.store'), $this->productPayload(['units' => [['name' => 'علبة', 'factor' => 6, 'barcode' => '6281111000010']]]))->assertSessionHasErrors('barcodes'); // باركود علبة الكيبل
        $this->assertNull(Product::where('sku', 'W-1')->first());
    }

    public function test_selling_a_carton_deducts_base_units_and_uses_branch_price_then_return_restores_them(): void
    {
        $cable = Product::with('units')->where('name', 'كيبل USB-C')->first();
        $box = $cable->units->firstWhere('name', 'علبة');
        $loc = $this->register->location_id;
        $before = $this->stock($cable, $loc);
        $branchPrice = $cable->salePrice($box, $this->register->branch_id);

        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $cable->id, 'unit_id' => $box->id, 'quantity' => 2], ['product_id' => $cable->id, 'quantity' => 3]],
            'payments' => [['method' => 'cash', 'amount' => 5000]],
        ])->assertCreated();
        $inv = Invoice::with('items')->find($res->json('id'));
        $this->assertSame($before - 23, $this->stock($cable, $loc)); // 2 علبة × 10 + 3 حبات

        $line = $inv->items->firstWhere('product_unit_id', $box->id);
        $this->assertSame('علبة', $line->unit_name);
        $this->assertSame('10.000', $line->unit_factor);
        $this->assertEqualsWithDelta($branchPrice * 2, (float) $line->line_total, 0.01);
        $this->assertEqualsWithDelta((float) $cable->cost * 10, (float) $line->unit_cost, 0.001);
        $this->assertSame(' علبة', $line->unitSuffix());

        $this->post(route('invoices.returns', $inv), [
            'cash_register_id' => $this->register->id,
            'items' => [['invoice_item_id' => $line->id, 'quantity' => 1]],
            'refund' => ['method' => 'cash'],
        ])->assertSessionHasNoErrors();
        $this->assertSame($before - 13, $this->stock($cable, $loc));

        $this->get(route('invoices.print', $inv))->assertOk()->assertSee('2 علبة', false);
    }

    public function test_branch_price_applies_in_the_branch_register_and_pos_payload(): void
    {
        $charger = Product::where('name', 'like', 'شاحن%')->first();
        $other = CashRegister::where('branch_id', '!=', $this->register->branch_id)->first();
        $special = (float) DB::table('product_branch_prices')->where('product_id', $charger->id)->value('price');
        $branchOfPrice = (int) DB::table('product_branch_prices')->where('product_id', $charger->id)->value('branch_id');
        $register = $this->register->branch_id === $branchOfPrice ? $this->register : CashRegister::where('branch_id', $branchOfPrice)->first();
        if (! $register->openSession) {
            app(\App\Services\RegisterSessionService::class)->open($register, 0, $this->owner);
        }

        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'items' => [['product_id' => $charger->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 500]],
        ])->assertCreated();
        $this->assertEqualsWithDelta($special, (float) Invoice::with('items')->find($res->json('id'))->items[0]->line_total, 0.01);

        $this->get(route('pos', ['register' => $register->id]))->assertOk()->assertSee('"price":'.json_encode($special), false);
        $this->assertNotNull($other);
    }

    public function test_buying_by_carton_adds_base_units_and_cost_per_base_unit(): void
    {
        $cable = Product::with('units')->where('name', 'كيبل USB-C')->first();
        $carton = $cable->units->firstWhere('name', 'كرتون');
        $warehouse = Location::where('type', 'warehouse')->first();
        $supplier = Party::where('is_supplier', true)->first();
        $before = $this->stock($cable, $warehouse->id);
        DB::table('stock_levels')->where('product_id', $cable->id)->update(['quantity' => 0]);

        $this->actingAs($this->owner)->post(route('purchases.store'), [
            'party_id' => $supplier->id, 'location_id' => $warehouse->id,
            'items' => [['product_id' => $cable->id, 'unit_id' => $carton->id, 'quantity' => 2, 'unit_cost' => 500]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(100.0, $this->stock($cable, $warehouse->id));
        $this->assertEqualsWithDelta(10.0, (float) $cable->fresh()->cost, 0.0001); // 500 ÷ 50
        $item = DB::table('purchase_items')->latest('id')->first();
        $this->assertSame('كرتون', $item->unit_name);
        $this->assertNotNull($before);
    }
}
