<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\StockTurnover;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockTurnoverTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Location $loc;

    private Party $supplier;

    /** @var Product[] سريع، بطيء، راكد */
    private array $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        Addons::enableFor($this->owner->establishment, 'smart_purchasing');
        $this->loc = Location::whereIn('branch_id', $this->owner->branchIds())->orderBy('id')->first();
        $this->supplier = Party::where('is_supplier', true)->orderBy('id')->first();
        DB::table('stock_movements')->whereIn('reason', ['sale', 'sale_return', 'production_use', 'free_item'])->delete();
        DB::table('stock_levels')->update(['reorder_level' => 0, 'quantity' => 0]);
        PurchaseRequest::query()->update(['status' => 'cancelled']);
        PurchaseOrder::query()->update(['status' => 'cancelled']);
        Product::query()->update(['preferred_supplier_id' => null, 'created_at' => now()->subYear()]);
        $this->p = Product::where('type', 'stock')->where('has_variants', false)->whereNull('parent_id')->where('in_house', false)->whereDoesntHave('units')->orderBy('id')->take(3)->get()->all();
        $this->assertCount(3, $this->p);
        [$fast, $slow, $dead] = $this->p;
        $fast->update(['preferred_supplier_id' => $this->supplier->id, 'cost' => 10]);
        // سريع: 10 كل يوم 12 أسبوعًا (70 أسبوعيًا)، ورصيده 30 = 3 أيام
        for ($d = 1; $d <= 84; $d++) {
            $this->sale($fast, 10, $d);
        }
        $this->level($fast, 30);
        // بطيء: قطعتان في أسبوعين فقط، ورصيده 50
        $this->sale($slow, 1, 10);
        $this->sale($slow, 1, 40);
        $this->level($slow, 50);
        // راكد: رصيد بلا بيع
        $this->level($dead, 20);
    }

    private function sale(Product $p, float $q, int $daysAgo): void
    {
        DB::table('stock_movements')->insert(['location_id' => $this->loc->id, 'product_id' => $p->id, 'quantity' => -$q, 'unit_cost' => 1,
            'reason' => 'sale', 'created_at' => now()->subDays($daysAgo)->setTime(12, 0)]);
    }

    private function level(Product $p, float $qty, float $reorder = 0): void
    {
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->loc->id, 'product_id' => $p->id], ['quantity' => $qty, 'reorder_level' => $reorder]);
    }

    private function rows(): \Illuminate\Support\Collection
    {
        return StockTurnover::rows($this->owner->establishment->fresh(), collect([$this->loc->id]))->keyBy('product_id');
    }

    public function test_classifies_speed_abc_xyz_and_dynamic_reorder_point(): void
    {
        [$fast, $slow, $dead] = $this->p;
        $rows = $this->rows();

        $f = $rows[$fast->id];
        $this->assertSame('fast', $f['speed']);
        $this->assertSame('A', $f['abc']);
        $this->assertSame('X', $f['xyz']);
        $this->assertEqualsWithDelta(10, $f['velocity'], 0.2);
        $this->assertSame(7, $f['lead']); // لا أوامر سابقة: المدة الافتراضية
        $this->assertFalse($f['lead_measured']);
        $this->assertEqualsWithDelta(ceil($f['velocity'] * 7 + $f['safety']), $f['rop'], 0.001);
        $this->assertTrue($f['below']);
        $this->assertSame(12, $f['weeks_active']);

        $this->assertSame('slow', $rows[$slow->id]['speed']);
        $this->assertSame('Z', $rows[$slow->id]['xyz']);
        $this->assertSame('dead', $rows[$dead->id]['speed']);
        $this->assertSame(0.0, $rows[$dead->id]['rop']);
        $this->assertFalse($rows[$dead->id]['below']);
    }

    public function test_new_item_without_sales_is_not_dead_and_expiry_is_flagged(): void
    {
        [, , $dead] = $this->p;
        $dead->forceFill(['created_at' => now()->subDays(3)])->save();
        DB::table('stock_batches')->insert(['product_id' => $dead->id, 'location_id' => $this->loc->id, 'batch_no' => 'B1', 'quantity' => 5,
            'expires_on' => now()->addDays(10)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

        $r = $this->rows()[$dead->id];
        $this->assertSame('new', $r['speed']);
        $this->assertTrue($r['expiring']);
        $this->assertSame(10, $r['expires_in']);
    }

    public function test_lead_time_is_measured_from_past_orders_of_the_supplier(): void
    {
        [$fast] = $this->p;
        $po = DB::table('purchase_orders')->insertGetId(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->loc->branch_id, 'location_id' => $this->loc->id,
            'party_id' => $this->supplier->id, 'number' => 'PO-T1', 'status' => 'received', 'order_date' => now()->subDays(20)->toDateString(), 'user_id' => $this->owner->id,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('purchases')->insert(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->loc->branch_id, 'location_id' => $this->loc->id,
            'party_id' => $this->supplier->id, 'user_id' => $this->owner->id, 'kind' => 'purchase', 'status' => 'posted', 'number' => 'T-LEAD', 'purchase_order_id' => $po,
            'purchase_date' => now()->subDays(17)->toDateString(), 'subtotal' => 0, 'vat' => 0, 'total' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $r = $this->rows()[$fast->id];
        $this->assertSame(3, $r['lead']);
        $this->assertTrue($r['lead_measured']);
        $this->assertEqualsWithDelta(ceil($r['velocity'] * 3 + $r['safety']), $r['rop'], 0.001);
    }

    public function test_page_shows_classes_and_filters_and_needs_permission(): void
    {
        [$fast, $slow] = $this->p;
        $this->actingAs($this->owner)->get(route('stock-turnover.index'))->assertOk()
            ->assertSee('دوران المخزون')->assertSee('data-turnover-matrix', false)->assertSee($fast->name)->assertSee($slow->name)->assertSee('data-turnover-order', false);
        $this->actingAs($this->owner)->get(route('stock-turnover.index', ['speed' => 'fast']))->assertOk()->assertSee($fast->name)->assertDontSee($slow->name);
        $this->actingAs($this->owner)->get(route('stock-turnover.index', ['speed' => 'order']))->assertOk()->assertSee($fast->name)->assertDontSee($slow->name);

        $cashier = User::where('establishment_id', $this->owner->establishment_id)->get()->first(fn ($u) => ! $u->can('stock') && ! $u->can('purchase'));
        if ($cashier) {
            $this->actingAs($cashier)->get(route('stock-turnover.index'))->assertForbidden();
        }
    }

    public function test_apply_levels_writes_dynamic_reorder_level(): void
    {
        [$fast] = $this->p;
        $rop = $this->rows()[$fast->id]['rop'];
        $this->actingAs($this->owner)->post(route('stock-turnover.levels'))->assertRedirect()->assertSessionHas('status');
        $this->assertEquals($rop, (float) DB::table('stock_levels')->where(['location_id' => $this->loc->id, 'product_id' => $fast->id])->value('reorder_level'));
    }

    public function test_order_fast_creates_a_draft_purchase_order_from_the_preferred_supplier(): void
    {
        [$fast, $slow] = $this->p;
        $this->actingAs($this->owner)->post(route('stock-turnover.order'))->assertRedirect()->assertSessionHas('status');

        $po = PurchaseOrder::with('items')->where('status', 'draft')->latest('id')->first();
        $this->assertNotNull($po);
        $this->assertSame($this->supplier->id, $po->party_id);
        $this->assertSame($this->loc->id, $po->location_id);
        $this->assertTrue($po->items->contains('product_id', $fast->id));
        $this->assertFalse($po->items->contains('product_id', $slow->id));
        $this->assertGreaterThan(0, (float) $po->items->firstWhere('product_id', $fast->id)->quantity);

        // المسودة تمنع التكرار: يختفي الزر ويظهر الصنف «في مسودة أمر شراء»
        $this->assertTrue($this->rows()[$fast->id]['draft']);
        $this->actingAs($this->owner)->get(route('stock-turnover.index'))->assertDontSee('data-turnover-order', false)->assertSee('في مسودة أمر شراء');
        $this->actingAs($this->owner)->post(route('stock-turnover.order'))->assertSessionHasErrors('turnover');
    }

    public function test_settings_are_validated_and_daily_job_updates_levels_when_enabled(): void
    {
        [$fast] = $this->p;
        $this->actingAs($this->owner)->put(route('stock-turnover.settings'), ['window' => 56, 'fast_days' => 20, 'slow_days' => 10, 'lead_days' => 5, 'service' => 95, 'expiry_days' => 30])
            ->assertSessionHasErrors('slow_days');
        $this->actingAs($this->owner)->put(route('stock-turnover.settings'), ['window' => 56, 'fast_days' => 20, 'slow_days' => 60, 'lead_days' => 5, 'service' => 98, 'expiry_days' => 30, 'auto_levels' => 1])
            ->assertSessionHas('status');
        $s = StockTurnover::settings($this->owner->establishment->fresh());
        $this->assertSame(56, $s['window']);
        $this->assertSame(98, $s['service']);
        $this->assertTrue($s['auto_levels']);

        $this->artisan('stock:smart-reorder', ['establishment' => $this->owner->establishment_id])->assertSuccessful();
        $this->assertGreaterThan(0, (float) DB::table('stock_levels')->where(['location_id' => $this->loc->id, 'product_id' => $fast->id])->value('reorder_level'));
    }

    public function test_supermarket_preview_has_twelve_weeks_of_sales_with_every_speed(): void
    {
        app(\App\Platform\DemoAccounts::class)->create('supermarket', 'Demo@2026');
        $owner = User::where('email', \App\Platform\DemoAccounts::email('supermarket'))->firstOrFail();
        $locs = Location::whereIn('branch_id', $owner->branchIds())->pluck('id');
        $rows = StockTurnover::rows($owner->establishment, $locs);

        foreach (['fast', 'medium', 'slow', 'dead'] as $speed) {
            $this->assertTrue($rows->contains('speed', $speed), $speed);
        }
        $this->assertTrue($rows->where('speed', 'fast')->every(fn ($r) => $r['below'] && $r['supplier']));
        $this->assertTrue($rows->contains('expiring', true));
        $this->actingAs($owner)->post(route('stock-turnover.order'))->assertRedirect()->assertSessionHas('status');
        $this->assertSame(0, collect(\App\Accounting\LedgerAudit::run($owner->establishment_id))->where('ok', false)->count());
    }
}
