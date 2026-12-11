<?php

namespace App\Reports\Courier;

use App\Models\ShipmentEvent;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;

/** أسباب تعذّر التسليم في الفترة مرتبة بعددها ونسبتها (TAS-3370) */
class CourierFailures extends Report
{
    public static function key(): string { return 'courier-failures'; }

    public static function title(): string { return __('أسباب تعذّر التسليم'); }

    public static function group(): string { return 'courier'; }

    public static function addon(): ?string { return 'courier'; }

    public static function description(): string { return __('محاولات التسليم المتعذّرة في الفترة حسب السبب الذي كتبه المندوب، ونسبة كل سبب.'); }

    public function filters(): array { return ['range']; }

    public function columns(ReportContext $ctx): array
    {
        return ['reason' => [__('السبب'), 'text'], 'count' => [__('المحاولات'), 'int'], 'share' => [__('النسبة'), 'percent']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $notes = ShipmentEvent::query()->where('status', 'failed')->whereBetween('created_at', $ctx->range->between())
            ->whereHas('shipment', fn ($q) => $q->where('establishment_id', $ctx->estId))->pluck('note');
        $total = $notes->count();

        return $notes->countBy(fn ($n) => trim((string) $n) ?: __('بلا سبب'))->sortDesc()
            ->map(fn ($n, $reason) => ['reason' => $reason, 'count' => $n, 'share' => $total ? round(100 * $n / $total, 1) : 0])->values();
    }
}
