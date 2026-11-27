<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockOrder;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Location $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->warehouse = Location::where('type', 'warehouse')->firstOrFail();
    }

    private function qty(Product $p): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $this->warehouse->id, 'product_id' => $p->id])->value('quantity');
    }

    public function test_fill_adds_stock_and_updates_average_cost(): void
    {
        $p = Product::where('name', 'كيبل USB-C')->first();
        $before = $this->qty($p);
        $this->actingAs($this->owner)->post(route('stock-orders.store'), [
            'type' => 'fill', 'location_id' => $this->warehouse->id,
            'items' => [['product_id' => $p->id, 'quantity' => 10, 'unit_cost' => 20]],
        ])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta($before + 10, $this->qty($p), 0.001);
        $order = StockOrder::where('type', 'fill')->latest('id')->firstOrFail();
        $this->assertStringStartsWith('SF-', $order->number);
        $this->assertEquals(200, (float) $order->total_cost);
        $this->assertDatabaseHas('stock_movements', ['source_type' => $order->getMorphClass(), 'source_id' => $order->id, 'reason' => 'manual_fill']);
    }

    public function test_waste_needs_reason_and_cannot_exceed_stock(): void
    {
        $p = Product::where('name', 'شماغ')->first();
        $have = $this->qty($p);
        $payload = ['type' => 'waste', 'location_id' => $this->warehouse->id, 'items' => [['product_id' => $p->id, 'quantity' => 2]]];
        $this->actingAs($this->owner)->post(route('stock-orders.store'), $payload)->assertSessionHasErrors('reason');
        $this->post(route('stock-orders.store'), ['reason' => 'damaged', 'items' => [['product_id' => $p->id, 'quantity' => $have + 1]]] + $payload)->assertSessionHasErrors('items');
        $this->post(route('stock-orders.store'), ['reason' => 'damaged'] + $payload)->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta($have - 2, $this->qty($p), 0.001);
        $this->assertEqualsWithDelta(2 * (float) $p->cost, (float) StockOrder::where('type', 'waste')->latest('id')->value('total_cost'), 0.01);
    }

    public function test_production_consumes_components_and_costs_the_product(): void
    {
        $gift = Product::where('name', 'سلة هدية منزلية')->first();
        $kettle = Product::where('name', 'غلاية كهربائية')->first();
        $cups = Product::where('name', 'طقم أكواب 6 قطع')->first();
        [$k0, $c0, $g0] = [$this->qty($kettle), $this->qty($cups), $this->qty($gift)];

        $this->actingAs($this->owner)->post(route('stock-orders.store'), [
            'type' => 'production', 'location_id' => $this->warehouse->id,
            'items' => [['product_id' => $gift->id, 'quantity' => 3]],
        ])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta($k0 - 3, $this->qty($kettle), 0.001);
        $this->assertEqualsWithDelta($c0 - 3, $this->qty($cups), 0.001);
        $this->assertEqualsWithDelta($g0 + 3, $this->qty($gift), 0.001);
        $this->assertEqualsWithDelta((float) $kettle->fresh()->cost + (float) $cups->fresh()->cost, (float) $gift->fresh()->cost, 0.01);

        // صنف بدون وصفة ما ينفع ينتج
        $this->post(route('stock-orders.store'), [
            'type' => 'production', 'location_id' => $this->warehouse->id,
            'items' => [['product_id' => $kettle->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('items');
    }

    public function test_recipe_rejects_self_and_cycles(): void
    {
        $gift = Product::where('name', 'سلة هدية منزلية')->first();
        $kettle = Product::where('name', 'غلاية كهربائية')->first();
        $this->actingAs($this->owner);
        $this->put(route('products.components', $gift), ['components' => [['component_id' => $gift->id, 'quantity' => 1]]])->assertSessionHasErrors('components');
        $this->put(route('products.components', $kettle), ['components' => [['component_id' => $gift->id, 'quantity' => 1]]])->assertSessionHasErrors('components');
        $this->put(route('products.components', $gift), ['components' => [['component_id' => $kettle->id, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->assertEquals(2, (float) $gift->components()->first()->pivot->quantity);
    }

    public function test_page_renders_with_cards_and_filters(): void
    {
        $this->actingAs($this->owner)->get(route('stock-orders.index', ['type' => 'waste']))
            ->assertOk()->assertSee('قيمة الإتلاف')->assertSee('سبب الإتلاف');
        $this->get(route('products'))->assertOk()->assertSee('مصنّع · 2 مكوّن');
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->get(route('stock-orders.index'))->assertForbidden();
    }
}
