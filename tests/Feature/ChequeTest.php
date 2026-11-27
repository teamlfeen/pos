<?php

namespace Tests\Feature;

use App\Accounting\Chart;
use App\Models\AccountTransfer;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Cheque;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\User;
use App\Services\PartyStatement;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChequeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $client;

    private Party $supplier;

    private FinancialAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $est = $this->owner->establishment_id;
        $this->client = Party::create(['establishment_id' => $est, 'kind' => 'company', 'code' => 'C-CHQ', 'name' => 'عميل الشيكات', 'is_customer' => true, 'balance' => 1000]);
        $this->supplier = Party::create(['establishment_id' => $est, 'kind' => 'company', 'code' => 'S-CHQ', 'name' => 'مورد الشيكات', 'is_supplier' => true, 'balance' => -800]);
        $this->bank = FinancialAccount::where('establishment_id', $est)->where('type', 'bank')->where('is_active', true)->first();
    }

    private function cheque(Party $party, string $dir, float $amount, string $due): Cheque
    {
        $this->actingAs($this->owner)->post(route('vouchers.store'), ['direction' => $dir, 'party_id' => $party->id, 'cash_register_id' => $this->register->id,
            'method' => 'cheque', 'amount' => $amount, 'cheque_number' => '000'.random_int(100, 999), 'cheque_bank' => 'مصرف الراجحي', 'due_date' => $due])
            ->assertRedirect()->assertSessionHasNoErrors();

        return Cheque::latest('id')->first();
    }

    private function holding(string $dir): float
    {
        return (float) FinancialAccount::chequeAccount($this->owner->establishment_id, $dir)->balance;
    }

    public function test_received_cheque_sits_under_collection_outside_the_drawer(): void
    {
        $cashBefore = (float) FinancialAccount::find($this->register->cash_account_id)->balance;
        $this->actingAs($this->owner)->post(route('vouchers.store'), ['direction' => 'in', 'party_id' => $this->client->id, 'cash_register_id' => $this->register->id,
            'method' => 'cheque', 'amount' => 600])->assertSessionHasErrors(['cheque_number', 'cheque_bank', 'due_date']);

        $c = $this->cheque($this->client, 'in', 600, now()->addDays(10)->toDateString());

        $this->assertSame('pending', $c->status);
        $v = $c->voucher;
        $this->assertSame('cheque', $v->method);
        $this->assertNull($v->register_session_id);
        $this->assertSame($c->number, $v->reference);
        $this->assertEqualsWithDelta(400, (float) $this->client->fresh()->balance, 0.001);
        $this->assertEqualsWithDelta(600, $this->holding('in'), 0.001);
        $this->assertEqualsWithDelta($cashBefore, (float) FinancialAccount::find($this->register->cash_account_id)->balance, 0.001);

        // الطباعة والكشف فيها رقم الشيك والبنك والاستحقاق
        $this->actingAs($this->owner)->get(route('vouchers.show', $v))->assertOk()->assertSee($c->number)->assertSee('مصرف الراجحي');
        $this->actingAs($this->owner)->get(route('vouchers.show', [$v, 'format' => 'thermal']))->assertOk()->assertSee('رقم الشيك');
        $this->assertTrue(PartyStatement::rows($this->client)->contains(fn ($r) => str_contains($r['desc'], 'شيك '.$c->number)));
        $this->actingAs($this->owner)->get(route('cheques.index'))->assertOk()->assertSee($c->number)->assertSee('عميل الشيكات')->assertSee('تحصيل');

        // ما يُختار حساب الشيكات في التحويل اليدوي ولا في الدفع
        $this->actingAs($this->owner)->post(route('account-transfers.store'), ['from_account_id' => FinancialAccount::chequeAccount($this->owner->establishment_id, 'in')->id,
            'to_account_id' => $this->bank->id, 'amount' => 100])->assertSessionHasErrors('from_account_id');
        $this->assertEqualsWithDelta(600, $this->holding('in'), 0.001);
    }

    public function test_collecting_moves_the_cheque_to_the_bank_and_locks_the_voucher(): void
    {
        $c = $this->cheque($this->client, 'in', 600, now()->toDateString());
        $bankBefore = (float) $this->bank->balance;
        $this->assertContains('cheques_in_due', collect(Alerts::for($this->owner))->pluck('key')->all());

        $this->actingAs($this->owner)->post(route('cheques.collect', $c), ['bank_account_id' => $this->bank->id, 'settled_on' => now()->toDateString()])->assertSessionHasNoErrors();

        $c->refresh();
        $this->assertSame('collected', $c->status);
        $this->assertNotNull($c->account_transfer_id);
        $this->assertEqualsWithDelta($bankBefore + 600, (float) $this->bank->fresh()->balance, 0.001);
        $this->assertEqualsWithDelta(0, $this->holding('in'), 0.001);
        $this->assertEqualsWithDelta(400, (float) $this->client->fresh()->balance, 0.001);

        // السند ما ينلغي بعد التحصيل، وتحويل التحصيل ما ينلغي من شاشة التحويلات
        $this->actingAs($this->owner)->post(route('vouchers.cancel', $c->voucher), ['reason' => 'x'])->assertSessionHasErrors('voucher');
        $this->actingAs($this->owner)->post(route('account-transfers.cancel', $c->transfer), ['reason' => 'x'])->assertSessionHasErrors('transfer');
        $this->actingAs($this->owner)->post(route('cheques.collect', $c), ['bank_account_id' => $this->bank->id, 'settled_on' => now()->toDateString()])->assertSessionHasErrors('cheque');
    }

    public function test_bounce_restores_the_customer_balance_even_after_collection(): void
    {
        $pending = $this->cheque($this->client, 'in', 300, now()->addDay()->toDateString());
        $collected = $this->cheque($this->client, 'in', 200, now()->toDateString());
        $this->actingAs($this->owner)->post(route('cheques.collect', $collected), ['bank_account_id' => $this->bank->id, 'settled_on' => now()->toDateString()]);
        $bankBefore = (float) $this->bank->fresh()->balance;
        $this->assertEqualsWithDelta(500, (float) $this->client->fresh()->balance, 0.001);

        $this->actingAs($this->owner)->post(route('cheques.bounce', $pending), ['reason' => 'عدم كفاية الرصيد'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('cheques.bounce', $collected), ['reason' => 'توقيع غير مطابق'])->assertSessionHasNoErrors();

        $this->assertSame(['bounced', 'bounced'], [$pending->fresh()->status, $collected->fresh()->status]);
        $this->assertSame('عدم كفاية الرصيد', $pending->fresh()->bounce_reason);
        $this->assertNotNull($pending->voucher->fresh()->cancelled_at);
        $this->assertEqualsWithDelta(1000, (float) $this->client->fresh()->balance, 0.001);
        $this->assertEqualsWithDelta(0, $this->holding('in'), 0.001);
        $this->assertEqualsWithDelta($bankBefore - 200, (float) $this->bank->fresh()->balance, 0.001);
        $this->assertSame('cancelled', AccountTransfer::find($collected->fresh()->account_transfer_id)->status);
        $this->assertTrue(PartyStatement::rows($this->client)->contains(fn ($r) => str_starts_with($r['desc'], 'ارتداد شيك')));
        $this->actingAs($this->owner)->post(route('cheques.bounce', $pending), ['reason' => 'x'])->assertSessionHasErrors('cheque');
    }

    public function test_issued_cheque_is_a_liability_until_the_bank_pays_it(): void
    {
        $c = $this->cheque($this->supplier, 'out', 800, now()->addDays(2)->toDateString());
        $this->assertSame('out', $c->direction);
        $this->assertEqualsWithDelta(0, (float) $this->supplier->fresh()->balance, 0.001);
        $this->assertEqualsWithDelta(-800, $this->holding('out'), 0.001);
        $this->assertStringStartsWith('PV-', $c->voucher->voucher_number);
        $this->assertContains('cheques_out_due', collect(Alerts::for($this->owner))->pluck('key')->all());

        $ledger = Chart::forFinancial(FinancialAccount::chequeAccount($this->owner->establishment_id, 'out'));
        $this->assertSame('liability', $ledger->type);
        $this->assertStringStartsWith('2110', $ledger->code);
        $this->assertStringStartsWith('1105', Chart::forFinancial(FinancialAccount::chequeAccount($this->owner->establishment_id, 'in'))->code);

        $bankBefore = (float) $this->bank->balance;
        $this->actingAs($this->owner)->post(route('cheques.collect', $c), ['bank_account_id' => $this->bank->id, 'settled_on' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta($bankBefore - 800, (float) $this->bank->fresh()->balance, 0.001);
        $this->assertEqualsWithDelta(0, $this->holding('out'), 0.001);
        $this->actingAs($this->owner)->get(route('cheques.index', ['dir' => 'out', 'status' => 'collected']))->assertOk()->assertSee($c->number)->assertSee('مصروف من البنك');
    }

    public function test_cancelling_a_pending_cheque_voucher_cancels_the_cheque(): void
    {
        $c = $this->cheque($this->client, 'in', 250, now()->addDays(5)->toDateString());
        $this->actingAs($this->owner)->post(route('vouchers.cancel', $c->voucher), ['reason' => 'تسجيل مكرر'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $c->fresh()->status);
        $this->assertEqualsWithDelta(1000, (float) $this->client->fresh()->balance, 0.001);
        $this->assertEqualsWithDelta(0, $this->holding('in'), 0.001);
        $this->assertSame(0, CashMovement::where('method', 'cheque')->whereNotNull('register_session_id')->count());
    }

    public function test_maturity_report_groups_pending_cheques_and_tracks_bounce_rate(): void
    {
        $soon = $this->cheque($this->client, 'in', 300, now()->addDays(3)->toDateString());
        $this->cheque($this->client, 'in', 200, now()->subDay()->toDateString());
        $this->cheque($this->supplier, 'out', 450, now()->addDays(40)->toDateString());
        $bad = $this->cheque($this->client, 'in', 100, now()->toDateString());
        $this->post(route('cheques.bounce', $bad), ['reason' => 'رصيد غير كافٍ'])->assertSessionHasNoErrors();

        $rows = collect($this->get(route('reports.show', 'cheques-maturity'))->assertOk()->assertSee('صافي التدفق المتوقع')->viewData('rows'))->keyBy('bucket');
        $this->assertSame([1, 200.0], [$rows['حلّ تاريخها أو تجاوزته']['in_count'], $rows['حلّ تاريخها أو تجاوزته']['in']]);
        $this->assertEqualsWithDelta(300, $rows['خلال 7 أيام']['in'], 0.001);
        $this->assertEqualsWithDelta(-450, $rows['31 - 60 يوم']['net'], 0.001);

        $party = collect($this->get(route('reports.show', ['cheques-maturity', 'cheque_view' => 'party']))->assertOk()->viewData('rows'))->firstWhere('party', 'عميل الشيكات');
        $this->assertSame([2, 1, '100%'], [$party['pending_count'], $party['bounced_count'], $party['rate']]);
        $this->get(route('reports.show', ['cheques-maturity', 'cheque_view' => 'details']))->assertOk()->assertSee($soon->number)->assertSee('في المكتب');
        $this->get(route('reports.export', ['cheques-maturity', 'csv']))->assertOk();
    }

    public function test_issued_cheque_prints_on_the_bank_leaf_with_amount_in_words(): void
    {
        $out = $this->cheque($this->supplier, 'out', 3500.25, now()->addDays(10)->toDateString());
        $this->get(route('cheques.print', $out))->assertOk()->assertSee('مورد الشيكات')->assertSee('#3,500.25#')
            ->assertSee(\App\Support\Tafqeet::sar(3500.25))->assertSee($out->due_date->format('d/m/Y'))->assertSee('يصرف للمستفيد الأول');
        $this->get(route('cheques.index', ['dir' => 'out']))->assertSee(route('cheques.print', $out));
        // المستلم ما ينطبع
        $in = $this->cheque($this->client, 'in', 100, now()->toDateString());
        $this->get(route('cheques.print', $in))->assertNotFound();
    }

    public function test_issued_cheque_takes_the_next_leaf_from_the_cheque_book(): void
    {
        $this->actingAs($this->owner)->post(route('cheques.books.store'), ['financial_account_id' => $this->bank->id, 'first_number' => '000098', 'leaves' => 3])->assertSessionHasNoErrors();
        $book = \App\Models\ChequeBook::latest('id')->first();
        $this->assertSame([98, 100, 6], [(int) $book->first_number, (int) $book->last_number, (int) $book->digits]);
        $this->post(route('cheques.books.store'), ['financial_account_id' => $this->bank->id, 'first_number' => '100', 'leaves' => 5])->assertSessionHasErrors('first_number');
        $this->get(route('vouchers.index'))->assertSee('الورقة 000098');

        $pay = fn () => $this->post(route('vouchers.store'), ['direction' => 'out', 'party_id' => $this->supplier->id, 'cash_register_id' => $this->register->id,
            'method' => 'cheque', 'amount' => 100, 'cheque_book_id' => $book->id, 'due_date' => now()->addDays(5)->toDateString()]);
        foreach (['000098', '000099', '000100'] as $no) {
            $pay()->assertSessionHasNoErrors();
            $c = Cheque::latest('id')->first();
            $this->assertSame([$no, $this->bank->name, $book->id], [$c->number, $c->bank_name, $c->cheque_book_id]);
        }
        $this->assertFalse($book->fresh()->is_active);
        $pay()->assertSessionHasErrors('cheque_book_id');
        $this->assertSame(0, $book->fresh()->remaining());
        $this->get(route('cheques.index', ['dir' => 'out']))->assertSee('انتهى الدفتر');
    }

    public function test_book_low_alert(): void
    {
        \App\Models\ChequeBook::create(['establishment_id' => $this->owner->establishment_id, 'financial_account_id' => $this->bank->id, 'first_number' => 1, 'last_number' => 10, 'next_number' => 7]);
        $this->assertContains('cheque_book_low', collect(Alerts::for($this->owner))->pluck('key')->all());
    }

    public function test_bounced_cheque_can_be_represented_once(): void
    {
        $c = $this->cheque($this->client, 'in', 400, now()->toDateString());
        $this->post(route('cheques.bounce', $c), ['reason' => 'رصيد غير كافٍ'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(1000, (float) $this->client->fresh()->balance, 0.001);

        $this->post(route('cheques.represent', $c), ['due_date' => now()->addDays(3)->toDateString()])->assertSessionHasNoErrors();
        $new = Cheque::latest('id')->first();
        $this->assertSame([$c->number, 'pending', $c->id], [$new->number, $new->status, $new->represented_from_id]);
        $this->assertEqualsWithDelta(600, (float) $this->client->fresh()->balance, 0.001);
        $this->assertEqualsWithDelta(400, $this->holding('in'), 0.001);
        $this->post(route('cheques.represent', $c), ['due_date' => now()->addDays(3)->toDateString()])->assertSessionHasErrors('cheque');
        $this->get(route('cheques.index', ['status' => 'all']))->assertSee('أُعيد تقديمه')->assertSee('إعادة تقديم بعد ارتداد');
    }
}
