<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** عروض الكمية (TAS-3959): «الحبة بـ 89 والحبتان بـ 159» في صفحة المنتج والبطاقة والسلة، والشريحة بسعر إجمالي */
class StoreQtyDealTest extends TestCase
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
            'slug' => 'deal-shop', 'name' => 'متجر العروض', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->where('is_active', true)->orderBy('id')->firstOrFail();
        $this->product->update(['price' => 89, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->where('product_id', $this->product->id)->update(['quantity' => 0]);
        DB::table('stock_levels')->updateOrInsert(['product_id' => $this->product->id, 'location_id' => $register->location_id], ['quantity' => 20]);
    }

    private function promo(array $over): Promotion
    {
        return Promotion::create($over + ['establishment_id' => $this->owner->establishment_id, 'name' => 'عرض خاص', 'value' => 0,
            'scope' => 'products', 'product_ids' => [$this->product->id], 'is_active' => true]);
    }

    private function quote(int $qty)
    {
        return $this->postJson(route('store.quote', $this->store->slug), ['items' => [['product_id' => $this->product->id, 'quantity' => $qty]]])->assertOk();
    }

    public function test_offer_from_two_units_shows_as_a_deal_on_the_product_page_and_card(): void
    {
        $this->promo(['type' => 'amount', 'value' => 9.5, 'min_qty' => 2]); // العرض الحي في المتجر 30: 2 × (89 − 9.5) = 159
        $page = $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk();
        $page->assertSee('data-qty-deals', false)->assertSee('\u0022deals\u0022:[{\u0022qty\u0022:2,\u0022total\u0022:159', false)->assertSee('\u0022saving\u0022:19', false);
        $this->assertNull($page->viewData('variants')->first()['offer']); // سعر القطعة الواحدة يبقى 89
        $this->get(route('store.products', $this->store->slug))->assertOk()->assertSee('data-badge="deal"', false)->assertSee('2 بـ 159');
    }

    public function test_buy_bar_prices_the_chosen_quantity_from_the_server(): void
    {
        // شريط الشراء (طلب حسن 26/12): الإجمالي للكمية بعد الخصم وقبله مشطوبًا، والكمية التي ليست شريحة تُسعَّر من store.quote
        $this->promo(['type' => 'amount', 'value' => 9.5, 'min_qty' => 2]);
        $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk()
            ->assertSee('data-bb-sum', false)->assertSee('const QUOTE = ', false);
        $line = $this->quote(3)->json('lines.0');
        $this->assertEqualsWithDelta(238.5, $line['total'], 0.001);
        $this->assertEqualsWithDelta(28.5, $line['saving'], 0.001); // قبل الخصم 267 = الإجمالي + الخصم
    }

    public function test_no_deal_without_a_quantity_offer(): void
    {
        $this->promo(['type' => 'percent', 'value' => 10]);
        $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk()->assertSee('\u0022deals\u0022:[]', false);
        $this->get(route('store.products', $this->store->slug))->assertOk()->assertDontSee('data-badge="deal"', false);
    }

    public function test_cart_line_below_the_threshold_suggests_adding_to_get_the_offer(): void
    {
        $this->promo(['type' => 'amount', 'value' => 9.5, 'min_qty' => 2]);
        $q = $this->quote(1);
        $this->assertEquals(89, $q->json('lines.0.total'));
        $this->assertEquals(['add' => 1, 'qty' => 2, 'total' => 159], $q->json('lines.0.next'));
        $q = $this->quote(2);
        $this->assertEquals(159, $q->json('lines.0.total'));
        $this->assertEquals(19, $q->json('lines.0.saving'));
        $this->assertNull($q->json('lines.0.next'));
    }

    public function test_quantity_tiers_take_a_total_price_and_combine_from_the_largest(): void
    {
        $this->promo(['type' => 'qty_tiers', 'tiers' => [['min' => 2, 'price' => 159], ['min' => 3, 'price' => 225]]]);
        $this->assertEquals(89, $this->quote(1)->json('lines.0.total'));
        $this->assertEquals(159, $this->quote(2)->json('lines.0.total'));
        $this->assertEquals(225, $this->quote(3)->json('lines.0.total'));
        $this->assertEquals(225 + 89, $this->quote(4)->json('lines.0.total'));
        $this->assertEquals(225 + 159, $this->quote(5)->json('lines.0.total'));
        $page = $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk();
        $page->assertSee('\u0022deals\u0022:[{\u0022qty\u0022:2,\u0022total\u0022:159', false)->assertSee('{\u0022qty\u0022:3,\u0022total\u0022:225', false);
    }

    public function test_a_percent_tier_and_a_price_tier_give_the_customer_the_better_one(): void
    {
        $promo = $this->promo(['type' => 'qty_tiers', 'tiers' => [['min' => 2, 'price' => 159], ['min' => 5, 'percent' => 20]]]);
        $this->assertEquals(356, $this->quote(5)->json('lines.0.total')); // 20% من 445 = 356 أوفر من 159 + 159 + 89 = 407
        $this->assertEquals(159 + 89, $this->quote(3)->json('lines.0.total'));
        $this->assertSame('خصم 20% من 5 وحدات، 2 بـ 159 ر.س', $promo->summary());
        // شريحة سعرها أعلى من سعر القطع العادي لا تُحسب
        $promo->update(['tiers' => [['min' => 2, 'price' => 200]]]);
        $this->assertEquals(178, $this->quote(2)->json('lines.0.total'));
    }

    public function test_promotion_form_saves_a_total_price_tier(): void
    {
        $this->actingAs($this->owner)->post(route('promotions.store'), [
            'name' => 'عبوتان', 'type' => 'qty_tiers', 'scope' => 'products', 'product_ids' => [$this->product->id],
            'tiers' => [['min' => 2, 'percent' => '', 'price' => 159], ['min' => '', 'percent' => '', 'price' => '']], 'is_active' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals([['min' => 2.0, 'percent' => 0.0, 'price' => 159.0]], Promotion::where('name', 'عبوتان')->firstOrFail()->tiers);
        $this->get(route('promotions.index'))->assertOk()->assertSee('2 بـ 159 ر.س')->assertSee('name="tiers[0][price]"', false);
    }
}
