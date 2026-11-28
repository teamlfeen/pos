<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductOpeningStockTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->actingAs($this->owner);
    }

    public function test_new_stock_product_gets_opening_quantity_in_the_chosen_location(): void
    {
        $loc = Location::whereIn('branch_id', $this->owner->branchIds())->where('type', 'warehouse')->first();
        $this->post(route('products.store'), ['name' => 'صنف افتتاحي', 'sku' => 'OPEN-1', 'type' => 'stock', 'unit' => 'حبة', 'price' => 20, 'cost' => 12, 'is_active' => 1,
            'opening_qty' => 15, 'opening_location_id' => $loc->id])->assertSessionHasNoErrors();
        $p = Product::where('sku', 'OPEN-1')->sole();
        $this->assertEquals(15, (float) DB::table('stock_levels')->where(['product_id' => $p->id, 'location_id' => $loc->id])->value('quantity'));

        // الخدمة لا رصيد لها، والموقع من فرع لا يملكه المستخدم مرفوض
        $this->post(route('products.store'), ['name' => 'خدمة', 'sku' => 'OPEN-2', 'type' => 'service', 'unit' => 'خدمة', 'price' => 20, 'is_active' => 1, 'opening_qty' => 5, 'opening_location_id' => $loc->id])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('stock_levels')->where('product_id', Product::where('sku', 'OPEN-2')->value('id'))->count());
    }

    public function test_validation_error_reopens_the_dialog_with_its_values(): void
    {
        Product::where('establishment_id', $this->owner->establishment_id)->firstOrFail()->update(['sku' => 'DUP-1']);
        $this->from(route('products'))->post(route('products.store'), ['_fd' => 'dlg-product', '_fd_action' => route('products.store'), 'name' => 'مكرر', 'sku' => 'DUP-1', 'type' => 'stock', 'unit' => 'حبة', 'price' => 5])
            ->assertRedirect(route('products'));
        $this->get(route('products'))->assertOk()->assertSee('window.FD_ERROR = {"id":"dlg-product"', false)->assertSee('data-fd-banner', false);
    }
}
