<?php

namespace App\Reports\Sales;

use App\Models\OnlineOrder;
use App\Models\User;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;

/** أداء المندوبين: التوصيلات المسلّمة في الفترة لكل مندوب، زمن التوصيل والالتزام بالمدة، والتحصيل نقد/شبكة والعهدة القائمة */
class DriverDeliveries extends Report
{
    public static function key(): string { return 'driver-deliveries'; }

    public static function title(): string { return __('أداء المندوبين'); }

    public static function group(): string { return 'sales'; }

    public static function description(): string { return __('لكل مندوب: الطلبات المسلّمة، متوسط دقائق التوصيل من الخروج، نسبة التسليم ضمن مدة المنطقة، المحصّل نقدًا وبالشبكة، والنقد الذي ما زال في عهدته.'); }

    public function filters(): array { return ['range', 'branch']; }

    public function columns(ReportContext $ctx): array
    {
        return ['driver' => [__('المندوب'), 'text'], 'orders' => [__('المسلّمة'), 'int'], 'avg' => [__('متوسط التوصيل (دقيقة)'), 'text'], 'on_time' => [__('ضمن المدة'), 'text'],
            'fees' => [__('رسوم التوصيل'), 'money'], 'cash' => [__('نقدًا'), 'money'], 'card' => [__('شبكة'), 'money'], 'total' => [__('المحصّل'), 'money'], 'custody' => [__('في عهدته الآن'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $orders = OnlineOrder::where('establishment_id', $ctx->estId)->whereIn('branch_id', $ctx->branchIds)->whereNotNull('driver_id')->whereNotNull('delivered_at')
            ->whereBetween('delivered_at', $ctx->range->between())->get();
        // العهدة القائمة الآن (بغض النظر عن الفترة)
        $custody = OnlineOrder::where('establishment_id', $ctx->estId)->whereIn('branch_id', $ctx->branchIds)->where('collected_method', 'cash')->whereNull('driver_settlement_id')
            ->selectRaw('driver_id, SUM(collected_amount) s')->groupBy('driver_id')->pluck('s', 'driver_id');
        $names = User::whereIn('id', $orders->pluck('driver_id')->merge($custody->keys())->unique())->pluck('name', 'id');

        return $names->map(function ($name, $id) use ($orders, $custody) {
            $mine = $orders->where('driver_id', $id);
            $mins = $mine->filter(fn ($o) => $o->out_at)->map(fn ($o) => $o->out_at->diffInSeconds($o->delivered_at) / 60);
            $timed = $mine->filter(fn ($o) => $o->out_at && $o->eta_minutes);
            $onTime = $timed->filter(fn ($o) => $o->out_at->diffInSeconds($o->delivered_at) / 60 <= $o->eta_minutes)->count();

            return [
                'driver' => $name, 'orders' => $mine->count(),
                'avg' => $mins->isNotEmpty() ? (string) round($mins->avg()) : '—',
                'on_time' => $timed->isNotEmpty() ? round(100 * $onTime / $timed->count()).'% ('.$onTime.'/'.$timed->count().')' : '—',
                'fees' => round((float) $mine->sum('delivery_fee'), 2),
                'cash' => round((float) $mine->where('collected_method', 'cash')->sum('collected_amount'), 2),
                'card' => round((float) $mine->where('collected_method', 'card')->sum('collected_amount'), 2),
                'total' => round((float) $mine->sum('collected_amount'), 2),
                'custody' => round((float) ($custody[$id] ?? 0), 2),
                '_mins' => $mins->all(),
            ];
        })->sortByDesc('orders')->values();
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $totals): array
    {
        $mins = $rows->flatMap(fn ($r) => $r['_mins']);

        return [
            [__('التوصيلات'), (int) $rows->sum('orders'), 'int', null],
            [__('المحصّل'), round((float) $rows->sum('total'), 2), 'money', 'good'],
            [__('متوسط زمن التوصيل (دقيقة)'), $mins->isNotEmpty() ? round($mins->avg(), 1) : 0, 'qty', null],
            [__('نقد في عهدة المندوبين'), round((float) $rows->sum('custody'), 2), 'money', $rows->sum('custody') > 0 ? 'warn' : null],
        ];
    }
}
