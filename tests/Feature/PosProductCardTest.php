<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-2998: بطاقة الصنف في نقطة البيع — الصورة والاسم والسعر والحالة (متوفر، قليل عند حد الطلب، نفد، بلا تتبع) */
class PosProductCardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->actingAs($this->owner);
    }

    private function posProducts()
    {
        return collect($this->get(route('pos', ['register' => $this->register->id]))->assertOk()->viewData('products'));
    }

    private function stocked(string $sku, float $qty, float $reorder): Product
    {
        $p = Product::create(['establishment_id' => $this->owner->establishment_id, 'name' => $sku.' - صنف البطاقة', 'sku' => $sku,
            'type' => 'stock', 'price' => 10, 'cost' => 5, 'is_active' => true, 'is_sellable' => true]);
        DB::table('stock_levels')->insert(['product_id' => $p->id, 'location_id' => $this->register->location_id, 'quantity' => $qty, 'reorder_level' => $reorder,
            'created_at' => now(), 'updated_at' => now()]);

        return $p;
    }

    public function test_reorder_level_of_the_register_location_marks_low_stock(): void
    {
        $low = $this->stocked('CARD-LOW', 3, 5);
        $plain = $this->stocked('CARD-OK', 40, 0);
        $list = $this->posProducts();

        $l = $list->firstWhere('id', $low->id);
        $this->assertTrue($l['stocked']);
        $this->assertSame(3.0, (float) $l['stock']);
        $this->assertSame(5.0, $l['low']);
        $this->assertNull($list->firstWhere('id', $plain->id)['low']); // بلا حد طلب: لا «قليل»

        // حد الطلب في موقع آخر لا يؤثر على صندوق هذا الموقع
        DB::table('stock_levels')->where('product_id', $low->id)->update(['location_id' => DB::table('locations')->where('id', '!=', $this->register->location_id)->value('id')]);
        $this->assertNull($this->posProducts()->firstWhere('id', $low->id)['low']);
    }

    public function test_pos_page_renders_the_card_grid_with_status_labels(): void
    {
        $this->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('class="ptile"', false)
            ->assertSee('function tileState', false)
            ->assertSee('function tileName', false)
            ->assertSee('بلا تتبع للمخزون');
    }
}
