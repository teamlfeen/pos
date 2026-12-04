<?php

namespace App\Nphies;

/**
 * روابط ملفات التعريف وأنظمة الترميز في منصة نفيس (TAS-3063، دليل التكامل https://portal.nphies.sa/ig/ — FHIR R4.0.1).
 * كل رابط في مكان واحد ليُصحَّح هنا إن تغيّر الدليل.
 */
final class Codes
{
    public const FHIR_VERSION = '1.0.0';

    public const PROFILE = 'http://nphies.sa/fhir/ksa/nphies-fs/StructureDefinition/';

    public const TERMINOLOGY = 'http://nphies.sa/terminology/CodeSystem/';

    public const PROVIDER_LICENSE = 'http://nphies.sa/license/provider-license';

    public const PAYER_LICENSE = 'http://nphies.sa/license/payer-license';

    public const PRACTITIONER_LICENSE = 'http://nphies.sa/license/practitioner-license';

    public const ICD10 = 'http://hl7.org/fhir/sid/icd-10-am';

    public const V2_0203 = 'http://terminology.hl7.org/CodeSystem/v2-0203';

    /** أنواع الرسائل: حدث MessageHeader، وملف تعريف المورد الأساسي */
    public const MESSAGES = [
        'eligibility' => ['event' => 'eligibility-request', 'profile' => 'eligibility-request', 'label' => 'التحقق من الأهلية'],
        'priorauth' => ['event' => 'priorauth-request', 'profile' => 'professional-priorauth', 'label' => 'طلب موافقة مسبقة'],
        'claim' => ['event' => 'claim-request', 'profile' => 'professional-claim', 'label' => 'مطالبة'],
    ];

    /** نوع البند في نفيس ونظام ترميزه (الأدوية برقم هيئة الغذاء والدواء) */
    public const ITEM_TYPES = [
        'services' => 'خدمة طبية', 'procedures' => 'إجراء طبي', 'laboratory' => 'فحص مختبر', 'imaging' => 'أشعة',
        'medical-devices' => 'جهاز أو مستلزم طبي', 'oral-health-op' => 'خدمة أسنان',
    ];

    public const MEDICATION = 'medication-codes';

    /** نوع الهوية في ملف المريض ← نظام المعرّف ونوعه في نفيس */
    public const IDENTIFIERS = [
        'national' => ['system' => 'http://nphies.sa/identifier/nationalid', 'type' => 'NI'],
        'iqama' => ['system' => 'http://nphies.sa/identifier/iqama', 'type' => 'PRC'],
        'passport' => ['system' => 'http://nphies.sa/identifier/passportnumber', 'type' => 'PPN'],
        'border' => ['system' => 'http://nphies.sa/identifier/border', 'type' => 'BN'],
    ];

    public static function profile(string $name): string
    {
        return self::PROFILE.$name.'|'.self::FHIR_VERSION;
    }

    public static function system(string $name): string
    {
        return self::TERMINOLOGY.$name;
    }

    /** نوع الهوية من الرقم إن لم يُحدَّد: 1 هوية وطنية، و2 إقامة */
    public static function idType(?string $type, ?string $number): ?string
    {
        if ($type && isset(self::IDENTIFIERS[$type])) {
            return $type;
        }

        return match (true) {
            (bool) preg_match('/^1\d{9}$/', (string) $number) => 'national',
            (bool) preg_match('/^2\d{9}$/', (string) $number) => 'iqama',
            default => null,
        };
    }
}
