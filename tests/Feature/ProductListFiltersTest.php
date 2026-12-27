<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-2888: فلاتر صفحة الأصناف الأشمل، والبحث الفوري (X-Live يُرجع الشرائح والصفوف والترقيم فقط) */
class ProductListFiltersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $inStock;

    private Product $empty;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $est = $this->owner->establishment_id;
        $location = Location::whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->inStock = Product::create(['establishment_id' => $est, 'name' => 'صنف فلتر متوفر', 'sku' => 'FLT-IN', 'type' => 'stock', 'price' => 10, 'cost' => 5, 'unit' => 'pcs', 'is_active' => true, 'track_batches' => true]);
        $this->empty = Product::create(['establishment_id' => $est, 'name' => 'صنف فلتر نافد', 'sku' => 'FLT-OUT', 'type' => 'stock', 'price' => 10, 'cost' => 5, 'unit' => 'pcs', 'is_active' => false, 'track_serials' => true]);
        DB::table('stock_levels')->insert([
            ['product_id' => $this->inStock->id, 'location_id' => $location->id, 'quantity' => 8, 'reorder_level' => 2],
            ['product_id' => $this->empty->id, 'location_id' => $location->id, 'quantity' => 0, 'reorder_level' => 3],
        ]);
    }

    private function ids(array $query): array
    {
        return $this->actingAs($this->owner)->get(route('products', $query + ['q' => 'صنف فلتر']))->assertOk()
            ->viewData('products')->pluck('id')->all();
    }

    public function test_filters_by_status_stock_tracking_and_type(): void
    {
        $this->assertSame([$this->inStock->id], $this->ids(['status' => 'active']));
        $this->assertSame([$this->empty->id], $this->ids(['status' => 'inactive']));
        $this->assertSame([$this->inStock->id], $this->ids(['stock' => 'available']));
        $this->assertSame([$this->empty->id], $this->ids(['stock' => 'out']));
        $this->assertSame([$this->empty->id], $this->ids(['stock' => 'low']));
        $this->assertSame([$this->empty->id], $this->ids(['low' => 1]), 'رابط ?low=1 القديم');
        $this->assertSame([$this->inStock->id], $this->ids(['tracking' => 'batch']));
        $this->assertSame([$this->empty->id], $this->ids(['tracking' => 'serial']));
        $this->assertSame([], $this->ids(['type' => 'service']));
        $this->assertCount(2, $this->ids(['type' => 'stock', 'status' => 'bogus', 'stock' => 'bogus']), 'القيم غير المعروفة تُتجاهل');
    }

    public function test_live_request_returns_only_chips_rows_and_pager(): void
    {
        $html = $this->actingAs($this->owner)->withHeader('X-Live', '1')
            ->get(route('products', ['q' => 'صنف فلتر', 'stock' => 'out', 'status' => 'inactive']))->assertOk()->getContent();

        $this->assertStringContainsString('id="listChips"', $html);
        $this->assertStringContainsString('id="listRows"', $html);
        $this->assertStringContainsString('id="listPager"', $html);
        $this->assertStringContainsString('صنف فلتر نافد', $html);
        $this->assertStringNotContainsString('صنف فلتر متوفر', $html);
        $this->assertStringContainsString('data-clear="stock"', $html);
        $this->assertStringContainsString('data-clear="*"', $html);
        $this->assertStringNotContainsString('<dialog', $html, 'بلا نوافذ الصفحة ولا تخطيطها');
    }

    public function test_full_page_has_sticky_bar_and_live_form(): void
    {
        $this->actingAs($this->owner)->get(route('products'))->assertOk()
            ->assertSee('id="listBar"', false)->assertSee('data-live="products"', false)
            ->assertSee('name="tracking"', false)->assertSee('name="stock"', false)->assertSee('name="status"', false)->assertSee('name="type"', false)
            ->assertDontSee('>'.__('بحث').'</button>', false);
    }

    // BUG-5187: الأرقام المضغوطة في سطر الشرائح بعدها (لا سطرًا فوق البحث)، فظهورها عند التمرير لا يزيد ارتفاع الشريط
    public function test_compact_stats_share_the_chips_row(): void
    {
        $this->actingAs($this->owner)->get(route('products'))->assertOk()
            ->assertSeeInOrder(['id="listBar"', 'data-live="products"', 'id="listChips"', 'data-stats-mini'], false);
    }
}
