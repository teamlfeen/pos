<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** إيقاف الدفع عند الاستلام لكل متجر، وترتيب بطاقة المتجر في صفحة المتاجر (TAS-3007) */
class StoreCodSettingTest extends TestCase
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
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null]]);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'cod-shop', 'name' => 'متجر الاستلام', 'is_active' => true, 'pickup' => true, 'delivery' => false,
            'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
    }

    private function place(?string $payment)
    {
        return $this->postJson(route('store.order', $this->store->slug), array_filter([
            'name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $payment,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ]));
    }

    private function setCod(bool $on)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.payments.cod', $this->store), ['on' => $on ? 1 : 0]);
    }

    public function test_cod_is_on_by_default_and_the_merchant_switches_it_off_and_on(): void
    {
        $this->assertTrue(app(StorePayments::class)->cod($this->store));
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('data-pay="on_delivery"', false);

        $this->setCod(false)->assertRedirect(route('online-stores.payments', $this->store))->assertSessionHas('status');
        $this->store->refresh();
        $this->assertTrue(StorePayments::codSwitchedOff($this->store));
        $this->assertFalse(app(StorePayments::class)->cod($this->store));
        $this->assertSame([], array_diff(['card'], app(StorePayments::class)->methods($this->store)), 'card must stay available');

        // المتجر: يختفي الخيار وتُختار البطاقة، والخادم يرفض الطلب بلا دفع إلكتروني
        auth()->logout();
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertDontSee('data-pay="on_delivery"', false)->assertSee('data-pay="card"', false);
        $this->place('on_delivery')->assertUnprocessable()->assertJsonValidationErrors('payment');
        $this->place(null)->assertUnprocessable()->assertJsonValidationErrors('payment');
        $this->place('card')->assertCreated()->assertJson(['pay' => true]);
        $this->assertNotContains('cod', $this->store->fresh()->livePaymentLogos());
        // صفحة المنتج لا تعد بالدفع عند الاستلام وقد أُوقف (TAS-3091)
        $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk()
            ->assertDontSee('الدفع عند الاستلام: نقدًا أو بالشبكة')->assertSee('دفع إلكتروني آمن عند إتمام الطلب');

        $this->setCod(true)->assertSessionHas('status');
        auth()->logout();
        $this->place('on_delivery')->assertCreated();
        $this->assertSame('new', OnlineOrder::latest('id')->first()->status);
        $this->assertContains('cod', $this->store->fresh()->livePaymentLogos());
    }

    public function test_cod_stays_visible_while_the_store_has_no_online_payment(): void
    {
        $this->store->update(['addons' => ['store_coupons']]);
        $this->setCod(false)->assertSessionHas('warning');
        $this->store->refresh();
        $this->assertTrue(StorePayments::codSwitchedOff($this->store));
        $this->assertTrue(app(StorePayments::class)->cod($this->store));
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()
            ->assertSee('data-cod-box="forced"', false)->assertSee('data-cod-forced', false)->assertSee('تفعيل الدفع عند الاستلام');
        auth()->logout();
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('data-pay="on_delivery"', false);
        $this->place('on_delivery')->assertCreated();
    }

    public function test_payments_page_shows_the_cod_switch_and_only_the_owner_establishment_can_change_it(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()
            ->assertSee('data-cod-box="on"', false)->assertSee('إيقاف الدفع عند الاستلام')->assertSee('الدفع الإلكتروني');
        $this->setCod(false);
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('data-cod-box="off"', false);
        $this->actingAs($this->owner)->put(route('online-stores.payments.cod', $this->store), [])->assertSessionHasErrors('on');

        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->where('role', 'owner')->first();
        if ($other) {
            $this->actingAs($other)->put(route('online-stores.payments.cod', $this->store), ['on' => 1])->assertNotFound();
            $this->assertTrue(StorePayments::codSwitchedOff($this->store->fresh()));
        }
    }

    public function test_stores_page_groups_each_store_card_into_sections(): void
    {
        $html = $this->actingAs($this->owner)->get(route('online-stores.index'))->assertOk()
            ->assertSee('data-store-card="'.$this->store->public_id.'"', false)->assertSee('data-store-settings', false)
            ->assertSee('data-payments-link', false)->assertSee('data-shipping-link', false)->assertSee('data-design-link', false)->assertSee('data-addons-link', false)
            ->assertSee('data-banners-link', false)->assertSee('data-compare-link', false)->assertSee('data-maintenance-link', false)->assertSee('data-edit-store', false)
            ->assertSee('data-cod-state="on"', false)->getContent();
        $this->assertSame(1, substr_count($html, 'data-store-url>'.$this->store->url()));
        $this->setCod(false);
        $this->actingAs($this->owner)->get(route('online-stores.index'))->assertOk()->assertSee('data-cod-state="off"', false)->assertSee('عند الاستلام متوقف');
    }
}
