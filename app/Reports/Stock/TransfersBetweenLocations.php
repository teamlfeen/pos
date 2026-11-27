<?php

namespace App\Reports\Stock;

use App\Models\StockTransfer;
use App\Models\TransferRequest;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;

/**
 * التحويلات بين المواقع/الفروع لكل مسار (من → إلى): العدد، في الطريق، قيمة المرسل والمستلم والمرفوض والعجز بالتكلفة،
 * متوسط مدة الوصول (الإرسال → الاستلام)، وطلبات التحويل ونسبة تلبيتها (المصروف ÷ المطلوب).
 */
class TransfersBetweenLocations extends Report
{
    public static function key(): string { return 'transfers'; }

    public static function title(): string { return 'التحويلات بين الفروع'; }

    public static function group(): string { return 'stock'; }

    public static function description(): string { return 'لكل مسار: عدد التحويلات، ما هو في الطريق، قيمة المرسل والمستلم والعجز والمرفوض، متوسط مدة الوصول، ونسبة تلبية طلبات التحويل.'; }

    public function filters(): array { return ['range', 'branch', 'location']; }

    public function columns(ReportContext $ctx): array
    {
        return [
            'route' => ['المسار', 'text'], 'transfers' => ['تحويلات', 'int'], 'in_transit' => ['في الطريق', 'int'],
            'sent_value' => ['قيمة المرسل', 'money'], 'received_value' => ['المستلم', 'money'], 'short_value' => ['العجز', 'money'], 'rejected_value' => ['المرفوض', 'money'],
            'avg_hours' => ['متوسط الوصول (ساعة)', 'qty'], 'requests' => ['طلبات', 'int'], 'rejected_requests' => ['طلبات مرفوضة', 'int'], 'fill_pct' => ['نسبة التلبية', 'percent'],
        ];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $loc = $ctx->int('location');
        $scope = fn ($q) => $q->where('establishment_id', $ctx->estId)->whereBetween('created_at', $ctx->range->between())
            ->where(fn ($w) => $w->whereHas('fromLocation', fn ($l) => $l->whereIn('branch_id', $ctx->branchIds))->orWhereHas('toLocation', fn ($l) => $l->whereIn('branch_id', $ctx->branchIds)))
            ->when($loc, fn ($w) => $w->where(fn ($w) => $w->where('from_location_id', $loc)->orWhere('to_location_id', $loc)));
        $transfers = $scope(StockTransfer::with('fromLocation.branch', 'toLocation.branch'))->where('status', '!=', 'cancelled')->get();
        $requests = $scope(TransferRequest::with('items', 'fromLocation.branch', 'toLocation.branch'))->whereNotIn('status', ['cancelled'])->get();

        $label = fn ($t) => $t->fromLocation->branch_id === $t->toLocation->branch_id
            ? $t->fromLocation->branch->name.': '.$t->fromLocation->name.' ← '.$t->toLocation->name
            : $t->fromLocation->branch->name.' · '.$t->fromLocation->name.' ← '.$t->toLocation->branch->name.' · '.$t->toLocation->name;
        $rows = [];
        $row = function ($t) use (&$rows, $label) {
            $k = $t->from_location_id.'-'.$t->to_location_id;

            return $rows[$k] ??= ['route' => $label($t), 'transfers' => 0, 'in_transit' => 0, 'sent_value' => 0.0, 'received_value' => 0.0, 'short_value' => 0.0, 'rejected_value' => 0.0,
                '_hours' => [], 'requests' => 0, 'rejected_requests' => 0, '_asked' => 0.0, '_given' => 0.0];
        };
        foreach ($transfers as $t) {
            $row($t);
            $r = &$rows[$t->from_location_id.'-'.$t->to_location_id];
            $r['transfers']++;
            foreach ($t->items as $i) {
                $cost = (float) ($i['cost'] ?? 0);
                $r['sent_value'] += $i['quantity'] * $cost;
                if ($t->status === 'received') {
                    $got = (float) ($i['received_quantity'] ?? 0);
                    $rej = (float) ($i['rejected_quantity'] ?? 0);
                    $r['received_value'] += $got * $cost;
                    $r['rejected_value'] += $rej * $cost;
                    $r['short_value'] += max(0, $i['quantity'] - $got - $rej) * $cost;
                }
            }
            if ($t->status === 'sent') {
                $r['in_transit']++;
            } elseif ($t->received_at) {
                $r['_hours'][] = $t->created_at->diffInMinutes($t->received_at) / 60;
            }
            unset($r);
        }
        foreach ($requests as $q) {
            $row($q);
            $r = &$rows[$q->from_location_id.'-'.$q->to_location_id];
            $r['requests']++;
            if ($q->status === 'rejected') {
                $r['rejected_requests']++;
            }
            if ($q->status !== 'pending') {
                $r['_asked'] += $q->items->sum('quantity');
                $r['_given'] += $q->items->sum(fn ($i) => (float) ($i->sent_quantity ?? 0));
            }
            unset($r);
        }

        return collect($rows)->map(fn ($r) => [
            ...array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, array_diff_key($r, ['_hours' => 1, '_asked' => 1, '_given' => 1])),
            'avg_hours' => $r['_hours'] ? round(array_sum($r['_hours']) / count($r['_hours']), 1) : null,
            'fill_pct' => $r['_asked'] > 0 ? round($r['_given'] / $r['_asked'] * 100, 1) : null,
            '_h' => $r['_hours'], '_a' => $r['_asked'], '_g' => $r['_given'],
        ])->sortByDesc('sent_value')->values();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        if ($rows->isEmpty()) {
            return null;
        }
        $t = collect(['transfers', 'in_transit', 'sent_value', 'received_value', 'short_value', 'rejected_value', 'requests', 'rejected_requests'])
            ->mapWithKeys(fn ($k) => [$k => round($rows->sum($k), 2)])->all();
        $h = $rows->flatMap(fn ($r) => $r['_h']);
        $asked = $rows->sum('_a');

        return $t + ['avg_hours' => $h->isNotEmpty() ? round($h->avg(), 1) : null, 'fill_pct' => $asked > 0 ? round($rows->sum('_g') / $asked * 100, 1) : null];
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        return $t ? [
            ['قيمة المحوّل', $t['sent_value'], 'money', null],
            ['في الطريق', $t['in_transit'], 'int', $t['in_transit'] ? 'warn' : null],
            ['العجز + المرفوض', round($t['short_value'] + $t['rejected_value'], 2), 'money', $t['short_value'] + $t['rejected_value'] > 0 ? 'bad' : 'good'],
            ['تلبية الطلبات', $t['fill_pct'], 'percent', null],
        ] : [];
    }
}
