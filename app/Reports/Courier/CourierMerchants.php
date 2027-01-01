<?php

namespace App\Reports\Courier;

use App\Courier\Remittances;
use App\Models\CodRemittance;
use App\Models\Party;
use App\Models\Shipment;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;

/** لكل تاجر: شحنات الفترة وإيراد شحنها والمحصَّل له، والمدفوع له في كشوف الفترة، وما لم يُسوَّ بعد (TAS-3370) */
class CourierMerchants extends Report
{
    public static function key(): string { return 'courier-merchants'; }

    public static function title(): string { return __('إيراد الشحن والتسوية لكل تاجر'); }

    public static function group(): string { return 'courier'; }

    public static function addon(): ?string { return 'courier'; }

    public static function description(): string { return __('لكل تاجر: شحنات الفترة وإيراد شحنها، والمحصَّل له عند التسليم، وصافي الكشوف المدفوعة في الفترة، والصافي الذي لم يُسوَّ بعد.'); }

    public function filters(): array { return ['range']; }

    public function columns(ReportContext $ctx): array
    {
        return ['merchant' => [__('التاجر'), 'text'], 'shipments' => [__('الشحنات'), 'int'], 'revenue' => [__('إيراد الشحن'), 'money'],
            'collected' => [__('المحصَّل له'), 'money'], 'paid' => [__('المسوّى في الفترة'), 'money'], 'pending' => [__('لم يُسوَّ بعد'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $between = $ctx->range->between();
        $shipments = Shipment::query()->where('establishment_id', $ctx->estId)->whereNotNull('party_id')->whereBetween('created_at', $between)
            ->where('status', '!=', 'cancelled')->get(['party_id', 'price', 'status', 'cod_collected']);
        $paid = CodRemittance::query()->where(['establishment_id' => $ctx->estId, 'status' => 'paid'])->whereBetween('paid_at', $between)
            ->reorder()->selectRaw('party_id, SUM(net) AS s')->groupBy('party_id')->pluck('s', 'party_id');
        $pending = Remittances::pending($ctx->estId)->keyBy('party_id');
        $ids = $shipments->pluck('party_id')->merge($paid->keys())->merge($pending->keys())->unique();

        return Party::withTrashed()->whereIn('id', $ids)->get(['id', 'name'])->map(function (Party $p) use ($shipments, $paid, $pending) {
            $mine = $shipments->where('party_id', $p->id);

            return ['merchant' => $p->name, 'shipments' => $mine->count(), 'revenue' => round((float) $mine->sum('price'), 2),
                'collected' => round((float) $mine->where('status', 'delivered')->sum('cod_collected'), 2),
                'paid' => round((float) ($paid[$p->id] ?? 0), 2), 'pending' => (float) ($pending[$p->id]->net ?? 0)];
        })->sortByDesc('revenue')->values();
    }
}
