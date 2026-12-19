<?php

namespace Tests\Feature;

use App\Models\AppointmentProvider;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\InsuranceCompany;
use App\Models\MedicalClinic;
use App\Models\MedicalVisit;
use App\Models\Party;
use App\Models\PatientPolicy;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Nphies\Checker;
use App\Nphies\Client;
use App\Nphies\Codes;
use App\Platform\StoreProvisioner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** رسائل نفيس (TAS-3063): الترميز، وبناء حزم الأهلية والموافقة المسبقة والمطالبة والتحقق منها، والإرسال الموقوف حتى الشهادة */
class NphiesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->branch = (int) CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->value('branch_id');
        $this->actingAs($this->owner);
    }

    /** زيارة مؤمَّنة: كشف وأشعة فوق حد الموافقة، بلا رموز بعد */
    private function visit(): MedicalVisit
    {
        $this->post(route('medical.setup.companies.store'), ['name' => 'شركة الاختبار للتأمين', 'payer_code' => 'P-100', 'claim_days' => 30])->assertSessionHasNoErrors();
        $company = InsuranceCompany::where('establishment_id', $this->est->id)->latest('id')->firstOrFail();
        $this->post(route('medical.setup.plans.store', $company), ['name' => 'B', 'copay_percent' => 20, 'copay_max' => 50, 'approval_over' => 300])->assertSessionHasNoErrors();
        $this->post(route('medical.setup.clinics.store'), ['name' => 'عيادة الباطنة', 'specialty' => 'internal'])->assertSessionHasNoErrors();
        $clinic = MedicalClinic::where('establishment_id', $this->est->id)->latest('id')->firstOrFail();
        $this->post(route('medical.setup.doctors.store'), ['name' => 'د. سلمان القحطاني', 'branch_id' => $this->branch, 'medical_clinic_id' => $clinic->id,
            'specialty' => 'internal', 'consult_fee' => 200])->assertSessionHasNoErrors();
        $doctor = AppointmentProvider::where('establishment_id', $this->est->id)->latest('id')->firstOrFail();
        $this->post(route('medical.patients.store'), ['name' => 'ريم العتيبي', 'phone' => '0559876543', 'gender' => 'female', 'birth_date' => '1990-05-01',
            'id_type' => 'national', 'national_id' => '1012345678'])->assertSessionHasNoErrors();
        $party = Party::where('establishment_id', $this->est->id)->where('national_id', '1012345678')->latest('id')->firstOrFail();
        $this->post(route('medical.patients.policies.store', $party->id), ['insurance_plan_id' => $company->plans()->value('id'), 'member_no' => 'M-777',
            'expires_on' => now()->addYear()->toDateString()])->assertSessionHasNoErrors();
        $policy = PatientPolicy::where('party_id', $party->id)->firstOrFail();
        $this->post(route('medical.store'), ['branch_id' => $this->branch, 'party_id' => $party->id, 'doctor_id' => $doctor->id, 'policy_id' => $policy->id,
            'complaint' => 'سعال وحرارة'])->assertSessionHasNoErrors();
        $visit = MedicalVisit::latest('id')->firstOrFail();
        $xray = Product::create(['establishment_id' => $this->est->id, 'sku' => 'SV-CT', 'type' => 'service', 'name' => 'أشعة مقطعية', 'price' => 1000, 'cost' => 0,
            'is_active' => true, 'is_sellable' => true, 'is_purchasable' => false]);
        $this->post(route('medical.visits.items.store', $visit), ['product_id' => $xray->id, 'quantity' => 1])->assertSessionHasNoErrors();

        return $visit->fresh();
    }

    private function bundle(MedicalVisit $visit, string $type): array
    {
        $res = $this->get(route('medical.visits.nphies', [$visit, $type]))->assertOk();
        $this->assertStringContainsString('application/fhir+json', $res->headers->get('Content-Type'));

        return json_decode($res->getContent(), true);
    }

    private function resource(array $bundle, string $type): array
    {
        return collect($bundle['entry'])->pluck('resource')->firstWhere('resourceType', $type) ?? [];
    }

    public function test_missing_data_is_listed_then_messages_become_ready_and_valid(): void
    {
        $visit = $this->visit();
        $checker = app(Checker::class);

        // قبل الإكمال: الترخيص ورقم الطبيب والتشخيص ورموز الخدمات
        $this->get(route('medical.visits.show', $visit))->assertOk()->assertSee('رسائل نفيس')->assertSee('رقم ترخيص المنشأة في نفيس غير مسجل');
        $this->assertGreaterThan(0, (int) $this->get(route('medical.visits.nphies', [$visit, 'priorauth']))->headers->get('X-Nphies-Missing'));
        $missing = $checker->missing($visit->fresh(), 'claim', app(\App\Services\Medical::class)->visitLines($visit));
        $this->assertTrue(collect($missing)->contains(fn ($m) => str_contains($m, 'ترخيص المنشأة')));
        $this->assertTrue(collect($missing)->contains(fn ($m) => str_contains($m, 'رقم تصنيف الطبيب')));
        $this->assertTrue(collect($missing)->contains(fn ($m) => str_contains($m, 'ICD-10')));
        $this->assertTrue(collect($missing)->contains(fn ($m) => str_contains($m, '«أشعة مقطعية»: رمز SBS فارغ')));
        $this->assertTrue(collect($missing)->contains(fn ($m) => str_contains($m, 'مهنة المريض')));
        $this->assertTrue(collect($missing)->contains(fn ($m) => str_contains($m, 'أكمل العلامات الحيوية') && str_contains($m, 'معدل التنفس')));
        $this->assertTrue(collect($missing)->contains(fn ($m) => str_contains($m, 'قصة المرض الحالي')));

        // الإكمال: الترخيص من الإعداد، ورقم الطبيب، والتشخيص، ورموز SBS من نافذة الصنف
        $this->put(route('medical.setup.nphies'), ['license' => 'bad license'])->assertSessionHasErrors('license');
        $this->put(route('medical.setup.nphies'), ['license' => 'PR-FHIR', 'moh_license' => '1-2-3', 'provider_type' => '5'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['license' => 'PR-FHIR', 'moh_license' => '1-2-3', 'provider_type' => '5'], $this->est->fresh()->settings['nphies']);
        $this->get(route('medical.setup.index', ['tab' => 'insurance']))->assertOk()->assertSee('منصة نفيس')->assertSee('PR-FHIR')->assertSee('الإرسال غير مفعّل بعد');
        $visit->doctor->update(['license_no' => '12-R-345']);
        $this->put(route('medical.visits.clinical', $visit), ['complaint' => 'سعال وحرارة', 'history' => 'سعال منذ ثلاثة أيام', 'exam' => 'احتقان في الحلق', 'plan' => 'خافض حرارة وسوائل',
            'vitals' => ['bp' => '120/80', 'pulse' => '88', 'rr' => '18', 'temp' => '38.2', 'spo2' => '98', 'weight' => '62', 'height' => '160'],
            'icd' => [['code' => 'J06.9', 'name' => 'Acute URTI'], ['code' => 'R50.9', 'name' => 'Fever']]])->assertSessionHasNoErrors();
        $this->put(route('medical.patients.update', $visit->party_id), ['name' => 'ريم العتيبي', 'phone' => '0559876543', 'gender' => 'female', 'birth_date' => '1990-05-01',
            'id_type' => 'national', 'national_id' => '1012345678', 'occupation' => 'education', 'marital' => 'M'])->assertSessionHasNoErrors();
        $this->put(route('medical.patients.update', $visit->party_id), ['name' => 'ريم', 'occupation' => 'pilot'])->assertSessionHasErrors('occupation');
        foreach ($visit->items()->with('product')->get() as $i => $item) {
            $item->product->update(['sbs_code' => $i ? '58500-00-00' : '83600-00-10', 'nphies_type' => $i ? 'imaging' : null]);
        }
        $visit = $visit->fresh();
        foreach (array_keys(Codes::MESSAGES) as $type) {
            $lines = $type === 'eligibility' ? [] : app(\App\Services\Medical::class)->visitLines($visit);
            $this->assertSame([], $checker->missing($visit, $type, $lines), $type);
            $bundle = $this->bundle($visit, $type);
            $this->assertSame([], $checker->structure($bundle), $type);
            $header = $bundle['entry'][0]['resource'];
            $this->assertSame(Codes::MESSAGES[$type]['event'], $header['eventCoding']['code']);
            $this->assertSame(['PR-FHIR', 'P-100'], [$header['sender']['identifier']['value'], $header['destination'][0]['receiver']['identifier']['value']]);
        }
        $this->get(route('medical.visits.show', $visit))->assertOk()->assertSee('جاهزة')->assertDontSee('ينقصها');

        // الأهلية: المريض بهويته الوطنية والتغطية برقم العضوية
        $elig = $this->bundle($visit, 'eligibility');
        $patient = $this->resource($elig, 'Patient');
        $this->assertSame(['NI', '1012345678', 'female', '1990-05-01'], [$patient['identifier'][0]['type']['coding'][0]['code'], $patient['identifier'][0]['value'], $patient['gender'], $patient['birthDate']]);
        $this->assertSame('M-777', $this->resource($elig, 'Coverage')['identifier'][0]['value']);
        $this->assertSame(['validation', 'benefits'], $this->resource($elig, 'CoverageEligibilityRequest')['purpose']);
        $this->assertSame(['education', 'M'], [$patient['extension'][0]['valueCodeableConcept']['coding'][0]['code'], $patient['maritalStatus']['coding'][0]['code']]);
        $this->assertSame('5', $this->resource($elig, 'Organization')['extension'][0]['valueCodeableConcept']['coding'][0]['code']);
        $this->assertStringStartsWith('urn:uuid:', $elig['entry'][0]['fullUrl']);

        // الموافقة المسبقة: البند الذي يحتاج موافقة فقط
        $prior = $this->resource($this->bundle($visit, 'priorauth'), 'Claim');
        $this->assertSame('preauthorization', $prior['use']);
        $this->assertCount(1, $prior['item']);
        $this->assertSame([Codes::system('imaging'), '58500-00-00'], [$prior['item'][0]['productOrService']['coding'][0]['system'], $prior['item'][0]['productOrService']['coding'][0]['code']]);

        // المطالبة: كل البنود، والتشخيص الأساسي أولًا، والإجمالي مجموع الصافي
        $claim = $this->resource($this->bundle($visit, 'claim'), 'Claim');
        $this->assertSame('claim', $claim['use']);
        $this->assertCount(2, $claim['item']);
        $this->assertSame(['J06.9', 'principal'], [$claim['diagnosis'][0]['diagnosisCodeableConcept']['coding'][0]['code'], $claim['diagnosis'][0]['type'][0]['coding'][0]['code']]);
        $this->assertEqualsWithDelta(collect($claim['item'])->sum('net.value'), $claim['total']['value'], 0.01);
        $this->assertSame('12-R-345', $this->resource($this->bundle($visit, 'claim'), 'Practitioner')['identifier'][0]['value']);
        $this->assertSame('08.00', $claim['careTeam'][0]['qualification']['coding'][0]['code']);
        $info = collect($claim['supportingInfo'])->keyBy(fn ($s) => $s['category']['coding'][0]['code']);
        $this->assertCount(13, $info);
        $this->assertEquals([120, 80, 18, 'Cel'], [$info['vital-sign-systolic']['valueQuantity']['value'], $info['vital-sign-diastolic']['valueQuantity']['value'],
            $info['respiratory-rate']['valueQuantity']['value'], $info['temperature']['valueQuantity']['code']]);
        $this->assertSame(['J06.9', 'سعال وحرارة'], [$info['chief-complaint']['code']['coding'][0]['code'], $info['chief-complaint']['code']['text']]);
        $this->assertSame('احتقان في الحلق', $info['physical-examination']['valueString']);
        $enc = $this->resource($this->bundle($visit, 'claim'), 'Encounter');
        $this->assertSame(['AMB', 'ICSE'], [$enc['class']['code'], $enc['extension'][0]['valueCodeableConcept']['coding'][0]['code']]);
        $this->assertSame(Codes::profile('encounter-auth-AMB'), $this->resource($this->bundle($visit, 'priorauth'), 'Encounter')['meta']['profile'][0]);
        $exts = collect($claim['item'][0]['extension'])->pluck('url')->map(fn ($u) => substr($u, strlen(Codes::PROFILE)))->all();
        $this->assertSame(['extension-package', 'extension-tax', 'extension-patient-share', 'extension-patientInvoice', 'extension-maternity'], $exts);

        // التنزيل ملف مرفق باسم الرسالة
        $this->get(route('medical.visits.nphies', [$visit, 'claim', 'download' => 1]))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="nphies-claim-'.$visit->number.'.json"');
        $this->get('/medical/visits/'.$visit->public_id.'/nphies/other')->assertNotFound();
    }

    public function test_drugs_use_the_sfda_code_and_product_form_saves_sbs(): void
    {
        $drug = Product::create(['establishment_id' => $this->est->id, 'sku' => 'DR-1', 'type' => 'standard', 'name' => 'بنادول', 'price' => 10, 'cost' => 5,
            'is_active' => true, 'is_sellable' => true, 'drug_ingredient' => 'Paracetamol', 'sfda_no' => '6285074000864']);
        $this->assertSame([Codes::system('medication-codes'), '6285074000864'], array_values(\App\Nphies\Messages::itemCoding($drug)));

        $svc = Product::create(['establishment_id' => $this->est->id, 'sku' => 'SV-1', 'type' => 'service', 'name' => 'تحليل دم', 'price' => 50, 'cost' => 0, 'is_active' => true, 'is_sellable' => true]);
        $this->assertSame('', \App\Nphies\Messages::itemCoding($svc)['code']);
        $svc->update(['sbs_code' => '73050-00-10', 'nphies_type' => 'laboratory']);
        $this->assertSame([Codes::system('laboratory'), '73050-00-10'], array_values(\App\Nphies\Messages::itemCoding($svc->fresh())));
        $this->assertSame(['73050-00-10', 'laboratory'], [$svc->fresh()->formValues()['sbs_code'], $svc->fresh()->formValues()['nphies_type']]);
    }

    public function test_structure_check_catches_broken_bundles(): void
    {
        $checker = app(Checker::class);
        $this->assertContains('Bundle.type must be message', $checker->structure(['resourceType' => 'Bundle', 'type' => 'collection', 'entry' => []]));
        $errors = $checker->structure(['resourceType' => 'Bundle', 'type' => 'message', 'entry' => [
            ['fullUrl' => 'http://x/fhir/MessageHeader/1', 'resource' => ['resourceType' => 'MessageHeader', 'id' => '1', 'meta' => ['profile' => [Codes::profile('message-header')]],
                'focus' => [['reference' => 'http://x/fhir/Claim/9']], 'sender' => ['reference' => 'Organization/404']]],
        ]]);
        $this->assertContains('MessageHeader.focus does not point to an entry', $errors);
        $this->assertContains('unresolved reference Organization/404', $errors);
        $this->assertContains('MessageHeader.eventCoding.code is required', $errors);
    }

    public function test_sending_is_off_until_certificate_and_uses_mtls_when_on(): void
    {
        $this->assertFalse(Client::enabled());
        try {
            app(Client::class)->send(['resourceType' => 'Bundle']);
            $this->fail('sending must be off');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('غير مفعّل', $e->getMessage());
        }

        config(['services.nphies.enabled' => true, 'services.nphies.cert' => '/certs/provider.pem', 'services.nphies.key' => '/certs/provider.key', 'services.nphies.url' => 'https://hsb.nphies.test/$process-message']);
        Http::fake(['hsb.nphies.test/*' => Http::response(['resourceType' => 'Bundle', 'entry' => [
            ['resource' => ['resourceType' => 'MessageHeader']],
            ['resource' => ['resourceType' => 'ClaimResponse', 'outcome' => 'complete', 'preAuthRef' => 'PA-55']],
        ]])]);
        $res = app(Client::class)->send(['resourceType' => 'Bundle', 'type' => 'message']);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://hsb.nphies.test/$process-message' && $r->hasHeader('Content-Type', 'application/fhir+json')
            && $r['type'] === 'message');
        $this->assertSame(['type' => 'ClaimResponse', 'outcome' => 'complete', 'reference' => 'PA-55', 'errors' => []], Client::outcome($res));

        config(['services.nphies.url' => 'https://down.nphies.test/$process-message']);
        Http::fake(['down.nphies.test/*' => Http::response(['resourceType' => 'OperationOutcome'], 422)]);
        $this->expectException(\RuntimeException::class);
        app(Client::class)->send(['resourceType' => 'Bundle']);
    }

    public function test_other_establishment_cannot_read_the_message(): void
    {
        $visit = $this->visit();
        $other = app(StoreProvisioner::class)->create(['store_name' => 'عيادة أخرى', 'owner_name' => 'سعد', 'email' => 'other-np@example.test', 'password' => 'Secret@123',
            'business_mode' => 'retail', 'business_kind' => 'clinic'], Plan::orderBy('sort')->first());
        $this->actingAs($other)->get(route('medical.visits.nphies', [$visit, 'claim']))->assertNotFound();
    }
}
