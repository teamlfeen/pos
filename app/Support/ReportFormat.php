<?php

namespace App\Support;

use Carbon\Carbon;

/** تنسيق خلايا التقارير حسب نوع العمود */
class ReportFormat
{
    public static function cell(mixed $v, string $type): string
    {
        if ($v === null || $v === '') {
            return in_array($type, ['money', 'qty', 'int', 'percent'], true) ? '—' : '';
        }

        return match ($type) {
            'money' => number_format((float) $v, 2),
            'qty' => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'),
            'int' => number_format((int) $v),
            'percent' => number_format((float) $v, 1).'%',
            'date' => substr((string) $v, 0, 10),
            'datetime' => Carbon::parse($v)->timezone(config('app.display_timezone'))->format('Y-m-d H:i'),
            default => (string) $v,
        };
    }

    public static function numeric(string $type): bool
    {
        return in_array($type, ['money', 'qty', 'int', 'percent'], true);
    }
}
