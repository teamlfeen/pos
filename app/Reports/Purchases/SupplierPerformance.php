<?php

namespace App\Reports\Purchases;

use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * أداء المورد من أوامر الشراء (بتاريخ الأمر في الفترة) واستلاماتها:
 * - في الموعد: أول استلام ≤ التاريخ المتوقع. المتأخر = استلم بعده، أو مفتوح بدون استلام وفات موعده.
 * - نسبة التوريد: قيمة المستلم ÷ قيمة المطلوب بسعر الأمر (الأوامر المغلقة تدخل بالمطلوب كاملًا).
 * - مدة التوريد: أيام من تاريخ الأمر لأول استلام.
 * - فرق السعر: (تكلفة الفاتورة − سعر الأمر) × الكمية المستلمة، موجب = دفعنا أكثر.
 * - المرتجعات: مردودات المشتريات ÷ المشتريات للمورد في نفس الفترة.
 */
class SupplierPerformance extends Report
{
    public static function key(): string { return 'supplier-performance'; }

    public static function title(): string { return __('أداء الموردين'); }

    public static function group(): string { return 'purchases'; }

    public static function description(): string { return __('الالتزام بالموعد، نسبة التوريد، مدة التوريد، فرق السعر عن أمر الشراء، والمرتجعات لكل مورد.'); }

    public function filters(): array { return ['range', 'branch', 'supplier']; }

    public function columns(ReportContext $ctx): array
    {
        return ['name' => [__('المورد'), 'text'], 'orders' => [__('الأوامر'), 'int'], 'ordered' => [__('قيمة المطلوب'), 'money'], 'received' => [__('قيمة المستلم'), 'money'],
            'fill_rate' => [__('نسبة التوريد'), 'percent'], 'late' => [__('متأخر'), 'int'], 'on_time_rate' => [__('الالتزام بالموعد'), 'percent'],
            'lead_days' => [__('مدة التوريد (يوم)'), 'text'], 'price_diff' => [__('فرق السعر'), 'money'], 'price_diff_pct' => [__('فرق السعر %'), 'percent'],
            'return_rate' => [__('المرتجعات %'), 'percent'], 'rating' => [__('التقييم'), 'text']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $today = Carbon::today()->toDateString();
        $orders = DB::table('purchase_orders')->join('parties', 'parties.id', '=', 'purchase_orders.party_id')
            ->where('purchase_orders.establishment_id', $ctx->estId)->whereIn('purchase_orders.branch_id', $ctx->branchIds)
            ->whereNotIn('purchase_orders.status', ['draft', 'cancelled'])
            ->whereBetween('purchase_orders.order_date', $ctx->range->dates())
            ->when($ctx->int('supplier'), fn ($q, $v) => $q->where('purchase_orders.party_id', $v))
            ->get(['purchase_orders.id', 'purchase_orders.party_id', 'purchase_orders.status', 'purchase_orders.order_date', 'purchase_orders.expected_on', 'parties.name']);
        if ($orders->isEmpty()) {
            return collect();
        }
        $ids = $orders->pluck('id');

        $lines = DB::table('purchase_order_items')->whereIn('purchase_order_id', $ids)->groupBy('purchase_order_id')
            ->selectRaw('purchase_order_id, SUM(quantity * unit_cost) ordered, SUM(received_quantity * unit_cost) received')
            ->get()->keyBy('purchase_order_id');
        $first = DB::table('purchases')->whereIn('purchase_order_id', $ids)->where('kind', 'purchase')->where('status', '!=', 'cancelled')
            ->groupBy('purchase_order_id')->selectRaw('purchase_order_id, MIN(purchase_date) first_date')->pluck('first_date', 'purchase_order_id');
        $diffs = DB::table('purchase_items')->join('purchase_order_items', 'purchase_order_items.id', '=', 'purchase_items.purchase_order_item_id')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereIn('purchase_order_items.purchase_order_id', $ids)->where('purchases.kind', 'purchase')->where('purchases.status', '!=', 'cancelled')
            ->groupBy('purchase_order_items.purchase_order_id')
            ->selectRaw('purchase_order_items.purchase_order_id po, SUM((purchase_items.unit_cost - purchase_order_items.unit_cost) * purchase_items.quantity) diff,
                SUM(purchase_order_items.unit_cost * purchase_items.quantity) base')
            ->get()->keyBy('po');
        $returns = DB::table('purchases')->where('establishment_id', $ctx->estId)->whereIn('branch_id', $ctx->branchIds)
            ->whereIn('party_id', $orders->pluck('party_id')->unique())->where('status', '!=', 'cancelled')
            ->whereBetween('purchase_date', $ctx->range->dates())->groupBy('party_id')
            ->selectRaw("party_id, SUM(CASE WHEN kind = 'purchase' THEN total ELSE 0 END) purchases, SUM(CASE WHEN kind = 'purchase' THEN 0 ELSE total END) returns")
            ->get()->keyBy('party_id');

        return $orders->groupBy('party_id')->map(function (Collection $list, $partyId) use ($lines, $first, $diffs, $returns, $today) {
            $ordered = $received = $diff = $base = 0.0;
            $onTime = $late = 0;
            $lead = [];
            foreach ($list as $o) {
                $l = $lines[$o->id] ?? null;
                $ordered += (float) ($l->ordered ?? 0);
                $received += (float) ($l->received ?? 0);
                $diff += (float) ($diffs[$o->id]->diff ?? 0);
                $base += (float) ($diffs[$o->id]->base ?? 0);
                $got = $first[$o->id] ?? null;
                if ($got) {
                    $lead[] = Carbon::parse($o->order_date)->diffInDays(Carbon::parse($got));
                }
                if ($o->expected_on) {
                    if ($got) {
                        $got <= $o->expected_on ? $onTime++ : $late++;
                    } elseif (in_array($o->status, ['sent', 'partial'], true) && $o->expected_on < $today) {
                        $late++;
                    }
                }
            }
            $fill = self::margin($received, $ordered);
            $timely = $onTime + $late ? round($onTime / ($onTime + $late) * 100, 1) : null;
            $r = $returns[$partyId] ?? null;
            $returnRate = $r ? self::margin((float) $r->returns, (float) $r->purchases) : null;

            return [
                'name' => $list->first()->name, 'orders' => $list->count(), 'ordered' => round($ordered, 2), 'received' => round($received, 2),
                'fill_rate' => $fill, 'on_time' => $onTime, 'late' => $late, 'on_time_rate' => $timely,
                'lead_days' => $lead ? number_format(array_sum($lead) / count($lead), 1) : '—',
                'price_diff' => round($diff, 2), 'price_diff_pct' => self::margin($diff, $base),
                'return_rate' => $returnRate, 'rating' => self::rate($timely, $fill, self::margin($diff, $base), $returnRate),
                '_score' => self::score($timely, $fill, self::margin($diff, $base), $returnRate),
            ];
        })->sortByDesc('_score')->values()->map(fn ($r) => collect($r)->except('_score')->all());
    }

    /** درجة من 100: الموعد 40، التوريد 40، السعر 10، المرتجعات 10. القيم الناقصة تاخذ الدرجة كاملة لعنصرها. */
    public static function score(?float $onTime, ?float $fill, ?float $priceDiff, ?float $returns): float
    {
        $s = 0.4 * ($onTime ?? 100) + 0.4 * min(100, $fill ?? 100);
        $s += 10 * max(0, 1 - max(0, $priceDiff ?? 0) / 10); // 10% زيادة = صفر
        $s += 10 * max(0, 1 - ($returns ?? 0) / 10);

        return round($s, 1);
    }

    public static function rate(?float $onTime, ?float $fill, ?float $priceDiff, ?float $returns): string
    {
        $s = self::score($onTime, $fill, $priceDiff, $returns);

        return match (true) {
            $s >= 90 => __('ممتاز'), $s >= 75 => __('جيد'), $s >= 60 => __('مقبول'), default => __('ضعيف'),
        }.' ('.number_format($s, 0).')';
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        if ($rows->isEmpty()) {
            return null;
        }
        $t = [];
        foreach (['orders', 'ordered', 'received', 'on_time', 'late', 'price_diff'] as $k) { // on_time خارج الأعمدة لكنه في الصف
            $t[$k] = $rows->sum($k);
        }
        $t['fill_rate'] = self::margin($t['received'], $t['ordered']);
        $t['on_time_rate'] = $t['on_time'] + $t['late'] ? round($t['on_time'] / ($t['on_time'] + $t['late']) * 100, 1) : null;

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        return $t ? [[__('الالتزام بالموعد'), $t['on_time_rate'], 'percent', ($t['on_time_rate'] ?? 100) < 80 ? 'warn' : null],
            [__('نسبة التوريد'), $t['fill_rate'], 'percent', ($t['fill_rate'] ?? 100) < 90 ? 'warn' : null],
            [__('فرق السعر عن الأوامر'), $t['price_diff'], 'money', $t['price_diff'] > 0.004 ? 'bad' : null], [__('الموردين'), $rows->count(), 'int', null]] : [];
    }
}
