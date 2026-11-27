<?php

namespace App\Support;

/** تفقيط المبالغ بالعربي: «فقط ثلاثة آلاف وخمسمائة ريال سعودي و25 هللة لا غير» */
class Tafqeet
{
    private const SMALL = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة',
        'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];

    private const TENS = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];

    private const HUNDREDS = ['', 'مائة', 'مائتان', 'ثلاثمائة', 'أربعمائة', 'خمسمائة', 'ستمائة', 'سبعمائة', 'ثمانمائة', 'تسعمائة'];

    /** [مفرد، مثنى، جمع (3-10)، تمييز (11+)] */
    private const SCALES = [
        1 => ['ألف', 'ألفان', 'آلاف', 'ألف'],
        2 => ['مليون', 'مليونان', 'ملايين', 'مليون'],
        3 => ['مليار', 'ملياران', 'مليارات', 'مليار'],
    ];

    public static function sar(float $amount): string
    {
        $amount = round(abs($amount), 2);
        $riyals = (int) floor($amount);
        $halalas = (int) round(($amount - $riyals) * 100);
        $text = 'فقط '.($riyals ? self::words($riyals).' ريال سعودي' : 'صفر ريال');
        if ($halalas) {
            $text .= ' و'.self::words($halalas).' هللة';
        }

        return $text.' لا غير';
    }

    public static function words(int $n): string
    {
        if ($n === 0) {
            return 'صفر';
        }
        $parts = [];
        foreach ([3, 2, 1, 0] as $scale) {
            $group = intdiv($n, 1000 ** $scale) % 1000;
            if (! $group) {
                continue;
            }
            if ($scale === 0) {
                $parts[] = self::under1000($group);

                continue;
            }
            [$one, $two, $plural, $tamyeez] = self::SCALES[$scale];
            $parts[] = match (true) {
                $group === 1 => $one,
                $group === 2 => $two,
                $group <= 10 => self::under1000($group).' '.$plural,
                default => self::under1000($group).' '.$tamyeez,
            };
        }

        return implode(' و', $parts);
    }

    private static function under1000(int $n): string
    {
        $parts = [];
        if ($h = intdiv($n, 100)) {
            $parts[] = self::HUNDREDS[$h];
        }
        $r = $n % 100;
        if ($r) {
            $parts[] = $r < 20 ? self::SMALL[$r] : (($r % 10) ? self::SMALL[$r % 10].' و' : '').self::TENS[intdiv($r, 10)];
        }

        return implode(' و', $parts);
    }
}
