<?php

namespace Tests\Feature;

use App\Accounting\Statements;
use App\Models\Department;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CostCenterTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_profit_by_department_and_branch_sums_to_income_statement(): void
    {
        $estId = $this->owner->establishment_id;
        $st = new Statements($estId);
        $from = '2000-01-01';
        $to = '2100-01-01';
        $is = $st->incomeStatement($from, $to);
        $depts = Department::pluck('name', 'id')->all();
        $byDept = $st->profitBy('department_id', $from, $to, $depts);
        $this->assertEqualsWithDelta($is['netProfit'], $byDept['netTotal'], 0.01, 'مجموع الأقسام = قائمة الدخل');
        $this->assertEqualsWithDelta($is['sales']['total'], array_sum($byDept['netSales']), 0.01);
        // مبيعات القسم = سطور المبيعات بقسمه
        $sales = LedgerAccount::where('system_key', 'sales')->first();
        $d = array_key_first($depts);
        $expected = (float) JournalLine::where('ledger_account_id', $sales->id)->where('department_id', $d)->selectRaw('SUM(credit - debit) s')->value('s');
        $this->assertEqualsWithDelta($expected, collect($byDept['rows'])->firstWhere('label', 'المبيعات')['values'][(string) $d], 0.01);

        $byBranch = $st->profitBy('branch_id', $from, $to, \App\Models\Branch::pluck('name', 'id')->all());
        $this->assertEqualsWithDelta($is['netProfit'], $byBranch['netTotal'], 0.01);
    }

    public function test_manual_entry_line_with_department_lands_on_its_cost_center_and_pages_render(): void
    {
        $dept = Department::first();
        $rent = LedgerAccount::where('system_key', 'expense_rent')->first();
        $cash = LedgerAccount::whereNotNull('financial_account_id')->first();
        $this->actingAs($this->owner)->post(route('accounting.entries.store'), ['entry_date' => now(config('app.display_timezone'))->toDateString(), 'description' => 'توزيع إيجار', 'lines' => [
            ['ledger_account_id' => $rent->id, 'debit' => 700, 'department_id' => $dept->id], ['ledger_account_id' => $cash->id, 'credit' => 700],
        ]])->assertSessionHasNoErrors();
        $line = JournalLine::where('ledger_account_id', $rent->id)->latest('id')->first();
        $this->assertSame($dept->id, $line->department_id);
        $this->assertSame($dept->branch_id, $line->branch_id, 'الفرع من القسم');

        $this->post(route('accounting.entries.store'), ['entry_date' => now(config('app.display_timezone'))->toDateString(), 'description' => 'x', 'lines' => [
            ['ledger_account_id' => $rent->id, 'debit' => 5, 'department_id' => 99999], ['ledger_account_id' => $cash->id, 'credit' => 5],
        ]])->assertSessionHasErrors('lines');

        $this->get(route('accounting.cost-centers'))->assertOk()->assertSee('مراكز التكلفة')->assertSee($dept->name)->assertSee('صافي الربح');
        $this->get(route('accounting.cost-centers', ['by' => 'branch', 'branch' => $dept->branch_id]))->assertOk();
        $this->get(route('accounting.cost-centers', ['export' => 'csv']))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->get(route('accounting.journal', ['new' => 1]))->assertOk()->assertSee('مركز التكلفة');
        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->get(route('accounting.cost-centers'))->assertForbidden();
    }
}
