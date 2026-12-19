<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Establishment;
use App\Models\Location;

/**
 * محلات الخياطة: قوالب القطع (حقول المقاسات بالسنتيمتر وخيارات التفصيل) وتشغيلها في أوامر الشغل بنوع «خياطة».
 * القوالب الافتراضية هنا، وما يعدّله التاجر في settings.tailoring.templates يحل محلها كاملة.
 * المقاسات تُحفظ باسم الحقل ({اسم المقاس: القيمة})، فتغيير القالب لا يضيّع المقاسات القديمة.
 */
class Tailoring
{
    public const TEMPLATES = [
        'thobe' => ['label' => 'ثوب رجالي',
            'fields' => ['الطول', 'الكتف', 'طول الكم', 'الرقبة', 'الصدر', 'الخصر', 'الحوض', 'الزند', 'الكبك', 'وسع الذيل'],
            'styles' => ['الياقة' => ['سعودي', 'قلابة', 'صيني', 'مفتوحة'], 'الكبك' => ['عادي', 'كبك بزر', 'كبك كفلينك'],
                'الجيوب' => ['جيب صدر وجيبان جانبيان', 'جيبان جانبيان', 'جيب صدر وجيب جوال', 'بلا جيوب'], 'الأزرار' => ['ظاهرة', 'مخفية', 'كبسون']]],
        'shirt' => ['label' => 'قميص',
            'fields' => ['الطول', 'الكتف', 'الرقبة', 'الصدر', 'الخصر', 'الحوض', 'طول الكم', 'الكبك'],
            'styles' => ['الياقة' => ['كلاسيكية', 'بأزرار', 'ماندرين'], 'الكم' => ['طويل', 'قصير'], 'القصة' => ['عادية', 'ضيقة', 'واسعة']]],
        'trousers' => ['label' => 'سروال / بنطلون',
            'fields' => ['الخصر', 'الحوض', 'الطول', 'طول الداخل', 'الفخذ', 'الركبة', 'فتحة الرجل'],
            'styles' => ['الخصر' => ['مطاط', 'حزام وأزرار', 'رباط'], 'القصة' => ['عادية', 'ضيقة', 'واسعة']]],
        'abaya' => ['label' => 'عباية',
            'fields' => ['الطول', 'الكتف', 'الصدر', 'الخصر', 'الحوض', 'طول الكم', 'وسع الكم', 'وسع الذيل'],
            'styles' => ['القصة' => ['مستقيمة', 'كلوش', 'فراشة', 'كيمونو'], 'الفتحة' => ['أمامية بأزرار', 'مغلقة', 'سحاب'], 'الكم' => ['واسع', 'ضيق', 'بكسرة']]],
        'dress' => ['label' => 'فستان',
            'fields' => ['الصدر', 'تحت الصدر', 'الخصر', 'الحوض', 'الكتف', 'الطول', 'طول الكم', 'الزند', 'طول الظهر'],
            'styles' => ['فتحة الرقبة' => ['دائرية', 'على شكل V', 'مربعة', 'عالية'], 'الكم' => ['طويل', 'نصف كم', 'بلا أكمام'], 'القصة' => ['مستقيمة', 'منفوشة', 'حورية']]],
        'jacket' => ['label' => 'جاكيت / بشت',
            'fields' => ['الطول', 'الكتف', 'الصدر', 'الخصر', 'طول الكم', 'عرض الظهر'],
            'styles' => ['البطانة' => ['مبطّن', 'بلا بطانة'], 'الأزرار' => ['زر واحد', 'زران', 'صفان']]],
    ];

    /** حدود القيم بالسنتيمتر */
    public const MAX_CM = 400;

    /** الحد الأعلى للقوالب والحقول والخيارات */
    public const LIMITS = ['templates' => 20, 'fields' => 30, 'styles' => 12, 'options' => 15];

    /** أنشطة دليل الأنشطة التي يُشغَّل لها دعم الخياطة */
    public const KINDS = ['tailoring'];

    /** قوالب المنشأة (ما عدّله التاجر، وإلا الافتراضية) */
    public static function templates(?Establishment $est): array
    {
        $saved = $est?->settings['tailoring']['templates'] ?? null;
        if (! is_array($saved) || ! $saved) {
            return self::TEMPLATES;
        }
        // محفوظة قائمةً (MySQL يعيد ترتيب مفاتيح كائنات JSON)، وتُقرأ بصيغة {مفتاح: القالب}
        $out = [];
        foreach ($saved as $t) {
            $out[$t['key']] = ['label' => $t['label'], 'fields' => $t['fields'],
                'styles' => collect($t['styles'] ?? [])->mapWithKeys(fn ($s) => [$s['name'] => $s['options']])->all()];
        }

        return $out;
    }

    /** للحفظ في الإعدادات: قائمة مرتبة بلا كائنات تتغير مفاتيحها */
    public static function forStorage(array $templates): array
    {
        return array_values(array_map(fn ($t, $k) => ['key' => (string) $k, 'label' => $t['label'], 'fields' => array_values($t['fields']),
            'styles' => array_values(array_map(fn ($o, $n) => ['name' => (string) $n, 'options' => array_values($o)], $t['styles'] ?? [], array_keys($t['styles'] ?? [])))], $templates, array_keys($templates)));
    }

    /** يعمل لمنشأة فيها إضافة الورشة، ونشاطها خياطة أو لها مشغل خياطة */
    public static function on(?Establishment $est): bool
    {
        if (! $est || ! Addons::on($est, 'workshop')) {
            return false;
        }

        return in_array($est->business_kind, self::KINDS, true)
            || Activity::where('establishment_id', $est->id)->where('is_active', true)->whereIn('kind', self::KINDS)->exists()
            || Location::where('type', 'service_center')->where('service_kind', 'tailoring')->whereHas('branch', fn ($b) => $b->where('establishment_id', $est->id))->exists();
    }

    /**
     * قوالب من نموذج الإعداد: لكل قالب اسم، والحقول سطر لكل مقاس، والتفصيلات سطر لكل خيار بصيغة «الياقة: سعودي، قلابة».
     *
     * @param  list<array{label?: string, fields?: string, styles?: string}>  $rows
     */
    public static function parseTemplates(array $rows): array
    {
        $out = [];
        foreach (array_slice($rows, 0, self::LIMITS['templates']) as $i => $r) {
            $label = mb_substr(trim((string) ($r['label'] ?? '')), 0, 60);
            $fields = self::lines((string) ($r['fields'] ?? ''), self::LIMITS['fields']);
            if ($label === '' || ! $fields) {
                continue;
            }
            $styles = [];
            foreach (self::lines((string) ($r['styles'] ?? ''), self::LIMITS['styles']) as $line) {
                [$name, $opts] = array_pad(preg_split('/\s*[:：]\s*/u', $line, 2), 2, '');
                $name = mb_substr(trim($name), 0, 40);
                $options = collect(preg_split('/\s*[،,]\s*/u', (string) $opts))->map(fn ($o) => mb_substr(trim($o), 0, 40))->filter()->unique()->take(self::LIMITS['options'])->values()->all();
                if ($name !== '' && $options) {
                    $styles[$name] = $options;
                }
            }
            $key = preg_match('/^[a-z0-9_]{1,40}$/', (string) ($r['key'] ?? '')) ? $r['key'] : 't'.($i + 1);
            $out[isset($out[$key]) ? 't'.($i + 1).'_'.count($out) : $key] = ['label' => $label, 'fields' => $fields, 'styles' => $styles];
        }

        return $out;
    }

    /** القالب بصيغة نموذج الإعداد (للتعديل) */
    public static function toForm(array $templates): array
    {
        return array_values(array_map(fn ($t, $k) => [
            'key' => $k, 'label' => $t['label'], 'fields' => implode("\n", $t['fields']),
            'styles' => implode("\n", array_map(fn ($o, $n) => $n.': '.implode('، ', $o), $t['styles'] ?? [], array_keys($t['styles'] ?? []))),
        ], $templates, array_keys($templates)));
    }

    /** المقاسات المدخلة: الأرقام الصحيحة فقط (0–400 سم، بنصف سنتيمتر)، والحقول بلا قيمة تُحذف */
    public static function measures(array $in): array
    {
        $out = [];
        foreach (array_slice($in, 0, 40, true) as $name => $v) {
            $name = mb_substr(trim((string) $name), 0, 40);
            $v = is_string($v) ? str_replace(['٫', ','], '.', strtr(trim($v), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])) : $v;
            if ($name !== '' && is_numeric($v) && (float) $v > 0) {
                $out[$name] = round(min(self::MAX_CM, (float) $v) * 2) / 2;
            }
        }

        return $out;
    }

    /**
     * ترتيب العرض حسب القالب (MySQL يعيد ترتيب مفاتيح JSON): حقوله أولًا بترتيبها، ثم ما ليس فيه.
     * $part = 'fields' للمقاسات أو 'styles' للتفصيلات
     */
    public static function ordered(array $values, ?string $template, ?Establishment $est, string $part = 'fields'): array
    {
        $t = self::templates($est)[$template ?? ''] ?? null;
        $order = $t ? ($part === 'styles' ? array_keys($t['styles'] ?? []) : $t['fields']) : [];
        $rank = array_flip($order);
        uksort($values, fn ($a, $b) => ($rank[$a] ?? PHP_INT_MAX) <=> ($rank[$b] ?? PHP_INT_MAX));

        return $values;
    }

    /** قيمة للعرض: 52 أو 52.5 */
    public static function cm(float|int|string|null $v): string
    {
        return $v === null || $v === '' ? '—' : rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
    }

    private static function lines(string $text, int $max): array
    {
        return collect(preg_split('/\r\n|\r|\n/', $text))->map(fn ($l) => mb_substr(trim($l), 0, 120))->filter()->unique()->take($max)->values()->all();
    }
}
