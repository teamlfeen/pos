<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الإضافة من قوائم الاختيار عند عدم وجود الطرف أو الصنف */
class PickerAddTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplier_and_purchase_product_pickers_allow_adding_new(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();

        $products = $this->actingAs($owner)->get(route('products'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="preferred_supplier_id"[^>]*data-picker="supplier"(?![^>]*data-picker-add="0")/', $products);

        // صفوف فاتورة المشتريات: إضافة صنف لمن عنده صلاحية المخزون، والصنف الجديد يدخل قائمة الصفحة
        $this->get(route('purchases.index'))->assertOk()->assertSee('data-picker="product" data-picker-add="1"', false)->assertSee("addEventListener('picker:created'", false);

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        if ($cashier->can('purchase') && ! $cashier->can('stock')) {
            $this->actingAs($cashier)->get(route('purchases.index'))->assertSee('data-picker-add="0"', false);
        }
    }
}
