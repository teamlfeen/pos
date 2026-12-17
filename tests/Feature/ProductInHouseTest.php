<?php

namespace Tests\Feature;

use App\Models\DataImport;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** TAS-3602: الصنف إما يُشترى من مورّد، أو تحضّره المنشأة (بدفعات أو عند البيع) بوصفة ولا مورّد له */
class ProductInHouseTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $supplier;

    private Product $flour;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->supplier = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'company', 'code' => 'S-IH', 'name' => 'مطاحن الاختبار', 'is_supplier' => true]);
        $this->save(['name' => 'دقيق اختبار', 'sku' => 'IH-FLOUR', 'type' => 'stock', 'unit' => 'غ', 'price' => 0, 'cost' => 0.01, 'preferred_supplier_id' => $this->supplier->id, 'is_purchasable' => 1])->assertSessionHasNoErrors();
        $this->flour = Product::where('sku', 'IH-FLOUR')->firstOrFail();
    }

    private function save(array $data, ?Product $product = null)
    {
        $data += ['is_active' => 1];

        return $this->actingAs($this->owner)->from(route('products'))
            ->{$product ? 'put' : 'post'}($product ? route('products.update', $product) : route('products.store'), $data);
    }

    public function test_bought_item_keeps_its_supplier_and_is_purchasable(): void
    {
        $this->assertSame([false, true, $this->supplier->id, 'stock'], [$this->flour->in_house, $this->flour->is_purchasable, $this->flour->preferred_supplier_id, $this->flour->formValues()['type']]);
    }

    public function test_produced_item_is_stocked_with_a_recipe_no_supplier_and_not_purchasable(): void
    {
        $this->save(['name' => 'كوكيز اختبار', 'sku' => 'IH-COOKIE', 'type' => 'produced', 'unit' => 'حبة', 'price' => 7, 'is_purchasable' => 1,
            'components' => [['component_id' => $this->flour->id, 'quantity' => 60]]])->assertSessionHasNoErrors();
        $p = Product::where('sku', 'IH-COOKIE')->firstOrFail();

        $this->assertSame(['stock', true, false, null], [$p->type, $p->in_house, $p->is_purchasable, $p->preferred_supplier_id]);
        $this->assertSame([60.0], $p->components->map(fn ($c) => (float) $c->pivot->quantity)->all());
        $v = $p->formValues();
        $this->assertSame('produced', $v['type']);
        $this->assertCount(1, $v['bundle_rows']);
        $this->assertTrue($p->madeInHouse());

        // قائمة الأصناف: «نُحضّره ونخزّنه» وحده، و«يُشترى من مورّد» بدونه
        $this->actingAs($this->owner)->get(route('products', ['type' => 'produced']))->assertOk()->assertSee('IH-COOKIE')->assertDontSee('IH-FLOUR');
        $this->actingAs($this->owner)->get(route('products', ['type' => 'stock']))->assertOk()->assertSee('IH-FLOUR')->assertDontSee('IH-COOKIE');
    }

    public function test_an_item_made_in_house_refuses_a_supplier(): void
    {
        foreach (['produced', 'made'] as $i => $type) {
            $this->save(['name' => 'محضَّر '.$i, 'sku' => 'IH-X'.$i, 'type' => $type, 'unit' => 'حبة', 'price' => 5, 'preferred_supplier_id' => $this->supplier->id])
                ->assertSessionHasErrors(['preferred_supplier_id' => __('الصنف الذي تحضّره بنفسك لا مورّد له: احذف المورّد، أو اختر «يُشترى من مورّد».')]);
        }
        $this->assertSame(0, Product::where('sku', 'like', 'IH-X%')->count());

        // المحضَّر عند البيع لا يُشترى
        $this->save(['name' => 'عصير اختبار', 'sku' => 'IH-JUICE', 'type' => 'made', 'unit' => 'كوب', 'price' => 9, 'is_purchasable' => 1])->assertSessionHasNoErrors();
        $this->assertFalse(Product::where('sku', 'IH-JUICE')->value('is_purchasable'));
    }

    public function test_switching_between_bought_and_produced(): void
    {
        $base = ['name' => 'دقيق اختبار', 'sku' => 'IH-FLOUR', 'unit' => 'غ', 'price' => 0, 'cost' => 0.01];
        $this->save($base + ['type' => 'produced', 'preferred_supplier_id' => ''], $this->flour)->assertSessionHasNoErrors();
        $this->assertSame([true, false, null], [$this->flour->fresh()->in_house, $this->flour->fresh()->is_purchasable, $this->flour->fresh()->preferred_supplier_id]);

        $this->save($base + ['type' => 'stock', 'is_purchasable' => 1, 'preferred_supplier_id' => $this->supplier->id], $this->flour)->assertSessionHasNoErrors();
        $this->assertSame([false, true, $this->supplier->id], [$this->flour->fresh()->in_house, $this->flour->fresh()->is_purchasable, $this->flour->fresh()->preferred_supplier_id]);
    }

    public function test_smart_reorder_cannot_give_an_in_house_item_a_supplier(): void
    {
        $this->save(['name' => 'كوكيز اختبار', 'sku' => 'IH-COOKIE', 'type' => 'produced', 'unit' => 'حبة', 'price' => 7])->assertSessionHasNoErrors();
        $p = Product::where('sku', 'IH-COOKIE')->firstOrFail();
        $this->actingAs($this->owner)->from(route('products'))->post(route('smart-reorder.assign'), ['product_id' => $p->id, 'supplier_id' => $this->supplier->id])
            ->assertSessionHasErrors('supplier_id');
        $this->assertNull($p->fresh()->preferred_supplier_id);
    }

    public function test_import_reads_produced_and_drops_its_supplier(): void
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF");
        foreach ([['Product Name', 'SKU', 'Price', 'Type', 'Supplier'], ['كوكيز مستورد', 'IH-IMP', '7', 'نحضره ونخزنه', 'مطاحن الاختبار']] as $r) {
            fputcsv($h, $r);
        }
        rewind($h);
        $this->actingAs($this->owner)->post(route('imports.store'), ['type' => 'products', 'file' => UploadedFile::fake()->createWithContent('data.csv', stream_get_contents($h))])->assertRedirect();
        $import = DataImport::latest('id')->firstOrFail();
        $this->post(route('imports.run', $import))->assertRedirect();

        $p = Product::where('sku', 'IH-IMP')->firstOrFail();
        $this->assertSame(['stock', true, false, null], [$p->type, $p->in_house, $p->is_purchasable, $p->preferred_supplier_id]);
    }
}
