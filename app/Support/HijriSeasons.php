<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * مواسم هجرية تتحرك نحو 11 يومًا كل سنة ميلادية: رمضان (مع العيد) وموسم الحج/عيد الأضحى.
 * التواريخ تقريبية حسب تقويم أم القرى (±1 يوم) — تكفي لتخطيط المخزون.
 */
class HijriSeasons
{
    /** أول رمضان */
    public const RAMADAN = [
        2023 => '2023-03-23', 2024 => '2024-03-11', 2025 => '2025-03-01', 2026 => '2026-02-18', 2027 => '2027-02-08',
        2028 => '2028-01-28', 2029 => '2029-01-16', 2030 => '2030-01-06', 2031 => '2030-12-26', 2032 => '2031-12-15',
    ];

    /** يوم عيد الأضحى (10 ذو الحجة) */
    public const ADHA = [
        2023 => '2023-06-28', 2024 => '2024-06-16', 2025 => '2025-06-06', 2026 => '2026-05-27', 2027 => '2027-05-16',
        2028 => '2028-05-05', 2029 => '2029-04-24', 2030 => '2030-04-13', 2031 => '2031-04-02', 2032 => '2032-03-22',
    ];

    public const EVENTS = ['ramadan' => 'رمضان والعيد', 'adha' => 'الحج وعيد الأضحى'];

    /** فترات الموسم: رمضان كاملًا + 3 أيام العيد، وموسم الأضحى من أول ذي الحجة حتى ثالث أيام العيد */
    public static function periods(string $event): array
    {
        return array_values(array_map(function ($d) use ($event) {
            $d = CarbonImmutable::parse($d);

            return $event === 'ramadan' ? [$d, $d->addDays(32)] : [$d->subDays(9), $d->addDays(3)];
        }, $event === 'ramadan' ? self::RAMADAN : self::ADHA));
    }

    /** نسبة أيام الشهر (YYYY-MM) الواقعة في الموسم: 0..1 */
    public static function share(string $event, string $ym): float
    {
        $from = CarbonImmutable::createFromFormat('!Y-m', $ym);
        $to = $from->endOfMonth()->startOfDay();
        $days = 0;
        foreach (self::periods($event) as [$a, $b]) {
            $s = $a->max($from);
            $e = $b->min($to);
            if ($e >= $s) {
                $days += $s->diffInDays($e) + 1;
            }
        }

        return round(min(1, $days / $from->daysInMonth), 3);
    }

    /** بداية الموسم القادم (أو الجاري) بعد $from */
    public static function next(string $event, CarbonImmutable $from): ?array
    {
        foreach (self::periods($event) as [$a, $b]) {
            if ($b >= $from->startOfDay()) {
                return [$a, $b];
            }
        }

        return null;
    }

    /** نسبة أيام الفترة [$from, $from + $days) الواقعة في الموسم */
    public static function windowShare(string $event, CarbonImmutable $from, int $days): float
    {
        $in = 0;
        $periods = self::periods($event);
        for ($i = 0; $i < $days; $i++) {
            $d = $from->addDays($i)->startOfDay();
            foreach ($periods as [$a, $b]) {
                if ($d >= $a && $d <= $b) {
                    $in++;
                    break;
                }
            }
        }

        return $in / max(1, $days);
    }
}
