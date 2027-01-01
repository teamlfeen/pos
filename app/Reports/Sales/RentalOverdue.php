<?php

namespace App\Reports\Sales;

use App\Models\RentalContract;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Services\Rentals;
use Illuminate\Support\Collection;

/** عقود الإيجار المتأخرة (TAS-2755): المؤجَّر الذي فات موعد إرجاعه، ومدة التأخير ورسومه حتى الآن والتأمين لدينا، الأقدم أولًا */
class RentalOverdue extends Report
{
    public static function key(): string { return 'rental-overdue'; }

    public static function title(): string { return __('عقود الإيجار المتأخرة'); }

    public static function group(): string { return 'sales'; }

    public static function addon(): ?string { return 'rental'; }

    public static function description(): string { return __('المعدات التي لم تُرجع بعد موعدها: العقد والعميل وجواله، وموعد الإرجاع، وساعات التأخير، ورسوم التأخير حتى الآن، والتأمين لدينا.'); }

    public function filters(): array { return ['branch']; }

    public function columns(ReportContext $ctx): array
    {
        return ['number' => [__('العقد'), 'code'], 'customer' => [__('العميل'), 'text'], 'phone' => [__('الجوال'), 'code'], 'branch' => [__('الفرع'), 'text'],
            'due' => [__('موعد الإرجاع'), 'datetime'], 'hours' => [__('ساعات التأخير'), 'int'], 'late' => [__('رسوم التأخير حتى الآن'), 'money'], 'held' => [__('التأمين لدينا'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        return RentalContract::where('establishment_id', $ctx->estId)->whereIn('branch_id', $ctx->branchIds)->state('overdue')
            ->with('party:id,name,phone', 'branch:id,name', 'lines.item', 'establishment')->orderBy('ends_at')->get()
            ->map(fn ($c) => ['number' => $c->number, 'customer' => $c->party->name, 'phone' => $c->party->phone ?: '—', 'branch' => $c->branch->name,
                'due' => $c->ends_at, 'hours' => (int) $c->ends_at->diffInHours(now()), 'late' => round(array_sum(Rentals::lateFees($c, now())), 2), 'held' => $c->securityHeld()])->values();
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $totals): array
    {
        return [
            [__('متأخرة'), $rows->count(), 'int', $rows->isNotEmpty() ? 'bad' : 'good'],
            [__('رسوم التأخير حتى الآن'), round((float) $rows->sum('late'), 2), 'money', null],
            [__('أطول تأخير (ساعة)'), (int) $rows->max('hours'), 'int', null],
        ];
    }
}
