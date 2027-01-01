<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * التاريخ الهجري (TAS-3052): تحويل حسابي (التقويم الجدولي) بين الهجري والميلادي، يكفي لتواريخ الهوية والميلاد
 * (قد يختلف عن أم القرى بيوم). بلا امتداد intl أو calendar.
 */
class Hijri
{
    public const MONTHS = ['محرم', 'صفر', 'ربيع الأول', 'ربيع الآخر', 'جمادى الأولى', 'جمادى الآخرة', 'رجب', 'شعبان', 'رمضان', 'شوال', 'ذو القعدة', 'ذو الحجة'];

    public static function valid(int $y, int $m, int $d): bool
    {
        return $y >= 1300 && $y <= 1500 && $m >= 1 && $m <= 12 && $d >= 1 && $d <= 30;
    }

    /** «1445-09-01» → تاريخ ميلادي */
    public static function toGregorian(int $y, int $m, int $d): CarbonImmutable
    {
        return self::fromJd(self::toJd($y, $m, $d));
    }

    /** تاريخ ميلادي → [سنة، شهر، يوم] هجري */
    public static function fromGregorian(\DateTimeInterface $date): array
    {
        $jd = self::jd((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));
        $y = intdiv(30 * ($jd - 1948440) + 10646, 10631);
        $m = min(12, (int) ceil(($jd - 29 - self::toJd($y, 1, 1)) / 29.5) + 1);
        $m = max(1, $m);
        $d = $jd - self::toJd($y, $m, 1) + 1;

        return [$y, $m, $d];
    }

    public static function format(string $ymd): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $ymd));

        return $d.' '.__(self::MONTHS[$m - 1] ?? '').' '.$y.' '.__('هـ');
    }

    private static function toJd(int $y, int $m, int $d): int
    {
        return $d + (int) ceil(29.5 * ($m - 1)) + ($y - 1) * 354 + intdiv(3 + 11 * $y, 30) + 1948439;
    }

    private static function jd(int $y, int $m, int $d): int
    {
        $a = intdiv(14 - $m, 12);
        $yy = $y + 4800 - $a;
        $mm = $m + 12 * $a - 3;

        return $d + intdiv(153 * $mm + 2, 5) + 365 * $yy + intdiv($yy, 4) - intdiv($yy, 100) + intdiv($yy, 400) - 32045;
    }

    private static function fromJd(int $jd): CarbonImmutable
    {
        $a = $jd + 32044;
        $b = intdiv(4 * $a + 3, 146097);
        $c = $a - intdiv(146097 * $b, 4);
        $d = intdiv(4 * $c + 3, 1461);
        $e = $c - intdiv(1461 * $d, 4);
        $m = intdiv(5 * $e + 2, 153);

        return CarbonImmutable::create(100 * $b + $d - 4800 + intdiv($m, 10), $m + 3 - 12 * intdiv($m, 10), $e - intdiv(153 * $m + 2, 5) + 1, 0, 0, 0, 'UTC');
    }
}
