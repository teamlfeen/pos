<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\DisplayPairing;
use App\Models\Invoice;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\TerminalTransaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** مرتجع فاتورة دُفعت «شبكة» بنير باي: يُرد إلى البطاقة نفسها على شاشة العميل، ثم يصدر الإشعار بعملية الاسترداد (BUG-5211) */
class NearPayReturnTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private CashRegister $register;

    private PaymentTerminal $terminal;

    private DisplayPairing $screen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        DB::table('stock_levels')->update(['quantity' => 100]);
        $this->cashier = User::where('email', 'cashier@lfeen.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->firstOrFail();
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $key);
        // جهاز نير باي وحده في الفرع، فلا جهاز يدوي للرد عليه (حالة البلاغ)
        PaymentTerminal::where('branch_id', $this->register->branch_id)->update(['is_active' => false]);
        $this->terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->firstOrFail();
        $this->terminal->update(['integration' => 'integrated', 'driver' => 'nearpay', 'terminal_id' => 'PS239210', 'cash_register_id' => null, 'is_active' => true,
            'connection' => ['np_env' => 'sandbox', 'np_login' => 'jwt', 'np_owner' => 'client', 'np_uuid' => '7c2f8a51-3b6d-4e1f-9a0c-5d4e3b2a1f00', 'np_key' => $key]]);
        $this->screen = DisplayPairing::create([
            'cash_register_id' => $this->register->id, 'origin' => 'pos', 'status' => 'paired', 'paired_at' => now(), 'card_reader' => 'on',
            'token' => Str::random(40), 'secret' => Str::random(48), 'last_seen_at' => now(),
        ]);
    }

    /** يمرّر العملية على الشاشة كما يفعل التطبيق: تلتقطها ثم ترسل النتيجة */
    private function onScreen(array $result): array
    {
        auth()->logout();
        $pay = $this->getJson(route('screens.state', $this->screen->secret))->assertOk()->json('pay');
        $this->postJson($pay['claim_url'], ['nfc' => 'on', 'app' => 'lfeen'])->assertOk();
        $this->postJson($pay['result_url'], $result)->assertOk();

        return $pay;
    }

    /** فاتورة 80 مدفوعة بنير باي على شاشة العميل */
    private function paidInvoice(): Invoice
    {
        $uuid = $this->actingAs($this->cashier)->postJson(route('terminals.bridge.start', $this->terminal), ['cash_register_id' => $this->register->id, 'amount' => 80])->assertOk()->json('uuid');
        $this->onScreen(['status' => 'approved', 'rrn' => '601234567890', 'auth_code' => 'A1B2C3', 'card_scheme' => 'mada', 'masked_pan' => '446404******1234', 'amount' => 80]);
        $p = Product::first();
        $p->update(['price' => 80]);
        $id = $this->actingAs($this->cashier)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => 80, 'payment_terminal_id' => $this->terminal->id, 'terminal_transaction' => $uuid]]])->assertCreated()->json('id');

        return Invoice::findOrFail($id);
    }

    private function lookup(Invoice $invoice)
    {
        return $this->actingAs($this->cashier)->getJson(route('pos.returns.lookup', ['q' => $invoice->number]))->assertOk();
    }

    private function store(Invoice $invoice, array $refund)
    {
        return $this->actingAs($this->cashier)->postJson(route('pos.returns.store'), ['cash_register_id' => $this->register->id, 'invoice_id' => $invoice->id,
            'items' => $invoice->items->map(fn ($i) => ['invoice_item_id' => $i->id, 'quantity' => (float) $i->quantity])->all(), 'refund' => $refund]);
    }

    public function test_the_card_is_refunded_on_the_customer_screen_and_the_return_uses_that_refund(): void
    {
        $invoice = $this->paidInvoice();
        $purchase = $invoice->payments->first()->meta['terminal_transaction'];
        $look = $this->lookup($invoice)->assertJsonPath('tap.0.left', 80)->assertJsonPath('tap.0.label', 'مدى');
        $total = (float) $invoice->total;

        // بلا عملية استرداد: لا يُسجَّل ردٌّ بالشبكة على جهاز غير موجود
        $this->store($invoice, ['method' => 'card'])->assertUnprocessable();

        $start = $this->actingAs($this->cashier)->postJson($look->json('tap_url'), ['cash_register_id' => $this->register->id, 'amount' => $total])
            ->assertOk()->assertJsonPath('terminal.mode', 'screen');
        $pay = $this->onScreen(['status' => 'approved', 'rrn' => '709876543210', 'auth_code' => 'R1', 'card_scheme' => 'mada', 'masked_pan' => '446404******1234', 'amount' => $total]);
        $this->assertSame(['refund', $purchase, $start->json('uuid')], [$pay['type'], $pay['refund_of'], $pay['uuid']]);
        $this->actingAs($this->cashier)->getJson($start->json('status_url'))->assertJson(['status' => 'approved']);

        $out = CashMovement::where('reference', '709876543210')->get();
        $note = Invoice::findOrFail($this->store($invoice, ['method' => 'card', 'terminal_transaction' => $start->json('uuid')])->assertCreated()->json('id'));
        $payment = $note->payments->firstWhere('method', 'card');
        $this->assertSame(['709876543210', $start->json('uuid'), $purchase, $this->terminal->id], [$payment->reference, $payment->meta['terminal_transaction'], $payment->meta['refund_of'], $payment->payment_terminal_id]);
        // حركة واحدة على حساب الجهاز، مربوطة بالإشعار
        $this->assertCount(1, $out);
        $this->assertSame([1, 'out', $note->id], [CashMovement::where('reference', '709876543210')->count(), $out[0]->direction, (int) $out[0]->fresh()->source_id]);
        $this->assertSame($payment->cash_movement_id, $out[0]->id);
    }

    public function test_a_refund_is_not_reused_nor_larger_than_what_is_left(): void
    {
        $invoice = $this->paidInvoice();
        $url = $this->lookup($invoice)->json('tap_url');
        $total = (float) $invoice->total;

        $this->actingAs($this->cashier)->postJson($url, ['cash_register_id' => $this->register->id, 'amount' => 81])->assertUnprocessable()->assertJsonValidationErrors('amount');

        // استرداد بمبلغ آخر غير مبلغ المرتجع لا يُصدر الإشعار
        $part = $this->actingAs($this->cashier)->postJson($url, ['cash_register_id' => $this->register->id, 'amount' => 10])->assertOk()->json('uuid');
        $this->onScreen(['status' => 'approved', 'rrn' => '700000000001', 'card_scheme' => 'mada', 'amount' => 10]);
        $this->store($invoice, ['method' => 'card', 'terminal_transaction' => $part])->assertUnprocessable()->assertJsonValidationErrors('refund');
        $this->assertSame(0, Invoice::where('original_invoice_id', $invoice->id)->count());
        $this->lookup($invoice)->assertJsonPath('tap.0.left', 70);

        // رفضت البطاقة: لا حركة، ولا يُصدر بها
        $declined = $this->actingAs($this->cashier)->postJson($url, ['cash_register_id' => $this->register->id, 'amount' => $total])->assertUnprocessable()->json('uuid');
        $this->assertNull($declined); // الباقي 70 فقط

        $other = $this->paidInvoice();
        $tx = $this->actingAs($this->cashier)->postJson($this->lookup($other)->json('tap_url'), ['cash_register_id' => $this->register->id, 'amount' => (float) $other->total])->assertOk()->json('uuid');
        $this->onScreen(['status' => 'declined', 'response_code' => '51']);
        $this->store($other, ['method' => 'card', 'terminal_transaction' => $tx])->assertUnprocessable();
        // استرداد فاتورة أخرى لا يُستعمل هنا
        $tx2 = $this->actingAs($this->cashier)->postJson($this->lookup($other)->json('tap_url'), ['cash_register_id' => $this->register->id, 'amount' => (float) $other->total])->assertOk()->json('uuid');
        $this->onScreen(['status' => 'approved', 'rrn' => '700000000002', 'card_scheme' => 'mada', 'amount' => (float) $other->total]);
        $this->store($invoice, ['method' => 'card', 'terminal_transaction' => $tx2])->assertUnprocessable();
        $this->store($other, ['method' => 'card', 'terminal_transaction' => $tx2])->assertCreated();
        $this->store($other, ['method' => 'card', 'terminal_transaction' => $tx2])->assertUnprocessable();
    }

    public function test_an_unreadable_card_scheme_from_the_device_is_not_stored(): void
    {
        $this->actingAs($this->cashier)->postJson(route('terminals.bridge.start', $this->terminal), ['cash_register_id' => $this->register->id, 'amount' => 20])->assertOk();
        $this->onScreen(['status' => 'approved', 'rrn' => '744826000000', 'card_scheme' => 'CardScheme(name=Lang', 'masked_pan' => '5069 68** **** 8386', 'amount' => 20]);
        $tx = TerminalTransaction::latest('id')->first();
        $this->assertSame(['approved', null, '5069 68** **** 8386'], [$tx->status, $tx->card_scheme, $tx->masked_pan]);
    }

    public function test_the_return_dialog_offers_card_for_a_nearpay_invoice(): void
    {
        $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('rTapLeft', false);
        $this->lookup($this->paidInvoice())->assertJsonCount(1, 'tap');
    }
}
