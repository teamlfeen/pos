<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PayRequest;
use App\Models\Product;
use App\Models\StoreWalletEntry;
use App\Models\User;
use App\Services\PosPayLinks;
use App\Services\SaleService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** رابط الدفع في نقطة البيع (TAS-3003): العميل يدفع من رابط بالطرق التي اختارها الكاشير، ولا تصدر الفاتورة إلا بعد نجاح الدفع (TAS-3017) */
class PosPayLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'pos-link', 'name' => 'متجر الرابط', 'is_active' => true, 'pickup' => true,
            'addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
    }

    private function sell(array $link, ?int $partyId = null, ?float $amount = null)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $partyId,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => [['method' => 'link', 'amount' => $amount ?? 100000]],
            'pay_link' => $link,
        ]);
    }

    public function test_store_payment_accounts_are_hidden_and_the_link_option_lists_the_enabled_methods(): void
    {
        \App\Models\PlatformSetting::put('store_payments', ['card_mode' => 'each']);
        FinancialAccount::create(['establishment_id' => $this->owner->establishment_id, 'system_key' => 'store_wallet', 'type' => 'wallet', 'name' => 'محفظة مدفوعات المتجر الإلكتروني', 'is_active' => true, 'all_branches' => true]);
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $this->assertStringNotContainsString('محفظة مدفوعات المتجر الإلكتروني', $html);
        $this->assertStringContainsString('data-panel="link"', $html);
        $config = app(PosPayLinks::class)->forPos($this->register);
        $this->assertSame(['mada', 'card', 'applepay'], array_column($config['methods'], 'key'));
        $this->assertSame(['tabby', 'tamara'], array_column($config['later'], 'key')); // قسم مستقل (TAS-3180)
        $this->assertStringContainsString('const PAY_LINK = {"methods":[{"key":"mada"', $html);

        // بلا دفع إلكتروني مفعّل لا يظهر الخيار، ويُرفض من الخادم
        $this->store->update(['addons' => []]);
        $this->assertNull(app(PosPayLinks::class)->forPos($this->register));
        $this->sell(['methods' => ['mada'], 'phone' => '0551234567'])->assertStatus(422)->assertJsonValidationErrors('pay_link');
        $this->assertSame(0, PayRequest::count());
    }

    public function test_no_invoice_before_the_link_is_paid_then_it_is_issued_with_the_actual_payment(): void
    {
        $before = Invoice::count();
        $stock = (float) DB::table('stock_levels')->where('location_id', $this->register->location_id)->where('product_id', $this->product->id)->value('quantity');
        $data = $this->sell(['methods' => ['mada', 'card'], 'phone' => '0551234567'])->assertCreated()->json();
        $req = PayRequest::sole();

        // لا فاتورة ولا خصم مخزون ولا دين على العميل قبل الدفع (#79)
        $this->assertTrue($data['pending']);
        $this->assertNull($data['invoice']);
        $this->assertSame($before, Invoice::count());
        $this->assertEqualsWithDelta($stock, (float) DB::table('stock_levels')->where('location_id', $this->register->location_id)->where('product_id', $this->product->id)->value('quantity'), 0.001);
        $party = Party::findOrFail($req->party_id);
        $this->assertSame('0551234567', $party->phone);
        $this->assertEqualsWithDelta(0, (float) $party->balance, 0.001);
        $total = (float) $req->amount;
        $this->assertGreaterThan(0, $total);
        $this->assertSame($req->reference(), $data['reference']);
        $this->assertStringStartsWith('PL-', $data['reference']);
        $this->assertSame(['mada', 'card'], $req->methods);
        // الرابط الذي يصل العميل مختصر (TAS-3099) ويفتح صفحة الدفع الكاملة
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{8}$/', $req->short_code);
        $this->assertSame(route('store.lfeen.short', $req->short_code), $data['pay_link']['url']);
        $this->assertStringContainsString($data['pay_link']['url'], $data['pay_link']['text']);
        $this->get($data['pay_link']['url'])->assertRedirect(route('store.lfeen', $req->token));
        $this->get('/lp/zzzzzzzz')->assertNotFound();
        $this->assertStringStartsWith('https://wa.me/966551234567?text=', $data['pay_link']['whatsapp']);
        $this->assertStringContainsString($req->reference(), $data['pay_link']['text']);
        $this->actingAs($this->owner)->getJson(route('pos.pay-links.show', $req))->assertOk()->assertJsonPath('pending', true)->assertJsonPath('pay_link.state', 'open');
        $this->actingAs($this->owner)->get(route('invoices.index'))->assertOk()->assertSee('data-pending-links', false)->assertSee($req->reference());

        // صفحة العميل: الطلب وسطوره والطرق المختارة فقط، والفاتورة بعد الدفع
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-invoice-pay="open"', false)->assertSee($req->reference())->assertSee('data-invoice-after', false)
            ->assertSee($this->product->name)->assertSee('data-pay="bank"', false)->assertDontSee('data-pay="tabby"', false)->assertDontSee('data-pay="tamara"', false);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'tamara'])->assertRedirect(route('store.lfeen', $req->token))->assertSessionHas('error');

        // يدفع بمدى
        $to = $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect()->headers->get('Location');
        $p = OnlinePayment::sole();
        $this->assertSame([null, $req->id, 'store_order'], [$p->invoice_id, $p->pay_request_id, $p->purpose]);
        $this->assertEqualsWithDelta($total, (float) $p->amount, 0.001);
        $this->get('/pay/'.$p->link_token)->assertNotFound();
        $this->get($to)->assertOk()->assertSee('paymentWidgets', false);
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]))->assertRedirect(route('store.lfeen', $req->token))->assertSessionHas('status');

        // صدرت الفاتورة الآن مدفوعة بالطريقة الفعلية وتفاصيلها
        $invoice = Invoice::where('cash_register_id', $this->register->id)->latest('id')->firstOrFail();
        $this->assertSame($before + 1, Invoice::count());
        $this->assertSame([$invoice->id, 'paid'], [$req->fresh()->invoice_id, $req->fresh()->status]);
        $this->assertSame($invoice->id, $p->fresh()->invoice_id);
        $this->assertSame('paid', $invoice->payment_status);
        $this->assertEqualsWithDelta($total, (float) $invoice->total, 0.001);
        $this->assertSame($party->id, $invoice->party_id);
        $this->assertEqualsWithDelta(0, (float) $party->fresh()->balance, 0.001);
        $this->assertEqualsWithDelta($stock - 2, (float) DB::table('stock_levels')->where('location_id', $this->register->location_id)->where('product_id', $this->product->id)->value('quantity'), 0.001);
        $pay = $invoice->payments->sole();
        $this->assertSame('transfer', $pay->method);
        $this->assertTrue($pay->isLink());
        $this->assertSame('store_wallet', FinancialAccount::find($pay->financial_account_id)?->system_key);
        $this->assertSame([$p->merchant_reference, $p->fresh()->gateway_id, 'mada'], [$pay->meta['reference'], $pay->meta['transaction'], $pay->meta['method']]);
        $this->assertStringStartsWith('رابط الدفع — البطاقات البنكية', $pay->methodLabel([]));
        $entries = StoreWalletEntry::where('online_payment_id', $p->id)->get();
        $this->assertSame(['fee', 'payment'], $entries->pluck('kind')->sort()->values()->all());
        $this->assertStringContainsString($invoice->number, $entries->first()->description);

        // نقطة البيع تعرف بالإصدار، وصفحة الفاتورة تعرض الطريقة الفعلية بتفاصيلها لا «آجل»
        $this->actingAs($this->owner)->getJson(route('pos.pay-links.show', $req))->assertOk()->assertJsonPath('pending', false)->assertJsonPath('invoice.number', $invoice->number);
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()
            ->assertSee('data-pay-row="link"', false)->assertSee('رابط الدفع — البطاقات البنكية')->assertSee('رقم العملية')->assertSee($p->merchant_reference)
            ->assertDontSee('data-pay-row="credit"', false)->assertSee('مدفوعة');
        // مرة واحدة
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-invoice-pay="paid"', false)->assertDontSee('data-pay="bank"', false);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertSessionHas('error');
        $this->assertSame(1, OnlinePayment::count());
    }

    /** TAS-3180: تابي من قسم «اشترِ الآن وادفع لاحقًا» ترسل رسالتها إلى العميل (send_hpp_link)، ولا رابط من المتجر */
    public function test_tabby_texts_the_customer_itself_and_approval_issues_the_invoice(): void
    {
        $party = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->firstOrFail();
        $party->update(['credit_limit' => 1, 'balance' => 0, 'address' => ['city' => 'جدة', 'street' => 'شارع التحلية']]); // حد الائتمان لا ينطبق على رابط الدفع، والعنوان مصفوفة
        $before = Invoice::count();
        $messages = \App\Models\MessageLog::count();
        $data = $this->sell(['methods' => ['tabby'], 'phone' => '0559998877', 'via' => 'sms'], $party->id)->assertCreated()->json();
        $req = PayRequest::sole();
        $p = OnlinePayment::where('provider', 'tabby')->sole();
        $this->assertSame([$party->id, '0559998877', 'tabby'], [$req->party_id, $req->phone, $req->sent_via]);
        $this->assertSame(['provider', 'tabby', 'tabby'], [$data['sent']['via'], $data['sent']['provider'], $data['pay_link']['direct']]);
        $this->assertSame($messages, \App\Models\MessageLog::count()); // لا رسالة من المتجر
        $this->assertTrue(\App\Services\StorePayments::inStore($p));
        $this->assertSame(['initiated', 'sess-'.$p->gateway_id, true], [$p->status, $p->checkout_id, \App\Payments\BnplSimulator::find($p->gateway_id)['sent'] ?? false]);

        // صفحة رابط البطاقات لا تعرض تابي، ولا يبدأ الدفع منها
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'tabby'])->assertRedirect()->assertSessionHas('error');
        $this->assertSame(1, OnlinePayment::count());
        // جلسة لم يكملها العميل تبقى قابلة للإلغاء
        $this->travel(15)->minutes();
        app(\App\Services\StorePayments::class)->sweep();
        $this->assertSame('initiated', $p->fresh()->status);

        $this->approveBnpl($p->gateway_id);
        app(\App\Services\StorePayments::class)->verify($p->fresh());
        $this->assertSame('paid', $p->fresh()->status);
        $this->assertGreaterThan($before, Invoice::count());
        $invoice = Invoice::findOrFail($req->fresh()->invoice_id);
        $this->assertSame([$party->id, 'paid'], [$invoice->party_id, $invoice->payment_status]);
        $this->assertSame('tabby', $invoice->payments->sole()->meta['provider']);
        $this->assertStringContainsString('تابي', $invoice->payments->sole()->methodLabel([]));
    }

    public function test_cancelling_voids_the_tabby_session_and_a_finalized_session_is_not_cancelled(): void
    {
        $this->sell(['methods' => ['tabby'], 'phone' => '0559998877'])->assertCreated();
        $req = PayRequest::sole();
        $p = OnlinePayment::sole();
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.cancel', $req))->assertOk()->assertJsonPath('pay_link.state', 'cancelled');
        $this->assertSame(['failed', 'EXPIRED'], [$p->fresh()->status, \App\Payments\BnplSimulator::find($p->gateway_id)['status']]);

        // دفع العميل في تابي قبل الإلغاء: لا يُلغى الطلب
        $this->sell(['methods' => ['tabby'], 'phone' => '0551112233'])->assertCreated();
        $req2 = PayRequest::latest('id')->first();
        $p2 = OnlinePayment::latest('id')->first();
        \App\Payments\BnplSimulator::decide($p2->gateway_id, true);
        $this->assertSame('completed', app(\App\Services\StorePayments::class)->bnpl($req2->store, 'tabby')->void($p2));
    }

    /** «اشترِ الآن وادفع لاحقًا» مزود واحد، ولا يُجمع مع البطاقات */
    public function test_buy_now_pay_later_is_one_provider_and_never_mixed_with_cards(): void
    {
        $this->sell(['methods' => ['mada', 'tabby'], 'phone' => '0559998877'])->assertStatus(422)->assertJsonValidationErrors('pay_link.methods');
        $this->sell(['methods' => ['cards', 'tabby'], 'phone' => '0559998877'])->assertStatus(422)->assertJsonValidationErrors('pay_link.methods');
        $this->sell(['methods' => ['tabby', 'tamara'], 'phone' => '0559998877'])->assertStatus(422)->assertJsonValidationErrors('pay_link.methods');
        $this->assertSame(0, PayRequest::count());
        // رفض تابي للعميل يظهر للكاشير، ولا يبقى طلب معلّق
        $this->sell(['methods' => ['tabby'], 'phone' => '0500000002'])->assertStatus(422)->assertJsonValidationErrors('pay_link.methods');
        $this->assertSame('cancelled', PayRequest::sole()->status);
    }

    public function test_cancelled_link_issues_nothing_and_a_late_payment_is_refunded(): void
    {
        $before = Invoice::count();
        $this->sell(['methods' => ['mada'], 'phone' => '0551234567'])->assertCreated();
        $req = PayRequest::sole();
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::sole();
        // الكاشير يلغي الرابط والعميل في نموذج البطاقة
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.cancel', $req))->assertOk()->assertJsonPath('pay_link.state', 'cancelled');
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]));
        $this->assertSame($before, Invoice::count());
        $this->assertSame('cancelled', $req->fresh()->status);
        $this->assertEqualsWithDelta((float) $p->amount, (float) $p->fresh()->refunded_amount, 0.001);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertSessionHas('error');
    }

    /** الدفع يتأكد أثناء استعلام الإلغاء من البوابة: لا يكتب الإلغاء «ملغى» فوق رابط دُفع وصدرت فاتورته */
    public function test_a_payment_confirmed_while_cancelling_keeps_the_link_paid(): void
    {
        $this->sell(['methods' => ['mada'], 'phone' => '0551234567'])->assertCreated();
        $req = PayRequest::sole();
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::sole();
        $confirmed = false;
        $this->partialMock(\App\Services\StorePayments::class, function ($m) use (&$confirmed) {
            $m->shouldReceive('verify')->andReturnUsing(function (OnlinePayment $stale) use ($m, &$confirmed) {
                if (! $confirmed) {
                    // تأكيد البوابة (الـ webhook) يصل والإلغاء ينتظر ردها، والرد الذي يصل الإلغاءَ ما زال «بدأ»
                    $confirmed = true;
                    $m->completeCard(OnlinePayment::find($stale->id), ['id' => 'gw-race', 'result' => ['code' => '000.100.110'], 'amount' => (string) $stale->amount, 'currency' => $stale->currency, 'merchantTransactionId' => $stale->merchant_reference]);
                }

                return $stale;
            });
        });

        $this->actingAs($this->owner)->postJson(route('pos.pay-links.cancel', $req))->assertStatus(409)->assertJsonPath('pay_link.state', 'paid');
        $req->refresh();
        $this->assertSame('paid', $req->status);
        $this->assertNotNull($req->invoice_id);
        $this->assertSame('paid', $p->fresh()->status);
        $this->assertEqualsWithDelta(0.0, (float) $p->fresh()->refunded_amount, 0.001);
    }

    public function test_short_pay_domain_sends_domain_and_code_only(): void
    {
        config(['brand.hosts' => ['pos' => 'pos.lfeen.com', 'store' => 'store.lfeen.com', 'pay' => 'lfn.sa']]);
        $data = $this->sell(['methods' => ['mada'], 'phone' => '0551234567'])->assertCreated()->json();
        $req = PayRequest::sole();

        $this->assertSame('https://lfn.sa/'.$req->short_code, $data['pay_link']['url']);
        $this->get('https://lfn.sa/'.$req->short_code)->assertRedirect('https://store.lfeen.com/lp/'.$req->token);
        $this->get('https://lfn.sa/zzzzzzzz')->assertNotFound();
        $this->get('https://lfn.sa/')->assertRedirect('https://pos.lfeen.com/');
        $this->get('https://lfn.sa/login')->assertRedirect('https://pos.lfeen.com/login');
        $this->get('https://lfn.sa/api/caddy/ask?domain=lfn.sa')->assertOk();
    }

    public function test_old_links_without_a_short_code_keep_their_full_address(): void
    {
        $this->sell(['methods' => ['mada'], 'phone' => '0551234567'])->assertCreated();
        $req = PayRequest::sole();
        $req->forceFill(['short_code' => null])->save();

        $this->assertSame(route('store.lfeen', $req->token), $req->shareUrl());
        $this->get(route('store.lfeen', $req->token))->assertOk();
        $this->assertNotSame(PayRequest::newShortCode(), PayRequest::newShortCode());
    }

    public function test_the_same_sale_sent_twice_keeps_one_link(): void
    {
        $body = ['cash_register_id' => $this->register->id, 'client_uuid' => '9b2f6a3e-0b4c-4f1e-9a51-2a0c5f0d7e11',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'link', 'amount' => 1]], 'pay_link' => ['methods' => ['mada'], 'phone' => '0551234567']];
        $a = $this->actingAs($this->owner)->postJson(route('pos.store'), $body)->assertCreated()->json('pay_request_id');
        $b = $this->actingAs($this->owner)->postJson(route('pos.store'), $body)->assertCreated()->json('pay_request_id');
        $this->assertSame($a, $b);
        $this->assertSame(1, PayRequest::count());
    }

    public function test_old_link_on_an_issued_invoice_shows_the_actual_payment_instead_of_credit(): void
    {
        // روابط TAS-3003: الفاتورة صدرت آجلة، ثم سُددت من الرابط بسند قبض
        $party = PosPayLinks::customer($this->owner->establishment_id, '0551234567');
        $invoice = app(SaleService::class)->create($this->register, ['party_id' => $party->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'credit', 'amount' => 100000, 'link' => true]]], $this->owner);
        $req = app(PosPayLinks::class)->create($invoice, $this->register, $this->owner, ['mada'], '0551234567');
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee('data-invoice-pay-link="open"', false)->assertSee('data-pay-row="credit"', false);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::sole();
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]));
        $this->assertEqualsWithDelta(0, PosPayLinks::open($invoice->fresh()), 0.001);
        $this->assertSame('link', CashMovement::where('party_id', $party->id)->where('category', 'customer_payment')->sole()->channel);
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()
            ->assertSee('data-pay-row="link"', false)->assertSee('رابط الدفع — البطاقات البنكية')->assertSee($p->merchant_reference)->assertDontSee('data-pay-row="credit"', false)->assertSee('مسدّدة');
    }

    public function test_link_needs_methods_and_a_phone(): void
    {
        $this->sell(['methods' => [], 'phone' => '0551234567'])->assertStatus(422);
        $this->sell(['methods' => ['mada'], 'phone' => '12'])->assertStatus(422)->assertJsonValidationErrors('pay_link.phone');
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'link', 'amount' => 1000]],
        ])->assertStatus(422)->assertJsonValidationErrors('pay_link');
        // الرابط يغطي الفاتورة كاملة ولا يُجمع مع النقد
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 1], ['method' => 'link', 'amount' => 1000]], 'pay_link' => ['methods' => ['mada'], 'phone' => '0551234567'],
        ])->assertStatus(422)->assertJsonValidationErrors('payments');
        $this->assertSame(0, PayRequest::count());
    }
}
