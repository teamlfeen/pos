<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * المدن السعودية (TAS-3388): قائمة واحدة لمناطق التوصيل وتغطية شركات الشحن وعنوان العميل.
 * المفتاح هو الاسم العربي (يُحفظ في الإعداد)، والقيمة [المنطقة، الاسم الإنجليزي].
 */
final class SaudiCities
{
    public const LIST = [
        'الرياض' => ['الرياض', 'Riyadh'], 'الخرج' => ['الرياض', 'Al Kharj'], 'الدرعية' => ['الرياض', 'Diriyah'], 'المجمعة' => ['الرياض', 'Al Majmaah'],
        'الدوادمي' => ['الرياض', 'Ad Dawadimi'], 'وادي الدواسر' => ['الرياض', 'Wadi Ad Dawasir'], 'الزلفي' => ['الرياض', 'Az Zulfi'], 'شقراء' => ['الرياض', 'Shaqra'],
        'عفيف' => ['الرياض', 'Afif'], 'القويعية' => ['الرياض', 'Al Quwayiyah'], 'الأفلاج' => ['الرياض', 'Al Aflaj'], 'حوطة بني تميم' => ['الرياض', 'Hotat Bani Tamim'],
        'المزاحمية' => ['الرياض', 'Al Muzahimiyah'],
        'مكة المكرمة' => ['مكة المكرمة', 'Makkah'], 'جدة' => ['مكة المكرمة', 'Jeddah'], 'الطائف' => ['مكة المكرمة', 'Taif'], 'رابغ' => ['مكة المكرمة', 'Rabigh'],
        'القنفذة' => ['مكة المكرمة', 'Al Qunfudhah'], 'الليث' => ['مكة المكرمة', 'Al Lith'], 'الجموم' => ['مكة المكرمة', 'Al Jumum'], 'خليص' => ['مكة المكرمة', 'Khulais'],
        'المدينة المنورة' => ['المدينة المنورة', 'Madinah'], 'ينبع' => ['المدينة المنورة', 'Yanbu'], 'العلا' => ['المدينة المنورة', 'AlUla'], 'بدر' => ['المدينة المنورة', 'Badr'],
        'المهد' => ['المدينة المنورة', 'Al Mahd'], 'الحناكية' => ['المدينة المنورة', 'Al Hanakiyah'],
        'بريدة' => ['القصيم', 'Buraydah'], 'عنيزة' => ['القصيم', 'Unaizah'], 'الرس' => ['القصيم', 'Ar Rass'], 'البكيرية' => ['القصيم', 'Al Bukayriyah'],
        'المذنب' => ['القصيم', 'Al Mithnab'], 'البدائع' => ['القصيم', 'Al Badai'],
        'الدمام' => ['المنطقة الشرقية', 'Dammam'], 'الخبر' => ['المنطقة الشرقية', 'Khobar'], 'الظهران' => ['المنطقة الشرقية', 'Dhahran'], 'الأحساء' => ['المنطقة الشرقية', 'Al Ahsa'],
        'الهفوف' => ['المنطقة الشرقية', 'Hofuf'], 'المبرز' => ['المنطقة الشرقية', 'Al Mubarraz'], 'القطيف' => ['المنطقة الشرقية', 'Qatif'], 'الجبيل' => ['المنطقة الشرقية', 'Jubail'],
        'حفر الباطن' => ['المنطقة الشرقية', 'Hafar Al Batin'], 'رأس تنورة' => ['المنطقة الشرقية', 'Ras Tanura'], 'بقيق' => ['المنطقة الشرقية', 'Abqaiq'], 'الخفجي' => ['المنطقة الشرقية', 'Khafji'],
        'النعيرية' => ['المنطقة الشرقية', 'An Nairyah'], 'سيهات' => ['المنطقة الشرقية', 'Saihat'],
        'أبها' => ['عسير', 'Abha'], 'خميس مشيط' => ['عسير', 'Khamis Mushait'], 'بيشة' => ['عسير', 'Bisha'], 'محايل عسير' => ['عسير', 'Muhayil'],
        'النماص' => ['عسير', 'An Namas'], 'أحد رفيدة' => ['عسير', 'Ahad Rafidah'], 'رجال ألمع' => ['عسير', 'Rijal Almaa'],
        'تبوك' => ['تبوك', 'Tabuk'], 'الوجه' => ['تبوك', 'Al Wajh'], 'ضباء' => ['تبوك', 'Duba'], 'تيماء' => ['تبوك', 'Tayma'], 'أملج' => ['تبوك', 'Umluj'], 'حقل' => ['تبوك', 'Haql'],
        'حائل' => ['حائل', 'Hail'], 'بقعاء' => ['حائل', 'Baqaa'],
        'عرعر' => ['الحدود الشمالية', 'Arar'], 'رفحاء' => ['الحدود الشمالية', 'Rafha'], 'طريف' => ['الحدود الشمالية', 'Turaif'],
        'جازان' => ['جازان', 'Jazan'], 'صبيا' => ['جازان', 'Sabya'], 'أبو عريش' => ['جازان', 'Abu Arish'], 'صامطة' => ['جازان', 'Samtah'], 'بيش' => ['جازان', 'Baish'],
        'نجران' => ['نجران', 'Najran'], 'شرورة' => ['نجران', 'Sharurah'],
        'الباحة' => ['الباحة', 'Al Baha'], 'بلجرشي' => ['الباحة', 'Baljurashi'], 'المخواة' => ['الباحة', 'Al Mikhwah'],
        'سكاكا' => ['الجوف', 'Sakaka'], 'القريات' => ['الجوف', 'Al Qurayyat'], 'دومة الجندل' => ['الجوف', 'Dumat Al Jandal'],
    ];

    /** اسم المدينة بلغة الواجهة */
    public static function label(string $city): string
    {
        return app()->getLocale() === 'ar' ? $city : (self::LIST[$city][1] ?? $city);
    }

    public static function normalize(?string $city): string
    {
        $c = Str::lower(trim(preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', (string) $city)));
        $c = strtr($c, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']);
        $c = preg_replace('/^(مدينه\s+|محافظه\s+)/u', '', $c);
        $c = preg_replace('/^(ال|al[ -]|al-|ar[ -]|ad[ -]|an[ -]|as[ -]|az[ -])/u', '', $c);

        return preg_replace('/[^\p{L}\p{N}]+/u', '', $c);
    }

    /** الاسم القياسي (العربي من القائمة) لاسم مدينة كتبه العميل أو أرجعته الخريطة بأي لغة، أو null */
    public static function canonical(?string $city): ?string
    {
        $n = self::normalize($city);
        if ($n === '') {
            return null;
        }
        static $map = null;
        $map ??= collect(self::LIST)->flatMap(fn ($v, $ar) => [self::normalize($ar) => $ar, self::normalize($v[1]) => $ar])->all()
            + [self::normalize('مكة') => 'مكة المكرمة', self::normalize('Mecca') => 'مكة المكرمة', self::normalize('المدينة') => 'المدينة المنورة', self::normalize('Medina') => 'المدينة المنورة',
                self::normalize('Al Khobar') => 'الخبر', self::normalize('Hofuf') => 'الهفوف', self::normalize('Al Hofuf') => 'الهفوف', self::normalize('Jizan') => 'جازان', self::normalize('Jeddah City') => 'جدة'];

        return $map[$n] ?? null;
    }

    /** هل المدينة ضمن القائمة (فارغة = كل المدن) */
    public static function covers(?array $cities, ?string $city): bool
    {
        if (! $cities) {
            return true;
        }
        $c = self::canonical($city);

        return $c !== null && in_array($c, $cities, true);
    }

    /** للنوافذ: [المنطقة => [[ar, label]]] */
    public static function grouped(): array
    {
        $out = [];
        foreach (self::LIST as $ar => [$region]) {
            $out[$region][] = [$ar, self::label($ar)];
        }

        return $out;
    }
}
