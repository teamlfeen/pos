<?php

namespace Tests\Feature;

use App\Models\AccountTransfer;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\User;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosCashMovementTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private CashRegister $register;

    private FinancialAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->first();
        $this->bank = FinancialAccount::where('establishment_id', $this->cashier->establishment_id)->where('type', 'bank')->first();
    }

    private function expected(): float
    {
        return app(RegisterSessionService::class)->summary($this->register->openSession->fresh())['expected_cash'];
    }

    private function move(array $data): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->cashier)->postJson(route('pos.cash'), ['cash_register_id' => $this->register->id] + $data);
    }

    public function test_drop_and_pay_in_move_cash_on_this_shift(): void
    {
        $start = $this->expected();
        $r = $this->move(['kind' => 'drop', 'amount' => 200, 'account_id' => $this->bank->id, 'notes' => 'تسليم زيادة'])->assertCreated();
        $this->assertEqualsWithDelta($start - 200, $r->json('expected_cash'), 0.001);
        $this->move(['kind' => 'pay_in', 'amount' => 50, 'account_id' => $this->bank->id])->assertCreated();
        $this->assertEqualsWithDelta($start - 150, $this->expected(), 0.001);

        $t = AccountTransfer::latest('id')->skip(1)->first();
        $this->assertSame($this->register->cash_account_id, $t->from_account_id);
        $this->assertStringContainsString('تسليم زيادة', $t->notes);
        // حتى لو فيه صندوق ثاني مفتوح على نفس حساب النقدية، الحركة على هذا الصندوق
        $this->assertSame($this->register->id, CashMovement::where('source_type', 'account_transfer')->where('source_id', $t->id)->where('method', 'cash')->value('cash_register_id'));
    }

    public function test_petty_expense_from_the_drawer(): void
    {
        $start = $this->expected();
        $this->move(['kind' => 'expense', 'amount' => 15, 'expense_type' => 'hospitality', 'notes' => 'ماء'])->assertCreated();
        $m = CashMovement::latest('id')->first();
        $this->assertSame(['expense', 'out', 'cash', 'hospitality', 'ماء'], [$m->category, $m->direction, $m->method, $m->expense_type, $m->description]);
        $this->assertSame($this->register->openSession->id, $m->register_session_id);
        $this->assertEqualsWithDelta($start - 15, $this->expected(), 0.001);
    }

    public function test_guards(): void
    {
        $this->move(['kind' => 'drop', 'amount' => 10, 'account_id' => $this->register->cash_account_id])->assertStatus(422)->assertJsonValidationErrors('account_id');
        $this->move(['kind' => 'expense', 'amount' => 10])->assertStatus(422)->assertJsonValidationErrors('expense_type');
        $this->move(['kind' => 'drop', 'amount' => 99999999 / 100, 'account_id' => $this->bank->id])->assertStatus(422)->assertJsonValidationErrors('amount');
        $custody = FinancialAccount::create(['establishment_id' => $this->cashier->establishment_id, 'type' => 'cash', 'name' => 'عهدة', 'is_active' => true, 'custodian_id' => $this->cashier->id]);
        $this->move(['kind' => 'drop', 'amount' => 10, 'account_id' => $custody->id])->assertStatus(422)->assertJsonValidationErrors('account_id');
        $cheque = FinancialAccount::chequeAccount($this->cashier->establishment_id, 'in');
        $this->move(['kind' => 'pay_in', 'amount' => 10, 'account_id' => $cheque->id])->assertStatus(422);

        $closed = CashRegister::whereDoesntHave('openSession')->whereIn('branch_id', $this->cashier->branchIds())->first();
        if ($closed) {
            $this->actingAs($this->cashier)->postJson(route('pos.cash'), ['cash_register_id' => $closed->id, 'kind' => 'expense', 'amount' => 5, 'expense_type' => 'other'])
                ->assertStatus(422)->assertJsonPath('errors.amount.0', 'افتح الوردية أولًا.');
        }
        $floor = User::where('establishment_id', $this->cashier->establishment_id)->get()->first(fn ($u) => ! $u->can('manage-cash'));
        $this->actingAs($floor)->postJson(route('pos.cash'), ['cash_register_id' => $this->register->id, 'kind' => 'expense', 'amount' => 5, 'expense_type' => 'other'])->assertForbidden();
    }

    public function test_pos_shows_the_cash_dialog(): void
    {
        $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('id="cashDlg"', false)->assertSee($this->bank->name)->assertSee('حركة نقدية');
    }
    public function test_petty_cash_on_an_employee_advance_or_custody(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $est = $owner->establishment_id;
        $employee = \App\Models\Employee::create([
            'establishment_id' => $est, 'branch_id' => $this->register->branch_id, 'code' => 'EMP-POS',
            'name' => 'موظف الدرج', 'nationality' => 'SA', 'hire_date' => '2026-01-01', 'basic_salary' => 4000, 'housing_allowance' => 0,
            'transport_allowance' => 0, 'other_allowance' => 0, 'shift_start' => '09:00', 'shift_end' => '17:00', 'weekly_off' => [5],
        ]);
        $start = $this->expected();

        // الكاشير بلا صلاحية الموارد البشرية: لا يصرف سلفة
        $this->move(['kind' => 'advance', 'amount' => 100, 'employee_id' => $employee->id])->assertForbidden();

        // السلفة من الدرج: ذمة على الموظف بأقساط، وتنقص نقد الوردية
        $r = $this->actingAs($owner)->postJson(route('pos.cash'), ['cash_register_id' => $this->register->id, 'kind' => 'advance', 'amount' => 90, 'employee_id' => $employee->id, 'installments' => 3])->assertCreated();
        $adv = \App\Models\EmployeeAdvance::where('employee_id', $employee->id)->firstOrFail();
        $this->assertSame([90.0, 3, 30.0], [(float) $adv->amount, (int) $adv->installments, (float) $adv->installment_amount]);
        $this->assertSame($this->register->cash_account_id, $adv->financial_account_id);
        $this->assertEqualsWithDelta($start - 90, $r->json('expected_cash'), 0.001);
        $this->actingAs($owner)->postJson(route('pos.cash'), ['cash_register_id' => $this->register->id, 'kind' => 'advance', 'amount' => 50])->assertJsonValidationErrors('employee_id');

        // العهدة: من الدرج إلى حساب عهدة الموظف، ثم يُرجع الباقي بإيداع في الدرج
        $this->move(['kind' => 'custody', 'amount' => 100, 'custodian_id' => $this->cashier->id, 'notes' => 'مشتريات المحل'])->assertCreated();
        $custody = FinancialAccount::where('custodian_id', $this->cashier->id)->firstOrFail();
        $this->assertEqualsWithDelta(100, (float) $custody->balance, 0.001);
        $this->assertEqualsWithDelta($start - 190, $this->expected(), 0.001);
        $this->move(['kind' => 'pay_in', 'amount' => 40, 'account_id' => $custody->id])->assertCreated();
        $this->assertEqualsWithDelta(60, (float) $custody->fresh()->balance, 0.001);
        $this->assertEqualsWithDelta($start - 150, $this->expected(), 0.001);
        // العهدة ليست وجهة للسحب العادي، ولا مستلم من منشأة أخرى
        $this->move(['kind' => 'drop', 'amount' => 10, 'account_id' => $custody->id])->assertJsonValidationErrors('account_id');
        $other = User::where('establishment_id', '!=', $est)->value('id');
        if ($other) {
            $this->move(['kind' => 'custody', 'amount' => 10, 'custodian_id' => $other])->assertJsonValidationErrors('custodian_id');
        }

        $this->artisan('accounting:check', ['establishment' => $est])->assertExitCode(0);
        $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee(__('على من؟'))->assertSee(__('استرداد عهدة'))->assertDontSee(__('سلفة موظف'));
    }
}
