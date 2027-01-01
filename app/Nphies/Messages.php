<?php

namespace App\Nphies;

use App\Models\MedicalVisit;
use App\Models\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * يبني رسائل نفيس (TAS-3063) من الزيارة على ملفات التعريف وأمثلة الدليل (portal.nphies.sa/ig، الإصدار 1.0.0):
 * حزمة message أولها MessageHeader ثم المورد الأساسي (CoverageEligibilityRequest، أو Claim المهني بنوع preauthorization أو claim)
 * والموارد التي يشير إليها: المنشأة والدافع والمريض والتغطية، وللموافقة والمطالبة الطبيب والزيارة الخارجية (Encounter AMB).
 * البناء لا يتحقق؛ التحقق في Checker قبل الإرسال.
 */
class Messages
{
    /** العلامات الحيوية في الزيارة ← فئة المعلومة في المطالبة ووحدتها (UCUM)، والضغط يُقسم انقباضيًا وانبساطيًا */
    public const VITALS = [
        'vital-sign-systolic' => ['bp', 'mm[Hg]'], 'vital-sign-diastolic' => ['bp', 'mm[Hg]'], 'vital-sign-height' => ['height', 'cm'],
        'vital-sign-weight' => ['weight', 'kg'], 'pulse' => ['pulse', '/min'], 'temperature' => ['temp', 'Cel'],
        'oxygen-saturation' => ['spo2', '%'], 'respiratory-rate' => ['rr', '/min'],
    ];

    private string $base;

    public function __construct()
    {
        $this->base = rtrim((string) config('app.url'), '/');
    }

    /**
     * @param  list<array>  $lines  من Medical::visitLines
     * @param  array|null  $split  من Medical::split (حصة المريض لكل بند في المطالبة)
     */
    public function build(MedicalVisit $visit, string $type, array $lines = [], ?array $split = null): array
    {
        $meta = Codes::MESSAGES[$type] ?? throw new \InvalidArgumentException("Unknown NPHIES message: $type");
        $est = $visit->establishment;
        $license = (string) ($est->settings['nphies']['license'] ?? '');
        $company = $visit->policy?->plan?->company;
        $payer = (string) $company?->payer_code;

        $provider = $this->entry('Organization', [
            'meta' => ['profile' => [Codes::profile('provider-organization')]],
            'extension' => [['url' => Codes::PROFILE.'extension-provider-type', 'valueCodeableConcept' => ['coding' => [[
                'system' => Codes::system('provider-type'), 'code' => Codes::providerType($est)]]]]],
            'identifier' => [['system' => Codes::PROVIDER_LICENSE, 'value' => $license]],
            'active' => true,
            'type' => [['coding' => [['system' => Codes::system('organization-type'), 'code' => 'prov']]]],
            'name' => $est->name,
        ]);
        $insurer = $this->entry('Organization', [
            'meta' => ['profile' => [Codes::profile('insurer-organization')]],
            'identifier' => [['use' => 'official', 'type' => ['coding' => [['system' => Codes::V2_0203, 'code' => 'NII']]], 'system' => Codes::PAYER_LICENSE, 'value' => $payer]],
            'active' => true,
            'type' => [['coding' => [['system' => Codes::system('organization-type'), 'code' => 'ins']]]],
            'name' => $company?->name_en ?: $company?->name,
        ]);
        $patient = $this->entry('Patient', $this->patient($visit));
        $coverage = $this->entry('Coverage', $this->coverage($visit, $patient['ref'], $insurer['ref']));
        $entries = [$provider, $insurer, $patient, $coverage];

        if ($type === 'eligibility') {
            $focus = $this->entry('CoverageEligibilityRequest', [
                'meta' => ['profile' => [Codes::profile($meta['profile'])]],
                'identifier' => [['system' => $this->base.'/identifiers/coverageeligibilityrequest', 'value' => 'req_'.$visit->number]],
                'status' => 'active',
                'priority' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/processpriority', 'code' => 'normal']]],
                'purpose' => ['validation', 'benefits'],
                'patient' => ['reference' => $patient['ref']],
                'servicedDate' => $visit->created_at->toDateString(),
                'created' => now()->toDateString(),
                'provider' => ['reference' => $provider['ref']],
                'insurer' => ['reference' => $insurer['ref']],
                'insurance' => [['coverage' => ['reference' => $coverage['ref']]]],
            ]);
        } else {
            $doctor = $this->entry('Practitioner', $this->practitioner($visit));
            $encounter = $this->entry('Encounter', $this->encounter($visit, $type, $patient['ref'], $provider['ref']));
            $entries[] = $doctor;
            $entries[] = $encounter;
            $focus = $this->entry('Claim', $this->claim($visit, $type, $lines, $split, [
                'patient' => $patient['ref'], 'coverage' => $coverage['ref'], 'provider' => $provider['ref'],
                'insurer' => $insurer['ref'], 'doctor' => $doctor['ref'], 'encounter' => $encounter['ref'],
            ]));
        }

        $header = $this->entry('MessageHeader', [
            'meta' => ['profile' => [Codes::profile('message-header')]],
            'eventCoding' => ['system' => Codes::system('ksa-message-events'), 'code' => $meta['event']],
            'destination' => [[
                'endpoint' => Codes::PAYER_LICENSE.'/'.$payer,
                'receiver' => ['type' => 'Organization', 'identifier' => ['system' => Codes::PAYER_LICENSE, 'value' => $payer]],
            ]],
            'sender' => ['type' => 'Organization', 'identifier' => ['system' => Codes::PROVIDER_LICENSE, 'value' => $license]],
            'source' => ['endpoint' => $this->base],
            'focus' => [['reference' => $focus['url']]],
        ], true);

        return [
            'resourceType' => 'Bundle',
            'id' => (string) Str::uuid(),
            'meta' => ['profile' => [Codes::profile('bundle')]],
            'type' => 'message',
            'timestamp' => now()->toIso8601String(),
            'entry' => array_map(fn ($e) => ['fullUrl' => $e['url'], 'resource' => $e['resource']], [$header, $focus, ...$entries]),
        ];
    }

    /** مورد بمعرّف جديد: رابطه الكامل (urn:uuid للترويسة كما في أمثلة الدليل) والإشارة إليه */
    private function entry(string $type, array $resource, bool $urn = false): array
    {
        $id = (string) Str::uuid();

        return ['url' => $urn ? 'urn:uuid:'.$id : $this->base.'/'.$type.'/'.$id, 'ref' => $type.'/'.$id, 'resource' => ['resourceType' => $type, 'id' => $id] + $resource];
    }

    private function patient(MedicalVisit $visit): array
    {
        $party = $visit->party;
        $profile = $party->patientProfile;
        $idType = Codes::idType($profile?->id_type, $party->national_id);
        $id = $idType ? Codes::IDENTIFIERS[$idType] : null;
        $names = preg_split('/\s+/u', trim((string) $party->name)) ?: [];
        $gender = in_array($party->gender, ['male', 'female'], true) ? $party->gender : 'unknown';
        $country = self::country($profile?->nationality);

        return array_filter([
            'meta' => ['profile' => [Codes::profile('patient')]],
            'extension' => [['url' => Codes::PROFILE.'extension-occupation',
                'valueCodeableConcept' => ['coding' => [['system' => Codes::system('occupation'), 'code' => $profile?->occupation ?: 'unknown']]]]],
            'identifier' => [array_filter([
                'extension' => $idType === 'passport' && $country ? [['url' => Codes::PROFILE.'extension-identifier-country',
                    'valueCodeableConcept' => ['coding' => [['system' => 'urn:iso:std:iso:3166', 'code' => $country]]]]] : null,
                'type' => $id ? ['coding' => [['system' => Codes::V2_0203, 'code' => $id['type']]]] : null,
                'system' => $id['system'] ?? null,
                'value' => (string) $party->national_id,
            ])],
            'active' => true,
            'name' => [array_filter(['use' => 'official', 'text' => $party->name, 'family' => count($names) > 1 ? end($names) : null, 'given' => count($names) > 1 ? array_slice($names, 0, -1) : $names])],
            'telecom' => $party->phone ? [['system' => 'phone', 'value' => $party->phone]] : null,
            'gender' => $gender,
            '_gender' => ['extension' => [['url' => Codes::PROFILE.'extension-ksa-administrative-gender',
                'valueCodeableConcept' => ['coding' => [['system' => Codes::system('ksa-administrative-gender'), 'code' => $gender]]]]]],
            'birthDate' => $party->birth_date ? Carbon::parse($party->birth_date)->toDateString() : null,
            'maritalStatus' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/v3-MaritalStatus', 'code' => $profile?->marital ?: 'U']]],
        ], fn ($v) => $v !== null);
    }

    /** رمز الدولة ISO بثلاثة أحرف من حقل الجنسية (مثل EGY)، وإلا null */
    public static function country(?string $nationality): ?string
    {
        $n = strtoupper(trim((string) $nationality));

        return preg_match('/^[A-Z]{3}$/', $n) ? $n : null;
    }

    private function coverage(MedicalVisit $visit, string $patient, string $insurer): array
    {
        $policy = $visit->policy;
        $plan = $policy?->plan;

        return array_filter([
            'meta' => ['profile' => [Codes::profile('coverage')]],
            'identifier' => [['system' => $this->base.'/identifiers/memberid', 'value' => (string) $policy?->member_no]],
            'status' => 'active',
            'type' => ['coding' => [['system' => Codes::system('coverage-type'), 'code' => 'EHCPOL', 'display' => 'extended healthcare']]],
            'policyHolder' => ['reference' => $patient],
            'subscriber' => ['reference' => $patient],
            'beneficiary' => ['reference' => $patient],
            'relationship' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/subscriber-relationship', 'code' => 'self', 'display' => 'Self']]],
            'period' => $policy?->expires_on ? ['end' => $policy->expires_on->toDateString()] : null,
            'payor' => [['reference' => $insurer]],
            'class' => [array_filter([
                'type' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/coverage-class', 'code' => 'plan']]],
                'value' => (string) ($policy?->policy_no ?: $plan?->name),
                'name' => $plan?->name,
            ])],
            'network' => $plan?->network,
        ], fn ($v) => $v !== null);
    }

    private function practitioner(MedicalVisit $visit): array
    {
        $doctor = $visit->doctor;

        return [
            'meta' => ['profile' => [Codes::profile('practitioner')]],
            'identifier' => [['type' => ['coding' => [['system' => Codes::V2_0203, 'code' => 'PRN']]], 'system' => Codes::PRACTITIONER_LICENSE, 'value' => (string) $doctor?->license_no]],
            'active' => true,
            'name' => [['use' => 'official', 'text' => $doctor?->title_en ?: $doctor?->name]],
        ];
    }

    /** الزيارة الخارجية: كشف أول ICSE أو متابعة SCSE */
    private function encounter(MedicalVisit $visit, string $type, string $patient, string $provider): array
    {
        $start = $visit->started_at ?? $visit->created_at;

        return [
            'meta' => ['profile' => [Codes::profile($type === 'priorauth' ? 'encounter-auth-AMB' : 'encounter-claim-AMB')]],
            'extension' => [['url' => Codes::PROFILE.'extension-serviceEventType', 'valueCodeableConcept' => ['coding' => [[
                'system' => Codes::system('service-event-type'), 'code' => $visit->type === 'followup' ? 'SCSE' : 'ICSE']]]]],
            'identifier' => [['system' => $this->base.'/identifiers/encounter', 'value' => $visit->number]],
            'status' => $type === 'claim' && $visit->closed_at ? 'finished' : 'in-progress',
            'class' => ['system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode', 'code' => 'AMB', 'display' => 'ambulatory'],
            'subject' => ['reference' => $patient],
            'period' => array_filter(['start' => $start->toIso8601String(), 'end' => $type === 'claim' ? $visit->closed_at?->toIso8601String() : null]),
            'serviceProvider' => ['reference' => $provider],
        ];
    }

    /** رمز تخصص الطبيب في نفيس: تخصصه، وإلا تخصص عيادته */
    public static function practice(MedicalVisit $visit): ?string
    {
        return Codes::PRACTICE[$visit->doctor?->specialty ?: $visit->clinic?->specialty] ?? null;
    }

    /** قيمة العلامة الحيوية رقمًا (الضغط 120/80 يُقسم) */
    public static function vital(MedicalVisit $visit, string $category): ?float
    {
        [$key] = self::VITALS[$category];
        $raw = (string) ($visit->vitals[$key] ?? '');
        if ($key === 'bp') {
            $parts = preg_match('/^\s*(\d{2,3})\s*\/\s*(\d{2,3})\s*$/', $raw, $m) ? [(float) $m[1], (float) $m[2]] : [null, null];

            return $category === 'vital-sign-systolic' ? $parts[0] : $parts[1];
        }

        return preg_match('/\d+(?:\.\d+)?/', $raw, $m) ? (float) $m[0] : null;
    }

    /** السوابق المرضية من ملف المريض */
    public static function patientHistory(MedicalVisit $visit): string
    {
        $p = $visit->party?->patientProfile;

        return collect(['chronic' => $p?->chronic, 'medications' => $p?->medications, 'allergies' => $p?->allergies])
            ->filter()->map(fn ($v, $k) => ucfirst($k).': '.$v)->join('; ') ?: 'No known chronic disease';
    }

    private function claim(MedicalVisit $visit, string $type, array $lines, ?array $split, array $ref): array
    {
        $priorauth = $type === 'priorauth';
        if ($priorauth) {
            $lines = array_filter($lines, fn ($l) => ! empty($l['needs_approval'])); // المفاتيح تبقى لتطابق بنود التقسيم
        }
        $start = ($visit->started_at ?? $visit->created_at)->toIso8601String();
        $icd = collect($visit->icd ?? [])->filter(fn ($d) => filled($d['code'] ?? null))->values();
        $diagnosis = $icd->map(fn ($d, $i) => [
            'sequence' => $i + 1,
            'diagnosisCodeableConcept' => ['coding' => [array_filter(['system' => Codes::ICD10, 'code' => strtoupper($d['code']), 'display' => $d['name'] ?? null])]],
            'type' => [['coding' => [['system' => Codes::system('diagnosis-type'), 'code' => $i === 0 ? 'principal' : 'secondary']]]],
        ])->all();

        // المعلومات الداعمة الإلزامية في المطالبة المهنية: الشكوى برمز التشخيص الأساسي، والقصة والسوابق والفحص والخطة، والعلامات الحيوية بوحداتها
        $info = [['category' => 'chief-complaint', 'code' => array_filter([
            'coding' => $diagnosis ? [$diagnosis[0]['diagnosisCodeableConcept']['coding'][0]] : null, 'text' => $visit->complaint])]];
        foreach (['history-of-present-illness' => $visit->history, 'patient-history' => self::patientHistory($visit),
            'physical-examination' => $visit->exam, 'treatment-plan' => $visit->plan] as $cat => $text) {
            $info[] = ['category' => $cat, 'valueString' => (string) $text];
        }
        foreach (self::VITALS as $cat => [, $unit]) {
            $info[] = ['category' => $cat, 'timingPeriod' => ['start' => $start, 'end' => $start],
                'valueQuantity' => ['value' => self::vital($visit, $cat), 'system' => 'http://unitsofmeasure.org', 'code' => $unit]];
        }
        $supporting = array_map(fn ($row, $i) => ['sequence' => $i + 1,
            'category' => ['coding' => [['system' => Codes::system('claim-information-category'), 'code' => $row['category']]]]] + array_diff_key($row, ['category' => 1]),
            $info, array_keys($info));

        $covered = (float) ($split['covered'] ?? 0);
        $copay = (float) ($split['copay'] ?? 0);
        $invoice = $visit->invoice?->number ?: $visit->number;
        $total = 0.0;
        $items = [];
        foreach (array_values($lines) as $i => $l) {
            $amount = round((float) $l['amount'], 2);
            $vat = round((float) ($l['vat'] ?? 0), 2);
            $qty = (float) ($l['quantity'] ?? 1) ?: 1;
            // حصة المريض في البند: غير المغطى منه، ونصيبه من نسبة التحمل بقدر تغطيته
            $cover = (float) ($split['lines'][array_keys($lines)[$i]]['covered'] ?? $amount);
            $share = $priorauth ? 0.0 : round($amount - $cover + ($covered > 0 ? $copay * $cover / $covered : 0), 2);
            $total += $amount;
            $items[] = [
                'extension' => [
                    ['url' => Codes::PROFILE.'extension-package', 'valueBoolean' => false],
                    ['url' => Codes::PROFILE.'extension-tax', 'valueMoney' => $this->money($vat)],
                    ['url' => Codes::PROFILE.'extension-patient-share', 'valueMoney' => $this->money($share)],
                    ['url' => Codes::PROFILE.'extension-patientInvoice', 'valueIdentifier' => ['system' => $this->base.'/identifiers/patientInvoice', 'value' => $invoice]],
                    ['url' => Codes::PROFILE.'extension-maternity', 'valueBoolean' => false],
                ],
                'sequence' => $i + 1,
                'careTeamSequence' => [1],
                'diagnosisSequence' => $diagnosis ? range(1, count($diagnosis)) : [],
                'informationSequence' => range(1, count($supporting)),
                'productOrService' => ['coding' => [array_filter(self::itemCoding($l['product'] ?? null) + ['display' => $l['name'] ?? null])]],
                'servicedDate' => $visit->created_at->toDateString(),
                'quantity' => ['value' => $qty],
                'unitPrice' => $this->money(($amount - $vat) / $qty),
                'net' => $this->money($amount),
            ];
        }

        return [
            'meta' => ['profile' => [Codes::profile(Codes::MESSAGES[$type]['profile'])]],
            'extension' => [
                ['url' => Codes::PROFILE.'extension-encounter', 'valueReference' => ['reference' => $ref['encounter']]],
                ['url' => Codes::PROFILE.'extension-episode', 'valueIdentifier' => ['system' => $this->base.'/identifiers/episode', 'value' => $visit->number]],
            ],
            'identifier' => [['system' => $this->base.'/identifiers/'.($priorauth ? 'priorauth' : 'claim'), 'value' => 'req_'.$visit->number]],
            'status' => 'active',
            'type' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/claim-type', 'code' => 'professional']]],
            'subType' => ['coding' => [['system' => Codes::system('claim-subtype'), 'code' => 'op']]],
            'use' => $priorauth ? 'preauthorization' : 'claim',
            'patient' => ['reference' => $ref['patient']],
            'created' => now()->toIso8601String(),
            'insurer' => ['reference' => $ref['insurer']],
            'provider' => ['reference' => $ref['provider']],
            'priority' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/processpriority', 'code' => 'normal']]],
            'payee' => ['type' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/payeetype', 'code' => 'provider']]]],
            'careTeam' => [['sequence' => 1, 'provider' => ['reference' => $ref['doctor']],
                'role' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/claimcareteamrole', 'code' => 'primary']]],
                'qualification' => ['coding' => [['system' => Codes::system('practice-codes'), 'code' => (string) self::practice($visit)]]]]],
            'supportingInfo' => $supporting,
            'diagnosis' => $diagnosis,
            'insurance' => [['sequence' => 1, 'focal' => true, 'coverage' => ['reference' => $ref['coverage']]]],
            'item' => $items,
            'total' => $this->money($total),
        ];
    }

    /** رمز البند ونظامه: الدواء برقم هيئة الغذاء والدواء، وغيره برمز SBS ونوعه (الخدمة افتراضًا) */
    public static function itemCoding(?Product $product): array
    {
        if (! $product) {
            return ['system' => Codes::system('services'), 'code' => ''];
        }
        if (self::isDrug($product)) {
            return ['system' => Codes::system(Codes::MEDICATION), 'code' => (string) $product->sfda_no];
        }

        return ['system' => Codes::system($product->nphies_type ?: 'services'), 'code' => (string) $product->sbs_code];
    }

    public static function isDrug(Product $product): bool
    {
        return ! $product->nphies_type && ($product->drug_ingredient || $product->sfda_no);
    }

    private function money(float $v): array
    {
        return ['value' => round($v, 2), 'currency' => 'SAR'];
    }
}
