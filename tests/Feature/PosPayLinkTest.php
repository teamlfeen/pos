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
use App\Services\PartyVoucherService;
use App\Services\PosPayLinks;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** رابط الدفع في نقطة البيع (TAS-3003): الفاتورة على حساب العميل، ويدفعها من رابط بالطرق التي اختارها الكاشير، فتُسدَّد تلقائيًا */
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
        FinancialAccount::create(['establishment_id' => $this->owner->establishment_id, 'system_key' => 'store_wallet', 'type' => 'wallet', 'name' => 'محفظة مدفوعات المتجر الإلكتروني', 'is_active' => true, 'all_branches' => true]);
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $this->assertStringNotContainsString('محفظة مدفوعات المتجر الإلكتروني', $html);
        $this->assertStringContainsString('data-panel="link"', $html);
        $config = app(PosPayLinks::class)->forPos($this->register);
        $this->assertSame(['mada', 'card', 'applepay', 'tabby', 'tamara'], array_column($config['methods'], 'key'));
        $this->assertStringContainsString('const PAY_LINK = {"methods":[{"key":"mada"', $html);

        // بلا دفع إلكتروني مفعّل لا يظهر الخيار، ويُرفض من الخادم
        $this->store->update(['addons' => []]);
        $this->assertNull(app(PosPayLinks::class)->forPos($this->register));
        $this->sell(['methods' => ['mada'], 'phone' => '0551234567'])->assertStatus(422)->assertJsonValidationErrors('pay_link');
        $this->assertSame(0, Invoice::where('cash_register_id', $this->register->id)->whereHas('payments', fn ($q) => $q->where('method', 'credit'))->count());
    }

    public function test_cashier_sends_a_link_and_the_customer_pays_by_card_so_the_invoice_settles(): void
    {
        $data = $this->sell(['methods' => ['mada', 'tabby'], 'phone' => '0551234567'])->assertCreated()->json();
        $invoice = Invoice::findOrFail($data['id']);
        $req = PayRequest::sole();
        $party = Party::findOrFail($invoice->party_id);
        $total = (float) $invoice->total;

        // العميل من الجوال، والفاتورة على حسابه بلا سداد
        $this->assertSame('0551234567', $party->phone);
        $this->assertSame('unpaid', $invoice->payment_status);
        $this->assertEqualsWithDelta($total, (float) $party->balance, 0.001);
        $this->assertSame(['mada', 'tabby'], $req->methods);
        $this->assertEqualsWithDelta($total, (float) $req->amount, 0.001);
        $this->assertSame(route('store.lfeen', $req->token), $data['pay_link']['url']);
        $this->assertStringStartsWith('https://wa.me/966551234567?text=', $data['pay_link']['whatsapp']);
        $this->assertStringStartsWith('sms:+966551234567?&body=', $data['pay_link']['sms']);
        $this->assertStringContainsString($invoice->number, $data['pay_link']['text']);
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee('data-invoice-pay-link="open"', false)->assertSee($data['pay_link']['whatsapp'], false);

        // صفحة العميل: الفاتورة والطرق المختارة فقط
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-invoice-pay="open"', false)->assertSee($invoice->number)
            ->assertSee('data-pay="mada"', false)->assertSee('data-pay="tabby"', false)->assertDontSee('data-pay="tamara"', false)->assertDontSee('data-pay="applepay"', false);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'tamara'])->assertRedirect(route('store.lfeen', $req->token))->assertSessionHas('error');
        $this->assertSame(0, OnlinePayment::count());

        // يدفع بمدى في نموذج الصفحة نفسها
        $to = $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect()->headers->get('Location');
        $p = OnlinePayment::sole();
        $this->assertSame(route('store.lfeen.card', [$req->token, $p->public_id]), $to);
        $this->assertSame([$invoice->id, null, 'store_order'], [$p->invoice_id, $p->online_order_id, $p->purpose]);
        $this->get('/pay/'.$p->link_token)->assertNotFound(); // ليس رابط طلب متجر
        $this->get($to)->assertOk()->assertSee('paymentWidgets', false)->assertSee(route('store.lfeen.result', [$req->token, $p->public_id]), false);
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]))->assertRedirect(route('store.lfeen', $req->token))->assertSessionHas('status');

        // سند قبض على الفاتورة في محفظة مدفوعات المتجر، والمبلغ في المحفظة بعد مدة الحجز
        $this->assertSame('paid', $p->fresh()->status);
        $this->assertSame('paid', $req->fresh()->status);
        $this->assertEqualsWithDelta(0, PosPayLinks::open($invoice->fresh()), 0.001);
        $this->assertEqualsWithDelta(0, (float) $party->fresh()->balance, 0.001);
        $voucher = CashMovement::where('party_id', $party->id)->where('category', 'customer_payment')->sole();
        $this->assertSame('store_wallet', FinancialAccount::find($voucher->financial_account_id)?->system_key);
        $this->assertSame('link', $voucher->channel);
        $entries = StoreWalletEntry::where('online_payment_id', $p->id)->get();
        $this->assertSame(['fee', 'payment'], $entries->pluck('kind')->sort()->values()->all());
        $this->assertTrue($entries->every(fn ($e) => $e->available_at !== null && $e->online_order_id === null));
        $this->assertStringContainsString($invoice->number, $entries->first()->description);

        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee('data-invoice-pay-link="paid"', false)->assertSee('data-settled-later', false)->assertSee('مسدّدة')->assertDontSee('تستحق اليوم');
        // مرة واحدة
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-invoice-pay="paid"', false)->assertDontSee('data-pay="mada"', false);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertSessionHas('error');
        $this->assertSame(1, OnlinePayment::count());
    }

    public function test_tabby_pays_the_link_and_returns_to_the_customer_page(): void
    {
        $party = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->firstOrFail();
        $party->update(['credit_limit' => 1, 'balance' => 0, 'address' => ['city' => 'جدة', 'street' => 'شارع التحلية']]); // حد الائتمان لا ينطبق على رابط الدفع، والعنوان مصفوفة
        $data = $this->sell(['methods' => ['tabby'], 'phone' => '0559998877'], $party->id)->assertCreated()->json();
        $invoice = Invoice::findOrFail($data['id']);
        $this->assertSame($party->id, $invoice->party_id);
        $req = PayRequest::sole();
        $this->assertSame('0559998877', $req->phone);

        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect(); // ممنوعة في هذا الرابط
        $req->update(['methods' => ['mada', 'tabby']]);
        $card = $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect()->headers->get('Location');
        $this->get($card)->assertOk()->assertSee('paymentWidgets', false);
        $res = $this->post(route('store.lfeen.start', $req->token), ['method' => 'tabby'])->assertRedirect();
        $p = OnlinePayment::where('provider', 'tabby')->sole();
        $this->assertSame($p->redirect_url, $res->headers->get('Location'));
        $back = $this->post(route('store.pay.decide', $p->gateway_id), ['approve' => 1])->headers->get('Location');
        $this->assertStringContainsString('/lp/'.$req->token.'/back/'.$p->public_id.'/success', $back);
        $this->get($back)->assertRedirect(route('store.lfeen', $req->token));
        $this->assertSame('paid', $p->fresh()->status);
        $this->assertEqualsWithDelta(0, PosPayLinks::open($invoice->fresh()), 0.001);
    }

    public function test_invoice_settled_another_way_closes_the_link(): void
    {
        $data = $this->sell(['methods' => ['mada'], 'phone' => '0551234567'])->assertCreated()->json();
        $invoice = Invoice::findOrFail($data['id']);
        $req = PayRequest::sole();
        // دفع العميل نقدًا في المتجر قبل فتح الرابط
        app(PartyVoucherService::class)->create($invoice->party, $this->register, 'in', ['method' => 'cash', 'amount' => (float) $invoice->total], $this->owner);
        $this->assertEqualsWithDelta(0, PosPayLinks::open($invoice->fresh()), 0.001);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect(route('store.lfeen', $req->token))->assertSessionHas('error');
        $this->assertSame(0, OnlinePayment::count());
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertDontSee('data-pay="mada"', false);
    }

    public function test_link_needs_methods_and_a_phone(): void
    {
        $this->sell(['methods' => [], 'phone' => '0551234567'])->assertStatus(422);
        $this->sell(['methods' => ['mada'], 'phone' => '12'])->assertStatus(422)->assertJsonValidationErrors('pay_link.phone');
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'link', 'amount' => 1000]],
        ])->assertStatus(422)->assertJsonValidationErrors('pay_link');
        $this->assertSame(0, PayRequest::count());
    }
}
