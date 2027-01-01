<?php

namespace App\Reports\Courier;

use App\Models\CourierRun;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\User;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;

/** أداء مندوبي الشحن في الفترة: المسلّمة والمتعذّرة ونسبة النجاح، والمحصَّل نقدًا وبالشبكة، وفرق تسليم النقد في الجولات المغلقة (TAS-3370) */
class CourierDrivers extends Report
{
    public static function key(): string { return 'courier-drivers'; }

    public static function title(): string { return __('أداء مندوبي الشحن'); }

    public static function group(): string { return 'courier'; }

    public static function addon(): ?string { return 'courier'; }

    public static function description(): string { return __('لكل مندوب: الجولات، والشحنات المسلّمة والمتعذّرة ونسبة النجاح، والمحصَّل نقدًا وبالشبكة، وفرق النقد المسلَّم عن المحصَّل.'); }

    public function filters(): array { return ['range']; }

    public function columns(ReportContext $ctx): array
    {
        return ['driver' => [__('المندوب'), 'text'], 'runs' => [__('الجولات'), 'int'], 'delivered' => [__('المسلّمة'), 'int'], 'failed' => [__('المتعذّرة'), 'int'],
            'rate' => [__('نسبة النجاح'), 'percent'], 'cash' => [__('نقدًا'), 'money'], 'card' => [__('شبكة'), 'money'], 'diff' => [__('فرق النقد'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $between = $ctx->range->between();
        $runs = CourierRun::query()->where('establishment_id', $ctx->estId)->whereBetween('started_at', $between)->get(['id', 'driver_id', 'status', 'cod_collected', 'cod_handed']);
        $delivered = Shipment::query()->where(['establishment_id' => $ctx->estId, 'status' => 'delivered'])->whereNotNull('driver_id')
            ->whereBetween('delivered_at', $between)->get(['driver_id', 'cod_collected', 'cod_method']);
        // التعذّر من سجل الشحنة: من سجّله (المندوب) في الفترة
        $failed = ShipmentEvent::query()->where('status', 'failed')->whereNotNull('user_id')->whereBetween('created_at', $between)
            ->whereHas('shipment', fn ($q) => $q->where('establishment_id', $ctx->estId))->reorder()
            ->selectRaw('user_id, COUNT(*) AS n')->groupBy('user_id')->pluck('n', 'user_id');
        $ids = $runs->pluck('driver_id')->merge($delivered->pluck('driver_id'))->merge($failed->keys())->unique()->filter();

        return User::query()->whereIn('id', $ids)->get(['id', 'name'])->map(function (User $u) use ($runs, $delivered, $failed) {
            $mine = $delivered->where('driver_id', $u->id);
            $closed = $runs->where('driver_id', $u->id)->where('status', 'closed');
            $ok = $mine->count();
            $bad = (int) ($failed[$u->id] ?? 0);

            return ['driver' => $u->name, 'runs' => $runs->where('driver_id', $u->id)->count(), 'delivered' => $ok, 'failed' => $bad,
                'rate' => $ok + $bad ? round(100 * $ok / ($ok + $bad), 1) : 0,
                'cash' => round((float) $mine->where('cod_method', 'cash')->sum('cod_collected'), 2),
                'card' => round((float) $mine->where('cod_method', '!=', 'cash')->sum('cod_collected'), 2),
                'diff' => round((float) $closed->sum('cod_handed') - (float) $closed->sum('cod_collected'), 2)];
        })->sortByDesc('delivered')->values();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        if ($rows->isEmpty()) {
            return null;
        }
        $ok = (int) $rows->sum('delivered');
        $bad = (int) $rows->sum('failed');

        return ['runs' => $rows->sum('runs'), 'delivered' => $ok, 'failed' => $bad, 'rate' => $ok + $bad ? round(100 * $ok / ($ok + $bad), 1) : 0,
            'cash' => round((float) $rows->sum('cash'), 2), 'card' => round((float) $rows->sum('card'), 2), 'diff' => round((float) $rows->sum('diff'), 2)];
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $totals): array
    {
        return [
            [__('المسلّمة'), (int) ($totals['delivered'] ?? 0), 'int', 'good'],
            [__('نسبة النجاح'), (float) ($totals['rate'] ?? 0), 'percent', null],
            [__('المحصَّل'), round((float) ($totals['cash'] ?? 0) + (float) ($totals['card'] ?? 0), 2), 'money', null],
            [__('فرق النقد'), (float) ($totals['diff'] ?? 0), 'money', ($totals['diff'] ?? 0) < 0 ? 'warn' : null],
        ];
    }
}
