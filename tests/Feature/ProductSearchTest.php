<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\CashRegister;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('sku', '!=', 'DELIVERY')->whereNull('parent_id')->firstOrFail();
        $this->product->update([
            'name' => 'مشغل أغاني للسيارة', 'name_en' => 'Car MP3 Player', 'sku' => 'CAR-MP3-PLAYER',
            'description' => 'بلوتوث ومنفذ USB', 'brand_id' => Brand::resolve($this->owner->establishment_id, 'Pioneer'),
        ]);
    }

    public function test_product_list_matches_words_in_any_order_across_fields(): void
    {
        foreach (['  CAR-MP3-PLAYER  ', 'car-mp3', 'للسيارة   مشغل', 'player car', 'pioneer', 'بلوتوث مشغل', '٣'] as $q) {
            $this->assertTrue($this->found($q), "«{$q}»");
        }
        $this->assertFalse($this->found('مشغل غير-موجود'));
    }

    private function found(string $q): bool
    {
        return $this->actingAs($this->owner)->get(route('products', ['q' => $q]))->assertOk()
            ->viewData('products')->contains('id', $this->product->id);
    }

    public function test_pos_sends_english_name_and_brand_for_search(): void
    {
        $register = CashRegister::whereHas('openSession')->first();

        $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->assertOk()
            ->assertSee('"en":"Car MP3 Player"', false)
            ->assertSee('"brand":"Pioneer"', false)
            ->assertSee('words.every(w => hay(p).includes(w))', false)
            ->assertSee('const SHORT_QTY = /^\\d{1,2}', false) // رقم بخانة أو خانتين = كمية
            ->assertSee('زيادة البند 2 بمقدار 5');
    }
}
