<?php

namespace Tests\Feature;

use App\Models\AccountTransfer;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\StorePayout;
use App\Models\StorePayoutAccount;
use App\Models\StoreWalletEntry;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Payments\BnplSimulator;
use App\Payments\HyperPay;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** الدفع الإلكتروني في المتجر الإلكتروني: البطاقات البنكية وتابي وتمارا، ومحفظة المدفوعات والتسويات (TAS-2771) */
class StoreOnlinePaymentTest extends TestCase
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
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null]]);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'pay-shop', 'name' => 'متجر الدفع', 'is_active' => true, 'pickup' => true, 'delivery' => true,
            'addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']); // معتمد من المنصة (TAS-2774)
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
    }

    /** يضع الطلب، والبطاقة البنكية يؤكدها العميل في نموذج الدفع الواحد فيُنشأ الـ checkout حينها (TAS-3015) */
    private function place(string $payment, array $extra = [])
    {
        $res = $this->postJson(route('store.order', $this->store->slug), $extra + [
            'name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $payment,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        ]);
        if ($payment === 'card' && ($extra['brand'] ?? null) !== 'applepay' && $res->status() === 201) {
            $this->postJson(route('store.pay.card', OnlineOrder::latest('id')->value('public_token')), ['brand' => $extra['brand'] ?? 'mada'])->assertOk();
        }

        return $res;
    }

    private function payByCard(string $number = '4111 1111 1111 1111'): array
    {
        $res = $this->place('card')->assertCreated()->assertJson(['pay' => true]);
        $order = OnlineOrder::latest('id')->first();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertSame(route('store.pay', $order->public_token), $res->json('url'));
        // نموذج البوابة الاحتياطي على الـ checkout نفسه (إن منع المتصفح الإرسال المباشر)
        $this->get(route('store.link', $p->link_token))->assertOk()->assertSee('/payments/simulator/widget/'.$p->checkout_id, false)->assertSee('بطاقة بنكية')->assertDontSee('HyperPay');
        $this->postJson('/payments/simulator/'.$p->checkout_id, ['number' => $number, 'month' => '12', 'year' => '2031'])->assertOk();

        return [$order, $p, $this->get(route('store.pay.result', [$order->public_token, $p->public_id]))];
    }

    private function invoiceOrder(OnlineOrder $order): Invoice
    {
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => (float) $order->total]]])->assertCreated();

        return Invoice::where('online_order_id', $order->id)->sole();
    }

    public function test_checkout_shows_bank_cards_and_installments_only_when_the_addons_are_on(): void
    {
        $this->get(route('store.checkout', $this->store->slug))->assertOk()
            ->assertSee('البطاقات البنكية')->assertSee('ادفع لاحقًا مع تابي')->assertSee('قسّمها على 3 دفعات')->assertSee('data-pay-icons', false)
            ->assertDontSee('HyperPay');
        $this->store->update(['addons' => ['store_coupons']]);
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertDontSee('البطاقات البنكية')->assertDontSee('قسّمها على')->assertDontSee('ادفع لاحقًا مع تابي');
        $this->place('card')->assertUnprocessable()->assertJsonValidationErrors('payment');
    }

    public function test_card_payment_opens_the_order_and_fills_the_wallet_then_payout_records_the_transfer(): void
    {
        [$order, $p, $res] = $this->payByCard();
        $res->assertRedirect(route('store.track', $order->public_token));
        $order->refresh();
        $this->assertSame('new', $order->status);
        $this->assertTrue($order->paid_online);
        $this->assertSame('card', $order->payment_method);
        // الرسوم: 2.5% + 1 ر.س
        $this->assertEquals(6.0, (float) $p->fresh()->fee);
        $this->assertEquals(['pending' => 194.0, 'available' => 0.0, 'paid' => 0.0], StorePayments::balances($order->establishment_id));
        $this->get(route('store.track', $order->public_token))->assertSee('البطاقات البنكية')->assertSee('مدفوع');

        $invoice = $this->invoiceOrder($order);
        $pay = $invoice->payments()->sole();
        $this->assertSame('transfer', $pay->method);
        $wallet = FinancialAccount::where('establishment_id', $order->establishment_id)->where('system_key', 'store_wallet')->sole();
        $this->assertSame($wallet->id, $pay->financial_account_id);
        $this->assertEquals(200.0, (float) $wallet->fresh()->balance);
        $this->assertNotNull(StoreWalletEntry::where('online_order_id', $order->id)->where('kind', 'payment')->value('available_at'));

        // بلا حساب استلام لا تُنشأ تسوية
        $this->travel(4)->days();
        $this->assertSame(0, app(StorePayments::class)->preparePayouts());
        Storage::fake('local');
        $this->actingAs($this->owner)->put(route('online-stores.wallet.account'), ['iban' => 'SA03 8000 0000 6080 1016 7519', 'holder' => 'سبيل', 'certificate' => UploadedFile::fake()->create('iban.pdf', 40, 'application/pdf')])->assertSessionHasNoErrors();
        // بانتظار مراجعة المنصة: لا تسوية حتى يُعتمد (TAS-2953)
        $this->assertSame(0, app(StorePayments::class)->preparePayouts());
        $this->actingAs(PlatformAdmin::query()->firstOrFail(), 'platform')->post(route('admin.store-payments.account', $this->owner->establishment), ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(1, app(StorePayments::class)->preparePayouts());
        $payout = StorePayout::sole();
        // رسوم التحويل (TAS-3012): أقل من 2500 = 25 ر.س، بلا ضريبة لأن المنصة بلا رقم ضريبي
        $this->assertEquals([200.0, 6.0, 25.0, 0.0, 169.0], [(float) $payout->gross, (float) $payout->fees, (float) $payout->transfer_fee, (float) $payout->transfer_vat, (float) $payout->net]);
        $this->actingAs($this->owner)->get(route('online-stores.wallet', ['tab' => 'payouts']))->assertRedirect(route('online-stores.payouts'));
        $this->actingAs($this->owner)->get(route('online-stores.payouts'))->assertOk()->assertSee($payout->number);
        $this->actingAs($this->owner)->get(route('online-stores.wallet.payout', $payout))->assertOk()->assertSee('كشف تسوية')->assertSee('169.00')->assertSee('رسوم التحويل');

        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index'))->assertOk()->assertSee($payout->number);
        $this->actingAs($admin, 'platform')->post(route('admin.store-payments.pay', $payout), ['reference' => 'TRX-778899'])->assertSessionHasNoErrors();
        $payout->refresh();
        $this->assertSame('paid', $payout->status);
        $transfer = AccountTransfer::findOrFail($payout->account_transfer_id);
        $this->assertEquals([169.0, 31.0], [(float) $transfer->amount, (float) $transfer->fee]);
        $this->assertEquals(0.0, (float) $wallet->fresh()->balance);
        $bank = FinancialAccount::findOrFail(StorePayoutAccount::sole()->financial_account_id);
        $this->assertSame([$bank->id, 'SA0380000000608010167519'], [$transfer->to_account_id, $bank->iban]); // آيبان التسوية = حساب بنكي قائم في الدفاتر فيُعاد استعماله
        $this->assertEquals(['pending' => 0.0, 'available' => 0.0, 'paid' => 169.0], StorePayments::balances($order->establishment_id));
    }

    public function test_unpaid_order_stays_hidden_from_the_merchant_and_declined_card_returns_to_the_pay_page(): void
    {
        [$order, , $res] = $this->payByCard('4000 0000 0000 0002');
        $res->assertRedirect(route('store.checkout', $order->store->slug).'?resume='.$order->public_token)->assertSessionHas('pay_error');
        $this->assertSame('pending_payment', $order->fresh()->status);
        $this->actingAs($this->owner)->get(route('online-orders.index'))->assertOk()->assertDontSee($order->number);
        $this->get(route('store.track', $order->public_token))->assertSee('أكمل الدفع');

        // بعد المهلة يُغلق «لم يكتمل الدفع»
        $this->travel(StorePayments::EXPIRE_MINUTES + 1)->minutes();
        $this->artisan('store-payments:reconcile')->assertSuccessful();
        $this->assertSame('unpaid', $order->fresh()->status);
        $this->get(route('store.pay', $order->public_token))->assertRedirect(route('store.track', $order->public_token));
    }

    public function test_tabby_with_platform_keys_creates_a_session_then_captures_after_return(): void
    {
        PlatformSetting::put('store_payments', ['tabby' => ['secret_key' => 'enc:'.Crypt::encryptString('sk_test_x'), 'merchant_code' => 'SABEEL']]);
        $ref = null;
        Http::fake([
            'api.tabby.sa/api/v2/checkout' => function (HttpRequest $r) use (&$ref) {
                $ref = $r['payment']['order']['reference_id'];

                return Http::response(['id' => 's1', 'status' => 'created', 'payment' => ['id' => 'pay-1', 'status' => 'CREATED'],
                    'configuration' => ['available_products' => ['installments' => [['web_url' => 'https://checkout.tabby.ai/x']]]]]);
            },
            'api.tabby.sa/api/v2/payments/pay-1' => function () use (&$ref) {
                return Http::response(['id' => 'pay-1', 'status' => 'AUTHORIZED', 'amount' => '200.00', 'currency' => 'SAR', 'order' => ['reference_id' => $ref]]);
            },
            'api.tabby.sa/api/v2/payments/pay-1/captures' => Http::response(['id' => 'pay-1', 'status' => 'CLOSED']),
        ]);
        $this->place('tabby')->assertCreated()->assertJson(['url' => 'https://checkout.tabby.ai/x']);
        $order = OnlineOrder::latest('id')->first();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->get(route('store.pay.back', [$order->public_token, $p->public_id, 'success']).'?payment_id=pay-1')->assertRedirect(route('store.track', $order->public_token));
        $this->assertSame('new', $order->fresh()->status);
        $this->assertEquals(14.0, (float) $p->fresh()->fee); // 7%
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.tabby.sa/api/v2/checkout' && $r->hasHeader('Authorization', 'Bearer sk_test_x') && $r['merchant_code'] === 'SABEEL' && $r['payment']['amount'] === '200.00' && $r['payment']['buyer']['phone'] === '966551112233');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/captures') && $r['amount'] === '200.00');
    }

    public function test_tamara_simulator_approve_and_decline(): void
    {
        $this->place('tamara')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->get($p->redirect_url)->assertOk()->assertSee('وضع المحاكاة');
        $back = $this->post(route('store.pay.decide', $p->gateway_id), ['approve' => 0])->headers->get('Location');
        // طلب حسن #56: العودة إلى خطوة الدفع في إتمام الطلب بسبب الرفض، وهناك يُلغى الطلب المعلّق وتعود السلة
        $this->get($back)->assertRedirect(route('store.checkout', $this->store->slug).'?resume='.$order->public_token)->assertSessionHas('pay_error');
        $this->get(route('store.checkout', $this->store->slug).'?resume='.$order->public_token)->assertOk()->assertSee('PAY_ERROR = ', false);
        $this->assertSame('failed', $p->fresh()->status);

        // محاولة ثانية من صفحة الدفع
        $this->post(route('store.pay.start', $order->public_token), ['method' => 'tamara'])->assertRedirect();
        $p2 = OnlinePayment::where('online_order_id', $order->id)->latest('id')->first();
        $back = $this->approveBnpl($p2->gateway_id);
        $this->get($back)->assertRedirect(route('store.track', $order->public_token));
        $this->assertSame('paid', $p2->fresh()->status);
        $this->assertSame('tamara', $order->fresh()->payment_method);
    }

    public function test_own_gateway_account_uses_store_keys_and_skips_the_wallet(): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.payments.update', [$this->store, 'card']), ['on' => 1, 'mode' => 'own'])->assertSessionHasErrors('mode');
        $this->actingAs($this->owner)->put(route('online-stores.payments.update', [$this->store, 'card']), ['on' => 1, 'mode' => 'own', 'token' => 'OWN-TOKEN', 'entities' => ['mada' => 'E-MADA', 'card' => 'E-CARD']])->assertSessionHasNoErrors();
        $this->assertSame('OWN-TOKEN', $this->store->fresh()->payment_settings['card']['token']);
        $this->assertStringNotContainsString('OWN-TOKEN', (string) DB::table('online_stores')->where('id', $this->store->id)->value('payment_settings'));
        Http::fake([
            'eu-prod.oppwa.com/v1/checkouts' => Http::response(['id' => 'CHK1', 'result' => ['code' => '000.200.100']]),
            'eu-prod.oppwa.com/v1/checkouts/CHK1/payment*' => fn (HttpRequest $r) => Http::response(['id' => 'PAY1', 'amount' => '200.00', 'currency' => 'SAR', 'paymentBrand' => 'MADA',
                'merchantTransactionId' => OnlinePayment::latest('id')->value('merchant_reference'), 'result' => ['code' => '000.000.000']]),
        ]);
        $this->place('card')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertSame(['own', 'mada', 'E-MADA'], [$p->mode, $p->method, $p->entity_id]);
        $this->get(route('store.pay.result', [$order->public_token, $p->public_id]))->assertRedirect(route('store.track', $order->public_token));
        Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('Authorization', 'Bearer OWN-TOKEN'));
        $this->assertSame(0, StoreWalletEntry::count());
        $this->assertEquals(0.0, (float) $p->fresh()->fee);

        $invoice = $this->invoiceOrder($order->fresh());
        $this->assertSame('store_card', FinancialAccount::find($invoice->payments()->sole()->financial_account_id)->system_key);
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('حسابي الخاص')->assertDontSee('OWN-TOKEN');
    }

    public function test_cancelling_a_paid_order_refunds_it_and_reverses_the_wallet(): void
    {
        [$order] = $this->payByCard();
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'cancel']), ['reason' => 'نفد الصنف'])->assertSessionHasNoErrors();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertEquals(200.0, (float) $p->refunded_amount);
        $this->assertEquals(0.0, (float) StoreWalletEntry::where('online_order_id', $order->id)->sum('amount'));
        $this->assertEquals(['pending' => 0.0, 'available' => 0.0, 'paid' => 0.0], StorePayments::balances($order->establishment_id));
        // صفحة التتبع لا تقول «مدفوع» بعد الاسترداد الكامل (TAS-3091)
        auth()->logout();
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('data-pay-state="refunded"', false)->assertSee('مسترد')->assertDontSee('مسترد جزئيًا');
    }

    public function test_cancelling_some_items_of_a_paid_order_refunds_only_the_difference(): void
    {
        [$order, $p] = $this->payByCard();
        $order->refresh()->load('items');
        $this->assertSame('new', $order->status);
        $this->post(route('store.cancel-items', $order->public_token), ['items' => [$order->items->first()->id => 1]])
            ->assertSessionHas('status', fn ($m) => str_contains($m, '100.00') && str_contains($m, 'وسيلة الدفع'));
        $this->assertEquals(100.0, (float) $order->refresh()->total);
        $this->assertEquals(100.0, (float) $p->refresh()->refunded_amount);
        $this->assertEquals(100.0, (float) StoreWalletEntry::where('online_order_id', $order->id)->whereIn('kind', ['payment', 'refund'])->sum('amount'));
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('data-refunded', false)->assertSee('منتجات ألغيتها')->assertSee('مسترد جزئيًا');

        // الفاتورة بالباقي، ودفعتها من المدفوع إلكترونيًا بعد الاسترداد
        $invoice = $this->invoiceOrder($order);
        $this->assertEquals(100.0, (float) $invoice->total);
    }

    public function test_platform_webhook_completes_a_store_payment_once(): void
    {
        config(['hyperpay.webhook_secret' => str_repeat('ab', 32)]);
        $this->place('card')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        [$body, $iv, $tag] = HyperPay::encryptWebhook(['type' => 'PAYMENT', 'payload' => ['id' => 'W1', 'amount' => '200.00', 'currency' => 'SAR', 'merchantTransactionId' => $p->merchant_reference, 'result' => ['code' => '000.100.110']]], str_repeat('ab', 32));
        for ($i = 0; $i < 2; $i++) {
            $this->call('POST', route('payments.webhook'), [], [], [], ['HTTP_X-Initialization-Vector' => $iv, 'HTTP_X-Authentication-Tag' => $tag, 'CONTENT_TYPE' => 'text/plain'], $body)->assertOk();
        }
        $this->assertSame('new', $order->fresh()->status);
        $this->assertSame(1, StoreWalletEntry::where('kind', 'payment')->count());
        $this->assertNull(SubscriptionPayment::where('online_payment_id', $p->id)->first());
    }

    public function test_admin_settings_and_owner_pages(): void
    {
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.update'), ['card_fee_percent' => 2, 'card_fee_fixed' => 0.5, 'bnpl_fee_percent' => 6, 'hold_days' => 2, 'payout_weekday' => 3,
            'tamara' => ['token' => 'tm-secret', 'live' => 0]])->assertSessionHasNoErrors();
        $s = StorePayments::platform();
        $this->assertEquals([2.0, 0.5, 6.0, 2, 3, 'tm-secret'], [$s['card_fee_percent'], $s['card_fee_fixed'], $s['bnpl_fee_percent'], $s['hold_days'], $s['payout_weekday'], $s['tamara']['token']]);
        $this->assertStringNotContainsString('tm-secret', json_encode(PlatformSetting::where('key', 'store_payments')->value('value')));
        foreach (['payouts', 'wallets', 'payments', 'settings'] as $tab) {
            $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => $tab]))->assertOk();
        }
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('الدفع الإلكتروني')->assertSee('محفظة المدفوعات');
        $this->actingAs($this->owner)->get(route('online-stores.wallet'))->assertOk()->assertSee('الرصيد المعلّق')->assertSee('data-payouts-link', false);
        $this->actingAs($this->owner)->get(route('online-stores.payouts'))->assertOk()->assertSee('لم تحدد حساب التسوية بعد');
    }

    /** TAS-3036: «موافقة» لدى تابي/تمارا تطلب رمز الجوال؛ الإلغاء يعود إلى صفحة المزود، والرمز الخاطئ يرفض */
    public function test_bnpl_simulator_asks_for_the_phone_code_and_a_wrong_code_declines(): void
    {
        $this->place('tamara')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $id = $p->gateway_id;

        $this->post(route('store.pay.decide', $id), ['approve' => 1])->assertRedirect(route('store.pay.simulate.verify', $id));
        $code = BnplSimulator::find($id)['otp'];
        $this->get(route('store.pay.simulate.verify', $id))->assertOk()->assertSee('data-pay-verify="bnpl"', false)->assertSee($code)->assertSee('200.00');
        $this->post(route('store.pay.simulate.check', $id), ['action' => 'cancel'])->assertRedirect(route('store.pay.simulate', $id));
        $this->assertSame('initiated', $p->fresh()->status);

        $this->post(route('store.pay.decide', $id), ['approve' => 1]);
        $code = BnplSimulator::find($id)['otp'];
        $back = $this->post(route('store.pay.simulate.check', $id), ['action' => 'verify', 'code' => $code === '000000' ? '111111' : '000000'])->headers->get('Location');
        // طلب حسن #56: العودة إلى خطوة الدفع في إتمام الطلب بسبب الرفض، وهناك يُلغى الطلب المعلّق وتعود السلة
        $this->get($back)->assertRedirect(route('store.checkout', $this->store->slug).'?resume='.$order->public_token)->assertSessionHas('pay_error');
        $this->get(route('store.checkout', $this->store->slug).'?resume='.$order->public_token)->assertOk()->assertSee('PAY_ERROR = ', false);
        $this->assertSame('failed', $p->fresh()->status);
        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    /** طلب حسن #55: العائد من تمارا بعد الإلغاء يعرف أن طلبه ما زال مفتوحًا، ويلغيه أو يعود إلى المتجر من التنبيه نفسه */
    public function test_returning_without_payment_explains_the_order_is_still_open_and_offers_cancel(): void
    {
        $this->place('tamara')->assertCreated();
        $order = OnlineOrder::latest('id')->first();

        $this->withSession(['error' => 'ألغيت عملية التقسيط.'])->get(route('store.pay', $order->public_token))->assertOk()
            ->assertSee('data-pay-error', false)->assertSee('data-pay-error-actions', false)->assertSee('طلبك ما زال محفوظًا: ادفع بطريقة أخرى')->assertSee('العودة إلى المتجر');
        $this->flushSession()->get(route('store.pay', $order->public_token))->assertOk()->assertDontSee('data-pay-error-actions', false);

        $this->post(route('store.cancel', $order->public_token))->assertSessionHas('status');
        $this->assertSame('cancelled', $order->fresh()->status);
    }
}
