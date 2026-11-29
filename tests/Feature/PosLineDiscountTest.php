<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** خصم السطر في نقطة البيع: زر بدل الخانة، والصنف بسعر نهائي لا يقبل الخصم */
class PosLineDiscountTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($b) => $b->where('establishment_id', $this->owner->establishment_id))->whereHas('openSession')->first();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereDoesntHave('units')->whereDoesntHave('modifierGroups')->where('price', '>', 20)->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 10]);
        DB::table('promotions')->delete();
    }

    private function sell(float $discount)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'discount' => $discount]],
            'payments' => [['method' => 'cash', 'amount' => 99999]],
        ]);
    }

    public function test_final_price_product_rejects_a_line_discount_but_sells_without_one(): void
    {
        $this->sell(5)->assertCreated();

        $this->product->update(['no_discount' => true]);
        $this->sell(5)->assertStatus(422)->assertJsonValidationErrors('items');
        $this->sell(0)->assertCreated();
    }

    public function test_product_form_saves_the_final_price_flag_and_pos_receives_it(): void
    {
        $this->actingAs($this->owner)->put(route('products.update', $this->product), ['sku' => $this->product->sku, 'name' => $this->product->name, 'type' => 'stock', 'unit' => 'حبة', 'price' => (float) $this->product->price, 'is_active' => 1, 'no_discount' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($this->product->fresh()->no_discount);

        $html = $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $this->assertStringContainsString('"nod":true', $html);
        $this->assertStringContainsString('id="discMenu"', $html);
        $this->assertStringNotContainsString('data-f="discount"', $html);
    }
}
