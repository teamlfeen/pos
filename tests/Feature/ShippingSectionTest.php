<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\PlatformCarrier;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\ShippingCarrier;
use App\Models\StoreWalletEntry;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** «الشحن والتوصيل» قسم مستقل (TAS-3723): شركات المنصة بسعرين، وتفعيل التاجر بسعره، وشركات كل منطقة توصيل */
class ShippingSectionTest extends TestCase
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
        Http::preventStrayRequests();
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'ship-section', 'name' => 'متجر القسم', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->store->branch->update(['phone' => '0112223344', 'lat' => 24.7, 'lng' => 46.7]);
        $this->store->establishment->update(['address' => ['city' => 'الرياض', 'district' => 'العليا', 'street' => 'طريق الملك فهد']]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 50, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
        PlatformSetting::put('torod', ['client_id' => Crypt::encryptString('plat-id'), 'client_secret' => Crypt::encryptString('plat-sec'), 'test_mode' => true, 'active' => true]);
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
    }

    /** المنصة تتيح سمسا: سعر المنصة 20 وسعر البيع المقترح 28 حتى 2 كجم، وكل كجم زائد 3 على التاجر و4 للعميل */
    private function catalog(bool $on = true): void
    {
        $this->actingAs($this->admin(), 'platform')->put(route('admin.shipping.catalog', 'smsa'), ['cost' => 20, 'cost_per_kg' => 3, 'price' => 28, 'price_per_kg' => 4, 'base_weight' => 2, 'eta' => '1–3 أيام', 'is_active' => $on ? 1 : 0])
            ->assertSessionHasNoErrors();
    }

    private function quote(array $over = [])
    {
        return $this->postJson(route('store.quote', $this->store->slug), $over + ['fulfilment' => 'delivery', 'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertOk();
    }

    public function test_platform_admin_sets_each_carrier_with_its_two_prices(): void
    {
        $this->actingAs($this->admin(), 'platform')->get(route('admin.shipping.edit'))->assertOk()->assertSee('data-carrier-catalog', false)->assertSee('سمسا إكسبريس')->assertSee('موقوفة');
        $this->put(route('admin.shipping.catalog', 'smsa'), ['price' => 10])->assertSessionHasErrors(['cost', 'base_weight']);
        $this->put(route('admin.shipping.catalog', 'torod'), ['cost' => 1, 'price' => 2, 'base_weight' => 1])->assertNotFound(); // المنصة الوسيطة ليست شركة
        $this->catalog();
        $pc = PlatformCarrier::where('code', 'smsa')->firstOrFail();
        $this->assertTrue($pc->is_active);
        $this->assertSame([20.0, 26.0, 29.0], [$pc->costFor(1.5), $pc->costFor(4), $pc->costFor(4.2)]);
        $this->get(route('admin.shipping.edit'))->assertSee('متاحة للتجار')->assertSee('20.00')->assertSee('28.00');
        $this->assertSame(['smsa'], PlatformCarrier::catalog()->pluck('code')->all());
    }

    /** أسعارنا للتاجر من بوليصات سلة (TAS-3750): الوزن الأساسي والكجم الإضافي، والسعر الثابت، ومواد التغليف، ولا يتغير التفعيل */
    public function test_merchant_prices_follow_salla_waybills(): void
    {
        $smsa = PlatformCarrier::where('code', 'smsa')->firstOrFail();
        $this->assertSame([29.5, 15.0, 2.43, '2–7 أيام', false], [(float) $smsa->cost, (float) $smsa->base_weight, (float) $smsa->cost_per_kg, $smsa->eta, $smsa->is_active]);
        $this->assertSame([29.5, 29.5, 41.65], [$smsa->costFor(1), $smsa->costFor(15), $smsa->costFor(19.4)]);
        $naqel = PlatformCarrier::where('code', 'naqel')->firstOrFail();
        $this->assertTrue($naqel->flat());
        $this->assertSame([23.0, 23.0], [$naqel->costFor(1), $naqel->costFor(40)]);
        $this->assertSame([34.5, 10.0], [(float) PlatformCarrier::where('code', 'ajex')->value('cost'), (float) PlatformCarrier::where('code', 'ajex')->value('base_weight')]);
        $this->assertTrue(PlatformCarrier::where('code', 'aramex')->value('free_packaging'));
        $this->assertSame(0, PlatformCarrier::where('code', 'imile')->count()); // بلا سعر في الرسالة

        // المنصة تتيحها فيراها التاجر كما في سلة
        PlatformCarrier::whereIn('code', ['smsa', 'naqel', 'aramex'])->update(['is_active' => true]);
        $page = $this->actingAs($this->owner)->get(route('shipping.index'))->assertOk();
        $page->assertSee('لأول 15 كجم')->assertSee('2.43')->assertSee('للشحنة')->assertSee('مواد تغليف مجانية')->assertSee('شاملة الضريبة')->assertSee('يوم واحد');
        $page->assertSee('\\u0022flat\\u0022:true', false);

        // الأدمن يعدّل مواد التغليف
        $this->actingAs($this->admin(), 'platform')->put(route('admin.shipping.catalog', 'smsa'), ['cost' => 29.5, 'cost_per_kg' => 2.43, 'price' => 35, 'base_weight' => 15, 'free_packaging' => 1, 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $this->assertTrue(PlatformCarrier::where('code', 'smsa')->value('free_packaging'));
    }

    public function test_merchant_sees_only_what_the_platform_offers_and_enables_it_at_their_price(): void
    {
        $this->catalog();
        $this->actingAs($this->admin(), 'platform')->put(route('admin.shipping.catalog', 'aramex'), ['cost' => 18, 'price' => 25, 'base_weight' => 1, 'is_active' => 0])->assertSessionHasNoErrors();
        $page = $this->actingAs($this->owner)->get(route('shipping.index'))->assertOk()->assertSee('data-catalog', false);
        $page->assertSee('سمسا إكسبريس')->assertDontSee('data-carrier-row="aramex"', false)->assertDontSee('data-carrier-row="barq"', false)->assertSee('28.00')->assertSee('غير مفعّلة');
        // القسم مستقل في القائمة الجانبية لا تحت المتجر الإلكتروني
        $page->assertSee('href="'.route('shipping.zones').'"', false);
        $this->get(route('online-stores.design', $this->store))->assertDontSee('href="'.route('online-stores.shipping', $this->store).'"', false);

        $this->put(route('shipping.carriers.update', 'aramex'), ['price' => 30])->assertNotFound(); // أوقفتها المنصة
        $this->put(route('shipping.carriers.update', 'smsa'), [])->assertSessionHasErrors('price');
        $this->put(route('shipping.carriers.update', 'smsa'), ['price' => 32, 'price_per_kg' => 5, 'free_over' => 400])->assertSessionHasNoErrors()->assertSessionHas('status');
        $c = ShippingCarrier::where('online_store_id', $this->store->id)->where('code', 'smsa')->firstOrFail();
        $this->assertTrue($c->fromCatalog() && $c->is_active && $c->viaPlatform());
        $this->assertSame([32.0, 2.0, 5.0, 400.0], [(float) $c->base_fee, (float) $c->base_weight, (float) $c->per_kg, (float) $c->free_over]);
        $this->assertContains('store_shipping', $this->store->fresh()->addons); // إضافة الشحن تُفعَّل تلقائيًا
        $this->get(route('shipping.index'))->assertSee('مفعّلة')->assertSee('32.00')->assertSee('12.00'); // ربحه 32 − 20
        // بطاقة النوع تعرض شركاته بأسمائها، والمفعّلة أولًا بسعر التاجر (طلب حسن #33)
        preg_match('/<li[^>]*data-service-carrier="smsa"\s+data-on\s*>(.*?)<\/li>/s', $this->get(route('shipping.index'))->getContent(), $li);
        $this->assertStringContainsString('سمسا إكسبريس', $li[1] ?? '');
        $this->assertStringContainsString('badge-good', $li[1]);
        $this->assertStringContainsString('32.00', $li[1]);

        // العميل يرى سمسا بسعر التاجر: 4 قطع × 0.5 = 2 كجم داخل الأساسي، و6 قطع = 3 كجم فكجم زائد بـ5
        auth()->logout();
        $this->assertEquals(32, $this->quote(['carrier_id' => $c->id, 'city' => 'جدة', 'items' => [['product_id' => $this->product->id, 'quantity' => 4]]])->json('delivery'));
        $this->assertEquals(37, $this->quote(['carrier_id' => $c->id, 'city' => 'جدة', 'items' => [['product_id' => $this->product->id, 'quantity' => 6]]])->json('delivery'));

        // إيقاف المنصة للشركة يخفيها عن عملاء التاجر
        $this->catalog(false);
        $this->assertTrue($c->fresh()->platformStopped());
        $this->assertSame([], $this->store->fresh()->carriers()->pluck('id')->all());
        $this->catalog();

        // إيقاف التاجر لها
        $this->actingAs($this->owner)->delete(route('shipping.carriers.destroy', 'smsa'))->assertRedirect(route('shipping.index'));
        $this->assertFalse($c->fresh()->is_active);
    }

    public function test_enabling_a_carrier_sends_a_structured_message_without_the_hidden_provider(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->catalog();
        $this->actingAs($this->owner)->put(route('shipping.carriers.update', 'smsa'), ['price' => 32, 'price_per_kg' => 5])->assertSessionHasNoErrors();
        $sent = null;
        \Illuminate\Support\Facades\Notification::assertSentTo($this->owner, \App\Notifications\CarrierEnabled::class, function ($n) use (&$sent) {
            $sent = $n;

            return true;
        });
        $mail = implode("\n", $sent->toMail($this->owner)->introLines);
        $data = $sent->toArray($this->owner);
        // الاسم والخدمة والسعر للعميل والتكلفة والاستلام والبوليصة، بلا اسم المزود الوسيط
        foreach (['سمسا إكسبريس', 'شحن اعتيادي', '32.00 ر.س للشحنة حتى 2 كجم', 'ولكل كجم زائد 5.00 ر.س', 'التكلفة عليك: 20.00 ر.س', 'الاستلام:', 'إنشاء البوليصة لدى سمسا إكسبريس'] as $text) {
            $this->assertStringContainsString($text, $mail);
        }
        $this->assertStringNotContainsStringIgnoringCase('طرود', $mail.$data['body']);
        $this->assertStringNotContainsStringIgnoringCase('torod', $mail.$data['body']);
        $this->assertSame('shipping', $data['ref_type']);
        $this->assertStringContainsString('is now enabled', $data['i18n']['en']['title']);

        // تعديل السعر لا يكرر الرسالة، وتغيير طريقة الربط يرسلها
        \Illuminate\Support\Facades\Notification::fake();
        $this->put(route('shipping.carriers.update', 'smsa'), ['price' => 35])->assertSessionHasNoErrors();
        \Illuminate\Support\Facades\Notification::assertNothingSent();
        $this->put(route('shipping.carriers.update', 'smsa'), ['price' => 35, 'via' => 'manual'])->assertSessionHasNoErrors();
        \Illuminate\Support\Facades\Notification::assertSentTo($this->owner, \App\Notifications\CarrierEnabled::class, fn ($n) => str_contains($n->body(), 'اكتب رقمها في صفحة الطلب'));
    }

    public function test_enabling_covers_every_store_and_never_replaces_an_own_account_link(): void
    {
        $this->catalog();
        $second = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->store->establishment_id, 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id,
            'slug' => 'ship-section-2', 'name' => 'المتجر الثاني', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $own = $second->shippingCarriers()->create(['establishment_id' => $second->establishment_id, 'code' => 'smsa', 'base_fee' => 15, 'item_weight' => 0.5, 'is_active' => true,
            'credentials' => ['api_key' => 'k'], 'settings' => ['via' => 'own']]);
        $this->actingAs($this->owner)->put(route('shipping.carriers.update', 'smsa'), ['price' => 30])->assertSessionHas('error', fn ($m) => str_contains($m, 'المتجر الثاني'));
        $this->assertSame(0, ShippingCarrier::where('online_store_id', $this->store->id)->count());

        $own->update(['is_active' => false]);
        $this->put(route('shipping.carriers.update', 'smsa'), ['price' => 30])->assertSessionHasNoErrors();
        $this->assertSame([30.0, 30.0], ShippingCarrier::where('code', 'smsa')->orderBy('online_store_id')->get()->map(fn ($c) => (float) $c->base_fee)->all());
        $this->assertTrue($own->fresh()->fromCatalog() && $own->fresh()->credentials === null);
    }

    public function test_each_delivery_zone_picks_its_carriers(): void
    {
        $this->catalog();
        $this->actingAs($this->owner)->put(route('shipping.carriers.update', 'smsa'), ['price' => 30])->assertSessionHasNoErrors();
        $c = ShippingCarrier::where('code', 'smsa')->firstOrFail();
        $this->get(route('shipping.zones'))->assertOk()->assertSee('data-zones', false)->assertSee('data-zone-carrier-pick', false)->assertSee('value="smsa"', false);

        // منطقة الرياض بمندوب المتجر فقط، ومنطقة جدة بكل الشركات
        $this->post(route('online-stores.zones.store', $this->store), ['cities' => ['الرياض'], 'fee' => 10, 'is_active' => 1, 'carriers_mode' => 'pick', '_to' => 'shipping'])
            ->assertRedirect(route('shipping.zones', ['store' => $this->store->public_id]));
        $this->post(route('online-stores.zones.store', $this->store), ['cities' => ['جدة'], 'fee' => 20, 'is_active' => 1, 'carriers_mode' => 'all'])->assertRedirect(route('shipping.zones', ['store' => $this->store->public_id]));
        $this->post(route('online-stores.zones.store', $this->store), ['cities' => ['الدمام'], 'fee' => 20, 'is_active' => 1, 'carriers_mode' => 'pick', 'carriers' => ['torodx']])->assertSessionHasErrors('carriers.0');
        [$riyadh, $jeddah] = $this->store->zones()->orderBy('id')->get()->all();
        $this->assertSame([], $riyadh->carriers);
        $this->assertNull($jeddah->carriers);
        $this->get(route('shipping.zones'))->assertSee('بلا شركات')->assertSee('كل شركات المتجر');

        $c = $c->fresh()->setRelation('store', $this->store->fresh());
        $this->assertTrue($c->covers('جدة') && ! $c->covers('Riyadh'));
        auth()->logout();
        $this->quote()->assertJsonPath('carriers.0.except', ['الرياض', 'Riyadh']);
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'delivery', 'consent' => 1, 'carrier_id' => $c->id,
            'city' => 'الرياض', 'address' => 'حي الملقا', 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertUnprocessable()->assertJsonValidationErrors('carrier_id');

        // المنطقة تختار سمسا: تعود متاحة
        $this->actingAs($this->owner)->put(route('online-stores.zones.update', [$this->store, $riyadh]), ['cities' => ['الرياض'], 'fee' => 10, 'is_active' => 1, 'carriers_mode' => 'pick', 'carriers' => ['smsa']])->assertSessionHasNoErrors();
        $this->assertTrue($c->fresh()->setRelation('store', $this->store->fresh())->covers('الرياض'));
        $this->get(route('shipping.zones'))->assertSee('سمسا إكسبريس');
    }

    public function test_a_zone_served_by_carriers_only_has_no_zone_fee(): void
    {
        $this->catalog();
        $this->actingAs($this->owner)->put(route('shipping.carriers.update', 'smsa'), ['price' => 30])->assertSessionHasNoErrors();
        $route = route('online-stores.zones.store', $this->store);
        // بلا مندوب ولا شركة: لا أحد يوصل
        $this->post($route, ['cities' => ['الدمام'], 'fee' => 20, 'is_active' => 1, 'own_delivery' => 0, 'carriers_mode' => 'none'])->assertSessionHasErrors('carriers_mode');
        // جدة بشركات الشحن وحدها: رسوم كل شركة من سعرها، وما كُتب في رسوم المنطقة يُهمل
        $this->post($route, ['cities' => ['جدة'], 'fee' => 20, 'min_order' => 50, 'is_active' => 1, 'own_delivery' => 0, 'carriers_mode' => 'all'])->assertSessionHasNoErrors();
        $z = $this->store->zones()->firstOrFail();
        $this->assertSame([false, 0.0, null, null], [$z->own_delivery, (float) $z->fee, $z->min_order, $z->carriers]);
        $this->get(route('shipping.zones'))->assertSee('بلا مندوب المتجر');

        // المناطق كلها لشركات الشحن: لا توصيل بالمندوب ولا اختيار منطقة، والشركة بسعرها
        $store = $this->store->fresh();
        $this->assertFalse($store->ownDelivery());
        $this->assertSame(0, $store->activeZones()->count());
        auth()->logout();
        $c = ShippingCarrier::where('code', 'smsa')->firstOrFail();
        $q = $this->quote(['carrier_id' => $c->id, 'city' => 'جدة']);
        $this->assertEquals(30, $q->json('delivery'));
        $this->assertFalse((bool) $q->json('zone_required'));

        // منطقة ثانية بالمندوب تعيده لمدنها
        $this->actingAs($this->owner)->post($route, ['cities' => ['الرياض'], 'fee' => 15, 'is_active' => 1, 'own_delivery' => 1, 'carriers_mode' => 'none'])->assertSessionHasNoErrors();
        $this->assertTrue($this->store->fresh()->ownDelivery());
        $this->assertSame(['الرياض'], $this->store->fresh()->activeZones()->pluck('name')->all());
    }

    public function test_shipment_cost_is_the_platform_price_not_the_provider_cost(): void
    {
        $this->catalog();
        $ok = fn (array $data = []) => Http::response(['status' => true, 'code' => 200, 'message' => 'ok', 'data' => $data]);
        $torod = [['id' => 31, 'title' => 'SMSA Express', 'title_arabic' => 'سمسا', 'carrier_logo' => null, 'approximate_delivery_time_arabic' => 'يومان', 'rate' => 17, 'cod_fee' => 0, 'is_own' => 0]];
        Http::fake([
            '*/token' => $ok(['bearer_token' => 'tok-p']),
            '*/api/get-all/regions*' => $ok([['region_id' => 2, 'region_name' => 'Makkah']]),
            '*/api/get-all/cities*' => $ok([['id' => 14, 'cities_id' => 14, 'city_name' => 'Jeddah', 'city_name_ar' => 'جدة']]),
            '*/create/address' => $ok(['id' => 9, 'warehouse' => 'WH-PLAT']),
            '*/courier/partners/list' => $ok($torod),
            '*/order/create' => $ok(['order_id' => '880011']),
            '*/api/courier/partners' => $ok($torod),
            '*/order/ship/process' => $ok(['tracking_id' => 'TR-9', 'aws_label' => null]),
        ]);
        $this->actingAs($this->owner)->put(route('shipping.carriers.update', 'smsa'), ['price' => 30])->assertSessionHasNoErrors();
        $c = ShippingCarrier::where('code', 'smsa')->firstOrFail();
        auth()->logout();
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'delivery', 'consent' => 1, 'carrier_id' => $c->id,
            'city' => 'جدة', 'address' => 'حي الروضة', 'items' => [['product_id' => $this->product->id, 'quantity' => 8]]])->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertEquals(38, $order->delivery_fee); // 4 كجم: 30 + 2 × 4
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        // تكلفة المزود 17، والتاجر يدفع سعر المنصة: 20 + 2 × 3
        $this->assertEquals(-26, StoreWalletEntry::where('online_order_id', $order->fresh()->id)->where('kind', 'shipping')->value('amount'));
        $this->assertEquals(26, $order->fresh()->shipping_cost);
    }

    public function test_carriers_are_grouped_by_service_and_a_whole_service_can_be_stopped(): void
    {
        $this->catalog();
        $admin = $this->actingAs($this->admin(), 'platform');
        // برق سريع افتراضيًا، والمنصة تنقل أرامكس إلى الدولي
        $admin->put(route('admin.shipping.catalog', 'barq'), ['cost' => 15, 'price' => 22, 'base_weight' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $admin->put(route('admin.shipping.catalog', 'aramex'), ['cost' => 40, 'price' => 55, 'base_weight' => 1, 'is_active' => 1, 'service' => 'international'])->assertSessionHasNoErrors();
        $admin->put(route('admin.shipping.catalog', 'jt'), ['cost' => 18, 'price' => 24, 'base_weight' => 1, 'is_active' => 1, 'service' => 'space'])->assertSessionHasErrors('service');
        $this->assertSame(['fast', 'international', 'standard'], [PlatformCarrier::for('barq')->serviceKey(), PlatformCarrier::for('aramex')->serviceKey(), PlatformCarrier::for('smsa')->serviceKey()]);
        $this->get(route('admin.shipping.edit'))->assertSee('شحن دولي');

        $page = $this->actingAs($this->owner)->get(route('shipping.index'))->assertOk();
        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/data-service-dialog="fast".*?data-carrier-row="barq"/su', $html);
        $this->assertMatchesRegularExpression('/data-service-dialog="international".*?data-carrier-row="aramex"/su', $html);
        $page->assertDontSee('data-service="cold"', false)->assertSee('مفعّل 0 من 1');

        $this->put(route('shipping.carriers.update', 'smsa'), ['price' => 30])->assertSessionHasNoErrors();
        $this->put(route('shipping.carriers.update', 'barq'), ['price' => 25])->assertSessionHasNoErrors();
        $this->get(route('shipping.index'))->assertSee('مفعّل 1 من 1')->assertSee('2 / 3');

        // مفتاح «شحن سريع» يوقف برق وحدها، وسمسا (اعتيادي) تبقى
        $this->delete(route('shipping.services.destroy', 'fast'))->assertRedirect(route('shipping.index'))->assertSessionHas('status');
        $rows = ShippingCarrier::where('online_store_id', $this->store->id)->pluck('is_active', 'code');
        $this->assertSame([false, true], [(bool) $rows['barq'], (bool) $rows['smsa']]);
        $this->delete('/settings/shipping/services/space')->assertNotFound();
    }
}
