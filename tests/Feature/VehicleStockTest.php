<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\User;
use App\Models\VehicleLead;
use App\Services\OnlineOrderService;
use App\Services\StockService;
use App\Support\Alerts;
use App\Support\Vehicles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** معرض السيارات، الجزء الثاني (TAS-2931): التوفر حسب الفرع برقم الهيكل، والحجز بالعربون، وطلبات تجربة القيادة والتمويل والنقل */
class VehicleStockTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private OnlineStore $store;

    private CashRegister $register;

    private Product $car;

    private Location $other;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null]]);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->est->update(['addons' => ['online_store', 'vehicles', 'deposits', 'serials']]);
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->est->id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'cars', 'name' => 'معرض الريادة', 'is_active' => true, 'pickup' => true, 'phone' => '0551234567']);
        // فرع ثانٍ بمعرضه
        $b2 = Branch::where('establishment_id', $this->est->id)->where('id', '!=', $this->register->branch_id)->first()
            ?? Branch::create(['establishment_id' => $this->est->id, 'code' => 'JED', 'name' => 'فرع جدة']);
        $this->other = Location::where('branch_id', $b2->id)->first() ?? Location::create(['branch_id' => $b2->id, 'type' => 'showroom', 'code' => 'JS', 'name' => 'معرض جدة']);
        $mk = fn ($extra) => Product::withTemplates()->create(array_replace(['establishment_id' => $this->est->id, 'price' => 100000, 'tax_rate_id' => null, 'vat_rate' => 0, 'type' => 'stock', 'is_active' => true, 'track_serials' => true], $extra));
        $this->car = $mk(['sku' => 'SHINE', 'name' => 'دونج فينج شاين 2026', 'has_variants' => true, 'vehicle' => ['condition' => 'new'],
            'variant_options' => [['name' => 'اللون', 'values' => ['أبيض', 'أحمر']], ['name' => 'الفئة', 'values' => ['Standard']]]]);
        foreach ([['أبيض', 90000], ['أحمر', 90000]] as $i => [$c, $price]) {
            $mk(['sku' => 'SHINE-'.$i, 'name' => "شاين — {$c}", 'parent_id' => $this->car->id, 'price' => $price, 'variant_values' => ['اللون' => $c, 'الفئة' => 'Standard']]);
        }
        // أبيض: رقمان في فرع المتجر، وأحمر: رقم في الفرع الثاني
        $this->receive($this->variant('أبيض'), $this->register->location_id, ['VIN-W1', 'VIN-W2']);
        $this->receive($this->variant('أحمر'), $this->other->id, ['VIN-R1']);
    }

    private function variant(string $colour): Product
    {
        return Product::where('parent_id', $this->car->id)->get()->first(fn ($v) => $v->variant_values['اللون'] === $colour);
    }

    private function receive(Product $p, int $location, array $serials): void
    {
        app(StockService::class)->move($location, $p, count($serials), 'adjustment', null, $this->owner, 80000, false, ['serials' => $serials]);
    }

    private function onlinePayments(): void
    {
        $this->store->update(['addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
    }

    private function place(Product $p, ?string $payment = null)
    {
        return $this->postJson(route('store.order', $this->store->slug), array_filter([
            'name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $payment,
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
        ]));
    }

    public function test_availability_by_branch_in_the_dashboard_and_the_store(): void
    {
        $white = $this->variant('أبيض');
        $red = $this->variant('أحمر');
        $avail = Vehicles::availability($this->car->fresh());
        $this->assertSame(2, $avail[$white->id][$this->register->branch_id]['a']);
        $this->assertSame(1, $avail[$red->id][$this->other->branch_id]['a']);
        $this->assertArrayNotHasKey($this->register->branch_id, $avail[$red->id]);

        $this->actingAs($this->owner)->get(route('vehicles.show', $this->car))->assertOk()
            ->assertSee('المخزون والفروع')->assertSee('data-stock-grid', false)->assertSee('VIN-W1')->assertSee('VIN-R1')->assertDontSee('رقم الهيكل غير مفعّل');

        $this->get(route('store.product', [$this->store->slug, $this->car->public_id]))->assertOk()->assertSee('data-veh-stock', false)->assertSee('التوفر في الفروع')->assertSee('vlDlg', false);
    }

    public function test_tracking_the_chassis_number_can_be_switched_on_for_all_variants(): void
    {
        Product::where('parent_id', $this->car->id)->update(['track_serials' => false]);
        $this->actingAs($this->owner)->get(route('vehicles.show', $this->car))->assertSee('رقم الهيكل غير مفعّل');
        $this->actingAs($this->owner)->post(route('vehicles.track', $this->car))->assertRedirect();
        $this->assertSame(0, Product::where('parent_id', $this->car->id)->where('track_serials', false)->count());
    }

    public function test_paying_the_deposit_reserves_a_chassis_number_until_the_order_is_cancelled(): void
    {
        $this->onlinePayments();
        $white = $this->variant('أبيض');
        $quote = $this->postJson(route('store.quote', $this->store->slug), ['items' => [['product_id' => $white->id, 'quantity' => 1]], 'payment' => 'card'])->assertOk();
        $this->assertEquals(2000, $quote->json('preorder.pay_now'));

        $this->place($white, 'card')->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertSame('pending_payment', $order->status);
        $this->assertEquals(2000, (float) $order->pay_amount);
        $held = SerialNumber::where('reserved_order_id', $order->id)->sole();
        $this->assertSame('VIN-W1', $held->serial);
        $this->assertTrue($held->isReserved());
        // قبل الدفع: الحجز مهلة الدفع فقط، لا مدة العربون (BUG-4373)
        $this->assertTrue($held->reserved_until->between(now()->addMinutes(\App\Services\StorePayments::EXPIRE_MINUTES - 1), now()->addMinutes(\App\Services\StorePayments::EXPIRE_MINUTES + 1)));

        // المحجوزة لا تظهر متاحة، والرقم الثاني يُحجز لطلب آخر، ثم لا يبقى شيء
        $this->assertSame(1, Vehicles::availability($this->car->fresh())[$white->id][$this->register->branch_id]['a']);
        $this->place($white, 'card')->assertCreated();
        $this->place($white, 'card')->assertStatus(422)->assertJsonValidationErrors('items');

        // دفع العربون يمدّد الحجز من وقت الدفع، ثم الإلغاء يفكه
        $held->update(['reserved_until' => now()->addHour()]);
        $this->confirmCard($order);
        $p = \App\Models\OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertEquals(2000, (float) $p->amount);
        $this->postJson('/payments/simulator/'.$p->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.pay.result', [$order->public_token, $p->public_id]));
        $this->assertSame('new', $order->fresh()->status);
        $this->assertTrue($held->fresh()->reserved_until->greaterThan(now()->addDays(2)));
        app(OnlineOrderService::class)->cancel($order->fresh(), 'تغيّر رأي العميل', $this->owner);
        $this->assertNull($held->fresh()->reserved_order_id);
        $this->assertSame(1, Vehicles::availability($this->car->fresh())[$white->id][$this->register->branch_id]['a']);
    }

    public function test_a_car_sold_by_deposit_offers_no_full_price_instalments(): void
    {
        $this->store->update(['addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $proof = \App\Services\ProductProof::for($this->store->fresh(), [$this->car->id]);
        $this->assertSame([], $proof['bnpl']);
        // صفحة المنتج تمرر متغيراته
        $this->assertSame([], \App\Services\ProductProof::for($this->store->fresh(), [$this->variant('أبيض')->id])['bnpl']);
        // بلا عربون: التقسيط على السعر كما في بقية المنتجات
        $this->assertSame(['tabby', 'tamara'], $this->withoutDeposit());
    }

    private function withoutDeposit(): array
    {
        $s = Vehicles::settings($this->est);
        $s['deposit']['on'] = false;
        $this->est->update(['settings' => array_replace($this->est->settings ?? [], ['vehicles' => $s])]);

        return \App\Services\ProductProof::for($this->store->fresh(), [$this->variant('أبيض')->id])['bnpl'];
    }

    public function test_an_unpaid_deposit_order_frees_the_car_and_a_late_payment_reserves_it_again(): void
    {
        $this->onlinePayments();
        $white = $this->variant('أبيض');
        $this->place($white, 'card')->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->confirmCard($order);
        $this->assertSame(1, SerialNumber::where('reserved_order_id', $order->id)->count());

        // العميل ترك الدفع: تُغلق المتابعة الطلب «لم يكتمل الدفع» ويُفك الحجز
        $this->travel(\App\Services\StorePayments::EXPIRE_MINUTES + 1)->minutes();
        app(\App\Services\StorePayments::class)->reconcile();
        $this->assertSame('unpaid', $order->fresh()->status);
        $this->assertSame(0, SerialNumber::where('reserved_order_id', $order->id)->count());
        $this->assertSame(2, Vehicles::availability($this->car->fresh())[$white->id][$this->register->branch_id]['a']);

        // دفعة وصلت متأخرة: يعود الطلب ويُحجز له رقم متاح مدة العربون
        $p = \App\Models\OnlinePayment::where('online_order_id', $order->id)->sole();
        $p->update(['status' => 'initiated']);
        $this->postJson('/payments/simulator/'.$p->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.pay.result', [$order->public_token, $p->public_id]));
        $this->assertSame('new', $order->fresh()->status);
        $held = SerialNumber::where('reserved_order_id', $order->id)->sole();
        $this->assertTrue($held->reserved_until->greaterThan(now()->addDays(2)));
    }

    public function test_a_car_in_another_branch_is_reserved_there_and_an_expired_hold_frees_it(): void
    {
        $red = $this->variant('أحمر');
        $this->place($red)->assertCreated(); // بلا دفع إلكتروني: يُحجز الرقم ويُحصَّل العربون في المعرض
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertNull($order->pay_amount);
        $s = SerialNumber::where('serial', 'VIN-R1')->sole();
        $this->assertSame($order->id, $s->reserved_order_id);

        $s->update(['reserved_until' => now()->subMinute()]);
        $this->assertFalse($s->fresh()->isReserved());
        $this->place($red)->assertCreated();
        $this->assertSame(OnlineOrder::latest('id')->value('id'), $s->fresh()->reserved_order_id);
    }

    public function test_the_invoice_sells_the_reserved_chassis_and_other_sales_skip_it(): void
    {
        $white = $this->variant('أبيض');
        $this->place($white)->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        // يحجز VIN-W1، ونجعل VIN-W2 هو المحجوز لنتأكد أن الفاتورة تبيع المحجوز لا الأقدم
        SerialNumber::where('serial', 'VIN-W1')->update(['reserved_order_id' => null, 'reserved_until' => null]);
        SerialNumber::where('serial', 'VIN-W2')->update(['reserved_order_id' => $order->id, 'reserved_until' => now()->addDays(3)]);

        $this->actingAs($this->owner)->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id,
            'payments' => [['method' => 'cash', 'amount' => 90000]]])->assertCreated();
        $invoice = Invoice::where('online_order_id', $order->id)->sole();
        $w2 = SerialNumber::where('serial', 'VIN-W2')->sole();
        $this->assertSame(['sold', $invoice->id, null], [$w2->status, $w2->invoice_id, $w2->reserved_order_id]);
        $this->assertSame('in_stock', SerialNumber::where('serial', 'VIN-W1')->value('status'));

        // بيع آخر بلا رقم محدد لا يأخذ سيارة محجوزة لغيره ما دام غيرها متاحًا
        $this->place($white)->assertCreated();
        $o2 = OnlineOrder::latest('id')->firstOrFail();
        $this->assertSame($o2->id, SerialNumber::where('serial', 'VIN-W1')->value('reserved_order_id'));
    }

    public function test_test_drive_finance_and_transfer_requests_reach_the_dashboard(): void
    {
        $white = $this->variant('أبيض');
        $url = route('store.vehicle-lead', $this->store->slug);
        $this->postJson($url, ['kind' => 'test_drive', 'product_id' => $white->id, 'name' => 'خالد', 'phone' => '0551234000', 'preferred_on' => now()->addDays(2)->toDateString(), 'preferred_time' => 'evening'])->assertCreated();
        // الطلب نفسه في اليوم نفسه لا يتكرر
        $this->postJson($url, ['kind' => 'test_drive', 'product_id' => $white->id, 'name' => 'خالد', 'phone' => '+966551234000'])->assertOk();
        $this->assertSame(1, VehicleLead::where('kind', 'test_drive')->count());

        $this->postJson($url, ['kind' => 'finance', 'product_id' => $white->id, 'name' => 'منى', 'phone' => '0559876543', 'provider' => 0, 'down' => 20, 'term' => 60, 'salary' => 15000, 'employer' => 'أرامكو'])->assertCreated();
        $f = VehicleLead::where('kind', 'finance')->sole();
        $this->assertSame([$this->car->id, $white->id], [$f->product_id, $f->variant_id]);
        $this->assertEquals(Vehicles::monthly(90000, 18000, 3.75, 60), $f->details['monthly']);
        $this->assertSame('مصرف الراجحي', $f->details['provider']);

        $this->postJson($url, ['kind' => 'transfer', 'product_id' => $this->variant('أحمر')->id, 'name' => 'سعد', 'phone' => '0551110000'])->assertStatus(422)->assertJsonValidationErrors('branch_id');
        $this->postJson($url, ['kind' => 'transfer', 'product_id' => $this->variant('أحمر')->id, 'branch_id' => $this->register->branch_id, 'name' => 'سعد', 'phone' => '0551110000'])->assertCreated();
        $this->postJson($url, ['kind' => 'test_drive', 'product_id' => $white->id, 'name' => 'x', 'phone' => '12345'])->assertStatus(422)->assertJsonValidationErrors('phone');
        // صنف ليس سيارة
        $plain = Product::where('establishment_id', $this->est->id)->whereNull('vehicle')->whereNull('parent_id')->where('is_active', true)->where('has_variants', false)->firstOrFail();
        $this->postJson($url, ['kind' => 'test_drive', 'product_id' => $plain->id, 'name' => 'x', 'phone' => '0551110001'])->assertNotFound();

        Alerts::forget($this->owner);
        $this->assertContains('vehicle_leads', array_column(Alerts::for($this->owner), 'key'));
        $this->actingAs($this->owner)->get(route('vehicles.leads'))->assertOk()->assertSee('خالد')->assertSee('منى')->assertSee('أرامكو')->assertSee('سعد');
        $lead = VehicleLead::where('kind', 'test_drive')->sole();
        $this->actingAs($this->owner)->put(route('vehicles.leads.update', $lead), ['status' => 'scheduled', 'preferred_on' => now()->addDays(3)->toDateString(), 'staff_note' => 'بعد العصر'])->assertRedirect();
        $this->assertSame(['scheduled', 'بعد العصر', $this->owner->id], [$lead->fresh()->status, $lead->fresh()->staff_note, $lead->fresh()->handled_by]);
        $this->actingAs($this->owner)->get(route('vehicles.leads', ['tab' => 'done']))->assertOk()->assertDontSee('بعد العصر');

        // تجربة القيادة موقوفة: لا يُقبل الطلب
        $this->est->update(['settings' => ['vehicles' => ['test_drive' => false]]]);
        $this->postJson($url, ['kind' => 'test_drive', 'product_id' => $white->id, 'name' => 'x', 'phone' => '0551110002'])->assertNotFound();
    }

    public function test_settings_save_the_availability_options(): void
    {
        $base = ['down' => 20, 'deposit_type' => 'amount', 'deposit_value' => 2000, 'hold_days' => 3, 'refund' => 'full', 'deposit_on' => 1, 'finance_on' => 1, 'test_drive' => 1];
        $this->actingAs($this->owner)->put(route('vehicles.settings.sales'), $base + ['stock_transfer' => 'يومان', 'stock_order' => 'شهر', 'stock_counts' => 0, 'stock_transfer_on' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['transfer' => 'يومان', 'order' => 'شهر', 'counts' => false, 'transfer_on' => true], Vehicles::settings($this->est->fresh())['stock']);
        $this->actingAs($this->owner)->get(route('vehicles.settings'))->assertOk()->assertSee('data-stock-settings', false)->assertSee('يومان');
    }
}
