<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ReturnService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BundlesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $kit;

    private Product $a;

    private Product $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        foreach ([['A', 'شاحن', 20, 50], ['B', 'كيبل', 5, 25]] as [$sku, $name, $cost, $price]) {
            $this->actingAs($this->owner)->post(route('products.store'), ['name' => $name.' اختبار', 'sku' => 'K-'.$sku, 'type' => 'stock', 'unit' => 'حبة', 'price' => $price, 'cost' => $cost, 'is_active' => 1])->assertSessionHasNoErrors();
        }
        [$this->a, $this->b] = [Product::where('sku', 'K-A')->first(), Product::where('sku', 'K-B')->first()];
        DB::table('stock_levels')->insert([
            ['location_id' => $this->register->location_id, 'product_id' => $this->a->id, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()],
            ['location_id' => $this->register->location_id, 'product_id' => $this->b->id, 'quantity' => 7, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'طقم الشحن', 'sku' => 'KIT', 'type' => 'bundle', 'unit' => 'طقم', 'price' => 60, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->kit = Product::where('sku', 'KIT')->first();
    }

    private function level(Product $p): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->value('quantity');
    }

    private function sell(float $qty)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->kit->id, 'quantity' => $qty]], 'payments' => [['method' => 'cash', 'amount' => $qty * 100]],
        ]);
    }

    public function test_bundle_sale_deducts_components_and_return_restores_them(): void
    {
        // بدون مكونات ما ينباع
        $this->sell(1)->assertStatus(422);
        $this->actingAs($this->owner)->put(route('products.components', $this->kit), ['components' => [
            ['component_id' => $this->a->id, 'quantity' => 1], ['component_id' => $this->b->id, 'quantity' => 2],
        ]])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(30, (float) $this->kit->fresh()->cost, 0.001); // 20 + 2×5
        // تطبيق الموظف: رصيد الطقم = الأطقم المتاحة في موقع الصندوق، مع مكوناته
        \Laravel\Sanctum\Sanctum::actingAs($this->owner);
        $kit = collect($this->getJson('/api/v1/products?register_id='.$this->register->id.'&q=KIT')->assertOk()->json('data'))->firstWhere('id', $this->kit->id);
        $this->assertEquals(3, $kit['stock']);
        $this->assertSame([['name' => $this->b->name, 'quantity' => 2]], array_values(array_filter($kit['bundle'], fn ($c) => $c['quantity'] == 2)));
        $this->app['auth']->forgetGuards();
        // المتاح = أقل عدد أطقم (كيبل 7 ÷ 2 = 3)
        $this->assertEqualsWithDelta(3, $this->kit->fresh()->load('components')->bundleAvailable([$this->a->id => 5, $this->b->id => 7]), 0.001);
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('طقم الشحن');

        $this->sell(2)->assertCreated();
        $this->assertEqualsWithDelta(3, $this->level($this->a), 0.001);
        $this->assertEqualsWithDelta(3, $this->level($this->b), 0.001);
        $inv = Invoice::where('kind', 'sale')->latest('id')->first();
        $item = $inv->items->first();
        $this->assertEqualsWithDelta(30, (float) $item->unit_cost, 0.001);
        $this->assertCount(2, $item->components);
        // تكلفة البضاعة من حركات المكونات = 60
        $this->assertEqualsWithDelta(-60, (float) StockMovement::where(['source_type' => 'invoice', 'source_id' => $inv->id])->sum(DB::raw('quantity * unit_cost')), 0.001);

        // تتغير الوصفة بعد البيع، والمرتجع يرجّع حسب نسخة البيع
        $this->actingAs($this->owner)->put(route('products.components', $this->kit), ['components' => [['component_id' => $this->a->id, 'quantity' => 1]]]);
        app(ReturnService::class)->create($inv, $this->register, ['items' => [['invoice_item_id' => $item->id, 'quantity' => 1]], 'refund' => ['method' => 'cash']], $this->owner);
        $this->assertEqualsWithDelta(4, $this->level($this->a), 0.001);
        $this->assertEqualsWithDelta(5, $this->level($this->b), 0.001);

        // مكونات ما تكفي = مرفوض
        $this->sell(5)->assertStatus(422);
    }

    /** مكونات الطقم من نافذة الصنف نفسها: عند الإنشاء والتعديل، والطقم الجديد بلا مكونات مرفوض */
    public function test_bundle_components_are_saved_from_the_product_dialog(): void
    {
        $base = ['type' => 'bundle', 'unit' => 'طقم', 'price' => 90, 'is_active' => 1];
        $this->post(route('products.store'), $base + ['name' => 'طقم فارغ', 'sku' => 'KIT-E', 'components' => [['component_id' => '', 'quantity' => 1]]])
            ->assertSessionHasErrors('components');
        $this->assertFalse(Product::where('sku', 'KIT-E')->exists()); // المعاملة تراجعت

        $this->post(route('products.store'), $base + ['name' => 'طقم النافذة', 'sku' => 'KIT-D', 'components' => [
            ['component_id' => $this->a->id, 'quantity' => 2], ['component_id' => $this->b->id, 'quantity' => 1],
        ]])->assertSessionHasNoErrors();
        $kit = Product::where('sku', 'KIT-D')->firstOrFail();
        $this->assertEquals([$this->a->id => 2.0, $this->b->id => 1.0], $kit->components->mapWithKeys(fn ($c) => [$c->id => (float) $c->pivot->quantity])->all());
        $this->assertEquals(round(2 * $this->a->cost + $this->b->cost, 2), round((float) $kit->cost, 2));
        $this->assertCount(2, $kit->fresh()->load('components', 'units', 'barcodes', 'branchPrices')->formValues()['bundle_rows']);

        $this->put(route('products.update', $kit), $base + ['name' => 'طقم النافذة', 'sku' => 'KIT-D', 'components' => [['component_id' => $this->b->id, 'quantity' => 3]]])->assertSessionHasNoErrors();
        $this->assertEquals([$this->b->id => 3.0], $kit->fresh()->components->mapWithKeys(fn ($c) => [$c->id => (float) $c->pivot->quantity])->all());
        $this->get(route('products'))->assertOk()->assertSee('id="bundleRows"', false);
    }

    /** «يُحضَّر عند البيع»: بلا رصيد ولا فحص كمية، ويخصم وصفته إن وُجدت، والمرتجع لا يعيد المكونات */
    public function test_made_to_order_item_sells_without_stock_and_deducts_its_recipe(): void
    {
        $base = ['type' => 'made', 'unit' => 'كوب', 'price' => 15, 'is_active' => 1];
        // بلا وصفة: يُباع بأي كمية دون رصيد ودون حركة مخزون
        $this->post(route('products.store'), $base + ['name' => 'شاي', 'sku' => 'TEA', 'cost' => 2, 'components' => [['component_id' => '', 'quantity' => 1]]])->assertSessionHasNoErrors();
        $tea = Product::where('sku', 'TEA')->firstOrFail();
        $this->assertFalse($tea->isStocked());
        $this->kit = $tea;
        $this->sell(50)->assertCreated();
        $inv = Invoice::where('kind', 'sale')->latest('id')->first();
        $this->assertSame(0, StockMovement::where(['source_type' => 'invoice', 'source_id' => $inv->id])->count());
        $this->assertEqualsWithDelta(2, (float) $inv->items->first()->unit_cost, 0.001);

        // بوصفة: يخصم مكوناتها، وتكلفته مجموعها، ولا فحص لرصيده هو
        $this->post(route('products.store'), $base + ['name' => 'عصير', 'sku' => 'JUICE', 'components' => [['component_id' => $this->b->id, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->kit = Product::where('sku', 'JUICE')->firstOrFail();
        $this->assertEqualsWithDelta(10, (float) $this->kit->cost, 0.001);
        $this->sell(2)->assertCreated();
        $this->assertEqualsWithDelta(3, $this->level($this->b), 0.001);
        $inv = Invoice::where('kind', 'sale')->latest('id')->first();
        $item = $inv->items->first();
        $this->assertNull($item->components);

        // المرتجع: المكونات استُهلكت فلا تعود
        app(ReturnService::class)->create($inv, $this->register, ['items' => [['invoice_item_id' => $item->id, 'quantity' => 1]], 'refund' => ['method' => 'cash']], $this->owner);
        $this->assertEqualsWithDelta(3, $this->level($this->b), 0.001);
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('JUICE');
    }
}
