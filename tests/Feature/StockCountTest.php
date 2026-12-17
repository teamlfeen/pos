<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockCountTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->location = CashRegister::whereHas('openSession')->first()->location;
    }

    private function level(Product $p): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $this->location->id, 'product_id' => $p->id])->value('quantity');
    }

    private function start(array $extra = []): StockCount
    {
        $this->actingAs($this->owner)->post(route('stock-counts.store'), $extra + ['location_id' => $this->location->id, 'scope' => 'full'])->assertRedirect();

        return StockCount::latest('id')->first();
    }

    public function test_count_snapshot_record_and_approve_posts_variance_as_movements(): void
    {
        [$a, $b, $c] = Product::where('type', 'stock')->orderBy('id')->take(3)->get();
        DB::table('stock_levels')->where('location_id', $this->location->id)->whereIn('product_id', [$a->id, $b->id, $c->id])->update(['quantity' => 10]);

        $count = $this->start(['notes' => 'جرد نهاية الشهر']);
        $this->assertSame('open', $count->status);
        $this->assertStringStartsWith('SC-', $count->number);
        $this->assertSame(Product::where(['type' => 'stock', 'is_active' => true, 'establishment_id' => $this->owner->establishment_id])->count(), $count->items()->count());
        $item = fn (Product $p) => $count->items()->where('product_id', $p->id)->first();
        $this->assertEquals(10, $item($a)->system_quantity);

        // عجز 2 في a، زيادة 3 في b، مطابق c
        $this->put(route('stock-counts.update', $count), ['lines' => [
            $item($a)->id => ['qty' => 8, 'note' => 'كسر'], $item($b)->id => ['qty' => 13], $item($c)->id => ['qty' => 10],
        ]])->assertRedirect();
        $this->get(route('stock-counts.show', $count))->assertOk()->assertSee('كسر')->assertSee('اعتماد الجرد');

        // بيع أثناء الجرد: يبقى محسوب لأن الفرق يُرحّل على لقطة البدء
        DB::table('stock_levels')->where(['location_id' => $this->location->id, 'product_id' => $a->id])->update(['quantity' => 9]);

        $this->post(route('stock-counts.approve', $count))->assertRedirect();
        $count->refresh();
        $this->assertSame('approved', $count->status);
        $this->assertEquals(7, $this->level($a));
        $this->assertEquals(13, $this->level($b));
        $this->assertEquals(10, $this->level($c));
        $this->assertEqualsWithDelta(2 * (float) $a->cost, $count->shortage_value, 0.01);
        $this->assertEqualsWithDelta(3 * (float) $b->cost, $count->surplus_value, 0.01);
        $this->assertSame(2, StockMovement::where('reason', 'count')->where('source_id', $count->id)->count());
        // غير المعدود ما يتغير
        $this->assertSame(0, StockMovement::where('reason', 'count')->whereNotIn('product_id', [$a->id, $b->id])->count());

        // بعد الاعتماد مقفول
        $this->put(route('stock-counts.update', $count), ['lines' => [$item($a)->id => ['qty' => 1]]])->assertSessionHasErrors('count');
        $this->post(route('stock-counts.approve', $count))->assertSessionHasErrors('count');

        $this->get(route('stock-counts.print', [$count, 'report']))->assertOk()->assertSee('تقرير فروقات الجرد')->assertSee($a->name)->assertDontSee($c->name);
        $this->get(route('stock-counts.print', [$count, 'sheet']))->assertOk()->assertSee('ورقة جرد مخزون')->assertSee($c->name);
        $this->get(route('stock-counts.index'))->assertOk()->assertSee($count->number);
    }

    public function test_zero_uncounted_and_blind_and_category_scope(): void
    {
        $p = Product::where('type', 'stock')->whereNotNull('category_id')->first();
        $count = $this->start(['scope' => 'category', 'category_id' => $p->category_id, 'blind' => 1]);
        $this->assertTrue($count->blind);
        $this->assertSame(Product::where('type', 'stock')->where('is_active', true)->where('category_id', $p->category_id)->count(), $count->items()->count());

        // الجرد الأعمى ما يعرض الدفتري، وورقة الجرد بدون عمود الدفتري
        $this->get(route('stock-counts.show', $count))->assertOk()->assertDontSee('قيمة الفرق')->assertSee('جرد أعمى');
        $this->get(route('stock-counts.print', [$count, 'sheet']))->assertOk()->assertDontSee('<th class="num">الدفتري</th>', false);

        // جرد ثاني مفتوح على نفس التصنيف مرفوض
        $this->post(route('stock-counts.store'), ['location_id' => $this->location->id, 'scope' => 'full'])->assertSessionHasErrors('location_id');

        // بدون عد → لا يعتمد، ومع zero_uncounted تصير كلها صفر
        $this->post(route('stock-counts.approve', $count))->assertSessionHasErrors('count');
        $this->post(route('stock-counts.approve', $count), ['zero_uncounted' => 1])->assertRedirect();
        $this->assertSame(0.0, $this->level($p));
    }

    public function test_cancel_and_permissions(): void
    {
        $count = $this->start();
        $before = StockMovement::count();
        $this->post(route('stock-counts.cancel', $count))->assertRedirect();
        $this->assertSame('cancelled', $count->fresh()->status);
        $this->assertSame($before, StockMovement::count());

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        if (! $cashier->can('stock')) {
            $this->actingAs($cashier)->get(route('stock-counts.index'))->assertForbidden();
            $this->actingAs($cashier)->get(route('stock-counts.show', $count))->assertForbidden();
        }
        $other = Location::where('branch_id', '!=', $this->location->branch_id)->first();
        $limited = User::where('email', 'employee@sabeel.test')->first();
        if ($other && $limited && $limited->can('stock') && ! $limited->branchIds()->contains($other->branch_id)) {
            $this->actingAs($limited)->post(route('stock-counts.store'), ['location_id' => $other->id, 'scope' => 'full'])->assertNotFound();
        }
    }

    public function test_cancel_on_a_stale_copy_does_not_undo_an_approved_count(): void
    {
        $count = $this->start();
        $stale = StockCount::find($count->id);
        // اعتُمد الجرد (وتحركت كمياته) بعد أن فُتحت صفحته وقبل الضغط على «إلغاء» (BUG-4339)
        StockCount::whereKey($count->id)->update(['status' => 'approved']);
        try {
            app(\App\Services\StockCountService::class)->cancel($stale, $this->owner);
            $this->fail('أُلغي جرد معتمد');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('count', $e->errors());
        }
        $this->assertSame('approved', $count->fresh()->status);
    }
}
