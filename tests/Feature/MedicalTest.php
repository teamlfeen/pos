<?php

namespace Tests\Feature;

use App\Accounting\Ledger;
use App\Models\AppointmentProvider;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\CashMovement;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\InsuranceApproval;
use App\Models\InsuranceClaim;
use App\Models\InsuranceClaimLine;
use App\Models\InsuranceCompany;
use App\Models\Invoice;
use App\Models\JournalLine;
use App\Models\LabOrder;
use App\Models\LabTest;
use App\Models\LedgerAccount;
use App\Models\MedicalClinic;
use App\Models\MedicalVisit;
use App\Models\Party;
use App\Models\PatientFile;
use App\Models\PatientPolicy;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Platform\StoreProvisioner;
use App\Services\InsuranceClaims;
use App\Services\Lab;
use App\Services\Medical;
use App\Services\PartyStatement;
use App\Services\ReturnService;
use App\Support\Permissions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** المجمعات الطبية والتأمين (TAS-2979): التجهيز من التسجيل، وزيارة مريض مؤمَّن من الموعد إلى الفاتورة والمطالبة وتسويتها في الدفاتر */
class MedicalTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private int $branch;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->branch = (int) $this->register->branch_id;
        $this->actingAs($this->owner);
    }

    private function service(string $name, float $price, ?int $category = null): Product
    {
        return Product::create(['establishment_id' => $this->est->id, 'sku' => 'SV-'.md5($name), 'type' => 'service', 'name' => $name, 'price' => $price, 'cost' => 0,
            'category_id' => $category, 'is_active' => true, 'is_sellable' => true, 'is_purchasable' => false, 'tax_rate_id' => null]);
    }

    /** شركة بفئة: تحمل 20% بحد 50، والموافقة فوق 300، وتصنيف مستثنى */
    private function insurer(?int $excludedCategory = null): array
    {
        $this->post(route('medical.setup.companies.store'), ['name' => 'شركة الاختبار للتأمين', 'payer_code' => 'P-100', 'claim_days' => 30])->assertRedirect()->assertSessionHasNoErrors();
        $company = InsuranceCompany::where('establishment_id', $this->est->id)->latest('id')->firstOrFail();
        $this->post(route('medical.setup.plans.store', $company), ['name' => 'B', 'network' => 'B', 'copay_percent' => 20, 'copay_max' => 50, 'approval_over' => 300,
            'excluded_categories' => $excludedCategory ? [$excludedCategory] : []])->assertRedirect()->assertSessionHasNoErrors();

        return [$company, $company->plans()->firstOrFail()];
    }

    private function doctor(): AppointmentProvider
    {
        $this->post(route('medical.setup.clinics.store'), ['name' => 'عيادة الباطنة', 'specialty' => 'internal'])->assertRedirect()->assertSessionHasNoErrors();
        $clinic = MedicalClinic::where('establishment_id', $this->est->id)->latest('id')->firstOrFail();
        $this->post(route('medical.setup.doctors.store'), ['name' => 'د. سلمان القحطاني', 'branch_id' => $this->branch, 'medical_clinic_id' => $clinic->id,
            'specialty' => 'internal', 'license_no' => '12-R-345', 'consult_fee' => 200, 'followup_fee' => 100, 'followup_days' => 14])->assertRedirect()->assertSessionHasNoErrors();

        return AppointmentProvider::where('establishment_id', $this->est->id)->where('license_no', '12-R-345')->firstOrFail();
    }

    private function patient(?int $planId = null, ?string $expires = null): Party
    {
        $this->post(route('medical.patients.store'), ['name' => 'ريم العتيبي', 'phone' => '0559876543', 'gender' => 'female', 'birth_date' => '1990-05-01',
            'id_type' => 'national', 'national_id' => '1012345678', 'blood_type' => 'O+', 'allergies' => 'البنسلين', 'chronic' => 'ربو'])->assertRedirect()->assertSessionHasNoErrors();
        $party = Party::where('establishment_id', $this->est->id)->where('national_id', '1012345678')->latest('id')->firstOrFail();
        if ($planId) {
            $this->post(route('medical.patients.policies.store', $party->id), ['insurance_plan_id' => $planId, 'member_no' => 'M-777',
                'expires_on' => $expires ?? now()->addYear()->toDateString()])->assertRedirect()->assertSessionHasNoErrors();
        }

        return $party;
    }

    private function receivable(int $partyId): float
    {
        $acc = LedgerAccount::where('establishment_id', $this->est->id)->where('system_key', 'receivable')->value('id');

        return round((float) JournalLine::where('ledger_account_id', $acc)->where('party_id', $partyId)->sum('debit') - (float) JournalLine::where('ledger_account_id', $acc)->where('party_id', $partyId)->sum('credit'), 2);
    }

    public function test_signup_as_medical_center_provisions_clinics_and_addons(): void
    {
        $user = app(StoreProvisioner::class)->create(['store_name' => 'مجمع الشفاء الطبي', 'owner_name' => 'هند', 'email' => 'med-new@example.test', 'password' => 'Secret@123',
            'business_mode' => 'retail', 'business_kind' => 'medical_center'], Plan::orderBy('sort')->first());
        $est = $user->establishment;

        $this->assertContains('medical', $est->addons);
        $this->assertContains('appointments', $est->addons);
        $this->assertContains('lab', $est->addons);
        $this->assertSame(5, MedicalClinic::where('establishment_id', $est->id)->count());
        $this->assertTrue(Product::where('establishment_id', $est->id)->where('sku', 'MED-CONSULT')->exists());

        // العيادة الفردية: عيادة عامة واحدة
        $clinic = app(StoreProvisioner::class)->create(['store_name' => 'عيادة د. منى', 'owner_name' => 'منى', 'email' => 'clinic-new@example.test', 'password' => 'Secret@123',
            'business_mode' => 'retail', 'business_kind' => 'clinic'], Plan::orderBy('sort')->first());
        $this->assertSame(1, MedicalClinic::where('establishment_id', $clinic->establishment_id)->count());
    }

    public function test_coverage_split_applies_exclusions_approvals_and_copay_cap(): void
    {
        $cat = Category::create(['establishment_id' => $this->est->id, 'name' => 'تجميل']);
        [, $plan] = $this->insurer($cat->id);
        $party = $this->patient($plan->id);
        $policy = PatientPolicy::where('party_id', $party->id)->firstOrFail();
        $m = app(Medical::class);

        $split = $m->split([
            ['product' => $this->service('كشف', 200), 'amount' => 200],
            ['product' => $this->service('رنين مغناطيسي', 1000), 'amount' => 1000, 'needs_approval' => true, 'approved' => 800],
            ['product' => $this->service('تقشير', 100, $cat->id), 'amount' => 100],
        ], $policy);
        $this->assertSame(1300.0, $split['gross']);
        $this->assertSame(1000.0, $split['covered']);
        $this->assertSame(50.0, $split['copay']); // 20% = 200 بحد 50
        $this->assertSame(950.0, $split['insurer']);
        $this->assertSame(350.0, $split['patient']);
        $this->assertSame(['partial', 'excluded'], [$split['lines'][1]['why'], $split['lines'][2]['why']]);

        // بانتظار الموافقة: غير مغطى ويمنع الفاتورة
        $pending = $m->split([['product' => $this->service('منظار', 900), 'amount' => 900, 'needs_approval' => true, 'approved' => null]], $policy);
        $this->assertTrue($pending['pending']);
        $this->assertSame(900.0, $pending['patient']);

        // بطاقة منتهية: المريض يدفع الكل
        $policy->update(['expires_on' => now()->subDay()->toDateString()]);
        $this->assertSame(1300.0, $m->split($split['lines'] ? [['product' => $this->service('كشف 2', 1300), 'amount' => 1300]] : [], $policy->fresh())['patient']);
    }

    public function test_insured_visit_from_appointment_to_invoice_claim_and_settlement(): void
    {
        [$company, $plan] = $this->insurer();
        $doctor = $this->doctor();
        $party = $this->patient($plan->id);
        $policy = PatientPolicy::where('party_id', $party->id)->firstOrFail();
        $this->assertNotNull($party->patientProfile?->file_no);

        // الاستقبال: الزيارة كشف برسوم الطبيب
        $this->post(route('medical.store'), ['branch_id' => $this->branch, 'party_id' => $party->id, 'doctor_id' => $doctor->id, 'policy_id' => $policy->id,
            'complaint' => 'سعال وحرارة'])->assertRedirect()->assertSessionHasNoErrors();
        $visit = MedicalVisit::latest('id')->firstOrFail();
        $this->assertSame(['consult', 'waiting', 200.0], [$visit->type, $visit->status, (float) $visit->items()->sum('price')]);
        $this->get(route('medical.index'))->assertOk()->assertSee($visit->number);

        $this->post(route('medical.visits.status', $visit), ['status' => 'in_room'])->assertRedirect()->assertSessionHasNoErrors();
        $this->put(route('medical.visits.clinical', $visit), ['vitals' => ['bp' => '120/80', 'temp' => '38.2'], 'diagnosis' => 'التهاب الجهاز التنفسي العلوي',
            'icd' => [['code' => 'j06.9', 'name' => 'Acute URTI'], ['code' => '', 'name' => '']], 'plan' => 'راحة وسوائل'])->assertRedirect()->assertSessionHasNoErrors();
        $this->put(route('medical.visits.clinical', $visit), ['icd' => [['code' => '9X', 'name' => '']]])->assertRedirect()->assertSessionHasErrors('icd.0.code');
        $this->assertSame([['code' => 'J06.9', 'name' => 'Acute URTI']], $visit->fresh()->icd);

        // أشعة فوق حد الموافقة: لا فاتورة قبل رد الشركة
        $xray = $this->service('أشعة مقطعية', 1000);
        $this->post(route('medical.visits.items.store', $visit), ['product_id' => $xray->id, 'quantity' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue((bool) $visit->items()->where('product_id', $xray->id)->value('needs_approval'));
        $this->post(route('medical.visits.invoice', $visit), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertRedirect()->assertSessionHasErrors('invoice');

        $this->post(route('medical.visits.approvals.store', $visit))->assertRedirect()->assertSessionHasNoErrors();
        $approval = InsuranceApproval::where('medical_visit_id', $visit->id)->firstOrFail();
        $item = $visit->items()->where('product_id', $xray->id)->firstOrFail();
        $this->post(route('medical.visits.approvals.decide', [$visit, $approval]), ['amounts' => [$item->id => 800]])->assertRedirect()->assertSessionHasErrors('reference');
        $this->post(route('medical.visits.approvals.decide', [$visit, $approval]), ['amounts' => [$item->id => 800], 'reference' => 'TAW-55'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('partial', $approval->fresh()->status);
        $this->get(route('medical.visits.show', $visit))->assertOk()->assertSee('TAW-55')->assertSee('البنسلين');

        $this->post(route('medical.visits.status', $visit), ['status' => 'done'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('medical.visits.invoice', $visit), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertRedirect()->assertSessionHasNoErrors();
        $visit->refresh();
        $invoice = Invoice::findOrFail($visit->invoice_id);
        $insurer = (float) $invoice->payments()->where('method', 'insurance')->value('amount');
        $patient = (float) $invoice->payments()->where('method', 'cash')->value('amount');
        $this->assertSame('billed', $visit->status);
        $this->assertEqualsWithDelta((float) $invoice->total, $insurer + $patient, 0.01);
        $this->assertSame('paid', $invoice->payment_status);
        $this->assertGreaterThan($insurer * 0.8, $insurer); // الشركة تتحمل الأغلب
        $line = InsuranceClaimLine::where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertSame([$insurer, 'TAW-55', $policy->id], [(float) $line->amount, $line->approval_ref, $line->patient_policy_id]);

        // الذمة انتقلت إلى حساب الشركة، والمريض لا شيء عليه
        app(Ledger::class)->sync('invoice', $invoice->id);
        $this->assertEqualsWithDelta($insurer, (float) $company->party->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta($insurer, $this->receivable($company->party_id), 0.01);
        $this->assertEqualsWithDelta(0, $this->receivable($party->id), 0.01);

        // المرتجع النقدي ممنوع على فاتورة التأمين
        $this->expectException(ValidationException::class);
        app(ReturnService::class)->create($invoice, $this->register, ['items' => []], $this->owner);
    }

    public function test_followup_within_window_uses_followup_fee(): void
    {
        $doctor = $this->doctor();
        $party = $this->patient();
        $this->post(route('medical.store'), ['branch_id' => $this->branch, 'party_id' => $party->id, 'doctor_id' => $doctor->id])->assertRedirect()->assertSessionHasNoErrors();
        $first = MedicalVisit::latest('id')->firstOrFail();
        $this->post(route('medical.visits.status', $first), ['status' => 'in_room']);
        $this->post(route('medical.visits.status', $first), ['status' => 'done'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('medical.visits.invoice', $first), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull(Invoice::find($first->fresh()->invoice_id)->payments()->where('method', 'insurance')->first());

        $this->post(route('medical.store'), ['branch_id' => $this->branch, 'party_id' => $party->id, 'doctor_id' => $doctor->id])->assertRedirect()->assertSessionHasNoErrors();
        $second = MedicalVisit::latest('id')->firstOrFail();
        $this->assertSame('followup', $second->type);
        $this->assertSame(100.0, (float) $second->items()->value('price'));

        // بعد انتهاء المدة يعود كشفًا
        $first->forceFill(['created_at' => now()->subDays(20)])->save();
        $second->update(['status' => 'cancelled']);
        $this->assertSame('consult', app(Medical::class)->visitType($party, $doctor));
    }

    public function test_claim_submission_partial_rejection_and_payment_settle_the_insurer_account(): void
    {
        [$company, $plan] = $this->insurer();
        $doctor = $this->doctor();
        $party = $this->patient($plan->id);
        $policy = PatientPolicy::where('party_id', $party->id)->firstOrFail();
        $this->post(route('medical.store'), ['branch_id' => $this->branch, 'party_id' => $party->id, 'doctor_id' => $doctor->id, 'policy_id' => $policy->id]);
        $visit = MedicalVisit::latest('id')->firstOrFail();
        $this->post(route('medical.visits.invoice', $visit), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertRedirect()->assertSessionHasNoErrors();
        $visit->refresh();
        $line = InsuranceClaimLine::firstOrFail();
        $share = (float) $line->amount;

        $this->get(route('medical.claims.index'))->assertOk()->assertSee($company->name);
        $this->post(route('medical.claims.store'), ['insurance_company_id' => $company->id])->assertRedirect()->assertSessionHasNoErrors();
        $claim = InsuranceClaim::firstOrFail();
        $this->assertSame(['draft', $share], [$claim->status, (float) $claim->claimed]);
        $this->post(route('medical.claims.store'), ['insurance_company_id' => $company->id])->assertRedirect()->assertSessionHasErrors('company');
        $this->get(route('medical.claims.export', $claim))->assertOk()->assertSee($visit->invoice->number)->assertSee('M-777');

        $this->post(route('medical.claims.pay', $claim), ['cash_register_id' => $this->register->id, 'method' => 'cash', 'amount' => 1])->assertRedirect()->assertSessionHasErrors('claim');
        $this->post(route('medical.claims.submit', $claim))->assertRedirect()->assertSessionHasNoErrors();
        $this->put(route('medical.claims.respond', $claim), ['lines' => [$line->id => ['rejected' => 20]]])->assertRedirect()->assertSessionHasErrors('reason');
        $this->put(route('medical.claims.respond', $claim), ['lines' => [$line->id => ['rejected' => 20, 'reason' => 'رمز التشخيص لا يطابق الخدمة']]])->assertRedirect()->assertSessionHasNoErrors();
        $claim->refresh();
        $this->assertSame(['partial', 20.0, $share - 20], [$claim->status, (float) $claim->rejected, (float) $claim->accepted]);
        $this->assertEqualsWithDelta($share - 20, (float) $company->party->fresh()->balance, 0.01);
        app(Ledger::class)->sync('insurance_claim', $claim->id);
        $rej = LedgerAccount::where('establishment_id', $this->est->id)->where('system_key', 'insurance_rejections')->firstOrFail();
        $this->assertSame(20.0, (float) JournalLine::where('ledger_account_id', $rej->id)->sum('debit'));

        $bank = FinancialAccount::where('establishment_id', $this->est->id)->where('type', 'bank')->firstOrFail();
        $this->post(route('medical.claims.pay', $claim), ['cash_register_id' => $this->register->id, 'method' => 'transfer', 'amount' => $share,
            'financial_account_id' => $bank->id, 'reference' => 'PAY-9'])->assertRedirect()->assertSessionHasErrors('amount');
        $this->post(route('medical.claims.pay', $claim), ['cash_register_id' => $this->register->id, 'method' => 'transfer', 'amount' => $share - 20,
            'financial_account_id' => $bank->id, 'reference' => 'PAY-9'])->assertRedirect()->assertSessionHasNoErrors();
        $claim->refresh();
        $this->assertSame('paid', $claim->status);
        $this->assertNotNull($claim->cash_movement_id);
        $this->assertEqualsWithDelta(0, (float) $company->party->fresh()->balance, 0.01);
        app(Ledger::class)->rebuild($this->est->id);
        $this->assertEqualsWithDelta(0, $this->receivable($company->party_id), 0.01);

        // كشف حساب الشركة: الحصة مدينة، والمرفوض والسداد دائنان
        $rows = PartyStatement::rows($company->party->fresh());
        $this->assertEqualsWithDelta(0, $rows->sum('debit') - $rows->sum('credit'), 0.01);
        $this->get(route('medical.claims.show', $claim))->assertOk()->assertSee('رمز التشخيص لا يطابق الخدمة');
    }

    /** سداد أو رد متزامن على المطالبة: كل منهما يقرأ الباقي من الصف المقفول، فلا سند قبض ثانٍ ولا رد يتجاوز المسدد */
    public function test_a_payment_from_a_stale_copy_of_the_claim_is_rejected(): void
    {
        [$company, $plan] = $this->insurer();
        $doctor = $this->doctor();
        $party = $this->patient($plan->id);
        $policy = PatientPolicy::where('party_id', $party->id)->firstOrFail();
        $this->post(route('medical.store'), ['branch_id' => $this->branch, 'party_id' => $party->id, 'doctor_id' => $doctor->id, 'policy_id' => $policy->id]);
        $visit = MedicalVisit::latest('id')->firstOrFail();
        $this->post(route('medical.visits.invoice', $visit), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $line = InsuranceClaimLine::firstOrFail();
        $share = (float) $line->amount;
        $this->post(route('medical.claims.store'), ['insurance_company_id' => $company->id])->assertSessionHasNoErrors();
        $claim = InsuranceClaim::firstOrFail();
        $this->post(route('medical.claims.submit', $claim))->assertSessionHasNoErrors();
        $this->put(route('medical.claims.respond', $claim), ['lines' => [$line->id => ['rejected' => 0]]])->assertSessionHasNoErrors();

        // الموظف الثاني فتح المطالبة قبل أن يُسجل الأول السداد كاملًا
        $stale = $claim->fresh();
        $this->post(route('medical.claims.pay', $claim), ['cash_register_id' => $this->register->id, 'method' => 'cash', 'amount' => $share])->assertSessionHasNoErrors();
        try {
            app(InsuranceClaims::class)->pay($stale, $this->register, ['method' => 'cash', 'amount' => $share], $this->owner);
            $this->fail('سُدد الباقي مرتين');
        } catch (ValidationException) {
        }
        // ولا رد برفض بعد السداد الكامل من نسخة قديمة
        try {
            app(InsuranceClaims::class)->respond($stale, [$line->id => ['rejected' => 10, 'reason' => 'سبب']]);
            $this->fail('رُفض جزء من مطالبة مسددة');
        } catch (ValidationException) {
        }
        $claim->refresh();
        $this->assertSame(['paid', $share, 0.0], [$claim->status, (float) $claim->paid, (float) $claim->rejected]);
        $this->assertSame(1, CashMovement::where('party_id', $company->party_id)->count());
        $this->assertEqualsWithDelta(0, (float) $company->party->fresh()->balance, 0.01);
    }

    public function test_lab_order_billed_through_insurance(): void
    {
        [, $plan] = $this->insurer();
        $party = $this->patient($plan->id);
        $policy = PatientPolicy::where('party_id', $party->id)->firstOrFail();
        $this->post(route('lab.catalog.starter'))->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('lab.store'), ['branch_id' => $this->branch, 'party_id' => $party->id, 'source' => 'walk_in',
            'tests' => [LabTest::where('establishment_id', $this->est->id)->where('code', 'CBC')->value('id')]])->assertRedirect()->assertSessionHasNoErrors();
        $order = LabOrder::latest('id')->firstOrFail();

        $this->post(route('medical.lab-invoice', $order), ['cash_register_id' => $this->register->id, 'method' => 'cash', 'policy_id' => $policy->id])->assertRedirect()->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertNotNull($order->invoice_id);
        $line = InsuranceClaimLine::where('invoice_id', $order->invoice_id)->firstOrFail();
        $this->assertSame('lab_order', $line->source_type);
        $this->post(route('medical.lab-invoice', $order), ['cash_register_id' => $this->register->id, 'method' => 'cash', 'policy_id' => $policy->id])->assertRedirect()->assertSessionHasErrors('invoice');
        $this->post(route('lab.orders.invoice', $order), ['cash_register_id' => $this->register->id])->assertRedirect()->assertSessionHasErrors('order');
    }

    /** فوترة زيارة أو طلب فحص بنسخة قديمة (نقرتان أو جهازان): يُعاد الفحص بعد القفل فلا فاتورة ثانية ولا حصة تأمين مكررة */
    public function test_billing_from_a_stale_copy_does_not_invoice_twice(): void
    {
        [, $plan] = $this->insurer();
        $doctor = $this->doctor();
        $party = $this->patient($plan->id);
        $policy = PatientPolicy::where('party_id', $party->id)->firstOrFail();
        $this->post(route('medical.store'), ['branch_id' => $this->branch, 'party_id' => $party->id, 'doctor_id' => $doctor->id, 'policy_id' => $policy->id]);
        $visit = MedicalVisit::latest('id')->firstOrFail();
        $stale = $visit->fresh();
        $this->post(route('medical.visits.invoice', $visit), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        try {
            app(Medical::class)->invoice($stale, $this->register->id, ['method' => 'cash'], $this->owner);
            $this->fail('فُوترت الزيارة مرتين');
        } catch (ValidationException) {
        }
        $this->assertSame(1, InsuranceClaimLine::where('source_type', 'medical_visit')->where('source_id', $visit->id)->count());

        // طلب فحص: فوترة التأمين ثم طلب فاتورة نقدية بنسخة قرأته قبلها
        $this->post(route('lab.catalog.starter'))->assertSessionHasNoErrors();
        $this->post(route('lab.store'), ['branch_id' => $this->branch, 'party_id' => $party->id, 'source' => 'walk_in',
            'tests' => [LabTest::where('establishment_id', $this->est->id)->where('code', 'CBC')->value('id')]])->assertSessionHasNoErrors();
        $order = LabOrder::latest('id')->firstOrFail();
        $stale = $order->fresh();
        $this->post(route('medical.lab-invoice', $order), ['cash_register_id' => $this->register->id, 'method' => 'cash', 'policy_id' => $policy->id])->assertSessionHasNoErrors();
        try {
            app(Lab::class)->requestInvoice($stale, $this->register->id, $this->owner);
            $this->fail('أُرسل طلب فاتورة لطلب فحص مفوتر');
        } catch (ValidationException) {
        }
        $this->assertNull($order->fresh()->invoice_request_id);
    }

    public function test_patient_file_attachments_and_policy_validity(): void
    {
        [, $plan] = $this->insurer();
        $party = $this->patient($plan->id, now()->subDay()->toDateString());
        $policy = PatientPolicy::where('party_id', $party->id)->firstOrFail();
        $this->assertFalse($policy->valid());
        $this->post(route('medical.store'), ['branch_id' => $this->branch, 'party_id' => $party->id, 'policy_id' => $policy->id])->assertRedirect()->assertSessionHasErrors('policy_id');

        $this->post(route('medical.patients.upload', $party->id), ['title' => 'تقرير خارجي', 'file' => UploadedFile::fake()->create('r.pdf', 50, 'application/pdf')])->assertRedirect()->assertSessionHasNoErrors();
        $file = PatientFile::where('party_id', $party->id)->firstOrFail();
        $this->get(route('medical.patients.file', [$party->id, $file->id]))->assertOk();
        $this->get(route('medical.patients.show', $party->id))->assertOk()->assertSee('تقرير خارجي')->assertSee($party->patientProfile->file_no);
        $this->get(route('medical.patients.index', ['q' => '1012345678']))->assertOk()->assertSee('ريم العتيبي');
        $this->delete(route('medical.patients.remove', [$party->id, $file->id]))->assertRedirect()->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($file->path);
    }

    public function test_permissions_and_isolation(): void
    {
        $doctor = $this->doctor();
        $party = $this->patient();
        $this->post(route('medical.store'), ['branch_id' => $this->branch, 'party_id' => $party->id, 'doctor_id' => $doctor->id]);
        $visit = MedicalVisit::latest('id')->firstOrFail();
        $this->get(route('medical.setup.index'))->assertOk();

        $role = Role::create(['establishment_id' => $this->est->id, 'name' => 'استقبال', 'permissions' => Permissions::compile(['medical.view', 'medical.create', 'medical.edit'])]);
        $reception = User::create(['establishment_id' => $this->est->id, 'name' => 'موظفة الاستقبال', 'email' => 'rec@test.sa', 'role' => 'employee', 'role_id' => $role->id, 'password' => 'Pass@1234']);
        $reception->branches()->attach(Branch::where('establishment_id', $this->est->id)->pluck('id'));
        $this->actingAs($reception)->get(route('medical.visits.show', $visit))->assertOk();
        $this->actingAs($reception)->get(route('medical.setup.index'))->assertForbidden();
        $this->actingAs($reception)->get(route('medical.claims.index'))->assertForbidden();

        // منشأة أخرى لا ترى الزيارة ولا المريض
        $other = app(StoreProvisioner::class)->create(['store_name' => 'عيادة أخرى', 'owner_name' => 'سعد', 'email' => 'other-med@example.test', 'password' => 'Secret@123',
            'business_mode' => 'retail', 'business_kind' => 'clinic'], Plan::orderBy('sort')->first());
        $this->actingAs($other)->get(route('medical.visits.show', $visit))->assertNotFound();
        $this->actingAs($other)->get(route('medical.patients.show', $party->id))->assertNotFound();
    }
}
