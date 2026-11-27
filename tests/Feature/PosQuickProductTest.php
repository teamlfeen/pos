<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosQuickProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_quick_product_with_opening_qty_at_register_location(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereIn('branch_id', $owner->branchIds())->first();

        $this->actingAs($owner)->get(route('pos', ['register' => $register->id]))->assertOk()->assertSee('newDlg', false);

        $res = $this->postJson(route('pos.products.quick', $register), ['type' => 'stock', 'name' => 'كوب حراري', 'price' => 20, 'cost' => 12, 'barcode' => '6290000000017', 'unit' => 'حبة', 'opening_qty' => 6])
            ->assertCreated()->assertJsonPath('product.name', 'كوب حراري')->assertJsonPath('product.stocked', true)
            ->assertJsonPath('product.barcodes.0.code', '6290000000017');
        $this->assertEquals(6, $res->json('product.stock'));
        $p = Product::findOrFail($res->json('product.id'));
        $this->assertEquals(6, DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $p->id])->value('quantity'));
        $this->assertSame('manual_fill', DB::table('stock_movements')->where('product_id', $p->id)->value('reason'));

        // خدمة: بدون رصيد، والباركود المكرر يرجع خطأ الحقل
        $this->postJson(route('pos.products.quick', $register), ['type' => 'service', 'name' => 'تغليف هدية', 'price' => 5, 'opening_qty' => 3])
            ->assertCreated()->assertJsonPath('product.stocked', false)->assertJsonPath('product.stock', 0);
        $this->postJson(route('pos.products.quick', $register), ['type' => 'stock', 'name' => 'مكرر', 'price' => 5, 'barcode' => '6290000000017'])->assertUnprocessable();
        $this->postJson(route('pos.products.quick', $register), ['type' => 'stock', 'name' => 'سالب', 'price' => 5, 'opening_qty' => -1])->assertUnprocessable()->assertJsonValidationErrors('opening_qty');

        // الكاشير بدون صلاحية المخزون
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        if (! $cashier->can('stock')) {
            $this->actingAs($cashier)->postJson(route('pos.products.quick', $register), ['type' => 'stock', 'name' => 'x', 'price' => 1])->assertForbidden();
        }
    }
}
