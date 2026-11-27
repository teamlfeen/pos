<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardStockHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_stock_health_card_shows_items_running_out_and_dead_stock(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $loc = DB::table('locations')->whereIn('branch_id', $owner->branchIds())->value('id');
        [$fast, $slow] = Product::where('establishment_id', $owner->establishment_id)->where('type', 'stock')->where('has_variants', false)->where('is_active', true)->take(2)->get()->all();
        DB::table('stock_movements')->whereIn('product_id', [$fast->id, $slow->id])->delete();
        // السريع: 60 قطعة في 30 يوم (2/يوم) والرصيد 6 ← يكفي 3 أيام. البطيء: رصيد بدون أي بيع ← راكد
        DB::table('stock_levels')->updateOrInsert(['location_id' => $loc, 'product_id' => $fast->id], ['quantity' => 6, 'reorder_level' => 0]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $loc, 'product_id' => $slow->id], ['quantity' => 4, 'reorder_level' => 0]);
        DB::table('stock_movements')->insert(['location_id' => $loc, 'product_id' => $fast->id, 'quantity' => -60, 'reason' => 'sale', 'created_at' => now()->subDays(5)]);

        $h = $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('صحة المخزون')->assertSee('يكفي 3 يوم')->viewData('stockHealth');
        $this->assertTrue($h['soon']->contains('product_id', $fast->id));
        $this->assertGreaterThanOrEqual(1, $h['runout']);
        $this->assertGreaterThanOrEqual(1, $h['dead']);
        $this->assertGreaterThan(0, $h['buy_cost']);
    }
}
