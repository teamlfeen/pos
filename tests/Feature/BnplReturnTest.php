<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\Product;
use App\Models\User;
use App\Payments\BnplSimulator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** مرتجع فاتورة مدفوعة بتمارا أو تابي (TAS-3200): الرد عبر المزود نفسه أو الاستبدال، حسب سياسة المنشأة */
class BnplReturnTest extends TestCase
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
        $this->product->update(['price' => 50]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
    }

    /** فاتورة دُفعت برابط تمارا من نقطة البيع واعتمدتها تمارا */
    private function tamaraInvoice(): array
    {
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => [['method' => 'link', 'amount' => 100000]],
            'pay_link' => ['methods' => ['tamara'], 'phone' => '0559998877'],
        ])->assertCreated();
        $p = OnlinePayment::sole();
        BnplSimulator::decide($p->gateway_id, true);
        $this->postJson(route('payments.bnpl.notify', 'tamara'), ['order_id' => $p->gateway_id, 'event_type' => 'order_approved'])->assertOk();

        return [Invoice::findOrFail(PayRequest::sole()->invoice_id), $p->fresh()];
    }

    private function policy(string $mode): void
    {
        $est = Establishment::findOrFail($this->owner->establishment_id);
        $s = $est->settings ?? [];
        $s['policies']['returns']['bnpl_refund'] = $mode;
        $est->update(['settings' => $s]);
    }

    private function giveBack(Invoice $invoice, string $method, float $qty = 1)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.returns.store'), [
            'cash_register_id' => $this->register->id, 'invoice_id' => $invoice->id,
            'items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => $qty]],
            'refund' => ['method' => $method],
        ]);
    }

    public function test_lookup_shows_tamara_and_the_refund_goes_back_through_tamara(): void
    {
        [$invoice, $p] = $this->tamaraInvoice();
        $total = (float) $invoice->total;
        $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => $invoice->number]))->assertOk()
            ->assertJsonPath('bnpl.0.name', 'تمارا')->assertJsonPath('bnpl.0.online', true)->assertJsonPath('bnpl_refund', 'same_or_exchange');

        $res = $this->giveBack($invoice, 'bnpl')->assertCreated();
        $this->assertEquals([['method' => 'transfer', 'amount' => $total / 2, 'label' => 'تمارا']], $res->json('refunds'));
        $this->assertEqualsWithDelta($total / 2, (float) $p->fresh()->refunded_amount, 0.001);
        $this->assertEqualsWithDelta($total / 2, (float) (BnplSimulator::find($p->gateway_id)['refunded'] ?? 0), 0.001);
        $pay = Invoice::findOrFail($res->json('id'))->payments->sole();
        $this->assertSame(['auto', $invoice->payments->sole()->id], [$pay->meta['refund'], $pay->meta['bnpl_of']]);
        $this->assertSame('استرداد عبر تمارا', $pay->methodLabel([]));

        // الباقي للرد ينقص، ولا يُرد أكثر مما دُفع
        $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => $invoice->number]))->assertJsonPath('bnpl.0.left', fn ($v) => abs($v - $total / 2) < 0.001);
        $this->giveBack($invoice, 'bnpl')->assertCreated();
        $this->assertEqualsWithDelta($total, (float) $p->fresh()->refunded_amount, 0.001);
    }

    public function test_cash_is_not_paid_out_for_a_tamara_invoice_unless_the_policy_allows_any_method(): void
    {
        [$invoice, $p] = $this->tamaraInvoice();
        $cash = DB::table('cash_movements')->where('method', 'cash')->where('direction', 'out')->count();

        // السياسة الافتراضية: حصة تمارا تُرد عبرها ولو اختار الكاشير النقد
        $res = $this->giveBack($invoice, 'cash')->assertCreated();
        $this->assertSame(['transfer'], array_column(array_filter($res->json('refunds'), fn ($r) => $r['amount'] > 0), 'method'));
        $this->assertSame($cash, DB::table('cash_movements')->where('method', 'cash')->where('direction', 'out')->count());
        $this->assertGreaterThan(0, (float) $p->fresh()->refunded_amount);

        $this->policy('any');
        $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => $invoice->number]))->assertJsonPath('bnpl_refund', 'any');
        $before = (float) $p->fresh()->refunded_amount;
        $res = $this->giveBack($invoice, 'cash')->assertCreated();
        $this->assertEquals([['method' => 'cash', 'amount' => (float) $invoice->total / 2]], array_map(fn ($r) => ['method' => $r['method'], 'amount' => $r['amount']], array_values(array_filter($res->json('refunds'), fn ($r) => $r['amount'] > 0))));
        $this->assertSame($before, (float) $p->fresh()->refunded_amount);
    }

    public function test_exchange_follows_the_policy(): void
    {
        [$invoice, $p] = $this->tamaraInvoice();
        $this->giveBack($invoice, 'exchange')->assertCreated()->assertJsonPath('exchange', true)->assertJsonPath('credit.balance', fn ($b) => abs($b - (float) $invoice->total / 2) < 0.001);
        $this->assertSame(0.0, (float) $p->fresh()->refunded_amount);

        $this->policy('same');
        $this->giveBack($invoice, 'exchange')->assertUnprocessable()->assertJsonValidationErrors('refund');
        $this->assertSame(1, GiftCard::count());
    }

    public function test_a_refusal_from_tamara_cancels_the_whole_return(): void
    {
        [$invoice, $p] = $this->tamaraInvoice();
        $p->update(['gateway_id' => null]); // تمارا لا تعرف الطلب = يُرفض الاسترداد
        $notes = Invoice::where('kind', 'credit_note')->count();
        $stock = (float) DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->value('quantity');

        $this->giveBack($invoice, 'bnpl')->assertUnprocessable()->assertJsonValidationErrors('refund');
        $this->assertSame($notes, Invoice::where('kind', 'credit_note')->count());
        $this->assertSame($stock, (float) DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->value('quantity'));
    }

    public function test_manual_bnpl_payment_is_refunded_on_its_account_without_calling_the_provider(): void
    {
        $acc = FinancialAccount::where('establishment_id', $this->owner->establishment_id)->where('type', 'bnpl')->firstOrFail();
        [$tamara] = $this->tamaraInvoice(); // الإجمالي نفسه لصنفين
        $id = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => [['method' => 'transfer', 'amount' => (float) $tamara->total, 'financial_account_id' => $acc->id, 'reference' => 'TM-77']],
        ])->assertCreated()->json('id');
        $invoice = Invoice::findOrFail($id);

        $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => $invoice->number]))->assertJsonPath('bnpl.0.name', $acc->name)->assertJsonPath('bnpl.0.online', false);
        $res = $this->giveBack($invoice, 'bnpl', 2)->assertCreated();
        $pay = Invoice::findOrFail($res->json('id'))->payments->sole();
        $this->assertSame(['transfer', $acc->id, 'manual'], [$pay->method, $pay->financial_account_id, $pay->meta['refund']]);
        $this->assertEqualsWithDelta((float) $invoice->total, (float) $pay->amount, 0.001);
        $this->assertSame(0.0, (float) OnlinePayment::sum('refunded_amount'));
        // لا يُرد مرة ثانية
        $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => $invoice->number]))->assertJsonPath('bnpl.0.left', 0);
    }

    public function test_invoice_without_bnpl_rejects_the_bnpl_method_and_the_policy_is_saved(): void
    {
        $id = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
        ])->assertCreated()->json('id');
        $this->giveBack(Invoice::findOrFail($id), 'bnpl')->assertUnprocessable()->assertJsonValidationErrors('refund');

        $this->actingAs($this->owner)->put(route('sales-policies.update', 'returns'), ['enabled' => 1, 'bnpl_refund' => 'same'])->assertSessionHasNoErrors();
        $this->assertSame('same', Establishment::findOrFail($this->owner->establishment_id)->settings['policies']['returns']['bnpl_refund']);
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'returns'), ['bnpl_refund' => 'nope'])->assertSessionHasErrors('bnpl_refund');
    }
}
