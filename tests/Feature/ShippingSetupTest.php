<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\ShippingCarrier;
use App\Models\StoreWalletEntry;
use App\Models\User;
use App\Shipping\Carriers;
use App\Shipping\PlatformOto;
use App\Support\SaudiCities;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * الشحن حسب الأصول (TAS-3388): مدن مناطق التوصيل من قائمة، والشركات الفعلية فقط، والشحن عبر حساب المنصة
 * بالأرخص بين طرود وOTO خلف الكواليس، ومدن تغطية الشركة، وOTO في لوحة المنصة.
 */
class ShippingSetupTest extends TestCase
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
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'ship-setup', 'name' => 'متجر الأصول', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->store->branch->update(['phone' => '0112223344', 'lat' => 24.7, 'lng' => 46.7]);
        $this->store->establishment->update(['address' => ['city' => 'الرياض', 'district' => 'العليا', 'street' => 'طريق الملك فهد']]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 50, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
        $this->actingAs($this->owner)->put(route('online-stores.addons.update', [$this->store, 'store_shipping']), ['on' => 1])->assertRedirect();
    }

    private function providers(bool $torod = true, bool $oto = true): void
    {
        if ($torod) {
            PlatformSetting::put('torod', ['client_id' => Crypt::encryptString('plat-id'), 'client_secret' => Crypt::encryptString('plat-sec'), 'test_mode' => true, 'active' => true]);
        }
        if ($oto) {
            PlatformSetting::put('oto', ['refresh_token' => Crypt::encryptString('oto-refresh'), 'test_mode' => true, 'active' => true]);
        }
    }

    /** طرود: سمسا 30 وأرامكس 25. OTO: سمسا 26 + 1 للدفع عند الاستلام، وJ&T 20 */
    private function fakeProviders(array $over = []): void
    {
        $ok = fn (array $data = []) => Http::response(['status' => true, 'code' => 200, 'message' => 'ok', 'data' => $data]);
        $torod = [
            ['id' => 31, 'title' => 'SMSA Express', 'title_arabic' => 'سمسا', 'carrier_logo' => 'https://demo.stage.torod.co/logo/smsa.png', 'approximate_delivery_time_arabic' => 'يومان', 'rate' => 30, 'cod_fee' => 0, 'is_own' => 0],
            ['id' => 32, 'title' => 'Aramex', 'title_arabic' => 'أرامكس', 'carrier_logo' => null, 'approximate_delivery_time_arabic' => '3 أيام', 'rate' => 25, 'cod_fee' => 0, 'is_own' => 0],
        ];
        Http::fake($over + [
            '*/token' => $ok(['bearer_token' => 'tok-p']),
            '*/api/get-all/regions*' => $ok([['region_id' => 2, 'region_name' => 'Makkah']]),
            '*/api/get-all/cities*' => $ok([['id' => 14, 'cities_id' => 14, 'city_name' => 'Jeddah', 'city_name_ar' => 'جدة']]),
            '*/create/address' => $ok(['id' => 9, 'warehouse' => 'WH-PLAT']),
            '*/courier/partners/list' => $ok($torod),
            '*/order/create' => $ok(['order_id' => '880011']),
            '*/api/courier/partners' => $ok($torod),
            '*/order/ship/process' => $ok(['tracking_id' => 'TR-1', 'aws_label' => null]),
            '*tryoto.com/rest/v2/refreshToken' => Http::response(['access_token' => 'oto-tok', 'token_type' => 'Bearer', 'expires_in' => 3600, 'success' => true]),
            '*tryoto.com/rest/v2/checkOTODeliveryFee' => Http::response(['success' => true, 'deliveryCompany' => [
                ['deliveryOptionId' => 7100, 'deliveryCompanyName' => 'jtexpress', 'deliveryOptionName' => 'J&T Express', 'price' => 20, 'codCharge' => 2, 'avgDeliveryTime' => '1 to 2 Working Days', 'logo' => 'https://storage.googleapis.com/tryoto-public/delivery-logo/jandt.png'],
                ['deliveryOptionId' => 7200, 'deliveryCompanyName' => 'smsa', 'deliveryOptionName' => 'SMSA', 'price' => 26, 'codCharge' => 1, 'avgDeliveryTime' => '2 to 3 Working Days', 'logo' => 'http://insecure/smsa.png'],
            ]]),
            '*tryoto.com/rest/v2/createPickupLocation' => Http::response(['success' => true, 'pickupLocationCode' => 'lf-x']),
            '*tryoto.com/rest/v2/createOrder' => Http::response(['success' => true, 'otoId' => 555]),
            '*tryoto.com/rest/v2/orderStatus' => Http::response(['success' => true, 'otoId' => 555, 'status' => 'shipmentCreated', 'shipmentId' => 91, 'dcTrackingNumber' => 'SMSA-778', 'deliveryCompany' => 'smsa', 'printAWBURL' => 'https://oto.example/awb.pdf']),
            '*tryoto.com/rest/v2/cancelShipment' => Http::response(['success' => true]),
            '*tryoto.com/rest/v2/getCities' => Http::response(['success' => true, 'getCities' => ['totalCount' => 312, 'perPage' => 500, 'Cities' => []]]),
        ]);
    }

    private function order(ShippingCarrier $c, array $over = []): TestResponse
    {
        return $this->postJson(route('store.order', $this->store->slug), $over + ['name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'delivery', 'consent' => 1, 'carrier_id' => $c->id,
            'city' => 'جدة', 'address' => 'حي الروضة', 'items' => [['product_id' => $this->product->id, 'quantity' => 2]]]);
    }

    public function test_delivery_zone_cities_come_from_the_saudi_list(): void
    {
        $route = route('online-stores.zones.store', $this->store);
        // المدينة إجبارية ومن القائمة فقط
        $this->post($route, ['name' => 'g', 'fee' => 10, 'is_active' => 1])->assertSessionHasErrors('cities');
        $this->post($route, ['cities' => ['مدينة وهمية'], 'fee' => 10, 'is_active' => 1])->assertSessionHasErrors('cities.0');
        // الاسم الفارغ = أسماء المدن بترتيب القائمة
        $this->post($route, ['cities' => ['الخبر', 'الدمام'], 'fee' => 15, 'is_active' => 1])->assertSessionHasNoErrors();
        $z = $this->store->zones()->firstOrFail();
        $this->assertSame(['الدمام', 'الخبر'], $z->cities);
        $this->assertSame('الدمام، الخبر', $z->name);
        $this->assertTrue($z->serves('Dammam') && $z->serves('الخُبر') && ! $z->serves('جدة'));

        // التعديل يحفظ المدن، والصفحة تعرضها ونافذتها تحمل قائمة المدن
        $this->put(route('online-stores.zones.update', [$this->store, $z]), ['cities' => ['الرياض'], 'name' => 'شمال الرياض', 'areas' => 'الملقا، الياسمين', 'fee' => 20, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['الرياض'], $z->fresh()->cities);
        $this->get(route('online-stores.shipping', $this->store))->assertOk()->assertSee('data-zone-cities', false)->assertSee('data-city-picker', false)
            ->assertSee('value="حائل"', false)->assertSee('شمال الرياض');
        // في صفحة الدفع: مدن المنطقة بالعربية والإنجليزية لاختيارها تلقائيًا من عنوان العميل
        auth()->logout();
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('\u0022cities\u0022:[\u0022الرياض\u0022,\u0022Riyadh\u0022]', false);
    }

    public function test_add_dialog_lists_actual_companies_only(): void
    {
        $this->providers(true, false);
        $page = $this->get(route('online-stores.shipping', $this->store))->assertOk();
        foreach (['سمسا إكسبريس', 'أرامكس', 'برق', 'ناقل إكسبريس', 'ثابت'] as $name) {
            $page->assertSee('>'.$name.'</option>', false);
        }
        $page->assertDontSee('طرود (شركات شحن متعددة)')->assertDontSee('شحن لفين (شركات شحن متعددة)')->assertDontSee('تفعيل شحن لفين')
            ->assertSee('عبر حساب المنصة')->assertSee('حسابي لدى الشركة')->assertSee('data-platform-hint', false)
            // ولا يُطبع خيار المنصة الوسيطة أصلًا (Safari على iOS يعرض الخيار المخفي)، ولا يُذكر اسم طرود
            ->assertDontSee('value="torod"', false)->assertDontSee('value="sabeel"', false)
            ->assertDontSee('شركات شحن متعددة بحسابك')->assertDontSee('كل شركات الشحن المتاحة')->assertDontSee('طرود');
        // المنصات الوسيطة لا تُضاف شركاتٍ
        foreach (['torod', 'sabeel', 'oto'] as $code) {
            $this->post(route('online-stores.carriers.store', $this->store), ['code' => $code, 'base_fee' => 10, 'is_active' => 1])->assertSessionHasErrors('code');
        }
        $this->assertFalse($this->store->shippingCarriers()->exists());
        // شركة يدوية بحسابها وبمدن تغطية
        $this->post(route('online-stores.carriers.store', $this->store), ['code' => 'spl', 'base_fee' => 18, 'is_active' => 1, 'settings' => ['via' => 'own'], 'cities' => ['جدة', 'الرياض', 'كوكب']])->assertSessionHasErrors('cities.2');
        $this->post(route('online-stores.carriers.store', $this->store), ['code' => 'spl', 'base_fee' => 18, 'is_active' => 1, 'settings' => ['via' => 'own'], 'cities' => ['جدة', 'الرياض']])->assertSessionHasNoErrors();
        $c = $this->store->shippingCarriers()->firstOrFail();
        $this->assertSame(['own', ['الرياض', 'جدة']], [$c->settings['via'], $c->settings['cities']]);
        $this->assertFalse($c->viaPlatform());
    }

    public function test_company_via_platform_ships_with_the_cheapest_provider_behind_the_scenes(): void
    {
        // قبل حساب للمنصة: «عبر حساب المنصة» غير متاح
        $this->post(route('online-stores.carriers.store', $this->store), ['code' => 'smsa', 'is_active' => 1, 'item_weight' => 0.5, 'settings' => ['via' => 'platform', 'pricing' => 'live']])->assertSessionHas('error');
        $this->providers();
        $this->fakeProviders();
        // شركة غير معروفة لدى المزودين لا تُشحن عبر المنصة (تُحفظ بحساب المتجر)
        $this->post(route('online-stores.carriers.store', $this->store), ['code' => 'test', 'base_fee' => 5, 'is_active' => 1, 'settings' => ['via' => 'platform']])->assertSessionHasNoErrors();
        $this->assertFalse(ShippingCarrier::where('code', 'test')->firstOrFail()->viaPlatform());

        $this->post(route('online-stores.carriers.store', $this->store), ['code' => 'smsa', 'is_active' => 1, 'item_weight' => 0.5, 'settings' => ['via' => 'platform', 'pricing' => 'live', 'margin' => 3], 'credentials' => ['api_key' => 'ignored']])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn ($s) => str_contains($s, 'عبر حساب المنصة'));
        $c = ShippingCarrier::where('code', 'smsa')->firstOrFail();
        $this->assertTrue($c->viaPlatform() && Carriers::live($c));
        $this->assertNull($c->credentials);
        $this->get(route('online-stores.shipping', $this->store))->assertSee('عبر حساب المنصة')->assertDontSee('data-platform-hint', false);

        // العميل يرى سمسا وحدها بأرخص سعر بين المزودين: OTO (26 + 1 عند الاستلام) أرخص من طرود (30)، + هامش المتجر 3
        auth()->logout();
        $q = $this->postJson(route('store.quote', $this->store->slug), ['fulfilment' => 'delivery', 'carrier_id' => $c->id, 'city' => 'جدة', 'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertOk();
        $opts = $q->json('couriers.'.$c->id.'.options');
        $this->assertCount(1, $opts);
        $this->assertSame(['oto:7200', 'سمسا إكسبريس', 27.0, 30.0], [$opts[0]['id'], $opts[0]['name'], (float) $opts[0]['cost'], (float) $opts[0]['fee']]);
        $this->assertNull($opts[0]['logo']); // شعار بغير https يُهمل
        $this->assertStringNotContainsStringIgnoringCase('oto', $opts[0]['name'].$opts[0]['eta']);
        $page = $this->get(route('store.checkout', $this->store->slug))->assertOk();
        $page->assertDontSee('طرود')->assertDontSee('شحن لفين');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'staging-api.tryoto.com/rest/v2/checkOTODeliveryFee') && $r['originCity'] === 'Riyadh' && $r['destinationCity'] === 'Jeddah' && $r->header('Authorization')[0] === 'Bearer oto-tok');

        // الطلب بالسعر نفسه من الخادم، والبوليصة لدى OTO باسم الشركة الفعلية، والتكلفة على محفظة المتجر
        $this->order($c, ['courier_id' => 'oto:7200'])->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertSame(['سمسا إكسبريس', 'oto:7200'], [$order->carrier_name, $order->courier_id]);
        $this->assertEquals(30, $order->delivery_fee);
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(['SMSA-778', 'سمسا إكسبريس', 'https://oto.example/awb.pdf'], [$order->awb, $order->carrier_service, $order->label_path]);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/createOrder') && $r['deliveryOptionId'] === 7200 && $r['payment_method'] === 'cod' && $r['customer']['city'] === 'Jeddah' && $r['orderId'] === $order->public_id);
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/order/ship/process'));
        $this->assertEquals(-27, StoreWalletEntry::where('online_order_id', $order->id)->where('kind', 'shipping')->value('amount'));

        // الإلغاء قبل الاستلام لدى OTO ويرد التكلفة
        $this->post(route('online-orders.action', [$order, 'cancel-shipment']))->assertSessionHasNoErrors();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/cancelShipment') && $r['shipmentId'] === 91);
        $this->assertEquals(0, (float) StoreWalletEntry::where('online_order_id', $order->id)->sum('amount'));
    }

    public function test_torod_wins_when_it_is_cheaper_and_fixed_price_picks_the_provider_at_ship_time(): void
    {
        $this->providers();
        $this->fakeProviders();
        // أرامكس لدى طرود فقط (25)، وبسعر ثابت يحدده المتجر
        $c = $this->store->shippingCarriers()->create(['establishment_id' => $this->store->establishment_id, 'code' => 'aramex', 'base_fee' => 22, 'base_weight' => 5, 'per_kg' => 0, 'item_weight' => 0.5,
            'is_active' => true, 'settings' => ['via' => 'platform', 'pricing' => 'fixed']]);
        $this->assertFalse(Carriers::live($c));
        auth()->logout();
        $q = $this->postJson(route('store.quote', $this->store->slug), ['fulfilment' => 'delivery', 'carrier_id' => $c->id, 'city' => 'جدة', 'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertOk();
        $this->assertEquals(22, $q->json('delivery'));
        $this->order($c)->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertNull($order->courier_id);

        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(['TR-1', 'أرامكس', 'torod:32'], [$order->awb, $order->carrier_service, $order->courier_id]);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/order/ship/process') && $r['courier_partner_id'] === '32');
    }

    public function test_coverage_cities_hide_the_company_outside_them(): void
    {
        $c = $this->store->shippingCarriers()->create(['establishment_id' => $this->store->establishment_id, 'code' => 'jt', 'base_fee' => 15, 'item_weight' => 0.5, 'is_active' => true,
            'settings' => ['via' => 'own', 'cities' => ['الرياض']]]);
        auth()->logout();
        $this->order($c)->assertUnprocessable()->assertJsonValidationErrors('carrier_id');
        $this->order($c, ['city' => 'Riyadh'])->assertCreated();
        $this->postJson(route('store.quote', $this->store->slug), ['fulfilment' => 'delivery', 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])
            ->assertOk()->assertJsonPath('carriers.0.cities', ['الرياض', 'Riyadh']);
    }

    public function test_legacy_own_torod_never_shows_its_name_to_the_customer(): void
    {
        $this->providers(true, false);
        PlatformSetting::put('torod', ['own' => true] + PlatformSetting::get('torod'));
        $this->store->shippingCarriers()->create(['establishment_id' => $this->store->establishment_id, 'code' => 'torod', 'base_fee' => 20, 'item_weight' => 0.5, 'is_active' => true,
            'credentials' => ['client_id' => 'a', 'client_secret' => 'b']]);
        auth()->logout();
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertDontSee('طرود')->assertSee('شركة شحن');
        $this->postJson(route('store.quote', $this->store->slug), ['fulfilment' => 'delivery', 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])
            ->assertOk()->assertJsonPath('carriers.0.name', 'شركة شحن');
    }

    public function test_platform_admin_connects_oto_as_a_second_provider(): void
    {
        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.shipping.edit'))->assertOk()->assertSee('حساب OTO للمنصة')->assertSee('data-oto-account', false);
        $this->put(route('admin.shipping.oto'), ['refresh_token' => ''])->assertSessionHasErrors('refresh_token');
        $this->put(route('admin.shipping.oto'), ['refresh_token' => 'oto-refresh', 'test_mode' => 1, 'active' => 1])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('oto-refresh', (string) DB::table('platform_settings')->where('key', 'oto')->value('value'));
        $this->assertTrue(PlatformOto::enabled());
        $this->assertSame(['oto' => PlatformOto::class], Carriers::providers());

        $this->fakeProviders();
        $this->post(route('admin.shipping.oto-check'))->assertSessionHas('status', fn ($s) => str_contains($s, '312'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'staging-api.tryoto.com/rest/v2/refreshToken') && $r['refresh_token'] === 'oto-refresh');
        // الحقل الفارغ يُبقي المفتاح، والإيقاف يخرجه من المقارنة
        $this->put(route('admin.shipping.oto'), ['test_mode' => 1])->assertSessionHasNoErrors();
        $this->assertFalse(PlatformOto::enabled());
        $this->assertSame([], Carriers::providers());
        $this->get(route('admin.shipping.edit'))->assertSee('الشحن عبر المنصة');
    }

    public function test_city_names_match_in_both_languages(): void
    {
        $this->assertSame('مكة المكرمة', SaudiCities::canonical('Mecca'));
        $this->assertSame('الأحساء', SaudiCities::canonical('al ahsa'));
        $this->assertSame('جدة', SaudiCities::canonical(' جده '));
        $this->assertNull(SaudiCities::canonical('Paris'));
        $this->assertTrue(Carriers::matches('jt', 'J&T Express') && Carriers::matches('smsa', 'سمسا') && ! Carriers::matches('smsa', 'Aramex'));
    }
}
