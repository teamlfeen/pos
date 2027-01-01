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

/**
 * التصنيع على مراحل (TAS-4024): خامة ← مُحضَّر يُقسَّم إلى حصص (كيكة كبيرة = 8 قطع، عجينة = 3 كرات) ← صنف بيع يأخذ حصة.
 * تكلفة الحصة من تكلفة المُحضَّر، والوصفة بأي وحدة، والإنتاج والبيع والمرتجع تخصم وتعيد المخزون الصحيح.
 */
class StagedManufacturingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
    }

    private function material(string $name, array $p): Product
    {
        $this->actingAs($this->owner)->post(route('products.materials.store'), $p + ['name' => $name, 'material_kind' => 'ingredient', 'costing' => 'manual', 'is_active' => 1])->assertSessionHasNoErrors();

        return Product::where(['establishment_id' => $this->owner->establishment_id, 'name' => $name])->firstOrFail();
    }

    private function qty(Product $p): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->value('quantity');
    }

    private function fill(array $items): void
    {
        $this->actingAs($this->owner)->post(route('stock-orders.store'), ['type' => 'fill', 'location_id' => $this->register->location_id, 'items' => $items])->assertSessionHasNoErrors();
    }

    private function sellable(string $name, float $price): Product
    {
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => $name, 'sku' => 'T'.crc32($name), 'type' => 'made', 'unit' => 'حبة', 'price' => $price, 'is_active' => 1])->assertSessionHasNoErrors();

        return Product::where(['establishment_id' => $this->owner->establishment_id, 'name' => $name])->firstOrFail();
    }

    public function test_cake_is_split_into_pieces_and_each_level_has_its_cost_stock_and_profit(): void
    {
        $flour = $this->material('دقيق الكيك', ['unit' => 'كجم', 'cost' => 6]);
        $eggs = $this->material('بيض الكيك', ['unit' => 'حبة', 'cost' => 0.6, 'purchase_unit' => 'كرتون', 'purchase_factor' => 30]);
        $sugar = $this->material('سكر الكيك', ['unit' => 'جرام', 'cost' => 0.01]);

        // الكيكة الكبيرة: وصفتها لكيكة كاملة بوحدات مختلفة (جرام من الكيلو، وكيلو من الجرام، وكرتون)، وتُقسَّم إلى 8 قطع
        $this->actingAs($this->owner)->post(route('products.materials.store'), [
            'name' => 'كيكة كبيرة', 'material_kind' => 'ingredient', 'costing' => 'components', 'is_active' => 1,
            'unit' => 'كيكة', 'portions' => 8, 'portion_unit' => 'قطعة', 'sale' => 'prep',
            'components' => [
                ['component_id' => $flour->id, 'quantity' => 500, 'unit' => 'جرام'],
                ['component_id' => $eggs->id, 'quantity' => 0.2, 'unit' => 'كرتون'],
                ['component_id' => $sugar->id, 'quantity' => 0.3, 'unit' => 'كجم'],
            ],
        ])->assertSessionHasNoErrors();
        $cake = Product::where('name', 'كيكة كبيرة')->firstOrFail();
        // الكيكة = 0.5 × 6 + 6 بيضات × 0.6 + 300 جرام × 0.01 = 9.60، والقطعة 1.20، والرصيد بالقطعة
        $this->assertSame(['قطعة', 8.0, 'كيكة', false], [$cake->unit, $cake->portions, $cake->batch_unit, $cake->is_sellable]);
        $this->assertEqualsWithDelta(1.2, (float) $cake->cost, 0.0001);
        $this->assertEqualsWithDelta(8, (float) $cake->units()->where('name', 'كيكة')->value('factor'), 0.001);
        $values = $cake->load('components', 'units', 'usedIn')->materialValues();
        $this->assertSame(['كيكة', 8.0, 'قطعة', 'prep'], [$values['unit'], $values['portions'], $values['portion_unit'], $values['sale']]);
        $this->assertSame(['component_id' => $flour->id, 'quantity' => 500.0, 'unit' => 'جرام'], $values['components'][0]);

        // قطعة الكيك: وصفتها «1 قطعة» من الكيكة، فتكلفتها تكلفة الكيكة ÷ 8 وربحها ظاهر
        $slice = $this->sellable('قطعة كيك', 5);
        $this->put(route('products.components', $slice), ['components' => [['component_id' => $cake->id, 'quantity' => 1, 'unit' => 'قطعة']]])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(1.2, (float) $slice->fresh()->cost, 0.0001);
        $this->assertSame(['component_id' => $cake->id, 'quantity' => 1.0, 'unit' => 'قطعة'], $slice->fresh()->load('components')->recipeRow($slice->fresh()->components->first()));
        // وبالوحدة الكاملة: نصف كيكة = 4 قطع
        $this->put(route('products.components', $slice), ['components' => [['component_id' => $cake->id, 'quantity' => 0.5, 'unit' => 'كيكة']]])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(4.8, (float) $slice->fresh()->cost, 0.0001);
        $this->put(route('products.components', $slice), ['components' => [['component_id' => $cake->id, 'quantity' => 1, 'unit' => 'صندوق']]])->assertSessionHasErrors('components');
        $this->put(route('products.components', $slice), ['components' => [['component_id' => $cake->id, 'quantity' => 1]]])->assertSessionHasNoErrors();

        // الإنتاج بالوحدة الكاملة: كيكتان = 16 قطعة، ويخصم خامات كيكتين بالضبط
        $this->fill([['product_id' => $flour->id, 'quantity' => 5], ['product_id' => $eggs->id, 'quantity' => 30], ['product_id' => $sugar->id, 'quantity' => 2000]]);
        [$f0, $e0, $s0] = [$this->qty($flour), $this->qty($eggs), $this->qty($sugar)];
        $this->post(route('stock-orders.store'), ['type' => 'production', 'location_id' => $this->register->location_id, 'items' => [['product_id' => $cake->id, 'quantity' => 2, 'unit' => 'batch']]])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(16, $this->qty($cake), 0.0001);
        $this->assertEqualsWithDelta($f0 - 1, $this->qty($flour), 0.0001);
        $this->assertEqualsWithDelta($e0 - 12, $this->qty($eggs), 0.0001);
        $this->assertEqualsWithDelta($s0 - 600, $this->qty($sugar), 0.0001);

        // بيع 3 قطع يخصم 3 قطع من الكيكة بتكلفتها، والقطعة المرتجعة قُطعت وقُدِّمت فلا تعود إلى الكيكة (كالمحضَّر عند البيع)
        $invoice = Invoice::findOrFail($this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $slice->id, 'quantity' => 3]], 'payments' => [['method' => 'cash', 'amount' => 100]],
        ])->assertCreated()->json('id'));
        $this->assertEqualsWithDelta(13, $this->qty($cake), 0.0001);
        $item = $invoice->items()->first();
        $this->assertEqualsWithDelta(1.2, (float) $item->unit_cost, 0.0001);
        $this->actingAs($this->owner)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'], 'reason' => 'تجربة',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(13, $this->qty($cake), 0.0001);
        $this->fill([['product_id' => $cake->id, 'quantity' => 1]]);

        // المُحضَّر للبيع أيضًا: سعر القطعة وسعر الكيكة كاملة، ويبقى في المواد الخام ويظهر في الأصناف
        $this->put(route('products.materials.update', $cake), [
            'name' => 'كيكة كبيرة', 'material_kind' => 'ingredient', 'costing' => 'components', 'is_active' => 1,
            'unit' => 'كيكة', 'portions' => 8, 'portion_unit' => 'قطعة', 'sale' => 'sell', 'price' => 6, 'batch_price' => 45,
            'components' => [['component_id' => $flour->id, 'quantity' => 500, 'unit' => 'جرام'], ['component_id' => $eggs->id, 'quantity' => 6], ['component_id' => $sugar->id, 'quantity' => 300]],
        ])->assertSessionHasNoErrors();
        $cake->refresh();
        $this->assertSame([true, 6.0], [$cake->is_sellable, (float) $cake->price]);
        $this->assertEqualsWithDelta(45, (float) $cake->units()->where('name', 'كيكة')->value('price'), 0.001);
        $this->get(route('products.materials'))->assertOk()->assertSee('كيكة كبيرة')->assertSee('data-portions', false)->assertSee('data-for-sale', false);
        $this->get(route('products'))->assertOk()->assertSee('كيكة كبيرة');
        // بيع الكيكة كاملة بوحدتها يخصم 8 قطع بسعر الكيكة، ومرتجعها يعيد 8 قطع
        $this->fill([['product_id' => $cake->id, 'quantity' => 2]]);
        $whole = Invoice::findOrFail($this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $cake->id, 'quantity' => 2, 'unit_id' => $cake->units()->where('name', 'كيكة')->value('id')]], 'payments' => [['method' => 'cash', 'amount' => 200]],
        ])->assertCreated()->json('id'));
        $this->assertEqualsWithDelta(45 / 1.15, (float) $whole->items()->first()->unit_price, 0.01); // السعر شامل الضريبة
        $this->assertEqualsWithDelta(9.6, (float) $whole->items()->first()->unit_cost, 0.0001);
        $this->assertEqualsWithDelta(0, $this->qty($cake), 0.0001);
        $this->post(route('invoices.returns', $whole), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $whole->items()->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'], 'reason' => 'تجربة',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(8, $this->qty($cake), 0.0001);

        // تغيير التقسيم إلى 12: الرصيد يتحول بالنسبة (8 قطع من 8 = 12 من 12)، و«1 قطعة» في وصفة القطعة تبقى قطعة
        $this->put(route('products.materials.update', $cake), [
            'name' => 'كيكة كبيرة', 'material_kind' => 'ingredient', 'costing' => 'components', 'is_active' => 1,
            'unit' => 'كيكة', 'portions' => 12, 'portion_unit' => 'قطعة', 'sale' => 'prep',
            'components' => [['component_id' => $flour->id, 'quantity' => 500, 'unit' => 'جرام'], ['component_id' => $eggs->id, 'quantity' => 6], ['component_id' => $sugar->id, 'quantity' => 300]],
        ])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(12, $this->qty($cake), 0.0001);
        $this->assertEqualsWithDelta(0.8, (float) $cake->fresh()->cost, 0.0001);
        $this->assertEqualsWithDelta(0.8, (float) $slice->fresh()->cost, 0.0001);
        $this->assertFalse($cake->fresh()->is_sellable);
        $this->assertEqualsWithDelta(12, (float) $cake->units()->where('name', 'كيكة')->value('factor'), 0.001);
    }

    public function test_material_units_table_sets_several_units_and_the_purchase_unit(): void
    {
        $milk = $this->material('حليب الوحدات', ['unit' => 'مل', 'cost' => 0.01, 'units_sent' => 1, 'purchase_unit' => 'كرتون',
            'units' => [['name' => 'علبة', 'factor' => 1000], ['name' => 'كرتون', 'factor' => 12000]]]);
        $units = $milk->units()->orderBy('sort')->get();
        $this->assertSame([['علبة', 1000.0, false], ['كرتون', 12000.0, true]], $units->map(fn ($u) => [$u->name, (float) $u->factor, $u->is_default_purchase])->all());
        // الوصفة تكتب الحليب بالعلبة أو باللتر (التحويل القياسي من المل)
        $this->assertSame(['مل' => 1.0, 'علبة' => 1000.0, 'كرتون' => 12000.0, 'لتر' => 1000.0], $milk->load('units')->recipeUnits());
        $values = $milk->load('components', 'usedIn')->materialValues();
        $this->assertSame('كرتون', $values['purchase_unit']);
        $this->assertCount(2, $values['units']);

        // التعديل: يبقى سطر العلبة برقمه (وسعره)، وتُحذف الوحدة المزالة، ووحدة الشراء تتغير
        $box = $units->first();
        $box->update(['price' => 9]);
        $base = ['name' => 'حليب الوحدات', 'material_kind' => 'ingredient', 'costing' => 'manual', 'unit' => 'مل', 'cost' => 0.01, 'is_active' => 1, 'units_sent' => 1];
        $this->put(route('products.materials.update', $milk), $base + ['purchase_unit' => 'علبة', 'units' => [['id' => $box->id, 'name' => 'علبة', 'factor' => 1000]]])->assertSessionHasNoErrors();
        $this->assertSame([[$box->id, 'علبة', true, 9.0]], $milk->units()->get()->map(fn ($u) => [$u->id, $u->name, $u->is_default_purchase, (float) $u->price])->all());

        // أخطاء: معامل 1، وتكرار، ووحدة شراء ليست من الوحدات
        $this->put(route('products.materials.update', $milk), $base + ['units' => [['name' => 'كوب', 'factor' => 1]]])->assertSessionHasErrors('units');
        $this->put(route('products.materials.update', $milk), $base + ['units' => [['name' => 'علبة', 'factor' => 1000], ['name' => 'علبة', 'factor' => 500]]])->assertSessionHasErrors('units');
        $this->put(route('products.materials.update', $milk), $base + ['purchase_unit' => 'كيس', 'units' => [['name' => 'علبة', 'factor' => 1000]]])->assertSessionHasErrors('purchase_unit');
    }

    public function test_dough_split_into_thirds_converts_without_rounding_error(): void
    {
        $flour = $this->material('دقيق العجين', ['unit' => 'كجم', 'cost' => 3]);
        $this->actingAs($this->owner)->post(route('products.materials.store'), [
            'name' => 'عجينة بيتزا', 'material_kind' => 'ingredient', 'costing' => 'components', 'is_active' => 1,
            'unit' => 'عجينة', 'portions' => 3, 'portion_unit' => 'كرة',
            'components' => [['component_id' => $flour->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $dough = Product::where('name', 'عجينة بيتزا')->firstOrFail();
        $this->assertEqualsWithDelta(1.0, (float) $dough->cost, 0.0001);

        // بيتزا وصفتها «1 كرة»: الكمية 1 بالضبط لا 0.3333
        $pizza = $this->sellable('بيتزا صغيرة', 20);
        $this->put(route('products.components', $pizza), ['components' => [['component_id' => $dough->id, 'quantity' => 1, 'unit' => 'كرة']]])->assertSessionHasNoErrors();
        $this->assertSame(1.0, (float) DB::table('product_components')->where(['product_id' => $pizza->id, 'component_id' => $dough->id])->value('quantity'));

        // إنتاج 3 كرات (عجينة واحدة) يخصم 1 كجم بالضبط، و12 كرة تخصم 4 كجم
        $this->fill([['product_id' => $flour->id, 'quantity' => 10]]);
        $this->post(route('stock-orders.store'), ['type' => 'production', 'location_id' => $this->register->location_id, 'items' => [['product_id' => $dough->id, 'quantity' => 3]]])->assertSessionHasNoErrors();
        $this->assertSame([3.0, 9.0], [$this->qty($dough), $this->qty($flour)]);
        $this->post(route('stock-orders.store'), ['type' => 'production', 'location_id' => $this->register->location_id, 'items' => [['product_id' => $dough->id, 'quantity' => 4, 'unit' => 'batch']]])->assertSessionHasNoErrors();
        $this->assertSame([15.0, 5.0], [$this->qty($dough), $this->qty($flour)]);

        // التقسيم يحتاج اسم الحصة، ولا يكون أقل من 2
        $this->post(route('products.materials.store'), ['name' => 'عجينة ناقصة', 'material_kind' => 'ingredient', 'costing' => 'components', 'unit' => 'عجينة', 'portions' => 4,
            'components' => [['component_id' => $flour->id, 'quantity' => 1]]])->assertSessionHasErrors('portion_unit');
        $this->post(route('products.materials.store'), ['name' => 'عجينة ناقصة', 'material_kind' => 'ingredient', 'costing' => 'components', 'unit' => 'عجينة', 'portions' => 1, 'portion_unit' => 'كرة',
            'components' => [['component_id' => $flour->id, 'quantity' => 1]]])->assertSessionHasErrors('portions');
    }
}
