<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\ShippingCarrier;
use App\Models\User;
use App\Shipping\Torod;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** ربط طرود شركةَ شحن في المتجر الإلكتروني (TAS-2845) */
class TorodShippingTest extends TestCase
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
            'slug' => 'torod-shop', 'name' => 'متجر طرود', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 50, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
        $this->actingAs($this->owner)->put(route('online-stores.addons.update', [$this->store, 'store_shipping']), ['on' => 1])->assertRedirect();
    }

    private function carrier(array $settings = ['courier' => 'cheapest', 'type' => 'normal']): ShippingCarrier
    {
        return $this->store->shippingCarriers()->create(['establishment_id' => $this->store->establishment_id, 'code' => 'torod', 'base_fee' => 25, 'base_weight' => 1, 'per_kg' => 0,
            'item_weight' => 0.5, 'test_mode' => true, 'is_active' => true, 'credentials' => ['client_id' => 'cid-1', 'client_secret' => 'sec-1'], 'settings' => $settings]);
    }

    private function acceptedOrder(ShippingCarrier $c, string $city = 'جدة'): OnlineOrder
    {
        $this->postJson(route('store.order', $this->store->slug), [
            'name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'delivery', 'consent' => 1, 'carrier_id' => $c->id,
            'city' => $city, 'address' => 'حي الروضة، شارع الأمير سلطان', 'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        ])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();

        return $order->fresh();
    }

    /** ردود طرود الناجحة؛ $over يستبدل بعضها */
    private function fakeTorod(array $over = []): void
    {
        $ok = fn (array $data = [], string $msg = 'ok') => Http::response(['status' => true, 'code' => 200, 'message' => $msg, 'data' => $data]);
        Http::fake($over + [
            '*/token' => $ok(['bearer_token' => 'tok-1', 'expires_in' => '24 Hours']),
            '*/api/get-all/regions*' => $ok([['region_id' => 2, 'region_name' => 'Makkah', 'region_name_ar' => 'منطقة مكة المكرمة']]),
            '*/api/get-all/cities*' => $ok([['id' => 14, 'cities_id' => 14, 'city_name' => 'Jeddah', 'city_name_ar' => 'جدة'], ['id' => 15, 'cities_id' => 15, 'city_name' => 'Makkah', 'city_name_ar' => 'مكة المكرمة']]),
            '*/create/address' => $ok(['id' => 9, 'warehouse' => 'WH-RYD']),
            '*/order/create' => $ok(['order_id' => '79586149', 'status' => 'Pending']),
            '*/api/courier/partners' => $ok([
                ['id' => 18, 'title' => 'Najiz', 'title_arabic' => 'ناجز إكسبرس', 'approximate_delivery_time' => '2 Days', 'approximate_delivery_time_arabic' => 'يومان', 'rate' => 19, 'cod_fee' => 3, 'is_own' => 0],
                ['id' => 22, 'title' => 'Adwar Express', 'title_arabic' => 'أدوار اكسبرس', 'approximate_delivery_time_arabic' => '24 ساعة', 'rate' => 21, 'cod_fee' => 0, 'is_own' => 0],
            ]),
            '*/order/ship/process' => $ok(['tracking_id' => '337476432479', 'aws_label' => 'https://demo.stage.torod.co/en/downloadLabel/4026']),
            '*/downloadLabel/*' => Http::response('%PDF-1.4 torod label', 200, ['Content-Type' => 'application/pdf']),
            '*/order/track' => $ok(['shipment_status' => 'OUT_FOR_DELIVERY', 'current_status' => 'Out For Delivery', 'tracking_data' => [
                ['date_time' => '2026-12-01 10:00:00', 'description' => 'Picked up', 'torod_description_ar' => 'استلمها المندوب'],
                ['date_time' => '2026-12-02 09:00:00', 'description' => 'Out for delivery', 'torod_description_ar' => 'مع مندوب التوصيل'],
            ]]),
            '*/get-all/courier/partners' => $ok([
                ['id' => 30, 'title' => 'Galaxy', 'title_arabic' => 'المجرة', 'carrier_logo' => 'https://demo.stage.torod.co/webshome/CarrierLogo/Galaxy.png', 'approximate_delivery_time' => '4 Hours', 'approximate_delivery_time_arabic' => '4 ساعات', 'pickup_status' => 'Yes'],
                ['id' => 14, 'title' => 'Barq', 'title_arabic' => 'برق', 'carrier_logo' => 'javascript:alert(1)', 'approximate_delivery_time' => '4 Hours', 'pickup_status' => 'Yes'],
            ]),
            '*/shipments/cancel' => Http::response(['status' => true, 'code' => 200, 'message' => 'Shipment cancelled successfully.']),
        ]);
    }

    public function test_settings_save_torod_with_encrypted_keys_options_and_check_connection(): void
    {
        // ربط سابق (قبل TAS-3388): لا يُضاف جديدًا، ويبقى يعمل ويُعدَّل
        $this->post(route('online-stores.carriers.store', $this->store), [
            'code' => 'torod', 'base_fee' => 25, 'is_active' => 1, 'test_mode' => 1,
            'credentials' => ['client_id' => 'cid-9', 'client_secret' => 'sec-9'], 'settings' => ['courier' => 'fastest', 'type' => 'cold'],
        ])->assertSessionHasErrors('code');
        $c = $this->store->shippingCarriers()->create(['establishment_id' => $this->store->establishment_id, 'code' => 'torod', 'base_fee' => 25, 'is_active' => true, 'test_mode' => true,
            'credentials' => ['client_id' => 'cid-9', 'client_secret' => 'sec-9'], 'settings' => ['courier' => 'fastest', 'type' => 'cold']]);
        $this->assertSame(['cold', 'fastest'], [$c->settings['type'], $c->settings['courier']]);
        $this->assertStringNotContainsString('sec-9', (string) DB::table('shipping_carriers')->where('id', $c->id)->value('credentials'));

        $page = $this->get(route('online-stores.shipping', $this->store))->assertOk()->assertSee('شركات شحن متعددة بحسابك')->assertSee('فحص الربط');
        $page->assertSee(str_replace('/', '\/', route('shipping.torod-webhook', $c)), false);

        // تعديل بلا مفاتيح يُبقيها، ويُبقي عناوين الاستلام المسجّلة
        $c->forceFill(['settings' => $c->settings + ['warehouses' => ['test' => [1 => 'WH-1']]]])->save();
        $this->put(route('online-stores.carriers.update', [$this->store, $c]), ['base_fee' => 30, 'is_active' => 1, 'test_mode' => 1, 'settings' => ['courier' => 'manual', 'type' => 'normal']])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('sec-9', $c->credentials['client_secret']);
        $this->assertSame('manual', $c->settings['courier']);
        $this->assertSame('WH-1', $c->settings['warehouses']['test'][1]);
        $this->post(route('online-stores.carriers.store', $this->store), ['code' => 'torod', 'base_fee' => 1, 'settings' => ['courier' => 'random']])->assertSessionHasErrors(['code', 'settings.courier']);

        $this->fakeTorod();
        $this->get(route('online-stores.shipping', $this->store))->assertSee('اضغط «فحص الربط»');
        $this->post(route('online-stores.carriers.check', [$this->store, $c]))->assertSessionHas('status', fn ($s) => str_contains($s, '2 شركة شحن') && str_contains($s, '2 مدينة'));
        // شركات طرود المتاحة تظهر للتاجر بشعارها ومدتها (والشعار بغير https يُهمل)، وتبقى بعد تعديل الإعداد
        $this->assertSame(['المجرة', 'برق'], array_column($c->fresh()->settings['partners'], 'name_ar'));
        $this->get(route('online-stores.shipping', $this->store))->assertSee('شركات الشحن المتاحة لـ')->assertSee('المجرة')->assertSee('4 ساعات')
            ->assertSee('CarrierLogo/Galaxy.png', false)->assertDontSee('javascript:alert', false);
        $this->put(route('online-stores.carriers.update', [$this->store, $c]), ['base_fee' => 30, 'is_active' => 1, 'test_mode' => 1, 'settings' => ['courier' => 'cheapest']])->assertSessionHasNoErrors();
        $this->assertCount(2, $c->fresh()->settings['partners']);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'demo.stage.torod.co/en/api/token') && $r['client_id'] === 'cid-9' && $r['client_secret'] === 'sec-9');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/cities?region_id=2') && $r->header('Authorization')[0] === 'Bearer tok-1');
    }

    public function test_check_shows_provider_login_error(): void
    {
        $c = $this->carrier();
        Http::fake(['*/token' => Http::response(['status' => false, 'code' => 401, 'message' => 'Invalid client credentials'], 401)]);
        $this->post(route('online-stores.carriers.check', [$this->store, $c]))->assertSessionHas('error', fn ($s) => str_contains($s, 'Invalid client credentials'));
    }

    public function test_ships_with_cheapest_courier_saves_label_and_tracks(): void
    {
        $c = $this->carrier();
        $order = $this->acceptedOrder($c);
        $this->fakeTorod();

        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('337476432479', $order->awb);
        $this->assertSame('79586149', $order->carrier_ref);
        $this->assertSame('out_for_delivery', $order->status);
        $this->assertSame('ناجز إكسبرس', $order->carrier_service);
        $this->assertEquals(22, $order->shipping_cost);
        Storage::disk('local')->assertExists($order->label_path);
        $this->get(route('online-orders.shipping-label', $order))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // الطلب لدى طرود: مدينة من قائمتهم، والدفع عند الاستلام، والجوال الدولي، وعنوان الاستلام فرع الطلب
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/order/create') && $r['type'] === 'address_city' && (int) $r['city_id'] === 14
            && $r['payment'] === 'COD' && $r['phone_number'] === '966551112233' && (float) $r['order_total'] === (float) $order->total && (int) $r['weight'] === 1);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/create/address') && $r['warehouse'] === 'sb'.$order->branch->public_id);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/courier/partners') && $r['filter_by'] === 'cheapest' && $r['warehouse'] === 'WH-RYD');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/order/ship/process') && $r['courier_partner_id'] === '18' && $r['order_id'] === '79586149');
        $this->assertSame('WH-RYD', $c->fresh()->settings['warehouses']['test'][$order->branch_id]);

        $this->get(route('online-orders.show', $order))->assertOk()->assertSee('337476432479')->assertSee('ناجز إكسبرس')->assertSee('إلغاء الشحنة');

        $this->post(route('online-orders.action', [$order, 'track']))->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('out_for_delivery', $order->shipment_status);
        $this->assertSame(['استلمها المندوب', 'مع مندوب التوصيل'], array_column($order->shipment_events, 'text'));
        // بعد استلام الشركة لا يُلغى من هنا
        $this->get(route('online-orders.show', $order))->assertDontSee('data-cancel-shipment', false);
        $this->post(route('online-orders.action', [$order, 'cancel-shipment']))->assertSessionHasErrors('order');

        // رمز الدخول يُخزَّن: نداء واحد لـ token في الدورة كلها
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($p) => str_ends_with($p[0]->url(), '/token'))->count());
    }

    public function test_tracking_reads_torod_event_fields_and_takes_delivery_time_from_the_delivered_event(): void
    {
        $c = $this->carrier();
        $order = $this->acceptedOrder($c);
        $ok = fn (array $data) => Http::response(['status' => true, 'code' => 200, 'message' => 'ok', 'data' => $data]);
        // شكل رد طرود الفعلي (الطلب TEST-4010-1 على الإنتاج، BUG-4247): الأحدث أولًا، وstatus عام «Shipped»
        $this->fakeTorod(['*/order/track' => $ok(['shipment_status' => 'DELIVERED', 'current_status' => 'Delivered', 'tracking_data' => [
            ['event_time' => 'Dec 14, 2026 08:01 PM', 'event_desc' => 'Delivered. Received By Abdulaziz', 'status_code' => 'Delivered', 'status' => 'Delivered', 'shipment_status' => 'DELIVERED'],
            ['event_time' => 'Dec 14, 2026 04:01 PM', 'event_desc' => 'Out for Delivery', 'status_code' => 'Out for Delivery', 'status' => 'Shipped', 'shipment_status' => 'IN_TRANSIT'],
            ['event_time' => 'Dec 13, 2026 09:01 PM', 'event_desc' => 'Shipment Picked up from the shipper. ', 'status_code' => 'Picked Up', 'status' => 'Shipped', 'shipment_status' => 'IN_TRANSIT'],
        ]])]);
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-17 00:30', 'Asia/Riyadh'));
        $this->post(route('online-orders.action', [$order, 'track']))->assertSessionHasNoErrors();
        $order->refresh();

        $this->assertSame('delivered', $order->shipment_status);
        $this->assertSame(['Shipment Picked up from the shipper.', 'Out for Delivery', 'Delivered. Received By Abdulaziz'], array_column($order->shipment_events, 'text'));
        $this->assertSame('2026-12-13T21:01:00+03:00', $order->shipment_events[0]['at']);
        // وقت التوصيل وقت حدث التسليم لدى الشركة، لا وقت التتبع
        $this->assertTrue($order->delivered_at->equalTo(\Illuminate\Support\Carbon::parse('2026-12-14 20:01', 'Asia/Riyadh')));
        $this->assertSame('delivered', $order->stage());
        $this->get(route('online-orders.show', $order))->assertOk()->assertDontSee('>Shipped<', false)->assertSee('Received By Abdulaziz');
    }

    public function test_quotes_list_and_chosen_courier_and_manual_mode(): void
    {
        $c = $this->carrier(['courier' => 'manual', 'type' => 'normal']);
        $order = $this->acceptedOrder($c);
        $this->fakeTorod();

        $this->get(route('online-orders.show', $order))->assertOk()->assertSee('عرض الأسعار')->assertSee('اعرض الأسعار ثم اختر');
        $q = $this->getJson(route('online-orders.shipping-quotes', $order))->assertOk()->json('quotes');
        $this->assertSame(['18', '22'], array_column($q, 'id'));
        $this->assertSame('أدوار اكسبرس', $q[1]['name']);
        $this->assertEquals(21, $q[1]['rate']);

        // بلا اختيار في الوضع اليدوي: خطأ واضح والطلب باقٍ
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasErrors('awb');
        $this->assertNull($order->fresh()->awb);
        // شركة غير موجودة في الأسعار
        $this->post(route('online-orders.action', [$order, 'ship']), ['service' => '99'])->assertSessionHasErrors('awb');

        $this->post(route('online-orders.action', [$order, 'ship']), ['service' => '22'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('أدوار اكسبرس', $order->carrier_service);
        // طلب طرود يُنشأ مرة واحدة رغم تكرار جلب الأسعار
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($p) => str_ends_with($p[0]->url(), '/order/create'))->count());
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/order/ship/process') && $r['courier_partner_id'] === '22');
    }

    public function test_unknown_city_is_sent_as_address_and_provider_error_keeps_order(): void
    {
        $c = $this->carrier();
        $order = $this->acceptedOrder($c, 'قرية بعيدة');
        $this->fakeTorod(['*/api/courier/partners' => Http::response(['status' => false, 'code' => 422, 'message' => ['weight' => ['The weight is too high.']]], 422)]);

        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasErrors(['awb' => 'طرود: The weight is too high.']);
        $order->refresh();
        $this->assertNull($order->awb);
        $this->assertSame('accepted', $order->status);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/order/create') && $r['type'] === 'address' && str_contains($r['locate_address'], 'قرية بعيدة'));
    }

    public function test_empty_torod_wallet_asks_the_merchant_to_recharge_it(): void
    {
        $c = $this->carrier();
        $order = $this->acceptedOrder($c);
        $this->fakeTorod(['*/api/courier/partners' => Http::response(['status' => false, 'code' => 400, 'message' => 'Please recharge your wallet'], 400)]);

        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasErrors(['awb' => __('رصيد محفظة حساب طرود لا يكفي للشحن — اشحنها من لوحة طرود ثم أعد المحاولة.')]);
        $this->assertSame('accepted', $order->fresh()->status);
    }

    public function test_pickup_phone_falls_back_to_a_user_and_is_required(): void
    {
        $c = $this->carrier();
        $order = $this->acceptedOrder($c);
        $order->loadMissing('branch.establishment');
        $this->store->update(['phone' => null]);
        $order->branch->update(['phone' => null]);
        $order->branch->establishment->update(['phone' => null]);
        User::where('establishment_id', $order->establishment_id)->update(['phone' => null]);
        $this->fakeTorod();

        // بلا أي رقم: رسالة عربية واضحة بدل رفض طرود «This value should be of type numeric»
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasErrors(['awb' => __('أضف رقم جوال للفرع «:name» أو للمنشأة، ليكون رقم التواصل لدى شركة الشحن عند الاستلام.', ['name' => $order->branch->name])]);
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/create/address'));
        $this->assertNull($order->fresh()->awb);

        // جوال مستخدم في المنشأة يكفي، ويُرسل بالصيغة الدولية
        $this->owner->update(['phone' => '0509998877']);
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/create/address') && $r['phone_number'] === '966509998877');
    }

    public function test_expired_token_is_renewed_once(): void
    {
        $c = $this->carrier();
        $order = $this->acceptedOrder($c);
        $this->fakeTorod(['*/order/track' => Http::sequence()->push(['message' => 'Unauthenticated.'], 401)
            ->push(['status' => true, 'data' => ['shipment_status' => 'DELIVERED', 'current_status' => 'Delivered', 'tracking_data' => []]])]);
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();

        $this->post(route('online-orders.action', [$order, 'track']))->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('delivered', $order->shipment_status);
        $this->assertSame('Delivered', last($order->shipment_events)['text']);
        $this->assertSame(2, collect(Http::recorded())->filter(fn ($p) => str_ends_with($p[0]->url(), '/token'))->count());
    }

    public function test_cancel_shipment_returns_order_to_ready_and_it_can_ship_again(): void
    {
        $c = $this->carrier();
        $order = $this->acceptedOrder($c);
        $this->fakeTorod();
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $label = $order->fresh()->label_path;

        $this->post(route('online-orders.action', [$order, 'cancel-shipment']))->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('ready', $order->status);
        $this->assertNull($order->awb);
        $this->assertNull($order->carrier_ref);
        Storage::disk('local')->assertMissing($label);
        $this->assertStringContainsString('337476432479', last($order->shipment_events)['text']);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/shipments/cancel') && $r['tracking_or_order_id'] === '337476432479');

        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $this->assertSame('out_for_delivery', $order->fresh()->status);
    }

    public function test_cancel_shipment_error_keeps_shipment(): void
    {
        $c = $this->carrier();
        $order = $this->acceptedOrder($c);
        $this->fakeTorod(['*/shipments/cancel' => Http::response(['status' => false, 'code' => 400, 'message' => 'Shipment already picked.'], 400)]);
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();

        $this->post(route('online-orders.action', [$order, 'cancel-shipment']))->assertSessionHasErrors(['awb' => 'طرود: Shipment already picked.']);
        $this->assertSame('337476432479', $order->fresh()->awb);
        $this->assertSame('out_for_delivery', $order->fresh()->status);
    }

    public function test_cancelling_the_order_cancels_the_torod_shipment(): void
    {
        $c = $this->carrier();
        $order = $this->acceptedOrder($c);
        $this->fakeTorod();
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();

        $this->post(route('online-orders.action', [$order, 'cancel']), ['reason' => 'طلب العميل'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertNull($order->awb);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/shipments/cancel'));
    }

    public function test_webhook_updates_status_with_secret_only(): void
    {
        $c = $this->carrier();
        $order = $this->acceptedOrder($c);
        $this->fakeTorod();
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $url = route('shipping.torod-webhook', $c);
        $body = ['order_id' => '79586149', 'tracking_id' => '337476432479', 'status' => 'Delivered', 'date_time' => '2026-12-03 13:00:00',
            'description' => 'Shipment delivered', 'torod_description' => 'Delivered', 'torod_description_ar' => 'تم التوصيل'];

        $this->get($url)->assertOk();
        $this->postJson($url, $body)->assertOk()->assertJson(['matched' => false]);
        $this->postJson($url, $body, ['Authorization' => 'wrong'])->assertOk()->assertJson(['matched' => false]);
        $this->assertSame('created', $order->fresh()->shipment_status);

        $this->postJson($url, $body, ['Authorization' => 'sec-1'])->assertOk()->assertJson(['matched' => true]);
        $this->postJson($url, $body, ['Authorization' => 'sec-1'])->assertOk(); // التكرار لا يضيف حدثًا
        $order->refresh();
        $this->assertSame('delivered', $order->shipment_status);
        $this->assertSame(1, collect($order->shipment_events)->where('text', 'تم التوصيل')->count());
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('تم التوصيل');

        $this->postJson($url, ['tracking_id' => 'OTHER', 'status' => 'Delivered'], ['Authorization' => 'sec-1'])->assertOk()->assertJson(['matched' => false]);
    }

    public function test_status_mapping(): void
    {
        $map = ['READY_FOR_PICKUP' => 'created', 'Pending' => 'created', 'PICKED_UP' => 'picked_up', 'In Transit' => 'in_transit', 'OUT_FOR_DELIVERY' => 'out_for_delivery',
            'Delivered' => 'delivered', 'UNDELIVERED' => 'failed', 'RETURNED_TO_SHIPPER' => 'returned', 'Cancelled' => null];
        foreach ($map as $in => $out) {
            $this->assertSame($out, Torod::status($in), $in);
        }
        $this->assertSame(Torod::normalize('جده'), Torod::normalize('جدة'));
        $this->assertSame(Torod::normalize('الرياض'), Torod::normalize('رياض'));
    }
}
