<?php

namespace App\Support;

use App\Models\Establishment;

/**
 * قوالب خيارات المتغيرات حسب النشاط (TAS-2872): مقاسات الملابس والأحذية والأطفال، وسعة الإلكترونيات، وحجم العطور،
 * ووزن الأغذية، وأبعاد الأثاث — ولكل قالب ملابس أو أحذية جدول مقاسات جاهز (بالسنتيمتر) يعدّله التاجر.
 * وترتيب القيم القياسي (XS قبل S قبل M…، والأرقام والسعات والأوزان والأعمار من الأصغر) في التوليد والفلاتر وصفحة المنتج.
 */
class OptionPresets
{
    /** key => [label, sectors (ActivityCatalog), kinds (أنشطة بعينها), options [[name, values]], guide] */
    public const PRESETS = [
        'clothing' => ['label' => 'ملابس (XS–3XL)', 'sectors' => ['fashion', 'sports'], 'kinds' => [], 'guide' => 'tops',
            'options' => [['اللون', ['أسود', 'أبيض', 'كحلي', 'رمادي']], ['المقاس', ['XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL']]]],
        'clothing_numeric' => ['label' => 'ملابس بالمقاس الرقمي', 'sectors' => ['fashion'], 'kinds' => [], 'guide' => 'numeric',
            'options' => [['اللون', ['أسود', 'أبيض', 'كحلي']], ['المقاس', ['36', '38', '40', '42', '44', '46', '48', '50']]]],
        'thobe' => ['label' => 'ثياب (بالطول)', 'sectors' => [], 'kinds' => ['menswear', 'tailoring', 'clothing', 'fabrics'], 'guide' => 'thobe',
            'options' => [['اللون', ['أبيض', 'بيج', 'رمادي']], ['المقاس', ['52', '54', '56', '58', '60', '62']]]],
        'abaya' => ['label' => 'عبايات (بالطول)', 'sectors' => [], 'kinds' => ['abayas', 'clothing'], 'guide' => 'abaya',
            'options' => [['اللون', ['أسود', 'كحلي', 'بني']], ['المقاس', ['50', '52', '54', '56', '58', '60']]]],
        'shoes' => ['label' => 'أحذية (EU / US / UK)', 'sectors' => ['fashion', 'sports'], 'kinds' => [], 'guide' => 'shoes',
            'options' => [['اللون', ['أسود', 'أبيض', 'بني']], ['المقاس', ['38', '39', '40', '41', '42', '43', '44', '45']]]],
        'kids' => ['label' => 'ملابس أطفال (بالعمر)', 'sectors' => [], 'kinds' => ['kids_wear', 'clothing', 'toys_gifts'], 'guide' => 'kids',
            'options' => [['اللون', ['أزرق', 'وردي', 'أبيض']], ['العمر', ['0–3 أشهر', '3–6 أشهر', '6–12 شهرًا', '1–2 سنة', '2–3 سنوات', '4–5 سنوات', '6–7 سنوات', '8–9 سنوات', '10–11 سنة', '12–13 سنة']]]],
        'electronics' => ['label' => 'إلكترونيات (السعة واللون)', 'sectors' => ['electronics'], 'kinds' => [], 'guide' => null,
            'options' => [['اللون', ['أسود', 'فضي', 'ذهبي']], ['السعة', ['64GB', '128GB', '256GB', '512GB', '1TB']]]],
        'perfume' => ['label' => 'عطور (الحجم بالمل)', 'sectors' => [], 'kinds' => ['perfumes', 'oud', 'cosmetics'], 'guide' => null,
            'options' => [['الحجم', ['30 مل', '50 مل', '75 مل', '100 مل', '200 مل']]]],
        'food' => ['label' => 'أغذية (الوزن)', 'sectors' => ['food'], 'kinds' => [], 'guide' => null,
            'options' => [['الوزن', ['250 غ', '500 غ', '1 كغ', '2 كغ', '5 كغ']]]],
        'furniture' => ['label' => 'أثاث ومفروشات (الأبعاد)', 'sectors' => ['home'], 'kinds' => [], 'guide' => null,
            'options' => [['اللون', ['بيج', 'رمادي', 'بني']], ['الأبعاد', ['90×190 سم', '120×200 سم', '160×200 سم', '180×200 سم', '200×200 سم']]]],
        // المطاعم والمقاهي (TAS-3429): الحجم والعدد والنكهة، بلا مقاسات ملابس
        'portion' => ['label' => 'وجبات (الحجم)', 'sectors' => ['food_service'], 'kinds' => [], 'guide' => null,
            'options' => [['الحجم', ['صغير', 'وسط', 'كبير']]]],
        'pieces' => ['label' => 'علب وبوكسات (العدد)', 'sectors' => ['food_service'], 'kinds' => ['bakery', 'sweets', 'dates'], 'guide' => null,
            'options' => [['العدد', ['6 حبات', '12 حبة', '24 حبة']]]],
        'drinks' => ['label' => 'مشروبات (الحجم والنوع)', 'sectors' => ['food_service'], 'kinds' => [], 'guide' => null,
            'options' => [['الحجم', ['صغير', 'وسط', 'كبير']], ['النوع', ['حار', 'بارد']]]],
        'flavor' => ['label' => 'نكهات', 'sectors' => ['food_service'], 'kinds' => ['bakery', 'sweets'], 'guide' => null,
            'options' => [['النكهة', ['شوكولاتة', 'فانيلا', 'فراولة']]]],
        'rings' => ['label' => 'خواتم (المقاس)', 'sectors' => [], 'kinds' => ['jewelry'], 'guide' => 'rings',
            'options' => [['المعدن', ['ذهب', 'فضة']], ['المقاس', ['48', '50', '52', '54', '56', '58', '60', '62']]]],
    ];

    /**
     * جداول المقاسات الجاهزة: cols أسماء الأعمدة، وmeasure فهارس الأعمدة التي هي قياس بالسنتيمتر (تتحول إلى إنش في المتجر)،
     * وrows صف لكل مقاس، وnote طريقة القياس.
     */
    public const GUIDES = [
        'tops' => ['label' => 'ملابس علوية وسفلية (XS–3XL)', 'cols' => ['المقاس', 'الصدر', 'الخصر', 'الورك', 'الطول'], 'measure' => [1, 2, 3, 4], 'rows' => [
            ['XS', '82–86', '66–70', '84–88', '66'], ['S', '87–92', '71–76', '89–94', '68'], ['M', '93–98', '77–82', '95–100', '70'],
            ['L', '99–104', '83–88', '101–106', '72'], ['XL', '105–110', '89–94', '107–112', '74'], ['XXL', '111–116', '95–100', '113–118', '76'],
            ['3XL', '117–122', '101–106', '119–124', '78'],
        ], 'note' => 'قِس محيط الصدر من أعرض نقطة، والخصر عند أضيق نقطة، والطول من أعلى الكتف إلى الأسفل.'],
        'numeric' => ['label' => 'ملابس بالمقاس الرقمي (36–50)', 'cols' => ['المقاس', 'الصدر', 'الخصر', 'الورك'], 'measure' => [1, 2, 3], 'rows' => [
            ['36', '82', '66', '90'], ['38', '86', '70', '94'], ['40', '90', '74', '98'], ['42', '94', '78', '102'],
            ['44', '98', '82', '106'], ['46', '102', '86', '110'], ['48', '106', '90', '114'], ['50', '110', '94', '118'],
        ], 'note' => 'المقاس الأوروبي. قِس المحيط على الجسم مباشرة بشريط قياس غير مشدود.'],
        'thobe' => ['label' => 'ثياب رجالية (بالطول)', 'cols' => ['المقاس', 'طول الثوب', 'الصدر', 'الكتف', 'الكم'], 'measure' => [1, 2, 3, 4], 'rows' => [
            ['52', '132', '106', '44', '58'], ['54', '137', '110', '45', '60'], ['56', '142', '114', '46', '61'],
            ['58', '147', '118', '47', '62'], ['60', '152', '122', '48', '63'], ['62', '157', '126', '49', '64'],
        ], 'note' => 'المقاس هو طول الثوب بالإنش تقريبًا: قِس من أعلى الكتف إلى الكعب.'],
        'abaya' => ['label' => 'عبايات (بالطول)', 'cols' => ['المقاس', 'الطول', 'الصدر', 'الكم'], 'measure' => [1, 2, 3], 'rows' => [
            ['50', '127', '110', '56'], ['52', '132', '114', '57'], ['54', '137', '118', '58'],
            ['56', '142', '122', '59'], ['58', '147', '126', '60'], ['60', '152', '130', '61'],
        ], 'note' => 'قِس من أعلى الكتف إلى الكعب، واختر المقاس الأقرب إلى الطول.'],
        'shoes' => ['label' => 'أحذية (EU / US / UK)', 'cols' => ['EU', 'US رجالي', 'US نسائي', 'UK', 'طول القدم'], 'measure' => [4], 'rows' => [
            ['36', '4', '5.5', '3.5', '22.5'], ['37', '5', '6.5', '4', '23.5'], ['38', '5.5', '7', '5', '24'], ['39', '6.5', '8', '6', '25'],
            ['40', '7', '8.5', '6.5', '25.5'], ['41', '8', '9.5', '7.5', '26.5'], ['42', '8.5', '10', '8', '27'], ['43', '9.5', '11', '9', '27.5'],
            ['44', '10', '11.5', '9.5', '28.5'], ['45', '11', '12.5', '10.5', '29'], ['46', '12', '13.5', '11', '30'],
        ], 'note' => 'قِف على ورقة وقِس من الكعب إلى أطول إصبع، ثم اختر المقاس الذي يساوي طول قدمك أو يزيد عليه قليلًا.'],
        'kids' => ['label' => 'أطفال (بالعمر)', 'cols' => ['العمر', 'الطول', 'الصدر', 'الوزن (كغ)'], 'measure' => [1, 2], 'rows' => [
            ['0–3 أشهر', '50–62', '40–43', '3–6'], ['3–6 أشهر', '62–68', '43–45', '6–8'], ['6–12 شهرًا', '68–80', '45–48', '8–10'],
            ['1–2 سنة', '80–92', '48–51', '10–13'], ['2–3 سنوات', '92–98', '51–53', '13–15'], ['4–5 سنوات', '104–110', '55–57', '16–19'],
            ['6–7 سنوات', '116–122', '59–61', '20–24'], ['8–9 سنوات', '128–134', '64–67', '25–30'], ['10–11 سنة', '140–146', '70–73', '32–38'],
            ['12–13 سنة', '152–158', '76–80', '40–47'],
        ], 'note' => 'اختر حسب طول الطفل قبل العمر إن اختلفا.'],
        'rings' => ['label' => 'خواتم', 'cols' => ['المقاس', 'المحيط', 'القطر'], 'measure' => [], 'rows' => [
            ['48', '48 مم', '15.3 مم'], ['50', '50 مم', '15.9 مم'], ['52', '52 مم', '16.6 مم'], ['54', '54 مم', '17.2 مم'],
            ['56', '56 مم', '17.8 مم'], ['58', '58 مم', '18.5 مم'], ['60', '60 مم', '19.1 مم'], ['62', '62 مم', '19.7 مم'],
        ], 'note' => 'لُف خيطًا حول الإصبع وقِس طوله بالمليمتر: هو المقاس.'],
    ];

    public const MAX_COLS = 8;

    public const MAX_ROWS = 40;

    /** القوالب للعرض: المناسبة لأنشطة المنشأة أولًا (suggested) ثم البقية */
    public static function forEstablishment(?Establishment $est): array
    {
        $kinds = $est ? $est->activities->where('is_active', true)->pluck('kind')->filter()->all() : [];
        if (! $kinds && $est?->business_kind) {
            $kinds = [$est->business_kind];
        }
        $sectors = array_filter(array_map(fn ($k) => ActivityCatalog::sectorOf($k), $kinds));

        $all = collect(self::PRESETS)->map(fn ($p, $key) => [
            'key' => $key,
            'label' => __($p['label']),
            'suggested' => (bool) array_intersect($p['kinds'], $kinds) || (bool) array_intersect($p['sectors'], $sectors),
            'options' => array_map(fn ($o) => ['name' => __($o[0]), 'values' => implode('، ', $o[1])], $p['options']),
            'guide' => $p['guide'] ? self::guide($p['guide']) : null,
        ])->sortByDesc('suggested')->values();

        // لكل نشاط قوالبه فقط (TAS-3429): لا مقاسات ملابس لمطعم. وبلا قالب مناسب تظهر كلها ليختار التاجر
        return $all->contains('suggested', true) ? $all->where('suggested', true)->values()->all() : $all->all();
    }

    /** جدول جاهز بصيغة products.size_guide */
    public static function guide(string $key): ?array
    {
        $g = self::GUIDES[$key] ?? null;

        return $g ? ['cols' => array_map(fn ($c) => __($c), $g['cols']), 'measure' => $g['measure'], 'rows' => $g['rows'], 'note' => __($g['note'])] : null;
    }

    public static function guides(): array
    {
        return collect(self::GUIDES)->map(fn ($g, $key) => ['key' => $key, 'label' => __($g['label'])] + self::guide($key))->values()->all();
    }

    /** ينظّف جدول المقاسات القادم من التاجر، وnull إن خلا من الصفوف */
    public static function cleanGuide(?array $g): ?array
    {
        if (! $g) {
            return null;
        }
        $cols = collect($g['cols'] ?? [])->take(self::MAX_COLS)->map(fn ($c) => mb_substr(trim((string) $c), 0, 30))->values();
        $n = $cols->count();
        $rows = collect($g['rows'] ?? [])->take(self::MAX_ROWS)
            ->map(fn ($r) => collect(array_values((array) $r))->take($n)->map(fn ($c) => mb_substr(trim((string) $c), 0, 30))->pad($n, '')->all())
            ->filter(fn ($r) => implode('', $r) !== '')->values();
        if ($n < 2 || $rows->isEmpty()) {
            return null;
        }
        $measure = collect($g['measure'] ?? [])->map(fn ($i) => (int) $i)->filter(fn ($i) => $i > 0 && $i < $n)->unique()->sort()->values()->all();

        return ['cols' => $cols->all(), 'measure' => $measure, 'rows' => $rows->all(), 'note' => mb_substr(trim((string) ($g['note'] ?? '')), 0, 300)];
    }

    private const LETTERS = ['XXXS' => 0, '3XS' => 0, 'XXS' => 1, '2XS' => 1, 'XS' => 2, 'S' => 3, 'M' => 4, 'L' => 5, 'XL' => 6, 'XXL' => 7, '2XL' => 7,
        'XXXL' => 8, '3XL' => 8, 'XXXXL' => 9, '4XL' => 9, '5XL' => 10, '6XL' => 11, 'FREE' => 12, 'ONE SIZE' => 12, 'مقاس واحد' => 12, 'فري سايز' => 12];

    /**
     * الترتيب القياسي لقيم خيار: المقاسات الحرفية بترتيبها، وما يبدأ برقم (المقاس الرقمي، 128GB، ‏100 مل، ‏1 كغ، ‏3–6 أشهر، ‏90×190)
     * بقيمته بعد توحيد الوحدة. إن لم تُعرف كل القيم تبقى بترتيبها كما هي.
     *
     * @param  list<string>  $values
     * @return list<string>
     */
    public static function sortValues(array $values): array
    {
        $values = array_values($values);
        $ranks = array_map([self::class, 'rank'], $values);
        if (count($values) < 2 || in_array(null, $ranks, true)) {
            return $values;
        }
        $keys = array_keys($values);
        usort($keys, fn ($a, $b) => $ranks[$a] <=> $ranks[$b] ?: $a <=> $b);

        return array_map(fn ($k) => $values[$k], $keys);
    }

    /** مرتبة قيمة واحدة، وnull إن لم تُعرف (حروف المقاس تسبق الأرقام إن اختلطت) */
    public static function rank(string $value): ?float
    {
        $v = strtoupper(trim(strtr($value, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.'])));
        if (isset(self::LETTERS[$v])) {
            return -100 + self::LETTERS[$v];
        }
        if (! preg_match('/^(?:EU|US|UK)?\s*(\d+(?:[.,]\d+)?)\s*(.*)$/u', $v, $m)) {
            return null;
        }
        $n = (float) str_replace(',', '.', $m[1]);
        $unit = trim(preg_replace('/^[\s\-–\/×X*]*[\d.,]*\s*/u', '', $m[2]));
        $scale = match (true) {
            (bool) preg_match('/^(TB|تيرا)/u', $unit) => 1024,
            (bool) preg_match('/^(KG|كغ|كيلو|كجم|L\b|لتر)/u', $unit) => 1000,
            (bool) preg_match('/^(سنة|سنوات|عام|أعوام|Y)/u', $unit) => 12,
            default => 1,
        };

        return $n * $scale;
    }
}
