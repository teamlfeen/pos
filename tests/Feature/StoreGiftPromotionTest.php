<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «اشترِ X واحصل على Y مجانًا» في المتجر كهدية جرير (TAS-3955): قسم الهدية وشارتها، والقطع المجانية تُضاف تلقائيًا */
class StoreGiftPromotionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'gift-shop', 'name' => 'متجر الهدايا', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->where('is_active', true)->orderBy('id')->firstOrFail();
        $this->product->update(['price' => 159, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->where('product_id', $this->product->id)->update(['quantity' => 0]);
        DB::table('stock_levels')->updateOrInsert(['product_id' => $this->product->id, 'location_id' => $register->location_id], ['quantity' => 10]);
    }

    private function gift(array $over = []): Promotion
    {
        return Promotion::create($over + ['establishment_id' => $this->owner->establishment_id, 'name' => 'الثاني هدية', 'type' => 'bxgy', 'buy_qty' => 1, 'get_qty' => 1, 'get_percent' => 100,
            'scope' => 'products', 'product_ids' => [$this->product->id], 'is_active' => true, 'ends_at' => now()->addDays(5)]);
    }

    private function quote(int $qty)
    {
        return $this->postJson(route('store.quote', $this->store->slug), ['items' => [['product_id' => $this->product->id, 'quantity' => $qty]]])->assertOk();
    }

    public function test_product_page_and_card_show_the_gift(): void
    {
        $this->gift();
        $page = $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk();
        $page->assertSee('data-gift', false)->assertSee('\u0022gift\u0022:{\u0022buy\u0022:1,\u0022get\u0022:1', false);
        $this->get(route('store.products', $this->store->slug))->assertOk()->assertSee('data-badge="gift"', false)->assertSee('1+1 مجانًا');
    }

    public function test_no_gift_section_without_a_free_offer(): void
    {
        $this->gift(['get_percent' => 50]); // خصم على الثانية لا هدية
        $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk()->assertSee('\u0022gift\u0022:null', false);
        $this->get(route('store.products', $this->store->slug))->assertOk()->assertDontSee('data-badge="gift"', false);
    }

    public function test_cart_adds_the_free_units_and_charges_only_the_paid_ones(): void
    {
        $this->gift();
        $q = $this->quote(1);
        $this->assertSame(1, (int) $q->json('lines.0.gift'));
        $this->assertEquals(159, $q->json('lines.0.total'));
        $this->assertEquals(159, $q->json('lines.0.saving'));
        $q = $this->quote(3);
        $this->assertSame(3, (int) $q->json('lines.0.gift'));
        $this->assertEquals(477, $q->json('subtotal'));
    }

    public function test_gift_is_limited_by_stock(): void
    {
        $this->gift();
        DB::table('stock_levels')->where('product_id', $this->product->id)->update(['quantity' => 3]);
        $q = $this->quote(2); // يبقى 1 بعد المدفوع
        $this->assertSame(1, (int) $q->json('lines.0.gift'));
        DB::table('stock_levels')->where('product_id', $this->product->id)->update(['quantity' => 1]);
        $this->assertSame(0, (int) $this->quote(1)->json('lines.0.gift'));
    }

    public function test_order_includes_the_gift_units_at_no_charge(): void
    {
        $this->gift(['buy_qty' => 2]);
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertEquals(3, (float) $order->items()->sum('quantity'));
        $this->assertEquals(318, (float) $order->subtotal);
    }

    public function test_a_better_offer_keeps_the_cart_without_gift(): void
    {
        $this->gift();
        Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'خصم 60%', 'type' => 'percent', 'value' => 60, 'scope' => 'products', 'product_ids' => [$this->product->id], 'is_active' => true]);
        $q = $this->quote(1);
        $this->assertSame(0, (int) $q->json('lines.0.gift'));
        $this->assertEquals(63.6, $q->json('lines.0.total'));
    }

    public function test_gift_replaces_a_smaller_discount_on_the_page(): void
    {
        $this->gift();
        Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'خصم 10%', 'type' => 'percent', 'value' => 10, 'scope' => 'products', 'product_ids' => [$this->product->id], 'is_active' => true]);
        // الخادم يطبّق الهدية (159 مجانًا أكبر من 10%)، فالصفحة تعرض السعر كاملًا مع الهدية لا 143.10
        $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk()
            ->assertSee('\u0022offer\u0022:null', false)->assertSee('\u0022gift\u0022:{\u0022buy\u0022:1', false);
        $this->assertEquals(159, $this->quote(1)->json('subtotal'));
    }
}
