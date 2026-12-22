<?php

namespace App\Support;

use App\Models\Establishment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * بداية اليوم التجاري (TAS-3280): المطعم الذي يعمل بعد منتصف الليل يحسب مبيعات 00:00–03:59 على يوم أمس.
 * الإعداد في settings.policies.day.start (ساعة 0–6، و0 = منتصف الليل كما كان).
 * التقارير ولوحة التحكم تختار أيامًا تجارية، وهنا تتحول إلى أوقات فعلية للاستعلام، ويُجمَّع اليوم بالإزاحة نفسها.
 */
final class BusinessDay
{
    public const HOURS = [0, 1, 2, 3, 4, 5, 6];

    public static function hour(?Establishment $est): int
    {
        $h = (int) ($est?->settings['policies']['day']['start'] ?? 0);

        return in_array($h, self::HOURS, true) ? $h : 0;
    }

    /** الآن بتوقيت العرض مُزاحًا، فتاريخه هو اليوم التجاري الجاري */
    public static function now(int $hour): CarbonImmutable
    {
        return CarbonImmutable::now(config('app.display_timezone'))->subHours($hour);
    }

    /** بداية اليوم التجاري الجاري بتوقيت التخزين، للاستعلام «من بداية اليوم» */
    public static function start(int $hour): CarbonImmutable
    {
        return self::now($hour)->startOfDay()->addHours($hour)->setTimezone(config('app.timezone'));
    }

    /** حدود أيام تجارية (from بداية يوم، وto نهاية يوم) ← أوقات فعلية */
    public static function window(CarbonInterface $from, CarbonInterface $to, int $hour): array
    {
        return [CarbonImmutable::instance($from)->addHours($hour), CarbonImmutable::instance($to)->addHours($hour)];
    }

    /** تاريخ اليوم التجاري لعمود وقت في SQL (MySQL وSQLite) */
    public static function dateSql(string $column, int $hour): string
    {
        if ($hour === 0) {
            return "DATE($column)";
        }

        return DB::getDriverName() === 'sqlite' ? "DATE($column, '-$hour hours')" : "DATE(DATE_SUB($column, INTERVAL $hour HOUR))";
    }
}
