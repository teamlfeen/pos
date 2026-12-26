<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\StoreCart;
use App\Models\User;
use App\Services\MessageCredits;
use App\Services\StoreCarts;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** السلة المتروكة في المتجر الإلكتروني (TAS-2754) */
class AbandonedCartsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    private Party $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        MessageCredits::move($this->owner->establishment_id, 'grant', 10); // رسائل التذكير من رصيد المنشأة (TAS-2883)
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id, 'stock_source' => 'location',
            'slug' => 'cart-shop', 'name' => 'متجر السلة', 'is_active' => true, 'pickup' => true, 'delivery' => false, 'require_login' => false,
            'addons' => ['store_coupons', StoreCarts::ADDON]]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->where('quantity', '>', 5)->pluck('product_id'))->firstOrFail();
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'C-CRT', 'name' => 'سارة الأحمد', 'phone' => '0551112255', 'is_customer' => true]);
    }

    private function asCustomer(): static
    {
        return $this->withSession(['store_customer.'.$this->store->establishment_id.'.id' => $this->customer->id]);
    }

    private function sync(array $items)
    {
        return $this->asCustomer()->postJson(route('store.cart.sync', $this->store->slug, false), ['items' => $items]);
    }

    public function test_addon_is_available_in_the_store_addons(): void
    {
        $this->assertTrue(Addons::STORE[StoreCarts::ADDON][4]);
        $this->assertTrue(StoreCarts::on($this->store));
        $this->store->update(['addons' => ['store_coupons']]);
        $this->assertFalse(StoreCarts::on($this->store->fresh()));
    }

    public function test_signed_in_customer_cart_is_saved_priced_and_cleared(): void
    {
        $this->sync([['product_id' => $this->product->id, 'quantity' => 2, 'key' => (string) $this->product->id]])->assertOk()->assertJson(['saved' => true]);
        $cart = StoreCart::sole();
        $this->assertSame($this->customer->id, $cart->party_id);
        $this->assertEquals(2, (float) $cart->item_count);
        $this->assertGreaterThan(0, (float) $cart->total);
        $this->assertSame($this->product->id, $cart->lines[0]['product_id']);
        $this->assertSame(32, strlen($cart->token));

        // التحديث على السلة نفسها، والسلة الفارغة تحذفها
        $this->sync([['product_id' => $this->product->id, 'quantity' => 3]])->assertOk();
        $this->assertEquals(3, (float) StoreCart::sole()->item_count);
        $this->sync([])->assertOk()->assertJson(['saved' => false]);
        $this->assertSame(0, StoreCart::count());
    }

    public function test_guest_cannot_sync_and_disabled_addon_saves_nothing(): void
    {
        $this->postJson(route('store.cart.sync', $this->store->slug, false), ['items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertUnauthorized();
        $this->store->update(['addons' => ['store_coupons']]);
        $this->sync([['product_id' => $this->product->id, 'quantity' => 1]])->assertOk()->assertJson(['saved' => false]);
        $this->assertSame(0, StoreCart::count());
    }

    public function test_layout_syncs_only_for_signed_in_customer_with_addon(): void
    {
        $this->get(route('store.cart', $this->store->slug, false))->assertOk()->assertDontSee('/cart/sync', false);
        $this->asCustomer()->get(route('store.cart', $this->store->slug, false))->assertOk()->assertSee('cart\/sync', false);
    }

    public function test_sweep_marks_idle_carts_and_auto_reminds_once(): void
    {
        Log::spy();
        $this->store->update(['cart_recovery' => ['delay' => 60, 'auto' => 1, 'second' => 24]]);
        $this->sync([['product_id' => $this->product->id, 'quantity' => 1]]);
        $this->assertSame([0, 0], StoreCarts::sweep());

        $this->travel(61)->minutes();
        $this->assertSame([1, 1], StoreCarts::sweep());
        $cart = StoreCart::sole();
        $this->assertNotNull($cart->abandoned_at);
        $this->assertSame(1, $cart->reminders);
        $this->assertSame('sms', $cart->last_reminder_via);

        // مرة واحدة فقط
        $this->travel(2)->days();
        $this->assertSame([0, 0], StoreCarts::sweep());
    }

    public function test_second_reminder_waits_for_the_gap(): void
    {
        $this->store->update(['cart_recovery' => ['delay' => 30, 'auto' => 2, 'second' => 24]]);
        $this->sync([['product_id' => $this->product->id, 'quantity' => 1]]);
        $this->travel(31)->minutes();
        StoreCarts::sweep();
        $this->travel(5)->hours();
        $this->assertSame([0, 0], StoreCarts::sweep());
        $this->travel(20)->hours();
        $this->assertSame([0, 1], StoreCarts::sweep());
        $this->assertSame(2, StoreCart::sole()->reminders);
    }

    public function test_activity_before_any_reminder_restarts_the_idle_time(): void
    {
        $this->sync([['product_id' => $this->product->id, 'quantity' => 1]]);
        $this->travel(61)->minutes();
        StoreCarts::sweep();
        $this->assertNotNull(StoreCart::sole()->abandoned_at);
        $this->sync([['product_id' => $this->product->id, 'quantity' => 2]]);
        $this->assertNull(StoreCart::sole()->abandoned_at);
    }

    public function test_order_after_abandon_is_recovered_and_plain_order_deletes_cart(): void
    {
        $items = [['product_id' => $this->product->id, 'quantity' => 1]];
        $order = fn () => $this->asCustomer()->postJson(route('store.order', $this->store->slug, false), ['fulfilment' => 'pickup', 'consent' => 1, 'items' => $items])->assertCreated();

        // طلب مباشر: السلة تُحذف ولا تُحسب
        $this->sync($items);
        $order();
        $this->assertSame(0, StoreCart::count());

        // ترك ثم تذكير ثم طلب: مستعادة بقيمة الطلب
        $this->sync($items);
        $this->travel(61)->minutes();
        StoreCarts::sweep();
        StoreCarts::remind(StoreCart::sole(), 'whatsapp');
        $order();
        $cart = StoreCart::sole();
        $this->assertNotNull($cart->recovered_at);
        $this->assertNotNull($cart->online_order_id);
        $this->assertEquals((float) $cart->order->total, (float) $cart->recovered_total);
    }

    public function test_restore_link_puts_items_and_code_back(): void
    {
        $promo = Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'عودة', 'type' => 'percent', 'value' => 10, 'code' => 'BACK10', 'is_active' => true, 'scope' => 'all']);
        $this->store->update(['cart_recovery' => ['code' => $promo->code]]);
        $this->sync([['product_id' => $this->product->id, 'quantity' => 2, 'key' => $this->product->id.'~abc', 'note' => 'بلا سكر', 'label' => 'بلا سكر']]);
        $cart = StoreCart::sole();

        $res = $this->get(route('store.cart.restore', [$this->store->slug, $cart->token], false))->assertOk();
        $res->assertSee('"'.$this->product->id.'~abc":2', false)->assertSee('BACK10', false);
        $this->assertNotNull($cart->fresh()->restored_at);
        $this->assertStringContainsString('BACK10', StoreCarts::message($cart->fresh()));
        $this->assertStringContainsString($cart->token, StoreCarts::message($cart->fresh()));

        $this->get(route('store.cart.restore', [$this->store->slug, str_repeat('x', 32)], false))->assertRedirect();
    }

    public function test_merchant_page_settings_and_reminders(): void
    {
        $this->sync([['product_id' => $this->product->id, 'quantity' => 1]]);
        $this->travel(61)->minutes();
        StoreCarts::sweep();
        $cart = StoreCart::sole();

        $this->actingAs($this->owner)->get(route('online-stores.carts'))->assertOk()->assertSee('data-sms-balance', false)->assertSee('رموز التحقق المجانية اليوم')->assertSee('سارة الأحمد')->assertSee('0551112255')->assertSee($this->product->name);
        $this->actingAs($this->owner)->get(route('online-stores.index'))->assertOk()->assertSee('data-carts-link', false);

        $this->actingAs($this->owner)->put(route('online-stores.cart-recovery', $this->store), ['delay' => 120, 'auto' => 2, 'second' => 12, 'code' => ''])->assertSessionHasNoErrors();
        $this->assertEquals(['delay' => 120, 'auto' => 2, 'second' => 12, 'code' => null], $this->store->fresh()->cart_recovery);
        $this->actingAs($this->owner)->put(route('online-stores.cart-recovery', $this->store), ['delay' => 7, 'auto' => 5, 'second' => 12])->assertSessionHasErrors(['delay', 'auto']);

        $res = $this->actingAs($this->owner)->post(route('online-stores.carts.remind', $cart->id), ['via' => 'whatsapp']);
        $this->assertStringStartsWith('https://wa.me/966551112255?text=', $res->headers->get('Location'));
        $this->actingAs($this->owner)->post(route('online-stores.carts.remind', $cart->id), ['via' => 'sms'])->assertSessionHas('status');
        $this->assertSame(2, $cart->fresh()->reminders);

        // متجر منشأة أخرى لا يصل إليه
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->actingAs($other)->post(route('online-stores.carts.remind', $cart->id), ['via' => 'sms'])->assertNotFound();
        }
    }

    public function test_stats_count_abandoned_and_recovered(): void
    {
        $items = [['product_id' => $this->product->id, 'quantity' => 1]];
        $this->sync($items);
        $this->travel(61)->minutes();
        StoreCarts::sweep();
        StoreCarts::remind(StoreCart::sole(), 'sms');
        $this->asCustomer()->postJson(route('store.order', $this->store->slug, false), ['fulfilment' => 'pickup', 'consent' => 1, 'items' => $items])->assertCreated();

        $page = $this->actingAs($this->owner)->get(route('online-stores.carts', ['tab' => 'recovered']))->assertOk();
        $this->assertSame(1, $page->viewData('stats')['abandoned']);
        $this->assertSame(1, $page->viewData('stats')['recovered']);
        $this->assertSame(100.0, (float) $page->viewData('stats')['rate']);
        $page->assertSee(StoreCart::sole()->order->number);
    }
}
