<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StoreBanner;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** الشراء المسبق ونوع البنر (TAS-2878) */
class PreorderTest extends TestCase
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
        Storage::fake('local');
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null]]);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        \App\Services\MessageCredits::move($this->owner->establishment_id, 'grant', 10); // رسائل العملاء الثانوية من رصيد المنشأة (TAS-2883)
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'pre-shop', 'name' => 'متجر المسبق', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'addons' => ['store_coupons']]); // بلا دفع إلكتروني حتى يُفعَّل
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->where('is_active', true)->orderBy('id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        // لا رصيد: المسبق لا يحتاج مخزونًا
        DB::table('stock_levels')->where('product_id', $this->product->id)->update(['quantity' => 0]);
    }

    private function preorder(array $over = []): void
    {
        $this->product->update($over + ['preorder' => true, 'preorder_eta' => now()->addDays(20)->toDateString(), 'preorder_pay' => 'later', 'preorder_deposit' => null, 'preorder_limit' => null]);
    }

    private function onlinePayments(): void
    {
        $this->store->update(['addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
    }

    private function place(int $qty = 1, ?string $payment = null)
    {
        return $this->postJson(route('store.order', $this->store->slug), array_filter([
            'name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $payment,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
        ]));
    }

    public function test_product_form_saves_preorder_settings(): void
    {
        $values = collect($this->product->formValues())->except(['units', 'branch_prices', 'gallery', 'modifier_groups', 'menu_tags'])->filter(fn ($v) => ! is_array($v))->all();
        $this->actingAs($this->owner)->put(route('products.update', $this->product), [...$values, 'store_form' => 1, 'barcodes' => '',
            'preorder' => 1, 'preorder_eta' => '2027-01-15', 'preorder_pay' => 'deposit', 'preorder_deposit' => 30, 'preorder_limit' => 50,
            'seo_title' => ' عنوان البحث ', 'seo_description' => ''])->assertSessionHasNoErrors();
        $p = $this->product->fresh();
        $this->assertSame(['عنوان البحث', null], [$p->seo_title, $p->seo_description]); // حقول محركات البحث في القسم نفسه (TAS-3778)
        $this->assertSame('عنوان البحث', $p->formValues()['seo_title']);
        $this->assertTrue($p->preorder);
        $this->assertSame('2027-01-15', $p->preorder_eta->toDateString());
        $this->assertSame(['deposit', 30, 50.0], [$p->preorder_pay, $p->preorder_deposit, $p->preorder_limit]);

        // العربون بلا نسبة مرفوض
        $this->actingAs($this->owner)->put(route('products.update', $this->product), [...$values, 'store_form' => 1, 'barcodes' => '', 'preorder' => 1, 'preorder_pay' => 'deposit', 'preorder_deposit' => ''])
            ->assertSessionHasErrors('preorder_deposit');
    }

    public function test_preorder_product_is_ordered_without_stock_and_waits_for_arrival(): void
    {
        $this->preorder(['preorder_limit' => 3]);
        $page = $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk();
        $page->assertSee('data-preorder', false)->assertSee('eta_label', false);

        $this->place(2)->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertSame('preorder', $order->status);
        $this->assertTrue($order->preorder);
        $this->assertFalse($order->holds_stock);
        $this->assertNotNull($order->preorder_eta);
        // التتبع والإتمام وصفحة المنتج (TAS-2878): «استلمنا طلبك المسبق» لا «تم التسليم»، والاستلام بعد الوصول لا «خلال دقائق»
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('استلمنا طلبك المسبق، وسنبلغك حين يصل المنتج.')->assertDontSee('شكرًا لك! تم التسليم.');
        $quote = $this->postJson(route('store.quote', $this->store->slug), ['items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertOk();
        $this->assertTrue($quote->json('preorder.items'));
        $this->assertNotEmpty($quote->json('preorder.eta_label'));
        if ($this->store->pickup) {
            $page->assertSee('بعد وصول المنتج')->assertDontSee('الاستلام من الفرع الذي تختاره خلال');
        }

        // حد الكمية: بقي 1
        $this->place(2)->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertStringContainsString('بقي 1', $this->place(2)->json('errors.items.0'));
        $this->place(1)->assertCreated();
        $this->assertStringContainsString('اكتملت', $this->place(1)->json('errors.items.0'));

        // يظهر للتاجر في تبويب «طلبات مسبقة» لا في المفتوحة
        $this->actingAs($this->owner)->get(route('online-orders.index', ['tab' => 'preorder']))->assertOk()
            ->assertSee($order->number)->assertSee('data-preorders', false)->assertSee('وصل المنتج');
        $this->actingAs($this->owner)->get(route('online-orders.index'))->assertOk()->assertDontSee($order->number);
        // لا يُقبل قبل وصوله
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasErrors('order');
    }

    public function test_arrival_turns_waiting_orders_into_new_ones_and_notifies_customers(): void
    {
        $this->preorder();
        $this->place(1)->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        Log::spy();

        $this->actingAs($this->owner)->post(route('online-orders.preorders.arrive', $this->product))->assertSessionHasNoErrors()->assertSessionHas('status');
        $order->refresh();
        $this->assertSame('new', $order->status);
        $this->assertNotNull($order->preorder_arrived_at);
        $this->assertFalse($this->product->fresh()->preorder);
        Log::shouldHaveReceived('info')->withArgs(fn ($m) => str_contains($m, 'وصل طلبك المسبق') && str_contains($m, $order->number))->once();

        // بعد الوصول يمر بالتجهيز والفاتورة كالمعتاد
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 5]);
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();
        $this->assertSame('accepted', $order->fresh()->status);

        // صنف تاجر آخر مرفوض
        $other = User::where('email', '!=', 'admin@lfeen.test')->whereHas('establishment', fn ($q) => $q->whereKeyNot($this->owner->establishment_id))->first();
        if ($other) {
            $this->actingAs($other)->post(route('online-orders.preorders.arrive', $this->product))->assertForbidden();
        }
    }

    public function test_customer_cancels_a_waiting_preorder(): void
    {
        $this->preorder();
        $this->store->update(['customer_cancel_order' => true]);
        $this->place(1)->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        app(\App\Services\OnlineOrderService::class)->cancel($order, 'غيّرت رأيي');
        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_full_payment_preorder_needs_online_payment_and_stays_waiting_after_paying(): void
    {
        $this->onlinePayments();
        $this->preorder(['preorder_pay' => 'full']);
        $this->place(1)->assertUnprocessable()->assertJsonValidationErrors('payment');

        $res = $this->place(1, 'card')->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertSame('pending_payment', $order->status);
        $this->assertNull($order->pay_amount);
        $this->confirmCard($order);
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->get($res->json('url'))->assertOk();
        $this->postJson('/payments/simulator/'.$p->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.pay.result', [$order->public_token, $p->public_id]));
        $order->refresh();
        $this->assertTrue($order->paid_online);
        $this->assertSame('preorder', $order->status);
    }

    public function test_deposit_is_charged_now_and_the_rest_is_collected_at_the_cashier(): void
    {
        $this->onlinePayments();
        $this->preorder(['preorder_pay' => 'deposit', 'preorder_deposit' => 30]);

        $quote = $this->postJson(route('store.quote', $this->store->slug), ['items' => [['product_id' => $this->product->id, 'quantity' => 2]], 'payment' => 'card'])->assertOk();
        $this->assertEquals(60, $quote->json('preorder.pay_now'));

        $res = $this->place(2, 'card')->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertEquals(60, (float) $order->pay_amount);
        $this->confirmCard($order);
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertEquals(60, (float) $p->amount);
        $this->get($res->json('url'))->assertOk()->assertSee('data-deposit-note', false);
        $this->postJson('/payments/simulator/'.$p->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.pay.result', [$order->public_token, $p->public_id]));
        $order->refresh();
        $this->assertSame('preorder', $order->status);
        $this->assertEquals(60, $order->prepaid());
        $this->assertEquals(140, $order->dueOnDelivery());

        $this->actingAs($this->owner)->post(route('online-orders.preorders.arrive', $this->product))->assertSessionHasNoErrors();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 5]);
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();

        // نقطة البيع: دفعة «مدفوع في المتجر» بالعربون، والكاشير يحصّل 140 فقط
        $payload = \App\Http\Controllers\PosController::onlinePayload($order->fresh(['items']));
        $this->assertEquals(60, $payload['prepaid']);
        $this->assertFalse($payload['paid']);
        $this->actingAs($this->owner)->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id,
            'payments' => [['method' => 'online', 'amount' => 60], ['method' => 'cash', 'amount' => 140]]])->assertCreated();
        $invoice = Invoice::where('online_order_id', $order->id)->sole();
        $this->assertEquals(200, (float) $invoice->total);
        $this->assertEquals([60.0, 140.0], $invoice->payments()->orderBy('amount')->pluck('amount')->map(fn ($a) => (float) $a)->all());
    }

    public function test_without_online_payment_a_full_payment_preorder_is_paid_on_pickup(): void
    {
        $this->preorder(['preorder_pay' => 'full']);
        $this->place(1)->assertCreated();
        $this->assertSame('preorder', OnlineOrder::latest('id')->value('status'));
    }

    public function test_banner_kinds_paid_and_preorder(): void
    {
        $this->preorder();
        $make = fn (array $over) => $this->actingAs($this->owner)->post(route('online-stores.banners.store', $this->store), $over + [
            'name' => 'بنر', 'placement' => 'home', 'target_type' => 'none', 'is_active' => 1, 'image_file' => UploadedFile::fake()->image('d.jpg', 1600, 500),
        ]);

        $make(['kind' => 'paid'])->assertSessionHasErrors('advertiser');
        $make(['kind' => 'paid', 'advertiser' => 'شركة النور', 'ad_price' => 750])->assertSessionHasNoErrors();
        $paid = StoreBanner::latest('id')->firstOrFail();
        $this->assertSame(['paid', 'شركة النور', 750.0], [$paid->kind, $paid->advertiser, (float) $paid->ad_price]);

        // إعلان الشراء المسبق: منتج مسبق فقط، والوجهة منتج
        $plain = Product::where('establishment_id', $this->owner->establishment_id)->where('is_active', true)->where('has_variants', false)->whereKeyNot($this->product->id)->whereNull('parent_id')->firstOrFail();
        $make(['kind' => 'preorder', 'target_id' => $plain->id])->assertSessionHasErrors('target_id');
        $make(['kind' => 'preorder', 'target_id' => $this->product->id, 'name' => 'قريبًا'])->assertSessionHasNoErrors();
        $pre = StoreBanner::latest('id')->firstOrFail();
        $this->assertSame(['preorder', 'product', $this->product->id], [$pre->kind, $pre->target_type, $pre->target_id]);

        $home = $this->get($this->store->url())->assertOk();
        $home->assertSee('data-promo-ad', false)->assertSee('data-promo-pre', false)->assertSee('اطلب مسبقًا');

        $this->actingAs($this->owner)->get(route('online-stores.banners', $this->store))->assertOk()->assertSee('شركة النور')->assertSee('data-crop="1600x500"', false)
            ->assertSee('data-crop="800x800,1080x1350"', false)->assertSee('data-pb-preview', false);

        // بعد وصول المنتج يختفي إعلانه من المتجر
        $this->actingAs($this->owner)->post(route('online-orders.preorders.arrive', $this->product));
        $this->get($this->store->url())->assertOk()->assertDontSee('data-promo-pre', false)->assertSee('data-promo-ad', false);
    }
}
