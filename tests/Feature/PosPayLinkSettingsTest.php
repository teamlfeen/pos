<?php

namespace Tests\Feature;

use App\Models\AddonPrice;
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
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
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
        return $this->actingAs($this->owner)->put(route('online-stores.pos-link.update', $this->store), $data + ['on' => 1, 'methods' => PosPayLinks::METHODS, 'minutes' => 1440, 'send' => ['whatsapp', 'qr'], 'after' => 'dialog']);
    }

    private function sell(array $methods, array $link = [])
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'link', 'amount' => 100000]],
            'pay_link' => $link + ['methods' => $methods, 'phone' => '0551234567', 'via' => 'qr'],
        ]);
    }

    private function keys(): array
    {
        $c = app(PosPayLinks::class)->forPos($this->register);

        return array_column([...$c['methods'] ?? [], ...$c['later'] ?? []], 'key'); // رابط البطاقات ثم «اشترِ الآن وادفع لاحقًا» (TAS-3180)
    }

    public function test_pos_methods_are_independent_of_the_store_checkout(): void
    {
        \App\Models\PlatformSetting::put('store_payments', ['card_mode' => 'each']); // كل نوع بخيار (التجميع في اختباره)
        $this->assertSame(['mada', 'card', 'applepay', 'tabby', 'tamara'], $this->keys());

        // ويختار لنقطة البيع مدى وتابي فقط، والمتجر يبقى بطرقه كلها
        $this->save(['methods' => ['mada', 'tabby']])->assertSessionHasNoErrors();
        $this->assertSame(['mada', 'tabby'], $this->keys());
        $this->sell(['applepay'])->assertStatus(422)->assertJsonValidationErrors('pay_link.methods');
        $this->sell(['mada', 'tabby'])->assertStatus(422)->assertJsonValidationErrors('pay_link.methods'); // «اشترِ الآن وادفع لاحقًا» مستقل (TAS-3180)
        $this->sell(['mada'])->assertCreated();
        $req = PayRequest::sole();
        $req->update(['methods' => ['mada', 'card']]); // رابط مرسل بطريقة أخفاها التاجر بعده
        $this->assertSame(['mada', 'card'], collect(app(PosPayLinks::class)->tree($req))->flatMap(fn ($g) => array_map(fn ($c) => $c['brand'] ?? $c['method'], $g['children']))->all());

        // تغيير الإعداد بعد الإرسال لا يكسر الرابط المرسل
        $this->save(['methods' => ['mada']])->assertSessionHasNoErrors();
        $this->assertContains('card', collect(app(PosPayLinks::class)->tree($req->fresh()))->flatMap(fn ($g) => array_map(fn ($c) => $c['brand'] ?? $c['method'], $g['children']))->all());

        $html = $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->getContent();
        $this->assertStringContainsString('data-pos-link="on"', $html);
        $this->assertStringContainsString('data-pl-method="tabby" data-state="off"', $html);
        $this->assertStringContainsString('data-pl-method="mada" data-state="on"', $html);
    }

    /** طلب حسن 29/12: تابي أوقفه التاجر من طرق الدفع وظل يظهر للكاشير في رابط نقطة البيع */
    public function test_a_method_the_merchant_switched_off_never_reaches_the_cashier(): void
    {
        \App\Models\PlatformSetting::put('store_payments', ['card_mode' => 'each']);
        $this->save(['methods' => ['mada', 'tabby', 'tamara']])->assertSessionHasNoErrors();
        $this->assertSame(['mada', 'tabby', 'tamara'], $this->keys());

        $this->store->update(['payment_settings' => ['tabby' => ['on' => false]] + (array) $this->store->fresh()->payment_settings]); // «إيقاف» من سطر تابي
        $store = $this->store->fresh();
        $this->assertFalse(StorePayments::setting($store, 'tabby')['on']);
        $this->assertNotContains('tabby', app(StorePayments::class)->configured($store));
        $this->assertSame(['mada', 'tamara'], $this->keys());
        $this->sell(['tabby'])->assertStatus(422)->assertJsonValidationErrors('pay_link.methods');

        $html = $this->actingAs($this->owner)->get(route('online-stores.payments', $store))->assertOk()->getContent();
        $this->assertStringContainsString('data-pl-method="tabby" data-state="stopped"', $html);
        $this->assertStringContainsString(__('موقوفة في طرق الدفع'), $html);

        // تشغيله يعيده إلى الرابط باختيار التاجر السابق
        $this->store->update(['payment_settings' => ['tabby' => ['on' => true]] + (array) $store->fresh()->payment_settings]);
        $this->assertSame(['mada', 'tabby', 'tamara'], $this->keys());
    }

    public function test_the_merchant_switches_the_pos_link_off_and_on(): void
    {
        \App\Models\PlatformSetting::put('store_payments', ['card_mode' => 'each']); // كل نوع بخيار (التجميع في اختباره)
        $this->save(['on' => 0, 'methods' => [], 'send' => []])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertNull(app(PosPayLinks::class)->forPos($this->register));
        $this->sell(['mada'])->assertStatus(422)->assertJsonValidationErrors('pay_link');
        $this->assertSame(0, PayRequest::count());
        $this->assertStringContainsString('data-pos-link="off"', $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->getContent());

        // التفعيل يحتاج طريقة ووسيلة، ويعيد الطرق المحفوظة
        $this->save(['on' => 1, 'methods' => [], 'send' => ['qr']])->assertSessionHasErrors('methods');
        $this->save(['on' => 1, 'methods' => ['card', 'tamara'], 'minutes' => 360, 'send' => ['qr'], 'after' => 'notify'])->assertSessionHasNoErrors();
        $this->assertSame(['card', 'tamara'], $this->keys());
        $this->assertSame(['on' => true, 'methods' => ['card', 'tamara'], 'minutes' => 360, 'send' => ['qr'], 'after' => 'notify'], PosPayLinks::settings($this->store->fresh()));
    }

    public function test_a_method_not_ready_in_the_account_is_not_offered(): void
    {
        \App\Models\PlatformSetting::put('store_payments', ['card_mode' => 'each']); // كل نوع بخيار (التجميع في اختباره)
        $this->store->update(['addons' => ['store_online_payment']]); // تابي وتمارا بلا إضافتهما
        $this->save(['methods' => ['mada', 'tabby']]);
        $this->assertSame(['mada'], $this->keys());
        $this->assertStringContainsString('data-pl-method="tabby" data-state="unready"', $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->getContent());
    }

    /** TAS-3098: البطاقات طريقة واحدة «البطاقات» (الأصل)، والمنصة وحدها تقسّمها عامةً أو لمنشأة */
    public function test_cards_are_one_method_unless_the_platform_splits_them(): void
    {
        $this->assertTrue(PosPayLinks::cardsGrouped($this->store->establishment));
        $this->assertSame(['cards', 'tabby', 'tamara'], $this->keys());
        // «اشترِ الآن وادفع لاحقًا» قسم مستقل عن رابط البطاقات (TAS-3180)
        $c = app(PosPayLinks::class)->forPos($this->register);
        $this->assertSame([['cards'], ['tabby', 'tamara']], [array_column($c['methods'], 'key'), array_column($c['later'], 'key')]);
        $this->assertSame(['mada', 'card', 'applepay'], app(PosPayLinks::class)->forPos($this->register)['methods'][0]['brands']);

        // التاجر يحفظ «البطاقات» فتُحفظ أنواعها، والكاشير يرسلها فيصل العميل كل البطاقات
        $this->save(['methods' => ['cards', 'tamara']])->assertSessionHasNoErrors();
        $this->assertSame(['mada', 'card', 'applepay', 'tamara'], PosPayLinks::settings($this->store->fresh())['methods']);
        $html = $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->getContent();
        $this->assertStringContainsString('data-pl-method="cards" data-state="on"', $html);
        $this->assertStringContainsString('data-pl-keys="cards,tabby,tamara"', $html);
        $this->assertStringNotContainsString('data-pl-method="mada"', $html);
        $this->sell(['cards'])->assertCreated();
        $this->assertSame(['mada', 'card', 'applepay'], PayRequest::sole()->methods);

        // المنصة تقسّمها عامةً
        $admin = \App\Models\PlatformAdmin::query()->firstOrFail();
        \App\Models\PlatformSetting::put('store_payments', ['card_mode' => 'each'] + \App\Models\PlatformSetting::get('store_payments'));
        $this->assertSame(['mada', 'card', 'applepay', 'tamara'], $this->keys());
        // ولمنشأة بعينها تعيدها طريقة واحدة من ضوابطها
        $this->actingAs($admin, 'platform')->put(route('admin.stores.pos-controls', $this->store->establishment), ['c' => ['card_methods' => 'all'], 'reason' => 'عرض موحد للبطاقات'])->assertSessionHas('status');
        $this->assertSame(['cards', 'tamara'], $this->keys());
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()->assertSee('data-card-mode', false);
    }

    /** TAS-3097: الكاشير يختار صلاحية الرابط عند إنشائه، ويغيّرها من نافذة الرابط ما دام مفتوحًا */
    public function test_the_cashier_chooses_and_changes_the_link_validity(): void
    {
        // الخيارات من 15 دقيقة إلى 24 ساعة (طلب حسن 05/12)
        $this->assertSame([15, 30, 60, 180, 360, 720, 1440], array_column(app(PosPayLinks::class)->forPos($this->register)['minutesOptions'], 'm'));
        $this->assertSame(['15 دقيقة', '30 دقيقة', 'ساعة واحدة', '3 ساعات', '6 ساعات', '12 ساعة', '24 ساعة'], array_column(app(PosPayLinks::class)->forPos($this->register)['minutesOptions'], 'label'));
        $this->sell(['cards'], ['minutes' => 2880])->assertStatus(422)->assertJsonValidationErrors('pay_link.minutes');
        $this->sell(['cards'], ['minutes' => 15])->assertCreated();
        $req = PayRequest::sole();
        $this->assertEqualsWithDelta(now()->addMinutes(15)->getTimestamp(), $req->expires_at->getTimestamp(), 5);

        // بلا اختيار: إعداد المتجر (24 ساعة)
        $req->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $this->sell(['cards'])->assertCreated();
        $req = PayRequest::latest('id')->first();
        $this->assertEqualsWithDelta(now()->addHours(24)->getTimestamp(), $req->expires_at->getTimestamp(), 5);

        // التغيير من النافذة يبدأ من الآن
        $this->postJson(route('pos.pay-links.expiry', $req), ['minutes' => 720])->assertOk()->assertJsonPath('pay_link.state', 'open');
        $this->assertEqualsWithDelta(now()->addHours(12)->getTimestamp(), $req->fresh()->expires_at->getTimestamp(), 5);
        $this->postJson(route('pos.pay-links.expiry', $req), ['minutes' => 4320])->assertStatus(422);
        $this->postJson(route('pos.pay-links.cancel', $req))->assertOk();
        $this->postJson(route('pos.pay-links.expiry', $req), ['minutes' => 360])->assertStatus(409);

        // موظف منشأة أخرى لا يصل إلى الرابط
        $other = User::factory()->create(['establishment_id' => Establishment::create(['name' => 'منشأة أخرى'])->id, 'role' => 'owner']);
        $this->actingAs($other)->postJson(route('pos.pay-links.expiry', $req), ['minutes' => 360])->assertNotFound();

        // الإعداد القديم بالساعات يتحول إلى دقائق، وما فوق 24 ساعة يصير 24
        $this->store->update(['payment_settings' => ['pos_link' => ['hours' => 72]] + (array) $this->store->payment_settings]);
        $this->assertSame(1440, PosPayLinks::settings($this->store->fresh())['minutes']);
        $this->store->update(['payment_settings' => ['pos_link' => ['hours' => 6]] + (array) $this->store->fresh()->payment_settings]);
        $this->assertSame(360, PosPayLinks::settings($this->store->fresh())['minutes']);
    }

    public function test_other_merchants_cannot_change_the_pos_link(): void
    {
        $other = User::factory()->create(['establishment_id' => Establishment::create(['name' => 'منشأة أخرى'])->id, 'role' => 'owner']);
        $this->actingAs($other)->put(route('online-stores.pos-link.update', $this->store), ['on' => 0, 'minutes' => 1440, 'after' => 'dialog'])->assertNotFound();
        $this->assertTrue(PosPayLinks::settings($this->store->fresh())['on']);
    }

    public function test_product_reviews_are_core_and_nobody_can_switch_them_off(): void
    {
        // ليست في متجر الإضافات، ولا مسار يوقفها كإضافة (TAS-3031)
        $this->store->update(['addons' => ['store_coupons'], 'reviews' => ['on' => false]]);
        $this->assertTrue(ProductReviews::on($this->store->fresh()));
        $this->actingAs($this->owner)->get(route('online-stores.addons', $this->store))->assertOk()->assertDontSee('data-addon="store_reviews"', false);
        $this->put(route('online-stores.addons.update', [$this->store, 'store_reviews']), ['on' => 0])->assertNotFound();
        $this->assertArrayNotHasKey('store_reviews', Addons::catalog());

        // إعداد التقييمات بلا مفتاح تشغيل، وإرسال on=0 لا يوقفها
        $this->get(route('online-stores.reviews'))->assertOk()->assertSee('data-reviews-core', false)->assertDontSee('name="on"', false);
        $this->put(route('online-stores.reviews.settings', $this->store), ['on' => 0, 'auto' => 0, 'photos' => 1, 'request' => 1, 'edit_days' => 30, 'delay' => 24])->assertSessionHasNoErrors();
        $this->assertTrue(ProductReviews::on($store = $this->store->fresh()));
        $this->assertFalse(ProductReviews::settings($store)['auto']);
        $this->assertArrayNotHasKey('on', $store->reviews);
    }

    public function test_migration_turns_reviews_back_on_for_every_store(): void
    {
        $base = ['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id, 'is_active' => true, 'pickup' => true];
        $off = OnlineStore::create($base + ['slug' => 'm1', 'name' => 'م1', 'addons' => ['store_coupons'], 'reviews' => ['on' => false, 'auto' => false]]);
        $chosen = OnlineStore::create($base + ['slug' => 'm2', 'name' => 'م2', 'addons' => ['store_shipping', 'store_reviews'], 'reviews' => null]);
        AddonPrice::create(['addon_key' => 'store_reviews', 'model' => 'recurring', 'price_monthly' => 20, 'price_yearly' => 0]);
        (require database_path('migrations/2027_01_11_000000_product_reviews_core.php'))->up();

        $this->assertSame(['auto' => false], $off->fresh()->reviews);
        $this->assertSame(['store_shipping'], $chosen->fresh()->addons);
        $this->assertNull($chosen->fresh()->reviews);
        $this->assertTrue(ProductReviews::on($off->fresh()));
        $this->assertFalse(ProductReviews::settings($off->fresh())['auto']);
        $this->assertSame(0, AddonPrice::where('addon_key', 'store_reviews')->count());
    }
}
