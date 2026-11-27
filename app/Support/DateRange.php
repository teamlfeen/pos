<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** فترة from/to من الطلب (بتوقيت العرض)، مع افتراضي وسقف، تستخدمها كل شاشات الجداول والتقارير */
final class DateRange
{
    public function __construct(public readonly CarbonImmutable $from, public readonly CarbonImmutable $to) {}

    public static function fromRequest(Request $request, string $default = 'month'): self
    {
        $tz = config('app.display_timezone');
        $now = CarbonImmutable::now($tz);
        [$df, $dt] = match ($default) {
            'today' => [$now, $now],
            'week' => [$now->startOfWeek(CarbonImmutable::SUNDAY), $now],
            '30d' => [$now->subDays(29), $now],
            'year' => [$now->startOfYear(), $now],
            default => [$now->startOfMonth(), $now],
        };
        $parse = fn ($k, $fallback) => rescue(fn () => $request->filled($k) ? CarbonImmutable::createFromFormat('Y-m-d', (string) $request->query($k), $tz) : $fallback, $fallback, false) ?: $fallback;
        $from = $parse('from', $df)->startOfDay();
        $to = $parse('to', $dt)->endOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->startOfDay(), $from->endOfDay()];
        }

        return new self($from, $to);
    }

    /** للـ whereBetween على أعمدة timestamp */
    public function between(): array
    {
        return [$this->from->setTimezone(config('app.timezone')), $this->to->setTimezone(config('app.timezone'))];
    }

    public function dates(): array
    {
        return [$this->from->toDateString(), $this->to->toDateString()];
    }

    public function label(): string
    {
        return $this->from->toDateString().' → '.$this->to->toDateString();
    }
}
