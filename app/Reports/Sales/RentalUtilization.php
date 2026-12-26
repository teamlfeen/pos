<?php

namespace App\Reports\Sales;

use App\Models\RentalContractLine;
use App\Models\RentalItem;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;

/** استغلال معدات الإيجار (TAS-2755): ساعات التأجير الفعلية (من التسليم إلى الإرجاع) من الساعات المتاحة لكل معدة في الفترة */
class RentalUtilization extends Report
{
    public static function key(): string { return 'rental-utilization'; }

    public static function title(): string { return __('استغلال معدات الإيجار'); }

    public static function group(): string { return 'sales'; }

    public static function addon(): ?string { return 'rental'; }

    public static function description(): string { return __('لكل معدة: عدد القطع، وعدد العقود، وساعات التأجير الفعلية من التسليم إلى الإرجاع، ونسبتها من الساعات المتاحة في الفترة.'); }

    public function columns(ReportContext $ctx): array
    {
        return ['item' => [__('المعدة'), 'text'], 'category' => [__('التصنيف'), 'text'], 'fleet' => [__('القطع'), 'int'], 'contracts' => [__('العقود'), 'int'],
            'hours' => [__('ساعات التأجير'), 'int'], 'available' => [__('الساعات المتاحة'), 'int'], 'rate' => [__('الاستغلال'), 'percent']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        [$from, $to] = $ctx->range->between();
        $to = $to->min(now());
        $span = max(0, $from->diffInHours($to, false));
        $lines = RentalContractLine::query()->whereNotNull('rental_item_id')
            ->whereHas('contract', fn ($c) => $c->where('establishment_id', $ctx->estId)->whereIn('branch_id', $ctx->branchIds)->whereNotNull('picked_up_at')
                ->where('picked_up_at', '<', $to)->where(fn ($q) => $q->whereNull('returned_at')->orWhere('returned_at', '>', $from)))
            ->with('contract:id,picked_up_at,returned_at')->get()->groupBy('rental_item_id');

        return RentalItem::where('establishment_id', $ctx->estId)->with('units')->orderBy('category')->orderBy('name')->get()
            ->map(function ($item) use ($lines, $from, $to, $span) {
                $rows = $lines[$item->id] ?? collect();
                $hours = $rows->sum(function ($l) use ($from, $to) {
                    $a = $l->contract->picked_up_at->max($from);
                    $b = ($l->contract->returned_at ?? now())->min($to);

                    return $b->gt($a) ? $a->diffInHours($b) * $l->quantity : 0;
                });
                $fleet = $item->isSerial() ? $item->units->where('status', '!=', 'retired')->count() : (int) $item->quantity;
                $available = $fleet * $span;

                return ['item' => $item->name, 'category' => $item->category ?: '—', 'fleet' => $fleet, 'contracts' => $rows->pluck('rental_contract_id')->unique()->count(),
                    'hours' => (int) round($hours), 'available' => (int) round($available), 'rate' => $available > 0 ? round($hours / $available * 100, 1) : 0];
            })->values();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        if ($rows->isEmpty()) {
            return null;
        }
        $available = $rows->sum('available');

        return ['fleet' => $rows->sum('fleet'), 'contracts' => $rows->sum('contracts'), 'hours' => $rows->sum('hours'), 'available' => $available,
            'rate' => $available > 0 ? round($rows->sum('hours') / $available * 100, 1) : 0];
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $totals): array
    {
        $top = $rows->sortByDesc('rate')->first();

        return [
            [__('الاستغلال العام'), $totals['rate'] ?? 0, 'percent', null],
            [__('ساعات التأجير'), $totals['hours'] ?? 0, 'int', null],
            [__('الأعلى استغلالًا'), $top && $top['rate'] > 0 ? $top['item'] : '—', 'text', null],
        ];
    }
}
