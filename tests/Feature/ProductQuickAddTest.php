<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductQuickAddTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_add_product_from_editor_finder(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();

        // الرمز يتولّد، والوحدة الافتراضية حبة، والباركود ينحفظ، والرد فيه حقول المحررات
        $r = $this->actingAs($owner)->postJson(route('products.quick'), ['name' => 'كابل شحن سريع', 'price' => 35, 'cost' => 12.5, 'barcode' => '6281000000999'])
            ->assertCreated()->assertJsonPath('product.name', 'كابل شحن سريع')->assertJsonPath('product.unit', 'حبة')
            ->assertJsonPath('product.barcode', '6281000000999')->assertJsonPath('product.units', [])->assertJsonPath('product.type', 'stock');
        $p = Product::findOrFail($r->json('product.id'));
        $this->assertSame($owner->establishment_id, $p->establishment_id);
        $this->assertMatchesRegularExpression('/^P\d{5}$/', $p->sku);
        $this->assertTrue((bool) $p->is_active);
        $this->assertSame(['6281000000999'], $p->barcodes()->pluck('barcode')->all());
        $this->assertIsNumeric($r->json('product.vat'));

        // الرمز المكرر والباركود المستخدم يرفضون، والسعر مطلوب
        $this->postJson(route('products.quick'), ['name' => 'مكرر', 'price' => 1, 'sku' => $p->sku])->assertJsonValidationErrors('sku');
        $this->postJson(route('products.quick'), ['name' => 'مكرر', 'price' => 1, 'barcode' => '6281000000999'])->assertJsonValidationErrors('barcodes');
        $this->postJson(route('products.quick'), ['name' => 'بدون سعر'])->assertJsonValidationErrors('price');
        $this->postJson(route('products.quick'), ['name' => 'تركيب', 'price' => 50, 'type' => 'service'])->assertCreated()->assertJsonPath('product.type', 'service');

        // الكاشير بدون صلاحية المخزون ما يضيف أصناف
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->postJson(route('products.quick'), ['name' => 'x', 'price' => 1])->assertForbidden();

        // المحررات صارت بنافذة البحث بدل القائمة
        $this->actingAs($owner);
        foreach (['quotations.create', 'purchase-orders.create', 'purchase-requests.create'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('productFinder.attach', false)->assertDontSee('-products"><option', false);
        }
        $this->get(route('purchases.index'))->assertOk()->assertSee('data-picker="product"', false);
    }
}
