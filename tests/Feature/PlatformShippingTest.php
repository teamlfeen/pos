<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PlatformAdmin;
use App\Models\PlatformCarrier;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\ShippingCarrier;
use App\Models\StoreWalletEntry;
use App\Models\User;
use App\Services\StorePayments;
use App\Shipping\PlatformTorod;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** شحن لفين عبر حساب طرود للمنصة (TAS-2858) */
class PlatformShippingTest extends TestCase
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
            'slug' => 'sabeel-ship', 'name' => 'متجر الشحن', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 50, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
        $this->actingAs($this->owner)->put(route('online-stores.addons.update', [$this->store, 'store_shipping']), ['on' => 1])->assertRedirect();
    }

    private function platformKeys(): void
    {
        PlatformSetting::put('torod', ['client_id' => Crypt::encryptString('plat-id'), 'client_secret' => Crypt::encryptString('plat-sec'), 'test_mode' => true, 'active' => true]);
    }

    private function enable(float $margin = 5): ShippingCarrier
    {
        $this->platformKeys();
        $this->offer('barq', 'naqel');

        return $this->store->shippingCarriers()->create(['establishment_id' => $this->store->establishment_id, 'code' => PlatformTorod::CODE, 'base_fee' => 0, 'base_weight' => 1, 'per_kg' => 0,
            'item_weight' => 0.5, 'test_mode' => false, 'is_active' => true, 'settings' => ['margin' => $margin, 'type' => 'normal']]);
    }

    /** الشركات التي فعّلتها المنصة للتجار في لوحة الشحن */
    private function offer(string ...$codes): void
    {
        foreach ($codes as $code) {
            PlatformCarrier::updateOrCreate(['code' => $code], ['cost' => 20, 'price' => 25, 'base_weight' => 1, 'is_active' => true]);
        }
    }

    private function fakeTorod(array $over = []): void
    {
        $ok = fn (array $data = [], string $msg = 'ok') => Http::response(['status' => true, 'code' => 200, 'message' => $msg, 'data' => $data]);
        $partners = [
            ['id' => 22, 'title' => 'Barq', 'title_arabic' => 'برق', 'carrier_logo' => 'https://demo.stage.torod.co/webshome/CarrierLogo/Barq.png', 'approximate_delivery_time_arabic' => '24 ساعة', 'rate' => 21, 'cod_fee' => 0, 'is_own' => 0],
            ['id' => 18, 'title' => 'Naqel Express', 'title_arabic' => 'ناقل إكسبرس', 'carrier_logo' => 'javascript:alert(1)', 'approximate_delivery_time_arabic' => 'يومان', 'rate' => 19, 'cod_fee' => 3, 'is_own' => 0],
        ];
        Http::fake($over + [
            '*/token' => $ok(['bearer_token' => 'tok-p', 'expires_in' => '24 Hours']),
            '*/api/get-all/regions*' => $ok([['region_id' => 2, 'region_name' => 'Makkah']]),
            '*/api/get-all/cities*' => $ok([['id' => 14, 'cities_id' => 14, 'city_name' => 'Jeddah', 'city_name_ar' => 'جدة']]),
            '*/create/address' => $ok(['id' => 9, 'warehouse' => 'WH-PLAT']),
            '*/courier/partners/list' => $ok($partners),
            '*/order/create' => $ok(['order_id' => '880011']),
            '*/api/courier/partners' => $ok($partners),
            '*/order/ship/process' => $ok(['tracking_id' => 'TR-5501', 'aws_label' => 'https://demo.stage.torod.co/en/downloadLabel/1']),
            '*/downloadLabel/*' => Http::response('%PDF-1.4 label', 200),
            '*/get-all/courier/partners' => $ok([['id' => 18, 'title' => 'Najiz', 'title_arabic' => 'ناجز إكسبرس', 'carrier_logo' => 'https://demo.stage.torod.co/webshome/CarrierLogo/Najiz.png', 'approximate_delivery_time' => '2 Days', 'pickup_status' => 'Yes']]),
            '*/shipments/cancel' => Http::response(['status' => true, 'code' => 200, 'message' => 'Shipment cancelled successfully.']),
        ]);
    }

    private function quote(ShippingCarrier $c, ?string $city, ?string $courier = null): TestResponse
    {
        return $this->postJson(route('store.quote', $this->store->slug), ['fulfilment' => 'delivery', 'carrier_id' => $c->id, 'courier_id' => $courier, 'city' => $city,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertOk();
    }

    public function test_platform_admin_saves_encrypted_torod_keys_and_checks_connection(): void
    {
        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        // لكل مزود صفحته في القائمة الجانبية بإعداد حسابه (TAS-3962)، وصفحة الإعداد العامة ترتبط بها
        $this->actingAs($admin, 'platform')->get(route('admin.shipping.edit'))->assertOk()->assertSee('data-provider-link="torod"', false)->assertSee(route('admin.shipping.provider.torod'))->assertDontSee('data-torod-account', false);
        $this->get(route('admin.shipping.provider.torod'))->assertOk()->assertSee('حساب المنصة لدى طرود')->assertSee('data-torod-account', false)->assertSee('بلا مفاتيح');
        $this->put(route('admin.shipping.update'), ['client_id' => '', 'client_secret' => ''])->assertSessionHasErrors(['client_id', 'client_secret']);
        $this->put(route('admin.shipping.update'), ['client_id' => 'plat-id', 'client_secret' => 'plat-sec', 'test_mode' => 1, 'active' => 1])->assertSessionHasNoErrors();
        $raw = (string) DB::table('platform_settings')->where('key', 'torod')->value('value');
        $this->assertStringNotContainsString('plat-sec', $raw);
        $this->assertTrue(PlatformTorod::enabled());

        $this->fakeTorod();
        $this->post(route('admin.shipping.check'))->assertSessionHas('status', fn ($s) => str_contains($s, '1 شركة شحن'));
        $this->assertSame('ناجز إكسبرس', PlatformTorod::settings()['partners'][0]['name_ar']);
        // طريقة الاستلام من pickup_status: ناجز يأتي إلى الفرع
        $this->assertTrue(PlatformTorod::settings()['partners'][0]['pickup']);
        PlatformSetting::put('torod', ['partners' => [['name' => 'SMSA', 'name_ar' => 'سمسا', 'pickup' => true], ['name' => 'RedBox', 'name_ar' => 'ريد بوكس', 'pickup' => false], ['name' => 'Aramex', 'name_ar' => 'أرامكس']]] + PlatformTorod::settings());
        $this->assertSame(['smsa' => true, 'redbox' => false], \App\Shipping\BaseRates::pickups());
        $this->get(route('admin.shipping.edit'))->assertSee('data-carrier-pickup="branch"', false)->assertSee('يستلم من الفرع')->assertSee('data-carrier-pickup="dropoff"', false);
        $this->fakeTorod();
        $this->post(route('admin.shipping.check'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'demo.stage.torod.co/en/api/token') && $r['client_id'] === 'plat-id' && $r['client_secret'] === 'plat-sec');
        $this->get(route('admin.shipping.edit'))->assertSee('متاح للمتاجر')->assertSee('ناجز إكسبرس');
        $this->get(route('admin.shipping.provider.torod'))->assertSee('متاح للمتاجر')->assertSee(route('shipping.torod-platform-webhook'))->assertSee('data-own-torod', false);

        // حفظ دون مفاتيح يُبقيها، والإيقاف يخفيه عن المتاجر
        $this->put(route('admin.shipping.update'), ['test_mode' => 1])->assertSessionHasNoErrors();
        $this->assertFalse(PlatformTorod::enabled());
        $this->assertNotEmpty(PlatformTorod::settings()['client_secret']);
    }

    /** الأسعار الأساسية (طلب حسن 21/12): سعر كل شركة في حساب المنصة لشحنة مرجعية، بشعارها، وعليه تضع المنصة سعرها */
    public function test_carriers_missing_from_the_chosen_route_take_their_rate_from_a_main_route_they_serve(): void
    {
        // طلب حسن 22/12 (TAS-3791): على الرياض ← جدة لا ترجع طرود إلا قليلًا من الشركات، فالبقية من أول مسار رئيسي تخدمه
        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        config(['platform.support_phone' => '0500000001']);
        $this->platformKeys();
        $ok = fn (array $data = []) => Http::response(['status' => true, 'code' => 200, 'message' => 'ok', 'data' => $data]);
        $row = fn ($id, $title, $rate) => ['id' => $id, 'title' => $title, 'title_arabic' => $title, 'carrier_logo' => null, 'approximate_delivery_time_arabic' => 'يومان', 'rate' => $rate, 'cod_fee' => 0, 'is_own' => 0];
        $this->fakeTorod([
            '*/api/get-all/cities*' => $ok([['id' => 14, 'cities_id' => 14, 'city_name' => 'Jeddah', 'city_name_ar' => 'جدة'], ['id' => 3, 'cities_id' => 3, 'city_name' => 'Riyadh', 'city_name_ar' => 'الرياض']]),
            '*/courier/partners/list' => fn (HttpRequest $r) => $ok((int) $r['customer_city_id'] === 14
                ? [$row(1, 'SMSA', (int) $r['weight'] === 1 ? 26 : 29)]
                : [$row(1, 'SMSA', 20), $row(5, 'RedBox', (int) $r['weight'] === 1 ? 19 : 21), $row(7, 'Torod Point', 18), $row(8, 'Wepik', 21.25)]),
            '*/get-all/courier/partners' => $ok([$row(1, 'SMSA', 0), $row(5, 'RedBox', 0), $row(7, 'Torod Point', 0), $row(8, 'Wepik', 0)]),
        ]);
        $this->actingAs($admin, 'platform')->post(route('admin.shipping.check'))->assertSessionHas('status');
        $this->post(route('admin.shipping.rates'), ['from' => 'الرياض', 'to' => 'جدة'])->assertSessionHas('status');

        $rows = \App\Shipping\BaseRates::get()['rows'];
        $this->assertEquals(['cost' => 26, 'route' => null], array_intersect_key($rows['smsa'], array_flip(['cost', 'route']))); // سعر المسار المختار لا يتغير
        $this->assertEquals(['cost' => 19, 'per_kg' => 2, 'route' => ['الرياض', 'الرياض']], array_intersect_key($rows['redbox'], array_flip(['cost', 'per_kg', 'route'])));
        $this->assertEquals(21.25, $rows['wepik']['cost']); // شركة كانت خارج قائمتنا صارت فيها بشعارها
        $this->assertSame([], \App\Shipping\BaseRates::unknownPartners()); // نقاط طرود منصة وسيطة: لا تُعرض ولا تُطلب إضافتها

        $page = $this->get(route('admin.shipping.edit'))->assertOk();
        $this->assertMatchesRegularExpression('/data-catalog-row="redbox".*?data-base-rate>\s*<bdi>19\.00<\/bdi>.*?data-base-route>من الرياض إلى الرياض/su', $page->getContent());
        $this->assertMatchesRegularExpression('/data-catalog-row="wepik".*?images\/carriers\/wepik\.png/su', $page->getContent());
        $this->assertDoesNotMatchRegularExpression('/data-catalog-row="smsa"(?:(?!<\/article>).)*data-base-route/su', $page->getContent());
    }

    public function test_platform_admin_fetches_base_rates_and_prices_each_carrier_in_one_list(): void
    {
        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->post(route('admin.shipping.rates'), ['from' => 'الرياض', 'to' => 'جدة'])->assertSessionHas('error'); // بلا حساب مزود
        config(['platform.support_phone' => '0500000001']);
        $this->platformKeys();
        $ok = fn (array $data = []) => Http::response(['status' => true, 'code' => 200, 'message' => 'ok', 'data' => $data]);
        $row = fn ($id, $title, $ar, $rate) => ['id' => $id, 'title' => $title, 'title_arabic' => $ar, 'carrier_logo' => 'https://demo.stage.torod.co/webshome/CarrierLogo/'.$title.'.png', 'approximate_delivery_time_arabic' => 'يومان', 'rate' => $rate, 'cod_fee' => 0, 'is_own' => 0];
        $this->fakeTorod([
            '*/courier/partners/list' => fn (HttpRequest $r) => $ok([$row(1, 'SMSA', 'سمسا', (int) $r['weight'] === 1 ? 18 : 21), $row(18, 'Najiz', 'ناجز إكسبرس', 15)]),
            '*/get-all/courier/partners' => $ok([$row(1, 'SMSA', 'سمسا', 0), $row(18, 'Najiz', 'ناجز إكسبرس', 0)]),
        ]);
        $this->post(route('admin.shipping.check'))->assertSessionHas('status');

        $this->post(route('admin.shipping.rates'), ['from' => 'الرياض', 'to' => 'جدة'])->assertSessionHas('status', fn ($s) => str_contains($s, '1 شركة'));
        $rates = \App\Shipping\BaseRates::get();
        $this->assertSame(['الرياض', 'جدة'], [$rates['from'], $rates['to']]);
        $this->assertEquals(['cost' => 18, 'per_kg' => 3, 'provider' => 'torod'], array_intersect_key($rates['rows']['smsa'], array_flip(['cost', 'per_kg', 'provider'])));
        $this->assertArrayNotHasKey('najiz', $rates['rows']);
        // العنوان المرجعي يُسجَّل مرة واحدة باسم المنصة وجوال دعمها، والأسعار مدفوعة مسبقًا بوزن 1 ثم 2 كجم
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/create/address') && str_starts_with($r['warehouse'], 'lfref') && $r['phone_number'] === '966500000001');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/courier/partners/list') && $r['warehouse'] === 'WH-PLAT' && $r['payment'] === 'Prepaid' && (int) $r['weight'] === 2);
        $this->post(route('admin.shipping.rates'), ['from' => 'الرياض', 'to' => 'جدة'])->assertSessionHas('status');
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($p) => str_ends_with($p[0]->url(), '/create/address'))->count());

        // قائمة واحدة: الشعار والسعر الأساسي في صف الشركة، ولا بطاقات مكررة، والشركة غير المعروفة في ملاحظة
        $page = $this->get(route('admin.shipping.edit'))->assertOk()->assertDontSee('data-platform-partners', false)->assertSee('من الرياض إلى جدة');
        $page->assertSee('images/carriers/smsa.png', false)->assertSee('data-unknown-partners', false)->assertSee('ناجز إكسبرس');
        $this->assertMatchesRegularExpression('/data-catalog-row="smsa".*?data-base-rate>\s*<bdi>18\.00<\/bdi>.*?3\.00/su', $page->getContent());

        // سعرنا 20 على أساس 18: ربح المنصة 2، وسعر أقل من الأساسي يظهر بالأحمر
        $this->put(route('admin.shipping.catalog', 'smsa'), ['cost' => 20, 'price' => 28, 'base_weight' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertMatchesRegularExpression('/data-catalog-row="smsa".*?data-platform-margin><bdi[^>]*>2\.00/su', $this->get(route('admin.shipping.edit'))->getContent());
        $this->put(route('admin.shipping.catalog', 'smsa'), ['cost' => 16, 'price' => 28, 'base_weight' => 1, 'is_active' => 1]);
        $this->assertMatchesRegularExpression('/data-catalog-row="smsa".*?data-platform-margin><bdi class="text-rose-600[^>]*>-2\.00/su', $this->get(route('admin.shipping.edit'))->getContent());

        // مجمّعة حسب نوع الخدمة بترتيب الأنواع (طلب حسن #31): سمسا تحت «اعتيادي»، وريد بوكس تحت «اقتصادي»، والنوع لا يتكرر تحت اسم الشركة
        $html = $this->get(route('admin.shipping.edit'))->assertSee('شحن اقتصادي')->assertSee('data-tab="economy"', false)->assertDontSee('data-carrier-service', false)->getContent();
        $this->assertMatchesRegularExpression('/data-service-group="standard".*?data-catalog-row="smsa".*?data-service-group="economy".*?data-catalog-row="redbox"/su', $html);
        // لا تبويب فارغ: كل لوحة نوع فيها بطاقة شركة واحدة على الأقل (TAS-3867)
        $this->assertDoesNotMatchRegularExpression('/data-service-group="\w+"(?:(?!data-catalog-row)(?!<\/section>).)*<\/section>/su', $html);
    }

    public function test_provider_eta_reads_in_the_interface_language(): void
    {
        app()->setLocale('ar');
        $this->assertSame('3 أيام', \App\Shipping\BaseRates::eta('3 Days'));
        $this->assertSame('يومان', \App\Shipping\BaseRates::eta('2 days'));
        $this->assertSame('1–3 أيام', \App\Shipping\BaseRates::eta('1-3 Days'));
        $this->assertSame('خلال 24 ساعة', \App\Shipping\BaseRates::eta('خلال 24 ساعة'));
        $this->assertNull(\App\Shipping\BaseRates::eta(null));
        app()->setLocale('en');
        $this->assertSame('3 days', \App\Shipping\BaseRates::eta('3 Days'));
    }

    public function test_store_enables_sabeel_shipping_with_one_click_and_no_keys(): void
    {
        // قبل مفاتيح المنصة: لا عرض. و«شحن لفين» لا يُضاف جديدًا (TAS-3388): المتجر يضيف الشركة الفعلية عبر حساب المنصة
        $this->post(route('online-stores.carriers.store', $this->store), ['code' => PlatformTorod::CODE, 'is_active' => 1])->assertSessionHasErrors('code');
        $this->assertFalse($this->store->shippingCarriers()->exists());

        $this->platformKeys();
        PlatformSetting::put('torod', PlatformTorod::settings() + ['partners' => [['id' => '18', 'name' => 'Najiz', 'name_ar' => 'ناجز إكسبرس', 'logo' => null, 'eta' => null, 'eta_ar' => null, 'pickup' => true]]]);
        $this->post(route('online-stores.carriers.store', $this->store), ['code' => PlatformTorod::CODE, 'is_active' => 1, 'item_weight' => 0.5])->assertSessionHasErrors('code');
        // الربط السابق يبقى يعمل ويُعدَّل
        $c = $this->store->shippingCarriers()->create(['establishment_id' => $this->store->establishment_id, 'code' => PlatformTorod::CODE, 'is_active' => true, 'item_weight' => 0.5, 'base_fee' => 0]);
        $this->assertSame([PlatformTorod::CODE, null, false], [$c->code, $c->credentials, (bool) $c->test_mode]);
        // في «الشحن والتوصيل» تحت «ربط سابق» (TAS-3760)
        $this->get(route('shipping.index'))->assertOk()->assertSee('data-legacy="'.PlatformTorod::CODE.'"', false)->assertSee('كل شركات الشحن المتاحة');
        // القائمة = ما فعّلته المنصة للتجار فقط، لا كل شركات حساب المنصة لدى طرود (طلب حسن 21/12)
        $this->offer('barq');
        PlatformCarrier::updateOrCreate(['code' => 'smsa'], ['cost' => 20, 'price' => 25, 'base_weight' => 1, 'is_active' => false]);

        // الهامش من التعديل، وعناوين الاستلام المسجّلة تبقى
        $c->forceFill(['settings' => ['warehouses' => ['test' => [1 => 'WH-1']]]])->save();
        $this->put(route('online-stores.carriers.update', [$this->store, $c]), ['is_active' => 1, 'free_over' => 300, 'settings' => ['margin' => -2.5, 'type' => 'cold']])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame([-2.5, 'cold', 'WH-1'], [(float) $c->settings['margin'], $c->settings['type'], $c->settings['warehouses']['test'][1]]);
        $this->assertEquals(300, $c->free_over);
    }

    public function test_customer_sees_actual_carriers_with_prices_and_margin(): void
    {
        $c = $this->enable(5);
        $this->fakeTorod();

        // بلا عنوان: لا أسعار بعد، والشركة مطلوبة
        $q = $this->quote($c, null)->json();
        $this->assertSame([], $q['couriers'][$c->id]['options']);
        $this->assertTrue($q['courier_required']);

        // بالمدينة: كل شركة بسعرها (السعر + رسوم الاستلام + هامش المتجر)، من الأرخص، والشعار بـ https فقط
        $q = $this->quote($c, 'جدة')->json();
        $opts = $q['couriers'][$c->id]['options'];
        $this->assertSame(['برق', 'ناقل إكسبرس'], array_column($opts, 'name'));
        $this->assertEquals([26, 27], array_column($opts, 'fee'));
        $this->assertEquals([21, 22], array_column($opts, 'cost'));
        $this->assertStringEndsWith('/images/carriers/naqel.png', $opts[1]['logo']); // بلا شعار من المزود: الشعار المحلي (TAS-3774)
        $this->assertStringEndsWith('/images/carriers/barq.png', $opts[0]['logo']); // الشعار الرسمي من موقعنا يتقدم على رابط المزود (TAS-3791)
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/courier/partners/list') && (int) $r['customer_city_id'] === 14 && $r['payment'] === 'COD'
            && $r['warehouse'] === 'WH-PLAT' && (int) $r['weight'] === 1 && (int) $r['order_total'] === 100 && $r->header('Authorization')[0] === 'Bearer tok-p');

        // اختيار الشركة يحسب رسوم التوصيل في السلة، والأسعار مخزّنة مؤقتًا
        $q = $this->quote($c, 'جدة', '18')->json();
        $this->assertFalse($q['courier_required']);
        $this->assertEquals(27, $q['delivery']);
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($p) => str_ends_with($p[0]->url(), '/courier/partners/list'))->count());

        // الدفع الإلكتروني = Prepaid، ومدينة غير معروفة = رسالة للعميل
        $this->postJson(route('store.quote', $this->store->slug), ['fulfilment' => 'delivery', 'carrier_id' => $c->id, 'city' => 'جدة', 'payment' => 'card', 'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/courier/partners/list') && $r['payment'] === 'Prepaid');
        $this->assertStringContainsString('لا يصل الشحن', $this->quote($c, 'مدينة الخيال')->json('couriers.'.$c->id.'.error'));

        // المجاني فوق حد المتجر
        $c->update(['free_over' => 50]);
        $this->assertEquals(0, $this->quote($c, 'جدة', '18')->json('delivery'));

        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('data-live="'.$c->id.'"', false)->assertSee('أضف عنوان التوصيل لعرض شركات الشحن وأسعارها.');
    }

    public function test_legacy_platform_shipping_offers_only_carriers_the_platform_enabled(): void
    {
        $c = $this->enable(5);
        $this->fakeTorod();
        // أوقفت المنصة ناقل: لا تظهر للعميل، ولا يُشحن بها (طلب حسن 21/12)
        PlatformCarrier::where('code', 'naqel')->update(['is_active' => false]);
        $opts = $this->quote($c, 'جدة')->json('couriers.'.$c->id.'.options');
        $this->assertSame(['برق'], array_column($opts, 'name'));
        $this->assertTrue($this->quote($c, 'جدة', '18')->json('courier_required'));

        // لا شركة مفعّلة = لا خيار شحن للعميل، برسالة واضحة
        PlatformCarrier::query()->update(['is_active' => false]);
        Cache::flush();
        $q = $this->quote($c, 'جدة')->json('couriers.'.$c->id);
        $this->assertSame([], $q['options']);
        $this->assertStringContainsString('لا توجد شركة شحن', $q['error']);
    }

    public function test_empty_platform_wallet_is_hidden_from_customers_and_flagged_for_the_admin(): void
    {
        $c = $this->enable(5);
        $ok = Http::response(['status' => true, 'code' => 200, 'data' => [['id' => 22, 'title_arabic' => 'برق', 'rate' => 21, 'cod_fee' => 0, 'is_own' => 0]]]);
        $this->fakeTorod(['*/courier/partners/list' => Http::sequence()->push(['status' => false, 'code' => 400, 'message' => 'Please recharge your wallet'], 400)->pushResponse($ok)]);

        // العميل يرى رسالة عامة لا رسالة طرود الإنجليزية
        $err = $this->quote($c, 'جدة')->json('couriers.'.$c->id.'.error');
        $this->assertSame(__('تعذّر جلب أسعار الشحن الآن — حاول بعد قليل.'), $err);
        $this->assertNotEmpty(PlatformTorod::settings()['wallet_empty_at']);
        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.shipping.edit'))->assertOk()->assertSee('data-torod-wallet', false)->assertSee('الرصيد نفد');

        // بعد شحن المحفظة: أول سعر ناجح يزيل التنبيه
        $this->assertCount(1, $this->quote($c, 'جدة')->json('couriers.'.$c->id.'.options'));
        $this->assertNull(PlatformTorod::settings()['wallet_empty_at']);
        $this->get(route('admin.shipping.edit'))->assertDontSee('data-torod-wallet', false);
    }

    public function test_order_ships_with_customer_chosen_carrier_and_cost_hits_store_wallet(): void
    {
        $c = $this->enable(5);
        $this->fakeTorod();
        $body = ['name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'delivery', 'consent' => 1, 'carrier_id' => $c->id,
            'city' => 'جدة', 'address' => 'حي الروضة', 'items' => [['product_id' => $this->product->id, 'quantity' => 2]]];
        // بلا شركة أو بشركة غير متاحة: يُرفض
        $this->postJson(route('store.order', $this->store->slug), $body)->assertUnprocessable()->assertJsonValidationErrors('courier_id');
        $this->postJson(route('store.order', $this->store->slug), $body + ['courier_id' => '999'])->assertUnprocessable()->assertJsonValidationErrors('courier_id');

        $this->postJson(route('store.order', $this->store->slug), $body + ['courier_id' => '18'])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->assertSame(['ناقل إكسبرس', '18'], [$order->carrier_name, $order->courier_id]);
        $this->assertEquals(27, $order->delivery_fee);
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('ناقل إكسبرس');

        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(['TR-5501', 'ناقل إكسبرس'], [$order->awb, $order->carrier_service]);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/order/ship/process') && $r['courier_partner_id'] === '18' && $r->header('Authorization')[0] === 'Bearer tok-p');
        // حساب المنصة لا يرسل بريد التاجر (طلب حسن #32: فعّلت RedBox فأنشأت حسابًا ببريد صاحبة المتجر)
        $mail = \App\Shipping\PlatformTorod::contactEmail();
        $this->assertStringNotContainsString((string) $this->owner->email, json_encode(collect(Http::recorded())->map(fn ($p) => $p[0]->data())->all()));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/create/address') && $r['email'] === $mail);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/order/create') && $r['email'] === $mail);

        // التكلفة على المتجر: حركة شحن متاحة فورًا تُخصم من رصيده
        $e = StoreWalletEntry::where('online_order_id', $order->id)->where('kind', 'shipping')->firstOrFail();
        $this->assertEquals(-22, $e->amount);
        $this->assertEquals(-22, StorePayments::balances($this->owner->establishment_id)['available']);

        // سجل الشحنات في لوحة التحكم (طلب حسن 21/12): الشحنة بمتجرها وشركتها وما خُصم من محفظته وتكلفتها لدى المزود
        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.shipments.index'))->assertOk()->assertSee('data-shipment="'.$order->public_id.'"', false)
            ->assertSee($order->number)->assertSee('متجر الشحن')->assertSee('TR-5501')->assertSee('22.00')->assertSee('عبر حساب المنصة')->assertSee('بانتظار الاستلام');
        $this->get(route('admin.shipments.index', ['stage' => 'delivered']))->assertOk()->assertDontSee('data-shipment="'.$order->public_id.'"', false);
        $this->get(route('admin.shipments.index', ['q' => 'TR-5501', 'via' => 'platform']))->assertSee('data-shipment="'.$order->public_id.'"', false);
        $this->get(route('admin.shipments.index', ['via' => 'own']))->assertDontSee('data-shipment="'.$order->public_id.'"', false);
        // الشركة الفعلية لا «كل شركات الشحن المتاحة» (TAS-3962): من اسم الخيار الذي أرجعه طرود، والمزود وتكلفته لديه
        $this->assertSame(['naqel', 'torod'], [$order->shipping_company, $order->shipping_provider]);
        $this->assertEquals($order->shipping_cost, $order->provider_cost);
        $log = $this->get(route('admin.shipments.index'))->assertSee(__(\App\Shipping\Carriers::name('naqel')))->assertSee('عبر طرود بحساب المنصة');
        $this->assertStringNotContainsString('كل شركات الشحن المتاحة', $log->getContent());
        $this->get(route('admin.shipments.index', ['carrier' => 'naqel']))->assertSee('data-shipment="'.$order->public_id.'"', false);
        $this->get(route('admin.shipments.index', ['carrier' => 'barq']))->assertDontSee('data-shipment="'.$order->public_id.'"', false);
        $this->get(route('admin.shipments.index', ['via' => 'torod']))->assertSee('data-shipment="'.$order->public_id.'"', false);
        $this->get(route('admin.shipments.index', ['via' => 'oto']))->assertDontSee('data-shipment="'.$order->public_id.'"', false);
        // صفحة طرود: الشحنة في آخر شحناته، وشحنات الشهر وتكلفتها وما خُصم من المتجر، وناقل في شركاته بشحنة هذا الشهر
        $page = $this->get(route('admin.shipping.provider.torod'))->assertOk()->assertSee('data-shipment="'.$order->public_id.'"', false)->assertSee('data-provider-company="naqel"', false);
        $this->assertMatchesRegularExpression('/data-provider-company="naqel".*?shipments\?via=torod&amp;carrier=naqel">1</su', $page->getContent());
        $this->get(route('admin.shipping.provider.oto'))->assertOk()->assertDontSee('data-shipment="'.$order->public_id.'"', false)->assertSee('حساب المنصة لدى OTO');
        $this->actingAs($this->owner);

        // إلغاء الشحنة قبل الاستلام يرد التكلفة مرة واحدة، والشحن من جديد بالشركة نفسها يخصمها مرة أخرى
        $this->post(route('online-orders.action', [$order, 'cancel-shipment']))->assertSessionHasNoErrors();
        $this->assertEquals(0, StorePayments::balances($this->owner->establishment_id)['available']);
        $this->assertSame('18', $order->fresh()->courier_id);
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $this->assertEquals(-22, StorePayments::balances($this->owner->establishment_id)['available']);
        $this->post(route('online-orders.action', [$order, 'cancel']), ['reason' => 'طلب العميل'])->assertSessionHasNoErrors();
        $this->assertEquals(0, StorePayments::balances($this->owner->establishment_id)['available']);
        $this->assertSame(2, StoreWalletEntry::where('online_order_id', $order->id)->where('kind', 'ship_void')->count());

        // صفحة الإعداد لا تكرر السجل: رابط إليه فقط
        $this->actingAs($admin, 'platform')->get(route('admin.shipping.edit'))->assertOk()->assertDontSee('data-platform-shipments', false)->assertSee(route('admin.shipments.index'))->assertSee('متجر الشحن');
    }

    public function test_platform_webhook_updates_orders_of_stores_using_sabeel_shipping(): void
    {
        $c = $this->enable();
        $order = OnlineOrder::create(['establishment_id' => $this->store->establishment_id, 'online_store_id' => $this->store->id, 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id,
            'party_id' => Party::where('establishment_id', $this->store->establishment_id)->value('id'), 'number' => 'WEB-T1', 'customer_name' => 'سارة', 'customer_phone' => '0551112233',
            'fulfilment' => 'delivery', 'shipping_carrier_id' => $c->id, 'awb' => 'TR-77', 'status' => 'out_for_delivery', 'shipment_status' => 'created', 'subtotal' => 10, 'total' => 10]);
        $hook = route('shipping.torod-platform-webhook');
        config(['brand.hosts.pos' => 'pos.lfeen.com', 'brand.hosts.admin' => 'adminpos.lfeen.com']);
        $this->assertSame('https://pos.lfeen.com/api/shipping/torod-platform', \App\Http\Controllers\Admin\ShippingSettingsController::webhookUrl());
        config(['brand.hosts.pos' => null, 'brand.hosts.admin' => null]);
        $this->get($hook)->assertOk(); // تحقق طرود عند حفظ الرابط (BUG: «تأكد من أن الرد يأتيك بكود 200»)
        $this->postJson($hook)->assertOk()->assertJson(['matched' => false]);
        $this->postJson($hook, ['tracking_id' => 'TR-77', 'status' => 'DELIVERED'], ['Authorization' => 'wrong'])->assertOk()->assertJson(['matched' => false]);
        $this->postJson($hook, ['tracking_id' => 'TR-77'], ['Authorization' => 'plat-sec'])->assertOk()->assertJson(['matched' => false]);
        $this->assertSame('created', $order->fresh()->shipment_status);
        $this->postJson($hook, ['tracking_id' => 'TR-77', 'status' => 'Shipped', 'client_secret_key' => 'wrong'])->assertOk()->assertJson(['matched' => false]);
        // شكل إشعار طرود الحقيقي: المفتاح في الجسم بلا ترويسة
        $this->postJson($hook, ['order_id' => null, 'tracking_id' => 'TR-77', 'status' => 'Shipped', 'shipment_status' => 'Shipped', 'courier_name' => 'SMSA', 'client_secret_key' => 'plat-sec',
            'torod_shipment_tracking_url' => 'https://x', 'aws_label' => 'https://x'])->assertOk()->assertJson(['matched' => true]);
        $this->postJson($hook, ['tracking_id' => 'TR-77', 'status' => 'DELIVERED', 'torod_description_ar' => 'تم التسليم'], ['Authorization' => 'plat-sec'])->assertOk()->assertJson(['matched' => true]);
        $this->assertSame('delivered', $order->fresh()->shipment_status);

        // «توقيع الإشعارات» في طرود: X-Torod-Signature = HMAC-SHA256 للنص الخام بالمفتاح السري، بلا المفتاح في الجسم
        $raw = json_encode(['tracking_id' => 'TR-77', 'status' => 'Returned', 'shipment_status' => 'RETURNED']);
        $signed = fn (string $sig) => $this->call('POST', $hook, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_TOROD_SIGNATURE' => $sig], $raw);
        $signed(hash_hmac('sha256', $raw, 'wrong'))->assertOk()->assertJson(['matched' => false]);
        $signed(hash_hmac('sha256', $raw.' ', 'plat-sec'))->assertOk()->assertJson(['matched' => false]); // نص معدّل
        $this->assertSame('delivered', $order->fresh()->shipment_status);
        $signed(strtoupper(hash_hmac('sha256', $raw, 'plat-sec')))->assertOk()->assertJson(['matched' => true]);
    }

    public function test_platform_stops_torod_per_store_or_for_all_own_accounts(): void
    {
        $sabeel = $this->enable();
        $own = $this->store->shippingCarriers()->create(['establishment_id' => $this->store->establishment_id, 'code' => 'torod', 'base_fee' => 25, 'base_weight' => 1, 'per_kg' => 0,
            'item_weight' => 0.5, 'test_mode' => true, 'is_active' => true, 'credentials' => ['client_id' => 'cid', 'client_secret' => 'sec'], 'settings' => ['courier' => 'cheapest', 'type' => 'normal']]);
        $ids = fn () => $this->store->fresh()->carriers()->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$sabeel->id, $own->id], $ids());

        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.shipping.edit'))->assertOk()->assertSee('تكامل طرود (حساب المتجر)')->assertSee('شحن لفين (حساب المنصة)');

        // إيقاف تكامل المتجر وحده: يختفي من إتمام الطلب، ويبقى إيقافه بعد أن يحفظ المتجر إعداده
        $this->post(route('admin.shipping.toggle', $own))->assertSessionHas('status');
        $this->assertSame([$sabeel->id], $ids());
        $this->actingAs($this->owner)->put(route('online-stores.carriers.update', [$this->store, $own]), ['base_fee' => 30, 'is_active' => 1, 'test_mode' => 1, 'settings' => ['courier' => 'cheapest']])->assertSessionHasNoErrors();
        $this->assertTrue($own->fresh()->settings['platform_stopped']);
        $this->get(route('shipping.index'))->assertSee('أوقفتها المنصة');
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'delivery', 'consent' => 1, 'carrier_id' => $own->id,
            'city' => 'جدة', 'address' => 'حي الروضة', 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertJsonValidationErrors('carrier_id');
        $this->actingAs($admin, 'platform')->post(route('admin.shipping.toggle', $own));
        $this->assertCount(2, $ids());

        // إيقاف ربط طرود بحسابات المتاجر كلها: لا يظهر ولا يُضاف جديد، وشحن لفين باقٍ
        $this->put(route('admin.shipping.own'), ['own' => 0])->assertSessionHas('status');
        $this->assertSame([$sabeel->id], $ids());
        $own->delete();
        $this->actingAs($this->owner)->post(route('online-stores.carriers.store', $this->store), ['code' => 'torod', 'base_fee' => 20, 'credentials' => ['client_id' => 'a', 'client_secret' => 'b']])->assertSessionHasErrors('code');
        $this->assertFalse($this->store->shippingCarriers()->where('code', 'torod')->exists());
        $this->actingAs($admin, 'platform')->put(route('admin.shipping.own'), ['own' => 1]);
        $this->assertTrue(PlatformTorod::ownAllowed());

        // إيقاف حساب المنصة يخفي شحن لفين
        $this->put(route('admin.shipping.update'), ['test_mode' => 1])->assertSessionHasNoErrors();
        $this->assertSame([], $ids());
    }
}
