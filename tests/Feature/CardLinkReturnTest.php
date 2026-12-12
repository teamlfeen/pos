<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\Product;
use App\Models\StoreWalletEntry;
use App\Models\User;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** مرتجع فاتورة دُفعت برابط دفع بالبطاقة (TAS-3358): الرد إلى البطاقة نفسها عبر بوابة الدفع */
class CardLinkReturnTest extends TestCase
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
            'slug' => 'pos-card', 'name' => 'متجر البطاقات', 'is_active' => true, 'pickup' => true,
            'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 50]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
    }

    /** فاتورة صنفين دفعها العميل بمدى من رابط نقطة البيع */
    private function cardInvoice(): array
    {
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => [['method' => 'link', 'amount' => 100000]],
            'pay_link' => ['methods' => ['mada'], 'phone' => '0551234567'],
        ])->assertCreated();
        $req = PayRequest::sole();
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::sole();
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]));

        return [Invoice::findOrFail($req->fresh()->invoice_id), $p->fresh()];
    }

    private function giveBack(Invoice $invoice, string $method, float $qty = 1)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.returns.store'), [
            'cash_register_id' => $this->register->id, 'invoice_id' => $invoice->id,
            'items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => $qty]],
            'refund' => ['method' => $method],
        ]);
    }

    private function stock(): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->value('quantity');
    }

    public function test_full_return_goes_back_to_the_card_through_the_gateway(): void
    {
        [$invoice, $p] = $this->cardInvoice();
        $total = (float) $invoice->total;
        $this->assertSame('paid', $p->status);
        $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => $invoice->number]))->assertOk()
            ->assertJsonPath('cards.0.left', fn ($v) => abs($v - $total) < 0.001)->assertJsonPath('bnpl', []);

        $res = $this->giveBack($invoice, 'online', 2)->assertCreated();
        $this->assertSame(['transfer'], array_column(array_filter($res->json('refunds'), fn ($r) => $r['amount'] > 0), 'method'));
        $this->assertStringStartsWith('رد إلى البطاقة', $res->json('refunds.0.label'));
        $this->assertEqualsWithDelta($total, (float) $p->fresh()->refunded_amount, 0.001);

        // سطر الرد على حساب البوابة نفسه بمرجع العملية، والمحفظة تُعكس، والقيد على حساب البوابة
        $note = Invoice::findOrFail($res->json('id'));
        $pay = $note->payments->sole();
        $this->assertSame([StorePayments::account($p)->id, $p->id, 'auto'], [$pay->financial_account_id, $pay->meta['card_of'], $pay->meta['refund']]);
        $this->assertStringContainsString((string) $p->merchant_reference, (string) $pay->reference);
        $this->assertEqualsWithDelta(-$total, (float) StoreWalletEntry::where('online_payment_id', $p->id)->where('kind', 'refund')->sum('amount'), 0.001);
        // حساب البوابة في الدفاتر: مدين بالبيع ودائن بالرد، فيصير صفرًا
        $gateway = DB::table('journal_lines')->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('ledger_accounts.financial_account_id', $pay->financial_account_id)->selectRaw('SUM(debit) as d, SUM(credit) as c')->first();
        $this->assertEqualsWithDelta($total, (float) $gateway->c, 0.001);
        $this->assertEqualsWithDelta(0, (float) $gateway->d - (float) $gateway->c, 0.001);

        // يظهر في الإشعار وطباعته
        $this->actingAs($this->owner)->get(route('invoices.show', $note))->assertOk()->assertSee('رد إلى البطاقة');
        $this->actingAs($this->owner)->get(route('invoices.print', $note))->assertOk()->assertSee('رد إلى البطاقة');
        $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => $invoice->number]))->assertJsonPath('cards.0.left', 0);
    }

    public function test_partial_return_refunds_only_its_share_and_cannot_exceed_what_is_left(): void
    {
        [$invoice, $p] = $this->cardInvoice();
        $half = (float) $invoice->total / 2;
        $this->giveBack($invoice, 'online')->assertCreated();
        $this->assertEqualsWithDelta($half, (float) $p->fresh()->refunded_amount, 0.001);

        // استُرد جزء من الباقي من لوحة المتجر مباشرة: لا يُرد إلى البطاقة أكثر مما بقي لدى البوابة
        $p->update(['refunded_amount' => (float) $p->fresh()->refunded_amount + 10]);
        $notes = Invoice::where('kind', 'credit_note')->count();
        $this->giveBack($invoice, 'online')->assertUnprocessable()->assertJsonValidationErrors('refund')
            ->assertJsonPath('errors.refund.0', fn ($m) => str_contains($m, number_format($half - 10, 2)));
        $this->assertSame($notes, Invoice::where('kind', 'credit_note')->count());
        // والفرق بطريقة أخرى
        $this->giveBack($invoice, 'cash')->assertCreated();
    }

    public function test_a_gateway_refusal_shows_its_message_and_creates_no_return(): void
    {
        [$invoice, $p] = $this->cardInvoice();
        config(['hyperpay.mode' => 'test', 'hyperpay.token' => 'tok']);
        Http::fake(['eu-test.oppwa.com/v1/payments/*' => Http::response(['result' => ['code' => '700.400.200', 'description' => 'cannot refund (refund volume exceeded)']])]);
        $notes = Invoice::where('kind', 'credit_note')->count();
        $stock = $this->stock();

        $this->giveBack($invoice, 'online')->assertUnprocessable()
            ->assertJsonPath('errors.refund.0', fn ($m) => str_contains($m, 'cannot refund (refund volume exceeded)'));
        Http::assertSent(fn ($r) => str_contains($r->url(), '/v1/payments/'.$p->gateway_id) && $r['paymentType'] === 'RF');
        $this->assertSame($notes, Invoice::where('kind', 'credit_note')->count());
        $this->assertSame($stock, $this->stock());
        $this->assertSame(0.0, (float) $p->fresh()->refunded_amount);
    }

    public function test_invoice_not_paid_by_card_link_rejects_the_card_refund(): void
    {
        $id = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
        ])->assertCreated()->json('id');
        $invoice = Invoice::findOrFail($id);
        $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => $invoice->number]))->assertJsonPath('cards', []);
        $this->giveBack($invoice, 'online')->assertUnprocessable()->assertJsonValidationErrors('refund');
    }

    public function test_invoice_page_offers_the_card_refund_by_default(): void
    {
        [$invoice, $p] = $this->cardInvoice();
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee('value="online" selected', false);
        $this->actingAs($this->owner)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id,
            'items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 1]],
            'refund' => ['method' => 'online'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEqualsWithDelta((float) $invoice->total / 2, (float) $p->fresh()->refunded_amount, 0.001);
    }
}
