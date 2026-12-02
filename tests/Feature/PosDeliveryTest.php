<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\Product;
use App\Models\ShippingCarrier;
use App\Models\User;
use App\Services\OnlineOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** عنوان التوصيل ومنفذه في نافذة الدفع (TAS-2911) */
class PosDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $product;

    private Party $customer;

    private PartyAddress $home;

    private PartyAddress $work;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereHas('branch', fn ($b) => $b->where('establishment_id', $this->owner->establishment_id))->firstOrFail();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')
            ->whereNull('parent_id')->where('has_variants', false)->where('track_serials', false)->where('is_active', true)->doesntHave('components')->orderBy('id')->firstOrFail();
        DB::table('stock_levels')->where('product_id', $this->product->id)->delete();
        DB::table('stock_levels')->insert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id, 'quantity' => 10, 'reorder_level' => 0]);
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'C-DLV', 'name' => 'منى السالم', 'phone' => '0551112266', 'is_customer' => true]);
        $this->home = PartyAddress::create(['party_id' => $this->customer->id, 'kind' => 'address', 'label' => 'المنزل', 'city' => 'الرياض', 'district' => 'الملقا', 'is_default' => true]);
        $this->work = PartyAddress::create(['party_id' => $this->customer->id, 'kind' => 'address', 'label' => 'العمل', 'city' => 'الرياض', 'district' => 'العليا', 'contact_name' => 'منى', 'phone' => '0551113377']);
    }

    private function sell(array $delivery, array $more = [])
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'fulfilment' => 'delivery']], 'payments' => [['method' => 'cash', 'amount' => 100000]],
            'delivery' => $delivery,
        ] + $more);
    }

    private function driver(): User
    {
        return OnlineOrderService::drivers($this->owner->establishment_id, (int) $this->register->branch_id)->first()
            ?? $this->fail('السيدر بلا مندوب في فرع الصندوق');
    }

    private function carrier(): ShippingCarrier
    {
        $est = $this->owner->establishment;
        $store = OnlineStore::where('establishment_id', $est->id)->first()
            ?? OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id, 'name' => 'المتجر', 'slug' => 'shop-'.$est->id, 'is_active' => true]);

        return $store->shippingCarriers()->create(['establishment_id' => $est->id, 'code' => 'smsa', 'label' => 'سمسا', 'base_fee' => 20, 'test_mode' => true, 'is_active' => true]);
    }

    public function test_chosen_address_and_store_driver_are_saved_and_printed(): void
    {
        $driver = $this->driver();
        $this->sell(['address_id' => $this->work->public_id, 'channel' => 'driver', 'driver_id' => $driver->id, 'notes' => 'الدور الثالث'])->assertCreated();

        $invoice = Invoice::latest('id')->first();
        $d = $invoice->meta['delivery'];
        $this->assertSame($this->work->public_id, $d['address_id']);
        $this->assertSame('العمل', $d['label']);
        $this->assertStringContainsString('العليا', $d['address']);
        $this->assertSame('0551113377', $d['phone']);
        $this->assertSame(['driver', $driver->id, $driver->name], [$d['channel'], $d['driver_id'], $d['driver']]);

        $this->actingAs($this->owner)->get(route('invoices.release-slip', [$invoice, 'format' => 'a4']))->assertOk()
            ->assertSee('العليا')->assertSee('مندوب المحل — '.$driver->name)->assertSee('الدور الثالث');
        $this->actingAs($this->owner)->get(route('invoices.release-slip', [$invoice, 'format' => 'thermal']))->assertOk()->assertSee('مندوب المحل — '.$driver->name);
        $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->assertSee('Deliver to')->assertSee('العليا');
        $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'thermal']))->assertOk()->assertSee('المنفذ');
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee('منفذ التوصيل')->assertSee('العمل');
    }

    public function test_carrier_and_later_channels_and_default_address_fallback(): void
    {
        $carrier = $this->carrier();
        $this->sell(['channel' => 'carrier', 'carrier_id' => $carrier->id])->assertCreated();
        $d = Invoice::latest('id')->first()->meta['delivery'];
        $this->assertSame([$this->home->public_id, 'carrier', 'سمسا'], [$d['address_id'], $d['channel'], $d['carrier']]); // بلا اختيار: العنوان الافتراضي

        $this->sell(['address_id' => $this->home->public_id, 'channel' => 'pending'])->assertCreated();
        $this->assertSame('pending', Invoice::latest('id')->first()->meta['delivery']['channel']);
    }

    public function test_address_driver_and_carrier_must_belong_to_the_customer_and_store(): void
    {
        $other = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'C-OTH', 'name' => 'آخر', 'is_customer' => true]);
        $foreign = PartyAddress::create(['party_id' => $other->id, 'kind' => 'address', 'label' => 'بيته', 'city' => 'جدة']);
        $this->sell(['address_id' => $foreign->public_id])->assertUnprocessable()->assertJsonValidationErrors('delivery.address_id');

        $this->sell(['channel' => 'driver'])->assertUnprocessable()->assertJsonValidationErrors('delivery.driver_id');
        $this->sell(['channel' => 'driver', 'driver_id' => $this->owner->id])->assertUnprocessable()->assertJsonValidationErrors('delivery.driver_id'); // المالك ليس مندوبًا
        $carrier = $this->carrier();
        $carrier->update(['is_active' => false]);
        $this->sell(['channel' => 'carrier', 'carrier_id' => $carrier->id])->assertUnprocessable()->assertJsonValidationErrors('delivery.carrier_id');
        $this->sell(['channel' => 'plane'])->assertUnprocessable()->assertJsonValidationErrors('delivery.channel');
        $this->assertSame(0, Invoice::where('party_id', $this->customer->id)->count());
    }

    public function test_delivery_fee_line_is_part_of_the_invoice(): void
    {
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('"sku":"DELIVERY"', false)->assertSee('qShip', false);
        $fee = OnlineOrderService::deliveryProduct($this->owner->establishment_id);
        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'fulfilment' => 'delivery'], ['product_id' => $fee->id, 'quantity' => 1, 'price' => 25]],
            'payments' => [['method' => 'cash', 'amount' => 100000]], 'delivery' => ['channel' => 'pending', 'fee' => 25],
        ])->assertCreated();
        $invoice = Invoice::with('items')->latest('id')->first();
        $this->assertEquals(25, (float) $invoice->meta['delivery']['fee']);
        $this->assertEquals(25, (float) $invoice->items->firstWhere('product_id', $fee->id)->line_total); // شامل الضريبة
    }

    public function test_addresses_are_listed_and_added_from_the_pos(): void
    {
        $this->actingAs($this->owner)->getJson(route('pos.addresses', ['party' => $this->customer->id]))->assertOk()
            ->assertJsonCount(2, 'addresses')->assertJsonPath('addresses.0.label', 'المنزل')->assertJsonPath('addresses.0.default', true);

        $this->actingAs($this->owner)->postJson(route('pos.addresses.store', ['party' => $this->customer->id]), ['label' => 'الاستراحة', 'city' => 'الرياض', 'district' => 'الرمال', 'phone' => '0559998877'])
            ->assertCreated()->assertJsonPath('address.label', 'الاستراحة')->assertJsonPath('address.default', false);
        $this->assertSame(3, $this->customer->deliveryAddresses()->count());
        $this->actingAs($this->owner)->postJson(route('pos.addresses.store', ['party' => $this->customer->id]), ['label' => '', 'phone' => '123'])
            ->assertUnprocessable()->assertJsonValidationErrors(['label', 'phone']);

        // أول عنوان للعميل يصير افتراضيًا، وعميل منشأة أخرى غير موجود
        $bare = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'C-NEW', 'name' => 'جديد', 'is_customer' => true]);
        $this->actingAs($this->owner)->postJson(route('pos.addresses.store', ['party' => $bare->id]), ['label' => 'المنزل', 'city' => 'الدمام'])->assertCreated()->assertJsonPath('address.default', true);
        $foreign = Party::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($foreign) {
            $this->actingAs($this->owner)->getJson(route('pos.addresses', ['party' => $foreign->id]))->assertNotFound();
        }
    }
}
