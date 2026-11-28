<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductVariantsTest extends TestCase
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
    }

    private function createParent(): Product
    {
        $this->actingAs($this->owner)->post(route('products.store'), [
            'name' => 'تيشيرت قطن', 'sku' => 'TSH', 'type' => 'stock', 'unit' => 'حبة', 'price' => 49, 'cost' => 20, 'is_active' => 1, 'with_variants' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Product::withTemplates()->where('sku', 'TSH')->firstOrFail();
    }

    public function test_options_generate_variants_that_sell_like_products_and_parent_is_hidden(): void
    {
        $parent = $this->createParent();
        $this->actingAs($this->owner)->get(route('products.variants', $parent))->assertOk()->assertSee('تحويل وتوليد المتغيرات');

        $this->actingAs($this->owner)->put(route('products.variants.options', $parent), ['options' => [
            ['name' => 'اللون', 'values' => 'أسود، أبيض'], ['name' => 'المقاس', 'values' => "M\nL\nXL"],
        ]])->assertSessionHasNoErrors()->assertRedirect(route('products.variants', $parent));

        $parent->refresh();
        $this->assertTrue($parent->has_variants);
        $variants = $parent->variants;
        $this->assertCount(6, $variants);
        $this->assertSame('تيشيرت قطن — أسود / M', $variants->first()->name);
        $this->assertSame('TSH-01', $variants->first()->sku);
        $this->assertEqualsWithDelta(49, (float) $variants->first()->price, 0.001);
        $this->assertNull(Product::find($parent->id), 'القالب مخفي من البيع والمخزون');
        $this->assertNotNull(Product::find($variants->first()->id));

        // جدول المتغيرات: باركود وسعر لكل متغير، والمكرر مرفوض
        $black = $variants->firstWhere('variant_values', ['اللون' => 'أسود', 'المقاس' => 'L']);
        $rows = $variants->mapWithKeys(fn ($v) => [$v->id => ['sku' => $v->sku, 'barcode' => '', 'price' => 49, 'cost' => 20, 'is_active' => 1]])->all();
        $rows[$black->id] = ['sku' => 'TSH-BLK-L', 'barcode' => '2000001000017', 'price' => 55, 'cost' => 22, 'is_active' => 1];
        $dup = $rows;
        $dup[$variants->last()->id]['barcode'] = '2000001000017';
        $this->actingAs($this->owner)->put(route('products.variants.update', $parent), ['variants' => $dup])->assertSessionHasErrors('variants');
        $this->actingAs($this->owner)->put(route('products.variants.update', $parent), ['variants' => $rows])->assertSessionHasNoErrors();
        $black->refresh();
        $this->assertSame('TSH-BLK-L', $black->sku);
        $this->assertEqualsWithDelta(55, (float) $black->price, 0.001);

        // الرصيد على المتغير، والبيع بالباركود من نقطة البيع
        $this->actingAs($this->owner)->put(route('products.adjust', $black), ['location_id' => $this->register->location_id, 'counted' => 10])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('products.adjust', $parent), ['location_id' => $this->register->location_id, 'counted' => 10])->assertStatus(422);
        $pos = $this->actingAs($this->owner)->get(route('pos', ['register' => \App\Models\CashRegister::whereHas('openSession')->value('id')]))->assertOk();
        $card = $pos->viewData('products')->firstWhere('id', $black->id);
        $this->assertSame(['تيشيرت قطن', 'أسود / L', $parent->id], [$card['group'], $card['variant'], $card['parent_id']]);
        $this->assertNull($pos->viewData('products')->firstWhere('id', $parent->id));
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $black->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => 110]],
        ])->assertCreated();
        $this->assertSame('تيشيرت قطن — أسود / L', Invoice::latest('id')->first()->items->first()->name);
        $this->assertEqualsWithDelta(8, (float) DB::table('stock_levels')->where(['product_id' => $black->id, 'location_id' => $this->register->location_id])->value('quantity'), 0.001);
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $parent->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 49]],
        ])->assertStatus(422);

        // شاشة الأصناف: صف واحد للأب برصيد متغيراته، والبحث بباركود المتغير يجيب الأب
        $this->actingAs($this->owner)->get(route('products', ['q' => '2000001000017']))->assertOk()->assertSee('تيشيرت قطن')->assertSee('6 متغير');
        $this->actingAs($this->owner)->get(route('products.variants', $parent))->assertOk()->assertSee('اللون \\ المقاس', false)->assertSee('TSH-BLK-L');
        $this->actingAs($this->owner)->getJson('/api/v1/products?register_id='.$this->register->id.'&q=TSH-BLK-L', ['Authorization' => 'Bearer '.$this->owner->createToken('t')->plainTextToken])
            ->assertOk()->assertJsonPath('data.0.parent_id', $parent->id)->assertJsonPath('data.0.variant.المقاس', 'L');
    }

    public function test_changing_options_adds_missing_combinations_and_deactivates_removed_ones_and_parent_edits_propagate(): void
    {
        $parent = $this->createParent();
        $this->actingAs($this->owner)->put(route('products.variants.options', $parent), ['options' => [['name' => 'المقاس', 'values' => 'S، M']]])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('products.variants.options', $parent), ['options' => [['name' => 'المقاس', 'values' => 'M، L']]])->assertSessionHasNoErrors();
        $v = $parent->fresh()->variants->keyBy(fn ($v) => $v->variant_values['المقاس']);
        $this->assertCount(3, $v);
        $this->assertFalse($v['S']->is_active);
        $this->assertTrue($v['L']->is_active);

        $this->actingAs($this->owner)->put(route('products.update', $parent), [
            'name' => 'تيشيرت قطن مصري', 'sku' => 'TSH', 'type' => 'service', 'unit' => 'حبة', 'price' => 49, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('تيشيرت قطن مصري — M', $v['M']->fresh()->name);
        $this->assertSame('stock', $parent->fresh()->type);

        // صنف عليه حركات ما يتحول لقالب
        $sold = Product::where('type', 'stock')->whereNull('parent_id')->firstOrFail();
        $level = (float) DB::table('stock_levels')->where(['product_id' => $sold->id, 'location_id' => $this->register->location_id])->value('quantity');
        $this->actingAs($this->owner)->put(route('products.adjust', $sold), ['location_id' => $this->register->location_id, 'counted' => $level + 3])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('products.variants.options', $sold), ['options' => [['name' => 'اللون', 'values' => 'أحمر']]])->assertSessionHasErrors('options');
        $this->actingAs($this->owner)->put(route('products.variants.options', $parent), ['options' => [['name' => 'المقاس', 'values' => implode(',', range(1, 201))]]])->assertSessionHasErrors('options');
    }
}
