<?php

namespace App\Support;

use App\Models\PlatformSetting;

/**
 * دول أرقام الجوال في المتجر (TAS-2831): تفعّلها المنصة من «الرسائل النصية»، وبلا اختيار تبقى السعودية وحدها.
 * الرقم السعودي يُحفظ كما كان (05xxxxxxxx)، وأرقام الدول الأخرى بصيغة E.164 (‎+971501234567).
 */
class Countries
{
    /** الرمز => [الاسم، الاسم بالإنجليزية، رمز الاتصال، نمط الرقم المحلي بلا صفر البداية، مثال] */
    public const ALL = [
        'SA' => ['السعودية', 'Saudi Arabia', '966', '5\d{8}', '5xxxxxxxx'],
        'AE' => ['الإمارات', 'United Arab Emirates', '971', '5\d{8}', '5xxxxxxxx'],
        'KW' => ['الكويت', 'Kuwait', '965', '[569]\d{7}', 'xxxxxxxx'],
        'QA' => ['قطر', 'Qatar', '974', '[3567]\d{7}', 'xxxxxxxx'],
        'BH' => ['البحرين', 'Bahrain', '973', '[36]\d{7}', 'xxxxxxxx'],
        'OM' => ['عُمان', 'Oman', '968', '[79]\d{7}', 'xxxxxxxx'],
        'EG' => ['مصر', 'Egypt', '20', '1[0125]\d{8}', '1xxxxxxxxx'],
        'JO' => ['الأردن', 'Jordan', '962', '7[789]\d{7}', '7xxxxxxxx'],
        'YE' => ['اليمن', 'Yemen', '967', '7\d{8}', '7xxxxxxxx'],
        'SD' => ['السودان', 'Sudan', '249', '[19]\d{8}', '9xxxxxxxx'],
        'IQ' => ['العراق', 'Iraq', '964', '7\d{9}', '7xxxxxxxxx'],
        'LB' => ['لبنان', 'Lebanon', '961', '(3\d{6}|7[0169]\d{6}|81\d{6})', '3xxxxxx'],
        'SY' => ['سوريا', 'Syria', '963', '9\d{8}', '9xxxxxxxx'],
        'MA' => ['المغرب', 'Morocco', '212', '[67]\d{8}', '6xxxxxxxx'],
        'TN' => ['تونس', 'Tunisia', '216', '[2459]\d{7}', 'xxxxxxxx'],
        'DZ' => ['الجزائر', 'Algeria', '213', '[567]\d{8}', '5xxxxxxxx'],
        'PK' => ['باكستان', 'Pakistan', '92', '3\d{9}', '3xxxxxxxxx'],
        'IN' => ['الهند', 'India', '91', '[6-9]\d{9}', '9xxxxxxxxx'],
        'TR' => ['تركيا', 'Türkiye', '90', '5\d{9}', '5xxxxxxxxx'],
        'GB' => ['المملكة المتحدة', 'United Kingdom', '44', '7\d{9}', '7xxxxxxxxx'],
        'US' => ['الولايات المتحدة', 'United States', '1', '[2-9]\d{9}', 'xxxxxxxxxx'],
    ];

    /** الدول المفعّلة، والسعودية أولًا ودائمًا @return list<string> */
    public static function enabled(): array
    {
        $on = array_values(array_intersect(array_keys(self::ALL), (array) (PlatformSetting::get('phone_countries')['codes'] ?? [])));

        return array_values(array_unique(['SA', ...$on]));
    }

    /** علم الدولة (رموز المناطق الإقليمية) */
    public static function flag(string $code): string
    {
        return implode('', array_map(fn ($c) => mb_chr(0x1F1E6 + ord($c) - 65), str_split($code)));
    }

    public static function name(string $code): string
    {
        return app()->isLocale('en') ? self::ALL[$code][1] : self::ALL[$code][0];
    }

    /** للواجهة: الدول المفعّلة بأعلامها ورموزها @return list<array{code:string, name:string, dial:string, flag:string, example:string}> */
    public static function options(): array
    {
        return array_map(fn ($c) => ['code' => $c, 'name' => self::name($c), 'dial' => self::ALL[$c][2], 'flag' => self::flag($c), 'example' => self::ALL[$c][4]], self::enabled());
    }

    /**
     * يطبّع الرقم: السعودي إلى 05xxxxxxxx، والدول المفعّلة الأخرى إلى ‎+<رمز><الرقم>. null = غير صالح أو دولته غير مفعّلة.
     * $country رمز الدولة المختارة في الحقل؛ والرقم المكتوب برمز دولي (+ أو 00) يحدد دولته بنفسه.
     */
    public static function normalize(?string $raw, ?string $country = null): ?string
    {
        $raw = strtr(trim((string) $raw), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        $intl = str_starts_with($raw, '+') || str_starts_with(preg_replace('/\s+/', '', $raw), '00');
        $d = preg_replace('/\D+/', '', $raw);
        if ($intl) {
            $d = preg_replace('/^00/', '', $d);
            foreach (self::enabled() as $c) {
                if (str_starts_with($d, self::ALL[$c][2]) && ($n = self::national($c, substr($d, strlen(self::ALL[$c][2]))))) {
                    return self::format($c, $n);
                }
            }

            return null;
        }
        $country = in_array($country, self::enabled(), true) ? $country : 'SA';
        // السعودي المكتوب بـ 966 بلا + كما كان مقبولًا
        if ($country === 'SA') {
            $d = preg_replace('/^966/', '', $d);
        }
        $n = self::national($country, $d);

        return $n ? self::format($country, $n) : null;
    }

    /** الرقم المحلي بلا صفر البداية إن طابق نمط الدولة */
    private static function national(string $country, string $d): ?string
    {
        $d = ltrim($d, '0');

        return preg_match('/^'.self::ALL[$country][3].'$/', $d) ? $d : null;
    }

    private static function format(string $country, string $national): string
    {
        return $country === 'SA' ? '0'.$national : '+'.self::ALL[$country][2].$national;
    }

    /** الرقم دوليًا بلا + (لواتساب ومزوّد الرسائل): 05… → 9665…، و‎+971… → 971… */
    public static function intl(?string $phone): string
    {
        $phone = (string) $phone;
        if (str_starts_with($phone, '+')) {
            return substr($phone, 1);
        }
        $d = preg_replace('/\D+/', '', $phone);

        return str_starts_with($d, '05') ? '966'.substr($d, 1) : $d;
    }

    /** رسالة الرقم غير الصالح */
    public static function invalidMessage(): string
    {
        return count(self::enabled()) > 1 ? __('رقم الجوال غير صحيح للدولة المختارة.') : __('يجب أن يكون رقم الجوال سعوديًا (05xxxxxxxx).');
    }
}
