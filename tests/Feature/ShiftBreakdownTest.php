<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\User;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** تقرير الوردية (TAS-4134): الشبكة بنوع البطاقة، وصرف الكاشير من الدرج بأنواعه (دفعة مورد، ومصروف بنوعه) */
class ShiftBreakdownTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private CashRegister $register;

    private PaymentTerminal $terminal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->first();
        $this->terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->where('is_active', true)->where('integration', '!=', 'integrated')->firstOrFail();
        $this->terminal->update(['requirements' => null]);
    }

    private function summary(): array
    {
        return app(RegisterSessionService::class)->summary($this->register->openSession->fresh());
    }

    private function sellCard(float $price, array $details = [])
    {
        $p = Product::first();
        $p->update(['price' => $price]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 10]);

        return $this->actingAs($this->cashier)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => $price, 'payment_terminal_id' => $this->terminal->id, 'details' => $details]]]);
    }

    public function test_card_payments_are_split_by_card_type_on_the_shift_and_z_report(): void
    {
        $this->assertSame([], $this->summary()['card_schemes']); // لا عمليات: لا تفصيل

        // الجهاز اليدوي: الكاشير يختار النوع، ويُقبل رمزه أو اسمه بالعربية
        $this->sellCard(100, ['card_scheme' => 'مدى'])->assertCreated();
        $this->sellCard(40, ['card_scheme' => 'mada'])->assertCreated();
        $this->sellCard(60, ['card_scheme' => 'applepay'])->assertCreated();
        $this->sellCard(25)->assertCreated(); // اختياري: بلا نوع
        $this->sellCard(10, ['card_scheme' => 'كوبون'])->assertUnprocessable()->assertJsonValidationErrors('payments');
        $m = CashMovement::findOrFail(Invoice::latest('id')->first()->payments()->value('cash_movement_id'));
        $this->assertNull($m->details['card_scheme'] ?? null);

        // الجهاز المربوط يرجع النوع بنفسه (meta.card_scheme)
        $inv = Invoice::latest('id')->first();
        InvoicePayment::create(['invoice_id' => $inv->id, 'method' => 'card', 'amount' => 30, 'payment_terminal_id' => $this->terminal->id, 'meta' => ['card_scheme' => 'visa']]);

        $rows = collect($this->summary()['card_schemes'])->keyBy('scheme');
        $this->assertEquals(['مدى', 2, 140.0], [$rows['mada']['label'], $rows['mada']['count'], $rows['mada']['net']]);
        $this->assertEquals(['Apple Pay', 60.0], [$rows['applepay']['label'], $rows['applepay']['net']]);
        $this->assertEquals(['Visa', 30.0], [$rows['visa']['label'], $rows['visa']['net']]);
        $this->assertEquals(['غير محدد', 25.0], [$rows['']['label'], $rows['']['net']]);
        $this->assertSame('', collect($this->summary()['card_schemes'])->last()['scheme']); // غير المحدد آخرًا

        $owner = User::where('email', 'admin@lfeen.test')->first();
        $this->actingAs($owner)->get(route('sessions.show', $this->register->openSession))->assertOk()
            ->assertSee('data-card-scheme', false)->assertSee('Apple Pay (1)')->assertSee('مدى (2)');
        $this->get(route('sessions.report', $this->register->openSession))->assertOk()->assertSee('· Apple Pay (1)')->assertSee('· غير محدد (1)');
    }

    public function test_card_type_field_is_offered_for_manual_terminals_only(): void
    {
        $tree = collect($this->actingAs($this->cashier)->getJson('/api/v1/payment-methods')->assertOk()->json('data'))->firstWhere('type', 'card');
        $leaf = collect($tree['methods'])->firstWhere('id', $this->terminal->id);
        $field = collect($leaf['fields'])->firstWhere('key', 'card_scheme');
        $this->assertSame(['card_scheme', false], [$field['input'], $field['required']]);
        $this->assertSame(['mada', 'visa', 'mastercard', 'applepay', 'amex', 'other'], array_column($field['options'], 'value'));

        $linked = PaymentTerminal::whereIn('branch_id', $this->cashier->branchIds())->where('is_active', true)->get()->first(fn ($t) => $t->isIntegrated());
        $this->assertNotNull($linked);
        $this->assertNull(collect(collect($tree['methods'])->firstWhere('id', $linked->id)['fields'])->firstWhere('key', 'card_scheme'));
    }

    public function test_cashier_pays_a_supplier_and_petty_purchases_from_the_drawer(): void
    {
        $supplier = Party::create(['establishment_id' => $this->cashier->establishment_id, 'name' => 'مورد الثلج', 'is_supplier' => true, 'is_customer' => false, 'balance' => -300]);
        $start = $this->summary()['expected_cash'];

        $this->actingAs($this->cashier)->postJson(route('pos.cash'), ['cash_register_id' => $this->register->id, 'kind' => 'supplier', 'amount' => 120])
            ->assertStatus(422)->assertJsonValidationErrors('party_id');
        $r = $this->postJson(route('pos.cash'), ['cash_register_id' => $this->register->id, 'kind' => 'supplier', 'amount' => 120, 'party_id' => $supplier->id])->assertCreated();
        $this->assertStringContainsString('مورد الثلج', $r->json('message'));
        $m = CashMovement::where('category', 'supplier_payment')->latest('id')->firstOrFail();
        $this->assertSame(['out', 'cash', $supplier->id, $this->register->openSession->id, 'pos'], [$m->direction, $m->method, $m->party_id, $m->register_session_id, $m->channel]);
        $this->assertNotNull($m->voucher_number);
        $this->assertEqualsWithDelta(-180, (float) $supplier->fresh()->balance, 0.001);
        // القيد: الموردون مدين، والصندوق دائن
        $lines = DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('journal_entries.source_type', $m->getMorphClass())->where('journal_entries.source_id', $m->id)->pluck('journal_lines.debit', 'ledger_accounts.system_key');
        $this->assertEqualsWithDelta(120, (float) $lines['payable'], 0.001);

        // الشراء النثري مصروف بنوعه، ويظهر منفصلًا عن الضيافة
        $this->postJson(route('pos.cash'), ['cash_register_id' => $this->register->id, 'kind' => 'expense', 'amount' => 15, 'expense_type' => 'supplies'])->assertCreated();
        $this->postJson(route('pos.cash'), ['cash_register_id' => $this->register->id, 'kind' => 'expense', 'amount' => 7, 'expense_type' => 'hospitality'])->assertCreated();

        $s = $this->summary();
        $this->assertEqualsWithDelta($start - 142, $s['expected_cash'], 0.001);
        $mv = collect($s['movements'])->keyBy('label');
        $this->assertEqualsWithDelta(120, $mv['سند صرف لمورد']['out'], 0.001);
        $this->assertEqualsWithDelta(15, $mv['مصروف — مستلزمات تشغيل']['out'], 0.001);
        $this->assertEqualsWithDelta(7, $mv['مصروف — ضيافة']['out'], 0.001);

        $owner = User::where('email', 'admin@lfeen.test')->first();
        $this->actingAs($owner)->get(route('sessions.show', $this->register->openSession))->assertOk()
            ->assertSee('data-movements', false)->assertSee('مصروف — مستلزمات تشغيل');
        $this->get(route('sessions.report', $this->register->openSession))->assertOk()->assertSee('سند صرف لمورد (1)');
        $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('id="cashSup"', false)->assertSee('مورد الثلج');
    }
}
