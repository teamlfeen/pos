<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Location;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-3771: «موقع التجهيز فقط» يعرض «نفدت الكمية» ورصيد الصنف في موقع آخر، فيُنبَّه التاجر بعدد الأصناف والحل */
class StoreStockElsewhereTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_page_warns_about_items_whose_stock_is_in_another_location(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $store = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'stock-shop', 'name' => 'متجر المخزون', 'is_active' => true, 'pickup' => true, 'stock_source' => 'location']);
        $other = Location::where('branch_id', $register->branch_id)->where('id', '!=', $register->location_id)->where('is_active', true)->where('type', '!=', 'service_center')->first()
            ?? Location::create(['branch_id' => $register->branch_id, 'name' => 'المستودع الخلفي', 'type' => 'warehouse', 'is_active' => true]);

        $products = Product::where('establishment_id', $owner->establishment_id)->where('type', 'stock')->where('is_active', true)
            ->where('has_variants', false)->where('track_batches', false)->where('sku', '!=', 'DELIVERY')->take(3)->get();
        $this->assertCount(3, $products);
        // الأولان: صفر في موقع التجهيز ورصيد في المستودع. الثالث: رصيد في موقع التجهيز نفسه فلا يُعد
        DB::table('stock_levels')->whereIn('product_id', $products->pluck('id'))->delete();
        foreach ($products as $i => $p) {
            DB::table('stock_levels')->insert(['product_id' => $p->id, 'location_id' => $i < 2 ? $other->id : $register->location_id, 'quantity' => 5]);
        }
        $base = $store->stockElsewhereCount();
        $this->assertGreaterThanOrEqual(2, $base);
        DB::table('stock_levels')->insert(['product_id' => $products[2]->id, 'location_id' => $other->id, 'quantity' => 9]);
        $this->assertSame($base, $store->fresh()->stockElsewhereCount());

        $this->actingAs($owner)->get(route('online-stores.index'))->assertOk()
            ->assertSee('data-stock-elsewhere="'.$base.'"', false)->assertSee(match ($base) { 1 => 'ورصيده في موقع آخر', 2 => 'ورصيدهما في مواقع أخرى', default => 'ورصيدها في مواقع أخرى' })
            ->assertSee(route('transfers.index'), false); // صيغة العدد تتبع عدد الأصناف في بيانات التجربة

        // بعد نقل الكمية إلى موقع التجهيز يقل العدد، وبمصدر «كل مواقع الفرع» يختفي التنبيه
        DB::table('stock_levels')->insert(['product_id' => $products[0]->id, 'location_id' => $register->location_id, 'quantity' => 1]);
        $this->assertSame($base - 1, $store->fresh()->stockElsewhereCount());
        $store->update(['stock_source' => 'branch']);
        $this->assertSame(0, $store->fresh()->stockElsewhereCount());
        $this->actingAs($owner)->get(route('online-stores.index'))->assertOk()->assertDontSee('data-stock-elsewhere=', false);
    }
}
