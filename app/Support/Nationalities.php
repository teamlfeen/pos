<?php

namespace App\Support;

/** الجنسيات لبيانات صاحب الهوية (TAS-3052): الهوية الوطنية (تبدأ بـ 1) سعودية دائمًا، والإقامة يُختار لها من القائمة */
class Nationalities
{
    /** الرمز => [العربية، الإنجليزية] */
    public const ALL = [
        'SA' => ['سعودي', 'Saudi'], 'EG' => ['مصري', 'Egyptian'], 'YE' => ['يمني', 'Yemeni'], 'SY' => ['سوري', 'Syrian'],
        'JO' => ['أردني', 'Jordanian'], 'PS' => ['فلسطيني', 'Palestinian'], 'LB' => ['لبناني', 'Lebanese'], 'SD' => ['سوداني', 'Sudanese'],
        'IQ' => ['عراقي', 'Iraqi'], 'KW' => ['كويتي', 'Kuwaiti'], 'AE' => ['إماراتي', 'Emirati'], 'QA' => ['قطري', 'Qatari'],
        'BH' => ['بحريني', 'Bahraini'], 'OM' => ['عُماني', 'Omani'], 'MA' => ['مغربي', 'Moroccan'], 'DZ' => ['جزائري', 'Algerian'],
        'TN' => ['تونسي', 'Tunisian'], 'LY' => ['ليبي', 'Libyan'], 'MR' => ['موريتاني', 'Mauritanian'], 'SO' => ['صومالي', 'Somali'],
        'ER' => ['إريتري', 'Eritrean'], 'ET' => ['إثيوبي', 'Ethiopian'], 'TR' => ['تركي', 'Turkish'], 'IN' => ['هندي', 'Indian'],
        'PK' => ['باكستاني', 'Pakistani'], 'BD' => ['بنغلاديشي', 'Bangladeshi'], 'AF' => ['أفغاني', 'Afghan'], 'NP' => ['نيبالي', 'Nepali'],
        'LK' => ['سريلانكي', 'Sri Lankan'], 'PH' => ['فلبيني', 'Filipino'], 'ID' => ['إندونيسي', 'Indonesian'], 'MY' => ['ماليزي', 'Malaysian'],
        'NG' => ['نيجيري', 'Nigerian'], 'KE' => ['كيني', 'Kenyan'], 'UG' => ['أوغندي', 'Ugandan'], 'CN' => ['صيني', 'Chinese'],
        'GB' => ['بريطاني', 'British'], 'US' => ['أمريكي', 'American'], 'CA' => ['كندي', 'Canadian'], 'FR' => ['فرنسي', 'French'],
        'DE' => ['ألماني', 'German'],
    ];

    public static function name(?string $code): ?string
    {
        $n = self::ALL[$code ?? ''] ?? null;

        return $n ? (app()->getLocale() === 'en' ? $n[1] : $n[0]) : null;
    }

    /** خيارات القائمة مرتبة بالاسم في لغة الواجهة */
    public static function options(): array
    {
        $out = array_map(fn ($code) => self::name($code), array_combine(array_keys(self::ALL), array_keys(self::ALL)));
        asort($out);

        return $out;
    }

    /** الجنسية المفهومة من رقم الهوية: الوطنية سعودية، والإقامة لا تُعرف منها */
    public static function fromId(?string $id): ?string
    {
        return str_starts_with((string) $id, '1') ? 'SA' : null;
    }
}
