<?php

namespace Tests\Feature;

use App\Accounting\Ledger;
use App\Accounting\Statements;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Location;
use App\Models\Party;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Services\HrService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
    }

    private function account(string $key): LedgerAccount
    {
        return LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('system_key', $key)->firstOrFail();
    }

    /** رصيد الحساب بطبيعته من القيود */
    private function balance(LedgerAccount|string $account, ?int $partyId = null): float
    {
        $a = is_string($account) ? $this->account($account) : $account;
        $q = JournalLine::where('ledger_account_id', $a->id)->when($partyId, fn ($q) => $q->where('party_id', $partyId));

        return $a->natural((float) $q->sum('debit'), (float) $q->sum('credit'));
    }

    private function entriesFor($model): \Illuminate\Support\Collection
    {
        return JournalEntry::with('lines')->where(['source_type' => $model->getMorphClass(), 'source_id' => $model->getKey()])->get();
    }

    private function assertBooksBalanced(): void
    {
        $this->assertEqualsWithDelta((float) JournalLine::sum('debit'), (float) JournalLine::sum('credit'), 0.001, 'مجموع المدين لازم يساوي الدائن');
        JournalEntry::with('lines')->get()->each(fn ($e) => $this->assertEqualsWithDelta((float) $e->lines->sum('debit'), (float) $e->lines->sum('credit'), 0.001, $e->number));
    }

    private function product(float $price, float $cost): Product
    {
        $p = Product::where('type', 'stock')->first();
        $p->update(['price' => $price, 'cost' => $cost]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 20]);

        return $p;
    }

    public function test_default_chart_is_created_with_financial_accounts_as_sub_accounts(): void
    {
        $estId = $this->owner->establishment_id;
        foreach (['receivable', 'payable', 'inventory', 'vat_input', 'vat_output', 'sales', 'sales_returns', 'cogs', 'salaries_payable', 'opening_equity', 'transfer_clearing'] as $key) {
            $this->assertNotNull(LedgerAccount::where('establishment_id', $estId)->where('system_key', $key)->first(), $key);
        }
        $bank = FinancialAccount::where('type', 'bank')->first();
        $sub = LedgerAccount::where('financial_account_id', $bank->id)->first();
        $this->assertSame('1102', $sub->parent->code);
        $this->assertStringStartsWith('1102', $sub->code);
        // رصيد البنك في الدفاتر = رصيده في الحسابات المالية
        $this->assertEqualsWithDelta((float) $bank->balance, $this->balance($sub), 0.001);
        $this->assertBooksBalanced();
    }

    public function test_cash_sale_posts_revenue_vat_cogs_and_clears_receivable(): void
    {
        $p = $this->product(115, 60); // 100 + 15% ، تكلفة 60
        $sales = $this->balance('sales');
        $vat = $this->balance('vat_output');
        $cogs = $this->balance('cogs');

        $res = $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 230]],
        ])->assertCreated();
        $invoice = Invoice::find($res->json('id'));

        $entry = $this->entriesFor($invoice)->first();
        $this->assertNotNull($entry, 'قيد الفاتورة');
        $this->assertStringStartsWith('JV-', $entry->number);
        $this->assertSame('sale', $entry->source_kind);
        $this->assertEqualsWithDelta(200, $this->balance('sales') - $sales, 0.001);
        $this->assertEqualsWithDelta(30, $this->balance('vat_output') - $vat, 0.001);
        $this->assertEqualsWithDelta(120, $this->balance('cogs') - $cogs, 0.001);
        // التحصيل النقدي يقفل ذمة الفاتورة
        $cashLedger = LedgerAccount::where('financial_account_id', $this->register->cash_account_id)->first();
        $this->assertEqualsWithDelta((float) FinancialAccount::find($this->register->cash_account_id)->balance, $this->balance($cashLedger), 0.001);
        $receivable = JournalLine::where('ledger_account_id', $this->account('receivable')->id)
            ->whereHas('entry', fn ($q) => $q->whereIn('id', JournalEntry::where('source_type', 'invoice')->where('source_id', $invoice->id)->pluck('id'))
                ->orWhereIn('source_id', $invoice->payments()->pluck('cash_movement_id'))->where('source_type', 'cash_movement'))->get();
        $this->assertEqualsWithDelta(0, $receivable->sum('debit') - $receivable->sum('credit'), 0.001);

        // المرتجع يعكس الإيراد والضريبة والتكلفة
        $item = $invoice->items()->first();
        $this->actingAs($this->cashier)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]],
            'refund' => ['method' => 'cash'], 'reason' => 'عيب',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $note = Invoice::where('kind', 'credit_note')->latest('id')->first();
        $this->assertSame('credit_note', $this->entriesFor($note)->first()->source_kind);
        $this->assertEqualsWithDelta(-100, $this->balance('sales_returns'), 0.001); // مدين على حساب إيراد = سالب بطبيعته
        $this->assertEqualsWithDelta(15, $this->balance('vat_output') - $vat, 0.001);
        $this->assertEqualsWithDelta(60, $this->balance('cogs') - $cogs, 0.001);
        $this->assertBooksBalanced();
    }

    public function test_credit_purchase_and_payment_post_inventory_vat_and_supplier(): void
    {
        $supplier = Party::where('is_supplier', true)->first();
        $warehouse = Location::where('branch_id', $this->register->branch_id)->where('type', 'warehouse')->first();
        $product = Product::where('type', 'stock')->first();
        $inventory = $this->balance('inventory');
        $vatIn = $this->balance('vat_input');
        $due = $this->balance('payable', $supplier->id);

        $this->actingAs($this->owner)->post(route('purchases.store'), [
            'party_id' => $supplier->id, 'location_id' => $warehouse->id, 'supplier_invoice_number' => 'S-9',
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 50]],
        ])->assertSessionHasNoErrors();
        $purchase = Purchase::where('kind', 'purchase')->latest('id')->first();

        $this->assertEqualsWithDelta(500, $this->balance('inventory') - $inventory, 0.001);
        $this->assertEqualsWithDelta(75, $this->balance('vat_input') - $vatIn, 0.001);
        $this->assertEqualsWithDelta(575, $this->balance('payable', $supplier->id) - $due, 0.001);

        // مردود 4 على رصيد المورد
        $this->post(route('purchases.returns', $purchase), ['lines' => [$purchase->items->first()->id => 4], 'reason' => 'damaged', 'refund_method' => 'credit'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(575 - 230, $this->balance('payable', $supplier->id) - $due, 0.001);
        $this->assertEqualsWithDelta(300, $this->balance('inventory') - $inventory, 0.001);
        $this->assertEqualsWithDelta(45, $this->balance('vat_input') - $vatIn, 0.001);
        $this->assertBooksBalanced();
    }

    public function test_payroll_accrues_on_approval_and_payment_clears_salaries_payable(): void
    {
        $estId = $this->owner->establishment_id;
        $employee = \App\Models\Employee::create(['establishment_id' => $estId, 'branch_id' => $this->register->branch_id, 'code' => 'E-T1', 'name' => 'موظف اختبار', 'hire_date' => '2026-01-01', 'basic_salary' => 5000]);
        $run = PayrollRun::create(['establishment_id' => $estId, 'number' => 'PAY-T1', 'month' => '2026-10', 'status' => 'draft', 'total_net' => 4000]);
        PayrollItem::create(['payroll_run_id' => $run->id, 'employee_id' => $employee->id, 'branch_id' => $this->register->branch_id,
            'basic' => 5000, 'gross' => 5000, 'absence_deduction' => 175, 'gosi_employee' => 450, 'gosi_employer' => 600, 'other_deductions' => 375, 'net' => 4000]);
        $this->assertCount(0, $this->entriesFor($run));
        $salaries = $this->balance('expense_salaries'); // فيه مصروف رواتب يدوي من بيانات التجربة

        $run->update(['status' => 'approved', 'approved_at' => now(), 'approved_by' => $this->owner->id]);
        $entry = $this->entriesFor($run)->first();
        $this->assertNotNull($entry);
        $this->assertEqualsWithDelta(4000, $this->balance('salaries_payable'), 0.001);
        $this->assertEqualsWithDelta(1050, $this->balance('gosi_payable'), 0.001);
        $this->assertEqualsWithDelta(4000 + 450 + 375, $this->balance('expense_salaries') - $salaries, 0.001); // الغياب ما يدخل التكلفة
        $this->assertEqualsWithDelta(600, $this->balance('expense_gosi'), 0.001);

        $bank = FinancialAccount::where('type', 'bank')->first();
        app(HrService::class)->pay($run, $bank->id, $this->owner);
        $this->assertEqualsWithDelta(0, $this->balance('salaries_payable'), 0.001);
        $this->assertEqualsWithDelta(4000 + 450 + 375, $this->balance('expense_salaries') - $salaries, 0.001, 'الصرف ما يكرر المصروف');
        $this->assertBooksBalanced();
    }

    public function test_manual_entry_validation_posting_reversal_and_lock(): void
    {
        $rent = $this->account('expense_rent');
        $bank = LedgerAccount::whereNotNull('financial_account_id')->where('code', 'like', '1102%')->first();
        $group = LedgerAccount::where('code', '11')->first();
        $this->actingAs($this->owner);

        // غير متوازن
        $this->post(route('accounting.entries.store'), ['entry_date' => '2026-11-20', 'description' => 'إيجار', 'lines' => [
            ['ledger_account_id' => $rent->id, 'debit' => 3000], ['ledger_account_id' => $bank->id, 'credit' => 2500],
        ]])->assertSessionHasErrors('lines');
        // حساب مجموعة
        $this->post(route('accounting.entries.store'), ['entry_date' => '2026-11-20', 'description' => 'إيجار', 'lines' => [
            ['ledger_account_id' => $rent->id, 'debit' => 3000], ['ledger_account_id' => $group->id, 'credit' => 3000],
        ]])->assertSessionHasErrors('lines');

        $before = $this->balance($rent);
        $this->post(route('accounting.entries.store'), ['entry_date' => '2026-11-20', 'description' => 'إيجار نوفمبر', 'reference' => 'C-11', 'lines' => [
            ['ledger_account_id' => $rent->id, 'debit' => 3000, 'description' => 'المعرض'], ['ledger_account_id' => $bank->id, 'credit' => 3000],
        ]])->assertSessionHasNoErrors()->assertRedirect();
        $entry = JournalEntry::where('kind', 'manual')->latest('id')->first();
        $this->assertSame('3000.00', $entry->total);
        $this->assertEqualsWithDelta(3000, $this->balance($rent) - $before, 0.001);
        $this->get(route('accounting.entries.show', $entry))->assertOk()->assertSee('إيجار نوفمبر')->assertSee('عكس القيد');
        $this->get(route('accounting.entries.print', $entry))->assertOk()->assertSee('قيد يومية')->assertSee('ثلاثة آلاف');

        // العكس
        $this->post(route('accounting.entries.reverse', $entry), ['reason' => 'خطأ', 'entry_date' => '2026-11-21'])->assertSessionHasNoErrors();
        $this->assertSame('reversed', $entry->fresh()->status);
        $this->assertEqualsWithDelta(0, $this->balance($rent) - $before, 0.001);
        $this->post(route('accounting.entries.reverse', $entry), ['reason' => 'مرة ثانية'])->assertSessionHasErrors('entry');

        // القيد التلقائي ما ينعكس يدوياً
        $auto = JournalEntry::where('kind', 'auto')->first();
        $this->post(route('accounting.entries.reverse', $auto), ['reason' => 'x'])->assertSessionHasErrors('entry');

        // الإقفال
        $this->post(route('accounting.lock'), ['books_locked_until' => '2026-11-25'])->assertSessionHasNoErrors();
        $this->post(route('accounting.entries.store'), ['entry_date' => '2026-11-25', 'description' => 'متأخر', 'lines' => [
            ['ledger_account_id' => $rent->id, 'debit' => 10], ['ledger_account_id' => $bank->id, 'credit' => 10],
        ]])->assertSessionHasErrors('entry_date');
        $this->assertBooksBalanced();
    }

    public function test_rebuild_is_idempotent_and_statements_balance(): void
    {
        $estId = $this->owner->establishment_id;
        $ledger = app(Ledger::class);
        $ledger->rebuild($estId);
        $count = JournalEntry::count();
        $numbers = JournalEntry::orderBy('id')->pluck('number')->all();
        $debit = (float) JournalLine::sum('debit');
        $ledger->rebuild($estId);
        $this->assertSame($count, JournalEntry::count());
        $this->assertSame($numbers, JournalEntry::orderBy('id')->pluck('number')->all(), 'أرقام القيود ثابتة');
        $this->assertEqualsWithDelta($debit, (float) JournalLine::sum('debit'), 0.001);

        $st = new Statements($estId);
        $tb = $st->trialBalance('2000-01-01', '2100-01-01');
        $this->assertEqualsWithDelta($tb['totals']['debit'], $tb['totals']['credit'], 0.001);
        $this->assertTrue($st->balanceSheet(now()->toDateString())['balanced']);
        $is = $st->incomeStatement('2000-01-01', '2100-01-01');
        $this->assertEqualsWithDelta($st->balanceSheet('2100-01-01')['earnings'], $is['netProfit'], 0.01);
    }

    public function test_pages_render_for_owner_and_are_forbidden_for_cashier(): void
    {
        $entry = JournalEntry::first();
        $ar = $this->account('receivable');
        foreach ([
            route('accounting.home'), route('accounting.journal'), route('accounting.journal', ['kind' => 'sale', 'q' => 'INV']), route('accounting.chart'),
            route('accounting.chart', ['q' => 'بنك']), route('accounting.trial-balance', ['level' => 2]), route('accounting.income'),
            route('accounting.balance-sheet'), route('accounting.statement', ['account' => $ar->id]), route('accounting.statement', ['account' => LedgerAccount::where('code', '1')->value('id')]),
            route('accounting.entries.show', $entry),
        ] as $url) {
            $this->actingAs($this->owner)->get($url)->assertOk();
        }
        $this->get(route('accounting.trial-balance', ['export' => 'csv']))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->get(route('accounting.balance-sheet'))->assertSee('الميزانية متوازنة');
        $this->get(route('accounting.trial-balance'))->assertSee('الميزان متوازن');

        $this->actingAs($this->cashier)->get(route('accounting.home'))->assertForbidden();
        $this->actingAs($this->cashier)->get(route('accounting.journal'))->assertForbidden();
    }

    public function test_custom_sub_account_and_system_account_protection(): void
    {
        $this->actingAs($this->owner);
        $group = LedgerAccount::where('code', '52')->first();
        $this->post(route('accounting.accounts.store'), ['parent_id' => $group->id, 'code' => '5299', 'name' => 'اشتراكات برامج'])->assertSessionHasNoErrors();
        $acc = LedgerAccount::where('code', '5299')->first();
        $this->assertSame('expense', $acc->type);
        $this->post(route('accounting.accounts.store'), ['parent_id' => $group->id, 'code' => '5299', 'name' => 'مكرر'])->assertSessionHasErrors('code');

        $sales = $this->account('sales');
        $this->put(route('accounting.accounts.update', $sales), ['name' => 'مبيعات التجزئة', 'code' => '9999', 'parent_id' => $group->id])->assertSessionHasNoErrors();
        $sales->refresh();
        $this->assertSame('مبيعات التجزئة', $sales->name);
        $this->assertSame('4101', $sales->code, 'رمز حساب النظام ثابت');
    }
}
