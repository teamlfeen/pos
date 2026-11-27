<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CustomerDeposit;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\PrepaidExpense;
use App\Models\Product;
use App\Models\User;
use App\Services\PrepaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PrepaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل العربون', 'code' => 'C-DEP', 'is_customer' => true]);
    }

    private function balance(string $key, ?int $partyId = null, ?int $departmentId = null): float
    {
        $a = LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('system_key', $key)->firstOrFail();
        $q = JournalLine::where('ledger_account_id', $a->id)->when($partyId, fn ($q) => $q->where('party_id', $partyId))->when($departmentId, fn ($q) => $q->where('department_id', $departmentId));

        return $a->natural((float) $q->sum('debit'), (float) $q->sum('credit'));
    }

    private function assertBooksBalanced(): void
    {
        JournalEntry::with('lines')->get()->each(fn ($e) => $this->assertEqualsWithDelta((float) $e->lines->sum('debit'), (float) $e->lines->sum('credit'), 0.001, $e->number));
    }

    private function deposit(float $amount, array $extra = []): CustomerDeposit
    {
        $this->actingAs($this->owner)->post(route('deposits.store'), [
            'party_id' => $this->customer->id, 'amount' => $amount, 'purpose' => 'حجز جوال', 'cash_register_id' => $this->register->id, 'method' => 'cash',
        ] + $extra)->assertSessionHasNoErrors()->assertRedirect();

        return CustomerDeposit::latest('id')->firstOrFail();
    }

    public function test_deposit_is_a_liability_consumed_by_pos_sale_and_refunded(): void
    {
        $cashBefore = (float) $this->register->cashAccount->fresh()->balance;
        $d = $this->deposit(300);
        $this->assertStringStartsWith('DEP', $d->number);
        $this->assertEqualsWithDelta($cashBefore + 300, (float) $this->register->cashAccount->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta(300, $this->balance('customer_deposits', $this->customer->id), 0.01);
        $this->assertSame('customer_deposit', CashMovement::where(['source_type' => 'customer_deposit', 'source_id' => $d->id])->value('category'));
        $this->actingAs($this->owner)->get(route('deposits.index'))->assertOk()->assertSee($d->number);
        $this->actingAs($this->owner)->get(route('deposits.voucher', $d))->assertOk()->assertSee('سند قبض عربون')->assertSee('ثلاثمائة');
        $this->actingAs($this->owner)->get(route('pos'))->assertOk()->assertSee('data-deposit="300"', false);
        $this->actingAs($this->owner)->get(route('parties.show', $this->customer))->assertOk()->assertSee('عربون قائم للعميل');

        // البيع: 230 كلها من العربون + ما يقبل أكثر من المتاح أو بدون عميل
        $p = Product::where('type', 'stock')->first();
        $p->update(['price' => 115, 'cost' => 60]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 20]);
        $sale = fn (array $payments, ?int $party) => $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $party, 'items' => [['product_id' => $p->id, 'quantity' => 2]], 'payments' => $payments,
        ]);
        $sale([['method' => 'deposit', 'amount' => 230]], null)->assertStatus(422);
        $sale([['method' => 'deposit', 'amount' => 230]], $this->customer->id)->assertCreated();
        $inv = Invoice::latest('id')->first();
        $this->assertSame('paid', $inv->payment_status);
        $this->assertEqualsWithDelta(70, $d->fresh()->remaining(), 0.01);
        $this->assertEqualsWithDelta(0, $this->balance('receivable', $this->customer->id), 0.01, 'الفاتورة مسددة من العربون');
        $this->assertEqualsWithDelta(70, $this->balance('customer_deposits', $this->customer->id), 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->customer->fresh()->balance, 0.01);
        $this->actingAs($this->owner)->get(route('invoices.show', $inv))->assertOk()->assertSee('من العربون');

        // الثانية: 70 عربون + 160 نقد، وما يقبل 100 من العربون
        $sale([['method' => 'deposit', 'amount' => 100], ['method' => 'cash', 'amount' => 130]], $this->customer->id)->assertStatus(422);
        $sale([['method' => 'deposit', 'amount' => 70], ['method' => 'cash', 'amount' => 160]], $this->customer->id)->assertCreated();
        $this->assertSame('used', $d->fresh()->status);
        $this->assertEqualsWithDelta(0, $this->balance('customer_deposits', $this->customer->id), 0.01);

        // عربون ثاني يُرد جزء منه ثم الباقي
        $d2 = $this->deposit(500, ['method' => 'card', 'payment_terminal_id' => \App\Models\PaymentTerminal::where('branch_id', $this->register->branch_id)->value('id')]);
        $this->actingAs($this->owner)->post(route('deposits.refund', $d2), ['amount' => 600, 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasErrors('amount');
        $this->actingAs($this->owner)->post(route('deposits.refund', $d2), ['amount' => 200, 'note' => 'ألغى جزء', 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('open', $d2->fresh()->status);
        $this->actingAs($this->owner)->post(route('deposits.refund', $d2), ['amount' => 300, 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('refunded', $d2->fresh()->status);
        $this->assertEqualsWithDelta(0, $this->balance('customer_deposits', $this->customer->id), 0.01);
        $this->assertBooksBalanced();

        // إعادة البناء تعطي نفس الأرصدة
        $this->artisan('accounting:rebuild')->assertSuccessful();
        $this->assertEqualsWithDelta(0, $this->balance('customer_deposits', $this->customer->id), 0.01);
        $this->assertEqualsWithDelta(0, $this->balance('receivable', $this->customer->id), 0.01);
        $this->assertBooksBalanced();
    }

    public function test_prepaid_expense_amortizes_monthly_and_closes_early(): void
    {
        $dept = $this->register->department_id;
        $rentBefore = $this->balance('expense_rent', null, $dept);
        $this->actingAs($this->owner)->post(route('accounting.prepaids.store'), [
            'description' => 'إيجار سنوي', 'expense_type' => 'rent', 'amount' => 12000, 'months' => 7, 'start_month' => '2026-09',
            'cash_register_id' => $this->register->id, 'method' => 'cash',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $p = PrepaidExpense::latest('id')->firstOrFail();

        // 12000 / 7 = 1714.28 والأخير 1714.32؛ سبتمبر-نوفمبر مستحقة الآن
        $this->assertSame(3, $p->amortizations()->count());
        $this->assertEqualsWithDelta(1714.28 * 3, (float) $p->amortized_amount, 0.01);
        $this->assertEqualsWithDelta(12000 - 1714.28 * 3, $this->balance('prepaid_expenses'), 0.01);
        $this->assertEqualsWithDelta($rentBefore + 1714.28 * 3, $this->balance('expense_rent', null, $dept), 0.01);
        $this->assertSame('2026-09-01', JournalEntry::where('source_type', 'prepaid_amortization')->orderBy('entry_date')->first()->entry_date->toDateString());
        $this->assertSame(0, app(PrepaymentService::class)->amortizeAll(), 'ما يتكرر');

        // الشهور التالية + آخر قسط بالفرق
        Carbon::setTestNow(Carbon::parse('2027-06-02 09:00', config('app.display_timezone')));
        $this->artisan('prepaid:amortize')->assertSuccessful();
        $p->refresh();
        $this->assertSame('completed', $p->status);
        $this->assertEqualsWithDelta(1714.32, (float) $p->amortizations()->where('month', '2027-03')->value('amount'), 0.001);
        $this->assertEqualsWithDelta(0, $this->balance('prepaid_expenses'), 0.01);

        // إنهاء مبكر: الباقي على الشهر الحالي
        $this->actingAs($this->owner)->post(route('accounting.prepaids.store'), [
            'description' => 'تأمين', 'expense_type' => 'other', 'amount' => 1200, 'months' => 12, 'start_month' => '2027-05',
            'cash_register_id' => $this->register->id, 'method' => 'cash',
        ])->assertSessionHasNoErrors();
        $q = PrepaidExpense::latest('id')->first();
        $this->assertEqualsWithDelta(200, (float) $q->amortized_amount, 0.01);
        $this->actingAs($this->owner)->get(route('accounting.prepaids.show', $q))->assertOk()->assertSee('جدول الإطفاء');
        $this->actingAs($this->owner)->post(route('accounting.prepaids.close', $q))->assertSessionHasNoErrors();
        $q->refresh();
        $this->assertSame('closed', $q->status);
        $this->assertEqualsWithDelta(1100, (float) $q->amortizations()->where('month', '2027-06')->value('amount'), 0.01);
        $this->assertEqualsWithDelta(0, $this->balance('prepaid_expenses'), 0.01);
        $this->actingAs($this->owner)->get(route('accounting.prepaids', ['status' => 'all']))->assertOk()->assertSee('تأمين');
        $this->assertBooksBalanced();

        // شهر واحد = مصروف عادي
        $this->actingAs($this->owner)->post(route('accounting.prepaids.store'), [
            'description' => 'x', 'expense_type' => 'rent', 'amount' => 100, 'months' => 1, 'start_month' => '2027-06', 'cash_register_id' => $this->register->id, 'method' => 'cash',
        ])->assertSessionHasErrors('months');
    }
}
