<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductLog;
use App\Models\User;
use App\Services\BulkPricing;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-3758: صفحة «تعديل الأسعار» — المعاينة بلا حفظ، والتقريب، والحفظ الواحد، وأقل سعر، والتكلفة، والصلاحيات، والسجل */
class BulkPricingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $est;

    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->est = $this->owner->establishment_id;
        $this->cat = Category::create(['establishment_id' => $this->est, 'name' => 'عطور']);
    }

    private function product(string $sku, array $attrs = []): Product
    {
        return Product::create($attrs + ['establishment_id' => $this->est, 'sku' => $sku, 'name' => 'عطر '.$sku, 'price' => 100, 'cost' => 40,
            'category_id' => $this->cat->id, 'type' => 'stock', 'unit' => 'pcs', 'is_active' => true, 'is_sellable' => true]);
    }

    public function test_next_value_with_operations_units_and_rounding(): void
    {
        $this->assertSame(110.0, BulkPricing::next(100, 'increase', 'percent', 10));
        $this->assertSame(85.0, BulkPricing::next(100, 'decrease', 'amount', 15));
        $this->assertSame(0.0, BulkPricing::next(10, 'decrease', 'amount', 50));
        $this->assertSame(49.5, BulkPricing::next(100, 'set', 'amount', 49.5));
        $this->assertSame(12.95, BulkPricing::next(12.3, 'set', 'amount', 12.3, '95'));
        $this->assertSame(115.0, BulkPricing::next(100, 'increase', 'percent', 14.6, 'whole'));
        $this->assertSame(10.5, BulkPricing::next(10, 'increase', 'amount', 0.6, 'half'));
    }

    public function test_page_lists_products_with_variants_and_filters(): void
    {
        $a = $this->product('PR-1');
        $other = Category::create(['establishment_id' => $this->est, 'name' => 'قهوة']);
        $b = $this->product('PR-2', ['category_id' => $other->id]);
        $parent = $this->product('PR-3', ['has_variants' => true]);
        $v = $this->product('PR-3-S', ['parent_id' => $parent->id, 'variant_values' => ['المقاس' => 'صغير'], 'price' => 90]);

        $this->actingAs($this->owner)->get(route('products.pricing'))->assertOk()
            ->assertSee('خيارات تعديل الأسعار')->assertSee('data-row="'.$a->public_id.'"', false)
            ->assertSee('data-row="'.$v->public_id.'"', false)->assertSee('صغير')->assertSee('التكلفة');
        $this->get(route('products.pricing', ['category' => $other->id]))->assertOk()
            ->assertSee('data-row="'.$b->public_id.'"', false)->assertDontSee('data-row="'.$a->public_id.'"', false);
        $this->get(route('products.pricing', ['ids' => $a->public_id]))->assertOk()
            ->assertSee('data-row="'.$a->public_id.'"', false)->assertDontSee('data-row="'.$b->public_id.'"', false);
    }

    public function test_preview_returns_new_values_and_saves_nothing(): void
    {
        $a = $this->product('PV-1');
        $b = $this->product('PV-2', ['price' => 45, 'cost' => 44]);

        $res = $this->actingAs($this->owner)->postJson(route('products.pricing.preview'), [
            'ids' => [$a->public_id, $b->public_id], 'target' => 'price', 'op' => 'decrease', 'unit' => 'percent', 'value' => 10, 'round' => 'whole',
        ])->assertOk()->json();

        $this->assertSame('price', $res['field']);
        $this->assertEquals(90, $res['rows'][$a->public_id]);
        $this->assertEquals(41, $res['rows'][$b->public_id]);
        $this->assertSame(1, $res['below_cost']);
        $this->assertEquals(100, $a->fresh()->price);
        $this->assertEquals(45, $b->fresh()->price);
    }

    public function test_preview_skips_products_without_minimum_unless_set(): void
    {
        $a = $this->product('MN-1', ['min_price' => 80]);
        $b = $this->product('MN-2');
        $rows = $this->actingAs($this->owner)->postJson(route('products.pricing.preview'), [
            'ids' => [$a->public_id, $b->public_id], 'target' => 'min_price', 'op' => 'increase', 'unit' => 'amount', 'value' => 5,
        ])->assertOk()->json('rows');
        $this->assertEquals([$a->public_id => 85], $rows);
    }

    public function test_save_updates_only_changed_rows_in_one_go_and_logs_them(): void
    {
        $a = $this->product('SV-1');
        $b = $this->product('SV-2');
        $c = $this->product('SV-3', ['min_price' => 70]);

        $this->actingAs($this->owner)->from(route('products.pricing'))->put(route('products.pricing.save'), ['rows' => [
            $a->public_id => ['price' => 120, 'cost' => 50.5],
            $b->public_id => ['price' => 100],
            $c->public_id => ['min_price' => ''],
        ]])->assertRedirect(route('products.pricing'))->assertSessionHas('status', 'حُفظت أسعار 2 صنف.');

        $this->assertEquals(120, $a->fresh()->price);
        $this->assertEquals(50.5, $a->fresh()->cost);
        $this->assertNull($c->fresh()->min_price);
        $log = ProductLog::where('product_id', $a->id)->latest('id')->first();
        $this->assertSame('bulk', $log->action);
        $this->assertEquals([100, 120], $log->changes['price']);
        $this->assertSame(0, ProductLog::where('product_id', $b->id)->where('action', 'bulk')->count());
    }

    public function test_minimum_above_price_rejects_the_whole_save(): void
    {
        $a = $this->product('BAD-1');
        $b = $this->product('BAD-2', ['min_price' => 90]);

        $this->actingAs($this->owner)->from(route('products.pricing'))->put(route('products.pricing.save'), ['rows' => [
            $a->public_id => ['price' => 150],
            $b->public_id => ['price' => 80],
        ]])->assertSessionHasErrors('rows.'.$b->public_id.'.min_price');

        $this->assertEquals(100, $a->fresh()->price);
        $this->assertEquals(100, $b->fresh()->price);
    }

    public function test_other_establishments_products_are_ignored(): void
    {
        $mine = $this->product('OWN-1');
        $foreign = Product::withTemplates()->where('establishment_id', '!=', $this->est)->whereNull('parent_id')->first()
            ?? $this->markTestSkipped('no second establishment in the seed');
        $old = (float) $foreign->price;

        $this->actingAs($this->owner)->put(route('products.pricing.save'), ['rows' => [
            $mine->public_id => ['price' => 101], $foreign->public_id => ['price' => $old + 7],
        ]])->assertSessionHas('status', 'حُفظت أسعار 1 صنف.');
        $this->assertEquals($old, (float) $foreign->fresh()->price);
    }

    public function test_cost_needs_cost_permission_and_page_needs_stock(): void
    {
        $p = $this->product('PM-1');
        $cashier = User::where('email', 'cashier@lfeen.test')->firstOrFail();
        $this->assertFalse($cashier->can('stock'));
        $this->actingAs($cashier);
        $this->assertFalse($this->get(route('products.pricing'))->isSuccessful());
        $this->postJson(route('products.pricing.preview'), ['ids' => [$p->public_id], 'target' => 'price', 'op' => 'set', 'unit' => 'amount', 'value' => 1])->assertForbidden();
        $this->put(route('products.pricing.save'), ['rows' => [$p->public_id => ['price' => 1]]])->assertForbidden();
        $this->assertEquals(100, $p->fresh()->price);

        // من يعدّل الأصناف بلا «رؤية التكلفة»: لا عمود تكلفة، ولا تُحفظ التكلفة ولا تُعاين
        $role = \App\Models\Role::create(['establishment_id' => $this->est, 'name' => 'محرر أسعار', 'permissions' => \App\Support\Permissions::compile(['products.view', 'products.edit'])]);
        $editor = User::create(['establishment_id' => $this->est, 'name' => 'محرر', 'email' => md5(microtime()).'@test.sa', 'role' => 'employee', 'role_id' => $role->id, 'password' => 'Pass@1234']);
        $editor->branches()->attach(\App\Models\Branch::where('establishment_id', $this->est)->pluck('id'));
        $this->assertTrue($editor->fresh()->can('stock'));
        $this->assertFalse($editor->fresh()->can('stock-cost'));
        $this->actingAs($editor->fresh());
        $this->get(route('products.pricing'))->assertOk()->assertDontSee('data-field="cost"', false);
        $this->postJson(route('products.pricing.preview'), ['ids' => [$p->public_id], 'target' => 'cost', 'op' => 'set', 'unit' => 'amount', 'value' => 1])->assertForbidden();
        $this->put(route('products.pricing.save'), ['rows' => [$p->public_id => ['price' => 110, 'cost' => 1]]]);
        $this->assertEquals(110, $p->fresh()->price);
        $this->assertEquals(40, $p->fresh()->cost);
    }
}
