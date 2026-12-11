<?php

namespace App\Reports\Courier;

use App\Models\LockerEvent;
use App\Models\ServicePoint;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;

/** إشغال الخزائن الآن، والاستلام منها في الفترة ومتوسط ساعات بقاء الشحنة فيها، وما انتهت مدته (TAS-3370) */
class CourierLockers extends Report
{
    public static function key(): string { return 'courier-lockers'; }

    public static function title(): string { return __('إشغال الخزائن'); }

    public static function group(): string { return 'courier'; }

    public static function addon(): ?string { return 'courier'; }

    public static function description(): string { return __('لكل خزانة: الخانات والمشغول منها الآن، والإيداعات والاستلام في الفترة، ومتوسط ساعات بقاء الشحنة حتى استلامها، وما انتهت مدة حفظه.'); }

    public function filters(): array { return ['range']; }

    public function columns(ReportContext $ctx): array
    {
        return ['locker' => [__('الخزانة'), 'text'], 'size' => [__('الخانات'), 'int'], 'occupied' => [__('المشغولة الآن'), 'int'], 'occupancy' => [__('الإشغال'), 'percent'],
            'deposits' => [__('الإيداعات'), 'int'], 'pickups' => [__('الاستلام'), 'int'], 'hours' => [__('متوسط البقاء (ساعة)'), 'qty'], 'expired' => [__('انتهت مدته'), 'int']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $lockers = ServicePoint::query()->where(['establishment_id' => $ctx->estId, 'type' => 'locker'])->withCount(['compartments',
            'compartments as occupied_count' => fn ($q) => $q->where('status', 'occupied')])->orderBy('code')->get();
        $events = LockerEvent::query()->whereIn('service_point_id', $lockers->pluck('id') ?: [0])->whereBetween('created_at', $ctx->range->between())
            ->whereIn('kind', ['deposit', 'pickup', 'expire'])->orderBy('id')->get(['service_point_id', 'shipment_id', 'kind', 'created_at']);
        // مدة البقاء: من الإيداع إلى الاستلام لكل شحنة (الإيداع قد يسبق الفترة)
        $deposits = LockerEvent::query()->where('kind', 'deposit')->whereIn('shipment_id', $events->where('kind', 'pickup')->pluck('shipment_id')->filter() ?: [0])
            ->orderBy('id')->get(['shipment_id', 'created_at'])->keyBy('shipment_id');

        return $lockers->map(function (ServicePoint $l) use ($events, $deposits) {
            $mine = $events->where('service_point_id', $l->id);
            $hours = $mine->where('kind', 'pickup')->map(fn ($e) => isset($deposits[$e->shipment_id]) ? $deposits[$e->shipment_id]->created_at->diffInSeconds($e->created_at) / 3600 : null)->filter(fn ($h) => $h !== null);

            return ['locker' => $l->displayName(), 'size' => $l->compartments_count, 'occupied' => $l->occupied_count,
                'occupancy' => $l->compartments_count ? round(100 * $l->occupied_count / $l->compartments_count, 1) : 0,
                'deposits' => $mine->where('kind', 'deposit')->count(), 'pickups' => $mine->where('kind', 'pickup')->count(),
                'hours' => $hours->isNotEmpty() ? round($hours->avg(), 1) : 0, 'expired' => $mine->where('kind', 'expire')->count()];
        })->values();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        if ($rows->isEmpty()) {
            return null;
        }
        $size = (int) $rows->sum('size');

        return ['size' => $size, 'occupied' => $rows->sum('occupied'), 'occupancy' => $size ? round(100 * $rows->sum('occupied') / $size, 1) : 0,
            'deposits' => $rows->sum('deposits'), 'pickups' => $rows->sum('pickups'), 'expired' => $rows->sum('expired')];
    }
}
