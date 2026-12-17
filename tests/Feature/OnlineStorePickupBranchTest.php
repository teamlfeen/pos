<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Location;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** فرع الاستلام في المتجر الإلكتروني (TAS-2759): يختاره العميل من فروع مصدر المخزون، ويتحقق الخادم من توفره */
class OnlineStorePickupBranchTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    private Branch $north;

    private Location $other; // معرض فرع الشمال

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'pick-shop', 'name' => 'متجر الفروع', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'stock_source' => 'all']);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 40, 'tax_rate_id' => null, 'vat_rate' => null]);
        $this->north = Branch::create(['establishment_id' => $this->owner->establishment_id, 'code' => 'NTH', 'name' => 'فرع الشمال', 'is_active' => true]);
        $this->other = Location::create(['branch_id' => $this->north->id, 'type' => 'showroom', 'code' => 'SH1', 'name' => 'معرض الشمال']);
        DB::table('stock_levels')->where('product_id', $this->product->id)->update(['quantity' => 0]);
        $this->stock(2, 5);
    }

    private function stock(float $store, float $north): void
    {
        foreach ([$this->store->location_id => $store, $this->other->id => $north] as $loc => $q) {
            DB::table('stock_levels')->updateOrInsert(['location_id' => $loc, 'product_id' => $this->product->id], ['quantity' => $q]);
        }
    }

    private function order(float $qty, array $extra = [])
    {
        return $this->postJson(route('store.order', $this->store->slug), [
            'name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
        ] + $extra);
    }

    public function test_pickup_branches_list_stock_per_branch_with_the_store_branch_first(): void
    {
        $list = collect($this->store->pickupBranches([$this->product->id]))->keyBy('id');
        $this->assertSame($this->store->branch_id, $list->keys()->first());
        $this->assertTrue($list[$this->store->branch_id]['store']);
        $this->assertEquals(2, $list[$this->store->branch_id]['qty']->{$this->product->id});
        $this->assertEquals(5, $list[$this->north->id]['qty']->{$this->product->id});
        $this->assertNull($list[$this->north->id]['city']); // بلا عنوان خاص: لا تُعرض مدينة المنشأة

        // الفرع المخفي عن العميل لا يظهر، وفرع المتجر يبقى دائمًا
        $this->store->update(['design' => ['hidden_branches' => [$this->north->id, $this->store->branch_id]]]);
        $this->assertNotContains($this->north->id, array_column($this->store->fresh()->pickupBranches([$this->product->id]), 'id'));
        $this->assertContains($this->store->branch_id, array_column($this->store->fresh()->pickupBranches([$this->product->id]), 'id'));

        // المصدر «موقع التجهيز فقط»: فرع المتجر وحده
        $this->store->update(['design' => null, 'stock_source' => 'location']);
        $this->assertSame([$this->store->branch_id], array_column($this->store->fresh()->pickupBranches([$this->product->id]), 'id'));
    }

    public function test_quote_and_product_page_carry_the_pickup_branches(): void
    {
        $res = $this->postJson(route('store.quote', $this->store->slug), ['items' => [['product_id' => $this->product->id, 'quantity' => 3]]])->assertOk();
        $north = collect($res->json('pickup'))->firstWhere('id', $this->north->id);
        $this->assertSame($this->store->branch_id, $res->json('pickup.0.id'));
        $this->assertEquals(5, $north['qty'][$this->product->id]);

        $page = $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk();
        $this->assertContains($this->north->id, array_column($page->viewData('branches'), 'id'));
        $page->assertSee('id="pickupRow"', false)->assertSee('الاستلام من:')->assertDontSee('التوفر في الفروع');
        $this->get(route('store.cart', $this->store->slug))->assertOk()->assertSee('id="pickupRow"', false);
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('name="split"', false);
        // لا وعد بالتجهيز من أكثر من فرع حين لا تكفي الفروع كلها معًا (فرع واحد برصيده كله، TAS-2759)
        $page->assertSee('const coverable = (list, need)', false)->assertSee('const split = !s.ok && (others || coverable(list, o.need));', false)
            ->assertSee("classList.toggle('hidden', !!out || !split)", false);
    }

    public function test_order_is_prepared_at_the_chosen_branch_when_it_covers(): void
    {
        $number = $this->order(4, ['pickup_branch_id' => $this->north->id])->assertCreated()->json('number');
        $order = OnlineOrder::where('number', $number)->firstOrFail();
        $this->assertSame($this->other->id, $order->location_id);
        $this->assertSame($this->north->id, $order->branch_id);
        $this->assertFalse($order->pickup_split);

        // صفحة التتبع تعرض فرع الاستلام المختار
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('فرع الشمال');

        // طلب بقطعة من فرع المتجر يبقى فيه
        $small = OnlineOrder::where('number', $this->order(1, ['pickup_branch_id' => $this->store->branch_id])->assertCreated()->json('number'))->firstOrFail();
        $this->assertSame($this->store->location_id, $small->location_id);
    }

    public function test_branch_that_does_not_cover_needs_the_customer_consent_to_split(): void
    {
        $this->order(4, ['pickup_branch_id' => $this->store->branch_id])->assertStatus(422)->assertJsonValidationErrors('pickup_branch_id');
        $this->assertSame(0, OnlineOrder::count());

        $order = OnlineOrder::where('number', $this->order(4, ['pickup_branch_id' => $this->store->branch_id, 'split' => true])->assertCreated()->json('number'))->firstOrFail();
        $this->assertTrue($order->pickup_split);
        $this->assertSame($this->store->branch_id, $order->branch_id);
        $this->assertSame($this->store->location_id, $order->location_id);

        // الموظف يرى أن الطلب يُجهَّز من أكثر من فرع
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertSee('data-pickup-split', false);

        // الموافقة لا تتجاوز المتاح في المصدر كله (2 + 5)
        $this->order(9, ['pickup_branch_id' => $this->store->branch_id, 'split' => true])->assertStatus(422)->assertJsonValidationErrors('items');
    }

    public function test_branch_outside_the_stock_source_is_rejected(): void
    {
        $this->store->update(['stock_source' => 'location']);
        $this->order(1, ['pickup_branch_id' => $this->north->id])->assertStatus(422)->assertJsonValidationErrors('pickup_branch_id');
        $foreign = Branch::where('establishment_id', '!=', $this->owner->establishment_id)->value('id') ?? 999999;
        $this->order(1, ['pickup_branch_id' => $foreign])->assertStatus(422)->assertJsonValidationErrors('pickup_branch_id');
        $this->order(1, ['pickup_branch_id' => $this->store->branch_id])->assertCreated();
    }
}
