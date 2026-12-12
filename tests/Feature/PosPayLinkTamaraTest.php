<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\MessageLog;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\Product;
use App\Models\User;
use App\Payments\BnplSimulator;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** تمارا من نقطة البيع (TAS-3180): رسالة الدفع تصل العميل من تمارا نفسها (الدفع داخل المتجر)، ولا تظهر تمارا في رابط البطاقات */
class PosPayLinkTamaraTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'pos-tamara', 'name' => 'متجر تمارا', 'is_active' => true, 'pickup' => true,
            'addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
    }

    private function sell(array $link)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => [['method' => 'link', 'amount' => 100000]],
            'pay_link' => $link,
        ]);
    }

    public function test_tamara_texts_the_customer_itself_and_the_store_sends_no_link(): void
    {
        $messages = MessageLog::count();
        $data = $this->sell(['methods' => ['tamara'], 'phone' => '0559998877', 'via' => 'sms', 'minutes' => 60])->assertCreated()->json();
        $req = PayRequest::sole();
        $p = OnlinePayment::sole();

        $this->assertSame(['provider', 'tamara', 'tamara', null], [$data['sent']['via'], $data['sent']['provider'], $data['pay_link']['direct'], $data['pay_link']['qr'] ?? null]);
        $this->assertSame(['tamara', 'open'], [$req->sent_via, $req->state()]);
        $this->assertSame($messages, MessageLog::count()); // لا رسالة من المتجر
        $this->assertSame(['tamara', 'initiated', 'pos'], [$p->provider, $p->status, $p->source]);
        $this->assertTrue(StorePayments::inStore($p));
        $this->assertSame('chk-'.$p->gateway_id, $p->checkout_id);
        $sim = BnplSimulator::find($p->gateway_id);
        $this->assertSame(['966559998877', $p->merchant_reference], [$sim['phone'], $sim['ref']]);

        // لا رابط للمتجر يُرسل، ولا تُغيَّر مدة جلسة تمارا من نقطة البيع
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.send', $req), ['via' => 'whatsapp'])->assertStatus(422);
        $this->postJson(route('pos.pay-links.expiry', $req), ['minutes' => 60])->assertStatus(409);
        // المتابعة الدورية لا تحوّل الجلسة التي لم يفتحها العميل إلى «قيد التأكيد»
        $this->travel(15)->minutes();
        app(StorePayments::class)->sweep();
        $this->assertSame('initiated', $p->fresh()->status);
    }

    public function test_tamara_is_not_mixed_with_cards_and_the_card_link_never_shows_it(): void
    {
        $this->sell(['methods' => ['cards', 'tamara'], 'phone' => '0559998877'])->assertStatus(422)->assertJsonValidationErrors('pay_link.methods');
        $this->sell(['methods' => ['tabby', 'tamara'], 'phone' => '0559998877'])->assertStatus(422)->assertJsonValidationErrors('pay_link.methods');
        $this->assertSame(0, PayRequest::count());

        $this->sell(['methods' => ['mada'], 'phone' => '0559998877'])->assertCreated();
        $req = PayRequest::sole();
        $req->update(['methods' => ['mada', 'tamara']]); // رابط قديم فيه تمارا مع البطاقات
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertDontSee('data-pay="tamara"', false);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'tamara'])->assertSessionHas('error');
        $this->assertSame(0, OnlinePayment::where('provider', 'tamara')->count());
    }

    public function test_approval_in_tamara_issues_the_invoice(): void
    {
        $before = Invoice::count();
        $this->sell(['methods' => ['tamara'], 'phone' => '0559998877'])->assertCreated();
        $req = PayRequest::sole();
        $p = OnlinePayment::sole();
        $this->assertSame($before, Invoice::count());

        BnplSimulator::decide($p->gateway_id, true);
        $this->postJson(route('payments.bnpl.notify', 'tamara'), ['order_id' => $p->gateway_id, 'event_type' => 'order_approved'])->assertOk();

        $this->assertSame('paid', $p->fresh()->status);
        $invoice = Invoice::findOrFail($req->fresh()->invoice_id);
        $this->assertSame(['paid', 'paid'], [$req->fresh()->status, $invoice->payment_status]);
        $this->assertSame('tamara', $invoice->payments->sole()->meta['provider']);

        // الإيصال الحراري عربي ولو كانت واجهة الكاشير بالإنجليزية، وصفحته بعرض المنطقة القابلة للطباعة فلا يُقص طرفه
        $this->owner->update(['ui_prefs' => ['locale' => 'en']]);
        $this->actingAs($this->owner->fresh())->get(route('invoices.print', $invoice).'?format=thermal&width=80&copy=reprint')->assertOk()
            ->assertSee('رابط الدفع — تمارا')->assertSee('نسخة — إعادة طباعة')->assertDontSee('Payment link')->assertDontSee('Copy — reprint')
            ->assertSee('@page { size: 72mm 297mm; margin: 0; }', false)->assertSee("const width = 80;", false)
            ->assertSee("document.documentElement.dataset.printPage = width + 'x' + mm", false); // تطبيق سطح المكتب يطبع بالمقاس نفسه (TAS-3273)
        $this->get(route('invoices.print', $invoice).'?format=thermal&width=58')->assertSee('@page { size: 48mm 297mm; margin: 0; }', false);
    }

    public function test_cancelling_voids_the_tamara_session_and_a_decline_closes_the_request(): void
    {
        $this->sell(['methods' => ['tamara'], 'phone' => '0559998877'])->assertCreated();
        $req = PayRequest::sole();
        $p = OnlinePayment::sole();
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.cancel', $req))->assertOk()->assertJsonPath('pay_link.state', 'cancelled');
        $this->assertSame(['failed', 'canceled'], [$p->fresh()->status, BnplSimulator::find($p->gateway_id)['status']]);

        // رفضت تمارا العميل: يُغلق الطلب في نقطة البيع بلا فاتورة
        $this->sell(['methods' => ['tamara'], 'phone' => '0551112233'])->assertCreated();
        $req2 = PayRequest::latest('id')->first();
        $p2 = OnlinePayment::latest('id')->first();
        BnplSimulator::decide($p2->gateway_id, false);
        $this->postJson(route('payments.bnpl.notify', 'tamara'), ['order_id' => $p2->gateway_id, 'event_type' => 'order_declined'])->assertOk();
        $this->assertSame(['failed', 'cancelled', null], [$p2->fresh()->status, $req2->fresh()->status, $req2->fresh()->invoice_id]);
    }

    public function test_an_ineligible_customer_gets_no_request(): void
    {
        $this->sell(['methods' => ['tamara'], 'phone' => '0504591298'])->assertStatus(422)->assertJsonValidationErrors('pay_link.methods');
        $this->assertSame('cancelled', PayRequest::sole()->status);
    }
}
