<?php

namespace Tests\Feature;

use App\Models\AddonPrice;
use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Printer;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\ShippingCarrier;
use App\Models\User;
use App\Services\Printing;
use App\Support\Addons;
use App\Support\DevicePrint;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;
use Tests\TestCase;

/** متجر إضافات المتجر الإلكتروني وشركات الشحن (TAS-2741) */
class StoreShippingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Http::preventStrayRequests();
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'ship-shop', 'name' => 'متجر الشحن', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 50, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
    }

    private function enableShipping(): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.addons.update', [$this->store, 'store_shipping']), ['on' => 1])->assertRedirect();
        $this->store->refresh();
    }

    private function carrier(string $code, array $extra = []): ShippingCarrier
    {
        return $this->store->shippingCarriers()->create($extra + ['establishment_id' => $this->store->establishment_id, 'code' => $code,
            'base_fee' => 20, 'base_weight' => 1, 'per_kg' => 5, 'item_weight' => 0.5, 'test_mode' => true, 'is_active' => true]);
    }

    private function placeOrder(ShippingCarrier $c, float $qty = 1, array $extra = [])
    {
        return $this->postJson(route('store.order', $this->store->slug), $extra + [
            'name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'delivery', 'consent' => 1, 'carrier_id' => $c->id,
            'city' => 'جدة', 'address' => 'حي الروضة، شارع الأمير سلطان',
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
        ]);
    }

    private function acceptedOrder(ShippingCarrier $c): OnlineOrder
    {
        $this->placeOrder($c)->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();

        return $order->fresh();
    }

    public function test_store_addons_page_lists_addons_and_toggles_per_store(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.addons', $this->store))->assertOk()
            ->assertSee('شركات الشحن')->assertSee('كوبونات الخصم')->assertDontSee('قريبًا');
        $this->assertSame(['store_coupons'], Addons::storeEnabled($this->store));

        $this->enableShipping();
        $this->assertTrue(Addons::storeOn($this->store, 'store_shipping'));
        $this->get(route('online-stores.shipping', $this->store))->assertRedirect(route('shipping.index', ['store' => $this->store->public_id]));

        // المدفوعة تحتاج اشتراكًا
        AddonPrice::create(['addon_key' => 'store_coupons', 'model' => 'recurring', 'price_monthly' => 30, 'price_yearly' => 0]);
        Once::flush();
        $this->put(route('online-stores.addons.update', [$this->store, 'store_coupons']), ['on' => 0]);
        $this->put(route('online-stores.addons.update', [$this->store, 'store_coupons']), ['on' => 1])->assertSessionHas('error');
        $this->assertFalse(Addons::storeOn($this->store->fresh(), 'store_coupons'));
    }

    public function test_carrier_credentials_are_encrypted_and_kept_when_blank(): void
    {
        $this->enableShipping();
        $this->post(route('online-stores.carriers.store', $this->store), ['code' => 'smsa', 'base_fee' => 25, 'per_kg' => 4, 'is_active' => 1, 'test_mode' => 1, 'credentials' => ['api_key' => 'secret-key-1']])
            ->assertRedirect(route('shipping.index', ['store' => $this->store->public_id]));
        $c = ShippingCarrier::where('online_store_id', $this->store->id)->firstOrFail();
        $this->assertSame('secret-key-1', $c->credentials['api_key']);
        $this->assertStringNotContainsString('secret-key-1', (string) DB::table('shipping_carriers')->value('credentials'));
        $this->get(route('shipping.index'))->assertOk()->assertDontSee('secret-key-1');

        $this->put(route('online-stores.carriers.update', [$this->store, $c]), ['base_fee' => 30, 'is_active' => 1, 'credentials' => ['api_key' => '']])->assertSessionHasNoErrors();
        $this->assertSame('secret-key-1', $c->fresh()->credentials['api_key']);
        $this->assertSame(30.0, (float) $c->fresh()->base_fee);

        // الشركة نفسها مرة ثانية مرفوضة، ومتجر منشأة أخرى غير متاح
        $this->post(route('online-stores.carriers.store', $this->store), ['code' => 'smsa', 'base_fee' => 1])->assertSessionHasErrors('code');
        $other = User::factory()->create();
        $this->actingAs($other)->get(route('online-stores.addons', $this->store))->assertForbidden();
    }

    public function test_checkout_prices_shipping_by_weight_and_saves_carrier(): void
    {
        $this->enableShipping();
        $c = $this->carrier('test');
        // 6 قطع × 0.5 = 3 كجم: الأساسي 20 يشمل 1 كجم، و2 كجم × 5
        $q = $this->postJson(route('store.quote', $this->store->slug), ['fulfilment' => 'delivery', 'carrier_id' => $c->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 6]]])->assertOk();
        $this->assertSame(30.0, (float) $q->json('carriers.0.fee'));
        $this->assertFalse($q->json('zone_required'));
        $this->assertEqualsWithDelta(30, $q->json('delivery'), 0.01);

        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('طريقة التوصيل')->assertSee('شركة شحن تجريبية');

        $this->placeOrder($c, 1, ['city' => ''])->assertStatus(422)->assertJsonValidationErrors('city');
        $this->placeOrder($c, 6)->assertCreated();
        $o = OnlineOrder::latest('id')->first();
        $this->assertSame($c->id, $o->shipping_carrier_id);
        $this->assertSame('جدة', $o->city);
        $this->assertSame(30.0, (float) $o->delivery_fee);
        $this->assertSame(3.0, $o->weight);

        // مجاني فوق الحد
        $c->update(['free_over' => 100]);
        $this->assertSame(0.0, (float) $this->postJson(route('store.quote', $this->store->slug), ['fulfilment' => 'delivery', 'carrier_id' => $c->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 3]]])->json('delivery'));
    }

    public function test_product_weight_drives_shipment_weight_and_unweighed_items_keep_the_estimate(): void
    {
        $this->enableShipping();
        $c = $this->carrier('test');
        // وزن الصنف من نافذته (TAS-3774)، والحقل فارغًا يلغيه
        $form = fn (array $extra) => $extra + ['name' => $this->product->name, 'sku' => $this->product->sku, 'type' => 'stock', 'unit' => $this->product->unit ?: 'piece', 'price' => 50, 'cost' => 0, 'is_active' => 1];
        $this->actingAs($this->owner)->put(route('products.update', $this->product), $form(['weight' => '2.5']))->assertSessionHasNoErrors();
        $this->assertSame(2.5, $this->product->fresh()->weight);
        $this->actingAs($this->owner)->put(route('products.update', $this->product), $form(['weight' => '-1']))->assertSessionHasErrors('weight');

        // 2 × 2.5 = 5 كجم: الأساسي 20 يشمل 1 كجم، و4 كجم × 5
        $q = $this->postJson(route('store.quote', $this->store->slug), ['fulfilment' => 'delivery', 'carrier_id' => $c->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertOk();
        $this->assertSame(40.0, (float) $q->json('carriers.0.fee'));

        // صنف بلا وزن في السلة نفسها يبقى على تقدير القطعة: 5 + 2 × 0.5 = 6 كجم
        $other = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->whereKeyNot($this->product->id)->firstOrFail();
        $other->update(['price' => 10, 'tax_rate_id' => null, 'vat_rate' => null, 'weight' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $other->id], ['quantity' => 100]);
        $this->placeOrder($c, 2, ['items' => [['product_id' => $this->product->id, 'quantity' => 2], ['product_id' => $other->id, 'quantity' => 2]]])->assertCreated();
        $o = OnlineOrder::latest('id')->first();
        $this->assertSame(6.0, $o->weight);
        $this->assertSame(45.0, (float) $o->delivery_fee);

        $this->actingAs($this->owner)->put(route('products.update', $this->product), $form(['weight' => '']))->assertSessionHasNoErrors();
        $this->assertNull($this->product->fresh()->weight);
    }

    public function test_product_page_does_not_promise_free_delivery_when_only_carriers_deliver(): void
    {
        $url = route('store.product', [$this->store->slug, $this->product->public_id]);
        $this->get($url)->assertOk()->assertSee('توصيل مجاني');

        // التوصيل بشركات الشحن وحدها بلا مندوب المتجر (TAS-3091): رسومه من الشركة عند إتمام الطلب، لا «توصيل مجاني»
        $this->enableShipping();
        $c = $this->carrier('test');
        $this->carrier('barq');
        $this->store->update(['own_delivery' => false]);
        auth()->logout();
        // يذكر الشركات المفعّلة بأسمائها، لا سطرًا عامًا (TAS-3771)
        $this->get($url)->assertOk()->assertDontSee('توصيل مجاني')->assertSee('توصيل عبر شركة شحن تجريبية أو برق، ورسومه تظهر عند إتمام الطلب')
            ->assertSee('التوصيل عبر شركة شحن تجريبية أو برق، ورسومه ومدته تظهر عند إتمام الطلب.')->assertDontSee('توصيل بشركة شحن');

        // الربط السابق بحساب المتجر لدى مجمِّع لا يظهر باسمه: يبقى السطر العام
        $this->store->shippingCarriers()->update(['is_active' => false]);
        $this->carrier('torod', ['settings' => []]);
        $this->get($url)->assertOk()->assertSee('توصيل بشركة شحن، ورسومه تظهر عند إتمام الطلب')->assertDontSee('توصيل عبر');
    }

    public function test_product_page_has_no_carrier_line_before_shipping_is_enabled(): void
    {
        // مستوردة من نظام سابق أو أُعدّت قبل تفعيل الشحن (TAS-3771): لا سطر شركة شحن ما دامت إضافة الشحن موقوفة
        $this->carrier('test');
        $this->store->update(['own_delivery' => false]);
        $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk()
            ->assertDontSee('توصيل عبر')->assertDontSee('توصيل بشركة شحن');
    }

    public function test_carrier_is_rejected_when_shipping_addon_is_off(): void
    {
        $c = $this->carrier('test');
        $this->placeOrder($c)->assertStatus(422)->assertJsonValidationErrors('carrier_id');
        $this->assertSame([], $this->postJson(route('store.quote', $this->store->slug), ['fulfilment' => 'delivery', 'carrier_id' => $c->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->json('carriers'));
    }

    public function test_store_without_own_delivery_requires_a_carrier(): void
    {
        $this->enableShipping();
        $this->carrier('test');
        $this->store->update(['own_delivery' => false]);
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'delivery', 'consent' => 1, 'address' => 'الرياض',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertStatus(422)->assertJsonValidationErrors('carrier_id');
    }

    public function test_smsa_creates_waybill_with_label_and_tracks_delivery(): void
    {
        $this->enableShipping();
        $c = $this->carrier('smsa', ['credentials' => ['api_key' => 'k-123']]);
        $order = $this->acceptedOrder($c);
        Http::fake([
            '*/api/shipment/b2c/new' => Http::response(['sawb' => 'S1', 'waybills' => [['awb' => '231200021000', 'awbFile' => base64_encode('%PDF-1.4 label')]]]),
            '*/api/track/single/231200021000' => Http::response(['AWB' => '231200021000', 'Scans' => [
                ['ScanType' => 'PU', 'ScanDescription' => 'Picked Up', 'ScanDateTime' => '2026-12-01T09:00:00', 'City' => 'Riyadh'],
                ['ScanType' => 'DL', 'ScanDescription' => 'Delivered', 'ScanDateTime' => '2026-12-02T12:00:00', 'City' => 'Jeddah'],
            ]]),
        ]);

        // الاستلام بمندوب المتجر غير متاح لطلب الشحن
        $this->post(route('online-orders.action', [$order, 'dispatch']))->assertSessionHasErrors('order');
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors()->assertSessionHas('print_label', true);
        $order->refresh();
        $this->assertSame('231200021000', $order->awb);
        // البوليصة تُطبع فور إصدارها (TAS-3834)، ولا تُطبع عند مجرد فتح الطلب
        $this->withSession(['print_label' => true])->get(route('online-orders.show', $order))->assertOk()->assertSee('lfeenPrint?.route?.(a.href)', false);
        $this->get(route('online-orders.show', $order))->assertOk()->assertDontSee('lfeenPrint?.route?.(a.href)', false);
        $this->assertSame('out_for_delivery', $order->status);
        $this->assertSame('created', $order->shipment_status);
        Storage::disk('local')->assertExists($order->label_path);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'sandbox') && $r->header('apikey')[0] === 'k-123' && $r['CODAmount'] == (float) $order->total && $r['ConsigneeAddress']['City'] === 'جدة');

        $this->get(route('online-orders.shipping-label', $order))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('online-orders.show', $order))->assertOk()->assertSee('231200021000')->assertSee('مع شركة الشحن');

        $this->post(route('online-orders.action', [$order, 'track']))->assertSessionHasNoErrors()->assertSessionHas('print_label', false);
        $order->refresh();
        $this->assertSame('delivered', $order->shipment_status);
        $this->assertCount(2, $order->shipment_events);
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('231200021000')->assertSee('سجل الشحنة')->assertSee('smsaexpress.com', false);

        // الفاتورة بعد التحصيل من نقطة البيع، والرسوم سطر توصيل
        $this->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => (float) $order->total]]])->assertCreated();
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_smsa_error_is_shown_and_order_stays(): void
    {
        $this->enableShipping();
        $order = $this->acceptedOrder($this->carrier('smsa', ['credentials' => ['api_key' => 'k']]));
        Http::fake(['*' => Http::response(['errors' => [['message' => 'Invalid City']]], 400)]);
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasErrors(['awb' => 'رفضت سمسا إنشاء الشحنة: Invalid City']);
        $this->assertNull($order->fresh()->awb);
        $this->assertSame('accepted', $order->fresh()->status);
    }

    public function test_aramex_creates_shipment_and_maps_tracking(): void
    {
        $this->enableShipping();
        $c = $this->carrier('aramex', ['test_mode' => false, 'credentials' => ['username' => 'u', 'password' => 'p', 'account_number' => '123', 'account_pin' => '999', 'account_entity' => 'RUH', 'account_country' => 'SA']]);
        $order = $this->acceptedOrder($c);
        Http::fake([
            'ws.aramex.net/*/CreateShipments' => Http::response(['HasErrors' => false, 'Shipments' => [['ID' => '44012345678', 'HasErrors' => false, 'ShipmentLabel' => ['LabelURL' => 'https://ws.aramex.net/label/44012345678.pdf']]]]),
            'ws.aramex.net/*/TrackShipments' => Http::response(['HasErrors' => false, 'TrackingResults' => [['Key' => '44012345678', 'Value' => [
                ['UpdateCode' => 'SH003', 'UpdateDescription' => 'Out for Delivery', 'UpdateDateTime' => '/Date(1764576000000+0300)/', 'UpdateLocation' => 'Jeddah'],
            ]]]]),
        ]);
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('44012345678', $order->awb);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'CreateShipments') && $r['ClientInfo']['AccountNumber'] === '123' && $r['Shipments'][0]['Details']['Services'] === 'CODS');
        $this->get(route('online-orders.shipping-label', $order))->assertRedirect('https://ws.aramex.net/label/44012345678.pdf');

        $this->post(route('online-orders.action', [$order, 'track']))->assertSessionHasNoErrors();
        $this->assertSame('out_for_delivery', $order->fresh()->shipment_status);

        // بيانات ناقصة: رسالة واضحة بلا اتصال
        $c->update(['credentials' => ['username' => 'u']]);
        $this->post(route('online-orders.action', [$order, 'track']))->assertSessionHasErrors(['awb' => 'أكمل بيانات حساب أرامكس في إعداد الشركة.']);
    }

    public function test_manual_carrier_takes_typed_waybill_and_manual_status(): void
    {
        $this->enableShipping();
        $order = $this->acceptedOrder($this->carrier('spl'));
        $this->post(route('online-orders.action', [$order, 'ship']), ['awb' => ''])->assertSessionHasErrors('awb');
        $this->post(route('online-orders.action', [$order, 'ship']), ['awb' => 'SPL-778899'])->assertSessionHasNoErrors();
        $this->assertSame('SPL-778899', $order->fresh()->awb);
        // بلا ملف من الشركة: ملصق من النظام
        $this->get(route('online-orders.shipping-label', $order).'?autoprint=1')->assertOk()->assertSee('SPL-778899')->assertSee('جدة')->assertSee('onload="window.print()"', false);
        // زر الطباعة رابط المستند (الطباعة الموحدة: طابعة الصندوق أو المعاينة، TAS-3779)، ولا تبدأ الطباعة تلقائيًا في المعاينة
        $this->get(route('online-orders.show', $order))->assertOk()->assertSee('data-label-open', false)
            ->assertSee(route('online-orders.shipping-label', $order), false);
        $this->get(route('online-orders.shipping-label', $order))->assertOk()->assertSee('SPL-778899')->assertDontSee('window.print()', false);
        $this->post(route('online-orders.action', [$order, 'track']), ['status' => 'in_transit'])->assertSessionHasNoErrors();
        $this->assertSame('in_transit', $order->fresh()->shipment_status);
        Http::assertNothingSent();
    }

    public function test_pick_list_prints_codes_and_quantities_without_prices_in_each_size(): void
    {
        // TAS-3779: ورقة التجهيز مستند مستقل بمقاساته، لا طباعة صفحة الطلب
        $this->enableShipping();
        $this->product->update(['sku' => 'SKU-3779']);
        $this->placeOrder($this->carrier('spl'), 3)->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()
            ->assertSee('data-pick-list-print', false)->assertSee(route('online-orders.pick-list', $order), false);

        $url = route('online-orders.pick-list', $order);
        $this->get($url)->assertOk()->assertSee('بيان الشحنة')->assertSee($order->number)->assertSee('SKU-3779')->assertSee($this->product->name)
            ->assertSee('<svg', false)->assertSee('data-pd-toolbar', false)->assertSee('width=58', false)->assertSee('format=a4', false)
            ->assertDontSee('50.00')->assertDontSee('ر.س')->assertDontSee('print()));', false);
        $this->get($url.'?format=a4')->assertOk()->assertSee('size: A4', false);
        $this->get($url.'?format=thermal&width=58')->assertOk()->assertSee('size: 48mm', false);
        $this->get($url.'?autoprint=1')->assertOk()->assertSee('print()));', false);

        // منشأة أخرى لا ترى الطلب
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->assertNotSame(200, $this->actingAs($other)->get($url)->status());
        }
    }

    public function test_pick_list_and_waybill_have_print_settings_per_register(): void
    {
        $docs = Printing::settings($this->register);
        $this->assertSame(['preview', 'direct'], [$docs['pick_list']['mode'], $docs['waybill']['mode']]);
        $printer = Printer::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'حرارية التجهيز', 'connection' => 'network', 'host' => '192.168.1.50', 'port' => 9100, 'paper' => 'thermal80']);
        $this->actingAs($this->owner)->put(route('printers.register', $this->register), ['docs' => [
            'pick_list' => ['printer_id' => $printer->id, 'format' => '58', 'copies' => 2, 'mode' => 'direct'],
            'waybill' => ['printer_id' => $printer->id, 'format' => 'auto', 'copies' => 1, 'mode' => 'direct'],
        ]])->assertRedirect();
        $docs = Printing::settings($this->register->fresh());
        $this->assertSame([$printer->id, '58', 2, 'direct'], array_values($docs['pick_list']));
        $this->assertSame($printer->id, $docs['waybill']['printer_id']);
        $this->get(route('printers.index'))->assertOk()->assertSee('قائمة تجهيز طلب المتجر')->assertSee('بوليصة الشحن');
    }

    public function test_carrier_pdf_waybill_is_kept_locally_and_served_from_our_site(): void
    {
        // TAS-3779: ملف الشركة على رابطها يُنزَّل مرة، فيُطبع من نافذة الطباعة أو على الطابعة كأي مستند من الموقع
        $this->enableShipping();
        $order = $this->acceptedOrder($this->carrier('spl'));
        $order->forceFill(['awb' => 'AWB-3779', 'label_path' => 'https://labels.carrier.test/AWB-3779.pdf'])->save();
        Http::fake(['labels.carrier.test/*' => Http::response('%PDF-1.4 test label', 200, ['Content-Type' => 'application/pdf'])]);
        $this->actingAs($this->owner)->get(route('online-orders.shipping-label', $order))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $path = $order->fresh()->label_path;
        $this->assertStringStartsWith('shipping-labels/', $path);
        Storage::disk('local')->assertExists($path);
        // الطلب التالي من النسخة المحلية بلا اتصال بالشركة
        $this->get(route('online-orders.shipping-label', $order))->assertOk();
        Http::assertSentCount(1);

        // ملف ليس PDF (صفحة خطأ مثلًا): يبقى التحويل إلى رابط الشركة
        $order->forceFill(['label_path' => 'https://pages.carrier.test/html'])->save();
        Http::fake(['pages.carrier.test/html' => Http::response('<html>error</html>', 200)]);
        $this->get(route('online-orders.shipping-label', $order))->assertRedirect('https://pages.carrier.test/html');
    }

    public function test_staff_app_lists_store_orders_by_tab_with_their_print_keys(): void
    {
        // TAS-3840: «طلباتي» في وضع البيع تعرض طلبات المتجر بجانب الفواتير، ومنها طباعة قائمة التجهيز والبوليصة
        $this->enableShipping();
        $c = $this->carrier('spl');
        $this->placeOrder($c)->assertCreated();
        $fresh = OnlineOrder::latest('id')->first();
        $order = $this->acceptedOrder($c);
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'ship']), ['awb' => 'SPL-3840'])->assertSessionHasNoErrors();
        $api = fn (array $q = []) => $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/pos/store-orders?'.http_build_query($q));

        $res = $api()->assertOk()->json();
        $this->assertSame(['active', 'completed', 'cancelled'], array_column($res['tabs'], 'key'));
        $this->assertSame(2, $res['tabs'][0]['count']);
        // الجديد أولًا ثم قيد التجهيز
        $this->assertSame([$fresh->number, $order->number], array_column($res['items'], 'number'));
        $row = $res['items'][1];
        $this->assertSame([$order->public_id, 'SPL-3840', 'سارة'], [$row['key'], $row['awb'], $row['customer']]);
        $this->assertSame($c->displayName(), $row['carrier']);
        $this->assertEqualsWithDelta((float) $order->total, $row['total'], 0.001);
        $this->assertSame(route('online-orders.show', $order), $row['url']);
        $this->assertNull($row['invoice']);
        $api(['tab' => 'completed'])->assertOk()->assertJsonCount(0, 'items');
        $this->assertSame([$order->number], array_column($api(['q' => $order->number])->json('items'), 'number'));
        $api(['tab' => 'nope'])->assertUnprocessable();

        // ما لم يكتمل دفعه لا يظهر، ومنشأة أخرى لا ترى الطلبات
        $fresh->forceFill(['status' => 'pending_payment'])->save();
        $this->assertSame([$order->number], array_column($api()->json('items'), 'number'));
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $res = $this->actingAs($other, 'sanctum')->getJson('/api/v1/pos/store-orders');
            $this->assertTrue($res->status() === 403 || $res->json('items') === [], 'other establishment sees no orders');
        }
    }

    public function test_staff_app_store_order_screen_shows_the_order_and_runs_its_next_actions(): void
    {
        // طلب حسن 23/12: طلب المتجر شاشة أصلية في التطبيق بإجراءات صفحته في الموقع، لا صفحة متصفح
        $this->enableShipping();
        $order = $this->acceptedOrder($this->carrier('spl'));
        $show = fn () => $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/pos/store-orders/{$order->public_id}");
        $act = fn (string $a, array $body = []) => $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/pos/store-orders/{$order->public_id}/$a", $body);

        $d = $show()->assertOk()->json('data');
        $this->assertSame([$order->number, 'سارة', '0551112233'], [$d['number'], $d['customer']['name'], $d['customer']['phone']]);
        $this->assertCount(1, $d['items']);
        // طلب شركة الشحن لا فاتورة له ولا تحصيل قبل التسليم (BUG-4955)
        $this->assertSame(['ready', 'ship', 'cancel'], array_column($d['actions'], 'key'));
        $this->assertSame('awb', collect($d['actions'])->firstWhere('key', 'ship')['input']);
        $this->assertSame([], $d['registers']);
        $this->assertNull($d['shipping']['awb']);

        // إجراء غير متاح لحالته يُرفض، والبوليصة اليدوية تُحفظ ويطلب الرد طباعتها على الجهاز
        $act('cancel-shipment')->assertUnprocessable();
        $r = $act('ship', ['awb' => 'SPL-NATIVE1'])->assertOk();
        $this->assertSame(['waybill', 'SPL-NATIVE1'], [$r->json('print'), $r->json('data.shipping.awb')]);
        $this->assertNotContains('collect', array_column($r->json('data.actions'), 'key'));
        $act('collect', ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertUnprocessable();

        // بعد التسليم: الباقي على العميل يُحصَّل بمبلغه في صندوق الفرع
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'track']), ['status' => 'delivered'])->assertSessionHasNoErrors();
        $d = $show()->json('data');
        $collect = collect($d['actions'])->firstWhere('key', 'collect');
        $this->assertSame([__('تحصيل :amount وإصدار الفاتورة', ['amount' => number_format($order->dueOnDelivery(), 2)]), false], [$collect['label'], $collect['paid']]);
        $this->assertSame([$this->register->id], array_column($d['registers'], 'id'));

        // التحصيل نقدًا في صندوق الفرع يصدر الفاتورة ويطلب طباعتها
        $r = $act('collect', ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertOk();
        $this->assertSame('invoice', $r->json('print'));
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertNotNull($r->json('data.invoice.key'));
        $this->assertSame([], $r->json('data.actions'));

        // طلب منشأة أخرى أو مفتاح غير موجود
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/pos/store-orders/aaaaaaaaaaaaaaaaaaaa')->assertNotFound();
    }

    public function test_staff_app_prints_pick_list_and_waybill_on_its_own_printer(): void
    {
        // TAS-3779: صفحة الطلب داخل التطبيق ترسل المستند إليه، فيطلب رابط الطباعة ويطبعه على طابعته المحفوظة
        $this->enableShipping();
        $this->product->update(['sku' => 'SKU-APP']);
        $order = $this->acceptedOrder($this->carrier('spl'));
        $api = fn (string $kind, string $size = '80') => $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/print/$kind/{$order->public_id}?size=$size");

        $job = $api('pick-list')->assertOk()->json('data');
        $this->assertSame([576, 72, '80', false], [$job['dots'], $job['mm'], $job['size'], $job['pdf']]);
        $this->get($job['url'])->assertOk()->assertSee('SKU-APP')->assertSee('id="device-print"', false)->assertDontSee('50.00');
        $this->assertSame('a4', $api('pick-list', 'a4')->json('data.size'));
        // البوليصة بعد إنشائها فقط
        $api('waybill')->assertNotFound();

        // ملصقنا (شحن يدوي) مصغّر لعرض الورق
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'ship']), ['awb' => 'SPL-APP1'])->assertSessionHasNoErrors();
        $job = $api('waybill', '58')->assertOk()->json('data');
        $this->assertFalse($job['pdf']);
        $this->get($job['url'])->assertOk()->assertSee('SPL-APP1')->assertSee('.l { zoom: 0.48; }', false);
        // طابعة البوليصات 100 ملم (TAS-3840): الملصق بمقاسه، والفاتورة على المقاس 80
        $job = $api('waybill', '100')->assertOk()->json('data');
        $this->assertSame([800, 100, '100'], [$job['dots'], $job['mm'], $job['size']]);
        $this->get($job['url'])->assertOk()->assertSee('.l { zoom: 1; }', false);
        $this->assertSame('100', $api('pick-list', '100')->json('data.size'));
        $this->assertSame('80', DevicePrint::size('invoice', '100'));

        // ملف الشركة PDF: يُرسل كما هو ليرسمه التطبيق
        Storage::disk('local')->put('shipping-labels/'.$order->public_id.'.pdf', '%PDF-1.4 app label');
        $order->forceFill(['label_path' => 'shipping-labels/'.$order->public_id.'.pdf'])->save();
        $job = $api('waybill')->assertOk()->json('data');
        $this->assertTrue($job['pdf']);
        $this->get($job['url'])->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // منشأة أخرى لا تطبع الطلب
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->actingAs($other, 'sanctum')->getJson("/api/v1/print/pick-list/{$order->public_id}")->assertNotFound();
        }
    }

    public function test_waybill_alone_waits_for_the_carrier_pickup_then_follows_its_updates(): void
    {
        // BUG-4592: البوليصة وحدها لا تعني أن الشركة استلمت الشحنة
        $this->enableShipping();
        $order = $this->acceptedOrder($this->carrier('spl'));
        $this->post(route('online-orders.action', [$order, 'ship']), ['awb' => 'SPL-4592'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(['out_for_delivery', 'out_for_delivery', null], [$order->status, $order->stage(), $order->picked_at]);
        $this->assertTrue($order->awaitingPickup());
        $this->assertSame('بانتظار استلام شركة الشحن', $order->statusLabel());
        $this->get(route('online-orders.index'))->assertOk()->assertSee('بانتظار استلام شركة الشحن');
        $this->get(route('online-orders.show', $order))->assertOk()->assertSeeInOrder(['بانتظار استلام شركة الشحن', 'مع شركة الشحن', 'تم التوصيل']);
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('صدرت بوليصة طلبك، وينتظر أن تستلمه');

        // إلغاء الشحنة لدى الشركة قبل الاستلام ليس استلامًا
        $order->forceFill(['shipment_status' => 'cancelled'])->save();
        $this->assertNull($order->fresh()->picked_at);
        $order->forceFill(['shipment_status' => 'created'])->save();

        // أول تحديث من الشركة بعد البوليصة: «مع شركة الشحن»
        $this->post(route('online-orders.action', [$order, 'track']), ['status' => 'picked_up'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertNotNull($order->picked_at);
        $this->assertSame(['with_carrier', 'مع شركة الشحن', false], [$order->stage(), $order->statusLabel(), $order->awaitingPickup()]);
        $this->get(route('store.track', $order->public_token))->assertOk()->assertDontSee('وينتظر أن تستلمه')->assertSee('استلمتها شركة الشحن');
        $picked = $order->picked_at;

        // ثم التسليم من تحديثها، ولا يتغير وقت الاستلام
        $this->post(route('online-orders.action', [$order, 'track']), ['status' => 'delivered'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(['delivered', 'تم التوصيل'], [$order->stage(), $order->statusLabel()]);
        $this->assertEquals($picked, $order->picked_at);
    }

    public function test_tracking_command_advances_test_carrier_until_delivered(): void
    {
        $this->enableShipping();
        $order = $this->acceptedOrder($this->carrier('test'));
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $this->assertStringStartsWith('TST', $order->fresh()->awb);
        foreach (['picked_up', 'in_transit', 'out_for_delivery', 'delivered'] as $expected) {
            OnlineOrder::whereKey($order->id)->update(['tracked_at' => now()->subHours(2)]);
            $this->artisan('shipping:track')->assertSuccessful();
            $this->assertSame($expected, $order->fresh()->shipment_status);
        }
        // الشحنة المكتملة لا تُتتبع مرة أخرى
        OnlineOrder::whereKey($order->id)->update(['tracked_at' => now()->subHours(2)]);
        $this->artisan('shipping:track')->assertSuccessful();
        $this->assertCount(5, $order->fresh()->shipment_events);
    }

    public function test_delivered_shipment_marks_order_delivered_until_invoice_completes_it(): void
    {
        $this->enableShipping();
        $order = $this->acceptedOrder($this->carrier('test'));
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        foreach (['picked_up', 'in_transit', 'out_for_delivery'] as $ignored) {
            OnlineOrder::whereKey($order->id)->update(['tracked_at' => now()->subHours(2)]);
            $this->artisan('shipping:track')->assertSuccessful();
        }
        $this->assertNull($order->fresh()->delivered_at);
        $this->assertSame('with_carrier', $order->fresh()->stage()); // استلمتها الشركة (BUG-4592)

        // وصول الشحنة من التتبع الآلي: وقت التوصيل والمرحلة، والطلب مفتوح حتى الفاتورة (BUG-4247)
        $this->travelTo(now()->setTime(15, 40));
        OnlineOrder::whereKey($order->id)->update(['tracked_at' => now()->subHours(2)]);
        $this->artisan('shipping:track')->assertSuccessful();
        $order->refresh();
        $this->assertSame('delivered', $order->shipment_status);
        $this->assertSame('out_for_delivery', $order->status);
        $this->assertNotNull($order->delivered_at);
        $this->assertSame('delivered', $order->stage());
        $this->assertFalse($order->forceFill(['eta_minutes' => 30])->isLate()); // وصل: لا تأخير
        $this->assertSame(['new', 'accepted', 'ready', 'out_for_delivery', 'with_carrier', 'delivered', 'completed'], array_column($order->timeline(), 0));
        $this->get(route('online-orders.show', $order))->assertOk()->assertSee('اكتمل الطلب')->assertSee('وصلت الشحنة للعميل')
            ->assertSee('sm:grid-cols-7', false);
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('وصل طلبك. شكرًا لك!')->assertSee('تم التوصيل');

        // تحديث لاحق لا يغيّر وقت التوصيل
        $at = $order->delivered_at;
        $this->travel(2)->hours();
        $order->forceFill(['shipment_status' => 'delivered', 'tracked_at' => now()])->save();
        $this->assertTrue($at->equalTo($order->fresh()->delivered_at));

        $this->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => (float) $order->total]]])->assertCreated();
        $order->refresh();
        $this->assertSame('completed', $order->stage());
        $this->assertTrue($at->equalTo($order->delivered_at));
    }

    public function test_manual_delivered_status_marks_carrier_order_delivered(): void
    {
        $this->enableShipping();
        $order = $this->acceptedOrder($this->carrier('spl'));
        $this->post(route('online-orders.action', [$order, 'ship']), ['awb' => 'SPL-1'])->assertSessionHasNoErrors();
        $this->post(route('online-orders.action', [$order, 'track']), ['status' => 'delivered'])->assertSessionHasNoErrors();
        $this->assertSame('delivered', $order->fresh()->stage());
        $this->assertSame('تم التوصيل', $order->fresh()->statusLabel());
    }

    public function test_coupons_addon_off_hides_and_ignores_promo_code(): void
    {
        Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'كود الشتاء', 'type' => 'percent', 'value' => 10, 'code' => 'WIN10', 'is_active' => true]);
        $this->get(route('store.checkout', $this->store->slug))->assertSee('كود الخصم');
        $this->store->update(['addons' => []]);
        $this->get(route('store.checkout', $this->store->slug))->assertDontSee('كود الخصم');
        $this->assertNull($this->postJson(route('store.quote', $this->store->slug), ['promo_code' => 'WIN10', 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->json('code'));
    }

    /** دفعة مكتملة في المتجر للطلب (وضع التجربة) */
    private function payInStore(OnlineOrder $order): OnlineOrder
    {
        $p = \App\Models\OnlinePayment::forceCreate(['establishment_id' => $order->establishment_id, 'purpose' => 'store', 'cycle' => 'once', 'amount' => $order->total,
            'method' => 'card', 'merchant_reference' => 'T'.$order->id.'-'.uniqid(), 'status' => 'paid', 'mode' => 'test', 'provider' => 'hyperpay', 'paid_at' => now()]);
        $order->forceFill(['paid_online' => true, 'online_payment_id' => $p->id])->saveQuietly();

        return $order->fresh();
    }

    public function test_paid_shipped_order_has_no_invoice_before_delivery_and_is_invoiced_automatically_on_delivery(): void
    {
        // BUG-4955: الفاتورة بعد التسليم لا قبله، والمدفوع تصدر فاتورته آليًا عند وصول الشحنة
        $this->enableShipping();
        $order = $this->payInStore($this->acceptedOrder($this->carrier('spl')));
        $this->assertTrue($order->settledUpfront());
        $actions = fn () => array_column($this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/pos/store-orders/{$order->public_id}")->json('data.actions'), 'key');

        $this->assertNotContains('collect', $actions());
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertDontSee(__('تحصيل في :name', ['name' => $this->register->name]))
            ->assertSee('data-invoice-after-delivery', false)->assertSee('تصدر الفاتورة آليًا عند تسليم الشحنة للعميل')->assertSee('طباعة بيان الشحنة');
        $this->assertTrue(\App\Http\Controllers\PosController::onlinePayload($order)['awaits_shipment']);
        $this->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => (float) $order->total]]])->assertUnprocessable();

        $this->post(route('online-orders.action', [$order, 'ship']), ['awb' => 'SPL-4955'])->assertSessionHasNoErrors();
        $this->assertNotContains('collect', $actions());
        $this->assertNull($order->fresh()->invoice_id);
        $this->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => (float) $order->total]]])->assertUnprocessable()
            ->assertJsonValidationErrors(['order' => 'تصدر فاتورة الطلب المشحون بعد تسليم الشحنة للعميل.']);

        // التسليم (هنا يدويًا، ويسري على التتبع الآلي وإشعار الشركة لأنه عند حفظ الحالة)
        $this->post(route('online-orders.action', [$order, 'track']), ['status' => 'picked_up'])->assertSessionHasNoErrors();
        $this->assertNull($order->fresh()->invoice_id);
        $this->post(route('online-orders.action', [$order, 'track']), ['status' => 'delivered'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('completed', $order->status);
        $this->assertNotNull($order->delivered_at);
        $this->assertNotNull($order->invoice_id);
        $this->assertEqualsWithDelta((float) $order->total, (float) $order->invoice->total, 0.01);
        $this->assertSame([], $actions());
    }

    public function test_cash_on_delivery_shipment_is_collected_only_after_delivery(): void
    {
        $this->enableShipping();
        $order = $this->acceptedOrder($this->carrier('spl'));
        $this->post(route('online-orders.action', [$order, 'ship']), ['awb' => 'SPL-COD'])->assertSessionHasNoErrors();
        $this->get(route('online-orders.show', $order))->assertOk()->assertSee('يظهر التحصيل وإصدار الفاتورة بعد تسليم الشحنة للعميل')
            ->assertDontSee(__('تحصيل في :name', ['name' => $this->register->name]));
        $this->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => (float) $order->total]]])->assertUnprocessable();

        // الوصول لا يصدر فاتورة لطلب لم يُدفع: يبقى «تم التوصيل» ويظهر التحصيل
        $this->post(route('online-orders.action', [$order, 'track']), ['status' => 'delivered'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(['out_for_delivery', 'delivered', null], [$order->status, $order->stage(), $order->invoice_id]);
        $this->assertFalse(\App\Http\Controllers\PosController::onlinePayload($order)['awaits_shipment']);
        $this->get(route('online-orders.show', $order))->assertOk()->assertSee(__('تحصيل في :name', ['name' => $this->register->name]))->assertDontSee('data-invoice-after-delivery', false);
        $this->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => (float) $order->total]]])->assertCreated();
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_returned_shipment_issues_no_invoice_and_the_order_is_ready_to_ship_again(): void
    {
        $this->enableShipping();
        $order = $this->payInStore($this->acceptedOrder($this->carrier('spl')));
        $this->post(route('online-orders.action', [$order, 'ship']), ['awb' => 'SPL-RET'])->assertSessionHasNoErrors();
        $this->post(route('online-orders.action', [$order, 'track']), ['status' => 'failed'])->assertSessionHasNoErrors();
        $this->post(route('online-orders.action', [$order, 'track']), ['status' => 'returned'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(['ready', null, null, null], [$order->status, $order->awb, $order->shipment_status, $order->invoice_id]);
        $this->assertSame('أُعيدت الشحنة SPL-RET إلى المتجر', collect($order->shipment_events)->last()['text']);
        $this->assertContains('ship', array_column($this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/pos/store-orders/{$order->public_id}")->json('data.actions'), 'key'));
    }

    public function test_paid_shipment_delivered_without_an_open_shift_is_invoiced_by_the_hourly_job(): void
    {
        $this->enableShipping();
        $order = $this->payInStore($this->acceptedOrder($this->carrier('spl')));
        $this->post(route('online-orders.action', [$order, 'ship']), ['awb' => 'SPL-NOSHIFT'])->assertSessionHasNoErrors();
        $active = CashRegister::where('branch_id', $order->branch_id)->where('is_active', true)->pluck('id');
        CashRegister::whereIn('id', $active)->update(['is_active' => false]);
        $this->post(route('online-orders.action', [$order, 'track']), ['status' => 'delivered'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(['out_for_delivery', null], [$order->status, $order->invoice_id]);
        $this->assertStringStartsWith('لم تصدر الفاتورة آليًا', collect($order->shipment_events)->last()['text']);

        CashRegister::whereIn('id', $active)->update(['is_active' => true]);
        $this->artisan('shipping:track')->assertSuccessful();
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->invoice_id);
    }

    public function test_pickup_order_keeps_invoice_on_handover_and_its_sheet_is_a_pick_list(): void
    {
        // الاستلام من الفرع كما هو: التحصيل متاح، والورقة «قائمة التجهيز»
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertCreated();
        $pickup = OnlineOrder::latest('id')->first();
        $this->assertFalse($pickup->awaitsShipment());
        $this->assertContains('collect', array_column($this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/pos/store-orders/{$pickup->public_id}")->json('data.actions'), 'key'));
        $this->actingAs($this->owner)->get(route('online-orders.pick-list', $pickup))->assertOk()->assertSee('قائمة التجهيز')->assertDontSee('data-shipment-slip', false);

        // طلب الشحن: «بيان الشحنة» بالعنوان والبوليصة، وليس فاتورة ضريبية
        $this->enableShipping();
        $order = $this->acceptedOrder($this->carrier('spl'));
        $this->post(route('online-orders.action', [$order, 'ship']), ['awb' => 'SPL-SLIP'])->assertSessionHasNoErrors();
        $this->get(route('online-orders.pick-list', $order))->assertOk()->assertSee('data-shipment-slip', false)->assertSee('بيان الشحنة')
            ->assertSee('SPL-SLIP')->assertSee('حي الروضة')->assertSee('هذا البيان ليس فاتورة ضريبية');
    }
}
