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
use App\Models\PaymentTerminal;
use App\Models\PrepaidExpense;
use App\Models\Product;
use App\Models\User;
use App\Reports\Parties\DepositAging;
use App\Reports\ReportContext;
use App\Reports\Tax\VatReturn;
use App\Services\PrepaymentService;
use App\Support\DateRange;
use App\Zatca\XmlBuilder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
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
        $d = $this->deposit(300, ['taxable' => 0]); // تأمين مسترد: بدون فاتورة دفعة مقدمة
        $this->assertStringStartsWith('DEP', $d->number);
        $this->assertNull($d->invoice_id);
        $this->assertEqualsWithDelta($cashBefore + 300, (float) $this->register->cashAccount->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta(300, $this->balance('customer_deposits', $this->customer->id), 0.01);
        $this->assertSame('customer_deposit', CashMovement::where(['source_type' => 'customer_deposit', 'source_id' => $d->id])->value('category'));
        $this->actingAs($this->owner)->get(route('deposits.index'))->assertOk()->assertSee($d->number);
        $this->actingAs($this->owner)->get(route('deposits.voucher', $d))->assertOk()->assertSee('سند قبض عربون')->assertSee('ثلاثمائة');
        $this->actingAs($this->owner)->get(route('pos', ['register' => \App\Models\CashRegister::whereHas('openSession')->value('id')]))->assertOk()->assertSee('data-deposit="300"', false);
        $this->actingAs($this->owner)->get(route('parties.show', $this->customer))->assertOk()->assertSee('رصيد العميل المقدم')->assertSee('data-tab="moves"', false);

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
        $d2 = $this->deposit(500, ['method' => 'card', 'payment_terminal_id' => PaymentTerminal::where('branch_id', $this->register->branch_id)->value('id')]);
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

    public function test_deposit_gets_a_receipt_voucher_only_and_the_tax_invoice_is_issued_at_sale(): void
    {
        // الأصل (TAS-3032): لا فاتورة دفعة مقدمة ولا ضريبة عند القبض، حتى لو أرسل النموذج taxable=1
        $this->assertNotEmpty($this->owner->establishment->vat_number);
        $this->assertFalse((bool) $this->owner->establishment->prepayment_invoice);
        $this->actingAs($this->owner)->get(route('deposits.index'))->assertOk()->assertDontSee('name="taxable"', false)->assertSee('ويُصدر له سند قبض فقط');
        $day = now(config('app.display_timezone'))->toDateString();
        $vatBefore = VatReturn::figures($this->owner, $day, $day)['output'];
        $invoices = Invoice::count();
        $d = $this->deposit(115, ['taxable' => 1]);
        $this->assertNull($d->invoice_id);
        $this->assertFalse((bool) $d->taxable);
        $this->assertEqualsWithDelta(0, (float) $d->vat, 0.001);
        $this->assertSame($invoices, Invoice::count(), 'لا مستند ضريبي عند القبض');
        $this->assertEqualsWithDelta($vatBefore, VatReturn::figures($this->owner, $day, $day)['output'], 0.01);
        $this->assertEqualsWithDelta(115, $this->balance('customer_deposits', $this->customer->id), 0.01, 'الالتزام بالمبلغ كاملًا');
        $this->actingAs($this->owner)->get(route('deposits.voucher', $d))->assertOk()->assertSee('سند قبض عربون');

        // البيع: فاتورة ضريبية بكامل المبلغ وضريبته، والعربون طريقة دفع
        $p = Product::where('type', 'stock')->first();
        $p->update(['price' => 115, 'cost' => 60]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 5]);
        $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'party_id' => $this->customer->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'deposit', 'amount' => 115]]])->assertCreated();
        $inv = Invoice::latest('id')->first();
        $this->assertSame('sale', $inv->kind);
        $this->assertEqualsWithDelta(115, (float) $inv->total, 0.01);
        $this->assertEqualsWithDelta(15, (float) $inv->vat, 0.01);
        $this->assertSame('paid', $inv->payment_status);
        $this->assertEqualsWithDelta($vatBefore + 15, VatReturn::figures($this->owner, $day, $day)['output'], 0.01);
        $this->assertEqualsWithDelta(0, $this->balance('customer_deposits', $this->customer->id), 0.01);
        $this->assertBooksBalanced();
    }

    public function test_prepayment_invoice_is_an_opt_in_tax_setting(): void
    {
        $this->actingAs($this->owner)->get(route('taxes.index'))->assertOk()->assertSee('data-prepayment-invoice="0"', false);
        $this->put(route('taxes.prepayments'), ['prepayment_invoice' => 1])->assertSessionHas('status');
        $this->assertTrue((bool) $this->owner->establishment->fresh()->prepayment_invoice);
        $this->get(route('deposits.index'))->assertSee('name="taxable"', false);
        $this->assertNotNull($this->deposit(115)->invoice_id);
        $this->put(route('taxes.prepayments'), ['prepayment_invoice' => 0]);
        $this->assertNull($this->deposit(115)->invoice_id);

        $cashier = User::factory()->create(['establishment_id' => $this->owner->establishment_id, 'role' => 'cashier']);
        $this->actingAs($cashier)->put(route('taxes.prepayments'), ['prepayment_invoice' => 1])->assertForbidden();
        $this->assertFalse((bool) $this->owner->establishment->fresh()->prepayment_invoice);
    }

    public function test_taxable_deposit_issues_prepayment_invoice_deducted_in_final_invoice_and_refund_credit_note(): void
    {
        $this->owner->establishment->update(['prepayment_invoice' => true]); // فاتورة الدفعة المقدمة اختيارية (TAS-3032)
        $day = now(config('app.display_timezone'))->toDateString();
        $vatBefore = VatReturn::figures($this->owner, $day, $day)['output'];
        $outBefore = $this->balance('vat_output');

        // القبض: 115 شامل الضريبة ← فاتورة دفعة مقدمة 100 + 15، والالتزام صافي 100
        $d = $this->deposit(115);
        $pre = $d->invoice;
        $this->assertNotNull($pre);
        $this->assertSame('prepayment', $pre->kind);
        $this->assertStringStartsWith('ADI', $pre->number);
        $this->assertEqualsWithDelta(15, (float) $d->vat, 0.001);
        $this->assertEqualsWithDelta(15, (float) $pre->vat, 0.001);
        $this->assertSame('cash', $pre->payments()->value('method'));
        $this->assertEqualsWithDelta(100, $this->balance('customer_deposits', $this->customer->id), 0.01);
        $this->assertEqualsWithDelta($outBefore + 15, $this->balance('vat_output'), 0.01);
        $this->actingAs($this->owner)->get(route('invoices.show', $pre))->assertOk()->assertSee('دفعة مقدمة')->assertSee($d->number);
        $this->actingAs($this->owner)->get(route('invoices.print', [$pre, 'format' => 'a4']))->assertOk()->assertSee('فاتورة ضريبية مبسطة — دفعة مقدمة');
        $this->actingAs($this->owner)->get(route('invoices.index', ['kind' => 'prepayment']))->assertOk()->assertSee($pre->number);
        $this->actingAs($this->owner)->get(route('deposits.index'))->assertOk()->assertSee($pre->number);
        $this->actingAs($this->owner)->get(route('deposits.voucher', $d))->assertOk()->assertSee('فاتورة الدفعة المقدمة');
        $xml = XmlBuilder::build($pre->fresh(), 1, 'x', now());
        $this->assertStringContainsString('>386</cbc:InvoiceTypeCode>', $xml);

        // الفاتورة النهائية 230: 115 من العربون + 115 نقد ← سطر خصم بمرجع 386 وPrepaidAmount
        $p = Product::where('type', 'stock')->first();
        $p->update(['price' => 115, 'cost' => 60, 'tax_rate_id' => null]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 20]);
        $salesBefore = (float) Invoice::where('kind', 'sale')->sum('total');
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $this->customer->id, 'items' => [['product_id' => $p->id, 'quantity' => 2]],
            'payments' => [['method' => 'deposit', 'amount' => 115], ['method' => 'cash', 'amount' => 115]],
        ])->assertCreated();
        $inv = Invoice::where('kind', 'sale')->latest('id')->first();
        $this->assertEqualsWithDelta(30, (float) $inv->vat, 0.001);
        $this->assertEqualsWithDelta(15, (float) $inv->depositUses()->value('vat'), 0.001);
        $this->assertSame('used', $d->fresh()->status);
        $this->assertEqualsWithDelta(0, $this->balance('customer_deposits', $this->customer->id), 0.01, 'الالتزام والضريبة يقفلون');
        $this->assertEqualsWithDelta($outBefore + 30, $this->balance('vat_output'), 0.01, 'الضريبة الكلية = ضريبة التوريد مرة واحدة');
        $this->assertEqualsWithDelta($vatBefore + 30, VatReturn::figures($this->owner, $day, $day)['output'], 0.01);
        $this->assertEqualsWithDelta($salesBefore + 230, (float) Invoice::where('kind', 'sale')->sum('total'), 0.01);

        $xml = XmlBuilder::build($inv->fresh(), 2, 'x', now());
        $this->assertStringContainsString('<cbc:DocumentTypeCode>386</cbc:DocumentTypeCode>', $xml);
        $this->assertStringContainsString('<cbc:ID>'.$pre->number.'</cbc:ID>', $xml);
        $this->assertStringContainsString('<cbc:PrepaidAmount currencyID="SAR">115.00</cbc:PrepaidAmount><cbc:PayableAmount currencyID="SAR">115.00</cbc:PayableAmount>', $xml);
        $this->assertStringContainsString('<cbc:TaxableAmount currencyID="SAR">100.00</cbc:TaxableAmount><cbc:TaxAmount currencyID="SAR">15.00</cbc:TaxAmount>', $xml);
        // QR: الوسم 4 = المستحق بعد الدفعة المقدمة (BT-115)، والوسم 5 = ضريبة الفاتورة كاملة (BT-110)
        $qr = \App\Support\ZatcaQr::decode($inv->fresh()->zatca_qr);
        $this->assertSame('115.00', $qr[4]);
        $this->assertSame('30.00', $qr[5]);
        $this->assertSame('115.00', \App\Zatca\Invoicer::qrData($inv->fresh(), now())['total']);
        $this->actingAs($this->owner)->get(route('invoices.print', [$inv, 'format' => 'a4']))->assertOk()->assertSee('المستحق بعد الدفعات المقدمة')->assertSee($pre->number);
        $this->actingAs($this->owner)->get(route('invoices.print', [$inv, 'format' => 'thermal', 'width' => 80]))->assertOk()->assertSee('يُخصم دفعة مقدمة');
        $this->actingAs($this->owner)->get(route('invoices.show', $inv))->assertOk()->assertSee('الدفعات المقدمة المخصومة');

        // الرد: عربون 230 (ضريبة 30)، رد 115 ← إشعار دائن على فاتورة الدفعة المقدمة بضريبة 15
        $d2 = $this->deposit(230);
        $this->actingAs($this->owner)->post(route('deposits.refund', $d2), ['amount' => 115, 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $use = $d2->uses()->where('kind', 'refund')->first();
        $cn = $use->creditNote;
        $this->assertSame('prepayment_refund', $cn->kind);
        $this->assertSame($d2->invoice_id, $cn->original_invoice_id);
        $this->assertEqualsWithDelta(15, (float) $cn->vat, 0.001);
        $this->assertEqualsWithDelta(100, $this->balance('customer_deposits', $this->customer->id), 0.01);
        $this->assertEqualsWithDelta($outBefore + 45, $this->balance('vat_output'), 0.01);
        $this->assertEqualsWithDelta($vatBefore + 45, VatReturn::figures($this->owner, $day, $day)['output'], 0.01);
        $xml = XmlBuilder::build($cn->fresh(), 3, 'x', now());
        $this->assertStringContainsString('>381</cbc:InvoiceTypeCode>', $xml);
        $this->assertStringContainsString('<cac:InvoiceDocumentReference><cbc:ID>'.$d2->invoice->number.'</cbc:ID>', $xml);
        $this->actingAs($this->owner)->get(route('invoices.print', [$cn, 'format' => 'a4']))->assertOk()->assertSee('رد دفعة مقدمة');

        // الباقي من العربون الثاني (115 = 100 + 15) يتخصم بضريبته كاملة
        $this->assertEqualsWithDelta(15, $d2->fresh()->vatFor(115), 0.001);

        // التقارير واللوحة ما تحسب الدفعات المقدمة مبيعات، وإعادة البناء تعطي نفس الأرصدة
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk();
        $this->actingAs($this->owner)->get(route('reports.show', 'vat-invoices'))->assertOk()->assertSee('فاتورة دفعة مقدمة');
        $before = [$this->balance('customer_deposits'), $this->balance('vat_output')];
        $this->artisan('accounting:rebuild')->assertSuccessful();
        $this->assertEqualsWithDelta($before[0], $this->balance('customer_deposits'), 0.01);
        $this->assertEqualsWithDelta($before[1], $this->balance('vat_output'), 0.01);
        $this->assertBooksBalanced();
    }

    public function test_deposit_aging_report_buckets_open_deposits_by_age(): void
    {
        $this->owner->establishment->update(['prepayment_invoice' => true]); // يعرض رقم فاتورة الدفعة المقدمة في التقرير
        $old = $this->deposit(500, ['taxable' => 0, 'expires_on' => now(config('app.display_timezone'))->addDays(5)->toDateString()]);
        $old->update(['received_on' => now(config('app.display_timezone'))->subDays(100)->toDateString(), 'expires_on' => now(config('app.display_timezone'))->subDays(10)->toDateString()]);
        $new = $this->deposit(200);
        $used = $this->deposit(50, ['taxable' => 0]);
        $used->update(['status' => 'used', 'used_amount' => 50]);

        session()->forget('status'); // رسالة القبض فيها رقم العربون
        $this->actingAs($this->owner)->get(route('reports.show', ['deposit-aging', 'party' => $this->customer->id]))->assertOk()
            ->assertSee('أعمار العربون')->assertSee($old->number)->assertSee($new->number)->assertDontSee($used->number)->assertSee('منتهي')->assertSee($new->invoice->number);
        $rows = (new DepositAging)->rows(new ReportContext(Request::create('/', 'GET', ['party' => $this->customer->id]), $this->owner, DateRange::fromRequest(Request::create('/'))))->keyBy('number');
        $this->assertEqualsWithDelta(500, $rows[$old->number]['b180'], 0.01);
        $this->assertEqualsWithDelta(200, $rows[$new->number]['b30'], 0.01);
        $this->assertTrue($rows[$old->number]['_expired']);
        $this->actingAs($this->owner)->get(route('reports.export', ['deposit-aging', 'csv']))->assertOk();
        $this->actingAs($this->owner)->get(route('deposits.index'))->assertSee(route('reports.show', 'deposit-aging'), false);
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

    public function test_amortize_with_a_stale_copy_does_not_touch_a_closed_prepaid(): void
    {
        $this->actingAs($this->owner)->post(route('accounting.prepaids.store'), [
            'description' => 'تأمين', 'expense_type' => 'other', 'amount' => 1200, 'months' => 12, 'start_month' => '2026-11',
            'cash_register_id' => $this->register->id, 'method' => 'cash',
        ])->assertSessionHasNoErrors();
        $stale = PrepaidExpense::latest('id')->firstOrFail();
        $this->assertEqualsWithDelta(100, (float) $stale->amortized_amount, 0.01);
        // أُنهي مبكرًا من جهاز، والأمر اليومي يحمل نسخة قرأها قبل ذلك (BUG-4349)
        $this->actingAs($this->owner)->post(route('accounting.prepaids.close', $stale))->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2026-12-02 09:00', config('app.display_timezone')));
        $this->assertSame(0, app(PrepaymentService::class)->amortize($stale));
        $fresh = $stale->fresh();
        $this->assertSame('closed', $fresh->status);
        $this->assertEqualsWithDelta(1200, (float) $fresh->amortizations()->sum('amount'), 0.01, 'لا يُطفأ أكثر من المبلغ');
        $this->assertEqualsWithDelta(0, $this->balance('prepaid_expenses'), 0.01);
        $this->assertBooksBalanced();
    }
}
