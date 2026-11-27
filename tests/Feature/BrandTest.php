<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_brand_typed_in_product_form_is_reused_case_insensitively_and_cleared(): void
    {
        $base = ['sku' => 'BR-1', 'name' => 'باور بانك', 'type' => 'stock', 'unit' => 'حبة', 'price' => 120, 'is_active' => 1];
        $this->actingAs($this->owner)->post(route('products.store'), $base + ['brand' => ' anker '])->assertSessionHasNoErrors();
        $p = Product::where('sku', 'BR-1')->first();
        $this->assertSame('Anker', $p->brand->name); // نفس ماركة السيدر
        $this->assertSame(1, Brand::where('establishment_id', $this->owner->establishment_id)->whereRaw('LOWER(name) = ?', ['anker'])->count());
        $this->assertSame('Anker', $p->formValues()['brand']);

        $this->put(route('products.update', $p), $base + ['brand' => 'شاومي'])->assertSessionHasNoErrors();
        $this->assertSame('شاومي', $p->fresh()->brand->name);
        $this->put(route('products.update', $p), $base + ['brand' => ''])->assertSessionHasNoErrors();
        $this->assertNull($p->fresh()->brand_id);
    }

    public function test_products_filtered_by_brand_and_supplier_and_variants_inherit_brand(): void
    {
        $anker = Brand::where('name', 'Anker')->first();
        $skus = $this->actingAs($this->owner)->get(route('products', ['brand' => $anker->id]))->assertOk()->viewData('products')->pluck('sku')->sort()->values()->all();
        $this->assertSame(['1001', '1002'], $skus); // الأطقم والمبيعات التجريبية ما تنزرع في الاختبارات
        $shoe = Product::withTemplates()->where('sku', 'SHOE')->first();
        $this->assertSame(0, Product::where('parent_id', $shoe->id)->where(fn ($q) => $q->whereNull('brand_id')->orWhere('brand_id', '!=', $shoe->brand_id))->count());

        $supplier = \App\Models\Party::where('is_supplier', true)->first();
        Product::where('sku', '1004')->update(['preferred_supplier_id' => $supplier->id]);
        $this->assertContains('1004', $this->get(route('products', ['supplier' => $supplier->id]))->assertOk()->viewData('products')->pluck('sku')->all());
    }

    public function test_sales_by_brand_report(): void
    {
        $this->actingAs($this->owner)->get(route('reports.show', ['sales-by-brand', 'range' => 'year']))->assertOk()->assertSee('المبيعات حسب الماركة')->assertSee('الأصناف المباعة');
    }
}
