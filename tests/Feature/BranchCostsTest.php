<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchLease;
use App\Models\BranchUtility;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\PrepaidExpense;
use App\Models\User;
use App\Services\BranchCosts;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** ملكية الفرع وعقد إيجاره ودفعاته، وفواتير خدماته، وتقرير ربح الفروع (TAS-2865) */
class BranchCostsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        // فرع آخر غير فرع الصندوق: الإيجار والفواتير تُحمَّل عليه وإن دُفعت من صندوق الإدارة
        $this->branch = Branch::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'فرع الشمال', 'code' => 'BN', 'is_active' => true]);
    }

    private function expense(string $key, ?int $branchId = null): float
    {
        $a = LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('system_key', $key)->firstOrFail();
        $q = JournalLine::where('ledger_account_id', $a->id)->when($branchId, fn ($q) => $q->where('branch_id', $branchId));

        return $a->natural((float) $q->sum('debit'), (float) $q->sum('credit'));
    }

    private function lease(array $extra = []): BranchLease
    {
        $this->actingAs($this->owner)->post(route('branches.leases.store', $this->branch), array_merge([
            'landlord_name' => 'مؤسسة العقار', 'landlord_iban' => 'SA03 8000 0000 6080 1016 7519', 'contract_number' => 'L-77', 'ejar_number' => '10293847',
            'annual_rent' => 120000, 'frequency' => 'quarterly', 'starts_on' => '2026-10-01', 'ends_on' => '2028-09-30',
            'annual_increase' => 5, 'notice_days' => 90, 'security_deposit' => 10000, 'auto_renew' => 1,
            'file' => UploadedFile::fake()->create('lease.pdf', 50, 'application/pdf'),
        ], $extra))->assertSessionHasNoErrors()->assertRedirect();

        return BranchLease::latest('id')->firstOrFail();
    }

    public function test_lease_builds_schedule_with_annual_increase_and_payment_is_amortized_on_the_branch(): void
    {
        Storage::fake('local');
        $lease = $this->lease();
        $this->assertSame('rented', $this->branch->fresh()->ownership);
        $this->assertSame('SA0380000000608010167519', $lease->landlord_iban);
        $pays = $lease->payments()->get();
        $this->assertCount(8, $pays);
        $this->assertEquals([30000, 30000, 30000, 30000, 31500, 31500, 31500, 31500], $pays->pluck('amount')->map(fn ($v) => (float) $v)->all());
        $this->assertSame('2026-12-31', $pays[0]->period_end->toDateString());
        $this->assertSame('2028-07-01', $pays[7]->due_on->toDateString());
        Storage::disk('local')->assertExists($lease->file_path);
        $this->get(route('branch-leases.file', $lease))->assertOk();

        // الدفعة الأولى من صندوق فرع آخر: مصروف مقدم على فرع العقد، أُطفئ منه أكتوبر ونوفمبر
        $this->post(route('branch-lease-payments.pay', $pays[0]->id), ['cash_register_id' => $this->register->id, 'method' => 'transfer',
            'financial_account_id' => FinancialAccount::where('establishment_id', $this->owner->establishment_id)->where('type', 'bank')->value('id'), 'reference' => 'TRX-1'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $p = $pays[0]->fresh();
        $this->assertSame('paid', $p->status);
        $prepaid = PrepaidExpense::findOrFail($p->prepaid_expense_id);
        $this->assertSame($this->branch->id, $prepaid->branch_id);
        $this->assertNull($prepaid->department_id);
        $this->assertSame(['rent', 3, '2026-10'], [$prepaid->expense_type, $prepaid->months, $prepaid->start_month]);
        $this->assertEqualsWithDelta(20000, (float) $prepaid->amortized_amount, 0.01);
        $this->assertEqualsWithDelta(20000, $this->expense('expense_rent', $this->branch->id), 0.01);
        $this->assertEqualsWithDelta(10000, $this->expense('prepaid_expenses'), 0.01);
        JournalEntry::with('lines')->get()->each(fn ($e) => $this->assertEqualsWithDelta((float) $e->lines->sum('debit'), (float) $e->lines->sum('credit'), 0.001, $e->number));

        // لا تُدفع مرتين، وتعديل العقد لا يمس المدفوعة، والحذف ممنوع بعد الدفع
        $this->post(route('branch-lease-payments.pay', $pays[0]->id), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasErrors('payment');
        $this->put(route('branch-leases.update', $lease), ['annual_rent' => 144000] + $lease->formValues())->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(30000, (float) $p->fresh()->amount, 0.01);
        $this->assertEqualsWithDelta(36000, (float) $lease->payments()->where('seq', 2)->value('amount'), 0.01);
        $this->delete(route('branch-leases.destroy', $lease))->assertSessionHasErrors('lease');

        // إنهاء العقد: تُحذف الدفعات غير المدفوعة التي تبدأ بعد اليوم
        $this->put(route('branch-leases.update', $lease), ['status' => 'ended'] + $lease->fresh()->formValues())->assertSessionHasNoErrors();
        $this->assertSame(1, $lease->payments()->count());
    }

    public function test_lease_rejects_a_bad_iban_checksum_and_an_overlapping_active_lease(): void
    {
        // الشكل صحيح ورقم التحقق خاطئ (…518 بدل …519)
        $this->actingAs($this->owner)->post(route('branches.leases.store', $this->branch), [
            'landlord_name' => 'x', 'annual_rent' => 12000, 'frequency' => 'monthly', 'starts_on' => '2026-10-01', 'ends_on' => '2027-09-30', 'notice_days' => 30,
            'landlord_iban' => 'SA03 8000 0000 6080 1016 7518',
        ])->assertSessionHasErrors(['landlord_iban']);
        $this->assertSame(0, BranchLease::count());

        // عقد ساري ثانٍ يتداخل مع الأول يُرفض، وبعد نهاية الأول يُقبل، وإنهاء الأول يسمح بالمتداخل
        $first = $this->lease(['file' => null]);
        $this->post(route('branches.leases.store', $this->branch), ['landlord_name' => 'y', 'annual_rent' => 12000, 'frequency' => 'monthly',
            'starts_on' => '2027-01-01', 'ends_on' => '2029-12-31', 'notice_days' => 30])->assertSessionHasErrors(['starts_on']);
        $this->assertSame(1, BranchLease::count());
        $this->lease(['file' => null, 'starts_on' => '2028-10-01', 'ends_on' => '2030-09-30']);
        $first->update(['status' => 'ended']);
        $this->lease(['file' => null, 'starts_on' => '2027-01-01', 'ends_on' => '2028-06-30']);
        $this->assertSame(3, BranchLease::count());
    }

    public function test_monthly_lease_alerts_and_validation(): void
    {
        $this->actingAs($this->owner)->post(route('branches.leases.store', $this->branch), [
            'landlord_name' => 'x', 'annual_rent' => 0, 'frequency' => 'weekly', 'starts_on' => '2026-10-01', 'ends_on' => '2026-09-01', 'notice_days' => 30, 'landlord_iban' => '123',
        ])->assertSessionHasErrors(['annual_rent', 'frequency', 'ends_on', 'landlord_iban']);

        // شهري ينتهي بعد شهرين: الدفعات المتأخرة والقريبة ونهاية العقد في التنبيهات
        $lease = $this->lease(['frequency' => 'monthly', 'annual_rent' => 36000, 'starts_on' => '2026-10-01', 'ends_on' => '2027-01-31', 'annual_increase' => 0, 'file' => null, 'notice_days' => 45]);
        $this->assertCount(4, $lease->payments);
        $this->assertEqualsWithDelta(3000, (float) $lease->payments[0]->amount, 0.01);
        $a = app(BranchCosts::class)->alerts($this->owner->establishment_id);
        $this->assertSame([2, 1, 1], [$a['late'], $a['soon'], $a['ending']]);
        Alerts::forget($this->owner);
        $keys = array_column(Alerts::for($this->owner), 'key');
        $this->assertContains('lease_late', $keys);
        $this->assertContains('lease_ending', $keys);

        // الدفعة الشهرية تُطفأ كاملة في شهرها
        $this->post(route('branch-lease-payments.pay', $lease->payments[0]->id), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(3000, $this->expense('expense_rent', $this->branch->id), 0.01);
    }

    public function test_utility_bill_is_an_expense_on_its_branch_once_per_month(): void
    {
        $this->actingAs($this->owner)->post(route('branches.utilities.store', $this->branch), [
            'type' => 'electricity', 'provider' => 'الشركة السعودية للكهرباء', 'account_number' => '30012345678', 'meter_number' => 'M-9', 'subscriber_name' => 'شركة سبيل', 'avg_bill' => 850, 'due_day' => 5, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $u = BranchUtility::latest('id')->firstOrFail();
        $this->assertSame(1, app(BranchCosts::class)->alerts($this->owner->establishment_id)['bills']);

        $this->post(route('branch-utilities.bills.store', $u), ['period' => '2026-10', 'amount' => 912.4, 'bill_number' => 'B1', 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $m = CashMovement::where('source_type', 'branch_utility_bill')->firstOrFail();
        $this->assertSame(['out', 'expense', 'utilities', $this->branch->id], [$m->direction, $m->category, $m->expense_type, $m->branch_id]);
        $this->assertEqualsWithDelta(912.4, $this->expense('expense_utilities', $this->branch->id), 0.01);
        $this->assertSame(0, app(BranchCosts::class)->alerts($this->owner->establishment_id)['bills']);

        $this->post(route('branch-utilities.bills.store', $u), ['period' => '2026-10', 'amount' => 10, 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasErrors('period');
        $this->post(route('branch-utilities.bills.store', $u), ['period' => '2027-01', 'amount' => 10, 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasErrors('period');
        $this->delete(route('branch-utilities.destroy', $u))->assertSessionHasErrors('utility');
        $this->put(route('branch-utilities.update', $u), ['is_active' => 0] + $u->formValues())->assertSessionHasNoErrors();
        $this->assertFalse($u->fresh()->is_active);
    }

    public function test_branch_profit_report_splits_costs_and_allocation_keeps_the_total(): void
    {
        $lease = $this->lease(['file' => null]);
        $this->post(route('branch-lease-payments.pay', $lease->payments[0]->id), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $names = Branch::where('establishment_id', $this->owner->establishment_id)->pluck('name', 'id')->all();
        $svc = app(BranchCosts::class);
        $r = $svc->profit($this->owner->establishment_id, '2026-11-01', '2026-11-30', $names);
        $b = $r['branches'][(string) $this->branch->id];
        $this->assertEqualsWithDelta(10000, $b['rent'], 0.01);
        $this->assertEqualsWithDelta(-10000, $b['net'], 0.01);
        $this->assertNull($b['break_even']); // بلا مبيعات
        foreach ($r['branches'] as $row) {
            $this->assertEqualsWithDelta($row['gross'] - $row['fixed'] - $row['other_opex'] - $row['bank'] + $row['other_income'], $row['net'], 0.01);
        }
        $alloc = $svc->profit($this->owner->establishment_id, '2026-11-01', '2026-11-30', $names, true);
        $this->assertEqualsWithDelta($r['total']['net'], $alloc['total']['net'], 0.05);

        $this->get(route('accounting.branch-profit', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()->assertSee('فرع الشمال')->assertSee('مبيعات التعادل للفترة');
        $this->get(route('accounting.branch-profit', ['allocate' => 1, 'export' => 'csv']))->assertOk();
        $this->get(route('branches.show', $this->branch), ['X-Peek' => '1'])->assertOk()
            ->assertSee('الملكية والإيجار')->assertSee('مؤسسة العقار')->assertSee('الربح والخسارة')->assertSee('L-77');
        $this->get(route('branches.index'))->assertOk()->assertSee('dlg-lease-pay', false);
    }

    public function test_branch_dialog_sets_ownership_and_settings_menu_has_sections(): void
    {
        // نافذة «تعديل فرع» فيها تبويب الملكية والخدمات (طلب حسن #117)
        $this->actingAs($this->owner)->get(route('branches.index'))->assertOk()->assertSee(__('الملكية والخدمات'))->assertSee('name="ownership"', false);
        $base = $this->branch->formValues();
        $this->put(route('manage.update', ['branch', $this->branch->id]), ['ownership' => 'owned', 'owned_since' => '2020-05-01', 'property_value' => 850000, 'deed_number' => '412345678901'] + $base)->assertSessionHasNoErrors();
        $b = $this->branch->fresh();
        $this->assertSame(['owned', '2020-05-01', 850000.0, '412345678901'], [$b->ownership, $b->owned_since->toDateString(), (float) $b->property_value, $b->deed_number]);
        $this->assertSame('owned', $b->formValues()['ownership']);
        // الإيجار يمسح بيانات التملك، والنموذج بلا الحقل لا يغيّر الملكية
        $this->put(route('manage.update', ['branch', $this->branch->id]), ['ownership' => 'rented', 'deed_number' => 'x'] + $base)->assertSessionHasNoErrors();
        $this->assertSame(['rented', null], [$this->branch->fresh()->ownership, $this->branch->fresh()->deed_number]);
        $this->put(route('manage.update', ['branch', $this->branch->id]), collect($base)->except(['ownership', 'owned_since', 'property_value', 'deed_number'])->all())->assertSessionHasNoErrors();
        $this->assertSame('rented', $this->branch->fresh()->ownership);
        // أقسام القائمة الجانبية للإعدادات (طلب حسن #115)
        $this->get(route('structure'))->assertOk()->assertSeeInOrder(['المنشأة', 'بيانات المنشأة', 'الفروع', 'البيع والمدفوعات', 'طرق الدفع', 'الطباعة والتواصل', 'التخصيص']);
        // بلا رقم ضريبي لا تظهر الضرائب ولا الفوترة الإلكترونية (طلب حسن #120)
        $this->get(route('structure'))->assertSee(route('zatca.index'), false)->assertSee(route('taxes.index'), false);
        $this->owner->establishment->update(['vat_number' => null]);
        $this->get(route('settings.home'))->assertOk()->assertDontSee(route('zatca.index'), false);
        $this->get(route('branches.index'))->assertOk()->assertDontSee(route('zatca.index'), false)->assertDontSee(route('taxes.index'), false);
    }

    public function test_permissions_and_tenant_isolation(): void
    {
        $lease = $this->lease(['file' => null]);
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->post(route('branch-lease-payments.pay', $lease->payments[0]->id), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertForbidden();
        $this->actingAs($cashier)->post(route('branches.leases.store', $this->branch), [])->assertForbidden();
        $this->actingAs($cashier)->get(route('accounting.branch-profit'))->assertForbidden();

        $other = Establishment::create(['name' => 'منشأة أخرى']);
        $foreign = Branch::create(['establishment_id' => $other->id, 'name' => 'غريب', 'code' => 'X1', 'is_active' => true]);
        $this->actingAs($this->owner)->put(route('branches.ownership', $foreign), ['ownership' => 'owned'])->assertNotFound();
        $this->put(route('branches.ownership', $this->branch), ['ownership' => 'owned', 'owned_since' => '2020-01-01', 'property_value' => 2500000, 'deed_number' => '410123'])->assertSessionHasNoErrors();
        $this->assertSame(['owned', 2500000.0], [$this->branch->fresh()->ownership, (float) $this->branch->fresh()->property_value]);
    }
}
