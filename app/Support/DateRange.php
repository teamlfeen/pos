<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** فترة from/to من الطلب (بتوقيت العرض)، مع افتراضي وسقف، تستخدمها كل شاشات الجداول والتقارير */
final class DateRange
{
    /** $hour = بداية اليوم التجاري للمنشأة (BusinessDay)، فالفترة أيام تجارية */
    public function __construct(public readonly CarbonImmutable $from, public readonly CarbonImmutable $to, public readonly int $hour = 0) {}

    public static function fromRequest(Request $request, string $default = 'month'): self
    {
        $tz = config('app.display_timezone');
        $hour = BusinessDay::hour($request->user()?->establishment);
        $now = BusinessDay::now($hour);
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

        return new self($from, $to, $hour);
    }

    /** للـ whereBetween على أعمدة timestamp */
    public function between(): array
    {
        [$from, $to] = BusinessDay::window($this->from, $this->to, $this->hour);

        return [$from->setTimezone(config('app.timezone')), $to->setTimezone(config('app.timezone'))];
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
