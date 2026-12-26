<?php

namespace Tests\Feature;

use App\Courier\Shipments;
use App\Models\CashRegister;
use App\Models\CourierMerchantLink;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\ShippingCarrier;
use App\Models\User;
use App\Shipping\LfeenCourier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** تجار شركة الشحن، المرحلة 6 (TAS-3370): مفتاح الربط، وإنشاء الشحنة من طلب متجر التاجر بسعر عقده، ووصول حالتها إلى الطلب، والإلغاء */
class CourierMerchantTest extends TestCase
{
    use RefreshDatabase;

    private User $courier;

    private User $merchant;

    private Party $party;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Http::preventStrayRequests();
        Storage::fake('local');
        $this->signupStore([
            'store_name' => 'شركة السريع للشحن', 'owner_name' => 'ماجد', 'email' => 'ship@courier.test', 'phone' => '0501112255',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1',
            'business_mode' => 'courier', 'business_kind' => 'courier',
        ])->assertSessionHasNoErrors();
        $this->courier = User::where('email', 'ship@courier.test')->firstOrFail();
        $this->party = Party::create(['establishment_id' => $this->courier->establishment_id, 'kind' => 'company', 'name' => 'متجر الورد', 'phone' => '0551110000', 'is_customer' => true]);

        // التاجر: المتجر التجريبي بإضافة الشحن
        $this->merchant = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->merchant->establishment_id, 'branch_id' => $register->branch_id,
            'location_id' => $register->location_id, 'slug' => 'ward-shop', 'name' => 'متجر الورد', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $this->merchant->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 50, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
        $this->actingAs($this->merchant)->put(route('online-stores.addons.update', [$this->store, 'store_shipping']), ['on' => 1])->assertRedirect();
    }

    private function issueKey(): string
    {
        $this->actingAs($this->courier)->post(route('courier.merchants.store'), ['party_id' => $this->party->id, 'is_active' => 1])
            ->assertSessionHasNoErrors()->assertSessionHas('merchant_key');

        return session('merchant_key');
    }

    private function carrier(string $key): ShippingCarrier
    {
        return $this->store->shippingCarriers()->create(['establishment_id' => $this->store->establishment_id, 'code' => LfeenCourier::CODE,
            'base_fee' => 20, 'base_weight' => 1, 'per_kg' => 5, 'item_weight' => 0.5, 'is_active' => true, 'credentials' => ['link_key' => $key]]);
    }

    private function order(ShippingCarrier $c, string $address = 'حي الروضة، شارع الأمير سلطان RRRD2929'): OnlineOrder
    {
        $this->postJson(route('store.order', $this->store->slug), [
            'name' => 'سارة', 'phone' => '0559876543', 'fulfilment' => 'delivery', 'consent' => 1, 'carrier_id' => $c->id,
            'city' => 'جدة', 'address' => $address, 'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        ])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->actingAs($this->merchant)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();

        return $order->fresh();
    }

    public function test_merchant_order_ships_with_the_courier_at_the_contract_price_and_follows_its_status(): void
    {
        $key = $this->issueKey();
        $this->assertStringStartsWith('lfc_', $key);
        $link = CourierMerchantLink::firstOrFail();
        $this->assertSame([hash('sha256', $key), substr($key, -4)], [$link->key_hash, $link->key_hint]);
        // عقد التاجر يغلب القوائم العامة
        $this->actingAs($this->courier)->post(route('courier.rates.store'), ['name' => 'عقد الورد', 'scope' => 'any', 'party_id' => $this->party->id,
            'base_weight' => 5, 'base_price' => 12, 'extra_kg_price' => 1, 'cod_fee' => 3, 'cod_percent' => 0, 'is_active' => 1])->assertSessionHasNoErrors();

        // مفتاح خاطئ: رسالة واضحة ولا شحنة
        $bad = $this->order($this->carrier('lfc_wrong'));
        $this->actingAs($this->merchant)->post(route('online-orders.action', [$bad, 'ship']))->assertSessionHasErrors('awb');
        $this->assertSame(0, Shipment::count());
        ShippingCarrier::where('code', LfeenCourier::CODE)->delete();

        // بلا عنوان وطني: يُطلب من العميل
        $c = $this->carrier($key);
        $noNa = $this->order($c, 'حي الروضة');
        $this->actingAs($this->merchant)->post(route('online-orders.action', [$noNa, 'ship']))->assertSessionHasErrors('awb');

        $order = $this->order($c);
        $this->actingAs($this->merchant)->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $order->refresh();
        $s = Shipment::where('online_order_id', $order->id)->firstOrFail();
        $this->assertSame([$s->number, 'out_for_delivery', 'created'], [$order->awb, $order->status, $order->shipment_status]);
        $this->assertSame([$this->courier->establishment_id, $this->party->id, $order->number, 'RRRD2929', 'door'],
            [$s->establishment_id, $s->party_id, $s->reference, $s->receiver_national_address, $s->method]);
        $this->assertSame((float) $order->total, (float) $s->cod_amount); // الدفع عند الاستلام: الشركة تحصّل قيمة الطلب
        $this->assertSame(15.0, (float) $s->price); // 12 + رسوم التحصيل 3
        $this->assertSame(15.0, (float) $order->shipping_cost);
        $this->assertSame(route('shipment.track', $s->token), $order->trackingUrl());
        $this->assertSame($this->merchant->establishment_id, $link->fresh()->merchant_establishment_id);

        // الحالة تصل الطلب فور تغيّرها لدى الشركة
        Shipments::advance($s, 'picked_up', null, $this->courier);
        Shipments::advance($s, 'at_hub', null, $this->courier);
        $order->refresh();
        $this->assertSame('in_transit', $order->shipment_status);
        $this->assertCount(3, $order->shipment_events);
        $this->assertSame('في مركز الفرز', collect($order->shipment_events)->last()['text']);
        // والتحديث من المتجر يقرأ الحالة من القاعدة نفسها
        $this->actingAs($this->merchant)->post(route('online-orders.action', [$order, 'track']))->assertSessionHasNoErrors();
        $this->assertSame('in_transit', $order->fresh()->shipment_status);

        // في لوحة الشركة: التاجر بمتجره، والشحنات بانتظار الاستلام لكل تاجر
        $this->actingAs($this->courier)->get(route('courier.merchants.index'))->assertOk()->assertSee('متجر الورد')->assertSee('…'.$link->key_hint);
        $this->get(route('courier.shipments.index', ['party' => $this->party->id]))->assertOk()->assertSee($s->number);
        $this->get(route('courier.shipments.index', ['party' => $this->party->id, 'status' => 'created']))->assertOk()->assertDontSee($s->number);

        // المفتاح لا يُستعمل في منشأة أخرى
        $this->assertThrows(fn () => \App\Courier\Merchants::link($key, $this->courier->establishment_id), \App\Shipping\ShippingException::class);
    }

    public function test_merchant_cancels_before_pickup_and_a_new_key_revokes_the_old_one(): void
    {
        $key = $this->issueKey();
        $c = $this->carrier($key);
        $order = $this->order($c);
        $this->actingAs($this->merchant)->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $s = Shipment::where('online_order_id', $order->id)->firstOrFail();
        $this->assertTrue($order->fresh()->awaitingPickup()); // BUG-4592

        $this->post(route('online-orders.action', [$order, 'cancel-shipment']))->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(['ready', null], [$order->status, $order->awb]);
        $this->assertSame(['ready', null, false], [$order->stage(), $order->picked_at, $order->awaitingPickup()]);
        $this->assertSame('cancelled', $s->fresh()->status);

        // إعادة الشحن تنشئ شحنة جديدة، ولا تُلغى بعد استلام الشركة لها
        $this->post(route('online-orders.action', [$order, 'ship']))->assertSessionHasNoErrors();
        $s2 = Shipment::where('online_order_id', $order->id)->where('status', 'created')->firstOrFail();
        $this->assertNotSame($s->id, $s2->id);
        Shipments::advance($s2, 'picked_up');
        $this->post(route('online-orders.action', [$order->fresh(), 'cancel-shipment']))->assertSessionHasErrors('order');

        // مفتاح جديد يبطل القديم
        $link = CourierMerchantLink::firstOrFail();
        $this->actingAs($this->courier)->post(route('courier.merchants.key', $link))->assertSessionHas('merchant_key');
        $this->assertNotSame($key, session('merchant_key'));
        $this->actingAs($this->merchant)->post(route('online-orders.action', [$order->fresh(), 'track']))->assertSessionHasErrors('awb');

        // الإيقاف يمنع الشحن، وربط تاجر آخر لا يُعدَّل من شركة أخرى
        $this->actingAs($this->courier)->put(route('courier.merchants.update', $link), ['is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($link->fresh()->is_active);
        $this->assertContains($this->actingAs($this->merchant)->put(route('courier.merchants.update', $link), ['is_active' => 1])->status(), [403, 404]);
        $this->assertFalse($link->fresh()->is_active);
    }

    public function test_shipment_outside_coverage_is_handed_to_a_partner_with_its_tracking_link(): void
    {
        $this->actingAs($this->courier)->post(route('courier.shipments.store'), [
            'shipment_type_id' => \App\Models\ShipmentType::where(['establishment_id' => $this->courier->establishment_id, 'code' => 'PARCEL'])->value('id'),
            'method' => 'door', 'sender_name' => 'متجر الورد', 'sender_phone' => '0551112233', 'sender_city' => 'الرياض',
            'receiver_name' => 'سارة أحمد', 'receiver_phone' => '0559876543', 'receiver_city' => 'تبوك', 'receiver_national_address' => 'TBKA1234',
            'pieces' => [['weight' => 1]],
        ])->assertSessionHasNoErrors();
        $s = Shipment::latest('id')->firstOrFail();
        $partner = fn (array $d) => $this->actingAs($this->courier)->post(route('courier.shipments.partner', $s), $d);

        $partner(['partner' => 'aramex', 'partner_awb' => '44012345678'])->assertSessionHasErrors('partner'); // قبل الاستلام
        Shipments::advance($s, 'picked_up');
        Shipments::advance($s, 'at_hub');
        $this->get(route('courier.shipments.show', $s))->assertOk()->assertSee('تسليم لشركة شريكة');
        $partner(['partner' => 'test', 'partner_awb' => '44012345678'])->assertSessionHasErrors('partner');
        $partner(['partner' => 'aramex', 'partner_awb' => 'x'])->assertSessionHasErrors('partner_awb');
        $partner(['partner' => 'aramex', 'partner_awb' => '44012345678'])->assertSessionHasNoErrors();

        $s->refresh();
        $this->assertSame(['in_transit', 'aramex', '44012345678'], [$s->status, $s->extra['partner']['code'], $s->extra['partner']['awb']]);
        $this->assertStringContainsString('أرامكس', $s->events()->reorder()->latest('id')->value('note'));
        $partner(['partner' => 'smsa', 'partner_awb' => '1234567'])->assertSessionHasErrors('partner'); // مرة واحدة
        $this->get(route('courier.shipments.show', $s))->assertOk()->assertDontSee('dlg-partner', false)->assertSee('ShipmentNumber=44012345678', false);
        $this->get(route('shipment.track', $s->token))->assertOk()->assertSee('أرامكس')->assertSee('ShipmentNumber=44012345678', false);
    }
}
