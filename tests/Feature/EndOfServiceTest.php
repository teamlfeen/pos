<?php

namespace Tests\Feature;

use App\Accounting\Ledger;
use App\Accounting\Statements;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EosRun;
use App\Models\EosSettlement;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Services\EndOfServiceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class EndOfServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Employee $emp;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $main = Branch::where('code', 'MAIN')->first();
        $this->emp = Employee::create([
            'establishment_id' => $this->owner->establishment_id, 'branch_id' => $main->id, 'department_id' => $main->departments()->value('id'),
            'code' => 'EMP-T1', 'name' => 'سالم الاختبار', 'hire_date' => '2021-11-01', 'basic_salary' => 4000, 'housing_allowance' => 1000,
            'annual_leave_days' => 21,
        ]);
    }

    private function bal(string $key, ?int $branchId = null): float
    {
        $a = LedgerAccount::where('system_key', $key)->firstOrFail();
        $q = JournalLine::where('ledger_account_id', $a->id)->when($branchId, fn ($q) => $q->where('branch_id', $branchId));

        return $a->natural((float) (clone $q)->sum('debit'), (float) (clone $q)->sum('credit'));
    }

    private function assertBalanced(): void
    {
        $this->assertEqualsWithDelta((float) JournalLine::sum('debit'), (float) JournalLine::sum('credit'), 0.001);
        $this->assertTrue((new Statements($this->owner->establishment_id))->balanceSheet('2026-11-25')['balanced'], 'الميزانية متوازنة');
    }

    public function test_monthly_accrual_with_opening_and_true_up(): void
    {
        $this->actingAs($this->owner);
        $svc = app(EndOfServiceService::class);
        $this->post(route('hr.eos.accrue'), ['month' => '2026-10'])->assertSessionHasNoErrors()->assertRedirect();

        $run = EosRun::where('month', '2026-10')->firstOrFail();
        $line = $run->lines()->where('employee_id', $this->emp->id)->firstOrFail();
        $tz = config('app.display_timezone');
        $opening = $this->emp->endOfService(false, Carbon::parse('2026-09-30', $tz))['full'];
        $oct = $this->emp->endOfService(false, Carbon::parse('2026-10-31', $tz))['full'];
        $this->assertEqualsWithDelta($opening, (float) $line->opening, 0.01, 'الخدمة السابقة افتتاحي');
        $this->assertEqualsWithDelta($oct - $opening, (float) $line->amount, 0.01, 'مصروف الشهر = أكتوبر فقط');
        // نصف أجر سنويًا → 31 يوم × 2500/365 (وآخر يومين تخطّى 5 سنوات فصار بالأجر الكامل)
        $this->assertEqualsWithDelta(31 * 2500 / 365, (float) $line->amount, 10);
        $this->assertEqualsWithDelta((float) $run->total, $this->bal('eos_expense'), 0.01);
        $this->assertEqualsWithDelta((float) $run->total + (float) $run->opening, $this->bal('eos_provision'), 0.01);

        // ترحيل نفس الشهر مرة ثانية ممنوع، والشهر الجاي (الحالي) يمشي
        $this->post(route('hr.eos.accrue'), ['month' => '2026-10'])->assertSessionHasErrors('month');
        $this->post(route('hr.eos.accrue'), ['month' => '2026-12'])->assertSessionHasErrors('month');
        $this->post(route('hr.eos.accrue'), ['month' => '2026-11'])->assertSessionHasNoErrors();
        $nov = EosRun::where('month', '2026-11')->firstOrFail();
        $this->assertEqualsWithDelta(0, (float) $nov->opening, 0.001, 'ما فيه افتتاحي بعد أول ترحيل');

        // زيادة الراتب: نحذف آخر ترحيل ونعيده فيتسوّى المخصص على الأجر الجديد كاملًا
        $before = (float) $nov->lines()->where('employee_id', $this->emp->id)->value('amount');
        $this->delete(route('hr.eos.runs.destroy', EosRun::where('month', '2026-10')->first()))->assertSessionHasErrors('run');
        $this->delete(route('hr.eos.runs.destroy', $nov))->assertSessionHasNoErrors();
        $this->emp->update(['basic_salary' => 5000]);
        $this->post(route('hr.eos.accrue'), ['month' => '2026-11'])->assertSessionHasNoErrors();
        $after = (float) EosRun::where('month', '2026-11')->first()->lines()->where('employee_id', $this->emp->id)->value('amount');
        $this->assertGreaterThan($before + 500, $after, 'فرق الزيادة على كل سنوات الخدمة');
        $this->assertEqualsWithDelta($this->emp->fresh()->endOfService(false, Carbon::parse('2026-11-30', $tz))['full'], $svc->balance($this->emp), 0.01);
        $this->assertBalanced();

        $this->get(route('hr.eos'))->assertOk()->assertSee('سالم الاختبار')->assertSee('2202');
    }

    public function test_settlement_with_resignation_leave_and_advance_then_cancel(): void
    {
        $this->actingAs($this->owner);
        $svc = app(EndOfServiceService::class);
        $bank = FinancialAccount::where('type', 'bank')->where('is_active', true)->first();
        $this->post(route('hr.eos.accrue'), ['month' => '2026-11'])->assertSessionHasNoErrors();
        $provision = $svc->balance($this->emp);
        $this->assertGreaterThan(0, $provision);

        $this->post(route('hr.advances.store'), [
            'employee_id' => $this->emp->id, 'advance_type_id' => \App\Models\AdvanceType::forEstablishment($this->owner->establishment_id)->firstWhere('name', 'سلفة بالأقساط')->id, 'amount' => 1200, 'installments' => 6, 'start_month' => '2026-12', 'financial_account_id' => $bank->id,
        ])->assertSessionHasNoErrors();
        $advance = EmployeeAdvance::where('employee_id', $this->emp->id)->firstOrFail();

        $q = $this->getJson(route('hr.eos.quote', [$this->emp->public_id, 'end_date' => '2026-11-20', 'reason' => 'resignation', 'leave_days' => 12]))->assertOk()->json();
        $this->assertEqualsWithDelta(2 / 3, $q['ratio'], 0.0001, 'استقالة بعد 5 سنوات = الثلثين');
        $this->assertEqualsWithDelta($q['full_award'] * 2 / 3, $q['award'], 0.01);
        $this->assertEqualsWithDelta(12 * 5000 / 30, $q['leave_amount'], 0.01);
        $this->assertEqualsWithDelta(1200, $q['advance_deduction'], 0.01);

        $bankBefore = (float) $bank->fresh()->balance;
        $this->post(route('hr.eos.settle', $this->emp->public_id), [
            'end_date' => '2026-11-20', 'reason' => 'resignation', 'leave_days' => 12, 'financial_account_id' => $bank->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $s = EosSettlement::firstOrFail();
        $this->assertEqualsWithDelta($q['net'], (float) $s->net, 0.01);
        $this->assertEqualsWithDelta($q['award'] + $q['leave_amount'] - 1200, (float) $s->net, 0.01);
        $this->assertEqualsWithDelta($bankBefore - (float) $s->net, (float) $bank->fresh()->balance, 0.01);
        $this->assertSame('terminated', $this->emp->fresh()->status);
        $this->assertSame('settled', $advance->fresh()->status, 'السلفة اتسددت من المخالصة');
        $this->assertEqualsWithDelta(0, $svc->balance($this->emp), 0.001, 'مخصص الموظف اتقفل');
        $this->assertEqualsWithDelta((float) $s->award - $provision, (float) JournalLine::whereHas('entry', fn ($e) => $e->where('source_kind', 'eos_settlement'))
            ->where('ledger_account_id', LedgerAccount::where('system_key', 'eos_expense')->value('id'))->selectRaw('SUM(debit - credit) AS s')->value('s'), 0.01, 'فرق المكافأة على المصروف');
        $this->assertBalanced();
        $this->get(route('hr.eos.voucher', $s))->assertOk()->assertSee('مخالصة نهائية')->assertSee('الثلثان');

        // مخالصة ثانية لنفس الموظف ممنوعة، والترحيل التالي ما يشمله
        $this->post(route('hr.eos.settle', $this->emp->public_id), ['end_date' => '2026-11-20', 'reason' => 'resignation', 'financial_account_id' => $bank->id])->assertSessionHasErrors('employee');

        // إعادة بناء القيود تعطي نفس الأرصدة
        $provisionAll = $this->bal('eos_provision');
        app(Ledger::class)->rebuild($this->owner->establishment_id);
        $this->assertEqualsWithDelta($provisionAll, $this->bal('eos_provision'), 0.01);

        $this->post(route('hr.eos.cancel', $s))->assertRedirect(route('hr.eos'));
        $this->assertSame('cancelled', $s->fresh()->status);
        $this->assertSame('active', $this->emp->fresh()->status);
        $this->assertNull($this->emp->fresh()->end_date);
        $this->assertSame('active', $advance->fresh()->status);
        $this->assertEqualsWithDelta($bankBefore, (float) $bank->fresh()->balance, 0.01);
        $this->assertFalse(JournalEntry::where('source_kind', 'eos_settlement')->exists());
        $this->assertEqualsWithDelta($provision, $svc->balance($this->emp), 0.01);
        $this->assertBalanced();
    }

    /** BUG-4279: مخالصة صرفها طلب متزامن بعد الفحص الأول تُرى على صف الموظف المقفول، فلا تُصرف المكافأة مرتين */
    public function test_settlement_paid_meanwhile_by_a_concurrent_request_is_not_paid_again(): void
    {
        $svc = app(EndOfServiceService::class);
        $d = ['end_date' => '2026-11-20', 'reason' => 'resignation', 'financial_account_id' => FinancialAccount::where('type', 'bank')->value('id')];
        $once = false;
        Employee::retrieved(function (Employee $e) use (&$once, $svc, $d) {
            if (! $once && $e->id === $this->emp->id) {
                $once = true; // الطلب الأول ينتهي من الصرف بين فحص هذا الطلب وكتابته
                $svc->settle(Employee::find($e->id), $d, $this->owner);
            }
        });

        try {
            $svc->settle($this->emp, $d, $this->owner);
            $this->fail('paid the end-of-service award twice');
        } catch (\Illuminate\Validation\ValidationException $e) {
            // (المخالصة «المتزامنة» هنا داخل معاملة هذا الطلب فتُلغى معه؛ قبل الإصلاح كانت تُصرف المخالصتان)
            $this->assertSame('للموظف مخالصة مصروفة؛ ألغها أولًا إذا أردت إعادتها.', collect($e->errors())->flatten()->first());
        }
    }

    public function test_award_rules_by_reason_and_access(): void
    {
        $svc = app(EndOfServiceService::class);
        $this->assertEqualsWithDelta(0, $svc->quote($this->emp, '2026-11-20', 'article80')['award'], 0.001, 'م80 بدون مكافأة');
        $full = $svc->quote($this->emp, '2026-11-20', 'contract_end');
        $this->assertSame(1, (int) $full['ratio']);
        // 5 سنوات و20 يوم: نصف شهر × 5 + شهر × الكسر
        $years = $full['service_days'] / 365;
        $this->assertEqualsWithDelta(2500 * 5 + 5000 * ($years - 5), $full['full_award'], 0.01);

        $this->emp->update(['hire_date' => '2025-06-01']);
        $this->assertEqualsWithDelta(0, $svc->quote($this->emp->fresh(), '2026-11-20', 'resignation')['award'], 0.001, 'استقالة قبل سنتين');
        $this->assertGreaterThan(0, $svc->quote($this->emp->fresh(), '2026-11-20', 'employer_termination')['award']);
        $this->emp->update(['hire_date' => '2023-01-01']);
        $q = $svc->quote($this->emp->fresh(), '2026-11-20', 'resignation');
        $this->assertEqualsWithDelta($q['full_award'] / 3, $q['award'], 0.01, 'استقالة 2-5 سنوات = الثلث');

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->get(route('hr.eos'))->assertForbidden();
        $this->actingAs($cashier)->post(route('hr.eos.accrue'), ['month' => '2026-11'])->assertForbidden();
    }
}
