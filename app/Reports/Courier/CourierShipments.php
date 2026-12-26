<?php

namespace App\Reports\Courier;

use App\Models\Shipment;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;

/** شحنات الفترة لكل مدينة وجهة: المنشأة والمسلّمة والمرتجعة والمفتوحة، ونسبة التسليم من أول محاولة (TAS-3370) */
class CourierShipments extends Report
{
    public static function key(): string { return 'courier-shipments'; }

    public static function title(): string { return __('الشحنات حسب المدينة'); }

    public static function group(): string { return 'courier'; }

    public static function addon(): ?string { return 'courier'; }

    public static function description(): string { return __('الشحنات المنشأة في الفترة لكل مدينة وجهة: المسلّمة، والمرتجعة، والمفتوحة، ونسبة التسليم من أول محاولة، والإيراد.'); }

    public function filters(): array { return ['range']; }

    public function columns(ReportContext $ctx): array
    {
        return ['city' => [__('المدينة'), 'text'], 'total' => [__('الشحنات'), 'int'], 'delivered' => [__('المسلّمة'), 'int'], 'first' => [__('من أول محاولة'), 'percent'],
            'returned' => [__('المرتجعة'), 'int'], 'cancelled' => [__('الملغاة'), 'int'], 'open' => [__('المفتوحة'), 'int'], 'revenue' => [__('الإيراد'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        return Shipment::query()->where('establishment_id', $ctx->estId)->whereBetween('created_at', $ctx->range->between())
            ->get(['receiver_city', 'status', 'attempts', 'price'])->groupBy(fn ($s) => trim((string) $s->receiver_city) ?: '—')
            ->map(function ($list, $city) {
                $delivered = $list->where('status', 'delivered');

                return ['city' => $city, 'total' => $list->count(), 'delivered' => $delivered->count(),
                    'first' => $delivered->isNotEmpty() ? round(100 * $delivered->where('attempts', 0)->count() / $delivered->count(), 1) : 0,
                    'returned' => $list->whereIn('status', ['returning', 'returned'])->count(), 'cancelled' => $list->where('status', 'cancelled')->count(),
                    'open' => $list->whereNotIn('status', Shipment::FINAL)->where('status', '!=', 'returning')->count(),
                    'revenue' => round((float) $list->where('status', '!=', 'cancelled')->sum('price'), 2), '_first' => $delivered->where('attempts', 0)->count()];
            })->sortByDesc('total')->values();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        if ($rows->isEmpty()) {
            return null;
        }
        $delivered = (int) $rows->sum('delivered');

        return ['total' => $rows->sum('total'), 'delivered' => $delivered, 'first' => $delivered ? round(100 * $rows->sum('_first') / $delivered, 1) : 0,
            'returned' => $rows->sum('returned'), 'cancelled' => $rows->sum('cancelled'), 'open' => $rows->sum('open'), 'revenue' => round((float) $rows->sum('revenue'), 2)];
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $totals): array
    {
        return [
            [__('الشحنات'), (int) ($totals['total'] ?? 0), 'int', null],
            [__('المسلّمة'), (int) ($totals['delivered'] ?? 0), 'int', 'good'],
            [__('التسليم من أول محاولة'), (float) ($totals['first'] ?? 0), 'percent', null],
            [__('الإيراد'), (float) ($totals['revenue'] ?? 0), 'money', null],
        ];
    }
}
