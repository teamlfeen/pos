<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\Party;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * بيانات هوية المستأجر في عقد الإيجار (TAS-3005). يحدد التاجر لكل حقل أساسي: مخفي أو اختياري أو مطلوب،
 * ويضيف حقوله الخاصة (نص أو رقم أو تاريخ أو اختيار). القيم تُحفظ في ملف العميل (رقم الهوية وتاريخ الميلاد
 * في عمودَيهما، والباقي في parties.identity)، ونسختها وقت العقد في rental_contracts.identity للطباعة.
 */
class RentalIdentity
{
    public const MODES = ['hidden' => 'مخفي', 'optional' => 'اختياري', 'required' => 'مطلوب'];

    public const TYPES = ['text' => 'نص', 'number' => 'رقم', 'date' => 'تاريخ', 'select' => 'اختيار من قائمة'];

    public const ID_TYPES = ['national' => 'هوية وطنية', 'iqama' => 'إقامة', 'gcc' => 'هوية خليجية', 'passport' => 'جواز سفر'];

    /** الحقول الأساسية بترتيب العرض: [الاسم، النوع، الحالة الافتراضية] */
    public const BUILTIN = [
        'id_type' => ['نوع الهوية', 'select', 'optional'],
        'national_id' => ['رقم الهوية أو الإقامة', 'text', 'optional'],
        'id_version' => ['رقم النسخة', 'number', 'hidden'],
        'id_expiry' => ['تاريخ انتهاء الهوية', 'date', 'optional'],
        'birth_date' => ['تاريخ الميلاد', 'date', 'hidden'],
        'nationality' => ['الجنسية', 'text', 'hidden'],
        'address' => ['العنوان', 'text', 'optional'],
        'license' => ['رقم رخصة القيادة', 'text', 'hidden'],
    ];

    /** أكثر عدد للحقول الخاصة */
    public const MAX_CUSTOM = 10;

    /** الإعداد المحفوظ: {fields: {key: mode}, custom: [{key, label, label_en, type, mode, options}]} */
    public static function settings(?Establishment $est): array
    {
        $s = (array) ($est?->settings['rental']['identity'] ?? []);

        return ['fields' => (array) ($s['fields'] ?? []), 'custom' => array_values((array) ($s['custom'] ?? []))];
    }

    /**
     * كل الحقول بترتيبها وحالتها (الأساسية ثم الخاصة).
     *
     * @return list<array{key: string, label: string, label_en: ?string, type: string, mode: string, options: list<string>, builtin: bool}>
     */
    public static function fields(?Establishment $est): array
    {
        $s = self::settings($est);
        $out = [];
        foreach (self::BUILTIN as $key => [$label, $type, $mode]) {
            $m = $s['fields'][$key] ?? $mode;
            $out[] = ['key' => $key, 'label' => $label, 'label_en' => null, 'type' => $type, 'mode' => isset(self::MODES[$m]) ? $m : $mode,
                'options' => $key === 'id_type' ? array_values(self::ID_TYPES) : [], 'builtin' => true];
        }
        foreach (array_slice($s['custom'], 0, self::MAX_CUSTOM) as $c) {
            if (empty($c['key']) || empty($c['label'])) {
                continue;
            }
            $out[] = ['key' => $c['key'], 'label' => $c['label'], 'label_en' => $c['label_en'] ?? null, 'type' => isset(self::TYPES[$c['type'] ?? '']) ? $c['type'] : 'text',
                'mode' => isset(self::MODES[$c['mode'] ?? '']) ? $c['mode'] : 'optional', 'options' => array_values((array) ($c['options'] ?? [])), 'builtin' => false];
        }

        return $out;
    }

    /** الحقول الظاهرة في العقد بأسمائها بلغة العرض (للنوافذ والمنيو) */
    public static function visible(?Establishment $est): array
    {
        $en = app()->getLocale() === 'en';

        return array_values(array_map(fn ($f) => ['key' => $f['key'], 'label' => self::label($f, $en), 'type' => $f['type'], 'required' => $f['mode'] === 'required',
            'options' => $f['key'] === 'id_type' ? array_map(fn ($o) => __($o), $f['options']) : $f['options'], 'values' => $f['options']],
            array_filter(self::fields($est), fn ($f) => $f['mode'] !== 'hidden')));
    }

    public static function label(array $f, bool $en): string
    {
        return $f['builtin'] ? __($f['label']) : ($en && ! empty($f['label_en']) ? $f['label_en'] : $f['label']);
    }

    /** يحفظ إعداد التاجر من نموذج الإعدادات بعد تنظيفه */
    public static function clean(array $modes, array $custom): array
    {
        $fields = [];
        foreach (self::BUILTIN as $key => $_) {
            if (isset($modes[$key], self::MODES[$modes[$key]])) {
                $fields[$key] = $modes[$key];
            }
        }
        $out = [];
        foreach (array_slice($custom, 0, self::MAX_CUSTOM) as $c) {
            $label = trim((string) ($c['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $type = isset(self::TYPES[$c['type'] ?? '']) ? $c['type'] : 'text';
            $options = $type === 'select' ? collect(preg_split('/[\r\n،,]+/u', (string) ($c['options'] ?? '')))->map(fn ($o) => mb_substr(trim($o), 0, 60))->filter()->unique()->take(20)->values()->all() : [];
            if ($type === 'select' && ! $options) {
                throw ValidationException::withMessages(['identity_custom' => __('اكتب خيارات الحقل «:label» مفصولة بفاصلة.', ['label' => $label])]);
            }
            $key = preg_match('/^c[a-z0-9]{6}$/', (string) ($c['key'] ?? '')) ? $c['key'] : 'c'.Str::lower(Str::random(6));
            $out[] = ['key' => $key, 'label' => mb_substr($label, 0, 60), 'label_en' => mb_substr(trim((string) ($c['label_en'] ?? '')), 0, 60) ?: null,
                'type' => $type, 'mode' => isset(self::MODES[$c['mode'] ?? '']) ? $c['mode'] : 'optional', 'options' => $options];
        }

        return ['fields' => $fields, 'custom' => $out];
    }

    /** القيم المحفوظة في ملف العميل: key => value */
    public static function values(?Party $party): array
    {
        if (! $party) {
            return [];
        }

        return array_filter(['national_id' => $party->national_id, 'birth_date' => $party->birth_date?->toDateString()] + (array) $party->identity, fn ($v) => $v !== null && $v !== '');
    }

    /**
     * يدمج ما أُدخل مع المحفوظ في ملف العميل، ويتحقق من المطلوب والصيغ، ويحفظه في الملف، ويُرجع نسخة العقد.
     * $enforce = false: يحفظ ما أُدخل بلا إلزام بالمطلوب (طلب المنيو قبل مراجعة الكاشير).
     *
     * @return list<array{key: string, label: string, label_en: ?string, value: string}>
     */
    public static function apply(Establishment $est, Party $party, ?array $input, bool $enforce = true): array
    {
        $fields = array_filter(self::fields($est), fn ($f) => $f['mode'] !== 'hidden');
        $values = self::values($party);
        $errors = [];
        foreach ($fields as $f) {
            $k = $f['key'];
            if ($input !== null && array_key_exists($k, $input)) {
                $v = is_scalar($input[$k]) ? trim((string) $input[$k]) : '';
                if ($v === '') {
                    unset($values[$k]);
                } else {
                    $values[$k] = mb_substr($v, 0, 150);
                }
            }
            $v = $values[$k] ?? null;
            $name = self::label($f, false);
            if ($v === null) {
                if ($enforce && $f['mode'] === 'required') {
                    $errors["identity.$k"] = __('أدخل :field للمستأجر.', ['field' => __($name)]);
                }

                continue;
            }
            $bad = match ($f['type']) {
                'date' => ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || ! strtotime($v),
                'number' => ! preg_match('/^\d{1,20}$/', $v),
                'select' => ! in_array($v, $f['options'], true) && ! in_array($v, array_map(fn ($o) => __($o), $f['options']), true),
                default => false,
            };
            if ($k === 'national_id' && ! preg_match('/^[A-Za-z0-9]{5,20}$/', $v)) {
                $bad = true;
            }
            if ($bad) {
                $errors["identity.$k"] = __('قيمة «:field» غير صحيحة.', ['field' => __($name)]);
            } elseif ($k === 'id_expiry' && $enforce && Carbon::parse($v)->endOfDay()->isPast()) {
                $errors["identity.$k"] = __('هوية المستأجر منتهية في :date. حدّث بياناته.', ['date' => $v]);
            } elseif ($k === 'birth_date' && Carbon::parse($v)->isFuture()) {
                $errors["identity.$k"] = __('قيمة «:field» غير صحيحة.', ['field' => __($name)]);
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        // الخيار المترجم يُحفظ بقيمته العربية
        foreach ($fields as $f) {
            if ($f['type'] === 'select' && isset($values[$f['key']]) && ! in_array($values[$f['key']], $f['options'], true)) {
                $i = array_search($values[$f['key']], array_map(fn ($o) => __($o), $f['options']), true);
                $values[$f['key']] = $i === false ? $values[$f['key']] : $f['options'][$i];
            }
        }
        if ($input !== null) {
            $party->national_id = $values['national_id'] ?? null;
            $party->birth_date = $values['birth_date'] ?? null;
            $party->identity = array_diff_key($values, ['national_id' => 1, 'birth_date' => 1]) ?: null;
            $party->save();
        }

        return array_values(array_filter(array_map(fn ($f) => isset($values[$f['key']]) ? ['key' => $f['key'], 'label' => $f['label'], 'label_en' => $f['label_en'], 'value' => $values[$f['key']]] : null, $fields)));
    }

    /** اسم الحقل في نسخة العقد بلغة العرض */
    public static function snapLabel(array $row): string
    {
        return app()->getLocale() === 'en' ? ($row['label_en'] ?: __($row['label'])) : $row['label'];
    }

    /** قيمة نسخة العقد بلغة العرض (الخيارات الأساسية تُترجم) */
    public static function snapValue(array $row): string
    {
        return $row['key'] === 'id_type' ? __($row['value']) : (string) $row['value'];
    }
}
