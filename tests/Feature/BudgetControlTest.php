<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\LedgerAccount;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BudgetControlTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    private Budget $budget;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $estId = $this->owner->establishment_id;
        $this->register = CashRegister::whereIn('branch_id', $this->cashier->branchIds())->whereNotNull('department_id')->firstOrFail();

        // موازنة أقسام معتمدة: صيانة قسم الصندوق 500 في نوفمبر
        Budget::where('establishment_id', $estId)->delete();
        $this->budget = Budget::create(['establishment_id' => $estId, 'year' => 2026, 'scope' => 'department', 'name' => 'اختبار', 'status' => 'approved', 'control' => 'warn']);
        BudgetLine::create(['budget_id' => $this->budget->id, 'ledger_account_id' => LedgerAccount::where(['establishment_id' => $estId, 'system_key' => 'expense_maintenance'])->value('id'),
            'center_id' => $this->register->department_id, 'month' => 11, 'amount' => 500]);
    }

    private function expense(User $user, float $amount, array $extra = [])
    {
        return $this->actingAs($user)->post(route('cash.store'), [
            'cash_register_id' => $this->register->id, 'direction' => 'out', 'method' => 'cash', 'category' => 'expense',
            'expense_type' => 'maintenance', 'amount' => $amount, 'description' => 'صيانة مكيف',
        ] + $extra);
    }

    public function test_within_budget_records_silently_then_warns_on_overrun(): void
    {
        $this->expense($this->cashier, 300)->assertSessionHasNoErrors()->assertSessionMissing('warning');
        $this->assertNull(CashMovement::latest('id')->first()->budget_overrun);

        // الفحص الحي: 300 مصروفة + 250 = 550 فوق 500
        $r = $this->actingAs($this->cashier)->getJson(route('cash.budget-check', ['cash_register_id' => $this->register->id, 'expense_type' => 'maintenance', 'amount' => 250]))
            ->assertOk()->json();
        $this->assertCount(1, $r['items']);
        $this->assertEqualsWithDelta(300, $r['items'][0]['spent'], 0.01);
        $this->assertEqualsWithDelta(50, $r['items'][0]['over'], 0.01);
        $this->assertFalse($r['can_override']);

        // التنبيه ما يمنع، ويسجّل مبلغ التجاوز ومن سجّله
        $this->expense($this->cashier, 250)->assertSessionHasNoErrors()->assertSessionHas('warning');
        $m = CashMovement::latest('id')->first();
        $this->assertEqualsWithDelta(50, (float) $m->budget_overrun, 0.01);
        $this->assertSame($this->cashier->id, $m->budget_override_by);
        $this->actingAs($this->owner)->get(route('cash.index'))->assertOk()->assertSee('تجاوز الموازنة 50.00');

        // نوع ما له موازنة = لا رقابة
        $this->actingAs($this->cashier)->getJson(route('cash.budget-check', ['cash_register_id' => $this->register->id, 'expense_type' => 'marketing', 'amount' => 99999]))
            ->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_block_needs_accounting_permission_and_confirmation(): void
    {
        $this->actingAs($this->owner)->post(route('accounting.budgets.control', $this->budget), ['control' => 'block', 'tolerance_pct' => 10])->assertSessionHasNoErrors();
        $this->assertSame('block', $this->budget->fresh()->control);

        // السماح 10%: 550 مقبولة
        $this->expense($this->cashier, 550)->assertSessionHasNoErrors();
        $count = CashMovement::count();
        $this->expense($this->cashier, 1)->assertSessionHasErrors('budget');
        $this->assertSame($count, CashMovement::count(), 'الكاشير ما يقدر يتجاوز حتى لو أكّد');
        $this->expense($this->cashier, 1, ['budget_confirm' => 1])->assertSessionHasErrors('budget');

        // المالك (صلاحية المحاسبة): بدون تأكيد يرفض، وبالتأكيد يسجّل
        $this->expense($this->owner, 100)->assertSessionHasErrors('budget');
        $this->expense($this->owner, 100, ['budget_confirm' => 1])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(100, (float) CashMovement::latest('id')->first()->budget_overrun, 0.01);

        // المسودة أو «بدون رقابة» ما توقف شيء، والدخل ما يدخل في الرقابة
        $this->budget->update(['control' => 'none']);
        $this->expense($this->cashier, 5000)->assertSessionHasNoErrors()->assertSessionMissing('warning');
        $this->budget->update(['control' => 'block', 'status' => 'draft']);
        $this->expense($this->cashier, 5000)->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->get(route('accounting.budgets.show', $this->budget))->assertOk()->assertSee('رقابة المصروفات')->assertSee('سُجّل رغم التجاوز');
    }
}
