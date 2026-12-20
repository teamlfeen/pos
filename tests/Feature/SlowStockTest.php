<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Services\SlowStock;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** المخزون الراكد (TAS-3181): درجات الركود من الحركة الفعلية، والعرض المقترح بحدود الهامش، وإنشاؤه بضغطة */
class SlowStockTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    private int $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->owner->establishment->update(['prices_include_vat' => false]);
        $this->branch = Branch::where('establishment_id', $this->owner->establishment_id)->orderBy('id')->firstOrFail();
        $this->location = (int) DB::table('locations')->where('branch_id', $this->branch->id)->where('is_sellable', true)->orderBy('id')->value('id');
    }

    /** صنف برصيد استُلم قبل receivedDaysAgo، ومبيعاته [أيام مضت => كمية] */
    private function item(string $sku, float $price, float $cost, float $stock, int $receivedDaysAgo, array $sales = [], ?int $location = null, bool $noDiscount = false): Product
    {
        $loc = $location ?? $this->location;
        $p = Product::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'صنف '.$sku, 'type' => 'stock', 'unit' => 'pcs', 'price' => $price, 'cost' => $cost, 'sku' => $sku, 'is_active' => true, 'no_discount' => $noDiscount]);
        $sold = array_sum($sales);
        DB::table('stock_movements')->insert(['location_id' => $loc, 'product_id' => $p->id, 'quantity' => $stock + $sold, 'unit_cost' => $cost, 'reason' => 'purchase', 'created_at' => now()->subDays($receivedDaysAgo)]);
        foreach ($sales as $ago => $qty) {
            DB::table('stock_movements')->insert(['location_id' => $loc, 'product_id' => $p->id, 'quantity' => -$qty, 'unit_cost' => $cost, 'reason' => 'sale', 'created_at' => now()->subDays($ago)]);
        }
        DB::table('stock_levels')->updateOrInsert(['location_id' => $loc, 'product_id' => $p->id], ['quantity' => $stock]);

        return $p;
    }

    private function rows()
    {
        return SlowStock::rows($this->owner->establishment->fresh(), collect([$this->branch->id]))->keyBy('product_id');
    }

    public function test_items_are_graded_from_their_real_movement_and_new_or_moving_items_are_left_out(): void
    {
        $dead = $this->item('DEAD', 100, 40, 10, 200);
        $stagnant = $this->item('STAG', 100, 40, 10, 200, [60 => 2]);
        $slow = $this->item('SLOW', 100, 40, 500, 200, [5 => 1]);
        $moving = $this->item('MOVE', 100, 40, 10, 200, [1 => 5, 3 => 5, 10 => 5]);
        $new = $this->item('NEW', 100, 40, 10, 10);
        $rows = $this->rows();

        $this->assertSame('dead', $rows[$dead->id]['grade']);
        $this->assertNull($rows[$dead->id]['last_sale']);
        $this->assertSame(400.0, $rows[$dead->id]['value']);
        $this->assertSame('stagnant', $rows[$stagnant->id]['grade']);
        $this->assertSame(60, $rows[$stagnant->id]['idle']);
        $this->assertSame('slow', $rows[$slow->id]['grade']);
        $this->assertGreaterThan(90, $rows[$slow->id]['cover']);
        $this->assertFalse($rows->has($moving->id));
        $this->assertFalse($rows->has($new->id)); // لم يأخذ فرصته (أحدث من 30 يومًا)
        // الميت أولًا
        $this->assertSame('dead', SlowStock::rows($this->owner->establishment, collect([$this->branch->id]))->first()['grade']);
    }

    public function test_last_sale_today_or_yesterday_is_worded_as_today_and_yesterday(): void
    {
        // BUG-4425: لا «منذ 0 يومًا» ولا «منذ 1 يومًا»
        $this->item('TODAY', 100, 40, 500, 200, [0 => 1]);
        $this->item('YEST', 100, 40, 500, 200, [1 => 1]);
        $this->item('WEEK', 100, 40, 500, 200, [7 => 1]);

        $this->actingAs($this->owner)->get(route('promotions.slow-stock'))->assertOk()
            ->assertSee('صنف TODAY')->assertSee('أمس')->assertSee('منذ 7 يومًا')
            ->assertDontSee('منذ 0 يومًا')->assertDontSee('منذ 1 يومًا');
    }

    public function test_the_suggested_discount_follows_the_grade_and_never_eats_the_minimum_margin(): void
    {
        $rows = collect([
            'wide' => $this->item('W', 100, 40, 10, 200),            // ميت: 30% (الحد 55%)
            'mid' => $this->item('M', 100, 70, 10, 200),             // ميت: الهامش يسمح بـ 25% فقط ← اشترِ 2 والثالث بخصم 70%
            'thin' => $this->item('T', 100, 92, 10, 200),            // هامش 8% − 5% = لا خصم ← مراجعة
            'final' => $this->item('F', 100, 40, 10, 200, [], null, true), // سعر نهائي
        ])->map(fn ($p) => $this->rows()[$p->id]['suggestion']);

        $this->assertSame(['type' => 'percent', 'value' => 30], array_intersect_key($rows['wide'], ['type' => 1, 'value' => 1]));
        $this->assertSame(55, $rows['wide']['max']);
        $this->assertSame('bxgy', $rows['mid']['type']);
        $this->assertSame(25, $rows['mid']['max']);
        $this->assertSame(70, $rows['mid']['value']); // متوسط الخصم على 3 قطع ≈ 23% ≤ 25%
        $this->assertSame('review', $rows['thin']['type']);
        $this->assertSame('margin', $rows['thin']['reason']);
        $this->assertSame('review', $rows['final']['type']);

        // أدنى هامش يحدده التاجر
        SlowStock::saveSettings($this->owner->establishment, ['min_margin' => 40] + SlowStock::DEFAULTS);
        $this->assertSame(40, $this->rows()[Product::where('sku', 'W')->value('id')]['suggestion']['max']); // 100 − 40 × 1.4 = 44 ← 40
    }

    public function test_an_item_selling_in_another_branch_is_suggested_for_transfer(): void
    {
        $other = Branch::where('establishment_id', $this->owner->establishment_id)->where('id', '!=', $this->branch->id)->first()
            ?? Branch::create(['establishment_id' => $this->owner->establishment_id, 'activity_id' => $this->branch->activity_id, 'code' => 'B2', 'name' => 'فرع الشمال']);
        $otherLoc = (int) (DB::table('locations')->where('branch_id', $other->id)->where('is_sellable', true)->value('id')
            ?? $other->locations()->create(['type' => 'showroom', 'code' => 'SRN', 'name' => 'معرض الشمال'])->id);
        $p = $this->item('TR', 100, 40, 20, 200);
        DB::table('stock_movements')->insert(['location_id' => $otherLoc, 'product_id' => $p->id, 'quantity' => -9, 'unit_cost' => 40, 'reason' => 'sale', 'created_at' => now()->subDays(3)]);

        $s = SlowStock::rows($this->owner->establishment, collect([$this->branch->id, $other->id]))->firstWhere('product_id', $p->id)['suggestion'];
        $this->assertSame('transfer', $s['type']);
        $this->assertSame($other->id, $s['transfer']['branch_id']);
        $this->assertSame(3.0, (float) $s['transfer']['qty']); // يبيع 0.1 يوميًا ← يكفيه شهر 3 قطع
    }

    public function test_the_owner_creates_the_suggested_promotions_in_one_click_and_they_are_not_suggested_again(): void
    {
        $a = $this->item('PA', 100, 40, 10, 200);
        $b = $this->item('PB', 50, 20, 10, 200);
        $c = $this->item('PC', 100, 40, 10, 200, [60 => 1]);

        // كود خصم لكل الأصناف (مثل كود مؤثر) لا يُعد عرض تصريف
        Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'كود مؤثر', 'code' => 'INF10', 'type' => 'percent', 'value' => 10, 'scope' => 'all', 'is_active' => true]);
        $this->assertNull($this->rows()[$a->id]['promotion']);
        $this->actingAs($this->owner)->get(route('promotions.slow-stock'))->assertOk()->assertSee('data-slow-stats', false)->assertSee('صنف PA')->assertSee('خصم 30%');
        $this->post(route('promotions.slow-stock.promote'), ['items' => [$this->branch->id.':'.$a->id, $this->branch->id.':'.$b->id, $this->branch->id.':'.$c->id]])
            ->assertRedirect(route('promotions.index'))->assertSessionHas('status');

        $promos = Promotion::where('establishment_id', $this->owner->establishment_id)->where('name', 'like', 'تصريف المخزون الراكد%')->get();
        $this->assertCount(2, $promos); // ميتان بخصم 30% في عرض واحد، والراكد بخصم 20%
        $dead = $promos->firstWhere('value', 30.0);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $dead->product_ids);
        $this->assertSame('percent', $dead->type);
        $this->assertSame('active', $dead->state());
        $this->assertEqualsWithDelta(14, now()->diffInDays($dead->ends_at), 1);

        $this->assertNotNull($this->rows()[$a->id]['promotion']);
        $this->get(route('promotions.slow-stock'))->assertSee('عليه عرض');
        $this->post(route('promotions.slow-stock.promote'), ['items' => [$this->branch->id.':'.$a->id]])->assertSessionHas('warning');
        $this->assertSame(2, Promotion::where('name', 'like', 'تصريف المخزون الراكد%')->count());
    }

    public function test_thresholds_are_saved_with_limits_and_the_page_alert_and_report_link_follow_them(): void
    {
        $p = $this->item('ST', 100, 40, 10, 50, [50 => 1]);
        $this->actingAs($this->owner);
        $this->assertSame('stagnant', $this->rows()[$p->id]['grade']);

        $this->put(route('promotions.slow-stock.settings'), ['stagnant_days' => 60, 'dead_days' => 40] + SlowStock::DEFAULTS)->assertSessionHasErrors('dead_days');
        $this->put(route('promotions.slow-stock.settings'), ['stagnant_days' => 60, 'dead_days' => 120] + SlowStock::DEFAULTS)->assertSessionHasNoErrors();
        $this->assertSame(60, SlowStock::settings($this->owner->establishment->fresh())['stagnant_days']);
        $this->assertSame('slow', $this->rows()[$p->id]['grade']); // لم يعد راكدًا، لكن رصيده يكفي 900 يوم

        $this->get(route('promotions.slow-stock', ['grade' => 'dead']))->assertOk();
        $this->get(route('reports.show', ['stock-planning', 'plan_view' => 'dead']))->assertOk();
        $this->item('AL', 100, 40, 10, 200);
        \Illuminate\Support\Facades\Cache::flush();
        $alerts = collect(\App\Support\Alerts::for($this->owner->fresh()));
        $this->assertSame(1, $alerts->where('key', 'slow_stock')->count());
    }

    public function test_only_users_who_manage_promotions_open_the_page(): void
    {
        $cashier = User::where('establishment_id', $this->owner->establishment_id)->where('role', '!=', 'owner')->get()->first(fn ($u) => ! $u->can('settings'));
        $this->assertNotNull($cashier);
        $this->actingAs($cashier)->get(route('promotions.slow-stock'))->assertForbidden();
        $this->post(route('promotions.slow-stock.promote'))->assertForbidden();
    }
}
