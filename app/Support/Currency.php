<?php

namespace App\Support;

/** عملة المنشأة (establishments.currency): الرمز المعروض بجانب الأسعار واسمها للعميل. الأسعار تُعرض بعملة المنشأة كما هي بلا تحويل */
class Currency
{
    /** الرمز المعروض: رمز الريال الجديد (U+20C1)، وغيره برمزه الدولي */
    public const SYMBOLS = ['SAR' => '⃁'];

    public const NAMES = ['SAR' => 'ريال سعودي', 'AED' => 'درهم إماراتي', 'KWD' => 'دينار كويتي', 'BHD' => 'دينار بحريني', 'QAR' => 'ريال قطري', 'OMR' => 'ريال عماني', 'EGP' => 'جنيه مصري', 'USD' => 'دولار أمريكي'];

    public static function code(?string $code): string
    {
        $code = strtoupper(trim((string) $code));

        return preg_match('/^[A-Z]{3}$/', $code) ? $code : 'SAR';
    }

    public static function symbol(?string $code): string
    {
        $code = self::code($code);

        return self::SYMBOLS[$code] ?? $code;
    }

    /** العملة في نص الرسائل (SMS وواتساب والتنبيهات): «ر.س» للريال لأن رمزه الجديد لا يظهر في كل الأجهزة، وغيره برمزه الدولي */
    public static function text(?string $code): string
    {
        $code = self::code($code);

        return $code === 'SAR' ? __('ر.س') : $code;
    }

    public static function name(?string $code): string
    {
        $code = self::code($code);

        return isset(self::NAMES[$code]) ? __(self::NAMES[$code]) : $code;
    }
}
