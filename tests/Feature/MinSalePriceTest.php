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

/** تعديل السعر في نقطة البيع مع «أقل سعر بيع» للصنف */
class MinSalePriceTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private User $manager;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->manager = User::where('email', 'manager@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->first();
        $this->product = Product::where('establishment_id', $this->cashier->establishment_id)->where('type', 'stock')->where('branch_pricing', false)
            ->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->first();
        $this->product->update(['price' => 100, 'min_price' => 80]);
        DB::table('promotions')->update(['is_active' => false]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
    }

    private function sale(User $user, array $line): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2] + $line],
            'payments' => [['method' => 'cash', 'amount' => 500]],
        ]);
    }

    private function gross(float $price): float
    {
        return $this->manager->establishment->prices_include_vat ? $price : round($price * 1.15, 2);
    }

    public function test_manager_changes_the_price_down_to_the_minimum_only(): void
    {
        $this->assertTrue($this->manager->can('price-override'));
        $this->sale($this->manager, ['price' => 79])->assertStatus(422)->assertJsonPath('errors.items.0', fn ($m) => str_contains($m, 'بأقل من أقل سعر بيع'));
        $this->sale($this->manager, ['price' => 85])->assertCreated();
        $this->assertEquals($this->gross(170), (float) Invoice::latest('id')->first()->total);

        // الخصم اليدوي كذلك: 2 × 85 − 20 = 75 للحبة
        $this->sale($this->manager, ['price' => 85, 'discount' => 20])->assertStatus(422);
        // والسعر فوق الرسمي مسموح
        $this->sale($this->manager, ['price' => 120])->assertCreated();
    }

    public function test_cashier_cannot_change_a_priced_product_but_types_the_price_of_an_unpriced_one(): void
    {
        $this->assertFalse($this->cashier->can('price-override'));
        $this->sale($this->cashier, ['price' => 90])->assertCreated();
        $this->assertEquals($this->gross(200), (float) Invoice::latest('id')->first()->total); // تجاهل السعر: بيع بالسعر الرسمي

        $this->product->update(['price' => 0, 'min_price' => null]);
        $this->sale($this->cashier, ['price' => 30])->assertCreated();
        $this->assertEquals($this->gross(60), (float) Invoice::latest('id')->first()->total);
    }

    public function test_product_form_validates_and_saves_the_minimum_and_pos_receives_it(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $form = ['name' => 'صنف الحد', 'sku' => 'MIN-1', 'type' => 'stock', 'unit' => 'حبة', 'price' => 50];
        $this->actingAs($owner)->post(route('products.store'), $form + ['min_price' => 60])->assertSessionHasErrors(['min_price' => 'أقل سعر بيع يجب ألا يتجاوز سعر البيع.']);
        $this->actingAs($owner)->post(route('products.store'), $form + ['min_price' => 45])->assertSessionHasNoErrors();
        $p = Product::where('sku', 'MIN-1')->firstOrFail();
        $this->assertSame(45.0, (float) $p->formValues()['min_price']);
    }

    public function test_quotation_cannot_go_below_the_minimum(): void
    {
        $data = ['branch_id' => $this->register->branch_id, 'buyer_name' => 'عميل', 'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price' => 50]]];
        $errors = $this->actingAs($this->manager)->post(route('quotations.store'), $data)->assertSessionHasErrors('items')->getSession()->get('errors')->get('items');
        $this->assertStringContainsString('بأقل من أقل سعر بيع', $errors[0]);
        $data['items'][0]['price'] = 80;
        $this->post(route('quotations.store'), $data)->assertSessionHasNoErrors();
    }
}
