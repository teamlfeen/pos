<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Services\Reservations;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** مصدر مخزون المتجر الإلكتروني (TAS-2745): موقع التجهيز، أو كل مواقع الفرع، أو كل الفروع */
class OnlineStoreStockSourceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private CashRegister $register;

    private Product $product;

    private Location $warehouse; // مستودع في فرع المتجر

    private Location $other; // معرض في فرع آخر

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'pool-shop', 'name' => 'متجر المصادر', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 40, 'tax_rate_id' => null, 'vat_rate' => null]);

        $this->warehouse = Location::create(['branch_id' => $this->store->branch_id, 'type' => 'warehouse', 'code' => 'WHX', 'name' => 'مستودع الطلبات', 'is_sellable' => false]);
        $branch = Branch::create(['establishment_id' => $this->owner->establishment_id, 'code' => 'NTH', 'name' => 'فرع الشمال', 'is_active' => true]);
        $this->other = Location::create(['branch_id' => $branch->id, 'type' => 'showroom', 'code' => 'SH1', 'name' => 'معرض الشمال']);
        // رصيد الصنف في كل المواقع صفر، ثم نضبط ما يلزم كل اختبار
        DB::table('stock_levels')->where('product_id', $this->product->id)->update(['quantity' => 0]);
        $this->stock(['store' => 1, 'warehouse' => 0, 'other' => 0]);
    }

    private function stock(array $qty): void
    {
        $ids = ['store' => $this->store->location_id, 'warehouse' => $this->warehouse->id, 'other' => $this->other->id];
        foreach ($qty as $k => $q) {
            DB::table('stock_levels')->updateOrInsert(['location_id' => $ids[$k], 'product_id' => $this->product->id], ['quantity' => $q]);
        }
    }

    private function order(float $qty)
    {
        return $this->postJson(route('store.order', $this->store->slug), [
            'name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
        ]);
    }

    private function shownStock(): float
    {
        $p = collect($this->get(route('store.products', $this->store->slug))->assertOk()->viewData('products'))->firstWhere('id', $this->product->id);

        return (float) $p['stock'];
    }

    public function test_default_source_is_the_store_location_only(): void
    {
        $this->stock(['warehouse' => 9, 'other' => 9]);
        $this->assertSame('location', $this->store->fresh()->stock_source);
        $this->assertSame(1.0, $this->shownStock());
        $this->order(2)->assertStatus(422)->assertJsonValidationErrors('items');
    }

    public function test_branch_source_sums_the_branch_locations_and_fulfils_from_the_covering_one(): void
    {
        $this->store->update(['stock_source' => 'branch']);
        $this->stock(['warehouse' => 6, 'other' => 50]);
        $this->assertSame(7.0, $this->shownStock()); // فرع آخر لا يدخل

        // موقع المتجر يغطي طلبًا بقطعة: يبقى منه
        $small = OnlineOrder::where('number', $this->order(1)->assertCreated()->json('number'))->firstOrFail();
        $this->assertSame($this->store->location_id, $small->location_id);

        // ثلاث قطع: المستودع وحده يغطيها
        $order = OnlineOrder::where('number', $this->order(3)->assertCreated()->json('number'))->firstOrFail();
        $this->assertSame($this->warehouse->id, $order->location_id);
        $this->assertSame($this->store->branch_id, $order->branch_id);

        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();
        $this->assertEquals(3, Reservations::reserved($this->warehouse->id)[$this->product->id]);
        $this->assertSame(3.0, $this->shownStock()); // 7 − 3 − 1: المتجر يحجز عند وصول الطلب، فالطلب الصغير محجوز قبل قبوله

        // الفاتورة تخصم من المستودع وبقيود البيع العادية
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'ready']))->assertSessionHasNoErrors();
        $res = $this->actingAs($this->owner)->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => 120]]])->assertCreated();
        $invoice = Invoice::findOrFail($res->json('id'));
        $this->assertSame($this->warehouse->id, (int) $invoice->location_id);
        $this->assertEquals(3, (float) DB::table('stock_levels')->where(['location_id' => $this->warehouse->id, 'product_id' => $this->product->id])->value('quantity'));
        $this->assertEquals(1, (float) DB::table('stock_levels')->where(['location_id' => $this->store->location_id, 'product_id' => $this->product->id])->value('quantity'));
        $this->assertTrue(DB::table('stock_movements')->where(['location_id' => $this->warehouse->id, 'product_id' => $this->product->id])->where('quantity', -3)->exists());
        $this->assertTrue(DB::table('journal_entries')->where('source_type', $invoice->getMorphClass())->where('source_id', $invoice->id)->exists());
    }

    public function test_all_branches_source_sums_every_branch_and_picks_the_branch_that_covers(): void
    {
        $this->store->update(['stock_source' => 'all']);
        $this->stock(['other' => 4]);
        $this->assertSame(5.0, $this->shownStock());
        $this->order(6)->assertStatus(422)->assertJsonValidationErrors('items');

        $order = OnlineOrder::where('number', $this->order(3)->assertCreated()->json('number'))->firstOrFail();
        $this->assertSame($this->other->id, $order->location_id);
        $this->assertSame($this->other->branch_id, $order->branch_id); // يصير من طلبات فرع الشمال
        $this->assertStringStartsWith('WEB-', $order->number);
    }

    public function test_order_no_single_location_covers_goes_to_the_best_one_and_can_be_relocated(): void
    {
        $this->store->update(['stock_source' => 'all']);
        $this->stock(['store' => 2, 'other' => 3]);
        $order = OnlineOrder::where('number', $this->order(4)->assertCreated()->json('number'))->firstOrFail();
        $this->assertSame($this->other->id, $order->location_id); // الأكثر تغطية

        // القبول يكفيه مجموع المصدر، والتجهيز يحتاج الكمية في موقع الطلب نفسه
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->from(route('online-orders.show', $order))->post(route('online-orders.action', [$order, 'ready']))
            ->assertSessionHasErrors(['items' => '«'.$this->product->name.'»: المتوفر 3 فقط. حوّل الطلب إلى موقع يغطيه، أو انقل الكمية إلى هذا الموقع بتحويل مخزون.']);

        $page = $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertSee('data-order-source', false)->assertSee('صنف واحد لا يكفي رصيده هنا');
        $this->assertCount(count($this->store->stockLocationIds()), $page->viewData('sources'));

        // موقع خارج المصدر مرفوض
        $foreign = Location::where('id', '!=', $this->other->id)->whereNotIn('id', $this->store->stockLocationIds())->value('id')
            ?? Location::create(['branch_id' => $this->other->branch_id, 'type' => 'service_center', 'code' => 'SC1', 'name' => 'صيانة'])->id;
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'relocate']), ['location_id' => $foreign])->assertSessionHasErrors('location_id');

        // بعد نقل قطعتين إلى موقع المتجر: يُحوَّل الطلب إليه ويُجهَّز، والحجز ينتقل معه
        $this->stock(['store' => 4]);
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'relocate']), ['location_id' => $this->store->location_id])->assertSessionHasNoErrors();
        $fresh = $order->fresh();
        $this->assertSame($this->store->location_id, $fresh->location_id);
        $this->assertSame($this->store->branch_id, $fresh->branch_id);
        $this->assertSame('accepted', $fresh->status);
        $this->assertSame([], Reservations::reserved($this->other->id));
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'ready']))->assertSessionHasNoErrors();
        $this->assertSame('ready', $order->fresh()->status);

        // بعد التجهيز لا تحويل
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'relocate']), ['location_id' => $this->other->id])->assertSessionHasErrors('order');
    }

    public function test_settings_list_the_selling_locations_positively(): void
    {
        $data = ['name' => 'متجر المصادر', 'slug' => 'pool-shop', 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id, 'pickup' => 1, 'stock_source' => 'all', 'stock_included_sent' => 1];
        $this->actingAs($this->owner)->get(route('online-stores.index'))->assertOk()->assertSee('المواقع التي يُباع منها أونلاين')->assertSee('name="stock_included[]"', false);

        // كل المواقع مؤشَّرة = لا استثناء
        $all = Location::whereIn('branch_id', Branch::where('establishment_id', $this->owner->establishment_id)->pluck('id'))->where('type', '!=', 'service_center')->pluck('id')->all();
        $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $data + ['stock_included' => $all])->assertSessionHasNoErrors();
        $this->assertNull($this->store->fresh()->stock_excluded);

        // إزالة العلامة عن المستودع تستثنيه، وموقع التجهيز يبقى حتى لو لم يُؤشَّر
        $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $data + ['stock_included' => array_values(array_diff($all, [$this->warehouse->id, $this->store->location_id]))])->assertSessionHasNoErrors();
        $this->assertSame([$this->warehouse->id], $this->store->fresh()->stock_excluded);
        $this->assertContains($this->store->location_id, $this->store->fresh()->stockLocationIds());
    }

    public function test_settings_save_the_stock_source(): void
    {
        $data = ['name' => 'متجر المصادر', 'slug' => 'pool-shop', 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id, 'pickup' => 1];
        $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $data + ['stock_source' => 'all'])->assertSessionHasNoErrors();
        $this->assertSame('all', $this->store->fresh()->stock_source);
        $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $data + ['stock_source' => 'mars'])->assertSessionHasErrors('stock_source');
        $this->actingAs($this->owner)->get(route('online-stores.index'))->assertOk()->assertSee('مصدر المخزون')->assertSee('كل الفروع');

        // استثناء مستودع: لا يدخل المعروض ولا يُجهَّز منه، وموقع التجهيز لا يُستثنى
        $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $data + ['stock_source' => 'branch', 'stock_excluded' => [$this->warehouse->id, $this->store->location_id]])->assertSessionHasNoErrors();
        $this->assertSame([$this->warehouse->id], $this->store->fresh()->stock_excluded);
        $this->stock(['warehouse' => 9]);
        $this->assertSame(1.0, $this->shownStock());
        $this->assertNotContains($this->warehouse->id, $this->store->fresh()->stockLocationIds());
        $this->assertContains($this->store->location_id, $this->store->fresh()->stockLocationIds());

        // موقع منشأة أخرى مرفوض
        $foreign = Location::whereNotIn('branch_id', Branch::where('establishment_id', $this->owner->establishment_id)->pluck('id'))->value('id');
        if ($foreign) {
            $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $data + ['stock_source' => 'all', 'stock_excluded' => [$foreign]])->assertSessionHasErrors('stock_excluded.0');
        }
    }

    public function test_service_centers_and_inactive_branches_are_not_in_the_pool(): void
    {
        $this->store->update(['stock_source' => 'all']);
        $sc = Location::create(['branch_id' => $this->store->branch_id, 'type' => 'service_center', 'code' => 'SC9', 'name' => 'مركز صيانة']);
        $ids = $this->store->fresh()->stockLocationIds();
        $this->assertSame($this->store->location_id, $ids[0]);
        $this->assertContains($this->other->id, $ids);
        $this->assertNotContains($sc->id, $ids);
        $this->other->branch->update(['is_active' => false]);
        $this->assertNotContains($this->other->id, $this->store->fresh()->stockLocationIds());
    }
}
