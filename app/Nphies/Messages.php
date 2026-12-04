<?php

namespace App\Nphies;

use App\Models\MedicalVisit;
use Illuminate\Support\Str;

/**
 * يبني رسائل نفيس (TAS-3063) من الزيارة: حزمة FHIR من نوع message، أولها MessageHeader ثم المورد الأساسي
 * (CoverageEligibilityRequest أو Claim بنوع preauthorization أو claim) والموارد التي يشير إليها: المريض والتغطية والمنشأة والدافع والطبيب.
 * البناء لا يتحقق؛ التحقق في Checker قبل الإرسال.
 */
class Messages
{
    private string $base;

    private array $ids = [];

    public function __construct()
    {
        $this->base = rtrim((string) config('app.url'), '/').'/fhir/';
    }

    /**
     * @param  list<array>  $lines  من Medical::visitLines
     * @param  array|null  $split  من Medical::split (حصة المريض لكل بند في المطالبة)
     */
    public function build(MedicalVisit $visit, string $type, array $lines = [], ?array $split = null): array
    {
        $meta = Codes::MESSAGES[$type] ?? throw new \InvalidArgumentException("Unknown NPHIES message: $type");
        $this->ids = [];
        $est = $visit->establishment;
        $nphies = $est->settings['nphies'] ?? [];
        $company = $visit->policy?->plan?->company;

        $provider = $this->entry('Organization', [
            'meta' => ['profile' => [Codes::profile('provider-organization')]],
            'identifier' => [['system' => Codes::PROVIDER_LICENSE, 'value' => (string) ($nphies['license'] ?? '')]],
            'active' => true,
            'type' => [['coding' => [['system' => Codes::system('organization-type'), 'code' => 'prov']]]],
            'name' => $est->name,
        ]);
        $insurer = $this->entry('Organization', [
            'meta' => ['profile' => [Codes::profile('insurer-organization')]],
            'identifier' => [['system' => Codes::PAYER_LICENSE, 'value' => (string) $company?->payer_code]],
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
                'identifier' => [['system' => $this->base.'eligibility', 'value' => $visit->number]],
                'status' => 'active',
                'priority' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/processpriority', 'code' => 'normal']]],
                'purpose' => ['benefits', 'validation'],
                'patient' => ['reference' => $patient['ref']],
                'servicedDate' => $visit->created_at->toDateString(),
                'created' => now()->toIso8601String(),
                'provider' => ['reference' => $provider['ref']],
                'insurer' => ['reference' => $insurer['ref']],
                'insurance' => [['coverage' => ['reference' => $coverage['ref']]]],
            ]);
        } else {
            $doctor = $this->entry('Practitioner', $this->practitioner($visit));
            $entries[] = $doctor;
            $focus = $this->entry('Claim', $this->claim($visit, $type, $lines, $split, $patient['ref'], $coverage['ref'], $provider['ref'], $insurer['ref'], $doctor['ref']));
        }

        $header = $this->entry('MessageHeader', [
            'meta' => ['profile' => [Codes::profile('message-header')]],
            'eventCoding' => ['system' => Codes::system('ksa-message-events'), 'code' => $meta['event']],
            'destination' => [[
                'endpoint' => Codes::PAYER_LICENSE.'/'.$company?->payer_code,
                'receiver' => ['type' => 'Organization', 'identifier' => ['system' => Codes::PAYER_LICENSE, 'value' => (string) $company?->payer_code]],
            ]],
            'sender' => ['type' => 'Organization', 'identifier' => ['system' => Codes::PROVIDER_LICENSE, 'value' => (string) ($nphies['license'] ?? '')]],
            'source' => ['endpoint' => rtrim((string) config('app.url'), '/')],
            'focus' => [['reference' => $focus['url']]],
        ]);

        return [
            'resourceType' => 'Bundle',
            'id' => (string) Str::uuid(),
            'meta' => ['profile' => [Codes::profile('bundle')]],
            'type' => 'message',
            'timestamp' => now()->toIso8601String(),
            'entry' => array_map(fn ($e) => ['fullUrl' => $e['url'], 'resource' => $e['resource']], [$header, $focus, ...$entries]),
        ];
    }

    /** مورد بمعرّف جديد ورابطه الكامل */
    private function entry(string $type, array $resource): array
    {
        $id = (string) Str::uuid();

        return ['url' => $this->base.$type.'/'.$id, 'ref' => $type.'/'.$id, 'resource' => ['resourceType' => $type, 'id' => $id] + $resource];
    }

    private function patient(MedicalVisit $visit): array
    {
        $party = $visit->party;
        $profile = $party->patientProfile;
        $idType = Codes::idType($profile?->id_type, $party->national_id);
        $id = $idType ? Codes::IDENTIFIERS[$idType] : null;
        $names = preg_split('/\s+/u', trim((string) $party->name)) ?: [];
        $gender = in_array($party->gender, ['male', 'female'], true) ? $party->gender : 'unknown';

        return array_filter([
            'meta' => ['profile' => [Codes::profile('patient')]],
            'identifier' => [array_filter([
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
            'birthDate' => $party->birth_date ? \Illuminate\Support\Carbon::parse($party->birth_date)->toDateString() : null,
        ], fn ($v) => $v !== null);
    }

    private function coverage(MedicalVisit $visit, string $patient, string $insurer): array
    {
        $policy = $visit->policy;
        $plan = $policy?->plan;

        return array_filter([
            'meta' => ['profile' => [Codes::profile('coverage')]],
            'identifier' => [['system' => 'http://nphies.sa/identifier/memberid', 'value' => (string) $policy?->member_no]],
            'status' => 'active',
            'type' => ['coding' => [['system' => Codes::system('coverage-type'), 'code' => 'EHCPOL', 'display' => 'extended healthcare']]],
            'policyHolder' => ['reference' => $patient],
            'subscriber' => ['reference' => $patient],
            'beneficiary' => ['reference' => $patient],
            'relationship' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/subscriber-relationship', 'code' => 'self']]],
            'period' => $policy?->expires_on ? ['end' => $policy->expires_on->toDateString()] : null,
            'payor' => [['reference' => $insurer]],
            'class' => $plan ? [array_filter([
                'type' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/coverage-class', 'code' => 'plan']]],
                'value' => $policy->policy_no ?: $plan->name,
                'name' => $plan->name,
            ])] : null,
            'network' => $plan?->network,
        ], fn ($v) => $v !== null);
    }

    private function practitioner(MedicalVisit $visit): array
    {
        $doctor = $visit->doctor;

        return [
            'meta' => ['profile' => [Codes::profile('practitioner')]],
            'identifier' => [['type' => ['coding' => [['system' => Codes::V2_0203, 'code' => 'MD']]], 'system' => Codes::PRACTITIONER_LICENSE, 'value' => (string) $doctor?->license_no]],
            'active' => true,
            'name' => [['use' => 'official', 'text' => $doctor?->title_en ?: $doctor?->name]],
        ];
    }

    private function claim(MedicalVisit $visit, string $type, array $lines, ?array $split, string $patient, string $coverage, string $provider, string $insurer, string $doctor): array
    {
        $priorauth = $type === 'priorauth';
        if ($priorauth) {
            $lines = array_filter($lines, fn ($l) => ! empty($l['needs_approval'])); // المفاتيح تبقى لتطابق بنود التقسيم
        }
        $date = $visit->created_at->toDateString();
        $icd = collect($visit->icd ?? [])->filter(fn ($d) => filled($d['code'] ?? null))->values();
        $diagnosis = $icd->map(fn ($d, $i) => [
            'sequence' => $i + 1,
            'diagnosisCodeableConcept' => ['coding' => [array_filter(['system' => Codes::ICD10, 'code' => strtoupper($d['code']), 'display' => $d['name'] ?? null])]],
            'type' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/ex-diagnosistype', 'code' => $i === 0 ? 'principal' : 'secondary']]]],
        ])->all();

        $covered = (float) ($split['covered'] ?? 0);
        $copay = (float) ($split['copay'] ?? 0);
        $total = 0.0;
        $items = [];
        foreach (array_values($lines) as $i => $l) {
            $amount = round((float) $l['amount'], 2);
            $vat = round((float) ($l['vat'] ?? 0), 2);
            $qty = (float) ($l['quantity'] ?? 1) ?: 1;
            // حصة المريض في البند: غير المغطى منه، ونصيبه من نسبة التحمل بقدر تغطيته
            $cover = (float) ($split['lines'][array_keys($lines)[$i]]['covered'] ?? $amount);
            $share = round($amount - $cover + ($covered > 0 ? $copay * $cover / $covered : 0), 2);
            $total += $amount;
            $items[] = [
                'extension' => [
                    ['url' => Codes::PROFILE.'extension-package', 'valueBoolean' => false],
                    ['url' => Codes::PROFILE.'extension-tax', 'valueMoney' => $this->money($vat)],
                    ['url' => Codes::PROFILE.'extension-patient-share', 'valueMoney' => $this->money($priorauth ? 0 : $share)],
                ],
                'sequence' => $i + 1,
                'careTeamSequence' => [1],
                'diagnosisSequence' => $diagnosis ? range(1, count($diagnosis)) : [],
                'productOrService' => ['coding' => [array_filter(self::itemCoding($l['product'] ?? null) + ['display' => $l['name'] ?? null])]],
                'servicedDate' => $date,
                'quantity' => ['value' => $qty],
                'unitPrice' => $this->money(($amount - $vat) / $qty),
                'net' => $this->money($amount),
            ];
        }

        return array_filter([
            'meta' => ['profile' => [Codes::profile(Codes::MESSAGES[$type]['profile'])]],
            'extension' => array_values(array_filter([
                ['url' => Codes::PROFILE.'extension-episode', 'valueIdentifier' => ['system' => $this->base.'episode', 'value' => $visit->number]],
                $priorauth ? null : ['url' => Codes::PROFILE.'extension-accountingPeriod', 'valueDate' => $visit->created_at->format('Y-m').'-01'],
            ])),
            'identifier' => [['system' => $this->base.($priorauth ? 'priorauth' : 'claim'), 'value' => $visit->number]],
            'status' => 'active',
            'type' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/claim-type', 'code' => 'professional']]],
            'subType' => ['coding' => [['system' => Codes::system('claim-subtype'), 'code' => 'op']]],
            'use' => $priorauth ? 'preauthorization' : 'claim',
            'patient' => ['reference' => $patient],
            'created' => now()->toIso8601String(),
            'insurer' => ['reference' => $insurer],
            'provider' => ['reference' => $provider],
            'priority' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/processpriority', 'code' => 'normal']]],
            'payee' => ['type' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/payeetype', 'code' => 'provider']]]],
            'careTeam' => [['sequence' => 1, 'provider' => ['reference' => $doctor],
                'role' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/claimcareteamrole', 'code' => 'primary']]]]],
            'supportingInfo' => $visit->complaint ? [['sequence' => 1,
                'category' => ['coding' => [['system' => Codes::system('claim-information-category'), 'code' => 'chief-complaint']]],
                'code' => ['text' => $visit->complaint]]] : null,
            'diagnosis' => $diagnosis,
            'insurance' => [['sequence' => 1, 'focal' => true, 'coverage' => ['reference' => $coverage]]],
            'item' => $items,
            'total' => $this->money($total),
        ], fn ($v) => $v !== null);
    }

    /** رمز البند ونظامه: الدواء برقم هيئة الغذاء والدواء، وغيره برمز SBS ونوعه (الخدمة افتراضًا) */
    public static function itemCoding(?\App\Models\Product $product): array
    {
        if (! $product) {
            return ['system' => Codes::system('services'), 'code' => ''];
        }
        if (self::isDrug($product)) {
            return ['system' => Codes::system(Codes::MEDICATION), 'code' => (string) $product->sfda_no];
        }

        return ['system' => Codes::system($product->nphies_type ?: 'services'), 'code' => (string) $product->sbs_code];
    }

    public static function isDrug(\App\Models\Product $product): bool
    {
        return ! $product->nphies_type && ($product->drug_ingredient || $product->sfda_no);
    }

    private function money(float $v): array
    {
        return ['value' => round($v, 2), 'currency' => 'SAR'];
    }
}
