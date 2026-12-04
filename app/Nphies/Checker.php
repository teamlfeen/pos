<?php

namespace App\Nphies;

use App\Models\MedicalVisit;

/**
 * التحقق قبل الإرسال إلى نفيس (TAS-3063): ما ينقص من البيانات بجمل عربية تدل على مكان إكماله،
 * ثم فحص بنية الحزمة المبنية (الحقول الإلزامية والإشارات بين الموارد وأنظمة الترميز).
 */
class Checker
{
    /** @return list<string> ما ينقص، فارغة = جاهزة */
    public function missing(MedicalVisit $visit, string $type, array $lines = []): array
    {
        $out = [];
        $nphies = $visit->establishment->settings['nphies'] ?? [];
        if (blank($nphies['license'] ?? null)) {
            $out[] = __('رقم ترخيص المنشأة في نفيس غير مسجل (إعداد المجمع الطبي ← التأمين).');
        }

        $policy = $visit->policy;
        if (! $policy) {
            $out[] = __('الزيارة بلا بطاقة تأمين.');
        } else {
            if (blank($policy->plan?->company?->payer_code)) {
                $out[] = __('رمز الدافع في نفيس غير مسجل لشركة «:name».', ['name' => $policy->plan?->company?->name]);
            }
            if (blank($policy->member_no)) {
                $out[] = __('رقم العضوية في بطاقة التأمين فارغ.');
            }
        }

        $party = $visit->party;
        if (blank($party->national_id)) {
            $out[] = __('رقم هوية المريض فارغ (ملف المريض).');
        } elseif (! Codes::idType($party->patientProfile?->id_type, $party->national_id)) {
            $out[] = __('حدد نوع هوية المريض (هوية وطنية أو إقامة أو جواز أو رقم حدود).');
        }
        if (! in_array($party->gender, ['male', 'female'], true)) {
            $out[] = __('جنس المريض غير محدد.');
        }
        if (! $party->birth_date) {
            $out[] = __('تاريخ ميلاد المريض فارغ.');
        }
        if ($type === 'eligibility') {
            return $out;
        }

        if (! $visit->doctor) {
            $out[] = __('الزيارة بلا طبيب.');
        } elseif (blank($visit->doctor->license_no)) {
            $out[] = __('رقم تصنيف الطبيب «:name» في هيئة التخصصات الصحية فارغ.', ['name' => $visit->doctor->name]);
        }
        if (! collect($visit->icd ?? [])->contains(fn ($d) => filled($d['code'] ?? null))) {
            $out[] = __('أضف تشخيصًا واحدًا على الأقل برمز ICD-10.');
        }

        $items = $type === 'priorauth' ? array_filter($lines, fn ($l) => ! empty($l['needs_approval'])) : $lines;
        if (! $items) {
            $out[] = $type === 'priorauth' ? __('لا بنود تحتاج موافقة مسبقة.') : __('الزيارة بلا خدمات.');
        }
        foreach ($items as $l) {
            $p = $l['product'] ?? null;
            if ($p && blank(Messages::itemCoding($p)['code'])) {
                $out[] = Messages::isDrug($p)
                    ? __('«:name»: رقم التسجيل في هيئة الغذاء والدواء فارغ (الأصناف ← بيانات الدواء).', ['name' => $l['name']])
                    : __('«:name»: رمز SBS فارغ (الأصناف ← الترميز لمنصة نفيس).', ['name' => $l['name']]);
            }
        }

        return $out;
    }

    /** @return list<string> أخطاء البنية (بالإنجليزية لأنها تخص المطور) */
    public function structure(array $bundle): array
    {
        $errors = [];
        if (($bundle['resourceType'] ?? null) !== 'Bundle' || ($bundle['type'] ?? null) !== 'message') {
            $errors[] = 'Bundle.type must be message';
        }
        $entries = $bundle['entry'] ?? [];
        $byRef = [];
        foreach ($entries as $i => $e) {
            $r = $e['resource'] ?? [];
            if (blank($e['fullUrl'] ?? null) || blank($r['resourceType'] ?? null) || blank($r['id'] ?? null)) {
                $errors[] = "entry[$i] needs fullUrl, resourceType and id";

                continue;
            }
            if (! str_ends_with($e['fullUrl'], $r['resourceType'].'/'.$r['id'])) {
                $errors[] = "entry[$i].fullUrl does not match its resource";
            }
            if (empty($r['meta']['profile'][0]) || ! str_starts_with($r['meta']['profile'][0], Codes::PROFILE)) {
                $errors[] = "{$r['resourceType']}.meta.profile is not an NPHIES profile";
            }
            $byRef[$r['resourceType'].'/'.$r['id']] = $r;
        }
        $header = $entries[0]['resource'] ?? [];
        if (($header['resourceType'] ?? null) !== 'MessageHeader') {
            $errors[] = 'the first entry must be MessageHeader';
        } else {
            $focus = $header['focus'][0]['reference'] ?? '';
            if (! collect($entries)->contains('fullUrl', $focus)) {
                $errors[] = 'MessageHeader.focus does not point to an entry';
            }
            foreach (['eventCoding.code', 'destination.0.receiver.identifier.value', 'sender.identifier.value', 'source.endpoint'] as $path) {
                if (blank(data_get($header, $path))) {
                    $errors[] = "MessageHeader.$path is required";
                }
            }
        }

        // كل إشارة reference داخل الموارد يجب أن تصل إلى مورد في الحزمة
        array_walk_recursive($bundle, function ($v, $k) use (&$errors, $byRef) {
            if ($k === 'reference' && ! str_starts_with((string) $v, 'http') && ! isset($byRef[$v])) {
                $errors[] = "unresolved reference $v";
            }
        });

        foreach ($byRef as $r) {
            if ($r['resourceType'] === 'Claim') {
                foreach (['use', 'patient', 'insurer', 'provider', 'insurance', 'item', 'total', 'careTeam', 'diagnosis'] as $f) {
                    if (empty($r[$f])) {
                        $errors[] = "Claim.$f is required";
                    }
                }
                foreach ($r['item'] ?? [] as $n => $item) {
                    if (blank($item['productOrService']['coding'][0]['code'] ?? null)) {
                        $errors[] = 'Claim.item['.($n + 1).'].productOrService code is required';
                    }
                }
            }
            if ($r['resourceType'] === 'CoverageEligibilityRequest') {
                foreach (['purpose', 'patient', 'insurer', 'provider', 'insurance'] as $f) {
                    if (empty($r[$f])) {
                        $errors[] = "CoverageEligibilityRequest.$f is required";
                    }
                }
            }
            if ($r['resourceType'] === 'Patient' && blank($r['identifier'][0]['value'] ?? null)) {
                $errors[] = 'Patient.identifier is required';
            }
        }

        return array_values(array_unique($errors));
    }
}
