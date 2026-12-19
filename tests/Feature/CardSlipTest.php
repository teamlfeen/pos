<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\TerminalTransaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إيصال الشبكة من طابعة الفواتير، ورقم الموافقة في الفاتورة (TAS-3113) */
class CardSlipTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private PaymentTerminal $terminal;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->firstOrFail();
        $this->terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->where('is_active', true)->where('integration', 'manual')->firstOrFail();
        // الجهاز اليدوي: الكاشير يكتب رقم الموافقة وآخر 4 أرقام من البطاقة (حقلان يختارهما التاجر لطريقة الدفع)
        $this->terminal->update(['terminal_id' => '81234567', 'merchant_id' => '600123456789', 'requirements' => ['fields' => ['reference' => 'optional', 'card_last4' => 'optional']]]);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'خدمة البطاقة', 'sku' => 'SLIP-1', 'type' => 'service', 'unit' => 'حبة', 'price' => 115, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->product = Product::where('sku', 'SLIP-1')->firstOrFail();
    }

    private function cardSale(?string $approval = '482913', array $details = ['card_last4' => '4321'], ?PaymentTerminal $terminal = null): Invoice
    {
        $terminal ??= $this->terminal;
        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => 115, 'payment_terminal_id' => $terminal->id, 'reference' => $approval, 'details' => $details]],
        ])->assertCreated();

        return Invoice::findOrFail($res->json('id'));
    }

    private function thermal(Invoice $invoice, array $query = []): string
    {
        return $this->get(route('invoices.print', ['invoice' => $invoice, 'format' => 'thermal'] + $query))->assertOk()->getContent();
    }

    public function test_terminal_prints_its_own_slip_by_default_and_the_invoice_shows_the_approval_code(): void
    {
        $this->assertSame('terminal', $this->terminal->fresh()->receipt_print);
        $html = $this->thermal($this->cardSale());
        $this->assertStringContainsString('رقم الموافقة <b dir="ltr">482913</b>', $html);
        $this->assertStringContainsString('•••• 4321', $html);
        $this->assertStringNotContainsString('data-card-slip', $html);
        // صفحة الفاتورة: مرجع الجهاز اليدوي هو رقم الموافقة
        $this->get(route('invoices.show', Invoice::latest('id')->first()))->assertOk()->assertSee('رقم الموافقة')->assertSee('482913');
    }

    public function test_invoice_printer_adds_customer_and_merchant_copies_like_the_terminal_slip(): void
    {
        $this->actingAs($this->owner)->put(route('manage.update', ['terminal', $this->terminal->id]), ['receipt_print' => 'oops'] + $this->terminalFields())->assertSessionHasErrors('receipt_print');
        $this->put(route('manage.update', ['terminal', $this->terminal->id]), ['receipt_print' => 'pos'] + $this->terminalFields())->assertSessionHasNoErrors();
        $this->assertSame('pos', $this->terminal->fresh()->receipt_print);

        $invoice = $this->cardSale();
        $html = $this->thermal($invoice);
        $this->assertSame(2, substr_count($html, 'data-card-slip'));
        foreach (['نسخة العميل', 'نسخة التاجر', 'APPROVED', '81234567', '600123456789', '482913', '•••• 4321', $invoice->number] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        // بلا الإيصال عند طلبه، وفي نسخة المحاسبة
        $this->assertStringNotContainsString('data-card-slip', $this->thermal($invoice, ['slip' => '0']));
        $this->assertStringNotContainsString('data-card-slip', $this->thermal($invoice, ['copy' => 'accounting']));
    }

    public function test_integrated_terminal_result_fills_the_approval_code_rrn_and_masked_card(): void
    {
        // الجهاز المربوط (المحاكي في بيانات التجربة) يُرجع رقم الموافقة وRRN والبطاقة المقنّعة دون إدخال من الكاشير
        $linked = PaymentTerminal::where('branch_id', $this->register->branch_id)->where('integration', 'integrated')->firstOrFail();
        $linked->update(['receipt_print' => 'pos']);
        $invoice = $this->cardSale(null, [], $linked);
        $payment = $invoice->payments()->where('method', 'card')->firstOrFail();
        $tx = TerminalTransaction::where('cash_movement_id', $payment->cash_movement_id)->where('status', 'approved')->firstOrFail();
        $this->assertNotEmpty($tx->auth_code);
        $slip = $payment->cardSlip();
        $this->assertSame([$tx->auth_code, $tx->rrn, $tx->masked_pan], [$slip['approval'], $slip['rrn'], $slip['pan']]);
        $html = $this->thermal($invoice);
        $this->assertSame(2, substr_count($html, 'data-card-slip'));
        foreach ([$tx->auth_code, $tx->rrn, $tx->masked_pan] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('رقم المرجع (RRN)')->assertSee($tx->auth_code);
    }

    private function terminalFields(): array
    {
        return $this->terminal->fresh()->only(['branch_id', 'settlement_account_id', 'name', 'terminal_id', 'merchant_id', 'integration', 'driver']) + ['is_active' => 1];
    }
}
