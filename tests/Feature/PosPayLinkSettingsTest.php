<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\Product;
use App\Models\User;
use App\Services\PosPayLinks;
use App\Services\ProductReviews;
use App\Services\StorePayments;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-3008: إعداد رابط الدفع في نقطة البيع مستقل عن إتمام طلب المتجر، وإضافة «تقييمات المنتجات» تُفعّل وتُوقف */
class PosPayLinkSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'pos-settings', 'name' => 'متجر الإعداد', 'is_active' => true, 'pickup' => true,
            'addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl', 'store_reviews'])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
    }

    private function save(array $data)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.pos-link.update', $this->store), $data + ['on' => 1, 'methods' => PosPayLinks::METHODS, 'hours' => 24, 'send' => ['whatsapp', 'qr'], 'after' => 'dialog']);
    }

    private function sell(array $methods)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'link', 'amount' => 100000]],
            'pay_link' => ['methods' => $methods, 'phone' => '0551234567', 'via' => 'qr'],
        ]);
    }

    private function keys(): array
    {
        return array_column(app(PosPayLinks::class)->forPos($this->register)['methods'] ?? [], 'key');
    }

    public function test_pos_methods_are_independent_of_the_store_checkout(): void
    {
        // التاجر أخفى تابي وتمارا من إتمام طلب المتجر، فيبقيان متاحين للرابط في نقطة البيع
        $this->store->update(['payment_settings' => ['tabby' => ['on' => false], 'tamara' => ['on' => false]]]);
        $this->assertSame(['card'], app(StorePayments::class)->methods($this->store->fresh()));
        $this->assertSame(['mada', 'card', 'applepay', 'tabby', 'tamara'], $this->keys());

        // ويختار لنقطة البيع مدى وتابي فقط
        $this->save(['methods' => ['mada', 'tabby']])->assertSessionHasNoErrors();
        $this->assertSame(['mada', 'tabby'], $this->keys());
        $this->sell(['applepay'])->assertStatus(422)->assertJsonValidationErrors('pay_link.methods');
        $this->sell(['mada', 'tabby'])->assertCreated();
        $req = PayRequest::sole();
        $this->assertSame(['mada', 'tabby'], $req->methods);
        $this->assertSame(['mada', 'tabby'], collect(app(PosPayLinks::class)->tree($req))->flatMap(fn ($g) => array_map(fn ($c) => $c['brand'] ?? $c['method'], $g['children']))->all());

        // تغيير الإعداد بعد الإرسال لا يكسر الرابط المرسل
        $this->save(['methods' => ['mada']])->assertSessionHasNoErrors();
        $this->assertContains('tabby', collect(app(PosPayLinks::class)->tree($req->fresh()))->flatMap(fn ($g) => array_column($g['children'], 'method'))->all());

        $html = $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->getContent();
        $this->assertStringContainsString('data-pos-link="on"', $html);
        $this->assertStringContainsString('data-pl-method="tabby" data-state="off"', $html);
        $this->assertStringContainsString('data-pl-method="mada" data-state="on"', $html);
    }

    public function test_the_merchant_switches_the_pos_link_off_and_on(): void
    {
        $this->save(['on' => 0, 'methods' => [], 'send' => []])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertNull(app(PosPayLinks::class)->forPos($this->register));
        $this->sell(['mada'])->assertStatus(422)->assertJsonValidationErrors('pay_link');
        $this->assertSame(0, PayRequest::count());
        $this->assertStringContainsString('data-pos-link="off"', $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->getContent());

        // التفعيل يحتاج طريقة ووسيلة، ويعيد الطرق المحفوظة
        $this->save(['on' => 1, 'methods' => [], 'send' => ['qr']])->assertSessionHasErrors('methods');
        $this->save(['on' => 1, 'methods' => ['card', 'tamara'], 'hours' => 6, 'send' => ['qr'], 'after' => 'notify'])->assertSessionHasNoErrors();
        $this->assertSame(['card', 'tamara'], $this->keys());
        $this->assertSame(['on' => true, 'methods' => ['card', 'tamara'], 'hours' => 6, 'send' => ['qr'], 'after' => 'notify'], PosPayLinks::settings($this->store->fresh()));
    }

    public function test_a_method_not_ready_in_the_account_is_not_offered(): void
    {
        $this->store->update(['addons' => ['store_online_payment']]); // تابي وتمارا بلا إضافتهما
        $this->save(['methods' => ['mada', 'tabby']]);
        $this->assertSame(['mada'], $this->keys());
        $this->assertStringContainsString('data-pl-method="tabby" data-state="unready"', $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->getContent());
    }

    public function test_other_merchants_cannot_change_the_pos_link(): void
    {
        $other = User::factory()->create(['establishment_id' => Establishment::create(['name' => 'منشأة أخرى'])->id, 'role' => 'owner']);
        $this->actingAs($other)->put(route('online-stores.pos-link.update', $this->store), ['on' => 0, 'hours' => 24, 'after' => 'dialog'])->assertNotFound();
        $this->assertTrue(PosPayLinks::settings($this->store->fresh())['on']);
    }

    public function test_reviews_addon_is_a_real_switch_shared_with_the_reviews_settings(): void
    {
        $this->store->update(['addons' => null]);
        $this->assertTrue(ProductReviews::on($this->store->fresh()));
        $html = $this->actingAs($this->owner)->get(route('online-stores.addons', $this->store))->assertOk()->getContent();
        $this->assertStringContainsString('data-addon="store_reviews" data-on="1"', $html);

        // الإيقاف من صفحة إعداد التقييمات يوقف الإضافة، والتفعيل من بطاقة الإضافة يعيدها
        $this->put(route('online-stores.reviews.settings', $this->store), ['on' => 0, 'auto' => 1, 'photos' => 1, 'request' => 1, 'edit_days' => 30, 'delay' => 24])->assertSessionHasNoErrors();
        $this->assertFalse(ProductReviews::on($this->store->fresh()));
        $this->assertFalse(Addons::storeOn($this->store->fresh(), 'store_reviews'));
        $this->put(route('online-stores.addons.update', [$this->store, 'store_reviews']), ['on' => 1])->assertSessionHas('status');
        $this->assertTrue(ProductReviews::on($this->store->fresh()));
        $this->assertContains('store_coupons', $this->store->fresh()->addons);
    }

    public function test_migration_keeps_each_store_reviews_state(): void
    {
        $base = ['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id, 'is_active' => true, 'pickup' => true];
        $offDefault = OnlineStore::create($base + ['slug' => 'm1', 'name' => 'م1', 'addons' => null, 'reviews' => ['on' => false]]);
        $onChosen = OnlineStore::create($base + ['slug' => 'm2', 'name' => 'م2', 'addons' => ['store_shipping'], 'reviews' => null]);
        $offChosen = OnlineStore::create($base + ['slug' => 'm3', 'name' => 'م3', 'addons' => ['store_shipping'], 'reviews' => ['on' => false]]);
        (require database_path('migrations/2027_01_06_000000_store_reviews_addon_switch.php'))->up();

        $this->assertSame(['store_coupons'], $offDefault->fresh()->addons);
        $this->assertSame(['store_shipping', 'store_reviews'], $onChosen->fresh()->addons);
        $this->assertSame(['store_shipping'], $offChosen->fresh()->addons);
    }
}
