<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\InvoiceRequest;
use App\Models\Location;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\RegisterSession;
use App\Models\TerminalTransaction;
use App\Models\User;
use App\Support\ZatcaQr;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SalesFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->register = CashRegister::with('openSession', 'terminals')->whereHas('openSession')->first();
    }

    private function product(float $price = 115): Product
    {
        $p = Product::first();
        $p->update(['price' => $price]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 10]);

        return $p;
    }

    private function stock(Product $p, ?int $location = null): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $location ?? $this->register->location_id, 'product_id' => $p->id])->value('quantity');
    }

    private function sell(array $payload, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->cashier)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, ...$payload]);
    }

    private function manualTerminal(): PaymentTerminal
    {
        return PaymentTerminal::where('branch_id', $this->register->branch_id)->where('integration', 'manual')->first();
    }

    public function test_split_payment_sale_updates_stock_accounts_and_zatca_qr(): void
    {
        $p = $this->product(115); // شامل الضريبة: 100 + 15
        $terminal = $this->manualTerminal();
        $cashBefore = (float) FinancialAccount::find($this->register->cash_account_id)->balance;
        $bankBefore = (float) FinancialAccount::find($terminal->settlement_account_id)->balance;

        $res = $this->sell([
            'items' => [['product_id' => $p->id, 'quantity' => 2]],
            'payments' => [
                ['method' => 'card', 'amount' => 130, 'payment_terminal_id' => $terminal->id, 'reference' => 'AUTH77'],
                ['method' => 'cash', 'amount' => 200],
            ],
        ])->assertCreated()->assertJsonPath('change_due', 100);

        $invoice = Invoice::with('items', 'payments')->find($res->json('id'));
        $this->assertSame('230.00', $invoice->total);
        $this->assertSame('30.00', $invoice->vat);
        $this->assertSame('200.00', $invoice->subtotal);
        $this->assertSame('paid', $invoice->payment_status);
        $this->assertMatchesRegularExpression('/^\d+-\d{6}$/', $invoice->number); // أرقام فقط: رقم الصندوق ثم تسلسله (BUG-5335)
        $this->assertSame(8.0, $this->stock($p));

        // النقد المسجّل = الإجمالي − الشبكة (الباقي رجع للعميل)
        $this->assertEqualsWithDelta($cashBefore + 100, (float) FinancialAccount::find($this->register->cash_account_id)->balance, 0.001);
        $this->assertEqualsWithDelta($bankBefore + 130, (float) FinancialAccount::find($terminal->settlement_account_id)->balance, 0.001);
        $this->assertSame(2, CashMovement::where('source_type', 'invoice')->where('source_id', $invoice->id)->count());

        $qr = ZatcaQr::decode($invoice->zatca_qr);
        $this->assertSame('300000000000003', $qr[2]);
        $this->assertSame('230.00', $qr[4]);
        $this->assertSame('30.00', $qr[5]);
    }

    public function test_receipt_cash_line_shows_what_the_customer_handed_over_then_the_change(): void
    {
        $p = $this->product(25);

        $res = $this->sell([
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 500]],
        ])->assertCreated()->assertJsonPath('change_due', 475);

        $invoice = Invoice::with('payments')->find($res->json('id'));
        $this->assertSame('25.00', $invoice->payments->first()->amount); // الدفتر بالمبلغ المطبق
        $this->assertSame(500.0, $invoice->tendered($invoice->payments->first()));

        foreach (['thermal', 'a4'] as $format) {
            $html = $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => $format]))->assertOk()->getContent();
            $this->assertStringContainsString('500.00', $html, $format);
            $this->assertStringContainsString('475.00', $html, $format);
        }

        // نقد وشبكة: الباقي يعود إلى سطر النقد وحده
        $terminal = $this->manualTerminal();
        $res = $this->sell([
            'items' => [['product_id' => $p->id, 'quantity' => 2]],
            'payments' => [
                ['method' => 'card', 'amount' => 30, 'payment_terminal_id' => $terminal->id, 'reference' => 'AUTH78'],
                ['method' => 'cash', 'amount' => 100],
            ],
        ])->assertCreated()->assertJsonPath('change_due', 80);
        $invoice = Invoice::with('payments')->find($res->json('id'));
        $this->assertSame(30.0, $invoice->tendered($invoice->payments->firstWhere('method', 'card')));
        $this->assertSame(100.0, $invoice->tendered($invoice->payments->firstWhere('method', 'cash')));
    }

    public function test_integrated_terminal_is_charged_and_declined_card_blocks_invoice(): void
    {
        $p = $this->product(50.13);
        $terminal = PaymentTerminal::where('cash_register_id', $this->register->id)->where('integration', 'integrated')->first();

        $this->sell([
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => 50.13, 'payment_terminal_id' => $terminal->id]],
        ])->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->assertSame(0, Invoice::count());
        $this->assertSame(10.0, $this->stock($p));

        $p->update(['price' => 50]);
        $res = $this->sell([
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => 50, 'payment_terminal_id' => $terminal->id]],
        ])->assertCreated();
        $payment = Invoice::find($res->json('id'))->payments->first();
        $this->assertNotNull($payment->reference); // RRN من الجهاز
        $this->assertSame('invoice', CashMovement::find($payment->cash_movement_id)->source_type);
    }

    public function test_local_terminal_is_charged_by_the_browser_then_invoice_uses_that_transaction(): void
    {
        $p = $this->product(80);
        $terminal = PaymentTerminal::where('cash_register_id', $this->register->id)->where('integration', 'integrated')->first();
        $terminal->update(['driver' => 'geidea', 'connection' => ['host' => '127.0.0.1', 'port' => 5050]]);
        $sale = fn (array $pay) => $this->sell(['items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [$pay + ['method' => 'card', 'amount' => 80, 'payment_terminal_id' => $terminal->id]]]);

        // بلا عملية من الجهاز لا تصدر الفاتورة، والخادم لا يحاول الاتصال بالجهاز بنفسه
        $sale([])->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->assertSame(0, TerminalTransaction::count());

        $start = $this->postJson(route('terminals.bridge.start', $terminal), ['cash_register_id' => $this->register->id, 'amount' => 80])
            ->assertOk()->assertJsonPath('minor', 8000)->assertJsonPath('terminal.driver', 'geidea')->assertJsonPath('terminal.port', 5050)
            ->assertJsonMissingPath('terminal.api_key');
        $uuid = $start->json('uuid');

        // ما زالت بانتظار الجهاز
        $sale(['terminal_transaction' => $uuid])->assertUnprocessable();

        $this->postJson($start->json('result_url'), ['status' => 'approved', 'rrn' => '123456789012', 'auth_code' => '654321', 'card_scheme' => 'MADA', 'masked_pan' => '446404******1234', 'amount' => 80])
            ->assertOk()->assertJsonPath('approved', true);
        // إعادة الإرسال بعد انقطاع لا تكرر حركة الصندوق
        $this->postJson($start->json('result_url'), ['status' => 'approved', 'rrn' => '123456789012'])->assertOk();
        $this->assertSame(1, CashMovement::where('payment_terminal_id', $terminal->id)->where('reference', '123456789012')->count());

        $res = $sale(['terminal_transaction' => $uuid])->assertCreated();
        $payment = Invoice::find($res->json('id'))->payments->first();
        $this->assertSame('123456789012', $payment->reference);
        $this->assertSame('invoice', CashMovement::find($payment->cash_movement_id)->source_type);
        $this->assertSame('mada', TerminalTransaction::first()->card_scheme);

        // العملية نفسها لا تُستعمل لفاتورة ثانية
        $sale(['terminal_transaction' => $uuid])->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->assertSame(1, Invoice::count());
    }

    public function test_simulator_terminals_are_hidden_and_disabled_in_production(): void
    {
        $terminal = PaymentTerminal::where('cash_register_id', $this->register->id)->where('integration', 'integrated')->first();
        $terminal->update(['driver' => 'local_simulator']);
        $manager = app(\App\Payments\Terminals\TerminalManager::class);
        $this->assertTrue($manager->runsInBrowser($terminal));

        $this->app['env'] = 'production';
        $this->assertArrayNotHasKey('simulator', \App\Payments\Terminals\TerminalManager::available());
        $this->assertArrayNotHasKey('local_simulator', \App\Payments\Terminals\TerminalManager::available());
        $this->assertArrayHasKey('geidea', \App\Payments\Terminals\TerminalManager::available());
        $this->assertFalse($manager->runsInBrowser($terminal));
        $this->app['env'] = 'testing';
    }

    public function test_local_terminal_result_guards(): void
    {
        $terminal = PaymentTerminal::where('cash_register_id', $this->register->id)->where('integration', 'integrated')->first();
        $start = fn ($amount = 40) => $this->actingAs($this->cashier)->postJson(route('terminals.bridge.start', $terminal), ['cash_register_id' => $this->register->id, 'amount' => $amount]);

        $moves = CashMovement::where('payment_terminal_id', $terminal->id)->count();

        // جهاز يعمل من الخادم (المحاكي) لا يُفتح له جسر
        $start()->assertStatus(422);
        $terminal->update(['driver' => 'local_simulator']);

        // الجهاز خصم مبلغًا مختلفًا: تُسجَّل فاشلة بلا حركة
        $url = $start()->json('result_url');
        $this->postJson($url, ['status' => 'approved', 'rrn' => '111', 'amount' => 4])->assertJsonPath('status', 'failed');
        // المقبولة بلا RRN مرفوضة
        $this->postJson($start()->json('result_url'), ['status' => 'approved'])->assertJsonValidationErrors('rrn');

        // نتيجة متأخرة بعد المهلة
        $url = $start()->json('result_url');
        $this->travel(20)->minutes();
        $this->postJson($url, ['status' => 'approved', 'rrn' => '222'])->assertJsonPath('status', 'timeout');
        $this->assertSame($moves, CashMovement::where('payment_terminal_id', $terminal->id)->count());

        // إرسال من صفحة الصناديق: حركة إيداع على حساب الجهاز
        $url = $this->postJson(route('terminals.bridge.start', $terminal), ['cash_register_id' => $this->register->id, 'amount' => 25, 'purpose' => 'deposit'])->json('result_url');
        $this->postJson($url, ['status' => 'approved', 'rrn' => '333'])->assertJsonPath('approved', true);
        $this->assertSame('deposit', CashMovement::where('reference', '333')->value('category'));

        // مستخدم آخر لا يكمل عملية غيره
        $url = $start()->json('result_url');
        $this->actingAs($this->owner)->postJson($url, ['status' => 'declined'])->assertForbidden();
    }

    public function test_validation_rules_for_payments_and_stock(): void
    {
        $p = $this->product(100);
        $item = [['product_id' => $p->id, 'quantity' => 1]];

        $this->sell(['items' => $item, 'payments' => [['method' => 'cash', 'amount' => 50]]])->assertJsonValidationErrors('payments');
        $this->sell(['items' => $item, 'payments' => [['method' => 'credit', 'amount' => 100]]])->assertJsonValidationErrors('payments');
        $this->sell(['items' => $item, 'payments' => [['method' => 'transfer', 'amount' => 100, 'financial_account_id' => FinancialAccount::where('type', 'bank')->value('id')]]])->assertJsonValidationErrors('payments');
        $this->sell(['items' => [['product_id' => $p->id, 'quantity' => 11]], 'payments' => [['method' => 'cash', 'amount' => 1100]]])->assertJsonValidationErrors('items');
        $this->sell(['type' => 'standard', 'items' => $item, 'payments' => [['method' => 'cash', 'amount' => 100]]])->assertJsonValidationErrors('party_id');
        $this->assertSame(0, Invoice::count());
    }

    public function test_credit_sale_to_company_raises_customer_balance(): void
    {
        $p = $this->product(100);
        $company = Party::where('kind', 'company')->where('is_customer', true)->first();

        $res = $this->sell([
            'party_id' => $company->id, 'type' => 'standard',
            'items' => [['product_id' => $p->id, 'quantity' => 3]],
            'payments' => [['method' => 'cash', 'amount' => 100], ['method' => 'credit', 'amount' => 200]],
        ])->assertCreated();

        $invoice = Invoice::find($res->json('id'));
        $this->assertSame('partial', $invoice->payment_status);
        $this->assertSame($company->vat_number, $invoice->buyer_vat_number);
        $this->assertSame('200.00', $company->fresh()->balance);
    }

    public function test_cashier_cannot_override_price_but_manager_can(): void
    {
        $p = $this->product(100);
        $res = $this->sell(['items' => [['product_id' => $p->id, 'quantity' => 1, 'price' => 1]], 'payments' => [['method' => 'cash', 'amount' => 100]]])->assertCreated();
        $this->assertSame('100.00', Invoice::find($res->json('id'))->total);

        $res = $this->sell(['items' => [['product_id' => $p->id, 'quantity' => 1, 'price' => 80]], 'payments' => [['method' => 'cash', 'amount' => 80]]], $this->owner)->assertCreated();
        $this->assertSame('80.00', Invoice::find($res->json('id'))->total);
    }

    public function test_sale_requires_open_session(): void
    {
        $p = $this->product();
        $closed = CashRegister::whereDoesntHave('openSession')->where('branch_id', $this->register->branch_id)->first();
        $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'cash_register_id' => $closed->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 115]],
        ])->assertJsonValidationErrors('cash_register_id');
    }

    public function test_partial_return_creates_credit_note_restocks_and_refunds(): void
    {
        $p = $this->product(115);
        $res = $this->sell(['items' => [['product_id' => $p->id, 'quantity' => 3]], 'payments' => [['method' => 'cash', 'amount' => 345]]]);
        $invoice = Invoice::with('items')->find($res->json('id'));
        $itemId = $invoice->items->first()->id;
        $cashBefore = (float) FinancialAccount::find($this->register->cash_account_id)->balance;

        $this->actingAs($this->cashier)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id,
            'items' => [['invoice_item_id' => $itemId, 'quantity' => 2]],
            'refund' => ['method' => 'cash'],
            'reason' => 'عيب مصنعي',
        ])->assertRedirect();

        $note = Invoice::where('kind', 'credit_note')->first();
        $this->assertSame('230.00', $note->total);
        $this->assertStringStartsWith('CN-MAIN-', $note->number);
        $this->assertSame($invoice->id, $note->original_invoice_id);
        $this->assertSame(9.0, $this->stock($p));
        $this->assertEqualsWithDelta($cashBefore - 230, (float) FinancialAccount::find($this->register->cash_account_id)->balance, 0.001);

        // ما يقدر يرجّع أكثر من المتبقي (1)
        $this->actingAs($this->cashier)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id,
            'items' => [['invoice_item_id' => $itemId, 'quantity' => 2]],
            'refund' => ['method' => 'cash'],
        ])->assertSessionHasErrors('items');
        $this->assertSame(1, Invoice::where('kind', 'credit_note')->count());
    }

    public function test_employee_invoice_request_is_collected_by_cashier(): void
    {
        $p = $this->product(115);
        $employee = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'موظف صالة', 'email' => 'emp@lfeen.test', 'role' => 'employee', 'password' => 'Emp@12345']);
        $employee->branches()->attach($this->register->branch_id, ['role' => 'employee']);

        // الموظف ما يقدر يبيع مباشرة
        $this->sell(['items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 115]]], $employee)->assertForbidden();

        $this->actingAs($employee)->post(route('invoice-requests.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 2]],
        ])->assertRedirect();
        $req = InvoiceRequest::first();
        $this->assertSame('pending', $req->status);

        $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee($req->number);
        // «تحصيل» من صفحة الطلبات يفتح نقطة البيع على الطلب نفسه فتتحمّل أصنافه مباشرة
        $this->actingAs($this->owner)->get(route('invoice-requests.index'))->assertOk()
            ->assertSee(e(route('pos', ['register' => $this->register->id, 'request' => $req->id])), false);
        $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id, 'request' => $req->id]))->assertOk()
            ->assertSee('data-req="r'.$req->id.'"]', false);

        $res = $this->actingAs($this->cashier)->postJson(route('invoice-requests.accept', $req), [
            'payments' => [['method' => 'cash', 'amount' => 230]],
        ])->assertCreated();
        $n = $employee->unreadNotifications()->first();
        $this->assertSame('invoice_request.accepted', $n->data['kind']);
        $this->assertStringContainsString(\App\Models\Invoice::latest('id')->value('number'), $n->data['body']);

        $req->refresh();
        $this->assertSame('accepted', $req->status);
        $this->assertSame($res->json('id'), $req->invoice_id);
        $this->assertSame($req->id, Invoice::find($req->invoice_id)->invoice_request_id);

        $this->actingAs($this->cashier)->postJson(route('invoice-requests.accept', $req), ['payments' => [['method' => 'cash', 'amount' => 230]]])
            ->assertJsonValidationErrors('request');
    }

    public function test_close_session_computes_expected_cash_and_terminal_totals(): void
    {
        $p = $this->product(100);
        $session = $this->register->openSession;
        $terminal = $this->manualTerminal();
        $this->sell(['items' => [['product_id' => $p->id, 'quantity' => 2]], 'payments' => [
            ['method' => 'cash', 'amount' => 150], ['method' => 'card', 'amount' => 50, 'payment_terminal_id' => $terminal->id],
        ]])->assertCreated();

        // من البيانات التجريبية: عهدة 500 + نقد 320 − مصروف 75، وبعدها 150 من البيع
        $this->actingAs($this->cashier)->get(route('sessions.show', $session))->assertOk()->assertSee('895.00');

        $this->actingAs($this->cashier)->post(route('sessions.close', $session), ['counted_cash' => 890])->assertRedirect();
        $session->refresh();
        $this->assertFalse($session->isOpen());
        $this->assertSame('895.00', $session->expected_cash);
        $this->assertSame(-5.0, (float) $session->totals['difference']);
        $this->assertContains($terminal->terminal_id, array_column($session->totals['terminals'], 'tid'));
        $this->assertSame(1, $session->totals['sales']['count']);

        $this->actingAs($this->cashier)->post(route('sessions.open', $this->register), ['opening_cash' => 300])->assertRedirect();
        $this->assertSame('300.00', RegisterSession::latest('id')->first()->opening_cash);
    }

    public function test_close_with_denominations_terminal_check_posts_cash_over_short(): void
    {
        $p = $this->product(100);
        $session = $this->register->openSession;
        $terminal = $this->manualTerminal();
        $this->sell(['items' => [['product_id' => $p->id, 'quantity' => 2]], 'payments' => [
            ['method' => 'cash', 'amount' => 150], ['method' => 'card', 'amount' => 50, 'payment_terminal_id' => $terminal->id],
        ]])->assertCreated();
        $cashBefore = (float) \App\Models\FinancialAccount::find($this->register->cash_account_id)->balance;

        $this->actingAs($this->cashier)->get(route('sessions.show', $session))->assertOk()->assertSee('عدّ الفئات')->assertSee('مطابقة أجهزة الشبكة')->assertSee('TID '.$terminal->terminal_id);
        $this->get(route('sessions.report', $session))->assertOk()->assertSee('تقرير وردية مفتوحة (X)');
        $this->post(route('sessions.close', $session), [])->assertSessionHasErrors('counted_cash');

        // 895 متوقع: 500×1 + 200×1 + 100×1 + 50×1 + 20×2 = 890 (عجز 5)، والجهاز 45 بدل 50
        $this->post(route('sessions.close', $session), ['counted_cash' => 9999, 'denominations' => ['500' => 1, '200' => 1, '100' => 1, '50' => 1, '20' => 2, '0.5' => 0], 'terminals' => [$terminal->id => 45]])
            ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'عجز 5.00'));
        $session->refresh();
        $this->assertSame('890.00', $session->counted_cash);
        $this->assertCount(5, $session->totals['denominations']);
        $check = collect($session->totals['terminal_check'])->firstWhere('id', $terminal->id);
        $this->assertEquals([50.0, 45.0, -5.0], [$check['expected'], $check['reported'], $check['difference']]);

        // العجز حركة صندوق مربوطة بالوردية → رصيد الصندوق = المعدود، والقيد على حساب عجز وزيادة الصناديق
        $m = \App\Models\CashMovement::where('category', 'cash_over_short')->sole();
        $this->assertSame(['out', '5.00', 'register_session', $session->id], [$m->direction, $m->amount, $m->source_type, $m->source_id]);
        $this->assertEqualsWithDelta($cashBefore - 5, (float) \App\Models\FinancialAccount::find($this->register->cash_account_id)->balance, 0.001);
        $line = \App\Models\JournalLine::whereHas('account', fn ($q) => $q->where('system_key', 'cash_over_short'))->sole();
        $this->assertEqualsWithDelta(5, (float) $line->debit, 0.001);

        // تقرير Z حراري وPDF
        $this->get(route('sessions.report', $session))->assertOk()->assertSee('تقرير إغلاق وردية (Z)')->assertSee('عجز 5.00')->assertSee('200 × 1');
        $this->get(route('sessions.report.pdf', $session).'?width=58')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('sessions.show', $session))->assertSee('طباعة تقرير Z');
    }

    public function test_purchase_receives_stock_updates_cost_and_supplier_balance(): void
    {
        $p = $this->product(100);
        $warehouse = Location::where('branch_id', $this->register->branch_id)->where('type', 'warehouse')->first();
        $supplier = Party::where('is_supplier', true)->first();
        $before = $this->stock($p, $warehouse->id);
        $bank = FinancialAccount::where('type', 'bank')->first();

        $this->actingAs($this->owner)->post(route('purchases.store'), [
            'party_id' => $supplier->id, 'location_id' => $warehouse->id, 'supplier_invoice_number' => 'SUP-9',
            'items' => [['product_id' => $p->id, 'quantity' => 10, 'unit_cost' => 50]],
            'payments' => [['method' => 'transfer', 'amount' => 300, 'financial_account_id' => $bank->id, 'reference' => 'TRX1']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($before + 10, $this->stock($p, $warehouse->id));
        $this->assertEqualsWithDelta(-275, (float) $supplier->fresh()->balance - (float) $supplier->balance, 0.001); // 575 − 300 مدفوع
        $this->assertEqualsWithDelta(-300, (float) $bank->fresh()->balance - (float) $bank->balance, 0.001);

        $this->actingAs($this->cashier)->get(route('purchases.index'))->assertForbidden();
    }

    public function test_stock_transfer_moves_quantity_between_locations(): void
    {
        $p = $this->product();
        $warehouse = Location::where('branch_id', $this->register->branch_id)->where('type', 'warehouse')->first();
        $before = $this->stock($p, $warehouse->id);

        $this->actingAs($this->owner)->post(route('transfers.store'), [
            'from_location_id' => $warehouse->id, 'to_location_id' => $this->register->location_id,
            'items' => [['product_id' => $p->id, 'quantity' => 4]], 'receive_now' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($before - 4, $this->stock($p, $warehouse->id));
        $this->assertSame(14.0, $this->stock($p));
        $t = \App\Models\StockTransfer::first();
        $this->assertSame('received', $t->status);
        $this->assertStringStartsWith('GR-', $t->receipt_number);
    }

    public function test_transfer_two_steps_issue_and_receipt_vouchers_with_shortage(): void
    {
        $p = $this->product();
        $warehouse = Location::where('branch_id', $this->register->branch_id)->where('type', 'warehouse')->first();
        $before = $this->stock($p, $warehouse->id);

        $this->actingAs($this->owner)->post(route('transfers.store'), [
            'from_location_id' => $warehouse->id, 'to_location_id' => $this->register->location_id,
            'items' => [['product_id' => $p->id, 'quantity' => 3], ['product_id' => $p->id, 'quantity' => 2]], 'notes' => 'تعبئة رفوف',
        ])->assertRedirect();
        $t = \App\Models\StockTransfer::first();
        $this->assertSame('sent', $t->status);
        $this->assertCount(1, $t->items); // الصنف المكرر يتجمع
        $this->assertSame($before - 5, $this->stock($p, $warehouse->id));
        $this->assertSame(10.0, $this->stock($p)); // ما دخل الوجهة قبل الاستلام

        $this->get(route('transfers.voucher', [$t, 'issue']))->assertOk()->assertSee('سند صرف مخزني')->assertSee($t->number)->assertSee('تعبئة رفوف');
        $this->get(route('transfers.voucher', [$t, 'receipt']))->assertNotFound();

        // عجز بدون سبب يرفض
        $this->post(route('transfers.receive', $t), ['received' => [$p->id => 4]])->assertSessionHasErrors('receive_notes');
        $this->post(route('transfers.receive', $t), ['received' => [$p->id => 6], 'receive_notes' => 'x'])->assertSessionHasErrors('received');
        $this->post(route('transfers.receive', $t), ['received' => [$p->id => 4], 'receive_notes' => 'كرتون تالف'])->assertSessionHasNoErrors();

        $t->refresh();
        $this->assertSame('received', $t->status);
        $this->assertSame(14.0, $this->stock($p));
        $this->assertSame(1.0, $t->totals()['shortage']);
        $this->get(route('transfers.voucher', [$t, 'receipt']))->assertOk()->assertSee('سند استلام مخزني')->assertSee($t->receipt_number)->assertSee('كرتون تالف');
        $this->get(route('transfers.show', $t))->assertOk()->assertSee('طباعة سند الاستلام');
        $this->post(route('transfers.cancel', $t))->assertSessionHasErrors('transfer');
    }

    public function test_receive_with_rejected_quantity_returns_or_wastes_with_reason_and_note(): void
    {
        [$p, $p2] = Product::where('type', 'stock')->take(2)->get();
        DB::table('stock_levels')->update(['quantity' => 20]);
        $warehouse = Location::where('branch_id', $this->register->branch_id)->where('type', 'warehouse')->first();
        $this->actingAs($this->owner)->post(route('transfers.store'), [
            'from_location_id' => $warehouse->id, 'to_location_id' => $this->register->location_id,
            'items' => [['product_id' => $p->id, 'quantity' => 10], ['product_id' => $p2->id, 'quantity' => 5]],
        ]);
        $t = \App\Models\StockTransfer::first();
        $this->assertSame(10.0, $this->stock($p, $warehouse->id));

        // مرفوض بدون سبب يرفض، وسليم + مرفوض أكثر من المرسل يرفض
        $this->post(route('transfers.receive', $t), ['lines' => [$p->id => ['received' => 8, 'rejected' => 2]]])->assertSessionHasErrors('received');
        $this->post(route('transfers.receive', $t), ['lines' => [$p->id => ['received' => 9, 'rejected' => 2, 'reason' => 'damaged']]])->assertSessionHasErrors('received');

        $this->post(route('transfers.receive', $t), ['lines' => [
            $p->id => ['received' => 8, 'rejected' => 2, 'reason' => 'damaged', 'action' => 'return', 'note' => 'كرتونين مكسورين'],
            $p2->id => ['received' => 4, 'rejected' => 1, 'reason' => 'expired', 'action' => 'waste'],
        ]])->assertSessionHasNoErrors();

        $t->refresh();
        $this->assertSame(28.0, $this->stock($p));                    // 20 + 8 سليم
        $this->assertSame(12.0, $this->stock($p, $warehouse->id));    // 10 + 2 راجع للمرسل
        $this->assertSame(15.0, $this->stock($p2, $warehouse->id));   // التالف ما يرجع
        $this->assertSame(24.0, $this->stock($p2));
        $this->assertSame(['rejected' => 3.0, 'shortage' => 0.0], array_intersect_key($t->totals(), ['rejected' => 1, 'shortage' => 1]));
        $this->assertSame('كرتونين مكسورين', $t->items[0]['note']);
        $this->get(route('transfers.voucher', [$t, 'receipt']))->assertOk()->assertSee('المرفوضة')->assertSee('كرتونين مكسورين')->assertSee('منتهي الصلاحية');
        $this->get(route('transfers.show', $t))->assertOk()->assertSee('يرجع للمرسل');
    }

    public function test_cancelled_transfer_returns_stock_to_source(): void
    {
        $p = $this->product();
        $warehouse = Location::where('branch_id', $this->register->branch_id)->where('type', 'warehouse')->first();
        $before = $this->stock($p, $warehouse->id);
        $this->actingAs($this->owner)->post(route('transfers.store'), [
            'from_location_id' => $warehouse->id, 'to_location_id' => $this->register->location_id,
            'items' => [['product_id' => $p->id, 'quantity' => 2]],
        ]);
        $t = \App\Models\StockTransfer::first();
        $this->post(route('transfers.cancel', $t))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $t->refresh()->status);
        $this->assertSame($before, $this->stock($p, $warehouse->id));
        $this->post(route('transfers.receive', $t))->assertSessionHasErrors('transfer');
    }

    public function test_invoice_outputs_thermal_a4_pdf_and_public_link(): void
    {
        $p = $this->product(115);
        $res = $this->sell(['items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 115]]]);
        $invoice = Invoice::find($res->json('id'));

        $this->actingAs($this->cashier)->get(route('invoices.show', $invoice))->assertOk()->assertSee($invoice->number);
        $this->actingAs($this->cashier)->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 58]))->assertOk()->assertSee('width: 48mm', false)->assertSee('const width = 58;', false)
            ->assertSee('.r, .paper { margin-left: 5mm !important; margin-right: 5mm !important; padding-left: 2.5mm !important; padding-right: 2.5mm !important; }', false);
        $this->actingAs($this->cashier)->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->assertSee('فاتورة ضريبية مبسطة');
        $this->actingAs($this->cashier)->get(route('invoices.index'))->assertOk()->assertSee($invoice->number);

        foreach (['a4', '80'] as $format) {
            $pdf = $this->actingAs($this->cashier)->get(route('invoices.pdf', [$invoice, 'format' => $format]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }

        auth()->logout();
        $this->get(route('invoices.public', $invoice->public_token))->assertOk()->assertSee($invoice->number);
        $this->get('/i/'.str_repeat('a', 40))->assertNotFound();
        $this->get(route('invoices.show', $invoice))->assertRedirect(route('login'));
    }

    public function test_full_return_of_all_items(): void
    {
        $products = Product::take(2)->get();
        foreach ($products as $p) {
            DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 10]);
        }
        $total = $products->sum(fn ($p) => (float) $p->price * 2);
        $res = $this->sell(['items' => $products->map(fn ($p) => ['product_id' => $p->id, 'quantity' => 2])->all(), 'payments' => [['method' => 'cash', 'amount' => $total]]]);
        $invoice = Invoice::with('items')->find($res->json('id'));

        $this->actingAs($this->cashier)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id,
            'items' => $invoice->items->map(fn ($i) => ['invoice_item_id' => $i->id, 'quantity' => 2])->all(),
            'refund' => ['method' => 'cash'],
        ])->assertSessionHasNoErrors();

        $note = Invoice::where('kind', 'credit_note')->first();
        $this->assertSame($invoice->total, $note->total);
        $this->assertSame($invoice->vat, $note->vat);
        foreach ($products as $p) {
            $this->assertSame(10.0, $this->stock($p));
        }
        $this->actingAs($this->cashier)->get(route('invoices.show', $invoice))->assertOk()->assertSee($note->number);
    }
}
