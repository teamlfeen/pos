<?php

namespace App\Reports\Sales;

use App\Models\RentalContractLine;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;

/** إيراد الإيجار لكل معدة (TAS-2755): من العقود المُرجعة في الفترة — الإيجار والتأخير والتلف والنقص (قبل الضريبة وخصم العقد) */
class RentalRevenue extends Report
{
    public static function key(): string { return 'rental-revenue'; }

    public static function title(): string { return __('إيراد الإيجار لكل معدة'); }

    public static function group(): string { return 'sales'; }

    public static function addon(): ?string { return 'rental'; }

    public static function description(): string { return __('من العقود المُرجعة في الفترة: عدد العقود والقطع لكل معدة، والإيجار، ورسوم التأخير، ورسوم التلف والنقص، والإجمالي.'); }

    public function columns(ReportContext $ctx): array
    {
        return ['item' => [__('المعدة'), 'text'], 'contracts' => [__('العقود'), 'int'], 'qty' => [__('القطع'), 'int'], 'rent' => [__('الإيجار'), 'money'],
            'late' => [__('التأخير'), 'money'], 'damage' => [__('التلف والنقص'), 'money'], 'total' => [__('الإجمالي'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        [$from, $to] = $ctx->range->between();

        return RentalContractLine::query()
            ->whereHas('contract', fn ($c) => $c->where('establishment_id', $ctx->estId)->whereIn('branch_id', $ctx->branchIds)->where('status', 'returned')->whereBetween('returned_at', [$from, $to]))
            ->with('item:id,name')->get()->groupBy('rental_item_id')
            ->map(fn ($g) => ['item' => $g->first()->item->name, 'contracts' => $g->pluck('rental_contract_id')->unique()->count(), 'qty' => (int) $g->sum('quantity'),
                'rent' => round((float) $g->sum('amount'), 2), 'late' => round((float) $g->sum('late_fee'), 2), 'damage' => round((float) $g->sum('damage_fee'), 2),
                'total' => round((float) $g->sum('amount') + (float) $g->sum('late_fee') + (float) $g->sum('damage_fee'), 2)])
            ->sortByDesc('total')->values();
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $totals): array
    {
        return [
            [__('إيراد الإيجار'), round((float) $rows->sum('total'), 2), 'money', null],
            [__('منه تأخير'), round((float) $rows->sum('late'), 2), 'money', null],
            [__('منه تلف ونقص'), round((float) $rows->sum('damage'), 2), 'money', null],
        ];
    }
}
