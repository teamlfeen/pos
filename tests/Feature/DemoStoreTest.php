<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\Product;
use App\Models\StoreWalletEntry;
use App\Models\User;
use App\Payments\BnplSimulator;
use App\Platform\DemoAccounts;
use App\Platform\DemoStores;
use App\Platform\PaymentEnv;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** المنشأة التجريبية من لوحة المنصة (TAS-3043): دفع بوضع التجربة على الإنتاج، خارج المحفظة والتسويات والإحصاءات، وتُحوَّل أو تُحذف */
class DemoStoreTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware([ThrottleRequests::class, PreventRequestForgery::class]);
        $this->admin = PlatformAdmin::query()->firstOrFail();
        // خادم الإنتاج بحساب HyperPay حقيقي ومفاتيح تابي وتمارا: لا يصل أي طلب إلى المزودين من المنشأة التجريبية
        $this->app['env'] = 'production';
        config(['platform.sandbox' => false, 'hyperpay.mode' => 'live', 'hyperpay.token' => 'live-token', 'hyperpay.entities' => ['mada' => 'E1', 'card' => 'E2', 'applepay' => 'E3', 'default' => 'E2']]);
        Http::preventStrayRequests();
    }

    private function createDemo(string $name = 'متجر العرض'): Establishment
    {
        $this->actingAs($this->admin, 'platform')->post(route('admin.stores.store'), [
            'store_name' => $name, 'owner_name' => 'مالك العرض', 'email' => 'demo-owner@example.test', 'password' => 'Secret#12345',
            'plan_id' => Plan::query()->value('id'), 'cycle' => 'monthly', 'trial_days' => 0, 'business_mode' => 'retail', 'demo' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        return Establishment::where('name', $name)->sole();
    }

    private function product(OnlineStore $store): Product
    {
        $p = Product::create(['establishment_id' => $store->establishment_id, 'name' => 'قميص العرض', 'type' => 'stock', 'unit' => 'pcs', 'price' => 100, 'cost' => 40, 'sku' => 'DEMO-1', 'is_active' => true]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $store->location_id, 'product_id' => $p->id], ['quantity' => 50]);

        return $p;
    }

    private function order(OnlineStore $store, string $payment): OnlineOrder
    {
        $this->postJson(route('store.order', $store->slug), [
            'name' => 'عميل تجريبي', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $payment,
            'items' => [['product_id' => $this->product($store)->id, 'quantity' => 2]],
        ])->assertCreated();

        return OnlineOrder::latest('id')->first();
    }

    public function test_the_admin_creates_a_demo_store_with_its_chosen_name_and_payments_ready_in_test_mode(): void
    {
        $est = $this->createDemo('معرض لفين التجريبي');
        $this->assertTrue($est->is_demo);
        $this->assertSame('test', PaymentEnv::kind($est));
        $this->assertSame('active', $est->subscription->state());
        $this->assertNull($est->subscription->ends_at);

        $store = OnlineStore::where('establishment_id', $est->id)->sole();
        $this->assertSame('معرض لفين التجريبي', $store->name);
        $this->assertNull($store->payments_status); // لا ينتظر اعتماد المنصة
        $payments = app(StorePayments::class);
        $this->assertSame(['card', 'tabby', 'tamara'], $payments->methods($store));
        $this->assertSame('simulator', $payments->gateway($store)->mode());
        $this->assertTrue($payments->bnpl($store, 'tamara')->simulated());

        // يظهر في نطاق «التجربة» بشارته، ولا يظهر في «الإنتاج» الافتراضي (TAS-3877)
        $this->get(route('admin.stores.index'))->assertOk()->assertDontSee('data-demo-badge', false);
        $this->withCookie(\App\Platform\StoreScope::COOKIE, 'demo')->get(route('admin.stores.index'))->assertOk()->assertSee('data-demo-badge', false);
        $this->get(route('admin.stores.show', $est))->assertOk()->assertSee('data-demo-store', false)->assertSee('data-pe-demo', false)->assertDontSee('data-pe-form', false);
        $this->put(route('admin.stores.payment-env', $est), ['kind' => 'live'])->assertNotFound();
        $owner = User::where('establishment_id', $est->id)->where('role', 'owner')->sole();
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('data-demo-bar', false);
    }

    public function test_a_demo_card_payment_runs_on_the_simulator_and_stays_out_of_the_wallet_and_settlements(): void
    {
        $store = OnlineStore::where('establishment_id', $this->createDemo()->id)->sole();
        $order = $this->order($store, 'card');
        $this->get(route('store.pay', $order->public_token))->assertOk()->assertSee('data-demo-pay', false);
        $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'mada'])->assertOk();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertSame('test', $p->mode);

        $this->get(route('store.link', $p->link_token))->assertOk()->assertSee('/payments/simulator/widget/'.$p->checkout_id, false)->assertSee('data-demo-pay', false);
        $this->get('/payments/simulator/widget/'.$p->checkout_id)->assertOk();
        $this->postJson('/payments/simulator/'.$p->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->getJson(route('api.payments.verify', $p->link_token))->assertOk()->assertJson(['isSuccessful' => true, 'paymentStatus' => 'Paid']);

        $this->assertSame('new', $order->fresh()->status);
        $this->assertEquals(0, (float) $p->fresh()->fee);
        $this->assertSame(0, StoreWalletEntry::where('establishment_id', $store->establishment_id)->count());
        // تسويات المزودين تقرأ دفعات المنصة (mode=platform) وحدها
        $this->assertSame(0, OnlinePayment::where('establishment_id', $store->establishment_id)->where('mode', 'platform')->count());
        // صفحات المحاكي على الإنتاج لجلسات المحاكي وحدها
        $this->get('/payments/simulator/widget/unknownCheckout123')->assertNotFound();
        $this->get('/o/sim/sim-tabby-abcdefghijklmnop')->assertNotFound();
    }

    public function test_tamara_in_a_demo_store_runs_on_its_simulator(): void
    {
        $store = OnlineStore::where('establishment_id', $this->createDemo()->id)->sole();
        $order = $this->order($store, 'tamara');
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertSame('test', $p->mode);
        $id = $p->gateway_id;
        $this->get(route('store.pay.simulate', $id))->assertOk();
        $this->post(route('store.pay.decide', $id), ['approve' => 1])->assertRedirect(route('store.pay.simulate.verify', $id));
        $back = $this->post(route('store.pay.simulate.check', $id), ['action' => 'verify', 'code' => BnplSimulator::find($id)['otp']])->headers->get('Location');
        $this->get($back);

        $this->assertSame('paid', $p->fresh()->status);
        $this->assertSame(0, StoreWalletEntry::where('establishment_id', $store->establishment_id)->count());
    }

    public function test_platform_statistics_do_not_count_a_demo_store(): void
    {
        $total = fn () => $this->actingAs($this->admin, 'platform')->get(route('admin.dashboard'))->assertOk()->viewData('total');
        $before = $total();
        $est = $this->createDemo('منشأة لا تُحسب');
        $this->assertSame($before, $total());
        $this->actingAs($this->admin, 'platform')->get(route('admin.dashboard'))->assertDontSee('منشأة لا تُحسب');
        $this->assertTrue(Establishment::real()->whereKey($est->id)->doesntExist());
    }

    public function test_the_admin_converts_a_demo_store_to_a_real_one(): void
    {
        $est = $this->createDemo();
        $store = OnlineStore::where('establishment_id', $est->id)->sole();
        $this->post(route('admin.stores.demo-real', $est))->assertRedirect(route('admin.stores.show', $est));

        $est->refresh();
        $this->assertFalse($est->is_demo);
        $this->assertSame('live', PaymentEnv::kind($est));
        $this->assertSame('pending', $est->subscription->state());
        $store->refresh();
        $payments = app(StorePayments::class);
        $this->assertSame('live', $payments->gateway($store)->mode());
        $this->assertSame([], $payments->methods($store)); // يعمل حين تكتمل بياناته كأي متجر حقيقي (TAS-3500)
        $this->post(route('admin.stores.demo-real', $est))->assertNotFound();
        $this->assertTrue(Establishment::real()->whereKey($est->id)->exists());
    }

    public function test_the_admin_deletes_a_demo_store_with_all_its_data_and_only_a_demo_one(): void
    {
        $est = $this->createDemo('للحذف');
        $store = OnlineStore::where('establishment_id', $est->id)->sole();
        $order = $this->order($store, 'card');
        $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'mada'])->assertOk();
        $userIds = User::where('establishment_id', $est->id)->pluck('id');

        $this->delete(route('admin.stores.destroy', $est), ['confirm' => 'اسم آخر'])->assertSessionHasErrors('confirm');
        $this->delete(route('admin.stores.destroy', $est), ['confirm' => 'للحذف'])->assertRedirect(route('admin.stores.index'));

        $this->assertNull(Establishment::withTrashed()->find($est->id));
        $this->assertSame(0, User::whereIn('id', $userIds)->count());
        $this->assertSame(0, OnlineStore::where('establishment_id', $est->id)->count());
        $this->assertSame(0, OnlinePayment::where('establishment_id', $est->id)->count());
        $this->assertSame(0, Product::where('establishment_id', $est->id)->count());

        $real = Establishment::real()->firstOrFail();
        $this->delete(route('admin.stores.destroy', $real), ['confirm' => $real->name])->assertNotFound();
        $this->assertNotNull($real->fresh());
    }

    /** منشأة مليئة بالبيانات (أصناف بصور ورصيد، وعملاء، ومبيعات في وردية مفتوحة، ومتجر منشور) تُحذف كاملة دون أن تمس غيرها */
    public function test_deleting_a_demo_store_full_of_data_leaves_other_stores_untouched(): void
    {
        Storage::fake('local');
        $this->app['env'] = 'testing';
        app(DemoAccounts::class)->create('supermarket', 'Secret#12345');
        $est = User::where('email', DemoAccounts::email('supermarket'))->firstOrFail()->establishment;
        $this->assertGreaterThan(0, DB::table('invoices')->where('establishment_id', $est->id)->count());
        $est->forceFill(['is_demo' => true])->save();
        $others = fn () => [DB::table('establishments')->count() - 1, DB::table('invoices')->where('establishment_id', '!=', $est->id)->count(), DB::table('users')->where('establishment_id', '!=', $est->id)->count(), DB::table('invoice_items')->count() - DB::table('invoice_items')->whereIn('invoice_id', DB::table('invoices')->where('establishment_id', $est->id)->select('id'))->count()];
        $before = $others();

        DemoStores::destroy($est);

        $this->assertNull(Establishment::withTrashed()->find($est->id));
        $this->assertSame(0, DB::table('invoices')->where('establishment_id', $est->id)->count());
        $this->assertSame(0, User::where('email', DemoAccounts::email('supermarket'))->count());
        $this->assertSame([$before[0], $before[1], $before[2], $before[3]], [DB::table('establishments')->count(), ...array_slice($others(), 1)]);
    }
}
