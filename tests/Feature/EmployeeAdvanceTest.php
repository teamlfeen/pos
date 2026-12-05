<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\FinancialAccount;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\AdvanceService;
use App\Services\HrService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeAdvanceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Employee $employee;

    private FinancialAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-11-25 09:00', config('app.display_timezone')));
        $this->employee = Employee::create([
            'establishment_id' => $this->owner->establishment_id, 'branch_id' => \App\Models\Branch::where('code', 'MAIN')->value('id'), 'code' => 'EMP-ADV',
            'name' => 'موظف السلف', 'nationality' => 'SA', 'hire_date' => '2026-01-01', 'basic_salary' => 6000, 'housing_allowance' => 1500,
            'transport_allowance' => 0, 'other_allowance' => 0, 'shift_start' => '09:00', 'shift_end' => '17:00', 'weekly_off' => [5, 6],
        ]);
        $this->bank = FinancialAccount::where('type', 'bank')->where('is_active', true)->first();
    }

    private function ledger1140(): float
    {
        $a = LedgerAccount::where('system_key', 'employee_advances')->first();

        return round((float) JournalLine::where('ledger_account_id', $a->id)->sum('debit') - (float) JournalLine::where('ledger_account_id', $a->id)->sum('credit'), 2);
    }

    private function month(): string
    {
        return now(config('app.display_timezone'))->format('Y-m');
    }

    public function test_issue_payroll_recovery_cash_repayment_and_books(): void
    {
        $bankBefore = (float) $this->bank->balance;
        $this->actingAs($this->owner)->post(route('hr.advances.store'), [
            'employee_id' => $this->employee->id, 'advance_type_id' => \App\Models\AdvanceType::forEstablishment($this->owner->establishment_id)->firstWhere('name', 'سلفة بالأقساط')->id, 'amount' => 3000, 'installments' => 3, 'start_month' => $this->month(),
            'financial_account_id' => $this->bank->id, 'reason' => 'ظرف عائلي',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $adv = EmployeeAdvance::firstOrFail();
        $this->assertStringStartsWith('ADV', $adv->number);
        $this->assertSame('1000.00', $adv->installment_amount);
        $this->assertEqualsWithDelta($bankBefore - 3000, (float) $this->bank->fresh()->balance, 0.001);
        $this->assertSame('advance', CashMovement::where('source_type', 'employee_advance')->first()->category);
        $this->assertEqualsWithDelta(3000, $this->ledger1140(), 0.001, 'مدين 1140');

        // مسير الشهر: القسط ينزل تلقائيًا ويتجدول (ما يُحتسب مسترد قبل الاعتماد)
        $hr = app(HrService::class);
        $run = $hr->generatePayroll($this->owner->establishment_id, $this->month(), null, $this->owner)->fresh();
        $item = $run->items()->where('employee_id', $this->employee->id)->first();
        $this->assertSame('1000.00', $item->advance_deduction);
        $calc = $hr->calculate($this->employee, $this->month(), 0, 0, $item->id);
        $this->assertEqualsWithDelta($calc['net'], (float) $item->net, 0.001);
        $this->assertEqualsWithDelta(0, $adv->fresh()->recovered(), 0.001);
        $this->assertEqualsWithDelta(1000, $adv->fresh()->scheduled(), 0.001);
        // إعادة الحساب ما تكرر القسط
        $hr->recalculate($run);
        $this->assertSame(1, $adv->recoveries()->count());
        $this->get(route('hr.payroll.show', $run))->assertOk()->assertSee('أقساط سلف');
        $this->get(route('hr.payroll.slips', $run))->assertOk()->assertSee('قسط سلفة');

        $hr->approve($run->fresh(), $this->owner);
        $this->assertEqualsWithDelta(1000, $adv->fresh()->recovered(), 0.001);
        $this->assertEqualsWithDelta(2000, $this->ledger1140(), 0.001, 'الاستحقاق يدين 1140 بالقسط');
        $this->assertSame('active', $adv->fresh()->status);

        // سداد نقدي، وما يتجاوز الباقي
        $this->post(route('hr.advances.repay', $adv), ['amount' => 2500, 'financial_account_id' => $this->bank->id])->assertSessionHasErrors('amount');
        $this->post(route('hr.advances.repay', $adv), ['amount' => 500, 'financial_account_id' => $this->bank->id, 'note' => 'نقدًا'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(1500, $adv->fresh()->remaining(), 0.001);
        $this->assertEqualsWithDelta(1500, $this->ledger1140(), 0.001);
        // سلفة عليها استرداد ما تنلغي
        $this->post(route('hr.advances.cancel', $adv))->assertSessionHasErrors('advance');
        $this->put(route('hr.advances.repay', $adv), ['amount' => 1500, 'financial_account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $this->assertSame('settled', $adv->fresh()->status);
        $this->assertEqualsWithDelta(0, $this->ledger1140(), 0.001);

        // الصفحات
        $this->get(route('hr.advances', ['status' => 'all']))->assertOk()->assertSee($adv->number)->assertSee('مسددة');
        $this->get(route('hr.advances.voucher', $adv))->assertOk()->assertSee('سند صرف سلفة موظف')->assertSee('ثلاثة آلاف')->assertSee('ظرف عائلي');
        $this->get(route('hr.employees.show', $this->employee))->assertOk()->assertSee('السلف')->assertSee($adv->number);
    }

    public function test_advance_types_limits_and_manager_only_options(): void
    {
        $types = \App\Models\AdvanceType::forEstablishment($this->owner->establishment_id)->keyBy('name');
        $this->assertCount(3, $types);
        [$monthEnd, $inst, $special] = [$types['سلفة آخر الشهر'], $types['سلفة بالأقساط'], $types['سلفة استثنائية']];
        $role = \App\Models\Role::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'موارد بشرية', 'permissions' => \App\Models\Role::expand(['hr'])]);
        $hr = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'موظف الموارد', 'email' => 'hr-adv@test.local', 'role' => 'staff', 'role_id' => $role->id, 'password' => 'x']);
        $hr->branches()->attach($this->employee->branch_id);
        $base = ['employee_id' => $this->employee->id, 'start_month' => $this->month(), 'financial_account_id' => $this->bank->id];

        // الاستثنائية لا تظهر ولا تُقبل لغير المدير، ولا إدارة الأنواع
        $this->actingAs($hr)->get(route('hr.advances'))->assertOk()->assertSee('سلفة بالأقساط')->assertDontSee('سلفة استثنائية')->assertDontSee('dlg-adv-types', false);
        $this->actingAs($hr)->post(route('hr.advances.store'), $base + ['advance_type_id' => $special->id, 'amount' => 500, 'installments' => 1])->assertSessionHasErrors('advance_type_id');
        $this->actingAs($hr)->post(route('hr.advance-types.store'), ['name' => 'x', 'mode' => 'installments'])->assertForbidden();

        // آخر الشهر: قسط واحد دائمًا، وبحد 50% من الراتب (7500 → 3750)
        $this->actingAs($hr)->post(route('hr.advances.store'), $base + ['advance_type_id' => $monthEnd->id, 'amount' => 4000, 'installments' => 1])->assertSessionHasErrors('amount');
        $this->actingAs($hr)->post(route('hr.advances.store'), $base + ['advance_type_id' => $monthEnd->id, 'amount' => 3000, 'installments' => 6])->assertSessionHasNoErrors();
        $adv = EmployeeAdvance::latest('id')->first();
        $this->assertSame([$monthEnd->id, 1], [$adv->advance_type_id, $adv->installments]);
        // الأقساط بحدها، والتاريخ السابق للمدير فقط
        $this->actingAs($hr)->post(route('hr.advances.store'), $base + ['advance_type_id' => $inst->id, 'amount' => 1200, 'installments' => 13])->assertSessionHasErrors('installments');
        $this->actingAs($hr)->post(route('hr.advances.store'), $base + ['advance_type_id' => $inst->id, 'amount' => 1200, 'installments' => 3, 'issued_on' => '2026-11-20'])->assertSessionHasErrors('issued_on');
        // المالك يتجاوز الحدود ويصرف الاستثنائية ويدير الأنواع
        $this->actingAs($this->owner)->post(route('hr.advances.store'), $base + ['advance_type_id' => $inst->id, 'amount' => 1200, 'installments' => 18, 'issued_on' => '2026-11-20', 'start_month' => '2026-11'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get(route('hr.advances'))->assertSee('سلفة استثنائية')->assertSee('dlg-adv-types', false);
        $this->actingAs($this->owner)->post(route('hr.advance-types.store'), ['name' => 'سلفة رمضان', 'mode' => 'installments', 'max_installments' => 3, 'manager_only' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('hr.advance-types.update', $inst), ['name' => 'سلفة بالأقساط', 'mode' => 'installments', 'max_installments' => 6, 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($inst->fresh()->is_active);
        $this->assertSame(['سلفة آخر الشهر'], \App\Models\AdvanceType::availableTo($hr)->pluck('name')->all());
        $this->assertTrue(\App\Models\Role::where('establishment_id', $this->owner->establishment_id)->where('name', 'مدير فرع')->first()->permissions !== null
            && in_array('advance-special', \App\Models\Role::where('establishment_id', $this->owner->establishment_id)->where('name', 'مدير فرع')->first()->permissions, true));
    }

    public function test_cancel_rounding_cap_and_validation(): void
    {
        $this->actingAs($this->owner);
        $svc = app(AdvanceService::class);
        $a = $svc->issue($this->employee, ['amount' => 600, 'installments' => 1, 'start_month' => $this->month(), 'financial_account_id' => $this->bank->id], $this->owner);
        $before = (float) $this->bank->fresh()->balance;
        $this->post(route('hr.advances.cancel', $a))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $a->fresh()->status);
        $this->assertEqualsWithDelta($before + 600, (float) $this->bank->fresh()->balance, 0.001);
        $this->assertEqualsWithDelta(0, $this->ledger1140(), 0.001);

        // آخر قسط ياخذ فرق التقريب، والقسط ما يتجاوز ما يتحمله الراتب
        $b = $svc->issue($this->employee, ['amount' => 1000, 'installments' => 3, 'start_month' => $this->month(), 'financial_account_id' => $this->bank->id], $this->owner);
        $this->assertSame('333.33', $b->installment_amount);
        $b->recoveries()->create(['kind' => 'cash', 'amount' => 666.66, 'recovered_on' => now()->toDateString()]);
        [$total] = $svc->due($this->employee, $this->month(), 10000);
        $this->assertEqualsWithDelta(333.34, $total, 0.001);
        [$capped] = $svc->due($this->employee, $this->month(), 100);
        $this->assertEqualsWithDelta(100, $capped, 0.001);
        // شهر قبل أول قسط: ما فيه استقطاع
        $c = $svc->issue($this->employee, ['amount' => 900, 'installments' => 2, 'start_month' => now()->addMonths(2)->format('Y-m'), 'financial_account_id' => $this->bank->id], $this->owner);
        [, $alloc] = $svc->due($this->employee, $this->month(), 10000);
        $this->assertArrayNotHasKey($c->id, $alloc);

        // الصندوق ما يصرف أكثر من رصيده، وأول قسط ما يكون قبل شهر الصرف
        $cash = FinancialAccount::where('type', 'cash')->where('is_active', true)->first();
        $this->post(route('hr.advances.store'), ['employee_id' => $this->employee->id, 'advance_type_id' => \App\Models\AdvanceType::forEstablishment($this->owner->establishment_id)->firstWhere('name', 'سلفة بالأقساط')->id, 'amount' => (float) $cash->balance + 1000, 'installments' => 1,
            'start_month' => $this->month(), 'financial_account_id' => $cash->id])->assertSessionHasErrors('financial_account_id');
        $this->post(route('hr.advances.store'), ['employee_id' => $this->employee->id, 'advance_type_id' => \App\Models\AdvanceType::forEstablishment($this->owner->establishment_id)->firstWhere('name', 'سلفة بالأقساط')->id, 'amount' => 100, 'installments' => 1,
            'start_month' => now()->subMonths(2)->format('Y-m'), 'financial_account_id' => $this->bank->id])->assertSessionHasErrors('start_month');
        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->get(route('hr.advances'))->assertForbidden();
    }
}
