<?php

namespace App\Support;

/**
 * رقم الهوية السعودي (TAS-2958): عشر خانات، يبدأ بـ 1 (هوية وطنية) أو 2 (إقامة)، وآخر خانة خانة فحص (لون):
 * الخانات في المواضع الفردية (الأولى، الثالثة…) تُضاعف ويُجمع رقماها، والمجموع كله يقبل القسمة على 10.
 */
class SaudiId
{
    public const KINDS = ['1' => 'هوية وطنية', '2' => 'إقامة'];

    public static function normalize(?string $v): string
    {
        // الأرقام العربية الهندية تُقبل وتُحوَّل
        return preg_replace('/\D/', '', strtr((string) $v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
    }

    public static function valid(?string $v): bool
    {
        $v = self::normalize($v);
        if (! preg_match('/^[12]\d{9}$/', $v)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $d = (int) $v[$i];
            if ($i % 2 === 0) {
                $d *= 2;
                $d = $d > 9 ? $d - 9 : $d;
            }
            $sum += $d;
        }

        return $sum % 10 === 0;
    }

    /** «هوية وطنية» أو «إقامة» (مترجمة)، أو null */
    public static function kind(?string $v): ?string
    {
        $k = self::KINDS[substr(self::normalize($v), 0, 1)] ?? null;

        return $k ? __($k) : null;
    }
}
