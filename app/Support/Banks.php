<?php

namespace App\Support;

/**
 * البنوك العاملة في السعودية (TAS-3357): رمز البنك في الآيبان (الخانتان 5 و6) ← الاسم الحالي والشعار.
 * الرمزان 40 (سامبا) و50 (الأول) لبنكين اندمجا، فيُعرضان باسم البنك الدامج وشعاره لأن آيباناتهما القديمة ما زالت تعمل.
 * الشعارات في public/images/banks، والبنك بلا شعار يُعرض بأول حرف من اسمه.
 */
class Banks
{
    /** الرمز => [الاسم العربي (مفتاح الترجمة)، الاسم الإنجليزي، ملف الشعار، أسماء أخرى للمطابقة] */
    public const LIST = [
        '05' => ['مصرف الإنماء', 'Alinma Bank', '05.svg', ['Alinma', 'الإنماء']],
        '10' => ['البنك الأهلي السعودي', 'Saudi National Bank', '10.svg', ['SNB', 'National Commercial Bank', 'NCB', 'البنك الأهلي التجاري', 'الأهلي']],
        '15' => ['بنك البلاد', 'Bank Albilad', '15.svg', ['Albilad', 'Al Bilad', 'البلاد']],
        '20' => ['بنك الرياض', 'Riyad Bank', '20.svg', ['Riyad']],
        '30' => ['البنك العربي الوطني', 'Arab National Bank', '30.png', ['ANB', 'العربي']],
        '40' => ['البنك الأهلي السعودي', 'Saudi National Bank', '10.svg', ['Samba', 'سامبا']],
        '45' => ['البنك السعودي الأول', 'Saudi Awwal Bank', '45.svg', ['SAB', 'SABB', 'Saudi British Bank', 'البنك السعودي البريطاني', 'ساب']],
        '50' => ['البنك السعودي الأول', 'Saudi Awwal Bank', '45.svg', ['Alawwal', 'البنك الأول']],
        '55' => ['البنك السعودي الفرنسي', 'Banque Saudi Fransi', '55.svg', ['BSF', 'Saudi Fransi', 'الفرنسي']],
        '60' => ['بنك الجزيرة', 'Bank AlJazira', '60.svg', ['AlJazira', 'Al Jazira', 'الجزيرة']],
        '65' => ['البنك السعودي للاستثمار', 'The Saudi Investment Bank', '65.png', ['SAIB', 'Saudi Investment', 'للاستثمار']],
        '71' => ['بنك البحرين الوطني', 'National Bank of Bahrain', '71.svg', ['NBB']],
        '75' => ['بنك الكويت الوطني', 'National Bank of Kuwait', '75.svg', ['NBK']],
        '76' => ['بنك مسقط', 'Bank Muscat', '76.png', ['Muscat']],
        '80' => ['مصرف الراجحي', 'Al Rajhi Bank', '80.svg', ['Rajhi', 'الراجحي']],
        '81' => ['دويتشه بنك', 'Deutsche Bank', '81.svg', ['Deutsche']],
        '82' => ['البنك الوطني الباكستاني', 'National Bank of Pakistan', null, ['NBP']],
        '84' => ['بنك زراعات', 'Ziraat Bankası', '84.svg', ['Ziraat']],
        '85' => ['بي إن بي باريبا', 'BNP Paribas', '85.svg', ['BNP']],
        '86' => ['جي بي مورغان تشيس', 'JPMorgan Chase Bank', '86.svg', ['JPMorgan', 'J.P. Morgan']],
        '90' => ['بنك الخليج الدولي', 'Gulf International Bank', null, ['GIB', 'meem', 'ميم']],
        '95' => ['بنك الإمارات دبي الوطني', 'Emirates NBD', '95.png', ['Emirates NBD', 'ENBD']],
    ];

    /** الرمز => الاسم العربي (قائمة الآيبان في النماذج) */
    public static function names(): array
    {
        return array_map(fn ($b) => $b[0], self::LIST);
    }

    public static function code(?string $iban): ?string
    {
        return preg_match('/^SA\d{2}(\d{2})/', Iban::normalize($iban), $m) && isset(self::LIST[$m[1]]) ? $m[1] : null;
    }

    /** @return array{code: string, name: string, en: string, logo: ?string}|null */
    public static function get(?string $code): ?array
    {
        $b = $code !== null ? (self::LIST[$code] ?? null) : null;

        return $b ? ['code' => $code, 'name' => $b[0], 'en' => $b[1], 'logo' => $b[2] ? asset('images/banks/'.$b[2]) : null] : null;
    }

    public static function fromIban(?string $iban): ?array
    {
        return self::get(self::code($iban));
    }

    /** البنك من اسم محفوظ (عربي، أو إنجليزي كما يعيده البنك في التحقق، أو اسم قديم)، أو null */
    public static function find(?string $name): ?array
    {
        $n = self::key($name);
        if ($n === '') {
            return null;
        }
        foreach (self::LIST as $code => [$ar, $en, , $aliases]) {
            foreach ([$ar, $en, ...$aliases] as $alias) {
                $a = self::key($alias);
                if ($a !== '' && preg_match('/(?<!\S)'.preg_quote($a, '/').'(?!\S)/u', $n)) {
                    return self::get($code);
                }
            }
        }

        return null;
    }

    /** الآيبان أولًا لأنه قاطع، ثم الاسم */
    public static function resolve(?string $iban, ?string $name = null): ?array
    {
        return self::fromIban($iban) ?? self::find($name);
    }

    /** أول حرف من الكلمة المميِّزة في الاسم (بعد «البنك» و«بنك» و«مصرف» و«ال») للبنك بلا شعار */
    public static function initial(string $name): string
    {
        $word = preg_replace('/^(?:(?:البنك|بنك|مصرف|the|bank)\s+)+/iu', '', trim($name));
        $word = preg_replace('/^ال(?=\p{Arabic}{2})/u', '', $word);

        return mb_strtoupper(mb_substr($word !== '' ? $word : $name, 0, 1));
    }

    /** للمطابقة: أحرف صغيرة، بلا تشكيل ولا همزات ولا رموز، وبلا «ال» التعريف وكلمة بنك/مصرف */
    private static function key(?string $s): string
    {
        $s = mb_strtolower(trim((string) $s));
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ı' => 'i']);
        $s = preg_replace('/[\x{064B}-\x{0652}]|[^\p{L}\p{N}\s]/u', '', $s);
        $s = preg_replace('/(?<!\S)(?:the|bank|banque|bankasi|البنك|بنك|مصرف)(?!\S)/u', ' ', $s);
        $s = preg_replace('/(?<!\S)ال(?=\S{2})/u', '', $s);

        return trim(preg_replace('/\s+/', ' ', $s));
    }
}
