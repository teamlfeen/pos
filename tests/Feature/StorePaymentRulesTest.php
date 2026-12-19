<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** قواعد طرق الدفع في المتجر الإلكتروني (TAS-3393): حد أدنى وأعلى لمبلغ الطلب لكل طريقة يُفرض في الخادم، والطريقة الافتراضية */
class StorePaymentRulesTest extends TestCase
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
            'slug' => 'rules-shop', 'name' => 'متجر القواعد', 'is_active' => true, 'pickup' => true, 'delivery' => false,
            'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
    }

    private function place(?string $payment, int $qty = 1)
    {
        return $this->postJson(route('store.order', $this->store->slug), array_filter([
            'name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $payment,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
        ]));
    }

    private function rules(array $data)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.payments.rules', $this->store), $data);
    }

    public function test_the_merchant_saves_limits_and_a_default_and_the_server_enforces_them(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()
            ->assertSee('قواعد طرق الدفع')->assertSee('limits[card][min]', false)->assertSee('limits[cod][max]', false);

        // البطاقات من 250 ⃁، والدفع عند الاستلام حتى 150 ⃁، والافتراضية الدفع عند الاستلام؛ والأعلى الأقل من الأدنى يُلغى
        $this->rules(['limits' => ['card' => ['min' => '250', 'max' => '100'], 'cod' => ['max' => '150']], 'default' => 'cod'])
            ->assertRedirect(route('online-stores.payments', $this->store).'#pay-rules')->assertSessionHas('status');
        $this->assertSame(['limits' => ['card' => ['min' => 250.0, 'max' => null], 'cod' => ['min' => null, 'max' => 150.0]], 'default' => 'cod'], StorePayments::rules($this->store->fresh()));
        $this->rules(['limits' => ['tabby' => ['min' => '-1']]])->assertSessionHasErrors('limits.tabby.min');
        $this->rules(['default' => 'cash'])->assertSessionHasErrors('default');
        auth()->logout();

        // إتمام الطلب: الافتراضية مختارة، وأسباب التعطيل حسب المبلغ في التسعير
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('value="on_delivery" class="sr-only" checked', false);
        $off = $this->postJson(route('store.quote', $this->store->slug), ['items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertOk()->json('pay_off');
        $this->assertSame(['card' => "متاحة للطلبات من 250\u{00A0}⃁"], $off);
        $off = $this->postJson(route('store.quote', $this->store->slug), ['items' => [['product_id' => $this->product->id, 'quantity' => 3]]])->assertOk()->json('pay_off');
        $this->assertSame(['on_delivery' => "متاح للطلبات حتى 150\u{00A0}⃁"], $off);

        // 100 ⃁: البطاقة مرفوضة بحدها، والاستلام مقبول. و300 ⃁: العكس
        $this->place('card')->assertUnprocessable()->assertJsonFragment(['payment' => ["البطاقات البنكية متاحة للطلبات من 250\u{00A0}⃁. اختر طريقة أخرى."]]);
        $this->place(null)->assertCreated();
        $this->place(null, 3)->assertUnprocessable()->assertJsonFragment(['payment' => ["الدفع عند الاستلام متاح للطلبات حتى 150\u{00A0}⃁. اختر طريقة أخرى."]]);
        $this->place('card', 3)->assertCreated()->assertJson(['pay' => true]);
    }

    public function test_without_rules_nothing_changes(): void
    {
        $this->assertSame(['limits' => [], 'default' => null], StorePayments::rules($this->store));
        $this->assertSame([], StorePayments::limitsOff($this->store, 99999));
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('value="card" class="sr-only" checked', false);
        $this->place('card')->assertCreated();
        $this->place(null)->assertCreated();
    }
}
