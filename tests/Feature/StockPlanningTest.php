<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\StockPlanning;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockPlanningTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Location $loc;

    private Product $a;

    private Product $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->loc = Location::orderBy('id')->first();
        [$this->a, $this->b] = Product::where('type', 'stock')->where('has_variants', false)->where('track_batches', false)->whereDoesntHave('units')->take(2)->get()->all();
        DB::table('stock_movements')->where('location_id', $this->loc->id)->whereIn('product_id', [$this->a->id, $this->b->id])->delete();
        DB::table('purchase_order_items')->whereIn('product_id', [$this->a->id, $this->b->id])->delete();
        foreach ([[$this->a, 10], [$this->b, 7]] as [$p, $q]) {
            DB::table('stock_levels')->updateOrInsert(['location_id' => $this->loc->id, 'product_id' => $p->id], ['quantity' => $q, 'reorder_level' => 0]);
        }
        $this->a->update(['cost' => 4]);
        $this->b->update(['cost' => 6]);
        // أ: انباع 30 خلال آخر 30 يوم (1 باليوم) ومرتجع 0؛ ب: ما انباع
        foreach ([12, 10, 8] as $i => $q) {
            DB::table('stock_movements')->insert(['location_id' => $this->loc->id, 'product_id' => $this->a->id, 'quantity' => -$q, 'unit_cost' => 4,
                'reason' => 'sale', 'created_at' => now()->subDays(5 + $i * 7)]);
        }
        DB::table('stock_movements')->insert(['location_id' => $this->loc->id, 'product_id' => $this->a->id, 'quantity' => -50, 'unit_cost' => 4,
            'reason' => 'sale', 'created_at' => now()->subDays(45)]); // خارج نافذة الـ30
    }

    private function row(int $days = 30, int $target = 30, ?Product $p = null): object
    {
        return StockPlanning::plan($this->owner->establishment_id, collect([$this->loc->id]), $days, $target)->firstWhere('product_id', ($p ?? $this->a)->id);
    }

    public function test_velocity_cover_and_suggestion_net_of_open_orders(): void
    {
        $r = $this->row();
        $this->assertEqualsWithDelta(1, $r->velocity, 0.001);
        $this->assertEqualsWithDelta(10, $r->cover, 0.001);
        $this->assertEquals(20, $r->suggested); // 30 يوم × 1 − 10

        $supplier = Party::where('is_supplier', true)->whereNotNull('vat_number')->first();
        $this->actingAs($this->owner)->post(route('purchase-orders.store'), [
            'party_id' => $supplier->id, 'location_id' => $this->loc->id, 'expected_on' => now()->addDays(3)->toDateString(), 'then' => 'send',
            'items' => [['product_id' => $this->a->id, 'quantity' => 6, 'unit_cost' => 4]],
        ])->assertRedirect();
        $r = $this->row();
        $this->assertEquals(6, $r->on_order);
        $this->assertEquals(14, $r->suggested);

        $this->assertEquals(80 / 60 * 60 - 10 - 6, $this->row(60, 60)->suggested); // 80 خلال 60 يوم، يغطي شهرين
    }

    public function test_reorder_level_floor_and_dead_stock(): void
    {
        DB::table('stock_levels')->where(['location_id' => $this->loc->id, 'product_id' => $this->b->id])->update(['reorder_level' => 8]);
        $b = $this->row(p: $this->b);
        $this->assertNull($b->cover);
        $this->assertEquals(9, $b->suggested); // ما يتباع بس تحت حد الطلب ← يرجع لضعف الحد (16 − 7)

        $this->actingAs($this->owner)->get(route('reports.show', ['stock-planning', 'plan_view' => 'dead', 'location' => $this->loc->id]))->assertOk()
            ->assertSee($this->b->name)->assertDontSee($this->a->name)->assertSee('لم يُبع إطلاقًا')->assertSee('42.00'); // 7 × 6
    }

    public function test_report_views_and_purchase_order_prefill(): void
    {
        $this->actingAs($this->owner)->get(route('reports.show', ['stock-planning', 'location' => $this->loc->id]))->assertOk()
            ->assertSee($this->a->name)->assertSee('أمر شراء بالمقترح')->assertSee(route('smart-reorder.index', ['location' => $this->loc->id, 'target' => 30]))->assertSee('80.00'); // 20 × 4
        $this->get(route('reports.show', ['stock-planning', 'plan_view' => 'abc']))->assertOk()->assertSee('فئة A');
        $this->get(route('reports.show', ['stock-planning']))->assertOk()->assertSee('أمر شراء بالمقترح')->assertDontSee('اضبط حدود الطلب'); // بدون موقع: المراجعة لكل المواقع، وحد الطلب لموقع واحد فقط

        $this->get(route('purchase-orders.create', ['plan' => $this->loc->id, 'days' => 30, 'target' => 30]))->assertOk()
            ->assertSee('الكميات مقترحة حسب بيع آخر 30 يوم')->assertSee('"product_id":'.$this->a->id, false);
        $this->get(route('purchase-orders.create', ['plan' => $this->loc->id]))->assertOk()->assertSee('املأ حسب سرعة البيع');
    }

    public function test_runout_alert_for_items_ending_within_a_week(): void
    {
        DB::table('stock_levels')->where(['location_id' => $this->loc->id, 'product_id' => $this->a->id])->update(['quantity' => 3]); // يكفي 3 أيام
        \App\Support\Alerts::forget($this->owner);
        $alert = collect(\App\Support\Alerts::for($this->owner->fresh()))->firstWhere('key', 'stock_runout');
        $this->assertNotNull($alert);
        $this->assertGreaterThanOrEqual(1, $alert['count']);
    }

    public function test_auto_reorder_levels_from_velocity(): void
    {
        $this->actingAs($this->owner)->get(route('reports.show', ['stock-planning', 'location' => $this->loc->id]))->assertSee('اضبط حدود الطلب من سرعة البيع');
        $this->post(route('stock-planning.reorder-levels'), ['location' => $this->loc->id, 'days' => 30])->assertRedirect()->assertSessionHas('status');
        $lvl = fn ($p) => (float) DB::table('stock_levels')->where(['location_id' => $this->loc->id, 'product_id' => $p->id])->value('reorder_level');
        $this->assertEquals(10, $lvl($this->a)); // 1 باليوم × 10 أيام
        $this->assertEquals(0, $lvl($this->b)); // ما انباع ← ما يتغير
        $this->post(route('stock-planning.reorder-levels'), ['location' => $this->loc->id])->assertSessionHas('status', 'حدود الطلب مضبوطة مسبقًا — لا يوجد تغيير.');

        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->post(route('stock-planning.reorder-levels'), ['location' => $this->loc->id])->assertForbidden();
    }
}
