<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\PlatformAdmin;
use App\Models\Product;
use App\Models\StorePayout;
use App\Models\StoreWalletEntry;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** مرجع كل حركة في كشف التسوية ومحفظة المدفوعات (TAS-3426): فاتورة رابط نقطة البيع، وإشعار الدائن للاسترداد، وما رُدّ من المتجر مباشرة */
class StorePayoutReferenceTest extends TestCase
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
        $req = PayRequest::latest('id')->firstOrFail();
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::latest('id')->firstOrFail();
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]));

        return [Invoice::findOrFail($req->fresh()->invoice_id), $p->fresh()];
    }

    private function giveBack(Invoice $invoice, string $method, float $qty): Invoice
    {
        $id = $this->actingAs($this->owner)->postJson(route('pos.returns.store'), [
            'cash_register_id' => $this->register->id, 'invoice_id' => $invoice->id,
            'items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => $qty]],
            'refund' => ['method' => $method],
        ])->assertCreated()->json('id');

        return Invoice::findOrFail($id);
    }

    public function test_every_entry_has_a_reference_that_opens_its_document_and_a_cash_return_is_explained(): void
    {
        // فاتورة أُرجع نصفها إلى البطاقة، وأخرى أُرجعت كلها نقدًا من درج المتجر
        [$card, $p1] = $this->cardInvoice();
        $cardNote = $this->giveBack($card, 'online', 1);
        [$cash, $p2] = $this->cardInvoice();
        $cashNote = $this->giveBack($cash, 'cash', 2);
        $payout = StorePayout::create(['establishment_id' => $this->owner->establishment_id, 'number' => 'PO-TEST-001', 'status' => 'pending']);
        StoreWalletEntry::where('establishment_id', $this->owner->establishment_id)->update(['store_payout_id' => $payout->id]);
        StoreWalletEntry::create(['establishment_id' => $this->owner->establishment_id, 'store_payout_id' => $payout->id, 'kind' => 'transfer', 'amount' => -25, 'description' => 'رسوم تحويل التسوية PO-TEST-001']);

        // المراجع: الدفعة برقم فاتورتها، والاسترداد بإشعار الدائن، ورسوم التحويل برقم التسوية، فلا حركة بلا مرجع
        $entries = $payout->load(StorePayout::STATEMENT)->entries;
        $this->assertSame($card->number, $entries->firstWhere(fn ($e) => $e->kind === 'payment' && $e->online_payment_id === $p1->id)->reference()['label']);
        $this->assertSame($cardNote->number, $entries->firstWhere(fn ($e) => $e->kind === 'refund' && $e->online_payment_id === $p1->id)->reference()['label']);
        $this->assertSame('PO-TEST-001', $entries->firstWhere('kind', 'transfer')->reference()['label']);
        $this->assertFalse($entries->contains(fn ($e) => $e->reference()['label'] === null));

        // المرتجع نقدًا يبقى مستحقًا للمتجر ويُوضَّح بجانب دفعته، والمرتجع إلى البطاقة لا يُوضَّح (حركة استرداده في الكشف)
        $cashPayment = $entries->firstWhere(fn ($e) => $e->kind === 'payment' && $e->online_payment_id === $p2->id)->reference();
        $this->assertSame([[$cashNote->number], (float) $cash->total], [$cashPayment['returned']['numbers'], $cashPayment['returned']['amount']]);
        $this->assertNull($entries->firstWhere(fn ($e) => $e->kind === 'payment' && $e->online_payment_id === $p1->id)->reference()['returned']);
        $this->assertSame(0, StoreWalletEntry::where('online_payment_id', $p2->id)->where('kind', 'refund')->count());

        // الأدمن: الكشف بالمراجع روابطَ، والفاتورة والإشعار يُفتحان للقراءة، وما ليس مرجعًا في الكشف لا يُفتح
        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $page = $this->actingAs($admin, 'platform')->get(route('admin.store-payments.show', $payout))->assertOk()
            ->assertSee(route('admin.store-payments.invoice', [$payout, $card]), false)->assertSee(route('admin.store-payments.invoice', [$payout, $cardNote]), false)
            ->assertSee('data-returned', false)->assertSee($cashNote->number)->getContent();
        $this->assertStringContainsString('المرجع', $page);
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.invoice', [$payout, $card]))->assertOk()->assertSee($card->number)->assertDontSee('data-wallet-offer', false)->assertDontSee('data-made-with', false);
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.invoice', [$payout, $cardNote]))->assertOk()->assertSee($cardNote->number);
        $other = Invoice::findOrFail($this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 100]]])->assertCreated()->json('id'));
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.invoice', [$payout, $other]))->assertNotFound();

        // المنشأة: الكشف والمحفظة بالمراجع نفسها، وتفتح صفحة الفاتورة عندها
        $this->actingAs($this->owner)->get(route('online-stores.wallet.payout', $payout))->assertOk()->assertSee(route('invoices.show', $card), false)->assertSee('data-returned', false);
        $this->actingAs($this->owner)->get(route('online-stores.wallet'))->assertOk()->assertSee(route('invoices.show', $cardNote), false)->assertSee($cash->number);
    }
}
