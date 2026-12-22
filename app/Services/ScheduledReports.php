<?php

namespace App\Services;

use App\Http\Controllers\ReportController;
use App\Mail\ReportMail;
use App\Models\ReportDefinition;
use App\Platform\Sandbox;
use App\Reports\Custom\CustomReport;
use App\Reports\ReportContext;
use App\Support\BusinessDay;
use App\Support\DateRange;
use App\Support\Spreadsheet;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * إرسال التقارير المخصصة المجدولة بالبريد (TAS-3128): يوميًا ببيانات أمس، وأسبوعيًا يوم الأحد بآخر 7 أيام،
 * وشهريًا أول الشهر بالشهر الماضي. ملف Excel مرفق، ويُحسب بصلاحيات صاحب التقرير وفروعه، ومرة واحدة في اليوم.
 */
class ScheduledReports
{
    public function sendDue(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::now(config('app.display_timezone'))->startOfDay();
        $sent = 0;
        ReportDefinition::whereNotNull('schedule')->with(['user', 'establishment'])->each(function (ReportDefinition $def) use ($today, &$sent) {
            $range = self::range($def->schedule, $today);
            if (! $range || ! $def->user || ! $def->emails || Sandbox::on($def->establishment) || $def->last_sent_on?->isSameDay($today) || ! $def->visibleTo($def->user)) {
                return;
            }
            rescue(function () use ($def, $range, $today, &$sent) {
                [$from, $to] = $range;
                $report = new CustomReport($def);
                $ctx = new ReportContext(Request::create('/', 'GET', ['from' => $from->toDateString(), 'to' => $to->toDateString()]), $def->user, new DateRange($from->startOfDay(), $to->endOfDay(), BusinessDay::hour($def->establishment)));
                $rows = $report->rows($ctx)->values();
                [$headers, $lines] = ReportController::table($report, $ctx, $rows, $report->totals($ctx, $rows));
                $file = Spreadsheet::xlsx($headers, $lines->all(), mb_substr($def->name, 0, 31));
                Mail::to($def->emails)->send(new ReportMail($def, $ctx->range->label(), $rows->count(), $file));
                $def->forceFill(['last_sent_on' => $today->toDateString()])->save();
                $sent++;
            }, report: true);
        });

        return $sent;
    }

    /** فترة البيانات إن كان الإرسال مستحقًا اليوم، وإلا null */
    public static function range(string $schedule, CarbonImmutable $today): ?array
    {
        $y = $today->subDay();

        return match ($schedule) {
            'daily' => [$y, $y],
            'weekly' => $today->dayOfWeek === CarbonImmutable::SUNDAY ? [$today->subDays(7), $y] : null,
            'monthly' => $today->day === 1 ? [$y->startOfMonth(), $y] : null,
            default => null,
        };
    }
}
