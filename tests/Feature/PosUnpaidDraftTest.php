<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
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

/** الطلب الذي لم يكتمل دفعه لا يُلغى: يبقى مسودة «لم يتم الدفع» يكمل الكاشير دفعها من نقطة البيع أو يحذفها (TAS-3279) */
class PosUnpaidDraftTest extends TestCase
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
            'slug' => 'pos-draft', 'name' => 'متجر المسودات', 'is_active' => true, 'pickup' => true,
            'addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
    }

    private function sale(array $payments, array $extra = [])
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => $payments,
        ] + $extra);
    }

    private function link(array $methods = ['mada'], array $extra = [])
    {
        return $this->sale([['method' => 'link', 'amount' => 100000]], ['pay_link' => ['methods' => $methods, 'phone' => '0551234567'],
            'pos_state' => ['cart' => [['id' => $this->product->id, 'qty' => 2, 'name' => $this->product->name]], 'note' => 'ملاحظة السلة']] + $extra);
    }

    private function stock(): float
    {
        return (float) DB::table('stock_levels')->where('location_id', $this->register->location_id)->where('product_id', $this->product->id)->value('quantity');
    }

    private function drafts(): array
    {
        return collect($this->actingAs($this->owner)->getJson(route('pos.pay-links.index', ['register' => $this->register->id]))->assertOk()->json('links'))
            ->where('draft', true)->pluck('pay_request_id')->all();
    }

    public function test_cancelled_link_stays_an_unpaid_draft_and_the_cashier_completes_it_with_cash(): void
    {
        $invoices = Invoice::count();
        $stock = $this->stock();
        $this->link()->assertCreated();
        $req = PayRequest::sole();
        $this->assertSame([], $this->drafts()); // ما زال ينتظر الدفع

        $this->actingAs($this->owner)->postJson(route('pos.pay-links.cancel', $req))->assertOk()
            ->assertJsonPath('draft', true)->assertJsonPath('pay_link.state_label', 'لم يتم الدفع');
        // لا فاتورة ولا مخزون ولا قيد: مسودة فقط، تظهر في نقطة البيع وصفحة الفواتير
        $this->assertSame([$invoices, $stock], [Invoice::count(), $this->stock()]);
        $this->assertSame([$req->id], $this->drafts());
        $this->actingAs($this->owner)->get(route('invoices.index'))->assertOk()->assertSee('data-unpaid-drafts', false)->assertSee($req->reference())
            ->assertSee(route('pos', ['register' => $this->register->id, 'draft' => $req->id]));

        // «إكمال الدفع»: السلة كما كانت، والسطور للعميل بلا لقطة
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.resume', $req))->assertOk()
            ->assertJsonPath('cart.note', 'ملاحظة السلة')->assertJsonPath('items.0.product_id', $this->product->id)->assertJsonPath('code', $req->reference());

        $total = (float) $req->amount;
        $data = $this->sale([['method' => 'cash', 'amount' => $total]], ['draft_id' => $req->id])->assertCreated()->json();
        $invoice = Invoice::where('number', $data['number'])->firstOrFail();
        $this->assertSame('paid', $invoice->payment_status);
        $this->assertEqualsWithDelta($stock - 2, $this->stock(), 0.001);
        $req->refresh();
        $this->assertNotNull($req->draft_closed_at);
        $this->assertSame($invoice->id, $req->draft_invoice_id);
        $this->assertFalse($req->isUnpaidDraft());
        $this->assertSame([], $this->drafts());
        $row = collect($this->actingAs($this->owner)->getJson(route('pos.pay-links.index', ['register' => $this->register->id]))->json('links'))->firstWhere('pay_request_id', $req->id);
        $this->assertSame([$invoice->number, null, 'دُفع بطريقة أخرى'], [$row['completed']['number'], $row['invoice'], $row['pay_link']['state_label']]);
        $this->actingAs($this->owner)->get(route('invoices.index'))->assertOk()->assertDontSee('data-unpaid-drafts', false);

        // لا تُكمل مرتين (جهاز آخر)
        $this->sale([['method' => 'cash', 'amount' => $total]], ['draft_id' => $req->id])->assertStatus(422)->assertJsonValidationErrors('draft_id');
        $this->assertSame($invoices + 1, Invoice::count());
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.resume', $req))->assertStatus(409);
    }

    public function test_offline_sale_of_a_draft_closed_on_another_device_is_still_recorded(): void
    {
        $this->link()->assertCreated();
        $req = PayRequest::sole();
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.resume', $req))->assertOk();
        $total = (float) $req->amount;
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.discard', $req))->assertOk(); // حُذفت من جهاز آخر في أثناء الانقطاع

        // البيع بلا اتصال دُفع نقدًا فعلًا: يُسجَّل ولا يُرفض، والمسودة تبقى محذوفة
        $data = $this->sale([['method' => 'cash', 'amount' => $total]], ['draft_id' => $req->id, 'offline_at' => now()->subMinutes(5)->toIso8601String()])
            ->assertCreated()->json();
        $this->assertSame('paid', Invoice::where('number', $data['number'])->value('payment_status'));
        $this->assertNull($req->fresh()->draft_invoice_id);
    }

    public function test_expired_link_becomes_a_draft_and_resuming_it_stops_a_late_payment(): void
    {
        $invoices = Invoice::count();
        $this->link()->assertCreated();
        $req = PayRequest::sole();
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::sole();
        $this->travel(2)->days();
        $this->assertSame('expired', $req->fresh()->state());
        $this->assertSame([$req->id], $this->drafts());

        // الإكمال يلغي الرابط المنتهي، فالدفعة المتأخرة تُسترد ولا تصدر بها فاتورة ثانية
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.resume', $req))->assertOk();
        $this->assertSame('cancelled', $req->fresh()->status);
        $this->sale([['method' => 'cash', 'amount' => (float) $req->amount]], ['draft_id' => $req->id])->assertCreated();
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031']);
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]));
        $this->assertSame($invoices + 1, Invoice::count());
        $this->assertNull($req->fresh()->invoice_id);
    }

    public function test_declined_tabby_stays_a_draft_and_can_be_deleted_or_sent_again(): void
    {
        $invoices = Invoice::count();
        $this->link(['tabby'])->assertCreated();
        $req = PayRequest::sole();
        $p = OnlinePayment::sole();
        BnplSimulator::decide($p->gateway_id, false);
        app(StorePayments::class)->verify($p->fresh());
        $this->assertSame(['failed', 'cancelled'], [$p->fresh()->status, $req->fresh()->status]);
        $this->assertSame([$req->id], $this->drafts());

        // يُرسل برابط جديد من المسودة: القديمة تُغلق، والجديد يحفظ السلة
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.resume', $req))->assertOk();
        $this->link(['mada'], ['draft_id' => $req->id])->assertCreated();
        $new = PayRequest::latest('id')->first();
        $this->assertNotSame($req->id, $new->id);
        $this->assertNotNull($req->fresh()->draft_closed_at);
        $this->assertNull($req->fresh()->draft_invoice_id);
        $this->assertSame('ملاحظة السلة', $new->sale['cart']['note']);
        $this->assertArrayNotHasKey('pos_state', $new->sale['data']);

        // الجديد يُلغى فيصير مسودة، ثم يحذفها الكاشير بلا أثر
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.cancel', $new))->assertOk();
        $this->assertSame([$new->id], $this->drafts());
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.discard', $new))->assertOk()->assertJsonPath('draft', false);
        $this->assertSame([], $this->drafts());
        $this->assertSame($invoices, Invoice::count());
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.discard', $new))->assertStatus(409);
    }

    public function test_paid_link_is_never_a_draft_and_drafts_belong_to_their_store(): void
    {
        $this->link()->assertCreated();
        $req = PayRequest::sole();
        $req->update(['status' => 'paid', 'paid_at' => now()]);
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.resume', $req))->assertStatus(409);
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.discard', $req))->assertStatus(409);

        $req->update(['status' => 'cancelled']);
        $other = User::factory()->create(['establishment_id' => \App\Models\Establishment::create(['name' => 'منشأة أخرى'])->id, 'role' => 'owner']);
        $this->actingAs($other)->postJson(route('pos.pay-links.resume', $req))->assertNotFound();
        $this->actingAs($other)->postJson(route('pos.pay-links.discard', $req))->assertNotFound();
        $this->assertTrue($req->fresh()->isUnpaidDraft());
    }
}
