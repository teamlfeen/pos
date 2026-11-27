<?php

namespace Tests\Feature;

use App\Accounting\Budgets;
use App\Accounting\Statements;
use App\Models\Budget;
use App\Models\Department;
use App\Models\LedgerAccount;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BudgetTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_create_from_average_edit_and_compare_with_books(): void
    {
        $this->actingAs($this->owner);
        Budget::where('establishment_id', $this->owner->establishment_id)->delete();
        // بيانات الديمو في نوفمبر: ننشئ الموازنة بداية ديسمبر فيكون المتوسط سبتمبر-نوفمبر
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00', config('app.display_timezone')));
        $this->post(route('accounting.budgets.store'), ['year' => 2026, 'scope' => 'department', 'method' => 'average', 'growth' => 10])
            ->assertSessionHasNoErrors()->assertRedirect();
        $budget = Budget::where(['year' => 2026, 'scope' => 'department'])->firstOrFail();
        $svc = app(Budgets::class);

        // التعبئة = متوسط سبتمبر-نوفمبر × 1.1 لكل شهر
        $sales = LedgerAccount::where('system_key', 'sales')->firstOrFail();
        $actual = $svc->actuals($this->owner->establishment_id, 'department', '2026-09-01', '2026-11-30');
        $dept = (string) collect($actual[$sales->id] ?? [])->keys()->first(fn ($k) => $k !== 'none');
        $this->assertNotEmpty($dept, 'فيه مبيعات بقسم في الأشهر الثلاثة');
        $expected = round(array_sum($actual[$sales->id][$dept]) / 3 * 1.1);
        $this->assertEqualsWithDelta($expected, (float) $budget->lines()->where(['ledger_account_id' => $sales->id, 'center_id' => (int) $dept, 'month' => 3])->value('amount'), 0.01);
        $this->assertSame(12, $budget->lines()->where(['ledger_account_id' => $sales->id, 'center_id' => (int) $dept])->count());

        // نسخة ثانية لنفس السنة والنطاق ممنوعة
        $this->post(route('accounting.budgets.store'), ['year' => 2026, 'scope' => 'department', 'method' => 'blank'])->assertSessionHasErrors('year');

        // تعديل مركز: مبيعات نوفمبر 1000 فقط (والباقي يتمسح)
        $this->put(route('accounting.budgets.save', $budget), ['center' => $dept, 'cells' => [$sales->id => [11 => '1,000']]])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(1000, (float) $budget->lines()->where('center_id', (int) $dept)->sum('amount'), 0.01);

        $r = $svc->compare($budget, $dept, 11, 11);
        $row = collect($r['rows'])->first(fn ($x) => ($x['account'] ?? null)?->id === $sales->id);
        $novSales = $svc->actuals($this->owner->establishment_id, 'department', '2026-11-01', '2026-11-30')[$sales->id][$dept]['2026-11'] ?? 0;
        $this->assertEqualsWithDelta($novSales, $row['actual'], 0.01);
        $this->assertEqualsWithDelta($novSales - 1000, $row['variance'], 0.01);
        $this->assertSame($novSales > 1000, $row['favorable'], 'الإيراد الأعلى من الموازنة في صالحك');

        // صافي الربح الفعلي لكل المراكز = تقرير مراكز التكلفة من الدفاتر
        $all = $svc->compare($budget, null, 11, 11);
        $names = Department::query()->join('branches', 'branches.id', '=', 'departments.branch_id')->where('branches.establishment_id', $this->owner->establishment_id)
            ->pluck('departments.name', 'departments.id')->all();
        $books = (new Statements($this->owner->establishment_id))->profitBy('department_id', '2026-11-01', '2026-11-30', $names);
        $this->assertEqualsWithDelta($books['netTotal'], $all['net']['actual'], 0.01);
        $this->assertEqualsWithDelta($all['net']['actual'], collect($all['summary'])->sum('actual'), 0.01);

        // المصروف الأقل من الموازنة في صالحك
        $rent = LedgerAccount::where('system_key', 'expense_rent')->firstOrFail();
        $this->put(route('accounting.budgets.save', $budget), ['center' => 'none', 'cells' => [$rent->id => [11 => 999999]]])->assertSessionHasNoErrors();
        $rentRow = collect($svc->compare($budget, 'none', 11, 11)['rows'])->first(fn ($x) => ($x['account'] ?? null)?->id === $rent->id);
        $this->assertTrue($rentRow['favorable']);
        $this->assertLessThan(0, $rentRow['variance']);

        foreach ([route('accounting.budgets'), route('accounting.budgets.show', $budget), route('accounting.budgets.show', [$budget, 'center' => $dept, 'period' => 'month', 'month' => 11]),
            route('accounting.budgets.show', [$budget, 'period' => 'quarter']), route('accounting.budgets.edit', [$budget, 'center' => $dept])] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(route('accounting.budgets.show', [$budget, 'export' => 'csv']))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // الاعتماد يقفل التعديل والحذف
        $this->post(route('accounting.budgets.status', $budget), ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->assertTrue($budget->fresh()->isApproved());
        $this->put(route('accounting.budgets.save', $budget), ['center' => $dept, 'cells' => []])->assertSessionHasErrors('budget');
        $this->delete(route('accounting.budgets.destroy', $budget))->assertStatus(422);
        $this->post(route('accounting.budgets.status', $budget), ['status' => 'draft']);
        $this->delete(route('accounting.budgets.destroy', $budget))->assertRedirect(route('accounting.budgets'));
        $this->assertSame(0, Budget::count());
    }

    public function test_branch_scope_last_year_and_access(): void
    {
        $this->actingAs($this->owner);
        $this->post(route('accounting.budgets.store'), ['year' => 2027, 'scope' => 'branch', 'method' => 'last_year', 'growth' => 0])->assertSessionHasNoErrors();
        $budget = Budget::where(['year' => 2027, 'scope' => 'branch'])->firstOrFail();
        $svc = app(Budgets::class);
        $actual = $svc->actuals($this->owner->establishment_id, 'branch', '2026-01-01', '2026-12-31');
        $sales = LedgerAccount::where('system_key', 'sales')->firstOrFail();
        foreach ($actual[$sales->id] ?? [] as $center => $months) {
            foreach ($months as $ym => $v) {
                $this->assertEqualsWithDelta(round($v), (float) $budget->lines()->where(['ledger_account_id' => $sales->id, 'center_id' => $center === 'none' ? null : (int) $center, 'month' => (int) substr($ym, 5, 2)])->value('amount'), 0.01);
            }
        }
        $this->get(route('accounting.budgets.show', $budget))->assertOk();
        $this->put(route('accounting.budgets.save', $budget), ['center' => '99999', 'cells' => []])->assertSessionHasErrors('center');

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->get(route('accounting.budgets'))->assertForbidden();
        $this->actingAs($cashier)->get(route('accounting.budgets.show', $budget))->assertForbidden();
    }
}
